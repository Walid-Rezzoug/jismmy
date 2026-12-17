<?php
/**
 * MySQL PDO Connection Configuration
 */

declare(strict_types=1);

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = jismyEnv('DB_HOST', '127.0.0.1') ?: '127.0.0.1';
    $port = jismyEnv('DB_PORT', '3306') ?: '3306';
    $name = jismyEnv('DB_NAME', 'jismy_v2') ?: 'jismy_v2';
    $user = jismyEnv('DB_USER', 'root') ?: 'root';
    $pass = jismyEnv('DB_PASSWORD', '') ?? '';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

    return $pdo;
}
