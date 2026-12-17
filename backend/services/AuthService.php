<?php
/**
 * Authentication & Session Service
 */

declare(strict_types=1);

require_once __DIR__ . '/UserService.php';

function registerUser(PDO $pdo, array $payload): array
{
    requireFields($payload, ['first_name', 'email', 'password']);

    $firstName = sanitizeString((string) $payload['first_name'], 100);
    if (mb_strlen($firstName, 'UTF-8') < 2) {
        throw new InvalidArgumentException('Le prénom doit contenir au moins 2 caractères.');
    }

    $email = validateEmailAddress((string) $payload['email']);
    $password = (string) $payload['password'];
    if (strlen($password) < 8) {
        throw new InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
    }

    $lang = (string) ($payload['preferred_language'] ?? 'fr');
    if (!in_array($lang, ['fr', 'en', 'ar'], true)) {
        $lang = 'fr';
    }

    $timezone = sanitizeString((string) ($payload['timezone'] ?? 'Africa/Algiers'), 64);
    if (!in_array($timezone, timezone_identifiers_list(), true)) {
        $timezone = 'Africa/Algiers';
    }

    $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $checkStmt->execute([$email]);
    if ($checkStmt->fetch()) {
        throw new RuntimeException('Un compte existe déjà avec cette adresse email.', 409);
    }

    $uuid = generateUuidV4();
    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (uuid, email, password_hash, role, first_name, preferred_language, timezone, is_active)
             VALUES (?, ?, ?, \'user\', ?, ?, ?, 1)'
        );
        $stmt->execute([$uuid, $email, $passwordHash, $firstName, $lang, $timezone]);
        $userId = (int) $pdo->lastInsertId();

        $prefStmt = $pdo->prepare(
            'INSERT INTO user_preferences (user_id, country, currency, meals_per_day, cooking_time_level)
             VALUES (?, \'Algeria\', \'DZD\', 4, \'moderate\')'
        );
        $prefStmt->execute([$userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['user_id'] = $userId;
    $csrfToken = rotateCsrfToken();

    $user = getSafeUserById($pdo, $userId);
    $preferences = getUserPreferences($pdo, $userId);

    return [
        'user' => $user,
        'profile' => null,
        'preferences' => $preferences,
        'csrf_token' => $csrfToken,
    ];
}

function loginUser(PDO $pdo, array $payload): array
{
    requireFields($payload, ['email', 'password']);

    $email = validateEmailAddress((string) $payload['email']);
    $password = (string) $payload['password'];
    $ipKey = 'login_ip:' . getClientIp();
    $emailKey = 'login_email:' . sha1($email);

    checkRateLimit($pdo, $ipKey, 15, 900);
    checkRateLimit($pdo, $emailKey, 8, 900);

    $stmt = $pdo->prepare(
        'SELECT id, uuid, email, password_hash, role, first_name, preferred_language, timezone, is_active, created_at
         FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $userRow = $stmt->fetch();

    if (!$userRow || !password_verify($password, (string) $userRow['password_hash'])) {
        throw new RuntimeException('Email ou mot de passe incorrect.', 401);
    }

    if ((int) $userRow['is_active'] !== 1) {
        throw new RuntimeException('Ce compte a été désactivé par un administrateur.', 403);
    }

    clearRateLimit($pdo, $ipKey);
    clearRateLimit($pdo, $emailKey);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $userId = (int) $userRow['id'];
    $_SESSION['user_id'] = $userId;
    $csrfToken = rotateCsrfToken();

    unset($userRow['password_hash']);
    $userRow['id'] = $userId;
    $userRow['is_active'] = (int) $userRow['is_active'];

    return [
        'user' => $userRow,
        'profile' => getUserProfile($pdo, $userId),
        'preferences' => getUserPreferences($pdo, $userId),
        'csrf_token' => $csrfToken,
    ];
}

function logoutUser(): void
{
    startSecureSession();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'] ?? '/',
            $params['domain'] ?? '',
            (bool) ($params['secure'] ?? false),
            (bool) ($params['httponly'] ?? true)
        );
    }

    session_destroy();
}

function changeUserPassword(PDO $pdo, int $userId, array $payload): void
{
    requireFields($payload, ['current_password', 'new_password']);

    $currentPassword = (string) $payload['current_password'];
    $newPassword = (string) $payload['new_password'];

    if (strlen($newPassword) < 8) {
        throw new InvalidArgumentException('Le nouveau mot de passe doit contenir au moins 8 caractères.');
    }

    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($currentPassword, (string) $row['password_hash'])) {
        throw new RuntimeException('Le mot de passe actuel est incorrect.', 401);
    }

    $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $userId]);
}

function requestPasswordReset(PDO $pdo, array $payload): array
{
    requireFields($payload, ['email']);
    checkRateLimit($pdo, 'pwd_reset:' . getClientIp(), 5, 900);

    $email = validateEmailAddress((string) $payload['email']);
    $stmt = $pdo->prepare('SELECT id, is_active FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $response = [];
    if ($user && (int) $user['is_active'] === 1) {
        $rawToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $rawToken);

        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
            ->execute([(int) $user['id']]);

        $ins = $pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
        );
        $ins->execute([(int) $user['id'], $tokenHash]);

        if (isAppDebug()) {
            $response['reset_token_preview'] = $rawToken;
        }
    }

    return $response;
}

function resetUserPassword(PDO $pdo, array $payload): void
{
    requireFields($payload, ['token', 'password']);

    $rawToken = trim((string) $payload['token']);
    $newPassword = (string) $payload['password'];

    if (strlen($newPassword) < 8) {
        throw new InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
    }

    $tokenHash = hash('sha256', $rawToken);
    $stmt = $pdo->prepare(
        'SELECT id, user_id FROM password_resets
         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $resetRow = $stmt->fetch();

    if (!$resetRow) {
        throw new RuntimeException('Jeton de réinitialisation invalide ou expiré.', 400);
    }

    $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([$newHash, (int) $resetRow['user_id']]);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')
            ->execute([(int) $resetRow['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
