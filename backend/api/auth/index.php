<?php
/**
 * Auth API Endpoints (/api/auth/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/AuthService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

switch (true) {
    case $subRoute === '/register' && $method === 'POST':
        $result = registerUser($pdo, getJsonBody());
        jsonSuccess($result, 'Compte créé avec succès.', 201);

    case $subRoute === '/login' && $method === 'POST':
        $result = loginUser($pdo, getJsonBody());
        jsonSuccess($result, 'Connexion réussie.');

    case $subRoute === '/logout' && $method === 'POST':
        logoutUser();
        jsonSuccess(null, 'Déconnexion effectuée.');

    case $subRoute === '/me' && $method === 'GET':
        $user = requireAuth($pdo);
        $userId = (int) $user['id'];
        jsonSuccess([
            'user' => $user,
            'profile' => getUserProfile($pdo, $userId),
            'preferences' => getUserPreferences($pdo, $userId),
            'csrf_token' => getCsrfToken(),
        ], 'Session active.');

    case $subRoute === '/csrf' && $method === 'GET':
        jsonSuccess(['csrf_token' => getCsrfToken()], 'Jeton CSRF généré.');

    case ($subRoute === '/password' && $method === 'PUT') || ($subRoute === '/change-password' && $method === 'POST'):
        $user = requireAuth($pdo);
        changeUserPassword($pdo, (int) $user['id'], getJsonBody());
        jsonSuccess(null, 'Mot de passe mis à jour avec succès.');

    case $subRoute === '/forgot-password' && $method === 'POST':
        $data = requestPasswordReset($pdo, getJsonBody());
        jsonSuccess(
            $data ?: null,
            'Si un compte actif correspond à cette adresse, un jeton de réinitialisation a été généré.'
        );

    case $subRoute === '/reset-password' && $method === 'POST':
        resetUserPassword($pdo, getJsonBody());
        jsonSuccess(null, 'Mot de passe réinitialisé avec succès.');

    default:
        jsonError('Route auth non trouvée ou méthode non autorisée.', 405);
}
