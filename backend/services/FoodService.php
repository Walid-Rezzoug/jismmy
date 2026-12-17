<?php
/**
 * Food Database, Raw/Cooked Conversions & External API Integrations (USDA & Open Food Facts)
 */

declare(strict_types=1);

function getFoodCategories(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT id, slug, name_fr, name_en, name_ar, icon, sort_order
         FROM food_categories
         ORDER BY sort_order ASC, id ASC'
    );
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['sort_order'] = (int) $r['sort_order'];
    }
    return $rows;
}

function formatFoodRow(array $row): array
{
    $row['id'] = isset($row['id']) ? (int) $row['id'] : null;
    $row['category_id'] = isset($row['category_id']) && $row['category_id'] !== null ? (int) $row['category_id'] : null;
    $row['calories_per_100g'] = round((float) $row['calories_per_100g'], 2);
    $row['protein_per_100g'] = round((float) $row['protein_per_100g'], 2);
    $row['carbs_per_100g'] = round((float) $row['carbs_per_100g'], 2);
    $row['fat_per_100g'] = round((float) $row['fat_per_100g'], 2);
    $row['fiber_per_100g'] = round((float) ($row['fiber_per_100g'] ?? 0), 2);
    $row['default_serving_g'] = round((float) ($row['default_serving_g'] ?? 100), 2);
    $row['raw_to_cooked_ratio'] = round((float) ($row['raw_to_cooked_ratio'] ?? 1), 2);
    $row['is_estimated'] = (int) ($row['is_estimated'] ?? 0);
    $row['is_verified'] = (int) ($row['is_verified'] ?? 0);
    if (isset($row['region_tags']) && is_string($row['region_tags'])) {
        $row['region_tags'] = decodeJsonColumn($row['region_tags'], []);
    }
    return $row;
}

function calculateFoodMacrosForQuantity(array $food, float $quantityG, ?string $requestedState = null): array
{
    $baseState = (string) ($food['cooking_state'] ?? 'ready');
    $state = $requestedState && in_array($requestedState, ['raw', 'cooked', 'ready'], true)
        ? $requestedState
        : $baseState;

    $ratio = (float) ($food['raw_to_cooked_ratio'] ?? 1.0);
    if ($ratio <= 0.0) {
        $ratio = 1.0;
    }

    $effectiveGrams = $quantityG;
    if ($baseState !== 'ready' && $state !== 'ready' && $baseState !== $state) {
        if ($baseState === 'raw' && $state === 'cooked') {
            $effectiveGrams = $quantityG / $ratio;
        } elseif ($baseState === 'cooked' && $state === 'raw') {
            $effectiveGrams = $quantityG * $ratio;
        }
    }

    $factor = $effectiveGrams / 100.0;

    return [
        'cooking_state' => $state,
        'calories' => round((float) $food['calories_per_100g'] * $factor, 2),
        'protein_g' => round((float) $food['protein_per_100g'] * $factor, 2),
        'carbs_g' => round((float) $food['carbs_per_100g'] * $factor, 2),
        'fat_g' => round((float) $food['fat_per_100g'] * $factor, 2),
        'fiber_g' => round((float) ($food['fiber_per_100g'] ?? 0) * $factor, 2),
    ];
}

function getFoodById(PDO $pdo, int $foodId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT f.*, fc.slug AS category_slug, fc.name_fr AS category_name_fr,
                fc.name_en AS category_name_en, fc.name_ar AS category_name_ar
         FROM foods f
         LEFT JOIN food_categories fc ON fc.id = f.category_id
         WHERE f.id = ? LIMIT 1'
    );
    $stmt->execute([$foodId]);
    $row = $stmt->fetch();
    return $row ? formatFoodRow($row) : null;
}

