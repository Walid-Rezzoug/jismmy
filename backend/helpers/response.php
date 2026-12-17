<?php
/**
 * JSON Response Helpers
 */

declare(strict_types=1);

function jsonResponse(bool $success, string $message, mixed $data = null, int $statusCode = 200): never
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonSuccess(mixed $data = null, string $message = 'Operation completed successfully', int $statusCode = 200): never
{
    jsonResponse(true, $message, $data, $statusCode);
}

function jsonError(string $message, int $statusCode = 400, mixed $data = null): never
{
    jsonResponse(false, $message, $data, $statusCode);
}

function getJsonBody(): array
{
    static $cached = null;
    if (is_array($cached)) {
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $cached = [];
        return $cached;
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        jsonError('Corps JSON invalide.', 400);
    }

    $cached = $decoded;
    return $cached;
}
