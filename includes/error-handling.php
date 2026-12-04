<?php
declare(strict_types=1);

/**
 * Centralized error handling & logging.
 *
 * - PHP errors (warnings, notices, deprecations) are converted to
 *   ErrorException and funnelled through the same reporting path as
 *   uncaught exceptions, so there is exactly one place that decides what
 *   gets logged and what the user sees.
 * - Nothing with a stack trace, query text, or file path is ever echoed to
 *   the browser — the user always gets a generic message. Full detail goes
 *   to the app's own log file (storage/logs), separate from the general PHP
 *   error log, so operators have one place to look for application errors.
 * - A unique reference id is shown to the user and logged alongside the
 *   full error, so a support request ("error ref: 8f2c1a90") can be matched
 *   back to the exact log entry without exposing internals.
 */

const APP_LOG_DIR = __DIR__ . '/../storage/logs';

function appLogPath(): string
{
    if (!is_dir(APP_LOG_DIR)) {
        @mkdir(APP_LOG_DIR, 0755, true);
    }
    return APP_LOG_DIR . '/app-' . date('Y-m-d') . '.log';
}

function logAppError(Throwable $e, string $refId): void
{
    $line = sprintf(
        "[%s] ref=%s %s: %s in %s:%d\n%s\n",
        date('Y-m-d H:i:s'),
        $refId,
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    );
    $path = appLogPath();
    if (@file_put_contents($path, $line . str_repeat('-', 60) . "\n", FILE_APPEND | LOCK_EX) === false) {
        // Last resort: fall back to the standard PHP error log so nothing
        // is silently lost if storage/logs isn't writable.
        error_log('[app] ' . $line);
    }
}

function renderGenericErrorPage(string $refId): void
{
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'A system error occurred.', 'ref' => $refId]);
        return;
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Something went wrong</title>
<style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#1f2937;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}
.box{max-width:420px;text-align:center;padding:2rem}
h1{font-size:1.25rem;margin-bottom:.5rem}
p{color:#6b7280;font-size:.9rem}
code{background:#f1f5f9;padding:.15rem .4rem;border-radius:.25rem;font-size:.8rem}
a{color:#16a34a;text-decoration:none;font-weight:600}</style></head>
<body><div class="box">
  <h1>Something went wrong</h1>
  <p>An unexpected error occurred. Please try again, and contact the barangay office if the problem continues.</p>
  <p>Reference: <code><?= htmlspecialchars($refId) ?></code></p>
  <p><a href="<?= htmlspecialchars(function_exists('url') ? url('index.php') : '/') ?>">Return home</a></p>
</div></body></html>
    <?php
}

/**
 * Only these severities are treated as fatal-and-log-then-show-error-page.
 * Warnings/notices/deprecations are logged (so they're still visible to
 * developers) but do NOT abort the request — this codebase relies on
 * ordinary lenient PHP behavior (e.g. accessing a possibly-missing array
 * key) in many places, and promoting every one of those to a hard failure
 * would take down otherwise-working pages over cosmetic issues.
 */
const FATAL_ERROR_SEVERITIES = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false; // respect @-suppression and error_reporting level
    }
    if ($severity & FATAL_ERROR_SEVERITIES) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    // Non-fatal: log quietly and let PHP continue executing normally.
    error_log(sprintf('[php] %s in %s:%d', $message, $file, $line));
    return true;
});

set_exception_handler(function (Throwable $e): void {
    $refId = bin2hex(random_bytes(4));
    logAppError($e, $refId);

    // Safety net for form submissions: a database error while saving (most
    // often a UNIQUE/foreign-key constraint such as a duplicate permit number
    // or an email already in use) used to replace the whole page with the
    // generic 500 screen and lose the user's place. For an ordinary
    // (non-AJAX) POST from a logged-in session, send the user back to the
    // page they were on with a readable message instead. The full error is
    // still logged above with its reference id.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && !(defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST)
        && session_status() === PHP_SESSION_ACTIVE
        && !headers_sent()
        && function_exists('flash')) {
        $isConstraint = $e instanceof PDOException && (string)$e->getCode() === '23000';
        flash('error', $isConstraint
            ? 'The change could not be saved because it conflicts with an existing record (for example a duplicate number or email) or refers to a record that no longer exists. (Ref: ' . $refId . ')'
            : 'Something went wrong while saving your changes. Please try again. (Ref: ' . $refId . ')');
        if (ob_get_level() > 0) {
            ob_clean();
        }
        $target = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '#');
        header('Location: ' . ($target !== '' && $target[0] === '/' && !str_starts_with($target, '//') ? $target : '/'), true, 303);
        return;
    }

    if (ob_get_level() > 0) {
        ob_clean(); // never leak partial output + a stack trace mixed together
    }
    renderGenericErrorPage($refId);
});

register_shutdown_function(function (): void {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $refId = bin2hex(random_bytes(4));
        logAppError(new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']), $refId);
        if (ob_get_level() > 0) {
            ob_clean();
        }
        renderGenericErrorPage($refId);
    }
});
