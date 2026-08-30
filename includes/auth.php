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
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => isHttps(),
    ]);
    session_start();
}

const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_LOCKOUT_SECONDS = 300;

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

/** Rate limiting for failed logins, keyed by username+IP in session */
function loginAttemptsExceeded(string $key): bool
{
    $data = $_SESSION['login_attempts'][$key] ?? null;
    if (!$data) return false;
    if ($data['count'] >= MAX_LOGIN_ATTEMPTS && (time() - $data['last']) < LOGIN_LOCKOUT_SECONDS) {
        return true;
    }
    if ((time() - $data['last']) >= LOGIN_LOCKOUT_SECONDS) {
        unset($_SESSION['login_attempts'][$key]);
    }
    return false;
}

function recordLoginAttempt(string $key, bool $success): void
{
    if ($success) {
        unset($_SESSION['login_attempts'][$key]);
        return;
    }
    $_SESSION['login_attempts'][$key]['count'] = ($_SESSION['login_attempts'][$key]['count'] ?? 0) + 1;
    $_SESSION['login_attempts'][$key]['last'] = time();
}

function attemptLogin(string $username, string $password): array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = strtolower($username) . '|' . $ip;

    if (loginAttemptsExceeded($key)) {
        return ['ok' => false, 'message' => 'Too many failed attempts. Please try again in a few minutes.'];
    }

    $stmt = db()->prepare(
        "SELECT u.*, r.role_name, r.level FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.username = ? OR u.email = ? LIMIT 1"
    );
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $browser = detectBrowser($ua);
    $device = (stripos($ua, 'Mobile') !== false) ? 'Mobile' : 'Desktop';

    if (!$user || !password_verify($password, $user['password'])) {
        recordLoginAttempt($key, false);
        logLoginActivity(null, $username, 'Failed Login', $ip, $ua, $browser, $device);
        return ['ok' => false, 'message' => 'Invalid username or password.'];
    }

    if ($user['status'] === 'Pending') {
        recordLoginAttempt($key, false);
        logLoginActivity((int)$user['id'], $username, 'Failed Login', $ip, $ua, $browser, $device);
        return ['ok' => false, 'message' => 'Your account is awaiting administrator approval.'];
    }

    if ($user['status'] !== 'Active') {
        recordLoginAttempt($key, false);
        logLoginActivity((int)$user['id'], $username, 'Failed Login', $ip, $ua, $browser, $device);
        return ['ok' => false, 'message' => 'Your account is inactive. Please contact the administrator.'];
    }

    recordLoginAttempt($key, true);

    // Prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user'] = [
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

    db()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
    logLoginActivity((int)$user['id'], $username, 'Successful Login', $ip, $ua, $browser, $device);
    auditLog('Auth', 'Login', (int)$user['id']);

    // Show the full-screen "Loading your portal..." animation exactly once,
    // on the page that follows this login — not on every subsequent
    // navigation click. header.php reads and clears this flag.
    $_SESSION['show_entry_loader'] = true;

    return ['ok' => true];
}

function logoutUser(): void
{
    if (isLoggedIn()) {
        db()->prepare("UPDATE login_activity SET logout_time = NOW() WHERE user_id = ? AND logout_time IS NULL ORDER BY id DESC LIMIT 1")
            ->execute([$_SESSION['user_id']]);
        auditLog('Auth', 'Logout', (int)$_SESSION['user_id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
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
