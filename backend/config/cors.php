<?php
/**
 * CORS Configuration for Local Vite, Vercel & Netlify Frontends
 */

declare(strict_types=1);

function applyCorsHeaders(): void
{
    $configured = jismyEnv('FRONTEND_URL', 'http://localhost:5173') ?: 'http://localhost:5173';
    $allowedOrigins = array_values(array_unique(array_filter(array_map(
        static fn(string $o): string => rtrim(trim($o), '/'),
        array_merge(
            explode(',', $configured),
            [
                'https://jismy.vercel.app',
                'https://jismy.netlify.app',
                'http://localhost:5173',
                'http://127.0.0.1:5173',
            ]
        )
    ))));

    $origin = isset($_SERVER['HTTP_ORIGIN']) ? rtrim(trim((string) $_SERVER['HTTP_ORIGIN']), '/') : '';

    $isAllowedOrigin = $origin !== '' && (
        in_array($origin, $allowedOrigins, true) ||
        preg_match('#^https://[a-z0-9-]+(\.[a-z0-9-]+)*\.vercel\.app$#i', $origin) === 1 ||
        preg_match('#^https://[a-z0-9-]+--jismy\.netlify\.app$#i', $origin) === 1
    );

    if ($isAllowedOrigin) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, X-Requested-With, Accept');
    header('Access-Control-Max-Age: 86400');

    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
