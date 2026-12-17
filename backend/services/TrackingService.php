<?php
/**
 * Daily Food Tracking & Weekly Calorie Analytics Service
 */

declare(strict_types=1);

require_once __DIR__ . '/NutritionCalculator.php';
require_once __DIR__ . '/FoodService.php';

const VALID_TRACKING_SLOTS = [
    'breakfast',
    'morning_snack',
    'lunch',
    'afternoon_snack',
    'dinner',
    'evening_snack',
];

function getDailyTrackingSummary(PDO $pdo, int $userId, ?string $date = null): array
{
    $logDate = ($date !== null && isValidIsoDate($date)) ? $date : date('Y-m-d');

    $stmt = $pdo->prepare(
        'SELECT fl.*, f.name_fr, f.name_en, f.name_ar
         FROM daily_food_logs fl
         INNER JOIN foods f ON f.id = fl.food_id
         WHERE fl.user_id = ? AND fl.log_date = ?
         ORDER BY FIELD(fl.meal_slot, \'breakfast\', \'morning_snack\', \'lunch\', \'afternoon_snack\', \'dinner\', \'evening_snack\'), fl.id ASC'
    );
    $stmt->execute([$userId, $logDate]);
    $entries = $stmt->fetchAll();

    $consumed = [
        'calories' => 0.0,
        'protein_g' => 0.0,
        'carbs_g' => 0.0,
        'fat_g' => 0.0,
        'fiber_g' => 0.0,
    ];

    foreach ($entries as &$entry) {
        $entry['id'] = (int) $entry['id'];
        $entry['user_id'] = (int) $entry['user_id'];
        $entry['food_id'] = (int) $entry['food_id'];
        $entry['quantity_g'] = (float) $entry['quantity_g'];
        $entry['calories'] = (float) $entry['calories'];
        $entry['protein_g'] = (float) $entry['protein_g'];
        $entry['carbs_g'] = (float) $entry['carbs_g'];
        $entry['fat_g'] = (float) $entry['fat_g'];
        $entry['fiber_g'] = (float) $entry['fiber_g'];

        $consumed['calories'] += $entry['calories'];
        $consumed['protein_g'] += $entry['protein_g'];
        $consumed['carbs_g'] += $entry['carbs_g'];
        $consumed['fat_g'] += $entry['fat_g'];
        $consumed['fiber_g'] += $entry['fiber_g'];
    }

    foreach ($consumed as $k => $v) {
        $consumed[$k] = round($v, 2);
    }

    $targets = getActiveNutritionTarget($pdo, $userId);
    $remaining = null;
    if ($targets) {
        $remaining = [
            'calories' => round(max(0.0, (float) $targets['calorie_target'] - $consumed['calories']), 2),
            'protein_g' => round(max(0.0, (float) $targets['protein_g'] - $consumed['protein_g']), 2),
            'carbs_g' => round(max(0.0, (float) $targets['carbs_g'] - $consumed['carbs_g']), 2),
            'fat_g' => round(max(0.0, (float) $targets['fat_g'] - $consumed['fat_g']), 2),
        ];
    }

    return [
        'date' => $logDate,
        'consumed' => $consumed,
        'targets' => $targets,
        'remaining' => $remaining,
        'entries' => $entries,
    ];
}

function addFoodLogEntry(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['food_id', 'quantity_g']);

    $foodId = (int) $payload['food_id'];
    $quantityG = (float) $payload['quantity_g'];
    if ($quantityG < 1 || $quantityG > 5000) {
        throw new InvalidArgumentException('La quantité doit être comprise entre 1 et 5000 g.');
    }

    $logDate = (string) ($payload['log_date'] ?? date('Y-m-d'));
    if (!isValidIsoDate($logDate)) {
        throw new InvalidArgumentException('Date invalide (format YYYY-MM-DD requis).');
    }

    $mealSlot = (string) ($payload['meal_slot'] ?? 'lunch');
    if (!in_array($mealSlot, VALID_TRACKING_SLOTS, true)) {
        throw new InvalidArgumentException('Créneau de repas invalide.');
    }

    $food = getFoodById($pdo, $foodId);
    if (!$food) {
        throw new RuntimeException('Aliment introuvable.', 404);
    }

    $requestedState = isset($payload['cooking_state']) ? (string) $payload['cooking_state'] : null;
    $macros = calculateFoodMacrosForQuantity($food, $quantityG, $requestedState);
    $notes = sanitizeString((string) ($payload['notes'] ?? ''), 255) ?: null;

    $stmt = $pdo->prepare(
        'INSERT INTO daily_food_logs (
            user_id, food_id, log_date, meal_slot, quantity_g, cooking_state,
            calories, protein_g, carbs_g, fat_g, fiber_g, notes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        $foodId,
        $logDate,
        $mealSlot,
        $quantityG,
        $macros['cooking_state'],
        $macros['calories'],
        $macros['protein_g'],
        $macros['carbs_g'],
        $macros['fat_g'],
        $macros['fiber_g'],
        $notes,
    ]);

    return getDailyTrackingSummary($pdo, $userId, $logDate);
}

