<?php
/**
 * Jismy Nutrition Calculation Engine (Procedural Service)
 *
 * Formulas:
 * - BMI = weight_kg / (height_m ^ 2)
 * - BMR (Mifflin-St Jeor, 1990):
 *     Male:   10 * weight_kg + 6.25 * height_cm - 5 * age + 5
 *     Female: 10 * weight_kg + 6.25 * height_cm - 5 * age - 161
 * - TDEE = BMR * activity_factor (avoiding double counting)
 * - Macros: Protein 4 kcal/g, Carbs 4 kcal/g, Fat 9 kcal/g
 */

declare(strict_types=1);

const ACTIVITY_FACTORS = [
    'sedentary' => 1.200,
    'lightly_active' => 1.375,
    'moderately_active' => 1.550,
    'very_active' => 1.725,
    'extremely_active' => 1.900,
];

const VALID_GOALS = [
    'lose_fat',
    'build_muscle',
    'recomposition',
    'maintain',
    'gain_weight',
];

function computeNutritionMetrics(array $input): array
{
    $age = (int) ($input['age'] ?? 0);
    $sex = (string) ($input['biological_sex'] ?? 'male');
    $heightCm = (float) ($input['height_cm'] ?? 0);
    $weightKg = (float) ($input['weight_kg'] ?? ($input['current_weight_kg'] ?? 0));
    $activity = (string) ($input['activity_level'] ?? 'moderately_active');
    $goal = (string) ($input['goal'] ?? 'maintain');
    $bodyType = (string) ($input['body_type_self_desc'] ?? 'average');
    $isPregnant = !empty($input['is_pregnant']);
    $medicalConditions = is_array($input['medical_conditions'] ?? null) ? $input['medical_conditions'] : [];

    if ($age < 13 || $age > 105) {
        throw new InvalidArgumentException('L’âge doit être compris entre 13 et 105 ans.');
    }
    if (!in_array($sex, ['male', 'female'], true)) {
        throw new InvalidArgumentException('Sexe biologique invalide (male ou female requis).');
    }
    if ($heightCm < 100 || $heightCm > 250) {
        throw new InvalidArgumentException('La taille doit être comprise entre 100 et 250 cm.');
    }
    if ($weightKg < 30 || $weightKg > 350) {
        throw new InvalidArgumentException('Le poids doit être compris entre 30 et 350 kg.');
    }
    if (!array_key_exists($activity, ACTIVITY_FACTORS)) {
        throw new InvalidArgumentException('Niveau d’activité invalide.');
    }
    if (!in_array($goal, VALID_GOALS, true)) {
        throw new InvalidArgumentException('Objectif nutritionnel invalide.');
    }

    // 1. BMI
    $heightM = $heightCm / 100.0;
    $bmi = round($weightKg / ($heightM * $heightM), 2);
    if ($bmi < 18.5) {
        $bmiCategory = 'Insuffisance pondérale';
    } elseif ($bmi < 25.0) {
        $bmiCategory = 'Corpulence normale';
    } elseif ($bmi < 30.0) {
        $bmiCategory = 'Surpoids';
    } else {
        $bmiCategory = 'Obésité';
    }

    // 2. BMR (Mifflin-St Jeor)
    $bmr = (10.0 * $weightKg) + (6.25 * $heightCm) - (5.0 * $age) + ($sex === 'male' ? 5.0 : -161.0);
    $bmr = round($bmr, 2);

    // 3. TDEE
    $activityFactor = ACTIVITY_FACTORS[$activity];
    $tdee = round($bmr * $activityFactor, 2);

    // 4. Safety & Clinical Guardrails
    $isMinor = $age < 18;
    $hasEatingDisorder = in_array('eating_disorder_history', $medicalConditions, true);
    $hasKidneyDisease = in_array('kidney_disease', $medicalConditions, true);
    $hasAnyClinicalFlag = $isPregnant || count(array_filter($medicalConditions, static fn($c) => $c !== 'none')) > 0;

    $clinicalNotice = null;
    $effectiveGoal = $goal;
    $delta = 0;

    if ($isMinor) {
        if ($goal === 'lose_fat' || $goal === 'recomposition') {
            $effectiveGoal = 'maintain';
        }
        $delta = ($effectiveGoal === 'build_muscle' || $effectiveGoal === 'gain_weight') ? 200 : 0;
        $clinicalNotice = 'Protection mineur (< 18 ans) : Jismy ne génère aucune restriction calorique ni objectif de perte de poids. Vos besoins de maintien et de croissance sont préservés.';
    } elseif ($isPregnant || $hasEatingDisorder) {
        if (in_array($goal, ['lose_fat', 'recomposition'], true)) {
            $effectiveGoal = 'maintain';
        }
        $delta = ($isPregnant && $effectiveGoal === 'maintain') ? 250 : 0;
        $clinicalNotice = 'Indicateur clinique actif : aucune restriction calorique n’est appliquée. Consultez un médecin ou diététicien diplômé pour un suivi adapté.';
    } else {
        $delta = match ($goal) {
            'lose_fat' => -(int) min(500, max(300, round($tdee * 0.18))),
            'recomposition' => ($bodyType === 'slim') ? 0 : -150,
            'maintain' => 0,
            'build_muscle' => 250,
            'gain_weight' => 400,
        };

        if ($hasAnyClinicalFlag && $delta < -250) {
            $delta = -250;
            $clinicalNotice = 'Suivi clinique signalé : le déficit est volontairement modéré. Ces estimations ne constituent pas une prescription médicale.';
        }
    }

    $minSafeCalories = $sex === 'male' ? 1500 : 1200;
    $rawTarget = (int) round($tdee + $delta);
    $calorieTarget = max($minSafeCalories, $rawTarget);

    if (($isMinor || $isPregnant || $hasEatingDisorder) && $calorieTarget < (int) round($tdee)) {
        $calorieTarget = (int) round($tdee);
    }

    // 5. Macronutrient Distribution
    $referenceWeight = $bmi >= 30.0 ? (24.9 * $heightM * $heightM) : $weightKg;

    if ($hasKidneyDisease) {
        $proteinPerKg = 1.1;
    } else {
        $proteinPerKg = match ($effectiveGoal) {
            'build_muscle', 'recomposition' => 1.85,
            'lose_fat' => 1.80,
            'gain_weight', 'maintain' => 1.50,
        };
    }

    $proteinG = (int) round($referenceWeight * $proteinPerKg);
    $maxProteinG = (int) floor(($calorieTarget * 0.35) / 4);
    $proteinG = max(50, min($proteinG, $maxProteinG));

    $fatPct = match ($effectiveGoal) {
        'lose_fat' => 0.27,
        'build_muscle', 'gain_weight' => 0.25,
        default => 0.28,
    };
    $minFatG = (int) round($referenceWeight * 0.65);
    $fatG = max($minFatG, (int) round(($calorieTarget * $fatPct) / 9));

    $remainingKcalForCarbs = $calorieTarget - ($proteinG * 4) - ($fatG * 9);
    if ($remainingKcalForCarbs < 320) {
        $fatG = max(35, (int) floor(($calorieTarget - ($proteinG * 4) - 320) / 9));
        $remainingKcalForCarbs = $calorieTarget - ($proteinG * 4) - ($fatG * 9);
    }
    $carbsG = max(60, (int) round($remainingKcalForCarbs / 4));

    // Exact mathematical consistency: Calories = P*4 + C*4 + F*9
    $calorieTarget = ($proteinG * 4) + ($carbsG * 4) + ($fatG * 9);
    $actualDelta = $calorieTarget - (int) round($tdee);
    $fiberG = max(25, (int) round(($calorieTarget / 1000) * 14));

    $bmiDisclaimer = 'Estimation informative basée sur la formule de Mifflin-St Jeor et l’IMC (outil de dépistage ne distinguant pas masse grasse et masse musculaire). Ces valeurs ne constituent ni un diagnostic ni une prescription médicale ; consultez un professionnel de santé en cas de besoin.';

    $explanation = sprintf(
        'BMR (Mifflin-St Jeor) = %.0f kcal × facteur d’activité (%.3f) = TDEE %.0f kcal, ajusté de %+d kcal pour l’objectif "%s" → %d kcal/jour (%d g protéines, %d g glucides, %d g lipides).',
        $bmr,
        $activityFactor,
        $tdee,
        $actualDelta,
        $effectiveGoal,
        $calorieTarget,
        $proteinG,
        $carbsG,
        $fatG
    );

    return [
        'bmi' => $bmi,
        'bmi_category' => $bmiCategory,
        'bmr' => $bmr,
        'tdee' => $tdee,
        'activity_factor' => $activityFactor,
        'calorie_target' => $calorieTarget,
        'protein_g' => $proteinG,
        'carbs_g' => $carbsG,
        'fat_g' => $fatG,
        'fiber_g' => $fiberG,
        'deficit_or_surplus_kcal' => $actualDelta,
        'goal' => $effectiveGoal,
        'formula_version' => 'mifflin_st_jeor_v1',
        'bmi_disclaimer' => $bmiDisclaimer,
        'explanation' => $explanation,
        'clinical_notice' => $clinicalNotice,
        'notes' => $clinicalNotice ?? $bmiDisclaimer,
    ];
}

