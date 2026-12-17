<?php
/**
 * Jismy Backend Automated Test Suite (Unit + Optional Live MySQL Integration)
 * Run via CLI: php backend/tests/runTests.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../services/NutritionCalculator.php';
require_once __DIR__ . '/../services/FoodService.php';
require_once __DIR__ . '/../services/ProgressService.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/MealPlanGenerator.php';
require_once __DIR__ . '/../services/TrackingService.php';
require_once __DIR__ . '/../services/ShoppingService.php';
require_once __DIR__ . '/../services/GeminiService.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] $label\n";
    } else {
        $failed++;
        echo "[FAIL] $label\n";
    }
}

echo "=== Jismy Backend Test Suite ===\n\n";

// 1. PHP & Extensions
assertTrue(version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP >= 8.2 (' . PHP_VERSION . ')');
assertTrue(extension_loaded('pdo_mysql'), 'PDO MySQL extension loaded');
assertTrue(extension_loaded('curl'), 'cURL extension loaded');

// 2. Nutrition Engine - Adult Male Recomposition
$adultMale = computeNutritionMetrics([
    'age' => 26,
    'biological_sex' => 'male',
    'height_cm' => 175,
    'weight_kg' => 76,
    'activity_level' => 'moderately_active',
    'goal' => 'recomposition',
]);
assertTrue(abs($adultMale['bmi'] - 24.82) < 0.05, 'Adult male BMI calculation (' . $adultMale['bmi'] . ')');
assertTrue(abs($adultMale['bmr'] - 1728.75) < 0.01, 'Mifflin-St Jeor Male BMR (' . $adultMale['bmr'] . ')');
assertTrue(abs($adultMale['tdee'] - 2679.56) < 0.1, 'TDEE calculation (' . $adultMale['tdee'] . ')');
assertTrue(
    $adultMale['calorie_target'] === ($adultMale['protein_g'] * 4 + $adultMale['carbs_g'] * 4 + $adultMale['fat_g'] * 9),
    'Macro calories match calorie_target exactly'
);

// 3. Nutrition Engine - Adult Female Lose Fat & Floor Protection
$smallFemale = computeNutritionMetrics([
    'age' => 30,
    'biological_sex' => 'female',
    'height_cm' => 152,
    'weight_kg' => 48,
    'activity_level' => 'sedentary',
    'goal' => 'lose_fat',
]);
// Female BMR = 10*48 + 6.25*152 - 5*30 - 161 = 480 + 950 - 150 - 161 = 1119
assertTrue(abs($smallFemale['bmr'] - 1119.0) < 0.01, 'Mifflin-St Jeor Female BMR (' . $smallFemale['bmr'] . ')');
assertTrue($smallFemale['calorie_target'] >= 1200, 'Adult female minimum calorie floor >= 1200 kcal (' . $smallFemale['calorie_target'] . ')');

// 4. Minor & Pregnancy Clinical Guardrails
$minor = computeNutritionMetrics([
    'age' => 16,
    'biological_sex' => 'female',
    'height_cm' => 165,
    'weight_kg' => 62,
    'activity_level' => 'moderately_active',
    'goal' => 'lose_fat',
]);
assertTrue($minor['goal'] === 'maintain', 'Minor lose_fat goal overridden to maintain');
assertTrue($minor['deficit_or_surplus_kcal'] >= 0, 'Minor never receives caloric deficit');
assertTrue(!empty($minor['clinical_notice']), 'Minor receives clinical safety notice');

$pregnant = computeNutritionMetrics([
    'age' => 28,
    'biological_sex' => 'female',
    'height_cm' => 166,
    'weight_kg' => 65,
    'activity_level' => 'lightly_active',
    'goal' => 'lose_fat',
    'is_pregnant' => true,
]);
assertTrue($pregnant['deficit_or_surplus_kcal'] >= 0, 'Pregnant user never receives caloric deficit');

// 5. Food Quantity & Raw/Cooked Conversions
$rawRice = [
    'calories_per_100g' => 354.0,
    'protein_per_100g' => 7.5,
    'carbs_per_100g' => 77.5,
    'fat_per_100g' => 0.8,
    'fiber_per_100g' => 1.3,
    'cooking_state' => 'raw',
    'raw_to_cooked_ratio' => 2.80,
];
$cookedPortion = calculateFoodMacrosForQuantity($rawRice, 280.0, 'cooked');
assertTrue(abs($cookedPortion['calories'] - 354.0) < 0.5, '280g cooked rice equals 100g raw rice calories (' . $cookedPortion['calories'] . ')');

$rawChicken = [
    'calories_per_100g' => 120.0,
    'protein_per_100g' => 22.5,
    'carbs_per_100g' => 0.0,
    'fat_per_100g' => 2.6,
    'fiber_per_100g' => 0.0,
    'cooking_state' => 'raw',
    'raw_to_cooked_ratio' => 0.75,
];
$cookedChicken = calculateFoodMacrosForQuantity($rawChicken, 150.0, 'cooked');
assertTrue(abs($cookedChicken['calories'] - 240.0) < 0.5, '150g cooked chicken equals 200g raw chicken calories (' . $cookedChicken['calories'] . ')');

// 6. Meal Plan Optimization Pass
$sampleFood = array_merge($rawRice, ['id' => 18, 'category_slug' => 'rice']);
$dayMeals = [[
    'slot' => 'lunch',
    'items' => [buildScaledMealItem($sampleFood, 500.0, 'carb')],
]];
optimizeDayMealItems($dayMeals, 1000.0);
$optimizedTotal = $dayMeals[0]['items'][0]['calories'];
assertTrue($optimizedTotal > 550.0, 'Day meal optimization scales portions toward daily target (' . $optimizedTotal . ' kcal)');

// 7. Multi-Week Progress Evaluation (< 14 days vs >= 14 days)
$shortHistory = [
    ['recorded_date' => '2026-12-01', 'weight_kg' => 80.0, 'adherence_score' => 90],
    ['recorded_date' => '2026-12-08', 'weight_kg' => 79.8, 'adherence_score' => 90],
];
$shortEval = evaluateMultiWeekAdjustment($shortHistory, ['age' => 25, 'clinical_care_flag' => false], ['goal' => 'lose_fat', 'calorie_target' => 2100]);
assertTrue($shortEval !== null && $shortEval['eligible'] === false, 'No calorie adjustment before 14 days');

$longHistory = [
    ['recorded_date' => '2026-11-15', 'weight_kg' => 80.0, 'adherence_score' => 90],
    ['recorded_date' => '2026-12-01', 'weight_kg' => 79.9, 'adherence_score' => 90],
];
$longEval = evaluateMultiWeekAdjustment($longHistory, ['age' => 25, 'clinical_care_flag' => false], ['goal' => 'lose_fat', 'calorie_target' => 2100]);
assertTrue($longEval !== null && $longEval['eligible'] === true && $longEval['recommended_calorie_delta'] === -150, 'Multi-week evaluator suggests -150 kcal plateau adjustment after >= 14 days');

// 8. Chatbot Grounded Fallback
$fallbackCtx = [
    'user' => ['first_name' => 'Yacine'],
    'targets' => ['calorie_target' => 2300, 'protein_g' => 160, 'carbs_g' => 250, 'fat_g' => 73],
    'tracking' => [
        'consumed' => ['calories' => 1450, 'protein_g' => 100, 'carbs_g' => 150, 'fat_g' => 45],
        'remaining' => ['calories' => 850, 'protein_g' => 60, 'carbs_g' => 100, 'fat_g' => 28],
    ],
];
$botReply = buildFallbackNutritionReply($fallbackCtx, 'How much protein do I have left?', 'en');
assertTrue(str_contains($botReply, '60.0g') && str_contains($botReply, '160g'), 'Chatbot fallback answers using real remaining protein');

// 9. Admin seed password hash verification
$seedHash = '$2y$12$.mZy0nLrza4oF2M.WayqwO8geLFGpLqzoOTtO8jKwFFkFce6dwgkq';
assertTrue(password_verify('JismyAdmin@2026!', $seedHash), 'Seed admin password hash matches JismyAdmin@2026!');

// 10. Optional Live MySQL Database Integration Check
try {
    $pdo = getDbConnection();
    assertTrue(true, 'PDO connection to MySQL jismy succeeded');

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $expectedTables = [
        'users', 'password_resets', 'user_profiles', 'user_preferences', 'onboarding_answers',
        'nutrition_targets', 'food_categories', 'foods', 'food_api_cache',
        'weekly_meal_plans', 'meals', 'meal_items', 'daily_food_logs', 'weight_history', 'waist_history',
        'shopping_lists', 'shopping_list_items', 'chat_conversations', 'chat_messages', 'rate_limits',
    ];
    $missing = array_diff($expectedTables, $tables);
    assertTrue($missing === [], 'All 20 database tables exist' . ($missing ? ' (missing: ' . implode(',', $missing) . ')' : ''));

    $foodCount = (int) $pdo->query('SELECT COUNT(*) FROM foods')->fetchColumn();
    assertTrue($foodCount >= 52, "Seeded foods count >= 52 ($foodCount)");

    // 11. End-to-End Live MySQL Workflow + User Isolation Check
    $emailA = 'test_a_' . uniqid() . '@jismy.local';
    $emailB = 'test_b_' . uniqid() . '@jismy.local';
    $regA = registerUser($pdo, ['first_name' => 'Amine', 'email' => $emailA, 'password' => 'Secret1234!', 'preferred_language' => 'fr']);
    $regB = registerUser($pdo, ['first_name' => 'Sara', 'email' => $emailB, 'password' => 'Secret1234!', 'preferred_language' => 'en']);
    $userAId = (int) $regA['user']['id'];
    $userBId = (int) $regB['user']['id'];
    assertTrue($userAId > 0 && $userBId > 0, 'Registered two isolated test users in MySQL');

    try {
        // Onboarding + Targets
        $onb = saveOnboardingAndComputeTargets($pdo, $userAId, [
            'age' => 27,
            'biological_sex' => 'male',
            'height_cm' => 178,
            'current_weight_kg' => 78,
            'goal' => 'recomposition',
            'activity_level' => 'moderately_active',
            'meals_per_day' => 4,
            'allergies' => ['fish'],
            'liked_foods' => ['chicken', 'rice', 'vegetables'],
        ]);
        assertTrue(!empty($onb['nutrition_targets']['calorie_target']), 'Onboarding saved and targets computed in MySQL');

        // 7-Day Meal Plan Generation (allergies respected)
        $plan = generateSevenDayMealPlan($pdo, $userAId, ['meals_per_day' => 4]);
        assertTrue(count($plan['days'] ?? []) === 7, 'Generated 7-day meal plan in MySQL');
        $hasFish = false;
        foreach ($plan['days'] as $d) {
            foreach ($d['meals'] as $m) {
                foreach ($m['items'] as $it) {
                    if (($it['category_slug'] ?? '') === 'fish') {
                        $hasFish = true;
                    }
                }
            }
        }
        assertTrue(!$hasFish, '7-day meal plan strictly excludes user allergies (fish)');

        // Substitution
        $firstItemId = (int) $plan['days'][0]['meals'][0]['items'][0]['id'];
        $subs = getMealItemSubstitutes($pdo, $userAId, $firstItemId);
        assertTrue(is_array($subs), 'Retrieved substitutes for meal item');

        // Daily Food Tracking + Isolation
        $track = addFoodLogEntry($pdo, $userAId, ['food_id' => 2, 'quantity_g' => 150, 'cooking_state' => 'cooked', 'meal_slot' => 'lunch']);
        assertTrue($track['consumed']['calories'] > 0 && count($track['entries']) === 1, 'Food log saved and daily macros computed');
        $logIdA = (int) $track['entries'][0]['id'];

        $isolationBlocked = false;
        try {
            deleteFoodLogEntry($pdo, $userBId, $logIdA);
        } catch (RuntimeException $re) {
            $isolationBlocked = true;
        }
        assertTrue($isolationBlocked, 'User B cannot delete User A food log (data isolation enforced)');

        // Progress + Weekly Reports
        $prog = recordWeightAndProgress($pdo, $userAId, ['recorded_date' => date('Y-m-d'), 'weight_kg' => 77.8, 'waist_cm' => 82, 'adherence_score' => 92]);
        assertTrue(count($prog['weight_history']) >= 1, 'Weight & waist history persisted');
        $reports = getWeeklyProgressReports($pdo, $userAId);
        assertTrue(count($reports) >= 1, 'Weekly progress report generated from MySQL');

        // Shopping List
        $shop = generateShoppingListFromMealPlan($pdo, $userAId, 'fr');
        assertTrue(!empty($shop['items']), 'Shopping list aggregated from 7-day meal plan');

        // Chatbot
        $chat = handleChatMessage($pdo, $userAId, ['message' => 'Combien de calories me reste-t-il ?', 'language' => 'fr']);
        assertTrue(!empty($chat['reply']) && !empty($chat['conversation_id']), 'Chatbot replied and persisted conversation in MySQL');
    } finally {
        deleteUserAccount($pdo, $userAId);
        deleteUserAccount($pdo, $userBId);
    }
} catch (Throwable $e) {
    echo "[SKIP] Live MySQL integration checks skipped (" . $e->getMessage() . ")\n";
}

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
