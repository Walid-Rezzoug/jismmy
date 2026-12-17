<?php
/**
 * Jismy Backend Application Bootstrap & Environment Loader
 */

declare(strict_types=1);

if (defined('JISMY_BOOTSTRAPPED')) {
    return;
}
define('JISMY_BOOTSTRAPPED', true);

define('JISMY_BACKEND_DIR', dirname(__DIR__));
define('JISMY_STORAGE_DIR', JISMY_BACKEND_DIR . '/storage');
define('JISMY_LOG_DIR', JISMY_STORAGE_DIR . '/logs');

if (!is_dir(JISMY_LOG_DIR)) {
    @mkdir(JISMY_LOG_DIR, 0755, true);
}

/**
 * Load key=value pairs from the first existing .env file.
 */
function loadJismyEnv(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $candidates = [];
    $customPath = getenv('JISMY_ENV_PATH');
    if (is_string($customPath) && $customPath !== '') {
        $candidates[] = $customPath;
    }
    $candidates[] = 'C:/xampp/private/jismy_v2/.env';
    $candidates[] = 'C:/xam/private/jismy_v2/.env';
    $candidates[] = dirname(JISMY_BACKEND_DIR, 2) . '/private/jismy_v2/.env';
    $candidates[] = JISMY_BACKEND_DIR . '/.env';

    foreach ($candidates as $filePath) {
        if (!is_file($filePath) || !is_readable($filePath)) {
            continue;
        }
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            continue;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));

            if ($val !== '' && (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            )) {
                $val = substr($val, 1, -1);
            }

            if ($key !== '' && !array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
                @putenv($key . '=' . $val);
            }
        }
        break;
    }
}

loadJismyEnv();

function jismyEnv(string $key, ?string $default = null): ?string
{
    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }
    $val = getenv($key);
    if ($val !== false) {
        return (string) $val;
    }
    return $default;
}

function isAppDebug(): bool
{
    return strtolower((string) jismyEnv('APP_DEBUG', 'false')) === 'true'
        && strtolower((string) jismyEnv('APP_ENV', 'production')) !== 'production';
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', JISMY_LOG_DIR . '/php_errors.log');
error_reporting(E_ALL);

$timezone = jismyEnv('APP_TIMEZONE', 'Africa/Algiers') ?: 'Africa/Algiers';
date_default_timezone_set($timezone);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/cors.php';
require_once dirname(__DIR__) . '/helpers/response.php';
require_once dirname(__DIR__) . '/helpers/validation.php';
require_once dirname(__DIR__) . '/helpers/security.php';
require_once dirname(__DIR__) . '/helpers/auth.php';