function calculateAndSaveNutritionTargets(PDO $pdo, int $userId, array $input, bool $save = false): array
{
    $metrics = computeNutritionMetrics($input);

    if (!$save) {
        return $metrics;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE nutrition_targets SET is_active = 0 WHERE user_id = ?')->execute([$userId]);

        $stmt = $pdo->prepare(
            'INSERT INTO nutrition_targets (
                user_id, bmi, bmi_category, bmr, tdee, activity_factor,
                calorie_target, protein_g, carbs_g, fat_g, fiber_g,
                deficit_or_surplus_kcal, goal, formula_version, is_active, notes, calculated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())'
        );
        $stmt->execute([
            $userId,
            $metrics['bmi'],
            $metrics['bmi_category'],
            $metrics['bmr'],
            $metrics['tdee'],
            $metrics['activity_factor'],
            $metrics['calorie_target'],
            $metrics['protein_g'],
            $metrics['carbs_g'],
            $metrics['fat_g'],
            $metrics['fiber_g'],
            $metrics['deficit_or_surplus_kcal'],
            $metrics['goal'],
            $metrics['formula_version'],
            $metrics['notes'],
        ]);
        $targetId = (int) $pdo->lastInsertId();
        $pdo->commit();

        $metrics['id'] = $targetId;
        $metrics['is_active'] = 1;
        return $metrics;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function getActiveNutritionTarget(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, bmi, bmi_category, bmr, tdee, activity_factor,
                calorie_target, protein_g, carbs_g, fat_g, fiber_g,
                deficit_or_surplus_kcal, goal, formula_version, is_active, notes, calculated_at
         FROM nutrition_targets
         WHERE user_id = ? AND is_active = 1
         ORDER BY id DESC
         LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $row['id'] = (int) $row['id'];
    $row['user_id'] = (int) $row['user_id'];
    $row['bmi'] = (float) $row['bmi'];
    $row['bmr'] = (float) $row['bmr'];
    $row['tdee'] = (float) $row['tdee'];
    $row['activity_factor'] = (float) $row['activity_factor'];
    $row['calorie_target'] = (int) $row['calorie_target'];
    $row['protein_g'] = (int) $row['protein_g'];
    $row['carbs_g'] = (int) $row['carbs_g'];
    $row['fat_g'] = (int) $row['fat_g'];
    $row['fiber_g'] = (int) $row['fiber_g'];
    $row['deficit_or_surplus_kcal'] = (int) $row['deficit_or_surplus_kcal'];
    $row['is_active'] = (int) $row['is_active'];
    $row['bmi_disclaimer'] = 'Estimation informative basée sur la formule de Mifflin-St Jeor et l’IMC (outil de dépistage ne distinguant pas masse grasse et masse musculaire). Ces valeurs ne constituent ni un diagnostic ni une prescription médicale.';
    $row['explanation'] = sprintf(
        'BMR = %.0f kcal × %.3f = TDEE %.0f kcal (%+d kcal) → %d kcal/jour (%dg P · %dg G · %dg L).',
        $row['bmr'],
        $row['activity_factor'],
        $row['tdee'],
        $row['deficit_or_surplus_kcal'],
        $row['calorie_target'],
        $row['protein_g'],
        $row['carbs_g'],
        $row['fat_g']
    );
    if (!empty($row['notes']) && !str_starts_with($row['notes'], 'Estimation informative')) {
        $row['clinical_notice'] = $row['notes'];
    }

    return $row;
}
