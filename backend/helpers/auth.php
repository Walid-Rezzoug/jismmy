<?php
/**
 * Authentication & Automatic Guest Session Resolver
 */

declare(strict_types=1);

function createGuestSessionUser(PDO $pdo): array
{
    $uuid = generateUuidV4();
    $guestEmail = 'guest_' . str_replace('-', '', $uuid) . '@jismy.local';
    $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 10]);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (uuid, email, password_hash, role, first_name, preferred_language, timezone, is_active)
             VALUES (?, ?, ?, \'user\', \'Visiteur\', \'fr\', \'Africa/Algiers\', 1)'
        );
        $stmt->execute([$uuid, $guestEmail, $passwordHash]);
        $userId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO user_preferences (user_id, country, currency, meals_per_day, cooking_time_level)
             VALUES (?, \'Algeria\', \'DZD\', 4, \'moderate\')'
        )->execute([$userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $_SESSION['user_id'] = $userId;
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    $fetch = $pdo->prepare(
        'SELECT id, uuid, email, role, first_name, preferred_language, timezone, is_active, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $fetch->execute([$userId]);
    $user = $fetch->fetch();
    $user['id'] = (int) $user['id'];
    $user['is_active'] = (int) $user['is_active'];
    return $user;
}

function requireAuth(PDO $pdo): array
{
    startSecureSession();
    $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

    if ($userId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id, uuid, email, role, first_name, preferred_language, timezone, is_active, created_at
             FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if ($user && (int) $user['is_active'] === 1) {
            $user['id'] = (int) $user['id'];
            $user['is_active'] = (int) $user['is_active'];
            return $user;
        }
    }

    return createGuestSessionUser($pdo);
}

function requireAdmin(PDO $pdo): array
{
    $user = requireAuth($pdo);
    if (($user['role'] ?? 'user') !== 'admin') {
        jsonError('Accès refusé : privilèges administrateur requis.', 403);
    }
    return $user;
}
