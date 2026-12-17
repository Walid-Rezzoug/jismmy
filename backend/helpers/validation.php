<?php
/**
 * Input Validation & Sanitization Helpers
 */

declare(strict_types=1);

function requireFields(array $data, array $fields): void
{
    $missing = [];
    foreach ($fields as $field) {
        if (!array_key_exists($field, $data) || $data[$field] === null || (is_string($data[$field]) && trim($data[$field]) === '')) {
            $missing[] = $field;
        }
    }
    if ($missing !== []) {
        jsonError('Champs requis manquants : ' . implode(', ', $missing), 422);
    }
}

function sanitizeString(?string $value, int $maxLength = 255): string
{
    $clean = trim((string) $value);
    $clean = strip_tags($clean);
    if (mb_strlen($clean, 'UTF-8') > $maxLength) {
        $clean = mb_substr($clean, 0, $maxLength, 'UTF-8');
    }
    return $clean;
}

function validateEmailAddress(string $email): string
{
    $normalized = strtolower(trim($email));
    if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
        jsonError('Adresse email invalide.', 422);
    }
    return $normalized;
}

function isValidIsoDate(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y);
}

function decodeJsonColumn(?string $json, mixed $default = []): mixed
{
    if ($json === null || $json === '') {
        return $default;
    }
    $decoded = json_decode($json, true);
    return (json_last_error() === JSON_ERROR_NONE) ? $decoded : $default;
}
