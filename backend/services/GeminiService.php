<?php
/**
 * Jismy AI Nutrition Chatbot Service (Google Gemini Backend Integration + Grounded Fallback)
 */

declare(strict_types=1);

require_once __DIR__ . '/UserService.php';
require_once __DIR__ . '/NutritionCalculator.php';
require_once __DIR__ . '/TrackingService.php';
require_once __DIR__ . '/MealPlanGenerator.php';
require_once __DIR__ . '/ProgressService.php';

function getLatestChatHistory(PDO $pdo, int $userId, ?int $conversationId = null): array
{
    if ($conversationId !== null && $conversationId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM chat_conversations WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$conversationId, $userId]);
        $conv = $stmt->fetch();
    } else {
        $stmt = $pdo->prepare('SELECT * FROM chat_conversations WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 1');
        $stmt->execute([$userId]);
        $conv = $stmt->fetch();
    }

    if (!$conv) {
        return [
            'conversation_id' => null,
            'messages' => [],
        ];
    }

    $convId = (int) $conv['id'];
    $msgStmt = $pdo->prepare(
        'SELECT id, role, content, metadata, created_at
         FROM chat_messages
         WHERE conversation_id = ? AND role IN (\'user\', \'assistant\')
         ORDER BY id ASC
         LIMIT 100'
    );
    $msgStmt->execute([$convId]);
    $messages = $msgStmt->fetchAll();

    foreach ($messages as &$m) {
        $m['id'] = (int) $m['id'];
        $meta = decodeJsonColumn($m['metadata'] ?? null, []);
        $m['fallback'] = !empty($meta['fallback']);
        unset($m['metadata']);
    }

    return [
        'conversation_id' => $convId,
        'messages' => $messages,
    ];
}

function buildChatbotUserContext(PDO $pdo, int $userId): array
{
    $user = getSafeUserById($pdo, $userId);
    $profile = getUserProfile($pdo, $userId);
    $prefs = getUserPreferences($pdo, $userId);
    $targets = getActiveNutritionTarget($pdo, $userId);
    $tracking = getDailyTrackingSummary($pdo, $userId);
    $plan = getFormattedActiveMealPlan($pdo, $userId);
    $progress = getProgressHistoryAndEvaluation($pdo, $userId);

    $todayPlanMeals = [];
    if ($plan && !empty($plan['days'])) {
        $today = date('Y-m-d');
        foreach ($plan['days'] as $day) {
            if ($day['meal_date'] === $today) {
                $todayPlanMeals = $day['meals'];
                break;
            }
        }
        if ($todayPlanMeals === []) {
            $todayPlanMeals = $plan['days'][0]['meals'] ?? [];
        }
    }

    return [
        'user' => $user,
        'profile' => $profile,
        'preferences' => $prefs,
        'targets' => $targets,
        'tracking' => $tracking,
        'today_plan_meals' => $todayPlanMeals,
        'progress_stats' => $progress['stats'] ?? [],
    ];
}

