<?php
/**
 * Personalized 7-Day Meal Plan Generator, Optimizer, CRUD & Substitution Engine
 */

declare(strict_types=1);

require_once __DIR__ . '/UserService.php';
require_once __DIR__ . '/NutritionCalculator.php';
require_once __DIR__ . '/FoodService.php';

const MEAL_SLOT_META = [
    'breakfast' => [
        'fr' => 'Petit-déjeuner',
        'en' => 'Breakfast',
        'ar' => 'الفطور',
        'default_time' => '08:00:00',
    ],
    'morning_snack' => [
        'fr' => 'Collation matin',
        'en' => 'Morning Snack',
        'ar' => 'وجبة خفيفة صباحية',
        'default_time' => '10:30:00',
    ],
    'lunch' => [
        'fr' => 'Déjeuner',
        'en' => 'Lunch',
        'ar' => 'الغداء',
        'default_time' => '13:00:00',
    ],
    'afternoon_snack' => [
        'fr' => 'Collation après-midi',
        'en' => 'Afternoon Snack',
        'ar' => 'وجبة خفيفة مسائية',
        'default_time' => '16:30:00',
    ],
    'dinner' => [
        'fr' => 'Dîner',
        'en' => 'Dinner',
        'ar' => 'العشاء',
        'default_time' => '20:00:00',
    ],
    'evening_snack' => [
        'fr' => 'Collation soir',
        'en' => 'Evening Snack',
        'ar' => 'وجبة خفيفة ليلية',
        'default_time' => '22:00:00',
    ],
];

function getExcludedCategorySlugs(?array $preferences): array
{
    if (!$preferences) {
        return [];
    }

    $excluded = array_merge(
        $preferences['allergies'] ?? [],
        $preferences['forbidden_foods'] ?? []
    );

    $restrictions = $preferences['dietary_restrictions'] ?? [];
    if (in_array('vegetarian', $restrictions, true)) {
        $excluded = array_merge($excluded, ['chicken', 'meat', 'fish']);
    }
    if (in_array('vegan', $restrictions, true)) {
        $excluded = array_merge($excluded, ['chicken', 'meat', 'fish', 'eggs', 'dairy']);
    }
    if (in_array('dairy_free', $restrictions, true)) {
        $excluded[] = 'dairy';
    }
    if (in_array('gluten_free', $restrictions, true)) {
        $excluded = array_merge($excluded, ['bread', 'pasta']);
    }

    return array_values(array_unique(array_map('strtolower', $excluded)));
}

function getCompatibleFoodsForUser(PDO $pdo, ?array $preferences): array
{
    $stmt = $pdo->query(
        'SELECT f.*, fc.slug AS category_slug
         FROM foods f
         INNER JOIN food_categories fc ON fc.id = f.category_id
         WHERE f.is_verified = 1
         ORDER BY f.id ASC'
    );
    $all = $stmt->fetchAll();

    $excludedSlugs = getExcludedCategorySlugs($preferences);
    $dislikedSlugs = array_map('strtolower', $preferences['disliked_foods'] ?? []);
    $likedSlugs = array_map('strtolower', $preferences['liked_foods'] ?? []);
    $restrictions = $preferences['dietary_restrictions'] ?? [];
    $country = strtolower((string) ($preferences['country'] ?? 'algeria'));

    $strictFiltered = [];
    foreach ($all as $row) {
        $slug = strtolower((string) $row['category_slug']);
        if (in_array($slug, $excludedSlugs, true)) {
            continue;
        }
        // Avoid raw-only duplicates when cooked equivalent exists for clear meal planning
        if (in_array((int) $row['id'], [1, 3, 5, 11, 18, 22, 25, 26], true)) {
            continue;
        }
        if (in_array('halal', $restrictions, true)) {
            $nameLower = strtolower($row['name_fr'] . ' ' . $row['name_en']);
            if (str_contains($nameLower, 'porc') || str_contains($nameLower, 'pork') || str_contains($nameLower, 'bacon')) {
                continue;
            }
        }
        $strictFiltered[] = formatFoodRow($row);
    }

    $preferredPool = array_values(array_filter(
        $strictFiltered,
        static fn(array $f): bool => !in_array(strtolower((string) $f['category_slug']), $dislikedSlugs, true)
    ));

    if (count($preferredPool) < 8) {
        $preferredPool = $strictFiltered;
    }

    $currency = strtoupper((string) ($preferences['currency'] ?? 'DZD'));
    $dailyBudget = $preferences['daily_budget'] ?? null;
    $isTightBudget = $dailyBudget !== null && (
        ($currency === 'DZD' && $dailyBudget <= 900) ||
        (in_array($currency, ['EUR', 'USD'], true) && $dailyBudget <= 8)
    );

    usort($preferredPool, static function (array $a, array $b) use ($likedSlugs, $isTightBudget, $country): int {
        $scoreA = in_array(strtolower((string) $a['category_slug']), $likedSlugs, true) ? 3 : 0;
        $scoreB = in_array(strtolower((string) $b['category_slug']), $likedSlugs, true) ? 3 : 0;
        if ($isTightBudget) {
            $scoreA += ($a['budget_tier'] === 'low') ? 2 : 0;
            $scoreB += ($b['budget_tier'] === 'low') ? 2 : 0;
        }
        if (is_array($a['region_tags'] ?? null) && in_array($country, $a['region_tags'], true)) {
            $scoreA += 1;
        }
        if (is_array($b['region_tags'] ?? null) && in_array($country, $b['region_tags'], true)) {
            $scoreB += 1;
        }
        return $scoreB <=> $scoreA;
    });

    return $preferredPool;
}

