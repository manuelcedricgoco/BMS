<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Encode data as JSON for use INSIDE an HTML attribute (e.g. onclick="fn(<?= jsonAttr($row) ?>)").
 * Every character that is meaningful to HTML (&, <, >, ', ") is emitted as a
 * \uXXXX escape, so the browser's attribute entity-decoding step can never turn
 * stored data such as `&quot;` back into a real quote and break out of the JS
 * string. Always use a double-quoted attribute with this helper.
 */
function jsonAttr($data): string
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?: 'null';
}

/** LIKE "contains" parameter with the user's own % and _ escaped so they match literally. */
function likeParam(string $q): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
}

/** True if $value is a real calendar date in Y-m-d format. */
function isValidDate(?string $value): bool
{
    if ($value === null || $value === '') return false;
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

/** True if $value is a time in H:i or H:i:s format. */
function isValidTime(?string $value): bool
{
    return $value !== null && (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value);
}

/** Philippine-style phone number check: digits, spaces, +, -, (), 7-20 chars. */
function isValidPhone(?string $value): bool
{
    return $value !== null && (bool)preg_match('/^[0-9+()\-\s]{7,20}$/', $value);
}

/**
 * Neutralise spreadsheet formula injection in exported cells: a value that
 * begins with =, +, -, @, tab or CR is prefixed with an apostrophe so Excel /
 * LibreOffice / Sheets treat it as text instead of executing it. Pure numbers
 * (including negatives) are left untouched.
 */
function spreadsheetSafe($value)
{
    if (!is_string($value) || $value === '' || is_numeric($value)) return $value;
    return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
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

        // Preferred: strip the script's path *relative to the app root* off the
        // end of SCRIPT_NAME. Works when the URL folder differs from the disk
        // folder (Apache Alias, renamed vhost, or "localhost/bms" vs a "BMS"
        // folder on case-insensitive Windows/XAMPP).
        $scriptFile = $_SERVER['SCRIPT_FILENAME'] ?? '';
        $realFile = $scriptFile !== '' ? realpath($scriptFile) : false;
        $realRoot = realpath($appRoot);
        if ($realFile !== false && $realRoot !== false) {
            $realFile = str_replace('\\', '/', $realFile);
            $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/');
            if (strncasecmp($realFile, $realRoot . '/', strlen($realRoot) + 1) === 0) {
                $relative = substr($realFile, strlen($realRoot)); // e.g. /citizen/register.php
                $len = strlen($relative);
                if ($len > 0 && strlen($scriptName) >= $len
                    && strcasecmp(substr($scriptName, -$len), $relative) === 0) {
                    $base = rtrim(substr($scriptName, 0, -$len), '/');
                    return $base;
                }
            }
        }

        // Fallback: locate the app folder's name inside the URL path.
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
    return compact('totalPages', 'page', 'offset', 'perPage', 'totalRows');
}

/**
 * Render compact pagination controls (Prev, a window of page numbers with
 * ellipses, Next) that stay usable on narrow screens instead of printing one
 * link per page. $query holds the current filters to preserve on each link.
 */
function paginationLinks(array $p, array $query = []): string
{
    if ($p['totalPages'] <= 1) return '';
    $current = $p['page'];
    $last = $p['totalPages'];
    $link = function (int $page, string $label, bool $active = false, bool $disabled = false, string $aria = '') use ($query): string {
        $base = 'inline-flex items-center justify-center min-w-[2.25rem] h-9 px-2.5 rounded-lg text-sm border transition-colors';
        if ($disabled) {
            return '<span class="' . $base . ' bg-white border-gray-100 text-gray-300" aria-disabled="true">' . $label . '</span>';
        }
        $href = '?' . http_build_query(array_filter($query, fn($v) => $v !== '' && $v !== null && $v !== 0) + ['page' => $page]);
        $cls = $active ? 'bg-brand-600 border-brand-600 text-white font-semibold' : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50';
        return '<a href="' . e($href) . '" class="' . $base . ' ' . $cls . '"' . ($active ? ' aria-current="page"' : '') . ($aria ? ' aria-label="' . e($aria) . '"' : '') . '>' . $label . '</a>';
    };
    $pages = array_unique(array_filter([1, $current - 1, $current, $current + 1, $last], fn($n) => $n >= 1 && $n <= $last));
    sort($pages);
    $html = '<nav class="flex flex-wrap items-center justify-center gap-1" aria-label="Pagination">';
    $html .= $link(max(1, $current - 1), '<i class="fa-solid fa-chevron-left text-xs"></i>', false, $current === 1, 'Previous page');
    $prev = 0;
    foreach ($pages as $n) {
        if ($prev && $n > $prev + 1) $html .= '<span class="px-1 text-gray-400">&hellip;</span>';
        $html .= $link($n, (string)$n, $n === $current);
        $prev = $n;
    }
    $html .= $link(min($last, $current + 1), '<i class="fa-solid fa-chevron-right text-xs"></i>', false, $current === $last, 'Next page');
    $html .= '</nav>';
    $from = $p['offset'] + 1;
    $to = min($p['offset'] + $p['perPage'], $p['totalRows'] ?? ($p['offset'] + $p['perPage']));
    if (isset($p['totalRows'])) {
        $html .= '<p class="text-center text-xs text-gray-400 mt-2">Showing ' . number_format($from) . '–' . number_format($to) . ' of ' . number_format($p['totalRows']) . '</p>';
    }
    return $html;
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