function buildGeminiSystemInstruction(array $ctx, string $lang): string
{
    $langLabel = match ($lang) {
        'en' => 'English',
        'ar' => 'Arabic',
        default => 'French',
    };

    $userName = $ctx['user']['first_name'] ?? 'User';
    $profile = $ctx['profile'];
    $prefs = $ctx['preferences'];
    $targets = $ctx['targets'];
    $tracking = $ctx['tracking'];
    $todayMeals = $ctx['today_plan_meals'] ?? [];
    $progressStats = $ctx['progress_stats'] ?? [];

    $lines = [
        "You are Jismy Coach IA, a specialized, supportive nutrition assistant inside the Jismy platform.",
        "Always reply in $langLabel.",
        "STRICT SAFETY & ARCHITECTURE RULES:",
        "1. Never diagnose diseases, never prescribe medical treatments, and recommend a qualified physician or dietitian for medical questions.",
        "2. Never invent or independently modify the user's calorie/macro targets (the backend PHP NutritionCalculator is the sole source of truth).",
        "3. Never recommend extreme diets, starvation, or intake below safe minimums (1500 kcal men / 1200 kcal women).",
        "4. Respect the user's allergies, forbidden foods, and dietary restrictions strictly.",
        "5. Ground numerical answers strictly in the live Jismy data below.",
        "",
        "USER CONTEXT:",
        "- Name: $userName",
    ];

    if ($profile) {
        $lines[] = sprintf(
            '- Profile: age %d, sex %s, height %.1f cm, weight %.1f kg, goal %s, activity %s, clinical_care_flag=%s',
            $profile['age'],
            $profile['biological_sex'],
            $profile['height_cm'],
            $profile['current_weight_kg'],
            $profile['goal'],
            $profile['activity_level'],
            $profile['clinical_care_flag'] ? 'true' : 'false'
        );
    }
    if ($prefs) {
        $lines[] = '- Allergies: ' . implode(', ', $prefs['allergies'] ?: ['none']);
        $lines[] = '- Dietary restrictions: ' . implode(', ', $prefs['dietary_restrictions'] ?: ['none']);
        $lines[] = '- Disliked foods: ' . implode(', ', $prefs['disliked_foods'] ?: ['none']);
        $lines[] = '- Country/Currency/Budget: ' . ($prefs['country'] ?? 'Algeria') . ' / ' . ($prefs['currency'] ?? 'DZD') . ' / ' . ($prefs['daily_budget'] ?? 'unspecified');
    }
    if ($targets) {
        $lines[] = sprintf(
            '- Active Daily Targets: %d kcal | Protein %dg | Carbs %dg | Fat %dg | Fiber %dg (BMR %.0f, TDEE %.0f)',
            $targets['calorie_target'],
            $targets['protein_g'],
            $targets['carbs_g'],
            $targets['fat_g'],
            $targets['fiber_g'],
            $targets['bmr'],
            $targets['tdee']
        );
    } else {
        $lines[] = '- Active Daily Targets: Not calculated yet (user should complete onboarding quiz).';
    }

    $consumed = $tracking['consumed'];
    $lines[] = sprintf(
        '- Today Consumed (%s): %.0f kcal | Protein %.1fg | Carbs %.1fg | Fat %.1fg',
        $tracking['date'],
        $consumed['calories'],
        $consumed['protein_g'],
        $consumed['carbs_g'],
        $consumed['fat_g']
    );
    if (!empty($tracking['remaining'])) {
        $rem = $tracking['remaining'];
        $lines[] = sprintf(
            '- Today Remaining: %.0f kcal | Protein %.1fg | Carbs %.1fg | Fat %.1fg',
            $rem['calories'],
            $rem['protein_g'],
            $rem['carbs_g'],
            $rem['fat_g']
        );
    }

    if ($todayMeals !== []) {
        $mealSummaries = [];
        foreach ($todayMeals as $m) {
            $mealSummaries[] = sprintf('%s (%.0f kcal)', $m['meal_name_fr'], $m['total_calories']);
        }
        $lines[] = '- Planned meals today: ' . implode(' | ', $mealSummaries);
    }

    if (!empty($progressStats['total_entries'])) {
        $lines[] = sprintf(
            '- Progress: %d weigh-ins, latest %.1f kg, change %+.2f kg, avg adherence %s%%',
            $progressStats['total_entries'],
            $progressStats['latest_weight_kg'] ?? 0,
            $progressStats['weight_change_kg'] ?? 0,
            $progressStats['average_adherence'] ?? 'N/A'
        );
    }

    return implode("\n", $lines);
}