function pickFoodBySlugs(array $pool, array $slugs, int $seed, array $fallbackSlugs = []): ?array
{
    $candidates = array_values(array_filter(
        $pool,
        static fn(array $f): bool => in_array((string) $f['category_slug'], $slugs, true)
    ));

    if ($candidates === [] && $fallbackSlugs !== []) {
        $candidates = array_values(array_filter(
            $pool,
            static fn(array $f): bool => in_array((string) $f['category_slug'], $fallbackSlugs, true)
        ));
    }

    if ($candidates === []) {
        return null;
    }

    return $candidates[$seed % count($candidates)];
}

function inferSubstituteGroup(string $categorySlug): string
{
    return match ($categorySlug) {
        'chicken', 'meat', 'fish', 'eggs', 'legumes' => 'protein',
        'rice', 'pasta', 'potatoes', 'bread' => 'carb',
        'dairy' => 'dairy',
        'vegetables' => 'vegetable',
        'fruits' => 'fruit',
        'nuts' => 'fat',
        default => 'general',
    };
}

function buildScaledMealItem(array $food, float $targetKcal, ?string $groupOverride = null): array
{
    $kcalPer100 = max(15.0, (float) $food['calories_per_100g']);
    $rawGrams = ($targetKcal / $kcalPer100) * 100.0;

    $minG = ($food['category_slug'] === 'nuts' || (int) $food['id'] === 48) ? 10.0 : 40.0;
    $maxG = ($food['category_slug'] === 'nuts' || (int) $food['id'] === 48) ? 55.0 : 420.0;
    $grams = max($minG, min($maxG, round($rawGrams / 5.0) * 5.0));

    $macros = calculateFoodMacrosForQuantity($food, $grams, (string) $food['cooking_state']);
    return [
        'food' => $food,
        'food_id' => (int) $food['id'],
        'quantity_g' => $grams,
        'cooking_state' => $macros['cooking_state'],
        'calories' => $macros['calories'],
        'protein_g' => $macros['protein_g'],
        'carbs_g' => $macros['carbs_g'],
        'fat_g' => $macros['fat_g'],
        'fiber_g' => $macros['fiber_g'],
        'substitute_group' => $groupOverride ?? inferSubstituteGroup((string) $food['category_slug']),
    ];
}

/**
 * Optimize a day's generated meal items so total daily calories stay within +-3% of target.
 */
function optimizeDayMealItems(array &$dayMeals, float $dailyTargetKcal): void
{
    $totalKcal = 0.0;
    foreach ($dayMeals as $meal) {
        foreach ($meal['items'] as $it) {
            $totalKcal += $it['calories'];
        }
    }

    if ($totalKcal <= 0.0 || abs($totalKcal - $dailyTargetKcal) <= ($dailyTargetKcal * 0.03)) {
        return;
    }

    $scale = max(0.70, min(1.35, $dailyTargetKcal / $totalKcal));

    foreach ($dayMeals as &$meal) {
        foreach ($meal['items'] as &$it) {
            $food = $it['food'];
            $minG = ($food['category_slug'] === 'nuts' || (int) $food['id'] === 48) ? 5.0 : 30.0;
            $maxG = ($food['category_slug'] === 'nuts' || (int) $food['id'] === 48) ? 65.0 : 480.0;
            $newGrams = max($minG, min($maxG, round(($it['quantity_g'] * $scale) / 5.0) * 5.0));
            $macros = calculateFoodMacrosForQuantity($food, $newGrams, $it['cooking_state']);
            $it['quantity_g'] = $newGrams;
            $it['calories'] = $macros['calories'];
            $it['protein_g'] = $macros['protein_g'];
            $it['carbs_g'] = $macros['carbs_g'];
            $it['fat_g'] = $macros['fat_g'];
            $it['fiber_g'] = $macros['fiber_g'];
        }
    }
}

