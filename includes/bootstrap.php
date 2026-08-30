<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0'); // never leak errors to users; log instead
ini_set('log_errors', '1');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/error-handling.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/notifications.php';

function systemSettings(): array
{
    static $settings = null;
    if ($settings === null) {
        $settings = db()->query("SELECT * FROM system_settings LIMIT 1")->fetch() ?: [];
    }
    return $settings;
}
