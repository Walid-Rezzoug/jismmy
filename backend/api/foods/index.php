<?php
/**
 * Foods Database & External API Endpoints (/api/foods/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/FoodService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case $subRoute === '/categories' && $method === 'GET':
        jsonSuccess(getFoodCategories($pdo), 'Catégories alimentaires.');

    case ($subRoute === '/search' || $subRoute === '/') && $method === 'GET':
        $q = (string) ($_GET['q'] ?? '');
        $categoryId = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int) $_GET['category_id'] : null;
        $includeExternal = !isset($_GET['external']) || $_GET['external'] === '1' || $_GET['external'] === 'true';
        jsonSuccess(searchFoodsCombined($pdo, $q, $categoryId, $includeExternal), 'Résultats alimentaires.');

    case preg_match('#^/(\d+)$#', $subRoute, $m) === 1 && $method === 'GET':
        $food = getFoodById($pdo, (int) $m[1]);
        if (!$food) {
            jsonError('Aliment introuvable.', 404);
        }
        jsonSuccess($food, 'Détail aliment.');

    case $subRoute === '/import' && $method === 'POST':
        $imported = importExternalFood($pdo, $userId, getJsonBody());
        jsonSuccess($imported, 'Aliment importé avec succès.', 201);

    case $subRoute === '/' && $method === 'POST':
        $created = createUserCustomFood($pdo, $userId, getJsonBody());
        jsonSuccess($created, 'Aliment personnalisé créé avec succès.', 201);

    default:
        jsonError('Route aliments non trouvée ou méthode non autorisée.', 405);
}