function recalculateMealTotals(PDO $pdo, int $mealId): void
{
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(calories), 0) AS c,
                COALESCE(SUM(protein_g), 0) AS p,
                COALESCE(SUM(carbs_g), 0) AS ch,
                COALESCE(SUM(fat_g), 0) AS f
         FROM meal_items WHERE meal_id = ?'
    );
    $stmt->execute([$mealId]);
    $sums = $stmt->fetch();

    $pdo->prepare(
        'UPDATE meals SET total_calories = ?, total_protein_g = ?, total_carbs_g = ?, total_fat_g = ? WHERE id = ?'
    )->execute([
        round((float) $sums['c'], 2),
        round((float) $sums['p'], 2),
        round((float) $sums['ch'], 2),
        round((float) $sums['f'], 2),
        $mealId,
    ]);
}

function generateSevenDayMealPlan(PDO $pdo, int $userId, array $options = []): array
{
    $profile = getUserProfile($pdo, $userId);
    $preferences = getUserPreferences($pdo, $userId);
    $target = getActiveNutritionTarget($pdo, $userId);

    if (!$target && $profile) {
        $target = calculateAndSaveNutritionTargets($pdo, $userId, [
            'age' => $profile['age'],
            'biological_sex' => $profile['biological_sex'],
            'height_cm' => $profile['height_cm'],
            'weight_kg' => $profile['current_weight_kg'],
            'activity_level' => $profile['activity_level'],
            'goal' => $profile['goal'],
            'body_type_self_desc' => $profile['body_type_self_desc'],
            'is_pregnant' => $profile['is_pregnant'],
            'medical_conditions' => $profile['medical_conditions'],
        ], true);
    }

    if (!$target) {
        throw new RuntimeException('Veuillez d’abord compléter le questionnaire ou calculer vos cibles nutritionnelles.', 422);
    }

    $pool = getCompatibleFoodsForUser($pdo, $preferences);
    if (count($pool) < 4) {
        throw new RuntimeException('Trop peu d’aliments compatibles avec vos restrictions actuelles.', 422);
    }

    $mealsPerDay = (int) ($options['meals_per_day'] ?? ($preferences['meals_per_day'] ?? 4));
    $mealsPerDay = max(3, min(6, $mealsPerDay));

    $slotDistribution = match ($mealsPerDay) {
        3 => ['breakfast' => 0.28, 'lunch' => 0.40, 'dinner' => 0.32],
        5 => ['breakfast' => 0.22, 'morning_snack' => 0.10, 'lunch' => 0.33, 'afternoon_snack' => 0.10, 'dinner' => 0.25],
        6 => ['breakfast' => 0.20, 'morning_snack' => 0.10, 'lunch' => 0.30, 'afternoon_snack' => 0.10, 'dinner' => 0.22, 'evening_snack' => 0.08],
        default => ['breakfast' => 0.25, 'lunch' => 0.35, 'afternoon_snack' => 0.12, 'dinner' => 0.28],
    };

    $preferredTimes = $preferences['preferred_meal_times'] ?? [];
    $dailyCalories = (float) $target['calorie_target'];
    $startDate = date('Y-m-d');
    $endDate = date('Y-m-d', strtotime('+6 days'));

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE weekly_meal_plans SET status = \'archived\' WHERE user_id = ? AND status = \'active\'')
            ->execute([$userId]);

        $planStmt = $pdo->prepare(
            'INSERT INTO weekly_meal_plans (user_id, nutrition_target_id, title, start_date, end_date, goal, daily_calorie_target, status, generation_meta)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'active\', ?)'
        );
        $planStmt->execute([
            $userId,
            $target['id'] ?? null,
            'Plan personnalisé 7 jours (' . $target['calorie_target'] . ' kcal)',
            $startDate,
            $endDate,
            $target['goal'],
            $target['calorie_target'],
            json_encode([
                'meals_per_day' => $mealsPerDay,
                'excluded_categories' => getExcludedCategorySlugs($preferences),
                'generated_at' => date(DATE_ATOM),
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $planId = (int) $pdo->lastInsertId();

        $mealStmt = $pdo->prepare(
            'INSERT INTO meals (meal_plan_id, day_number, meal_date, meal_slot, meal_name_fr, meal_name_en, meal_name_ar, recommended_time)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $itemStmt = $pdo->prepare(
            'INSERT INTO meal_items (meal_id, food_id, quantity_g, cooking_state, calories, protein_g, carbs_g, fat_g, fiber_g, substitute_group)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        for ($day = 1; $day <= 7; $day++) {
            $mealDate = date('Y-m-d', strtotime('+' . ($day - 1) . ' days'));
            $dayMeals = [];

            foreach ($slotDistribution as $slot => $ratio) {
                $slotKcal = $dailyCalories * $ratio;
                $meta = MEAL_SLOT_META[$slot];
                $time = $meta['default_time'];
                if (!empty($preferredTimes[$slot]) && preg_match('/^\d{2}:\d{2}$/', (string) $preferredTimes[$slot])) {
                    $time = $preferredTimes[$slot] . ':00';
                }

                $itemsToInsert = [];
                if ($slot === 'breakfast') {
                    $pFood = pickFoodBySlugs($pool, ['eggs', 'dairy'], $day, ['legumes', 'chicken']);
                    $cFood = pickFoodBySlugs($pool, ['rice', 'bread'], $day, ['fruits', 'potatoes']);
                    $fFood = pickFoodBySlugs($pool, ['fruits'], $day, ['dairy']);
                    $fatFood = pickFoodBySlugs($pool, ['nuts'], $day);

                    if ($pFood) $itemsToInsert[] = buildScaledMealItem($pFood, $slotKcal * 0.35, 'protein');
                    if ($cFood) $itemsToInsert[] = buildScaledMealItem($cFood, $slotKcal * 0.38, 'carb');
                    if ($fFood) $itemsToInsert[] = buildScaledMealItem($fFood, $slotKcal * 0.15, 'fruit');
                    if ($fatFood) $itemsToInsert[] = buildScaledMealItem($fatFood, $slotKcal * 0.12, 'fat');
                } elseif ($slot === 'lunch' || $slot === 'dinner') {
                    $seedOffset = $slot === 'lunch' ? $day : $day + 3;
                    $pFood = pickFoodBySlugs($pool, ['chicken', 'fish', 'meat', 'legumes', 'eggs'], $seedOffset, ['dairy']);
                    $cFood = pickFoodBySlugs($pool, ['rice', 'pasta', 'potatoes', 'legumes', 'bread'], $seedOffset, ['fruits']);
                    $vFood = pickFoodBySlugs($pool, ['vegetables'], $seedOffset, ['fruits']);
                    $fatFood = pickFoodBySlugs($pool, ['nuts'], $seedOffset);

                    if ($pFood) $itemsToInsert[] = buildScaledMealItem($pFood, $slotKcal * 0.38, 'protein');
                    if ($cFood) $itemsToInsert[] = buildScaledMealItem($cFood, $slotKcal * 0.38, 'carb');
                    if ($vFood) $itemsToInsert[] = buildScaledMealItem($vFood, $slotKcal * 0.10, 'vegetable');
                    if ($fatFood) $itemsToInsert[] = buildScaledMealItem($fatFood, $slotKcal * 0.14, 'fat');
                } else {
                    $seedOffset = $day + ($slot === 'morning_snack' ? 1 : 2);
                    $dFood = pickFoodBySlugs($pool, ['dairy', 'eggs'], $seedOffset, ['legumes', 'fruits']);
                    $fFood = pickFoodBySlugs($pool, ['fruits'], $seedOffset, ['bread']);
                    $nFood = pickFoodBySlugs($pool, ['nuts'], $seedOffset);

                    if ($dFood) $itemsToInsert[] = buildScaledMealItem($dFood, $slotKcal * 0.42, 'dairy');
                    if ($fFood) $itemsToInsert[] = buildScaledMealItem($fFood, $slotKcal * 0.35, 'fruit');
                    if ($nFood) $itemsToInsert[] = buildScaledMealItem($nFood, $slotKcal * 0.23, 'fat');
                }

                if ($itemsToInsert === []) {
                    $fallback = $pool[$day % count($pool)];
                    $itemsToInsert[] = buildScaledMealItem($fallback, $slotKcal);
                }

                $dayMeals[] = [
                    'slot' => $slot,
                    'meta' => $meta,
                    'time' => $time,
                    'items' => $itemsToInsert,
                ];
            }

            // Calorie optimization pass for this day
            optimizeDayMealItems($dayMeals, $dailyCalories);

            foreach ($dayMeals as $dm) {
                $mealStmt->execute([
                    $planId,
                    $day,
                    $mealDate,
                    $dm['slot'],
                    $dm['meta']['fr'],
                    $dm['meta']['en'],
                    $dm['meta']['ar'],
                    $dm['time'],
                ]);
                $mealId = (int) $pdo->lastInsertId();

                foreach ($dm['items'] as $item) {
                    $itemStmt->execute([
                        $mealId,
                        $item['food_id'],
                        $item['quantity_g'],
                        $item['cooking_state'],
                        $item['calories'],
                        $item['protein_g'],
                        $item['carbs_g'],
                        $item['fat_g'],
                        $item['fiber_g'],
                        $item['substitute_group'],
                    ]);
                }

                recalculateMealTotals($pdo, $mealId);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return getFormattedActiveMealPlan($pdo, $userId) ?? [];
}

function getFormattedActiveMealPlan(PDO $pdo, int $userId): ?array
{
    $planStmt = $pdo->prepare(
        'SELECT id, user_id, nutrition_target_id, title, start_date, end_date, goal, daily_calorie_target, status, created_at
         FROM weekly_meal_plans
         WHERE user_id = ? AND status = \'active\'
         ORDER BY id DESC LIMIT 1'
    );
    $planStmt->execute([$userId]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        return null;
    }

    $plan['id'] = (int) $plan['id'];
    $plan['daily_calorie_target'] = (int) $plan['daily_calorie_target'];

    $mealsStmt = $pdo->prepare(
        'SELECT * FROM meals WHERE meal_plan_id = ? ORDER BY day_number ASC, recommended_time ASC, id ASC'
    );
    $mealsStmt->execute([$plan['id']]);
    $meals = $mealsStmt->fetchAll();

    $mealIds = array_map(static fn(array $m): int => (int) $m['id'], $meals);
    $itemsByMeal = [];

    if ($mealIds !== []) {
        $placeholders = implode(',', array_fill(0, count($mealIds), '?'));
        $itemsStmt = $pdo->prepare(
            "SELECT mi.*, f.name_fr, f.name_en, f.name_ar, f.category_id, fc.slug AS category_slug
             FROM meal_items mi
             INNER JOIN foods f ON f.id = mi.food_id
             LEFT JOIN food_categories fc ON fc.id = f.category_id
             WHERE mi.meal_id IN ($placeholders)
             ORDER BY mi.id ASC"
        );
        $itemsStmt->execute($mealIds);
        foreach ($itemsStmt->fetchAll() as $it) {
            $mid = (int) $it['meal_id'];
            $it['id'] = (int) $it['id'];
            $it['meal_id'] = $mid;
            $it['food_id'] = (int) $it['food_id'];
            $it['quantity_g'] = (float) $it['quantity_g'];
            $it['calories'] = (float) $it['calories'];
            $it['protein_g'] = (float) $it['protein_g'];
            $it['carbs_g'] = (float) $it['carbs_g'];
            $it['fat_g'] = (float) $it['fat_g'];
            $it['fiber_g'] = (float) $it['fiber_g'];
            $itemsByMeal[$mid][] = $it;
        }
    }

    $daysMap = [];
    foreach ($meals as $m) {
        $dayNum = (int) $m['day_number'];
        $mid = (int) $m['id'];
        $m['id'] = $mid;
        $m['day_number'] = $dayNum;
        $m['total_calories'] = (float) $m['total_calories'];
        $m['total_protein_g'] = (float) $m['total_protein_g'];
        $m['total_carbs_g'] = (float) $m['total_carbs_g'];
        $m['total_fat_g'] = (float) $m['total_fat_g'];
        $m['items'] = $itemsByMeal[$mid] ?? [];

        if (!isset($daysMap[$dayNum])) {
            $daysMap[$dayNum] = [
                'day_number' => $dayNum,
                'meal_date' => $m['meal_date'],
                'totals' => ['calories' => 0.0, 'protein_g' => 0.0, 'carbs_g' => 0.0, 'fat_g' => 0.0],
                'meals' => [],
            ];
        }

        $daysMap[$dayNum]['meals'][] = $m;
        $daysMap[$dayNum]['totals']['calories'] = round($daysMap[$dayNum]['totals']['calories'] + $m['total_calories'], 2);
        $daysMap[$dayNum]['totals']['protein_g'] = round($daysMap[$dayNum]['totals']['protein_g'] + $m['total_protein_g'], 2);
        $daysMap[$dayNum]['totals']['carbs_g'] = round($daysMap[$dayNum]['totals']['carbs_g'] + $m['total_carbs_g'], 2);
        $daysMap[$dayNum]['totals']['fat_g'] = round($daysMap[$dayNum]['totals']['fat_g'] + $m['total_fat_g'], 2);
    }

    ksort($daysMap);
    $plan['days'] = array_values($daysMap);
    return $plan;
}

function updateMealPlanDetails(PDO $pdo, int $userId, array $payload): array
{
    $planStmt = $pdo->prepare('SELECT id FROM weekly_meal_plans WHERE user_id = ? AND status = \'active\' ORDER BY id DESC LIMIT 1');
    $planStmt->execute([$userId]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        throw new RuntimeException('Aucun plan alimentaire actif trouvé.', 404);
    }

    if (isset($payload['title'])) {
        $title = sanitizeString((string) $payload['title'], 191);
        if ($title !== '') {
            $pdo->prepare('UPDATE weekly_meal_plans SET title = ? WHERE id = ?')->execute([$title, (int) $plan['id']]);
        }
    }

    if (isset($payload['meal_item_id'], $payload['quantity_g'])) {
        $itemId = (int) $payload['meal_item_id'];
        $qty = max(5.0, min(2000.0, (float) $payload['quantity_g']));
        $stmt = $pdo->prepare(
            'SELECT mi.*, m.id AS meal_id, mp.user_id
             FROM meal_items mi
             INNER JOIN meals m ON m.id = mi.meal_id
             INNER JOIN weekly_meal_plans mp ON mp.id = m.meal_plan_id
             WHERE mi.id = ? LIMIT 1'
        );
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();
        if (!$item || (int) $item['user_id'] !== $userId) {
            throw new RuntimeException('Élément introuvable ou accès refusé.', 404);
        }
        $food = getFoodById($pdo, (int) $item['food_id']);
        if ($food) {
            $state = isset($payload['cooking_state']) ? (string) $payload['cooking_state'] : (string) $item['cooking_state'];
            $macros = calculateFoodMacrosForQuantity($food, $qty, $state);
            $pdo->prepare(
                'UPDATE meal_items SET quantity_g = ?, cooking_state = ?, calories = ?, protein_g = ?, carbs_g = ?, fat_g = ?, fiber_g = ? WHERE id = ?'
            )->execute([$qty, $macros['cooking_state'], $macros['calories'], $macros['protein_g'], $macros['carbs_g'], $macros['fat_g'], $macros['fiber_g'], $itemId]);
            recalculateMealTotals($pdo, (int) $item['meal_id']);
        }
    }

    return getFormattedActiveMealPlan($pdo, $userId) ?? [];
}

function getMealItemSubstitutes(PDO $pdo, int $userId, int $mealItemId): array
{
    $stmt = $pdo->prepare(
        'SELECT mi.*, m.meal_plan_id, mp.user_id, f.category_id, fc.slug AS category_slug
         FROM meal_items mi
         INNER JOIN meals m ON m.id = mi.meal_id
         INNER JOIN weekly_meal_plans mp ON mp.id = m.meal_plan_id
         INNER JOIN foods f ON f.id = mi.food_id
         LEFT JOIN food_categories fc ON fc.id = f.category_id
         WHERE mi.id = ? LIMIT 1'
    );
    $stmt->execute([$mealItemId]);
    $item = $stmt->fetch();

    if (!$item || (int) $item['user_id'] !== $userId) {
        throw new RuntimeException('Élément de repas introuvable ou accès refusé.', 404);
    }

    $preferences = getUserPreferences($pdo, $userId);
    $pool = getCompatibleFoodsForUser($pdo, $preferences);
    $group = (string) ($item['substitute_group'] ?: inferSubstituteGroup((string) ($item['category_slug'] ?? '')));
    $targetKcal = max(30.0, (float) $item['calories']);

    $substitutes = [];
    foreach ($pool as $candidate) {
        if ((int) $candidate['id'] === (int) $item['food_id']) {
            continue;
        }
        $candGroup = inferSubstituteGroup((string) $candidate['category_slug']);
        if ($group !== 'general' && $candGroup !== $group) {
            continue;
        }
        $scaled = buildScaledMealItem($candidate, $targetKcal, $group);
        $substitutes[] = [
            'food' => $candidate,
            'equivalent_quantity_g' => $scaled['quantity_g'],
            'cooking_state' => $scaled['cooking_state'],
            'calories' => $scaled['calories'],
            'protein_g' => $scaled['protein_g'],
            'carbs_g' => $scaled['carbs_g'],
            'fat_g' => $scaled['fat_g'],
        ];
    }

    return array_slice($substitutes, 0, 12);
}

function substituteMealItem(PDO $pdo, int $userId, int $mealItemId, int $newFoodId): array
{
    $stmt = $pdo->prepare(
        'SELECT mi.*, m.id AS meal_id, mp.user_id
         FROM meal_items mi
         INNER JOIN meals m ON m.id = mi.meal_id
         INNER JOIN weekly_meal_plans mp ON mp.id = m.meal_plan_id
         WHERE mi.id = ? LIMIT 1'
    );
    $stmt->execute([$mealItemId]);
    $item = $stmt->fetch();

    if (!$item || (int) $item['user_id'] !== $userId) {
        throw new RuntimeException('Élément de repas introuvable ou accès refusé.', 404);
    }

    $newFood = getFoodById($pdo, $newFoodId);
    if (!$newFood) {
        throw new RuntimeException('Aliment de remplacement introuvable.', 404);
    }

    $preferences = getUserPreferences($pdo, $userId);
    $excludedSlugs = getExcludedCategorySlugs($preferences);
    if (!empty($newFood['category_slug']) && in_array(strtolower((string) $newFood['category_slug']), $excludedSlugs, true)) {
        throw new InvalidArgumentException('Cet aliment entre en conflit avec vos allergies ou restrictions.');
    }

    $scaled = buildScaledMealItem($newFood, max(30.0, (float) $item['calories']), $item['substitute_group'] ?? null);

    $pdo->prepare(
        'UPDATE meal_items SET food_id = ?, quantity_g = ?, cooking_state = ?, calories = ?, protein_g = ?, carbs_g = ?, fat_g = ?, fiber_g = ?
         WHERE id = ?'
    )->execute([
        $newFoodId,
        $scaled['quantity_g'],
        $scaled['cooking_state'],
        $scaled['calories'],
        $scaled['protein_g'],
        $scaled['carbs_g'],
        $scaled['fat_g'],
        $scaled['fiber_g'],
        $mealItemId,
    ]);

    recalculateMealTotals($pdo, (int) $item['meal_id']);
    return getFormattedActiveMealPlan($pdo, $userId) ?? [];
}

function listUserMeals(PDO $pdo, int $userId, ?string $date = null): array
{
    $sql = 'SELECT m.* FROM meals m
            INNER JOIN weekly_meal_plans mp ON mp.id = m.meal_plan_id
            WHERE mp.user_id = ? AND mp.status = \'active\'';
    $params = [$userId];

    if ($date !== null && isValidIsoDate($date)) {
        $sql .= ' AND m.meal_date = ?';
        $params[] = $date;
    }

    $sql .= ' ORDER BY m.day_number ASC, m.recommended_time ASC, m.id ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $meals = $stmt->fetchAll();

    foreach ($meals as &$m) {
        $m['id'] = (int) $m['id'];
        $m['total_calories'] = (float) $m['total_calories'];
        $m['total_protein_g'] = (float) $m['total_protein_g'];
        $m['total_carbs_g'] = (float) $m['total_carbs_g'];
        $m['total_fat_g'] = (float) $m['total_fat_g'];

        $itStmt = $pdo->prepare(
            'SELECT mi.*, f.name_fr, f.name_en, f.name_ar
             FROM meal_items mi
             INNER JOIN foods f ON f.id = mi.food_id
             WHERE mi.meal_id = ? ORDER BY mi.id ASC'
        );
        $itStmt->execute([$m['id']]);
        $m['items'] = $itStmt->fetchAll();
    }

    return $meals;
}

function createCustomMeal(PDO $pdo, int $userId, array $payload): array
{
    $slot = (string) ($payload['meal_slot'] ?? 'lunch');
    if (!array_key_exists($slot, MEAL_SLOT_META)) {
        throw new InvalidArgumentException('Créneau de repas invalide.');
    }
    $mealDate = (string) ($payload['meal_date'] ?? date('Y-m-d'));
    if (!isValidIsoDate($mealDate)) {
        throw new InvalidArgumentException('Date de repas invalide.');
    }

    $meta = MEAL_SLOT_META[$slot];
    $nameFr = sanitizeString((string) ($payload['meal_name_fr'] ?? $meta['fr']), 150) ?: $meta['fr'];
    $nameEn = sanitizeString((string) ($payload['meal_name_en'] ?? $meta['en']), 150) ?: $meta['en'];
    $nameAr = sanitizeString((string) ($payload['meal_name_ar'] ?? $meta['ar']), 150) ?: $meta['ar'];
    $time = (string) ($payload['recommended_time'] ?? $meta['default_time']);
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
        $time = $meta['default_time'];
    } elseif (strlen($time) === 5) {
        $time .= ':00';
    }

    $planStmt = $pdo->prepare('SELECT id FROM weekly_meal_plans WHERE user_id = ? AND status = \'active\' ORDER BY id DESC LIMIT 1');
    $planStmt->execute([$userId]);
    $plan = $planStmt->fetch();

    if (!$plan) {
        $target = getActiveNutritionTarget($pdo, $userId);
        $pdo->prepare(
            'INSERT INTO weekly_meal_plans (user_id, nutrition_target_id, title, start_date, end_date, goal, daily_calorie_target, status)
             VALUES (?, ?, \'Plan personnalisé\', ?, ?, ?, ?, \'active\')'
        )->execute([
            $userId,
            $target['id'] ?? null,
            $mealDate,
            date('Y-m-d', strtotime($mealDate . ' +6 days')),
            $target['goal'] ?? 'maintain',
            $target['calorie_target'] ?? 2000,
        ]);
        $planId = (int) $pdo->lastInsertId();
    } else {
        $planId = (int) $plan['id'];
    }

    $dayNumber = max(1, min(7, (int) ($payload['day_number'] ?? 1)));

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO meals (meal_plan_id, day_number, meal_date, meal_slot, meal_name_fr, meal_name_en, meal_name_ar, recommended_time)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$planId, $dayNumber, $mealDate, $slot, $nameFr, $nameEn, $nameAr, $time]);
        $mealId = (int) $pdo->lastInsertId();

        if (!empty($payload['items']) && is_array($payload['items'])) {
            $itemStmt = $pdo->prepare(
                'INSERT INTO meal_items (meal_id, food_id, quantity_g, cooking_state, calories, protein_g, carbs_g, fat_g, fiber_g, substitute_group)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($payload['items'] as $it) {
                $foodId = (int) ($it['food_id'] ?? 0);
                $qty = max(1.0, min(5000.0, (float) ($it['quantity_g'] ?? 100)));
                $food = getFoodById($pdo, $foodId);
                if (!$food) {
                    throw new InvalidArgumentException("Aliment ID $foodId introuvable.");
                }
                $macros = calculateFoodMacrosForQuantity($food, $qty, $it['cooking_state'] ?? null);
                $itemStmt->execute([
                    $mealId, $foodId, $qty, $macros['cooking_state'],
                    $macros['calories'], $macros['protein_g'], $macros['carbs_g'], $macros['fat_g'], $macros['fiber_g'],
                    inferSubstituteGroup((string) ($food['category_slug'] ?? '')),
                ]);
            }
            recalculateMealTotals($pdo, $mealId);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $stmt = $pdo->prepare('SELECT * FROM meals WHERE id = ? LIMIT 1');
    $stmt->execute([$mealId]);
    $created = $stmt->fetch();
    $created['id'] = (int) $created['id'];
    return $created;
}

function updateCustomMeal(PDO $pdo, int $userId, int $mealId, array $payload): array
{
    $stmt = $pdo->prepare(
        'SELECT m.* FROM meals m
         INNER JOIN weekly_meal_plans mp ON mp.id = m.meal_plan_id
         WHERE m.id = ? AND mp.user_id = ? LIMIT 1'
    );
    $stmt->execute([$mealId, $userId]);
    $meal = $stmt->fetch();
    if (!$meal) {
        throw new RuntimeException('Repas introuvable ou accès refusé.', 404);
    }

    $updates = [];
    $params = [];
    if (isset($payload['meal_slot']) && array_key_exists((string) $payload['meal_slot'], MEAL_SLOT_META)) {
        $updates[] = 'meal_slot = ?';
        $params[] = $payload['meal_slot'];
    }
    if (isset($payload['meal_name_fr'])) {
        $updates[] = 'meal_name_fr = ?';
        $params[] = sanitizeString((string) $payload['meal_name_fr'], 150);
    }
    if (isset($payload['meal_name_en'])) {
        $updates[] = 'meal_name_en = ?';
        $params[] = sanitizeString((string) $payload['meal_name_en'], 150);
    }
    if (isset($payload['recommended_time']) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $payload['recommended_time'])) {
        $t = (string) $payload['recommended_time'];
        $updates[] = 'recommended_time = ?';
        $params[] = strlen($t) === 5 ? $t . ':00' : $t;
    }

    $pdo->beginTransaction();
    try {
        if ($updates !== []) {
            $params[] = $mealId;
            $pdo->prepare('UPDATE meals SET ' . implode(', ', $updates) . ' WHERE id = ?')->execute($params);
        }

        if (isset($payload['items']) && is_array($payload['items'])) {
            $pdo->prepare('DELETE FROM meal_items WHERE meal_id = ?')->execute([$mealId]);
            $itemStmt = $pdo->prepare(
                'INSERT INTO meal_items (meal_id, food_id, quantity_g, cooking_state, calories, protein_g, carbs_g, fat_g, fiber_g, substitute_group)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($payload['items'] as $it) {
                $foodId = (int) ($it['food_id'] ?? 0);
                $qty = max(1.0, min(5000.0, (float) ($it['quantity_g'] ?? 100)));
                $food = getFoodById($pdo, $foodId);
                if (!$food) {
                    throw new InvalidArgumentException("Aliment ID $foodId introuvable.");
                }
                $macros = calculateFoodMacrosForQuantity($food, $qty, $it['cooking_state'] ?? null);
                $itemStmt->execute([
                    $mealId, $foodId, $qty, $macros['cooking_state'],
                    $macros['calories'], $macros['protein_g'], $macros['carbs_g'], $macros['fat_g'], $macros['fiber_g'],
                    inferSubstituteGroup((string) ($food['category_slug'] ?? '')),
                ]);
            }
            recalculateMealTotals($pdo, $mealId);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $refetch = $pdo->prepare('SELECT * FROM meals WHERE id = ? LIMIT 1');
    $refetch->execute([$mealId]);
    $updated = $refetch->fetch();
    $updated['id'] = (int) $updated['id'];
    return $updated;
}

function deleteCustomMeal(PDO $pdo, int $userId, int $mealId): void
{
    $stmt = $pdo->prepare(
        'DELETE m FROM meals m
         INNER JOIN weekly_meal_plans mp ON mp.id = m.meal_plan_id
         WHERE m.id = ? AND mp.user_id = ?'
    );
    $stmt->execute([$mealId, $userId]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Repas introuvable ou accès refusé.', 404);
    }
}
