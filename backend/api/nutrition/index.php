<?php
/**
 * Nutrition Calculation & Targets Endpoints (/api/nutrition/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/NutritionCalculator.php';
require_once dirname(__DIR__, 2) . '/services/UserService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case $subRoute === '/calculate' && $method === 'POST':
        $payload = getJsonBody();
        if (empty($payload['age']) || empty($payload['height_cm'])) {
            $profile = getUserProfile($pdo, $userId);
            if ($profile) {
                $payload = array_merge([
                    'age' => $profile['age'],
                    'biological_sex' => $profile['biological_sex'],
                    'height_cm' => $profile['height_cm'],
                    'weight_kg' => $profile['current_weight_kg'],
                    'activity_level' => $profile['activity_level'],
                    'goal' => $profile['goal'],
                    'body_type_self_desc' => $profile['body_type_self_desc'],
                    'is_pregnant' => $profile['is_pregnant'],
                    'medical_conditions' => $profile['medical_conditions'],
                ], $payload);
            }
        }
        $save = !empty($payload['save']);
        $result = calculateAndSaveNutritionTargets($pdo, $userId, $payload, $save);
        jsonSuccess($result, $save ? 'Besoins calculés et enregistrés.' : 'Calcul nutritionnel effectué.');

    case $subRoute === '/targets' && $method === 'GET':
        $target = getActiveNutritionTarget($pdo, $userId);
        jsonSuccess($target, 'Cibles nutritionnelles actives récupérées.');

    default:
        jsonError('Route nutrition non trouvée ou méthode non autorisée.', 405);
}
