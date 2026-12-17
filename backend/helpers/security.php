<?php
/**
 * Security Headers, Sessions, CSRF Protection & Rate Limiting
 */

declare(strict_types=1);

function applySecurityHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
        return true;
    }
    if (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains((string) $_SERVER['HTTP_CF_VISITOR'], '"https"')) {
        return true;
    }
    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

function isCrossSiteRequest(): bool
{
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($origin === '' || $host === '') {
        return false;
    }
    $originHost = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?? ''));
    $requestHost = strtolower((string) (parse_url('http://' . $host, PHP_URL_HOST) ?? $host));
    return $originHost !== '' && $requestHost !== '' && $originHost !== $requestHost;
}

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $isHttps = isHttpsRequest();
    $isCrossSite = $isHttps && isCrossSiteRequest();

    session_name('jismy_sid');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 7,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => $isCrossSite ? 'None' : 'Lax',
    ]);

    session_start();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function getCsrfToken(): string
{
    startSecureSession();
    return (string) $_SESSION['csrf_token'];
}

function rotateCsrfToken(): string
{
    startSecureSession();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    startSecureSession();
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    $headerToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    if ($sessionToken === '' || $headerToken === '' || !hash_equals($sessionToken, $headerToken)) {
        jsonError('Jeton CSRF invalide ou manquant. Rechargez la page.', 403);
    }
}

function getClientIp(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0],
        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    ];
    foreach ($candidates as $candidate) {
        $trimmed = trim((string) $candidate);
        if ($trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_IP) !== false) {
            return substr($trimmed, 0, 45);
        }
    }
    return '127.0.0.1';
}

function checkRateLimit(PDO $pdo, string $rateKey, int $maxHits, int $windowSeconds): void
{
    $key = substr($rateKey, 0, 191);

    $pdo->prepare('DELETE FROM rate_limits WHERE expires_at < NOW()')->execute();

    $stmt = $pdo->prepare('SELECT id, hits, expires_at FROM rate_limits WHERE rate_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();

    if (!$row) {
        $ins = $pdo->prepare(
            'INSERT INTO rate_limits (rate_key, hits, window_start, expires_at) VALUES (?, 1, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))'
        );
        $ins->execute([$key, $windowSeconds]);
        return;
    }

    if ((int) $row['hits'] >= $maxHits) {
        jsonError('Trop de tentatives. Veuillez réessayer dans quelques minutes.', 429);
    }

    $upd = $pdo->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE id = ?');
    $upd->execute([$row['id']]);
}

function clearRateLimit(PDO $pdo, string $rateKey): void
{
    $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE rate_key = ?');
    $stmt->execute([substr($rateKey, 0, 191)]);
}

function generateUuidV4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}