function searchInternalFoods(PDO $pdo, string $query = '', ?int $categoryId = null, int $limit = 60): array
{
    $sql = 'SELECT f.*, fc.slug AS category_slug, fc.name_fr AS category_name_fr,
                   fc.name_en AS category_name_en, fc.name_ar AS category_name_ar
            FROM foods f
            LEFT JOIN food_categories fc ON fc.id = f.category_id
            WHERE 1 = 1';
    $params = [];

    if ($categoryId !== null && $categoryId > 0) {
        $sql .= ' AND f.category_id = ?';
        $params[] = $categoryId;
    }

    $trimmed = trim($query);
    if ($trimmed !== '') {
        $like = '%' . $trimmed . '%';
        $sql .= ' AND (f.name_fr LIKE ? OR f.name_en LIKE ? OR f.name_ar LIKE ? OR f.brand LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY f.is_verified DESC, f.source = \'internal\' DESC, f.id ASC LIMIT ' . max(1, min(100, $limit));

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return array_map('formatFoodRow', $stmt->fetchAll());
}

function httpJsonCurl(string $url, string $method = 'GET', ?array $postData = null, int $timeoutSec = 6): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }

    $ch = curl_init();
    $headers = [
        'Accept: application/json',
        'User-Agent: JismyNutritionPlatform/2.0',
    ];

    $opts = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => true,
    ];

    if (strtoupper($method) === 'POST') {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($postData ?? [], JSON_UNESCAPED_UNICODE);
    }

    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $body = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($body === false || $httpCode < 200 || $httpCode >= 300) {
        if ($curlErr !== '') {
            error_log('[cURL External API Error] ' . $curlErr);
        }
        return null;
    }

    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : null;
}

