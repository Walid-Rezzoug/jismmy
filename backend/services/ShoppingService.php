<?php
/**
 * Shopping List Generation & Item Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/UserService.php';

function getActiveShoppingList(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, meal_plan_id, title, week_start_date, status, created_at
         FROM shopping_lists
         WHERE user_id = ? AND status = \'active\'
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$userId]);
    $list = $stmt->fetch();
    if (!$list) {
        return null;
    }

    $list['id'] = (int) $list['id'];
    $list['user_id'] = (int) $list['user_id'];
    $list['meal_plan_id'] = $list['meal_plan_id'] !== null ? (int) $list['meal_plan_id'] : null;

    $itemsStmt = $pdo->prepare(
        'SELECT id, shopping_list_id, food_id, category_name, food_name,
                total_quantity_g, unit, estimated_price, currency, is_purchased
         FROM shopping_list_items
         WHERE shopping_list_id = ?
         ORDER BY is_purchased ASC, category_name ASC, food_name ASC'
    );
    $itemsStmt->execute([$list['id']]);
    $items = $itemsStmt->fetchAll();

    foreach ($items as &$it) {
        $it['id'] = (int) $it['id'];
        $it['shopping_list_id'] = (int) $it['shopping_list_id'];
        $it['food_id'] = $it['food_id'] !== null ? (int) $it['food_id'] : null;
        $it['total_quantity_g'] = (float) $it['total_quantity_g'];
        $it['estimated_price'] = $it['estimated_price'] !== null ? (float) $it['estimated_price'] : null;
        $it['is_purchased'] = (bool) $it['is_purchased'];
    }

    $list['items'] = $items;
    return $list;
}

function generateShoppingListFromMealPlan(PDO $pdo, int $userId, string $lang = 'fr'): array
{
    $planStmt = $pdo->prepare(
        'SELECT id, title, start_date FROM weekly_meal_plans
         WHERE user_id = ? AND status = \'active\'
         ORDER BY id DESC LIMIT 1'
    );
    $planStmt->execute([$userId]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        throw new RuntimeException('Générez d’abord un plan alimentaire 7 jours avant de créer la liste de courses.', 422);
    }

    $nameCol = match ($lang) {
        'en' => 'COALESCE(f.name_en, f.name_fr)',
        'ar' => 'COALESCE(f.name_ar, f.name_fr)',
        default => 'f.name_fr',
    };
    $catCol = match ($lang) {
        'en' => 'COALESCE(fc.name_en, fc.name_fr, \'Other\')',
        'ar' => 'COALESCE(fc.name_ar, fc.name_fr, \'أخرى\')',
        default => 'COALESCE(fc.name_fr, \'Divers\')',
    };

    $aggStmt = $pdo->prepare(
        "SELECT mi.food_id,
                $nameCol AS food_name,
                $catCol AS category_name,
                SUM(mi.quantity_g) AS total_g
         FROM meal_items mi
         INNER JOIN meals m ON m.id = mi.meal_id
         INNER JOIN foods f ON f.id = mi.food_id
         LEFT JOIN food_categories fc ON fc.id = f.category_id
         WHERE m.meal_plan_id = ?
         GROUP BY mi.food_id, food_name, category_name
         ORDER BY category_name ASC, food_name ASC"
    );
    $aggStmt->execute([(int) $plan['id']]);
    $rows = $aggStmt->fetchAll();

    $prefs = getUserPreferences($pdo, $userId);
    $currency = $prefs['currency'] ?? 'DZD';

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE shopping_lists SET status = \'archived\' WHERE user_id = ? AND status = \'active\'')
            ->execute([$userId]);

        $pdo->prepare(
            'INSERT INTO shopping_lists (user_id, meal_plan_id, title, week_start_date, status)
             VALUES (?, ?, ?, ?, \'active\')'
        )->execute([
            $userId,
            (int) $plan['id'],
            'Liste de courses — ' . $plan['start_date'],
            $plan['start_date'],
        ]);
        $listId = (int) $pdo->lastInsertId();

        $insItem = $pdo->prepare(
            'INSERT INTO shopping_list_items (shopping_list_id, food_id, category_name, food_name, total_quantity_g, unit, currency, is_purchased)
             VALUES (?, ?, ?, ?, ?, \'g\', ?, 0)'
        );
        foreach ($rows as $r) {
            $insItem->execute([
                $listId,
                (int) $r['food_id'],
                $r['category_name'],
                $r['food_name'],
                round((float) $r['total_g'], 1),
                $currency,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return getActiveShoppingList($pdo, $userId) ?? [];
}

function addManualShoppingItem(PDO $pdo, int $userId, array $payload): array
{
    requireFields($payload, ['food_name']);

    $foodName = sanitizeString((string) $payload['food_name'], 191);
    $categoryName = sanitizeString((string) ($payload['category_name'] ?? 'Divers'), 100) ?: 'Divers';
    $qty = max(1.0, (float) ($payload['total_quantity_g'] ?? ($payload['quantity'] ?? 100)));
    $unit = sanitizeString((string) ($payload['unit'] ?? 'g'), 24) ?: 'g';
    $foodId = isset($payload['food_id']) && (int) $payload['food_id'] > 0 ? (int) $payload['food_id'] : null;

    $list = getActiveShoppingList($pdo, $userId);
    if (!$list) {
        $pdo->prepare(
            'INSERT INTO shopping_lists (user_id, title, week_start_date, status)
             VALUES (?, \'Liste de courses personnalisée\', ?, \'active\')'
        )->execute([$userId, date('Y-m-d')]);
        $listId = (int) $pdo->lastInsertId();
    } else {
        $listId = (int) $list['id'];
    }

    $pdo->prepare(
        'INSERT INTO shopping_list_items (shopping_list_id, food_id, category_name, food_name, total_quantity_g, unit, is_purchased)
         VALUES (?, ?, ?, ?, ?, ?, 0)'
    )->execute([$listId, $foodId, $categoryName, $foodName, $qty, $unit]);

    return getActiveShoppingList($pdo, $userId) ?? [];
}

function updateShoppingListItem(PDO $pdo, int $userId, int $itemId, array $payload): array
{
    $stmt = $pdo->prepare(
        'SELECT sli.* FROM shopping_list_items sli
         INNER JOIN shopping_lists sl ON sl.id = sli.shopping_list_id
         WHERE sli.id = ? AND sl.user_id = ? LIMIT 1'
    );
    $stmt->execute([$itemId, $userId]);
    $item = $stmt->fetch();
    if (!$item) {
        throw new RuntimeException('Article introuvable ou accès refusé.', 404);
    }

    $updates = [];
    $params = [];
    if (array_key_exists('is_purchased', $payload)) {
        $updates[] = 'is_purchased = ?';
        $params[] = !empty($payload['is_purchased']) ? 1 : 0;
    }
    if (array_key_exists('total_quantity_g', $payload)) {
        $qty = (float) $payload['total_quantity_g'];
        if ($qty <= 0 || $qty > 100000) {
            throw new InvalidArgumentException('Quantité invalide.');
        }
        $updates[] = 'total_quantity_g = ?';
        $params[] = $qty;
    }
    if (isset($payload['unit'])) {
        $updates[] = 'unit = ?';
        $params[] = sanitizeString((string) $payload['unit'], 24) ?: 'g';
    }
    if (isset($payload['food_name'])) {
        $updates[] = 'food_name = ?';
        $params[] = sanitizeString((string) $payload['food_name'], 191);
    }

    if ($updates !== []) {
        $params[] = $itemId;
        $pdo->prepare('UPDATE shopping_list_items SET ' . implode(', ', $updates) . ' WHERE id = ?')
            ->execute($params);
    }

    return getActiveShoppingList($pdo, $userId) ?? [];
}

function deleteShoppingListItem(PDO $pdo, int $userId, int $itemId): array
{
    $stmt = $pdo->prepare(
        'DELETE sli FROM shopping_list_items sli
         INNER JOIN shopping_lists sl ON sl.id = sli.shopping_list_id
         WHERE sli.id = ? AND sl.user_id = ?'
    );
    $stmt->execute([$itemId, $userId]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Article introuvable ou accès refusé.', 404);
    }

    return getActiveShoppingList($pdo, $userId) ?? [];
}
