<?php
/**
 * Weight, Waist & Multi-Week Progress Evaluation Service
 */

declare(strict_types=1);

require_once __DIR__ . '/UserService.php';
require_once __DIR__ . '/NutritionCalculator.php';

function getProgressHistoryAndEvaluation(PDO $pdo, int $userId): array
{
    $wStmt = $pdo->prepare(
        'SELECT id, recorded_date, weight_kg, waist_cm, energy_level, hunger_level,
                training_performance, adherence_score, notes, created_at
         FROM weight_history
         WHERE user_id = ?
         ORDER BY recorded_date ASC, id ASC'
    );
    $wStmt->execute([$userId]);
    $weightHistory = $wStmt->fetchAll();

    foreach ($weightHistory as &$row) {
        $row['id'] = (int) $row['id'];
        $row['weight_kg'] = (float) $row['weight_kg'];
        $row['waist_cm'] = $row['waist_cm'] !== null ? (float) $row['waist_cm'] : null;
        $row['energy_level'] = $row['energy_level'] !== null ? (int) $row['energy_level'] : null;
        $row['hunger_level'] = $row['hunger_level'] !== null ? (int) $row['hunger_level'] : null;
        $row['training_performance'] = $row['training_performance'] !== null ? (int) $row['training_performance'] : null;
        $row['adherence_score'] = $row['adherence_score'] !== null ? (int) $row['adherence_score'] : null;
    }

    $waistStmt = $pdo->prepare(
        'SELECT id, recorded_date, waist_cm, notes, created_at
         FROM waist_history
         WHERE user_id = ?
         ORDER BY recorded_date ASC, id ASC'
    );
    $waistStmt->execute([$userId]);
    $waistHistory = $waistStmt->fetchAll();
    foreach ($waistHistory as &$wRow) {
        $wRow['id'] = (int) $wRow['id'];
        $wRow['waist_cm'] = (float) $wRow['waist_cm'];
    }

    $profile = getUserProfile($pdo, $userId);
    $target = getActiveNutritionTarget($pdo, $userId);

    $stats = [
        'total_entries' => count($weightHistory),
        'start_weight_kg' => $weightHistory !== [] ? $weightHistory[0]['weight_kg'] : null,
        'latest_weight_kg' => $weightHistory !== [] ? $weightHistory[count($weightHistory) - 1]['weight_kg'] : null,
        'weight_change_kg' => null,
        'average_adherence' => null,
        'latest_waist_cm' => $waistHistory !== [] ? $waistHistory[count($waistHistory) - 1]['waist_cm'] : null,
    ];

    if ($stats['start_weight_kg'] !== null && $stats['latest_weight_kg'] !== null) {
        $stats['weight_change_kg'] = round($stats['latest_weight_kg'] - $stats['start_weight_kg'], 2);
    }

    $adherenceVals = array_values(array_filter(
        array_column($weightHistory, 'adherence_score'),
        static fn($v): bool => $v !== null
    ));
    if ($adherenceVals !== []) {
        $stats['average_adherence'] = round(array_sum($adherenceVals) / count($adherenceVals), 1);
    }

    $evaluation = evaluateMultiWeekAdjustment($weightHistory, $profile, $target);

    return [
        'weight_history' => $weightHistory,
        'waist_history' => $waistHistory,
        'stats' => $stats,
        'adjustment_evaluation' => $evaluation,
    ];
}