function callGeminiApi(string $systemInstruction, array $historyMessages, string $userMessage): ?string
{
    $apiKey = trim((string) jismyEnv('GEMINI_API_KEY', ''));
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }

    $model = trim((string) jismyEnv('GEMINI_MODEL', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';

    $contents = [];
    foreach (array_slice($historyMessages, -10) as $msg) {
        $contents[] = [
            'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => (string) $msg['content']]],
        ];
    }
    $contents[] = [
        'role' => 'user',
        'parts' => [['text' => $userMessage]],
    ];

    $body = [
        'systemInstruction' => [
            'parts' => [['text' => $systemInstruction]],
        ],
        'contents' => $contents,
        'generationConfig' => [
            'temperature' => 0.6,
            'maxOutputTokens' => 700,
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT => 18,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        error_log('[Gemini API Error] HTTP ' . $httpCode . ' ' . $curlErr);
        return null;
    }

    $decoded = json_decode($response, true);
    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
    return is_string($text) && trim($text) !== '' ? trim($text) : null;
}

function buildFallbackNutritionReply(array $ctx, string $message, string $lang): string
{
    $lower = mb_strtolower($message, 'UTF-8');
    $targets = $ctx['targets'];
    $consumed = $ctx['tracking']['consumed'];
    $remaining = $ctx['tracking']['remaining'];
    $name = $ctx['user']['first_name'] ?? '';

    $isMedicalAsk = preg_match('/(diagnostic|maladie|médicament|diabète|ordonnance|diagnose|disease|medicine|مرض|تشخيص|دواء)/u', $lower) === 1;
    if ($isMedicalAsk) {
        return match ($lang) {
            'en' => "I am a nutrition assistant and cannot provide medical diagnoses or prescriptions. Please consult a qualified physician or dietitian for medical advice tailored to your health condition.",
            'ar' => "أنا مساعد تغذية ولا أستطيع تقديم تشخيص طبي أو وصفات علاجية. يُرجى استشارة طبيب أو أخصائي تغذية مؤهل لحالتك الصحية.",
            default => "Je suis un assistant nutritionnel et je ne peux pas établir de diagnostic médical ni prescrire de traitement. Consultez un médecin ou un diététicien diplômé pour un avis médical.",
        };
    }

    if (preg_match('/(protéin|protein|بروتين)/u', $lower) === 1 && $targets && $remaining) {
        return match ($lang) {
            'en' => sprintf(
                "Today you have consumed %.1fg of protein out of your %dg target. You have %.1fg of protein remaining. Good options: chicken breast, eggs, tuna, Greek yogurt, or lentils.",
                $consumed['protein_g'], $targets['protein_g'], $remaining['protein_g']
            ),
            'ar' => sprintf(
                "تناولت اليوم %.1f غ من البروتين من أصل هدفك البالغ %d غ. المتبقي لك هو %.1f غ. خيارات جيدة: صدر الدجاج، البيض، التونة، الزبادي أو العدس.",
                $consumed['protein_g'], $targets['protein_g'], $remaining['protein_g']
            ),
            default => sprintf(
                "Aujourd’hui, vous avez consommé %.1f g de protéines sur un objectif de %d g. Il vous reste %.1f g de protéines. Idées rapides : blanc de poulet, œufs, thon, fromage blanc 0%% ou lentilles.",
                $consumed['protein_g'], $targets['protein_g'], $remaining['protein_g']
            ),
        };
    }

    if (preg_match('/(calori|kcal|reste|remaining|eat today|سعرة|سعرات)/u', $lower) === 1 && $targets && $remaining) {
        return match ($lang) {
            'en' => sprintf(
                "Your daily calorie target is %d kcal. Today you consumed %.0f kcal and have %.0f kcal remaining (P: %.0fg, C: %.0fg, F: %.0fg left).",
                $targets['calorie_target'], $consumed['calories'], $remaining['calories'],
                $remaining['protein_g'], $remaining['carbs_g'], $remaining['fat_g']
            ),
            'ar' => sprintf(
                "هدفك اليومي هو %d سعرة حرارية. استهلكت اليوم %.0f سعرة وتبقى لك %.0f سعرة (بروتين متبقي: %.0f غ).",
                $targets['calorie_target'], $consumed['calories'], $remaining['calories'], $remaining['protein_g']
            ),
            default => sprintf(
                "Votre objectif quotidien estimé est de %d kcal. Vous avez consommé %.0f kcal aujourd’hui et il vous reste %.0f kcal (P: %.0fg, G: %.0fg, L: %.0fg restants).",
                $targets['calorie_target'], $consumed['calories'], $remaining['calories'],
                $remaining['protein_g'], $remaining['carbs_g'], $remaining['fat_g']
            ),
        };
    }

    if (preg_match('/(remplac|substit|riz|pomme de terre|potato|rice|استبدال|أرز|بطاطا)/u', $lower) === 1) {
        return match ($lang) {
            'en' => "Yes! 100g of cooked basmati rice (~128 kcal, 28g carbs) can be replaced by about 150g of boiled potatoes (~129 kcal, 30g carbs) or 115g of cooked wheat couscous. Use the 'Replace' button in your 7-day meal plan for exact automatic conversion.",
            'ar' => "نعم! يمكن استبدال 100 غ من الأرز المطبوخ (~128 سعرة) بحوالي 150 غ من البطاطا المسلوقة (~129 سعرة) أو 115 غ من الكسكس المطبوخ. يمكنك استخدام زر الاستبدال في خطة الوجبات للحصول على الكمية الدقيقة.",
            default => "Oui ! 100 g de riz basmati cuit (~128 kcal, 28 g glucides) peuvent être remplacés par environ 150 g de pommes de terre bouillies (~129 kcal, 30 g glucides) ou 115 g de couscous cuit. Utilisez le bouton « Remplacer » dans votre Plan 7 jours pour un ajustement exact.",
        };
    }

    if (preg_match('/(entraînement|sport|workout|training|avant|pre-workout|تمرين)/u', $lower) === 1) {
        return match ($lang) {
            'en' => "60–90 minutes before training, aim for easily digestible carbs + moderate protein and low fat (for example: oats or a banana with Greek yogurt/eggs).",
            'ar' => "قبل التمرين بـ 60-90 دقيقة، تناول كربوهيدرات سهلة الهضم مع بروتين معتدل ودهون قليلة، مثل: شوفان أو موزة مع زبادي أو بياض بيض.",
            default => "60 à 90 minutes avant l’entraînement, privilégiez des glucides digestes + une source de protéines modérée et peu de lipides : par exemple une banane + yaourt nature/fromage blanc, ou des flocons d’avoine avec œufs.",
        };
    }

    if (!$targets) {
        return match ($lang) {
            'en' => "Hello $name! Please complete the onboarding quiz or the Nutrition Calculator so I can personalize your calories, macros, and meal advice.",
            'ar' => "مرحباً $name! يُرجى إكمال استبيان البداية أو حاسبة التغذية حتى أتمكن من تخصيص السعرات والماكروز ونصائح الوجبات لك.",
            default => "Bonjour $name ! Complétez votre questionnaire d’onboarding ou le calculateur nutritionnel pour que je puisse baser mes conseils sur vos besoins exacts.",
        };
    }

    return match ($lang) {
        'en' => sprintf(
            "Hello %s! Your current target is %d kcal/day (%dg protein, %dg carbs, %dg fat). Today you are at %.0f kcal consumed with %.0f kcal remaining.",
            $name, $targets['calorie_target'], $targets['protein_g'], $targets['carbs_g'], $targets['fat_g'],
            $consumed['calories'], $remaining['calories'] ?? 0
        ),
        'ar' => sprintf(
            "مرحباً %s! هدفك الحالي هو %d سعرة يومياً (%d غ بروتين، %d غ كربوهيدرات، %d غ دهون). استهلكت اليوم %.0f سعرة وتبقى %.0f سعرة.",
            $name, $targets['calorie_target'], $targets['protein_g'], $targets['carbs_g'], $targets['fat_g'],
            $consumed['calories'], $remaining['calories'] ?? 0
        ),
        default => sprintf(
            "Bonjour %s ! Votre cible actuelle est de %d kcal/jour (%d g protéines, %d g glucides, %d g lipides). Aujourd’hui vous êtes à %.0f kcal consommées (%.0f kcal restantes).",
            $name, $targets['calorie_target'], $targets['protein_g'], $targets['carbs_g'], $targets['fat_g'],
            $consumed['calories'], $remaining['calories'] ?? 0
        ),
    };
}

function handleChatMessage(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['message']);
    checkRateLimit($pdo, 'chat_user:' . $userId, 30, 900);

    $message = sanitizeString((string) $payload['message'], 2000);
    if ($message === '') {
        throw new InvalidArgumentException('Le message ne peut pas être vide.');
    }

    $ctx = buildChatbotUserContext($pdo, $userId);
    $lang = (string) ($payload['language'] ?? ($ctx['user']['preferred_language'] ?? 'fr'));
    if (!in_array($lang, ['fr', 'en', 'ar'], true)) {
        $lang = 'fr';
    }

    $conversationId = isset($payload['conversation_id']) && (int) $payload['conversation_id'] > 0
        ? (int) $payload['conversation_id']
        : null;

    if ($conversationId !== null) {
        $check = $pdo->prepare('SELECT id FROM chat_conversations WHERE id = ? AND user_id = ? LIMIT 1');
        $check->execute([$conversationId, $userId]);
        if (!$check->fetch()) {
            $conversationId = null;
        }
    }

    if ($conversationId === null) {
        $title = mb_substr($message, 0, 80, 'UTF-8');
        $pdo->prepare('INSERT INTO chat_conversations (user_id, title, language) VALUES (?, ?, ?)')
            ->execute([$userId, $title, $lang]);
        $conversationId = (int) $pdo->lastInsertId();
    }

    $histStmt = $pdo->prepare(
        'SELECT role, content FROM chat_messages
         WHERE conversation_id = ? AND role IN (\'user\', \'assistant\')
         ORDER BY id DESC LIMIT 10'
    );
    $histStmt->execute([$conversationId]);
    $recentHistory = array_reverse($histStmt->fetchAll());

    $systemInstruction = buildGeminiSystemInstruction($ctx, $lang);
    $aiReply = callGeminiApi($systemInstruction, $recentHistory, $message);
    $isFallback = false;

    if ($aiReply === null) {
        $aiReply = buildFallbackNutritionReply($ctx, $message, $lang);
        $isFallback = true;
    }

    $msgStmt = $pdo->prepare(
        'INSERT INTO chat_messages (conversation_id, role, content, metadata) VALUES (?, ?, ?, ?)'
    );
    $msgStmt->execute([$conversationId, 'user', $message, null]);
    $msgStmt->execute([
        $conversationId,
        'assistant',
        $aiReply,
        json_encode(['fallback' => $isFallback, 'language' => $lang]),
    ]);

    $pdo->prepare('UPDATE chat_conversations SET updated_at = NOW() WHERE id = ?')->execute([$conversationId]);

    return [
        'conversation_id' => $conversationId,
        'reply' => $aiReply,
        'fallback' => $isFallback,
    ];
}
