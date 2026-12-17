<?php
/**
 * Daily Food Tracking Endpoints (/api/tracking/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/TrackingService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case ($subRoute === '/daily' || $subRoute === '/') && $method === 'GET':
        $date = isset($_GET['date']) ? (string) $_GET['date'] : null;
        jsonSuccess(getDailyTrackingSummary($pdo, $userId, $date), 'Suivi quotidien récupéré.');

    case ($subRoute === '/food' || $subRoute === '/') && $method === 'POST':
        $summary = addFoodLogEntry($pdo, $userId, getJsonBody());
        jsonSuccess($summary, 'Aliment ajouté au journal.', 201);

    case preg_match('#^/food/(\d+)$#', $subRoute, $m) === 1 && $method === 'PUT':
        $summary = updateFoodLogEntry($pdo, $userId, (int) $m[1], getJsonBody());
        jsonSuccess($summary, 'Entrée mise à jour.');

    case preg_match('#^/food/(\d+)$#', $subRoute, $m) === 1 && $method === 'DELETE':
        $summary = deleteFoodLogEntry($pdo, $userId, (int) $m[1]);
        jsonSuccess($summary, 'Entrée supprimée.');

    default:
        jsonError('Route suivi non trouvée ou méthode non autorisée.', 405);
}