function evaluateMultiWeekAdjustment(array $weightHistory, ?array $profile, ?array $target): ?array
{
    if (!$target || count($weightHistory) < 2) {
        return null;
    }

    $first = $weightHistory[0];
    $last = $weightHistory[count($weightHistory) - 1];

    $daysSpan = (int) round((strtotime($last['recorded_date']) - strtotime($first['recorded_date'])) / 86400);
    if ($daysSpan < 14) {
        return [
            'eligible' => false,
            'days_span' => $daysSpan,
            'recommended_calorie_delta' => 0,
            'suggested_calorie_target' => $target['calorie_target'],
            'message' => "Suivi actif sur $daysSpan jours. Attendez au moins 14 jours de mesures régulières avant tout ajustement calorique.",
        ];
    }

    if ($profile && ((int) $profile['age'] < 18 || !empty($profile['clinical_care_flag']))) {
        return [
            'eligible' => false,
            'days_span' => $daysSpan,
            'recommended_calorie_delta' => 0,
            'suggested_calorie_target' => $target['calorie_target'],
            'message' => 'Ajustement automatique désactivé par sécurité (mineur ou suivi clinique). Consultez un professionnel de santé.',
        ];
    }

    $weeks = max(2.0, $daysSpan / 7.0);
    $weightChange = (float) $last['weight_kg'] - (float) $first['weight_kg'];
    $weeklyRate = round($weightChange / $weeks, 2);
    $goal = (string) $target['goal'];

    $adherenceVals = array_values(array_filter(
        array_column($weightHistory, 'adherence_score'),
        static fn($v): bool => $v !== null
    ));
    $avgAdherence = $adherenceVals !== [] ? array_sum($adherenceVals) / count($adherenceVals) : 80.0;

    $delta = 0;
    $message = 'Votre progression est alignée avec votre objectif. Maintenez votre cible actuelle.';

    if ($avgAdherence < 65.0) {
        $message = 'Votre adhérence moyenne est inférieure à 65%. Stabilisez d’abord la régularité de vos repas avant de modifier les calories.';
    } elseif ($goal === 'lose_fat') {
        if ($weeklyRate > -0.15) {
            $delta = -150;
            $message = "Tendance sur $daysSpan jours : {$weeklyRate} kg/semaine. Une légère réduction de 150 kcal/jour peut relancer la perte de graisse.";
        } elseif ($weeklyRate < -0.9) {
            $delta = 150;
            $message = "Perte rapide ({$weeklyRate} kg/semaine). Ajoutez +150 kcal/jour pour préserver la masse musculaire et l’énergie.";
        }
    } elseif ($goal === 'build_muscle' || $goal === 'gain_weight') {
        if ($weeklyRate < 0.1) {
            $delta = 150;
            $message = "Tendance sur $daysSpan jours : {$weeklyRate} kg/semaine. Un ajout de +150 kcal/jour est suggéré pour soutenir la prise de masse.";
        } elseif ($weeklyRate > 0.6) {
            $delta = -100;
            $message = "Prise de poids rapide ({$weeklyRate} kg/semaine). Réduisez légèrement de 100 kcal/jour pour limiter le stockage adipeux.";
        }
    }

    $suggestedTarget = max(1200, (int) $target['calorie_target'] + $delta);

    return [
        'eligible' => true,
        'days_span' => $daysSpan,
        'weekly_rate_kg' => $weeklyRate,
        'average_adherence' => round($avgAdherence, 1),
        'recommended_calorie_delta' => $delta,
        'suggested_calorie_target' => $suggestedTarget,
        'message' => $message,
    ];
}

