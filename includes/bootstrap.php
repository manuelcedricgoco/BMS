<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0'); // never leak errors to users; log instead
ini_set('log_errors', '1');

require_once __DIR__ . '/../config/database.php';

// Baseline HTTP security headers for every page rendered through the app.
// (A full script-src CSP is not set because pages still use inline <script>
// blocks and CDN assets; the directives below are the ones that are safe to
// enforce today without breaking anything.)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'");
    header_remove('X-Powered-By');
}
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/error-handling.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/notifications.php';

if (!headers_sent() && isHttps()) {
    header('Strict-Transport-Security: max-age=31536000');
}

function systemSettings(): array
{
    static $settings = null;
    if ($settings === null) {
        $settings = db()->query("SELECT * FROM system_settings LIMIT 1")->fetch() ?: [];
    }
    return $settings;
}
