<?php






header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';


$GAME_CHALLENGE_MAP = [
    'poznavacka_easy'     => 9001,
    'poznavacka_matching' => 9002,
    'poznavacka_pro'      => 9003,
    'balance_products'    => 9010,
    'balance_reactants'   => 9011,
];

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || !isset($input['game'], $input['mode'], $input['score'])) {
        echo json_encode(['success' => false, 'message' => 'Chybějící data.']);
        exit;
    }

    $game = preg_replace('/[^a-z0-9_]/', '', $input['game']);
    $mode = preg_replace('/[^a-z0-9_]/', '', $input['mode']);
    $key = $game . '_' . $mode;

    
    $maxScore = (strpos($key, 'balance_') === 0) ? 10 : 3;
    $score = max(-1, min($maxScore, intval($input['score'])));
    $correct = intval($input['correct'] ?? 0);
    $total = intval($input['total'] ?? 0);
    $userId = $_SESSION['user_id'];

    if (!isset($GAME_CHALLENGE_MAP[$key])) {
        echo json_encode(['success' => false, 'message' => 'Neznámý herní mód.']);
        exit;
    }

    $challengeId = $GAME_CHALLENGE_MAP[$key];

    
    $stmt = $pdo->prepare("SELECT id, best_score, total_attempts, successful_attempts FROM user_challenge_scores WHERE user_id = ? AND challenge_id = ?");
    $stmt->execute([$userId, $challengeId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        
        $newCumulativeScore = $existing['best_score'] + $score;
        $newTotalAttempts = $existing['total_attempts'] + 1;
        $newSuccessful = $existing['successful_attempts'] + ($correct > 0 ? 1 : 0);

        $update = $pdo->prepare("UPDATE user_challenge_scores SET best_score = ?, total_attempts = ?, successful_attempts = ?, last_attempt_at = NOW() WHERE id = ?");
        $update->execute([$newCumulativeScore, $newTotalAttempts, $newSuccessful, $existing['id']]);

        $sign = $score >= 0 ? '+' : '';
        echo json_encode([
            'success' => true,
            'added' => $score,
            'total_score' => $newCumulativeScore,
            'attempts' => $newTotalAttempts,
            'message' => "{$sign}{$score} bodů (celkem: {$newCumulativeScore})"
        ]);
    } else {
        $insert = $pdo->prepare("INSERT INTO user_challenge_scores (user_id, challenge_id, best_score, total_attempts, successful_attempts, best_score_at, first_attempt_at, last_attempt_at) VALUES (?, ?, ?, 1, ?, NOW(), NOW(), NOW())");
        $insert->execute([$userId, $challengeId, $score, ($correct > 0 ? 1 : 0)]);

        $sign = $score >= 0 ? '+' : '';
        echo json_encode([
            'success' => true,
            'added' => $score,
            'total_score' => $score,
            'attempts' => 1,
            'message' => "{$sign}{$score} bodů přičteno do ligového skóre!"
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Chyba serveru: ' . $e->getMessage()]);
}
