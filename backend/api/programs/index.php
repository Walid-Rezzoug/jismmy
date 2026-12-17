<?php
/**
 * Meal Plans, Meal CRUD & Food Substitutions Endpoints (/api/programs/*, /api/meals/*, /api/nutrition/meal-plan)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/MealPlanGenerator.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case $subRoute === '/meal-plan' && $method === 'GET':
        $plan = getFormattedActiveMealPlan($pdo, $userId);
        jsonSuccess($plan, 'Plan alimentaire actif récupéré.');

    case $subRoute === '/meal-plan' && $method === 'POST':
        $plan = generateSevenDayMealPlan($pdo, $userId, getJsonBody());
        jsonSuccess($plan, 'Plan alimentaire 7 jours généré avec succès.', 201);

    case $subRoute === '/meal-plan' && $method === 'PUT':
        $plan = updateMealPlanDetails($pdo, $userId, getJsonBody());
        jsonSuccess($plan, 'Plan alimentaire mis à jour.');

    case preg_match('#^/substitutes/(\d+)$#', $subRoute, $m) === 1 && $method === 'GET':
        $subs = getMealItemSubstitutes($pdo, $userId, (int) $m[1]);
        jsonSuccess($subs, 'Substitutions compatibles trouvées.');

    case $subRoute === '/substitute' && $method === 'POST':
        $payload = getJsonBody();
        requireFields($payload, ['meal_item_id', 'new_food_id']);
        $updatedPlan = substituteMealItem($pdo, $userId, (int) $payload['meal_item_id'], (int) $payload['new_food_id']);
        jsonSuccess($updatedPlan, 'Aliment remplacé avec succès.');

    case $subRoute === '/' && $method === 'GET':
        $date = isset($_GET['date']) ? (string) $_GET['date'] : null;
        jsonSuccess(listUserMeals($pdo, $userId, $date), 'Repas récupérés.');

    case $subRoute === '/' && $method === 'POST':
        $created = createCustomMeal($pdo, $userId, getJsonBody());
        jsonSuccess($created, 'Repas créé avec succès.', 201);

    case preg_match('#^/(\d+)$#', $subRoute, $m) === 1 && $method === 'PUT':
        $updated = updateCustomMeal($pdo, $userId, (int) $m[1], getJsonBody());
        jsonSuccess($updated, 'Repas mis à jour.');

    case preg_match('#^/(\d+)$#', $subRoute, $m) === 1 && $method === 'DELETE':
        deleteCustomMeal($pdo, $userId, (int) $m[1]);
        jsonSuccess(null, 'Repas supprimé.');

    default:
        jsonError('Route programme/repas non trouvée ou méthode non autorisée.', 405);
}
