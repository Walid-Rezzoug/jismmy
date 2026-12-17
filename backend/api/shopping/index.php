<?php
/**
 * Shopping List Endpoints (/api/shopping-list/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/ShoppingService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case $subRoute === '/' && $method === 'GET':
        jsonSuccess(getActiveShoppingList($pdo, $userId), 'Liste de courses récupérée.');

    case $subRoute === '/generate' && $method === 'POST':
        $lang = (string) ($user['preferred_language'] ?? 'fr');
        $list = generateShoppingListFromMealPlan($pdo, $userId, $lang);
        jsonSuccess($list, 'Liste de courses générée depuis le plan 7 jours.', 201);

    case $subRoute === '/' && $method === 'POST':
        $list = addManualShoppingItem($pdo, $userId, getJsonBody());
        jsonSuccess($list, 'Article ajouté à la liste.', 201);

    case preg_match('#^/item/(\d+)$#', $subRoute, $m) === 1 && $method === 'PUT':
        $list = updateShoppingListItem($pdo, $userId, (int) $m[1], getJsonBody());
        jsonSuccess($list, 'Article mis à jour.');

    case preg_match('#^/item/(\d+)$#', $subRoute, $m) === 1 && $method === 'DELETE':
        $list = deleteShoppingListItem($pdo, $userId, (int) $m[1]);
        jsonSuccess($list, 'Article supprimé.');

    default:
        jsonError('Route liste de courses non trouvée ou méthode non autorisée.', 405);
}
