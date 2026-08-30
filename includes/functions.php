<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Absolute URL prefix of the app root (e.g. "/barangay_management_system"),
 * computed from the actual deployed folder name — NOT hardcoded — so links
 * work correctly from pages at any depth (root, modules/x/, etc.) and even
 * if the folder is renamed from the default.
 */
function appBaseUrl(): string
{
    static $base = null;
    if ($base === null) {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $appRoot = str_replace('\\', '/', dirname(__DIR__)); // filesystem path to app root
        $appRootName = basename($appRoot);
        $pos = strpos($scriptName, '/' . $appRootName . '/');
        $base = $pos !== false ? substr($scriptName, 0, $pos + strlen($appRootName) + 1) : '';
    }
    return $base;
}

/** Absolute app URL for a root-relative path, e.g. url('dashboard.php') -> /barangay_management_system/dashboard.php */
function url(string $path): string
{
    return appBaseUrl() . '/' . ltrim($path, '/');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function getFlashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function inputStr(string $key, string $default = ''): string
{
    return trim((string)($_POST[$key] ?? $_GET[$key] ?? $default));
}

function inputInt(string $key, ?int $default = null): ?int
{
    $val = $_POST[$key] ?? $_GET[$key] ?? null;
    if ($val === null || $val === '') return $default;
    return filter_var($val, FILTER_VALIDATE_INT) !== false ? (int)$val : $default;
}

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/** Simple audit log writer */
function auditLog(string $module, string $action, ?int $recordId = null, $old = null, $new = null): void
{
    try {
        $stmt = db()->prepare(
            "INSERT INTO audit_logs (user_id, module, action, record_id, old_data, new_data, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $module,
            $action,
            $recordId,
            $old !== null ? json_encode($old) : null,
            $new !== null ? json_encode($new) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

function statusBadgeClass(string $status): string
{
    $map = [
        'Active' => 'bg-emerald-100 text-emerald-700',
        'Inactive' => 'bg-gray-100 text-gray-600',
        'Archived' => 'bg-gray-100 text-gray-600',
        'Pending' => 'bg-amber-100 text-amber-700',
        'Draft' => 'bg-gray-100 text-gray-600',
        'Published' => 'bg-emerald-100 text-emerald-700',
        'Unpublished' => 'bg-gray-100 text-gray-600',
        'Expired' => 'bg-red-100 text-red-700',
        'Open' => 'bg-emerald-100 text-emerald-700',
        'Closed' => 'bg-gray-100 text-gray-600',
        'Rejected' => 'bg-red-100 text-red-700',
        'Approved' => 'bg-emerald-100 text-emerald-700',
    ];
    return $map[$status] ?? 'bg-gray-100 text-gray-600';
}

/**
 * Generate a unique, human-readable code like "RES-2026-0417" and guarantee
 * it doesn't collide with an existing row before returning it. $table/$column
 * are always developer-supplied literals at call sites (never user input),
 * so string interpolation here is safe.
 */
/**
 * Generate a code like "RES-2026-0001" guaranteed not to collide with an
 * existing row, up to a bounded number of attempts. Uniqueness is enforced
 * two ways: this pre-check (fast path, avoids wasted INSERT attempts) and a
 * UNIQUE constraint on the target column at the database layer (source of
 * truth — closes the race window between this check and the caller's
 * INSERT). If every attempt collides, we throw rather than silently handing
 * back a code that might already be taken; the caller's INSERT would then
 * either succeed safely or fail on the UNIQUE constraint and be caught as a
 * normal PDOException by the caller's existing try/catch.
 */
function generateUniqueCode(string $table, string $column, string $prefix, int $digits = 4): string
{
    $max = (10 ** $digits) - 1;
    $attempts = 0;
    $maxAttempts = 20;
    $found = true;
    $code = '';
    while ($found && $attempts < $maxAttempts) {
        $code = $prefix . '-' . date('Y') . '-' . str_pad((string)random_int(1, $max), $digits, '0', STR_PAD_LEFT);
        $stmt = db()->prepare("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1");
        $stmt->execute([$code]);
        $found = (bool)$stmt->fetch();
        $attempts++;
    }

    if ($found) {
        // Exhausted every attempt without finding a free code (e.g. the
        // digit space is nearly full). Refuse to hand back a code that is
        // still in use rather than risk a silent duplicate.
        throw new RuntimeException("Could not generate a unique code for $table.$column after $maxAttempts attempts.");
    }
    return $code;
}

function paginate(int $totalRows, int $page, int $perPage = 15): array
{
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;
    return compact('totalPages', 'page', 'offset', 'perPage');
}

/**
 * Check a row still exists before acting on an id from a form post.
 * $table is always a developer-supplied literal at call sites (never user
 * input), so string interpolation here is safe — same contract as
 * generateUniqueCode() above.
 */
function recordExists(string $table, int $id, string $column = 'id'): bool
{
    if ($id <= 0) return false;
    $stmt = db()->prepare("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1");
    $stmt->execute([$id]);
    return (bool)$stmt->fetch();
}
