<?php
/**
 * AI Nutrition Chatbot Endpoints (/api/chat/*)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/services/GeminiService.php';

/** @var PDO $pdo */
/** @var string $method */
/** @var string $subRoute */

$user = requireAuth($pdo);
$userId = (int) $user['id'];

switch (true) {
    case $subRoute === '/' && $method === 'POST':
        $reply = handleChatMessage($pdo, $userId, getJsonBody());
        jsonSuccess($reply, 'Réponse du coach nutritionnel.');

    case $subRoute === '/history' && $method === 'GET':
        $convId = isset($_GET['conversation_id']) ? (int) $_GET['conversation_id'] : null;
        jsonSuccess(getLatestChatHistory($pdo, $userId, $convId), 'Historique de conversation récupéré.');

    default:
        jsonError('Route chatbot non trouvée ou méthode non autorisée.', 405);
}
