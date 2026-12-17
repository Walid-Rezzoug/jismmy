<?php
/**
 * Consolidated User Dashboard Endpoint (/api/dashboard)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/UserService.php';
require_once dirname(__DIR__, 2) . '/services/NutritionCalculator.php';
require_once dirname(__DIR__, 2) . '/services/TrackingService.php';
require_once dirname(__DIR__, 2) . '/services/MealPlanGenerator.php';
require_once dirname(__DIR__, 2) . '/services/ProgressService.php';

/** @var PDO $pdo */
/** @var string $method */

if ($method !== 'GET') {
    jsonError('Méthode HTTP non autorisée pour /dashboard.', 405);
}

$user = requireAuth($pdo);
$userId = (int) $user['id'];
$today = date('Y-m-d');
$nowTime = date('H:i:s');

$profile = getUserProfile($pdo, $userId);
$preferences = getUserPreferences($pdo, $userId);
$daily = getDailyTrackingSummary($pdo, $userId, $today);
$weeklyCalories = getWeeklyCaloriesSeries($pdo, $userId);
$plan = getFormattedActiveMealPlan($pdo, $userId);
$progress = getProgressHistoryAndEvaluation($pdo, $userId);

$todayMeals = [];
$nextMeal = null;
if ($plan && !empty($plan['days'])) {
    foreach ($plan['days'] as $day) {
        if ($day['meal_date'] === $today) {
            $todayMeals = $day['meals'];
            break;
        }
    }
    if ($todayMeals === []) {
        $todayMeals = $plan['days'][0]['meals'] ?? [];
    }
    foreach ($todayMeals as $m) {
        if ((string) $m['recommended_time'] >= $nowTime) {
            $nextMeal = $m;
            break;
        }
    }
    if ($nextMeal === null && $todayMeals !== []) {
        $nextMeal = $todayMeals[0];
    }
}

jsonSuccess([
    'user' => $user,
    'profile' => $profile,
    'preferences' => $preferences,
    'targets' => $daily['targets'],
    'today' => $today,
    'today_consumed' => $daily['consumed'],
    'today_remaining' => $daily['remaining'],
    'weekly_calories' => $weeklyCalories,
    'has_active_meal_plan' => $plan !== null,
    'today_meals' => $todayMeals,
    'next_meal' => $nextMeal,
    'progress_summary' => $progress['stats'],
], 'Tableau de bord consolidé.');
