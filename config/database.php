<?php
/**
 * Database connection (PDO)
 * Barangay 7 Lumang Bayan Management System
 */
declare(strict_types=1);

require_once __DIR__ . '/env.php';

// Credentials come from the environment (.env in dev, real env vars in production).
// See .env.example for the expected keys. Sensible local-dev defaults are kept as
// fallbacks so the app still boots out of the box, but production deployments
// should always set these via the environment rather than editing this file.
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'barangay_management_system'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));

// Public app configuration also driven by the environment.
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_FORCE_HTTPS', envBool('APP_FORCE_HTTPS', false));
define('PUBLIC_REGISTRATION_ENABLED', envBool('PUBLIC_REGISTRATION_ENABLED', true));

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('A system error occurred. Please try again later.');
        }
    }
    return $pdo;
}
