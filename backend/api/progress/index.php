<?php
/**
 * Progress Tracking Endpoints (/api/progress/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/ProgressService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case ($subRoute === '/history' || $subRoute === '/') && $method === 'GET':
        jsonSuccess(getProgressHistoryAndEvaluation($pdo, $userId), 'Historique de progression récupéré.');

    case ($subRoute === '/weight' || $subRoute === '/') && $method === 'POST':
        $result = recordWeightAndProgress($pdo, $userId, getJsonBody());
        jsonSuccess($result, 'Mesure de poids enregistrée.', 201);

    case $subRoute === '/waist' && $method === 'POST':
        $result = recordWaistMeasurement($pdo, $userId, getJsonBody());
        jsonSuccess($result, 'Tour de taille enregistré.', 201);

    case $subRoute === '/reports' && $method === 'GET':
        jsonSuccess(getWeeklyProgressReports($pdo, $userId), 'Rapports hebdomadaires récupérés.');

    default:
        jsonError('Route progression non trouvée ou méthode non autorisée.', 405);
}
