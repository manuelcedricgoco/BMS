<?php
declare(strict_types=1);

/**
 * Minimal .env loader (no external dependency).
 * Reads KEY=VALUE lines from a .env file at the project root into getenv()/$_ENV,
 * without overwriting variables already set in the real environment
 * (e.g. by the web server, Docker, or CI). Lines starting with # are comments.
 * Quoted values ("...", '...') have the surrounding quotes stripped.
 */
function loadEnv(string $path): void
{
    if (!is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2 && (
            ($value[0] === '"' && $value[-1] === '"') ||
            ($value[0] === "'" && $value[-1] === "'")
        )) {
            $value = substr($value, 1, -1);
        }
        if ($key === '') {
            continue;
        }
        // Never clobber a variable the environment already provides.
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

/** Read an env var with a default fallback. */
function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false) {
        return $default;
    }
    return $value;
}

/** env() cast to bool: "true"/"1"/"yes"/"on" (case-insensitive) are truthy. */
function envBool(string $key, bool $default = false): bool
{
    $value = env($key);
    if ($value === null) {
        return $default;
    }
    return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
}

loadEnv(dirname(__DIR__) . '/.env');
