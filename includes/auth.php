<?php
declare(strict_types=1);

/**
 * Detect HTTPS reliably even behind a reverse proxy / load balancer that
 * terminates TLS and forwards plain HTTP internally. APP_FORCE_HTTPS lets an
 * operator force this on when the proxy doesn't set forwarding headers.
 */
function isHttps(): bool
{
    if (defined('APP_FORCE_HTTPS') && APP_FORCE_HTTPS) {
        return true;
    }
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (($_SERVER['SERVER_PORT'] ?? null) == 443) {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');   // never adopt an attacker-supplied, uninitialised session id
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => isHttps(),
    ]);
    session_start();
}

const MAX_LOGIN_ATTEMPTS = 5;          // failed attempts per username before a temporary lockout
const MAX_LOGIN_ATTEMPTS_PER_IP = 20;  // failed attempts from one IP (any username) before a lockout
const LOGIN_LOCKOUT_SECONDS = 300;

/** Idle timeout for authenticated sessions (seconds). Override with SESSION_IDLE_TIMEOUT in .env. */
define('SESSION_IDLE_TIMEOUT', max(300, (int)env('SESSION_IDLE_TIMEOUT', '1800')));

/**
 * Destroy the current session completely and start a fresh, empty one so a
 * flash message can still be shown on the next page (e.g. "signed out due
 * to inactivity").
 */
function endSession(?string $flashMessage = null): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    if ($flashMessage !== null) {
        session_start();
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['type' => 'error', 'message' => $flashMessage];
    }
}

// Idle timeout: an authenticated session that has seen no activity for
// SESSION_IDLE_TIMEOUT seconds is ended. Background polling (the header
// notification badge) defines SKIP_ACTIVITY_TOUCH so it cannot keep an
// abandoned session alive forever.
if (!empty($_SESSION['user_id'])) {
    $last = (int)($_SESSION['last_activity'] ?? time());
    if (time() - $last > SESSION_IDLE_TIMEOUT) {
        endSession('You were signed out after a period of inactivity. Please log in again.');
    } elseif (!defined('SKIP_ACTIVITY_TOUCH')) {
        $_SESSION['last_activity'] = time();
    }
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** True if the logged-in account is a Citizen Portal account (Feature 5). */
function isCitizen(): bool
{
    $user = currentUser();
    return $user !== null && ($user['role_name'] ?? '') === 'Citizen';
}

/** The resident record a citizen account is linked to, or null (staff accounts, or unlinked). */
function currentCitizenResidentId(): ?int
{
    $user = currentUser();
    return ($user['resident_id'] ?? null) !== null ? (int)$user['resident_id'] : null;
}

/** Bare "must be logged in" check, with no role redirect — used by logout.php
 *  and anything both staff and citizens must be able to reach. */
function requireAnyLogin(): void
{
    if (!isLoggedIn()) {
        redirect(url('login.php'));
    }
    refreshSessionUser();
}

/**
 * Re-load the logged-in account from the database on every authenticated
 * request. Role, level and status were previously cached in the session at
 * login time only, so an account that an administrator deactivated, deleted
 * or demoted kept its old privileges until it logged out on its own. Now a
 * status change or role change takes effect on the user's very next request.
 */
function refreshSessionUser(): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $stmt = db()->prepare(
        "SELECT u.*, r.role_name, r.level FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1"
    );
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'Active') {
        endSession('Your session has ended because your account is no longer active. Please contact the administrator.');
        redirect(url('login.php'));
    }

    $_SESSION['user'] = sessionUserFromRow($user);
}

/** The subset of a users row (joined with roles) kept in the session. */
function sessionUserFromRow(array $user): array
{
    return [
        'id' => (int)$user['id'],
        'full_name' => $user['full_name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'role_id' => (int)$user['role_id'],
        'role_name' => $user['role_name'],
        'level' => (int)$user['level'],
        'profile_image' => $user['profile_image'],
        'resident_id' => isset($user['resident_id']) && $user['resident_id'] !== null ? (int)$user['resident_id'] : null,
    ];
}

function requireLogin(): void
{
    requireAnyLogin();
    // The staff/admin portal (dashboard, every modules/* page, profile, global
    // search, etc.) all funnel through this one function, so gating citizens
    // out here — rather than at every call site — is what keeps a Citizen
    // Portal account from ever reaching administrative pages (Feature 5).
    if (isCitizen()) {
        redirect(url('citizen/dashboard.php'));
    }
}

/** Must be logged in AND be a Citizen Portal account — used by everything under citizen/. */
function requireCitizen(): void
{
    requireAnyLogin();
    if (!isCitizen()) {
        redirect(url('dashboard.php'));
    }
}

function requireGuest(): void
{
    if (isLoggedIn()) {
        redirect(isCitizen() ? url('citizen/dashboard.php') : url('dashboard.php'));
    }
}

/**
 * Brute-force protection backed by the login_activity table (server-side),
 * not by the PHP session: the old session-based counter was reset simply by
 * discarding the session cookie, so it never actually limited an attacker.
 *
 * Locked when either:
 *  - this username has MAX_LOGIN_ATTEMPTS failures in the lockout window
 *    since its last successful login, or
 *  - this IP has MAX_LOGIN_ATTEMPTS_PER_IP failures in the window
 *    (stops password-spraying across many usernames).
 */
function loginLocked(string $username, string $ip): bool
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM login_activity
         WHERE attempted_username = ? AND login_status = 'Failed Login'
           AND created_at >= (NOW() - INTERVAL ? SECOND)
           AND id > COALESCE((SELECT MAX(s.id) FROM login_activity s
                              WHERE s.attempted_username = ? AND s.login_status = 'Successful Login'), 0)"
    );
    $stmt->execute([$username, LOGIN_LOCKOUT_SECONDS, $username]);
    if ((int)$stmt->fetchColumn() >= MAX_LOGIN_ATTEMPTS) {
        return true;
    }
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM login_activity
         WHERE ip_address = ? AND login_status = 'Failed Login' AND created_at >= (NOW() - INTERVAL ? SECOND)"
    );
    $stmt->execute([$ip, LOGIN_LOCKOUT_SECONDS]);
    return (int)$stmt->fetchColumn() >= MAX_LOGIN_ATTEMPTS_PER_IP;
}

