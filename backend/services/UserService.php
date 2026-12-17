<?php
/**
 * User Profile, Preferences, Onboarding & GDPR Service
 */

declare(strict_types=1);

require_once __DIR__ . '/NutritionCalculator.php';

function getSafeUserById(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, uuid, email, role, first_name, preferred_language, timezone, is_active, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['is_active'] = (int) $row['is_active'];
    return $row;
}

function getUserProfile(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM user_profiles WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $row['id'] = (int) $row['id'];
    $row['user_id'] = (int) $row['user_id'];
    $row['age'] = (int) $row['age'];
    $row['height_cm'] = (float) $row['height_cm'];
    $row['current_weight_kg'] = (float) $row['current_weight_kg'];
    $row['target_weight_kg'] = $row['target_weight_kg'] !== null ? (float) $row['target_weight_kg'] : null;
    $row['waist_cm'] = $row['waist_cm'] !== null ? (float) $row['waist_cm'] : null;
    $row['body_fat_percentage'] = $row['body_fat_percentage'] !== null ? (float) $row['body_fat_percentage'] : null;
    $row['daily_steps_avg'] = $row['daily_steps_avg'] !== null ? (int) $row['daily_steps_avg'] : null;
    $row['training_frequency_weekly'] = (int) $row['training_frequency_weekly'];
    $row['workout_duration_min'] = $row['workout_duration_min'] !== null ? (int) $row['workout_duration_min'] : null;
    $row['clinical_care_flag'] = (bool) $row['clinical_care_flag'];
    $row['is_pregnant'] = (bool) $row['is_pregnant'];
    $row['onboarding_completed'] = (bool) $row['onboarding_completed'];
    $row['fat_storage_areas'] = decodeJsonColumn($row['fat_storage_areas'] ?? null, []);
    $row['medical_conditions'] = decodeJsonColumn($row['medical_conditions'] ?? null, []);

    return $row;
}

function getUserPreferences(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM user_preferences WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $row['id'] = (int) $row['id'];
    $row['user_id'] = (int) $row['user_id'];
    $row['daily_budget'] = $row['daily_budget'] !== null ? (float) $row['daily_budget'] : null;
    $row['meals_per_day'] = (int) $row['meals_per_day'];
    $row['cooking_equipment'] = decodeJsonColumn($row['cooking_equipment'] ?? null, []);
    $row['preferred_meal_times'] = decodeJsonColumn($row['preferred_meal_times'] ?? null, []);
    $row['dietary_restrictions'] = decodeJsonColumn($row['dietary_restrictions'] ?? null, []);
    $row['allergies'] = decodeJsonColumn($row['allergies'] ?? null, []);
    $row['liked_foods'] = decodeJsonColumn($row['liked_foods'] ?? null, []);
    $row['disliked_foods'] = decodeJsonColumn($row['disliked_foods'] ?? null, []);
    $row['forbidden_foods'] = decodeJsonColumn($row['forbidden_foods'] ?? null, []);

    return $row;
}