function recordWeightAndProgress(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['weight_kg']);

    $weightKg = (float) $payload['weight_kg'];
    if ($weightKg < 30 || $weightKg > 350) {
        throw new InvalidArgumentException('Le poids doit être compris entre 30 et 350 kg.');
    }

    $recordedDate = (string) ($payload['recorded_date'] ?? date('Y-m-d'));
    if (!isValidIsoDate($recordedDate)) {
        throw new InvalidArgumentException('Date invalide (YYYY-MM-DD requis).');
    }

    $waistCm = ($payload['waist_cm'] ?? '') === '' || $payload['waist_cm'] === null
        ? null
        : (float) $payload['waist_cm'];
    if ($waistCm !== null && ($waistCm < 40 || $waistCm > 220)) {
        throw new InvalidArgumentException('Le tour de taille doit être compris entre 40 et 220 cm.');
    }

    $clampScale = static function (mixed $val): ?int {
        if ($val === '' || $val === null) {
            return null;
        }
        return max(1, min(5, (int) $val));
    };

    $energy = $clampScale($payload['energy_level'] ?? null);
    $hunger = $clampScale($payload['hunger_level'] ?? null);
    $perf = $clampScale($payload['training_performance'] ?? null);
    $adherence = isset($payload['adherence_score']) && $payload['adherence_score'] !== ''
        ? max(0, min(100, (int) $payload['adherence_score']))
        : null;
    $notes = sanitizeString((string) ($payload['notes'] ?? ''), 255) ?: null;

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO weight_history (
                user_id, recorded_date, weight_kg, waist_cm,
                energy_level, hunger_level, training_performance, adherence_score, notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$userId, $recordedDate, $weightKg, $waistCm, $energy, $hunger, $perf, $adherence, $notes]);

        if ($waistCm !== null) {
            $pdo->prepare(
                'INSERT INTO waist_history (user_id, recorded_date, waist_cm, notes) VALUES (?, ?, ?, ?)'
            )->execute([$userId, $recordedDate, $waistCm, $notes]);
        }

        $latestStmt = $pdo->prepare('SELECT MAX(recorded_date) AS max_d FROM weight_history WHERE user_id = ?');
        $latestStmt->execute([$userId]);
        $maxDate = (string) ($latestStmt->fetch()['max_d'] ?? $recordedDate);

        if ($recordedDate >= $maxDate) {
            if ($waistCm !== null) {
                $pdo->prepare('UPDATE user_profiles SET current_weight_kg = ?, waist_cm = ? WHERE user_id = ?')
                    ->execute([$weightKg, $waistCm, $userId]);
            } else {
                $pdo->prepare('UPDATE user_profiles SET current_weight_kg = ? WHERE user_id = ?')
                    ->execute([$weightKg, $userId]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return getProgressHistoryAndEvaluation($pdo, $userId);
}

function recordWaistMeasurement(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['waist_cm']);

    $waistCm = (float) $payload['waist_cm'];
    if ($waistCm < 40 || $waistCm > 220) {
        throw new InvalidArgumentException('Le tour de taille doit être compris entre 40 et 220 cm.');
    }

    $recordedDate = (string) ($payload['recorded_date'] ?? date('Y-m-d'));
    if (!isValidIsoDate($recordedDate)) {
        throw new InvalidArgumentException('Date invalide (YYYY-MM-DD requis).');
    }
    $notes = sanitizeString((string) ($payload['notes'] ?? ''), 255) ?: null;

    $pdo->prepare('INSERT INTO waist_history (user_id, recorded_date, waist_cm, notes) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $recordedDate, $waistCm, $notes]);

    $latestStmt = $pdo->prepare('SELECT MAX(recorded_date) AS max_d FROM waist_history WHERE user_id = ?');
    $latestStmt->execute([$userId]);
    $maxDate = (string) ($latestStmt->fetch()['max_d'] ?? $recordedDate);
    if ($recordedDate >= $maxDate) {
        $pdo->prepare('UPDATE user_profiles SET waist_cm = ? WHERE user_id = ?')->execute([$waistCm, $userId]);
    }

    return getProgressHistoryAndEvaluation($pdo, $userId);
}

function getWeeklyProgressReports(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT YEARWEEK(recorded_date, 1) AS yw,
                MIN(recorded_date) AS week_start,
                MAX(recorded_date) AS week_end,
                ROUND(AVG(weight_kg), 2) AS avg_weight_kg,
                ROUND(AVG(waist_cm), 1) AS avg_waist_cm,
                ROUND(AVG(energy_level), 1) AS avg_energy,
                ROUND(AVG(hunger_level), 1) AS avg_hunger,
                ROUND(AVG(adherence_score), 1) AS avg_adherence,
                COUNT(*) AS weigh_ins
         FROM weight_history
         WHERE user_id = ?
         GROUP BY YEARWEEK(recorded_date, 1)
         ORDER BY yw DESC
         LIMIT 12'
    );
    $stmt->execute([$userId]);
    $weeks = $stmt->fetchAll();

    $calStmt = $pdo->prepare(
        'SELECT YEARWEEK(log_date, 1) AS yw,
                ROUND(SUM(calories) / COUNT(DISTINCT log_date), 0) AS avg_daily_calories,
                COUNT(DISTINCT log_date) AS logged_days
         FROM daily_food_logs
         WHERE user_id = ?
         GROUP BY YEARWEEK(log_date, 1)'
    );
    $calStmt->execute([$userId]);
    $calByWeek = [];
    foreach ($calStmt->fetchAll() as $c) {
        $calByWeek[(string) $c['yw']] = $c;
    }

    foreach ($weeks as &$w) {
        $yw = (string) $w['yw'];
        $w['avg_weight_kg'] = (float) $w['avg_weight_kg'];
        $w['avg_waist_cm'] = $w['avg_waist_cm'] !== null ? (float) $w['avg_waist_cm'] : null;
        $w['avg_energy'] = $w['avg_energy'] !== null ? (float) $w['avg_energy'] : null;
        $w['avg_hunger'] = $w['avg_hunger'] !== null ? (float) $w['avg_hunger'] : null;
        $w['avg_adherence'] = $w['avg_adherence'] !== null ? (float) $w['avg_adherence'] : null;
        $w['weigh_ins'] = (int) $w['weigh_ins'];
        $w['avg_daily_calories'] = isset($calByWeek[$yw]) ? (int) $calByWeek[$yw]['avg_daily_calories'] : null;
        $w['logged_days'] = isset($calByWeek[$yw]) ? (int) $calByWeek[$yw]['logged_days'] : 0;
    }

    return $weeks;
}
