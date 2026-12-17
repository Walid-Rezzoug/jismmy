<?php
/**
 * Admin Endpoints (/api/admin/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/FoodService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$admin = requireAdmin($pdo);
$adminId = (int) $admin['id'];

switch (true) {
    case $subRoute === '/stats' && $method === 'GET':
        $stats = [
            'total_users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'active_users' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn(),
            'total_foods' => (int) $pdo->query('SELECT COUNT(*) FROM foods')->fetchColumn(),
            'active_meal_plans' => (int) $pdo->query("SELECT COUNT(*) FROM weekly_meal_plans WHERE status = 'active'")->fetchColumn(),
            'total_food_logs' => (int) $pdo->query('SELECT COUNT(*) FROM daily_food_logs')->fetchColumn(),
        ];
        jsonSuccess($stats, 'Statistiques administrateur.');

    case $subRoute === '/users' && $method === 'GET':
        $stmt = $pdo->query(
            'SELECT id, uuid, email, role, first_name, preferred_language, timezone, is_active, created_at
             FROM users
             ORDER BY id DESC'
        );
        $users = $stmt->fetchAll();
        foreach ($users as &$u) {
            $u['id'] = (int) $u['id'];
            $u['is_active'] = (int) $u['is_active'];
        }
        jsonSuccess($users, 'Liste des utilisateurs.');

    case preg_match('#^/users/(\d+)/toggle$#', $subRoute, $m) === 1 && $method === 'PUT':
        $targetUserId = (int) $m[1];
        if ($targetUserId === $adminId) {
            jsonError('Vous ne pouvez pas désactiver votre propre compte administrateur.', 400);
        }
        $stmt = $pdo->prepare('SELECT id, is_active FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$targetUserId]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonError('Utilisateur introuvable.', 404);
        }
        $newStatus = ((int) $target['is_active'] === 1) ? 0 : 1;
        $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newStatus, $targetUserId]);
        jsonSuccess(['id' => $targetUserId, 'is_active' => $newStatus], 'Statut utilisateur mis à jour.');

    case $subRoute === '/foods' && $method === 'POST':
        $payload = getJsonBody();
        requireFields($payload, ['name_fr', 'name_en', 'calories_per_100g']);

        $categoryId = isset($payload['category_id']) && (int) $payload['category_id'] > 0
            ? (int) $payload['category_id']
            : null;
        $nameFr = sanitizeString((string) $payload['name_fr'], 191);
        $nameEn = sanitizeString((string) $payload['name_en'], 191);
        $nameAr = sanitizeString((string) ($payload['name_ar'] ?? ''), 191) ?: null;
        $kcal = max(0.0, (float) $payload['calories_per_100g']);
        $prot = max(0.0, (float) ($payload['protein_per_100g'] ?? 0));
        $carbs = max(0.0, (float) ($payload['carbs_per_100g'] ?? 0));
        $fat = max(0.0, (float) ($payload['fat_per_100g'] ?? 0));
        $fiber = max(0.0, (float) ($payload['fiber_per_100g'] ?? 0));
        $state = in_array(($payload['cooking_state'] ?? ''), ['raw', 'cooked', 'ready'], true)
            ? (string) $payload['cooking_state']
            : 'cooked';
        $budget = in_array(($payload['budget_tier'] ?? ''), ['low', 'medium', 'high'], true)
            ? (string) $payload['budget_tier']
            : 'low';
        $ratio = max(0.1, (float) ($payload['raw_to_cooked_ratio'] ?? 1.0));
        $serving = max(1.0, (float) ($payload['default_serving_g'] ?? 100.0));

        $stmt = $pdo->prepare(
            'INSERT INTO foods (
                source, category_id, name_fr, name_en, name_ar,
                calories_per_100g, protein_per_100g, carbs_per_100g, fat_per_100g, fiber_per_100g,
                default_serving_g, cooking_state, raw_to_cooked_ratio, budget_tier,
                is_estimated, is_verified, created_by_user_id
            ) VALUES (\'internal\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?)'
        );
        $stmt->execute([
            $categoryId, $nameFr, $nameEn, $nameAr,
            $kcal, $prot, $carbs, $fat, $fiber,
            $serving, $state, $ratio, $budget,
            $adminId,
        ]);
        $created = getFoodById($pdo, (int) $pdo->lastInsertId());
        jsonSuccess($created, 'Aliment vérifié ajouté.', 201);

    case preg_match('#^/foods/(\d+)$#', $subRoute, $m) === 1 && $method === 'DELETE':
        $foodId = (int) $m[1];
        try {
            $del = $pdo->prepare('DELETE FROM foods WHERE id = ?');
            $del->execute([$foodId]);
            if ($del->rowCount() === 0) {
                jsonError('Aliment introuvable.', 404);
            }
            jsonSuccess(null, 'Aliment supprimé.');
        } catch (PDOException $e) {
            jsonError('Impossible de supprimer cet aliment car il est utilisé dans des repas ou journaux.', 409);
        }

    default:
        jsonError('Route administration non trouvée ou méthode non autorisée.', 405);
}
