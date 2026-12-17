<?php
/**
 * User Profile, Preferences & GDPR Endpoints (/api/users/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/UserService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case $subRoute === '/profile' && $method === 'GET':
        jsonSuccess([
            'user' => $user,
            'profile' => getUserProfile($pdo, $userId),
            'preferences' => getUserPreferences($pdo, $userId),
        ], 'Profil utilisateur récupéré.');

    case $subRoute === '/profile' && $method === 'PUT':
        $updated = updateUserProfileAndPreferences($pdo, $userId, getJsonBody());
        jsonSuccess($updated, 'Profil mis à jour avec succès.');

    case $subRoute === '/export' && $method === 'GET':
        $export = exportUserGdprData($pdo, $userId);
        jsonSuccess($export, 'Export complet des données généré.');

    case $subRoute === '/account' && $method === 'DELETE':
        deleteUserAccount($pdo, $userId);
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $freshUser = requireAuth($pdo);
        jsonSuccess([
            'user' => $freshUser,
            'csrf_token' => getCsrfToken(),
        ], 'Données réinitialisées avec succès.');

    default:
        jsonError('Route utilisateur non trouvée ou méthode non autorisée.', 405);
}
