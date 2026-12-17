<?php
/**
 * Jismy REST API Entry Point & Feature Router (/api/* and /api/v1/*)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';

applyCorsHeaders();
applySecurityHeaders();
startSecureSession();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$uriPath = (string) (parse_url($rawUri, PHP_URL_PATH) ?? '/');

// Normalize route path relative to /api/v1 or /api
$routePath = $uriPath;
if (($pos = strpos($uriPath, '/api/v1')) !== false) {
    $routePath = substr($uriPath, $pos + strlen('/api/v1'));
} elseif (($pos = strpos($uriPath, '/api')) !== false) {
    $routePath = substr($uriPath, $pos + strlen('/api'));
} else {
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($scriptDir !== '/' && $scriptDir !== '.' && str_starts_with($uriPath, $scriptDir)) {
        $routePath = substr($uriPath, strlen($scriptDir));
    }
}

$routePath = '/' . trim($routePath, '/');
if ($routePath === '/') {
    $routePath = '/health';
}

$csrfExemptRoutes = [
    '/auth/register',
    '/auth/login',
    '/auth/forgot-password',
    '/auth/reset-password',
];

if (!in_array($routePath, $csrfExemptRoutes, true)) {
    verifyCsrfToken();
}

try {
    $pdo = getDbConnection();
} catch (Throwable $e) {
    error_log('[DB Connection Error] ' . $e->getMessage());
    jsonError('Service de base de données temporairement indisponible.', 503);
}

try {
    if ($routePath === '/health' && $method === 'GET') {
        $pdo->query('SELECT 1');
        jsonSuccess([
            'status' => 'ok',
            'service' => 'Jismy REST API',
            'php_version' => PHP_VERSION,
            'database' => 'connected',
            'timestamp' => date(DATE_ATOM),
        ], 'API operational');
    }

    if (str_starts_with($routePath, '/auth/')) {
        $subRoute = substr($routePath, strlen('/auth'));
        require __DIR__ . '/api/auth/index.php';
    } elseif (str_starts_with($routePath, '/users/') || str_starts_with($routePath, '/user/')) {
        $prefixLen = str_starts_with($routePath, '/users/') ? strlen('/users') : strlen('/user');
        $subRoute = substr($routePath, $prefixLen);
        require __DIR__ . '/api/users/index.php';
    } elseif ($routePath === '/onboarding' || str_starts_with($routePath, '/onboarding/')) {
        $subRoute = substr($routePath, strlen('/onboarding')) ?: '/';
        require __DIR__ . '/api/onboarding/index.php';
    } elseif ($routePath === '/nutrition/meal-plan') {
        $subRoute = '/meal-plan';
        require __DIR__ . '/api/programs/index.php';
    } elseif (str_starts_with($routePath, '/nutrition/')) {
        $subRoute = substr($routePath, strlen('/nutrition'));
        require __DIR__ . '/api/nutrition/index.php';
    } elseif (str_starts_with($routePath, '/programs') || str_starts_with($routePath, '/meals')) {
        $prefixLen = str_starts_with($routePath, '/programs') ? strlen('/programs') : strlen('/meals');
        $subRoute = substr($routePath, $prefixLen) ?: '/';
        require __DIR__ . '/api/programs/index.php';
    } elseif (str_starts_with($routePath, '/foods')) {
        $subRoute = substr($routePath, strlen('/foods')) ?: '/';
        require __DIR__ . '/api/foods/index.php';
    } elseif (str_starts_with($routePath, '/tracking')) {
        $subRoute = substr($routePath, strlen('/tracking')) ?: '/';
        require __DIR__ . '/api/tracking/index.php';
    } elseif (str_starts_with($routePath, '/progress')) {
        $subRoute = substr($routePath, strlen('/progress')) ?: '/';
        require __DIR__ . '/api/progress/index.php';
    } elseif (str_starts_with($routePath, '/shopping-list') || str_starts_with($routePath, '/shopping')) {
        $prefixLen = str_starts_with($routePath, '/shopping-list') ? strlen('/shopping-list') : strlen('/shopping');
        $subRoute = substr($routePath, $prefixLen) ?: '/';
        require __DIR__ . '/api/shopping/index.php';
    } elseif (str_starts_with($routePath, '/chat')) {
        $prefixLen = str_starts_with($routePath, '/chatbot') ? strlen('/chatbot') : strlen('/chat');
        $subRoute = substr($routePath, $prefixLen) ?: '/';
        require __DIR__ . '/api/chatbot/index.php';
    } elseif ($routePath === '/dashboard') {
        require __DIR__ . '/api/dashboard/index.php';
    } elseif (str_starts_with($routePath, '/admin/')) {
        $subRoute = substr($routePath, strlen('/admin'));
        require __DIR__ . '/api/admin/index.php';
    } else {
        jsonError('Endpoint introuvable : ' . $routePath, 404);
    }
} catch (InvalidArgumentException $e) {
    jsonError($e->getMessage(), 422);
} catch (RuntimeException $e) {
    $code = $e->getCode();
    $status = ($code >= 400 && $code < 600) ? $code : 400;
    jsonError($e->getMessage(), $status);
} catch (PDOException $e) {
    error_log('[PDO Error] ' . $e->getMessage());
    jsonError(
        isAppDebug() ? 'Erreur SQL : ' . $e->getMessage() : 'Erreur lors du traitement des données.',
        500
    );
} catch (Throwable $e) {
    error_log('[Unhandled Error] ' . $e->getMessage());
    jsonError(
        isAppDebug() ? 'Erreur serveur : ' . $e->getMessage() : 'Une erreur interne est survenue.',
        500
    );
}