function readFoodApiCache(PDO $pdo, string $cacheKey): ?array
{
    $stmt = $pdo->prepare(
        'SELECT response_json FROM food_api_cache WHERE cache_key = ? AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([$cacheKey]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $decoded = json_decode((string) $row['response_json'], true);
    return is_array($decoded) ? $decoded : null;
}

function writeFoodApiCache(PDO $pdo, string $cacheKey, string $source, string $queryText, array $items): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO food_api_cache (cache_key, source, query_text, response_json, expires_at)
         VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))
         ON DUPLICATE KEY UPDATE response_json = VALUES(response_json), expires_at = VALUES(expires_at)'
    );
    $stmt->execute([
        $cacheKey,
        $source,
        mb_substr($queryText, 0, 255, 'UTF-8'),
        json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

function searchUsdaFoods(PDO $pdo, string $query, int $limit = 8): array
{
    $apiKey = trim((string) jismyEnv('USDA_API_KEY', ''));
    $cleanQuery = trim($query);
    if ($apiKey === '' || mb_strlen($cleanQuery, 'UTF-8') < 2) {
        return [];
    }

    $cacheKey = hash('sha256', 'usda:' . mb_strtolower($cleanQuery, 'UTF-8'));
    $cached = readFoodApiCache($pdo, $cacheKey);
    if ($cached !== null) {
        return $cached;
    }

    $url = 'https://api.nal.usda.gov/fdc/v1/foods/search?api_key=' . urlencode($apiKey);
    $payload = httpJsonCurl($url, 'POST', [
        'query' => $cleanQuery,
        'pageSize' => $limit,
        'dataType' => ['Foundation', 'SR Legacy', 'Branded'],
    ]);

    if (!$payload || empty($payload['foods']) || !is_array($payload['foods'])) {
        return [];
    }

    $results = [];
    foreach ($payload['foods'] as $item) {
        $nutrients = [];
        foreach (($item['foodNutrients'] ?? []) as $fn) {
            $num = (string) ($fn['nutrientNumber'] ?? ($fn['nutrientId'] ?? ''));
            $val = (float) ($fn['value'] ?? 0);
            $nutrients[$num] = $val;
        }

        $kcal = $nutrients['208'] ?? ($nutrients['1008'] ?? 0.0);
        $prot = $nutrients['203'] ?? ($nutrients['1003'] ?? 0.0);
        $carbs = $nutrients['205'] ?? ($nutrients['1005'] ?? 0.0);
        $fat = $nutrients['204'] ?? ($nutrients['1004'] ?? 0.0);
        $fiber = $nutrients['291'] ?? ($nutrients['1079'] ?? 0.0);

        $desc = sanitizeString((string) ($item['description'] ?? ''), 191);
        if ($desc === '') {
            continue;
        }

        $results[] = [
            'id' => null,
            'external_id' => (string) ($item['fdcId'] ?? ''),
            'source' => 'usda',
            'category_id' => null,
            'name_fr' => $desc,
            'name_en' => $desc,
            'name_ar' => null,
            'brand' => sanitizeString((string) ($item['brandOwner'] ?? ''), 120) ?: null,
            'calories_per_100g' => round((float) $kcal, 2),
            'protein_per_100g' => round((float) $prot, 2),
            'carbs_per_100g' => round((float) $carbs, 2),
            'fat_per_100g' => round((float) $fat, 2),
            'fiber_per_100g' => round((float) $fiber, 2),
            'default_serving_g' => 100.0,
            'cooking_state' => 'ready',
            'raw_to_cooked_ratio' => 1.0,
            'budget_tier' => 'medium',
            'is_estimated' => 0,
            'is_verified' => 0,
        ];
    }

    writeFoodApiCache($pdo, $cacheKey, 'usda', $cleanQuery, $results);
    return $results;
}

function searchOpenFoodFacts(PDO $pdo, string $query, int $limit = 8): array
{
    $cleanQuery = trim($query);
    if (mb_strlen($cleanQuery, 'UTF-8') < 2) {
        return [];
    }

    $cacheKey = hash('sha256', 'off:' . mb_strtolower($cleanQuery, 'UTF-8'));
    $cached = readFoodApiCache($pdo, $cacheKey);
    if ($cached !== null) {
        return $cached;
    }

    $url = 'https://world.openfoodfacts.org/cgi/search.pl?' . http_build_query([
        'search_terms' => $cleanQuery,
        'search_simple' => 1,
        'action' => 'process',
        'json' => 1,
        'page_size' => $limit,
        'fields' => 'code,product_name,product_name_fr,product_name_en,brands,nutriments',
    ]);

    $payload = httpJsonCurl($url, 'GET');
    if (!$payload || empty($payload['products']) || !is_array($payload['products'])) {
        return [];
    }

    $results = [];
    foreach ($payload['products'] as $p) {
        $nutriments = $p['nutriments'] ?? [];
        if (!is_array($nutriments)) {
            continue;
        }
        $nameFr = sanitizeString((string) ($p['product_name_fr'] ?? ($p['product_name'] ?? '')), 191);
        $nameEn = sanitizeString((string) ($p['product_name_en'] ?? ($p['product_name'] ?? $nameFr)), 191);
        if ($nameFr === '' && $nameEn === '') {
            continue;
        }
        $nameFr = $nameFr ?: $nameEn;
        $nameEn = $nameEn ?: $nameFr;

        $kcal = isset($nutriments['energy-kcal_100g'])
            ? (float) $nutriments['energy-kcal_100g']
            : (isset($nutriments['energy_100g']) ? round((float) $nutriments['energy_100g'] / 4.184, 2) : 0.0);

        if ($kcal <= 0 && empty($nutriments['proteins_100g'])) {
            continue;
        }

        $results[] = [
            'id' => null,
            'external_id' => sanitizeString((string) ($p['code'] ?? ''), 128),
            'source' => 'open_food_facts',
            'category_id' => null,
            'name_fr' => $nameFr,
            'name_en' => $nameEn,
            'name_ar' => null,
            'brand' => sanitizeString((string) ($p['brands'] ?? ''), 120) ?: null,
            'calories_per_100g' => round(max(0.0, $kcal), 2),
            'protein_per_100g' => round(max(0.0, (float) ($nutriments['proteins_100g'] ?? 0)), 2),
            'carbs_per_100g' => round(max(0.0, (float) ($nutriments['carbohydrates_100g'] ?? 0)), 2),
            'fat_per_100g' => round(max(0.0, (float) ($nutriments['fat_100g'] ?? 0)), 2),
            'fiber_per_100g' => round(max(0.0, (float) ($nutriments['fiber_100g'] ?? 0)), 2),
            'default_serving_g' => 100.0,
            'cooking_state' => 'ready',
            'raw_to_cooked_ratio' => 1.0,
            'budget_tier' => 'medium',
            'is_estimated' => isset($nutriments['energy-kcal_100g']) ? 0 : 1,
            'is_verified' => 0,
        ];
    }

    writeFoodApiCache($pdo, $cacheKey, 'open_food_facts', $cleanQuery, $results);
    return $results;
}

function searchFoodsCombined(PDO $pdo, string $query = '', ?int $categoryId = null, bool $includeExternal = true): array
{
    $internal = searchInternalFoods($pdo, $query, $categoryId);
    $usda = [];
    $off = [];

    if ($includeExternal && mb_strlen(trim($query), 'UTF-8') >= 2) {
        $usda = searchUsdaFoods($pdo, $query);
        $off = searchOpenFoodFacts($pdo, $query);
    }

    return [
        'internal' => $internal,
        'usda' => $usda,
        'open_food_facts' => $off,
    ];
}

function importExternalFood(PDO $pdo, int $userId, array $payload): array
{
    $source = (string) ($payload['source'] ?? 'open_food_facts');
    if (!in_array($source, ['internal', 'usda', 'open_food_facts'], true)) {
        throw new InvalidArgumentException('Source alimentaire invalide.');
    }

    $externalId = sanitizeString((string) ($payload['external_id'] ?? ''), 128) ?: null;
    if ($externalId !== null && $source !== 'internal') {
        $check = $pdo->prepare('SELECT * FROM foods WHERE source = ? AND external_id = ? LIMIT 1');
        $check->execute([$source, $externalId]);
        $existing = $check->fetch();
        if ($existing) {
            return formatFoodRow($existing);
        }
    }

    $nameFr = sanitizeString((string) ($payload['name_fr'] ?? ($payload['name_en'] ?? '')), 191);
    $nameEn = sanitizeString((string) ($payload['name_en'] ?? $nameFr), 191);
    if ($nameFr === '' || $nameEn === '') {
        throw new InvalidArgumentException('Nom de l’aliment requis.');
    }

    $nameAr = sanitizeString((string) ($payload['name_ar'] ?? ''), 191) ?: null;
    $brand = sanitizeString((string) ($payload['brand'] ?? ''), 120) ?: null;
    $categoryId = isset($payload['category_id']) && (int) $payload['category_id'] > 0
        ? (int) $payload['category_id']
        : null;

    $kcal = max(0.0, (float) ($payload['calories_per_100g'] ?? 0));
    $prot = max(0.0, (float) ($payload['protein_per_100g'] ?? 0));
    $carbs = max(0.0, (float) ($payload['carbs_per_100g'] ?? 0));
    $fat = max(0.0, (float) ($payload['fat_per_100g'] ?? 0));
    $fiber = max(0.0, (float) ($payload['fiber_per_100g'] ?? 0));
    $servingG = max(1.0, (float) ($payload['default_serving_g'] ?? 100));

    $cookingState = (string) ($payload['cooking_state'] ?? 'ready');
    if (!in_array($cookingState, ['raw', 'cooked', 'ready'], true)) {
        $cookingState = 'ready';
    }

    $ratio = max(0.1, (float) ($payload['raw_to_cooked_ratio'] ?? 1.0));
    $budgetTier = (string) ($payload['budget_tier'] ?? 'medium');
    if (!in_array($budgetTier, ['low', 'medium', 'high'], true)) {
        $budgetTier = 'medium';
    }
    $isEstimated = !empty($payload['is_estimated']) ? 1 : 0;

    $stmt = $pdo->prepare(
        'INSERT INTO foods (
            external_id, source, category_id, name_fr, name_en, name_ar, brand,
            calories_per_100g, protein_per_100g, carbs_per_100g, fat_per_100g, fiber_per_100g,
            default_serving_g, cooking_state, raw_to_cooked_ratio, budget_tier,
            is_estimated, is_verified, created_by_user_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)'
    );
    $stmt->execute([
        $externalId, $source, $categoryId, $nameFr, $nameEn, $nameAr, $brand,
        $kcal, $prot, $carbs, $fat, $fiber,
        $servingG, $cookingState, $ratio, $budgetTier,
        $isEstimated, $userId,
    ]);

    return getFoodById($pdo, (int) $pdo->lastInsertId()) ?? [];
}

function createUserCustomFood(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['name_fr', 'calories_per_100g']);
    $payload['source'] = 'internal';
    $payload['name_en'] = $payload['name_en'] ?? $payload['name_fr'];
    $payload['is_estimated'] = $payload['is_estimated'] ?? 1;
    return importExternalFood($pdo, $userId, $payload);
}