function updateFoodLogEntry(PDO $pdo, int $userId, int $logId, array $payload): array
{
    $stmt = $pdo->prepare('SELECT * FROM daily_food_logs WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$logId, $userId]);
    $entry = $stmt->fetch();
    if (!$entry) {
        throw new RuntimeException('Entrée introuvable ou accès refusé.', 404);
    }

    $food = getFoodById($pdo, (int) $entry['food_id']);
    if (!$food) {
        throw new RuntimeException('Aliment associé introuvable.', 404);
    }

    $quantityG = isset($payload['quantity_g']) ? (float) $payload['quantity_g'] : (float) $entry['quantity_g'];
    if ($quantityG < 1 || $quantityG > 5000) {
        throw new InvalidArgumentException('La quantité doit être comprise entre 1 et 5000 g.');
    }

    $mealSlot = isset($payload['meal_slot']) ? (string) $payload['meal_slot'] : (string) $entry['meal_slot'];
    if (!in_array($mealSlot, VALID_TRACKING_SLOTS, true)) {
        throw new InvalidArgumentException('Créneau de repas invalide.');
    }

    $state = isset($payload['cooking_state']) ? (string) $payload['cooking_state'] : (string) $entry['cooking_state'];
    $macros = calculateFoodMacrosForQuantity($food, $quantityG, $state);
    $notes = array_key_exists('notes', $payload)
        ? (sanitizeString((string) $payload['notes'], 255) ?: null)
        : $entry['notes'];

    $pdo->prepare(
        'UPDATE daily_food_logs SET
            meal_slot = ?, quantity_g = ?, cooking_state = ?,
            calories = ?, protein_g = ?, carbs_g = ?, fat_g = ?, fiber_g = ?, notes = ?
         WHERE id = ? AND user_id = ?'
    )->execute([
        $mealSlot,
        $quantityG,
        $macros['cooking_state'],
        $macros['calories'],
        $macros['protein_g'],
        $macros['carbs_g'],
        $macros['fat_g'],
        $macros['fiber_g'],
        $notes,
        $logId,
        $userId,
    ]);

    return getDailyTrackingSummary($pdo, $userId, (string) $entry['log_date']);
}

function deleteFoodLogEntry(PDO $pdo, int $userId, int $logId): array
{
    $stmt = $pdo->prepare('SELECT log_date FROM daily_food_logs WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$logId, $userId]);
    $entry = $stmt->fetch();
    if (!$entry) {
        throw new RuntimeException('Entrée introuvable ou accès refusé.', 404);
    }

    $pdo->prepare('DELETE FROM daily_food_logs WHERE id = ? AND user_id = ?')->execute([$logId, $userId]);
    return getDailyTrackingSummary($pdo, $userId, (string) $entry['log_date']);
}

function getWeeklyCaloriesSeries(PDO $pdo, int $userId): array
{
    $startDate = date('Y-m-d', strtotime('-6 days'));
    $endDate = date('Y-m-d');

    $stmt = $pdo->prepare(
        'SELECT log_date, COALESCE(SUM(calories), 0) AS total_calories
         FROM daily_food_logs
         WHERE user_id = ? AND log_date BETWEEN ? AND ?
         GROUP BY log_date'
    );
    $stmt->execute([$userId, $startDate, $endDate]);

    $byDate = [];
    foreach ($stmt->fetchAll() as $row) {
        $byDate[$row['log_date']] = round((float) $row['total_calories'], 0);
    }

    $series = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $series[] = [
            'date' => $d,
            'calories' => $byDate[$d] ?? 0,
        ];
    }

    return $series;
}