function attemptLogin(string $username, string $password): array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $username = mb_substr($username, 0, 60);

    if (loginLocked($username, $ip)) {
        return ['ok' => false, 'message' => 'Too many failed attempts. Please try again in a few minutes.'];
    }

    $stmt = db()->prepare(
        "SELECT u.*, r.role_name, r.level FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.username = ? OR u.email = ? LIMIT 1"
    );
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
    $browser = detectBrowser($ua);
    $device = (stripos($ua, 'Mobile') !== false) ? 'Mobile' : 'Desktop';

    // Always run one bcrypt verification, even for an unknown username, so
    // response time doesn't reveal which usernames exist.
    $hash = $user['password'] ?? '$2y$10$MiNv7vnFsMUv/XTZGsYG1.T09Viu9A8nBBtgYSi60krEag52RcKHe';
    $passwordOk = password_verify($password, $hash);

    if (!$user || !$passwordOk) {
        logLoginActivity($user ? (int)$user['id'] : null, $username, 'Failed Login', $ip, $ua, $browser, $device);
        return ['ok' => false, 'message' => 'Invalid username or password.'];
    }

    if ($user['status'] === 'Pending') {
        logLoginActivity((int)$user['id'], $username, 'Failed Login', $ip, $ua, $browser, $device);
        return ['ok' => false, 'message' => 'Your account is awaiting administrator approval.'];
    }

    if ($user['status'] !== 'Active') {
        logLoginActivity((int)$user['id'], $username, 'Failed Login', $ip, $ua, $browser, $device);
        return ['ok' => false, 'message' => 'Your account is inactive. Please contact the administrator.'];
    }

    // Transparently upgrade old hashes (e.g. the seeded $2b$ hash) to the current default.
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db()->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    // Prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user'] = sessionUserFromRow($user);
    $_SESSION['last_activity'] = time();

    db()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
    logLoginActivity((int)$user['id'], $username, 'Successful Login', $ip, $ua, $browser, $device);
    auditLog('Auth', 'Login', (int)$user['id']);

    // Show the full-screen "Loading your portal..." animation exactly once,
    // on the page that follows this login — not on every subsequent
    // navigation click. header.php reads and clears this flag.
    $_SESSION['show_entry_loader'] = true;

    return ['ok' => true];
}

/**
 * Server-side throttle for the public registration forms (staff sign-up and
 * Citizen Portal sign-up). The old counter lived in the PHP session, so a
 * client that simply dropped its cookie had unlimited attempts — which for the
 * citizen form meant unlimited guesses at resident-code / last-name / birth-date
 * combinations. Failed attempts are now recorded in audit_logs (with the IP)
 * and counted from there.
 */
function registrationThrottled(string $scope, int $maxAttempts = 5, int $windowSeconds = 900): bool
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM audit_logs
         WHERE module = ? AND action = 'FailedRegistration' AND ip_address = ?
           AND created_at >= (NOW() - INTERVAL ? SECOND)"
    );
    $stmt->execute([$scope, $_SERVER['REMOTE_ADDR'] ?? 'unknown', $windowSeconds]);
    return (int)$stmt->fetchColumn() >= $maxAttempts;
}

function recordRegistrationFailure(string $scope): void
{
    auditLog($scope, 'FailedRegistration');
}

function logoutUser(): void
{
    if (isLoggedIn()) {
        db()->prepare("UPDATE login_activity SET logout_time = NOW() WHERE user_id = ? AND logout_time IS NULL ORDER BY id DESC LIMIT 1")
            ->execute([$_SESSION['user_id']]);
        auditLog('Auth', 'Logout', (int)$_SESSION['user_id']);
    }
    endSession();
}

function logLoginActivity(?int $userId, string $attemptedUsername, string $status, string $ip, string $ua, string $browser, string $device): void
{
    $stmt = db()->prepare(
        "INSERT INTO login_activity (user_id, attempted_username, login_time, ip_address, user_agent, browser, device, login_status)
         VALUES (?, ?, NOW(), ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$userId, $attemptedUsername, $ip, $ua, $browser, $device, $status]);
}

function detectBrowser(string $ua): string
{
    $browsers = ['Edg' => 'Edge', 'Chrome' => 'Chrome', 'Firefox' => 'Firefox', 'Safari' => 'Safari', 'OPR' => 'Opera'];
    foreach ($browsers as $needle => $name) {
        if (stripos($ua, $needle) !== false) return $name;
    }
    return 'Unknown';
}
