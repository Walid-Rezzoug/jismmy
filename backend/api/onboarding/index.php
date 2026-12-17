<?php
/**
 * Onboarding Questionnaire Endpoints (/api/onboarding/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/UserService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

if ($method === 'GET' && ($subRoute === '/' || $subRoute === '/profile')) {
    $state = getOnboardingState($pdo, $userId);
    jsonSuccess($state, 'État du questionnaire récupéré.');
}

if (($method === 'POST' || $method === 'PUT') && in_array($subRoute, ['/', '/save', '/update'], true)) {
    $result = saveOnboardingAndComputeTargets($pdo, $userId, getJsonBody());
    jsonSuccess($result, 'Questionnaire enregistré et objectifs calculés.');
}

jsonError('Route onboarding non trouvée ou méthode non autorisée.', 405);