function updateUserProfileAndPreferences(PDO $pdo, int $userId, array $payload): array
{
    $userUpdates = [];
    $userParams = [];

    if (isset($payload['first_name'])) {
        $firstName = sanitizeString((string) $payload['first_name'], 100);
        if (mb_strlen($firstName, 'UTF-8') < 2) {
            throw new InvalidArgumentException('Le prénom doit contenir au moins 2 caractères.');
        }
        $userUpdates[] = 'first_name = ?';
        $userParams[] = $firstName;
    }

    if (isset($payload['preferred_language'])) {
        $lang = (string) $payload['preferred_language'];
        if (!in_array($lang, ['fr', 'en', 'ar'], true)) {
            throw new InvalidArgumentException('Langue non supportée.');
        }
        $userUpdates[] = 'preferred_language = ?';
        $userParams[] = $lang;
    }

    if (isset($payload['timezone'])) {
        $tz = sanitizeString((string) $payload['timezone'], 64);
        if (!in_array($tz, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException('Fuseau horaire invalide.');
        }
        $userUpdates[] = 'timezone = ?';
        $userParams[] = $tz;
    }

    if ($userUpdates !== []) {
        $userParams[] = $userId;
        $pdo->prepare('UPDATE users SET ' . implode(', ', $userUpdates) . ' WHERE id = ?')->execute($userParams);
    }

    if (array_key_exists('target_weight_kg', $payload) || isset($payload['nickname'])) {
        $existingProfile = getUserProfile($pdo, $userId);
        if ($existingProfile) {
            $profileUpdates = [];
            $profileParams = [];
            if (array_key_exists('target_weight_kg', $payload)) {
                $tw = $payload['target_weight_kg'];
                if ($tw === '' || $tw === null) {
                    $profileUpdates[] = 'target_weight_kg = NULL';
                } else {
                    $twFloat = (float) $tw;
                    if ($twFloat < 30 || $twFloat > 350) {
                        throw new InvalidArgumentException('Poids cible invalide (30 à 350 kg).');
                    }
                    if ((int) $existingProfile['age'] < 18 && $twFloat < (float) $existingProfile['current_weight_kg']) {
                        throw new InvalidArgumentException('Pour les mineurs, aucun objectif de perte de poids ne peut être enregistré.');
                    }
                    $profileUpdates[] = 'target_weight_kg = ?';
                    $profileParams[] = $twFloat;
                }
            }
            if (isset($payload['nickname'])) {
                $profileUpdates[] = 'nickname = ?';
                $profileParams[] = sanitizeString((string) $payload['nickname'], 100);
            }
            if ($profileUpdates !== []) {
                $profileParams[] = $userId;
                $pdo->prepare('UPDATE user_profiles SET ' . implode(', ', $profileUpdates) . ' WHERE user_id = ?')
                    ->execute($profileParams);
            }
        }
    }

    $prefFields = [
        'country', 'currency', 'daily_budget', 'meals_per_day',
        'cooking_equipment', 'cooking_time_level', 'preferred_meal_times',
        'dietary_restrictions', 'allergies', 'liked_foods', 'disliked_foods', 'forbidden_foods',
    ];
    $hasPrefUpdates = false;
    foreach ($prefFields as $f) {
        if (array_key_exists($f, $payload)) {
            $hasPrefUpdates = true;
            break;
        }
    }
    if ($hasPrefUpdates) {
        upsertUserPreferences($pdo, $userId, $payload);

    if ($nickname !== null && mb_strlen($nickname, 'UTF-8') >= 2) {
        $pdo->prepare('UPDATE users SET first_name = ? WHERE id = ?')
            ->execute([$nickname, $userId]);
    }
    }

    return [
        'user' => getSafeUserById($pdo, $userId),
        'profile' => getUserProfile($pdo, $userId),
        'preferences' => getUserPreferences($pdo, $userId),
    ];
}

function upsertUserPreferences(PDO $pdo, int $userId, array $payload): void
{
    $existing = getUserPreferences($pdo, $userId);

    $country = sanitizeString((string) ($payload['country'] ?? ($existing['country'] ?? 'Algeria')), 100) ?: 'Algeria';
    $currency = strtoupper(sanitizeString((string) ($payload['currency'] ?? ($existing['currency'] ?? 'DZD')), 10)) ?: 'DZD';

    $dailyBudget = $payload['daily_budget'] ?? ($existing['daily_budget'] ?? null);
    $dailyBudget = ($dailyBudget === '' || $dailyBudget === null) ? null : max(0.0, (float) $dailyBudget);

    $mealsPerDay = (int) ($payload['meals_per_day'] ?? ($existing['meals_per_day'] ?? 4));
    $mealsPerDay = max(3, min(6, $mealsPerDay));

    $cookingTime = (string) ($payload['cooking_time_level'] ?? ($existing['cooking_time_level'] ?? 'moderate'));
    if (!in_array($cookingTime, ['minimal', 'moderate', 'extensive'], true)) {
        $cookingTime = 'moderate';
    }

    $sanitizeStrArray = static function (mixed $val): string {
        if (!is_array($val)) {
            return '[]';
        }
        $clean = array_values(array_unique(array_filter(array_map(
            static fn($v): string => sanitizeString((string) $v, 64),
            $val
        ))));
        return json_encode($clean, JSON_UNESCAPED_UNICODE);
    };

    $cookingEquipment = array_key_exists('cooking_equipment', $payload)
        ? $sanitizeStrArray($payload['cooking_equipment'])
        : json_encode($existing['cooking_equipment'] ?? ['stove', 'oven'], JSON_UNESCAPED_UNICODE);

    $preferredMealTimes = array_key_exists('preferred_meal_times', $payload)
        ? json_encode(is_array($payload['preferred_meal_times']) ? $payload['preferred_meal_times'] : [], JSON_UNESCAPED_UNICODE)
        : json_encode($existing['preferred_meal_times'] ?? [], JSON_UNESCAPED_UNICODE);

    $dietaryRestrictions = array_key_exists('dietary_restrictions', $payload)
        ? $sanitizeStrArray($payload['dietary_restrictions'])
        : json_encode($existing['dietary_restrictions'] ?? [], JSON_UNESCAPED_UNICODE);

    $allergies = array_key_exists('allergies', $payload)
        ? $sanitizeStrArray($payload['allergies'])
        : json_encode($existing['allergies'] ?? [], JSON_UNESCAPED_UNICODE);

    $likedFoods = array_key_exists('liked_foods', $payload)
        ? $sanitizeStrArray($payload['liked_foods'])
        : json_encode($existing['liked_foods'] ?? [], JSON_UNESCAPED_UNICODE);

    $dislikedFoods = array_key_exists('disliked_foods', $payload)
        ? $sanitizeStrArray($payload['disliked_foods'])
        : json_encode($existing['disliked_foods'] ?? [], JSON_UNESCAPED_UNICODE);

    $forbiddenFoods = array_key_exists('forbidden_foods', $payload)
        ? $sanitizeStrArray($payload['forbidden_foods'])
        : json_encode($existing['forbidden_foods'] ?? [], JSON_UNESCAPED_UNICODE);

    if ($existing) {
        $stmt = $pdo->prepare(
            'UPDATE user_preferences SET
                country = ?, currency = ?, daily_budget = ?, meals_per_day = ?,
                cooking_equipment = ?, cooking_time_level = ?, preferred_meal_times = ?,
                dietary_restrictions = ?, allergies = ?, liked_foods = ?,
                disliked_foods = ?, forbidden_foods = ?
             WHERE user_id = ?'
        );
        $stmt->execute([
            $country, $currency, $dailyBudget, $mealsPerDay,
            $cookingEquipment, $cookingTime, $preferredMealTimes,
            $dietaryRestrictions, $allergies, $likedFoods,
            $dislikedFoods, $forbiddenFoods, $userId,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO user_preferences (
                user_id, country, currency, daily_budget, meals_per_day,
                cooking_equipment, cooking_time_level, preferred_meal_times,
                dietary_restrictions, allergies, liked_foods, disliked_foods, forbidden_foods
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $country, $currency, $dailyBudget, $mealsPerDay,
            $cookingEquipment, $cookingTime, $preferredMealTimes,
            $dietaryRestrictions, $allergies, $likedFoods, $dislikedFoods, $forbiddenFoods,
        ]);
    }
}

function getOnboardingState(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT step_number, step_key, payload, completed_at
         FROM onboarding_answers
         WHERE user_id = ?
         ORDER BY step_number ASC'
    );
    $stmt->execute([$userId]);
    $responses = [];
    foreach ($stmt->fetchAll() as $row) {
        $responses[] = [
            'step_number' => (int) $row['step_number'],
            'step_key' => $row['step_key'],
            'payload' => decodeJsonColumn($row['payload'], []),
            'completed_at' => $row['completed_at'],
        ];
    }

    return [
        'profile' => getUserProfile($pdo, $userId),
        'preferences' => getUserPreferences($pdo, $userId),
        'responses' => $responses,
    ];
}

function saveOnboardingAndComputeTargets(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['age', 'biological_sex', 'height_cm', 'current_weight_kg', 'goal', 'activity_level']);

    $age = (int) $payload['age'];
    $sex = (string) $payload['biological_sex'];
    $heightCm = (float) $payload['height_cm'];
    $currentWeightKg = (float) $payload['current_weight_kg'];
    $goal = (string) $payload['goal'];
    $activityLevel = (string) $payload['activity_level'];

    $targetWeightKg = ($payload['target_weight_kg'] ?? '') === '' || $payload['target_weight_kg'] === null
        ? null
        : (float) $payload['target_weight_kg'];
    if ($targetWeightKg !== null && ($targetWeightKg < 30 || $targetWeightKg > 350)) {
        throw new InvalidArgumentException('Le poids cible doit être compris entre 30 et 350 kg.');
    }

    if ($age < 18) {
        if (in_array($goal, ['lose_fat', 'recomposition'], true)) {
            $goal = 'maintain';
        }
        if ($targetWeightKg !== null && $targetWeightKg < $currentWeightKg) {
            $targetWeightKg = $currentWeightKg;
        }
    }

    $waistCm = ($payload['waist_cm'] ?? '') === '' || $payload['waist_cm'] === null ? null : (float) $payload['waist_cm'];
    if ($waistCm !== null && ($waistCm < 40 || $waistCm > 220)) {
        throw new InvalidArgumentException('Le tour de taille doit être compris entre 40 et 220 cm.');
    }

    $bodyFatPct = ($payload['body_fat_percentage'] ?? '') === '' || $payload['body_fat_percentage'] === null
        ? null
        : (float) $payload['body_fat_percentage'];
    if ($bodyFatPct !== null && ($bodyFatPct < 3 || $bodyFatPct > 65)) {
        throw new InvalidArgumentException('Le pourcentage de masse grasse doit être compris entre 3 et 65%.');
    }

    $bodyType = (string) ($payload['body_type_self_desc'] ?? 'average');
    if (!in_array($bodyType, ['slim', 'athletic', 'average', 'higher_body_fat', 'skinny_fat'], true)) {
        $bodyType = 'average';
    }

    $fatAreas = is_array($payload['fat_storage_areas'] ?? null) ? $payload['fat_storage_areas'] : [];
    $medicalConditions = is_array($payload['medical_conditions'] ?? null) ? $payload['medical_conditions'] : [];
    $medicalConditions = array_values(array_filter(array_map(
        static fn($v): string => sanitizeString((string) $v, 64),
        $medicalConditions
    ), static fn(string $v): bool => $v !== '' && $v !== 'none'));

    $isPregnant = ($sex === 'female') && !empty($payload['is_pregnant']);
    $clinicalCareFlag = ($age < 18 || $isPregnant || $medicalConditions !== []) ? 1 : 0;

    $nickname = sanitizeString((string) ($payload['nickname'] ?? ''), 100) ?: null;
    $occupation = sanitizeString((string) ($payload['occupation'] ?? ''), 120) ?: null;
    $dailySteps = isset($payload['daily_steps_avg']) && $payload['daily_steps_avg'] !== ''
        ? max(0, min(50000, (int) $payload['daily_steps_avg']))
        : null;
    $trainingFreq = max(0, min(14, (int) ($payload['training_frequency_weekly'] ?? 0)));
    $trainingType = sanitizeString((string) ($payload['training_type'] ?? ''), 120) ?: null;
    $workoutDuration = isset($payload['workout_duration_min']) && $payload['workout_duration_min'] !== ''
        ? max(0, min(360, (int) $payload['workout_duration_min']))
        : null;
    $medications = sanitizeString((string) ($payload['medications'] ?? ''), 1000) ?: null;
    $healthNotes = sanitizeString((string) ($payload['health_notes'] ?? ''), 1000) ?: null;

    computeNutritionMetrics([
        'age' => $age,
        'biological_sex' => $sex,
        'height_cm' => $heightCm,
        'weight_kg' => $currentWeightKg,
        'activity_level' => $activityLevel,
        'goal' => $goal,
        'body_type_self_desc' => $bodyType,
        'is_pregnant' => (bool) $isPregnant,
        'medical_conditions' => $medicalConditions,
    ]);

    $existing = getUserProfile($pdo, $userId);
    if ($existing) {
        $stmt = $pdo->prepare(
            'UPDATE user_profiles SET
                nickname = ?, age = ?, biological_sex = ?, height_cm = ?,
                current_weight_kg = ?, target_weight_kg = ?, waist_cm = ?,
                body_fat_percentage = ?, body_type_self_desc = ?, fat_storage_areas = ?,
                goal = ?, activity_level = ?, daily_steps_avg = ?, occupation = ?,
                training_frequency_weekly = ?, training_type = ?, workout_duration_min = ?,
                clinical_care_flag = ?, is_pregnant = ?, medical_conditions = ?,
                medications = ?, health_notes = ?, onboarding_completed = 1
             WHERE user_id = ?'
        );
        $stmt->execute([
            $nickname, $age, $sex, $heightCm,
            $currentWeightKg, $targetWeightKg, $waistCm,
            $bodyFatPct, $bodyType, json_encode(array_values($fatAreas), JSON_UNESCAPED_UNICODE),
            $goal, $activityLevel, $dailySteps, $occupation,
            $trainingFreq, $trainingType, $workoutDuration,
            $clinicalCareFlag, $isPregnant ? 1 : 0, json_encode($medicalConditions, JSON_UNESCAPED_UNICODE),
            $medications, $healthNotes, $userId,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO user_profiles (
                user_id, nickname, age, biological_sex, height_cm,
                current_weight_kg, target_weight_kg, waist_cm,
                body_fat_percentage, body_type_self_desc, fat_storage_areas,
                goal, activity_level, daily_steps_avg, occupation,
                training_frequency_weekly, training_type, workout_duration_min,
                clinical_care_flag, is_pregnant, medical_conditions,
                medications, health_notes, onboarding_completed
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([
            $userId, $nickname, $age, $sex, $heightCm,
            $currentWeightKg, $targetWeightKg, $waistCm,
            $bodyFatPct, $bodyType, json_encode(array_values($fatAreas), JSON_UNESCAPED_UNICODE),
            $goal, $activityLevel, $dailySteps, $occupation,
            $trainingFreq, $trainingType, $workoutDuration,
            $clinicalCareFlag, $isPregnant ? 1 : 0, json_encode($medicalConditions, JSON_UNESCAPED_UNICODE),
            $medications, $healthNotes,
        ]);
    }

    upsertUserPreferences($pdo, $userId, $payload);

    if ($nickname !== null && mb_strlen($nickname, 'UTF-8') >= 2) {
        $pdo->prepare('UPDATE users SET first_name = ? WHERE id = ?')
            ->execute([$nickname, $userId]);
    }

    $steps = [
        1 => ['personal', ['nickname' => $nickname, 'age' => $age, 'biological_sex' => $sex, 'height_cm' => $heightCm, 'current_weight_kg' => $currentWeightKg, 'target_weight_kg' => $targetWeightKg]],
        2 => ['body', ['goal' => $goal, 'body_type_self_desc' => $bodyType, 'waist_cm' => $waistCm, 'body_fat_percentage' => $bodyFatPct, 'fat_storage_areas' => $fatAreas]],
        3 => ['activity', ['activity_level' => $activityLevel, 'daily_steps_avg' => $dailySteps, 'occupation' => $occupation, 'training_frequency_weekly' => $trainingFreq, 'training_type' => $trainingType, 'workout_duration_min' => $workoutDuration]],
        4 => ['foods', ['liked_foods' => $payload['liked_foods'] ?? [], 'disliked_foods' => $payload['disliked_foods'] ?? [], 'forbidden_foods' => $payload['forbidden_foods'] ?? [], 'allergies' => $payload['allergies'] ?? []]],
        5 => ['lifestyle', ['country' => $payload['country'] ?? 'Algeria', 'currency' => $payload['currency'] ?? 'DZD', 'daily_budget' => $payload['daily_budget'] ?? null, 'meals_per_day' => $payload['meals_per_day'] ?? 4, 'cooking_equipment' => $payload['cooking_equipment'] ?? [], 'cooking_time_level' => $payload['cooking_time_level'] ?? 'moderate', 'preferred_meal_times' => $payload['preferred_meal_times'] ?? [], 'dietary_restrictions' => $payload['dietary_restrictions'] ?? []]],
        6 => ['health', ['medical_conditions' => $medicalConditions, 'is_pregnant' => $isPregnant, 'medications' => $medications, 'health_notes' => $healthNotes]],
    ];

    $stepStmt = $pdo->prepare(
        'INSERT INTO onboarding_answers (user_id, step_number, step_key, payload, completed_at)
         VALUES (?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE step_number = VALUES(step_number), payload = VALUES(payload), completed_at = NOW()'
    );
    foreach ($steps as $num => [$key, $stepPayload]) {
        $stepStmt->execute([$userId, $num, $key, json_encode($stepPayload, JSON_UNESCAPED_UNICODE)]);
    }

    $today = date('Y-m-d');
    $wCheck = $pdo->prepare('SELECT id FROM weight_history WHERE user_id = ? AND recorded_date = ? LIMIT 1');
    $wCheck->execute([$userId, $today]);
    if (!$wCheck->fetch()) {
        $pdo->prepare(
            'INSERT INTO weight_history (user_id, recorded_date, weight_kg, waist_cm, notes)
             VALUES (?, ?, ?, ?, \'Initial onboarding measurement\')'
        )->execute([$userId, $today, $currentWeightKg, $waistCm]);

        if ($waistCm !== null) {
            $pdo->prepare(
                'INSERT INTO waist_history (user_id, recorded_date, waist_cm, notes)
                 VALUES (?, ?, ?, \'Initial onboarding measurement\')'
            )->execute([$userId, $today, $waistCm]);
        }
    }

    $targets = calculateAndSaveNutritionTargets($pdo, $userId, [
        'age' => $age,
        'biological_sex' => $sex,
        'height_cm' => $heightCm,
        'weight_kg' => $currentWeightKg,
        'activity_level' => $activityLevel,
        'goal' => $goal,
        'body_type_self_desc' => $bodyType,
        'is_pregnant' => (bool) $isPregnant,
        'medical_conditions' => $medicalConditions,
    ], true);

    return [
        'profile' => getUserProfile($pdo, $userId),
        'preferences' => getUserPreferences($pdo, $userId),
        'nutrition_targets' => $targets,
    ];
}

function exportUserGdprData(PDO $pdo, int $userId): array
{
    $fetchAllByUser = static function (string $sql) use ($pdo, $userId): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    };

    return [
        'exported_at' => date(DATE_ATOM),
        'user' => getSafeUserById($pdo, $userId),
        'profile' => getUserProfile($pdo, $userId),
        'preferences' => getUserPreferences($pdo, $userId),
        'onboarding_answers' => $fetchAllByUser('SELECT step_number, step_key, payload, completed_at FROM onboarding_answers WHERE user_id = ?'),
        'nutrition_targets' => $fetchAllByUser('SELECT * FROM nutrition_targets WHERE user_id = ? ORDER BY id DESC'),
        'daily_food_logs' => $fetchAllByUser('SELECT * FROM daily_food_logs WHERE user_id = ? ORDER BY log_date DESC, id DESC'),
        'weight_history' => $fetchAllByUser('SELECT * FROM weight_history WHERE user_id = ? ORDER BY recorded_date DESC'),
        'waist_history' => $fetchAllByUser('SELECT * FROM waist_history WHERE user_id = ? ORDER BY recorded_date DESC'),
        'weekly_meal_plans' => $fetchAllByUser('SELECT * FROM weekly_meal_plans WHERE user_id = ? ORDER BY id DESC'),
        'shopping_lists' => $fetchAllByUser('SELECT * FROM shopping_lists WHERE user_id = ? ORDER BY id DESC'),
        'chat_conversations' => $fetchAllByUser('SELECT * FROM chat_conversations WHERE user_id = ? ORDER BY id DESC'),
    ];
}

function deleteUserAccount(PDO $pdo, int $userId): void
{
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
}
