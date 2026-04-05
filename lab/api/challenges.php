<?php






header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}


error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


$pdo = null;
$dbConnected = false;

try {
    require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
    $dbConnected = true;
} catch (Exception $e) {
    error_log("Challenge API: DB connection failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Chyba připojení k databázi',
        'debug' => $e->getMessage()
    ]);
    exit;
}




function checkTableExists($pdo, $tableName) {
    if (!$pdo) return false;
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE '$tableName'");
        return $stmt->rowCount() > 0;
    } catch (Exception $e) {
        return false;
    }
}




function ensureUserChallengeScoresTable($pdo) {
    if (!$pdo) return false;
    
    if (checkTableExists($pdo, 'user_challenge_scores')) {
        return true;
    }
    
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_challenge_scores (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                challenge_id INT NOT NULL,
                best_score INT DEFAULT 0,
                best_time_seconds INT DEFAULT NULL,
                total_attempts INT DEFAULT 1,
                successful_attempts INT DEFAULT 0,
                best_score_at DATETIME DEFAULT NULL,
                first_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_user_challenge (user_id, challenge_id),
                INDEX idx_user (user_id),
                INDEX idx_challenge (challenge_id),
                INDEX idx_best_score (best_score DESC)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        return true;
    } catch (Exception $e) {
        error_log("Could not create user_challenge_scores table: " . $e->getMessage());
        return false;
    }
}




function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Musíte být přihlášeni');
    }
}


$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    
    $tableExists = checkTableExists($pdo, 'challenge_tasks');
    
    if (!$tableExists) {
        throw new Exception('Tabulka challenge_tasks neexistuje v databázi');
    }
    
    switch ($action) {
        case 'debug':
            
            $debugInfo = [
                'db_connected' => $dbConnected,
                'table_exists' => $tableExists,
                'pdo_available' => $pdo !== null
            ];
            
            try {
                $stmt = $pdo->query("SELECT id, name, is_active, is_challenge, created_by FROM challenge_tasks ORDER BY id");
                $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $debugInfo['success'] = true;
                $debugInfo['task_count'] = count($tasks);
                $debugInfo['tasks'] = $tasks;
            } catch (Exception $e) {
                $debugInfo['error'] = $e->getMessage();
            }
            
            echo json_encode($debugInfo, JSON_PRETTY_PRINT);
            break;
            
        case 'random':
            getRandomChallenge($pdo);
            break;
            
        case 'get':
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Neplatné ID úlohy');
            }
            getChallenge($pdo, $id);
            break;
            
        case 'list':
            listChallenges($pdo);
            break;
            
        case 'start':
            requireLogin();
            $challengeId = (int)($_POST['challenge_id'] ?? 0);
            if ($challengeId <= 0) {
                throw new Exception('Neplatné ID úlohy');
            }
            startAttempt($pdo, $challengeId, $_SESSION['user_id']);
            break;
            
        case 'complete':
            requireLogin();
            $attemptId = (int)($_POST['attempt_id'] ?? 0);
            $isCorrect = isset($_POST['is_correct']) ? (bool)$_POST['is_correct'] : null;
            $validationDetails = $_POST['validation_details'] ?? null;
            if ($attemptId <= 0) {
                throw new Exception('Neplatné ID pokusu');
            }
            completeAttempt($pdo, $attemptId, $_SESSION['user_id'], $isCorrect, $validationDetails);
            break;
            
        case 'abandon':
            requireLogin();
            $attemptId = (int)($_POST['attempt_id'] ?? 0);
            if ($attemptId <= 0) {
                throw new Exception('Neplatné ID pokusu');
            }
            abandonAttempt($pdo, $attemptId, $_SESSION['user_id']);
            break;
            
        case 'rate':
            requireLogin();
            $challengeId = (int)($_POST['challenge_id'] ?? 0);
            $difficultyRating = (int)($_POST['difficulty_rating'] ?? 0);
            if ($challengeId <= 0 || $difficultyRating < 1 || $difficultyRating > 5) {
                throw new Exception('Neplatné hodnocení');
            }
            rateChallenge($pdo, $challengeId, $_SESSION['user_id'], $difficultyRating, 
                         $_POST['duration_rating'] ?? null, 
                         $_POST['overall_rating'] ?? null,
                         $_POST['comment'] ?? null);
            break;
            
        case 'active_attempt':
            requireLogin();
            getActiveAttempt($pdo, $_SESSION['user_id']);
            break;
            
        case 'completed':
            if (!isset($_SESSION['user_id'])) {
                echo json_encode(['success' => true, 'completed_ids' => []]);
                break;
            }
            getCompletedChallenges($pdo, $_SESSION['user_id']);
            break;
            
        case 'leaderboard':
            $challengeId = (int)($_GET['challenge_id'] ?? 0);
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            getLeaderboard($pdo, $challengeId, $classroomId);
            break;
            
        case 'get_hint':
            $challengeId = (int)($_GET['challenge_id'] ?? 0);
            $hintNumber = (int)($_GET['hint_number'] ?? 1);
            getHint($pdo, $challengeId, $hintNumber);
            break;
            
        case 'get_required_components':
            $challengeId = (int)($_GET['challenge_id'] ?? 0);
            getRequiredComponents($pdo, $challengeId);
            break;
            
        case 'validate':
            requireLogin();
            $attemptId = (int)($_POST['attempt_id'] ?? 0);
            $userApparatus = $_POST['user_apparatus'] ?? null;
            $currentScore = (int)($_POST['current_score'] ?? 100);
            if ($attemptId <= 0 || !$userApparatus) {
                throw new Exception('Neplatné parametry pro validaci');
            }
            validateApparatus($pdo, $attemptId, $_SESSION['user_id'], $userApparatus, $currentScore);
            break;
        
        case 'validate_classroom':
            requireLogin();
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            $taskId = (int)($_POST['task_id'] ?? 0);
            $userApparatus = $_POST['user_apparatus'] ?? null;
            $currentScore = (int)($_POST['current_score'] ?? 100);
            $timeSeconds = (int)($_POST['time_seconds'] ?? 0);
            if ($classroomId <= 0 || $taskId <= 0 || !$userApparatus) {
                throw new Exception('Neplatné parametry pro classroom validaci');
            }
            validateClassroomTask($pdo, $classroomId, $taskId, $_SESSION['user_id'], $userApparatus, $currentScore, $timeSeconds);
            break;
            
        case 'save_feedback':
            requireLogin();
            $attemptId = (int)($_POST['attempt_id'] ?? 0);
            $comment = $_POST['comment'] ?? null;
            $rating = (int)($_POST['rating'] ?? 0);
            if ($attemptId <= 0) {
                throw new Exception('Neplatné ID pokusu');
            }
            saveFeedback($pdo, $attemptId, $_SESSION['user_id'], $comment, $rating);
            break;
            
        case 'check_db':
            echo json_encode([
                'success' => true,
                'db_connected' => $dbConnected,
                'table_exists' => $tableExists,
                'session_user_id' => $_SESSION['user_id'] ?? null
            ]);
            break;
            
        case 'count':
            $countStmt = $pdo->query("
                SELECT COUNT(*) as cnt 
                FROM challenge_tasks 
                WHERE (is_active = 1 OR is_active IS NULL) 
                  AND (is_challenge = 1 OR is_challenge IS NULL)
            ");
            $result = $countStmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'count' => (int)($result['cnt'] ?? 0)]);
            break;
            
        default:
            throw new Exception('Neznámá akce: ' . $action);
    }
} catch (PDOException $e) {
    error_log("Challenge API DB Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Chyba databáze',
        'debug' => $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}




function getRandomChallenge($pdo) {
    $userId = $_SESSION['user_id'] ?? null;
    $excludeIds = isset($_GET['exclude']) ? array_map('intval', explode(',', $_GET['exclude'])) : [];
    
    
    $excludeCondition = '';
    $params = [];
    
    if (!empty($excludeIds)) {
        $placeholders = implode(',', array_fill(0, count($excludeIds), '?'));
        $excludeCondition = " AND ct.id NOT IN ($placeholders)";
        $params = $excludeIds;
    }
    
    $sql = "
        SELECT 
            ct.id,
            ct.name,
            ct.short_description,
            ct.description,
            ct.task_content,
            ct.default_difficulty,
            ct.estimated_duration,
            ct.icon_type,
            ct.icon_data,
            ct.icon_emoji,
            ct.category,
            ct.tags,
            ct.total_attempts,
            ct.successful_attempts,
            ct.time_penalty_interval,
            ct.hints,
            ct.reference_apparatus,
            ct.max_points,
            COALESCE(AVG(cr.difficulty_rating), ct.default_difficulty) as avg_difficulty,
            COALESCE(AVG(cr.overall_rating), 5) as avg_rating,
            COUNT(DISTINCT cr.id) as rating_count,
            (SELECT ROUND(AVG(ca.duration_seconds)) FROM challenge_attempts ca 
             WHERE ca.challenge_id = ct.id AND ca.status = 'completed' AND ca.is_correct = 1) as avg_completion_time
        FROM challenge_tasks ct
        LEFT JOIN challenge_ratings cr ON ct.id = cr.challenge_id
        WHERE (ct.is_active = 1 OR ct.is_active IS NULL) 
          AND (ct.is_challenge = 1 OR ct.is_challenge IS NULL) 
          $excludeCondition
        GROUP BY ct.id
        ORDER BY RAND()
        LIMIT 1
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $challenge = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$challenge) {
        throw new Exception('Žádná úloha není k dispozici v databázi');
    }
    
    
    $challenge['tags'] = json_decode($challenge['tags'] ?? '[]', true);
    $challenge['avg_difficulty'] = round((float)$challenge['avg_difficulty'], 1);
    
    
    if ($userId) {
        try {
            $ratingStmt = $pdo->prepare("
                SELECT difficulty_rating, duration_rating, overall_rating 
                FROM challenge_ratings 
                WHERE challenge_id = ? AND user_id = ?
            ");
            $ratingStmt->execute([$challenge['id'], $userId]);
            $userRating = $ratingStmt->fetch(PDO::FETCH_ASSOC);
            $challenge['user_rating'] = $userRating ?: null;
        } catch (Exception $e) {
            $challenge['user_rating'] = null;
        }
    }
    
    echo json_encode([
        'success' => true,
        'challenge' => $challenge,
        'source' => 'database'
    ]);
}




function getChallenge($pdo, $id) {
    $userId = $_SESSION['user_id'] ?? null;
    
    $sql = "
        SELECT 
            ct.*,
            COALESCE(AVG(cr.difficulty_rating), ct.default_difficulty) as avg_difficulty,
            COALESCE(AVG(cr.duration_rating), 3) as avg_duration_rating,
            COALESCE(AVG(cr.overall_rating), 3) as avg_overall_rating,
            COUNT(DISTINCT cr.id) as rating_count
        FROM challenge_tasks ct
        LEFT JOIN challenge_ratings cr ON ct.id = cr.challenge_id
        WHERE ct.id = ? AND (ct.is_active = 1 OR ct.is_active IS NULL)
        GROUP BY ct.id
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $challenge = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$challenge) {
        throw new Exception('Úloha nenalezena v databázi');
    }
    
    
    $challenge['tags'] = json_decode($challenge['tags'] ?? '[]', true);
    $challenge['avg_difficulty'] = round((float)$challenge['avg_difficulty'], 1);
    
    echo json_encode([
        'success' => true,
        'challenge' => $challenge,
        'source' => 'database'
    ]);
}




function listChallenges($pdo) {
    $category = $_GET['category'] ?? null;
    $difficulty = isset($_GET['difficulty']) ? (int)$_GET['difficulty'] : null;
    
    $sql = "
        SELECT 
            ct.id,
            ct.name,
            ct.short_description,
            ct.description,
            ct.default_difficulty,
            ct.estimated_duration,
            ct.icon_type,
            ct.icon_data,
            ct.icon_emoji,
            ct.category,
            ct.tags,
            ct.total_attempts,
            ct.successful_attempts,
            COALESCE(AVG(cr.difficulty_rating), ct.default_difficulty) as avg_difficulty,
            COUNT(DISTINCT cr.id) as rating_count
        FROM challenge_tasks ct
        LEFT JOIN challenge_ratings cr ON ct.id = cr.challenge_id
        WHERE (ct.is_active = 1 OR ct.is_active IS NULL) 
          AND (ct.is_challenge = 1 OR ct.is_challenge IS NULL)
    ";
    
    $params = [];
    
    if ($category) {
        $sql .= " AND ct.category = ?";
        $params[] = $category;
    }
    
    if ($difficulty) {
        $sql .= " AND ct.default_difficulty = ?";
        $params[] = $difficulty;
    }
    
    $sql .= " GROUP BY ct.id ORDER BY ct.name ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $challenges = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($challenges)) {
        throw new Exception('Žádné úlohy nejsou k dispozici v databázi');
    }
    
    
    foreach ($challenges as &$challenge) {
        $challenge['tags'] = json_decode($challenge['tags'] ?? '[]', true);
        $challenge['avg_difficulty'] = round((float)$challenge['avg_difficulty'], 1);
    }
    
    echo json_encode([
        'success' => true,
        'challenges' => $challenges,
        'source' => 'database'
    ]);
}




function startAttempt($pdo, $challengeId, $userId) {
    
    $checkStmt = $pdo->prepare("SELECT id, name FROM challenge_tasks WHERE id = ? AND (is_active = 1 OR is_active IS NULL)");
    $checkStmt->execute([$challengeId]);
    $challenge = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$challenge) {
        throw new Exception('Úloha nenalezena v databázi');
    }
    
    
    if (!checkTableExists($pdo, 'challenge_attempts')) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS challenge_attempts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                challenge_id INT NOT NULL,
                user_id INT NOT NULL,
                status ENUM('in_progress', 'completed', 'failed', 'abandoned') DEFAULT 'in_progress',
                started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                completed_at DATETIME DEFAULT NULL,
                duration_seconds INT DEFAULT NULL,
                is_correct TINYINT(1) DEFAULT NULL,
                final_score INT DEFAULT NULL,
                validation_details JSON DEFAULT NULL,
                user_comment TEXT DEFAULT NULL,
                feedback_rating INT DEFAULT NULL,
                INDEX idx_user (user_id),
                INDEX idx_challenge (challenge_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
    
    
    $activeStmt = $pdo->prepare("
        SELECT id FROM challenge_attempts 
        WHERE user_id = ? AND status = 'in_progress'
    ");
    $activeStmt->execute([$userId]);
    
    while ($existing = $activeStmt->fetch()) {
        $abandonStmt = $pdo->prepare("
            UPDATE challenge_attempts 
            SET status = 'abandoned', 
                completed_at = NOW(),
                duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW())
            WHERE id = ?
        ");
        $abandonStmt->execute([$existing['id']]);
    }
    
    
    $insertStmt = $pdo->prepare("
        INSERT INTO challenge_attempts (challenge_id, user_id, status, started_at) 
        VALUES (?, ?, 'in_progress', NOW())
    ");
    $insertStmt->execute([$challengeId, $userId]);
    $attemptId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'attempt_id' => (int)$attemptId,
        'challenge_name' => $challenge['name'],
        'started_at' => date('Y-m-d H:i:s'),
        'message' => 'Pokus zahájen'
    ]);
}




function completeAttempt($pdo, $attemptId, $userId, $isCorrect, $validationDetails) {
    
    $checkStmt = $pdo->prepare("
        SELECT ca.*, ct.name as challenge_name 
        FROM challenge_attempts ca
        LEFT JOIN challenge_tasks ct ON ca.challenge_id = ct.id
        WHERE ca.id = ? AND ca.user_id = ? AND ca.status = 'in_progress'
    ");
    $checkStmt->execute([$attemptId, $userId]);
    $attempt = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$attempt) {
        throw new Exception('Pokus nenalezen nebo již dokončen');
    }
    
    
    $updateStmt = $pdo->prepare("
        UPDATE challenge_attempts 
        SET status = ?,
            completed_at = NOW(),
            duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW()),
            is_correct = ?,
            validation_details = ?
        WHERE id = ?
    ");
    
    $status = $isCorrect ? 'completed' : 'failed';
    $updateStmt->execute([
        $status,
        $isCorrect,
        $validationDetails ? json_encode($validationDetails) : null,
        $attemptId
    ]);
    
    
    $resultStmt = $pdo->prepare("SELECT * FROM challenge_attempts WHERE id = ?");
    $resultStmt->execute([$attemptId]);
    $result = $resultStmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'attempt' => $result,
        'message' => $isCorrect ? 'Gratulujeme! Úloha splněna správně!' : 'Úloha nesplněna. Zkuste to znovu.'
    ]);
}




function abandonAttempt($pdo, $attemptId, $userId) {
    $checkStmt = $pdo->prepare("
        SELECT id FROM challenge_attempts 
        WHERE id = ? AND user_id = ? AND status = 'in_progress'
    ");
    $checkStmt->execute([$attemptId, $userId]);
    
    if (!$checkStmt->fetch()) {
        throw new Exception('Pokus nenalezen nebo již dokončen');
    }
    
    $updateStmt = $pdo->prepare("
        UPDATE challenge_attempts 
        SET status = 'abandoned',
            completed_at = NOW(),
            duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW())
        WHERE id = ?
    ");
    $updateStmt->execute([$attemptId]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Pokus ukončen'
    ]);
}




function rateChallenge($pdo, $challengeId, $userId, $difficultyRating, $durationRating, $overallRating, $comment) {
    
    if (!checkTableExists($pdo, 'challenge_ratings')) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS challenge_ratings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                challenge_id INT NOT NULL,
                user_id INT NOT NULL,
                difficulty_rating INT DEFAULT NULL,
                duration_rating INT DEFAULT NULL,
                overall_rating INT DEFAULT NULL,
                comment TEXT DEFAULT NULL,
                rated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_user_challenge (user_id, challenge_id),
                INDEX idx_challenge (challenge_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO challenge_ratings 
            (challenge_id, user_id, difficulty_rating, duration_rating, overall_rating, comment, rated_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            difficulty_rating = VALUES(difficulty_rating),
            duration_rating = VALUES(duration_rating),
            overall_rating = VALUES(overall_rating),
            comment = VALUES(comment),
            rated_at = NOW()
    ");
    
    $stmt->execute([
        $challengeId,
        $userId,
        $difficultyRating,
        $durationRating ?: null,
        $overallRating ?: null,
        $comment ?: null
    ]);
    
    
    $avgStmt = $pdo->prepare("
        SELECT AVG(difficulty_rating) as avg_difficulty, COUNT(*) as count 
        FROM challenge_ratings WHERE challenge_id = ?
    ");
    $avgStmt->execute([$challengeId]);
    $avg = $avgStmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'message' => 'Hodnocení uloženo',
        'avg_difficulty' => round((float)$avg['avg_difficulty'], 1),
        'rating_count' => (int)$avg['count']
    ]);
}




function getActiveAttempt($pdo, $userId) {
    if (!checkTableExists($pdo, 'challenge_attempts')) {
        echo json_encode([
            'success' => true,
            'has_active_attempt' => false,
            'attempt' => null
        ]);
        return;
    }
    
    $stmt = $pdo->prepare("
        SELECT ca.*, ct.name as challenge_name, ct.task_content
        FROM challenge_attempts ca
        LEFT JOIN challenge_tasks ct ON ca.challenge_id = ct.id
        WHERE ca.user_id = ? AND ca.status = 'in_progress'
        ORDER BY ca.started_at DESC
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $attempt = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($attempt) {
        $startedAt = new DateTime($attempt['started_at']);
        $now = new DateTime();
        $attempt['current_duration_seconds'] = $now->getTimestamp() - $startedAt->getTimestamp();
    }
    
    echo json_encode([
        'success' => true,
        'has_active_attempt' => (bool)$attempt,
        'attempt' => $attempt
    ]);
}




function getCompletedChallenges($pdo, $userId) {
    
    $username = null;
    try {
        $userStmt = $pdo->prepare("SELECT name FROM users WHERE id = ?");
        $userStmt->execute([$userId]);
        $userData = $userStmt->fetch(PDO::FETCH_ASSOC);
        $username = $userData['name'] ?? null;
    } catch (Exception $e) {
        
    }
    
    
    ensureUserChallengeScoresTable($pdo);
    
    
    if (checkTableExists($pdo, 'user_challenge_scores')) {
        $stmt = $pdo->prepare("
            SELECT challenge_id, best_score 
            FROM user_challenge_scores 
            WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $completedIds = [];
        $scores = [];
        foreach ($results as $r) {
            $scores[$r['challenge_id']] = (int)$r['best_score'];
            if ((int)$r['best_score'] > 0) {
                $completedIds[] = (int)$r['challenge_id'];
            }
        }
        
        echo json_encode([
            'success' => true,
            'completed_ids' => $completedIds,
            'scores' => $scores,
            'username' => $username
        ]);
        return;
    }
    
    
    if (checkTableExists($pdo, 'challenge_attempts')) {
        $stmt = $pdo->prepare("
            SELECT challenge_id, MAX(COALESCE(final_score, 0)) as best_score
            FROM challenge_attempts 
            WHERE user_id = ? AND status = 'completed' AND is_correct = TRUE
            GROUP BY challenge_id
        ");
        $stmt->execute([$userId]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $completedIds = array_map(function($r) { return (int)$r['challenge_id']; }, $results);
        $scores = [];
        foreach ($results as $r) {
            $scores[$r['challenge_id']] = (int)$r['best_score'];
        }
        
        echo json_encode([
            'success' => true,
            'completed_ids' => $completedIds,
            'scores' => $scores,
            'username' => $username
        ]);
        return;
    }
    
    echo json_encode([
        'success' => true,
        'completed_ids' => [],
        'scores' => [],
        'username' => $username
    ]);
}




function isSequentialArray($arr) {
    if (!is_array($arr)) {
        return false;
    }
    return array_keys($arr) === range(0, count($arr) - 1);
}




function getReferenceVariantsFromJson($referenceApparatusJson) {
    if (!$referenceApparatusJson) {
        return [];
    }

    $decoded = is_string($referenceApparatusJson)
        ? json_decode($referenceApparatusJson, true)
        : $referenceApparatusJson;

    if (!is_array($decoded)) {
        return [];
    }

    if (isset($decoded['reference_variants']) && is_array($decoded['reference_variants'])) {
        $rawVariants = $decoded['reference_variants'];
    } elseif (isSequentialArray($decoded)) {
        $rawVariants = $decoded;
    } else {
        $rawVariants = [$decoded];
    }

    $variants = [];
    foreach ($rawVariants as $variant) {
        if (!is_array($variant)) {
            continue;
        }

        if (isset($variant['apparatus']) && is_array($variant['apparatus'])) {
            $apparatus = $variant['apparatus'];
            if (isset($variant['layout_id']) && !isset($apparatus['_layout_id'])) {
                $apparatus['_layout_id'] = (int)$variant['layout_id'];
            }
            $variant = $apparatus;
        }

        $hasValidationStructure = isset($variant['validation_rules'])
            || isset($variant['components'])
            || isset($variant['connections']);

        if ($hasValidationStructure) {
            $variants[] = $variant;
        }
    }

    return $variants;
}




function pickBestValidationFailure(array $results) {
    if (empty($results)) {
        return [
            'is_valid' => false,
            'message' => 'Aparatura není správně sestavena.',
            'hints' => [],
            'missing_components' => [],
            'missing_connections' => [],
            'wrong_connectors' => []
        ];
    }

    $best = null;
    $bestScore = PHP_INT_MAX;

    foreach ($results as $result) {
        $score = getValidationItemCount($result['missing_components'] ?? [])
            + getValidationItemCount($result['missing_connections'] ?? [])
            + getValidationItemCount($result['wrong_connectors'] ?? []);

        if ($score < $bestScore) {
            $best = $result;
            $bestScore = $score;
        }
    }

    return $best ?? $results[0];
}




function validateApparatus($pdo, $attemptId, $userId, $userApparatusJson, $currentScore = 100) {
    
    $userApparatus = json_decode($userApparatusJson, true);
    if (!$userApparatus) {
        throw new Exception('Neplatný formát aparatury');
    }
    
    
    $stmt = $pdo->prepare("
        SELECT ca.*, ct.name as challenge_name, ct.reference_apparatus, ct.validation_type
        FROM challenge_attempts ca
        JOIN challenge_tasks ct ON ca.challenge_id = ct.id
        WHERE ca.id = ? AND ca.user_id = ? AND ca.status = 'in_progress'
    ");
    $stmt->execute([$attemptId, $userId]);
    $attempt = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$attempt) {
        throw new Exception('Pokus nenalezen nebo již dokončen');
    }
    
    $referenceVariants = getReferenceVariantsFromJson($attempt['reference_apparatus']);
    $validationType = $attempt['validation_type'] ?? 'connections_only';
    
    
    if (empty($referenceVariants)) {
        $updateStmt = $pdo->prepare("
            UPDATE challenge_attempts 
            SET status = 'completed',
                completed_at = NOW(),
                duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW()),
                is_correct = TRUE,
                final_score = ?,
                validation_details = ?
            WHERE id = ?
        ");
        $updateStmt->execute([$currentScore, json_encode(['note' => 'No reference apparatus defined']), $attemptId]);
        
        $resultStmt = $pdo->prepare("SELECT duration_seconds FROM challenge_attempts WHERE id = ?");
        $resultStmt->execute([$attemptId]);
        $result = $resultStmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'is_valid' => true,
            'final_score' => $currentScore,
            'duration_seconds' => (int)$result['duration_seconds'],
            'message' => 'Úloha dokončena!',
            'challenge_name' => $attempt['challenge_name']
        ]);
        return;
    }
    
    
    $validationResult = null;
    $failedResults = [];
    $matchedVariantIndex = null;

    foreach ($referenceVariants as $index => $referenceApparatus) {
        $candidateResult = performValidation($userApparatus, $referenceApparatus, $validationType);
        if (!empty($candidateResult['is_valid'])) {
            $validationResult = $candidateResult;
            $matchedVariantIndex = $index;
            break;
        }
        $failedResults[] = $candidateResult;
    }

    if ($validationResult === null) {
        $validationResult = pickBestValidationFailure($failedResults);
    }
    
    if ($validationResult['is_valid']) {
        $validationResult['matched_variant_index'] = $matchedVariantIndex;
        $validationResult['variant_count'] = count($referenceVariants);

        
        $updateStmt = $pdo->prepare("
            UPDATE challenge_attempts 
            SET status = 'completed',
                completed_at = NOW(),
                duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW()),
                is_correct = TRUE,
                final_score = ?,
                validation_details = ?
            WHERE id = ?
        ");
        $updateStmt->execute([$currentScore, json_encode($validationResult), $attemptId]);
        
        $resultStmt = $pdo->prepare("SELECT duration_seconds FROM challenge_attempts WHERE id = ?");
        $resultStmt->execute([$attemptId]);
        $result = $resultStmt->fetch(PDO::FETCH_ASSOC);
        $finalDuration = (int)$result['duration_seconds'];
        
        
        ensureUserChallengeScoresTable($pdo);
        
        $checkStmt = $pdo->prepare("SELECT id, best_score FROM user_challenge_scores WHERE user_id = ? AND challenge_id = ?");
        $checkStmt->execute([$userId, $attempt['challenge_id']]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existing) {
            if ($currentScore > $existing['best_score']) {
                $updateBestStmt = $pdo->prepare("
                    UPDATE user_challenge_scores 
                    SET best_score = ?, 
                        best_time_seconds = LEAST(COALESCE(best_time_seconds, ?), ?),
                        successful_attempts = successful_attempts + 1,
                        best_score_at = NOW(),
                        last_attempt_at = NOW()
                    WHERE id = ?
                ");
                $updateBestStmt->execute([$currentScore, $finalDuration, $finalDuration, $existing['id']]);
            } else {
                $updateBestStmt = $pdo->prepare("
                    UPDATE user_challenge_scores 
                    SET successful_attempts = successful_attempts + 1,
                        best_time_seconds = LEAST(COALESCE(best_time_seconds, ?), ?),
                        last_attempt_at = NOW()
                    WHERE id = ?
                ");
                $updateBestStmt->execute([$finalDuration, $finalDuration, $existing['id']]);
            }
        } else {
            $insertStmt = $pdo->prepare("
                INSERT INTO user_challenge_scores 
                    (user_id, challenge_id, best_score, best_time_seconds, successful_attempts, best_score_at, first_attempt_at, last_attempt_at)
                VALUES 
                    (?, ?, ?, ?, 1, NOW(), NOW(), NOW())
            ");
            $insertStmt->execute([$userId, $attempt['challenge_id'], $currentScore, $finalDuration]);
        }
        
        
        try {
            $statsStmt = $pdo->prepare("
                UPDATE challenge_tasks 
                SET total_attempts = total_attempts + 1,
                    successful_attempts = successful_attempts + 1
                WHERE id = ?
            ");
            $statsStmt->execute([$attempt['challenge_id']]);
        } catch (Exception $e) {
            
        }
        
        echo json_encode([
            'success' => true,
            'is_valid' => true,
            'duration_seconds' => $finalDuration,
            'final_score' => $currentScore,
            'message' => 'Výborně! Aparatura je správně sestavena!',
            'challenge_name' => $attempt['challenge_name'],
            'validation_details' => $validationResult,
            'user_id' => $userId,
            'challenge_id' => $attempt['challenge_id']
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'is_valid' => false,
            'message' => $validationResult['message'] ?? 'Aparatura není správně sestavena. Zkuste to znovu.',
            'hints' => $validationResult['hints'] ?? [],
            'missing_components' => $validationResult['missing_components'] ?? [],
            'missing_connections' => $validationResult['missing_connections'] ?? []
        ]);
    }
}





function getComponentDisplayNames() {
    static $cache = null;
    if ($cache !== null) return $cache;
    
    $cache = [];
    $yamlPath = __DIR__ . '/../../data/components.yaml';
    if (!file_exists($yamlPath)) return $cache;
    
    $content = file_get_contents($yamlPath);
    
    $parts = preg_split('/^\s{2}-\s*id:\s*/m', $content);
    array_shift($parts); 
    foreach ($parts as $part) {
        $lines = explode("\n", $part);
        $id = trim($lines[0]);
        if (preg_match('/^\s+name:\s*(.+)$/m', $part, $m)) {
            $cache[$id] = trim($m[1]);
        }
    }
    
    return $cache;
}




function _plural($n, $one, $few, $many) {
    if ($n === 1) return $one;
    if ($n >= 2 && $n <= 4) return $few;
    return $many;
}




function getValidationItemCount($value) {
    if (is_array($value)) {
        return count($value);
    }

    if ($value === null || $value === false || $value === '') {
        return 0;
    }

    if (is_numeric($value)) {
        return max(0, (int)$value);
    }

    return 1;
}









function performValidation($userApparatus, $referenceApparatus, $validationType) {
    
    $componentNames = getComponentDisplayNames();
    
    $result = [
        'is_valid' => false,
        'message' => '',
        'hints' => [],
        'missing_components' => [],
        'missing_connections' => [],
        'wrong_connectors' => [],
        'feedback_items' => []   
    ];
    
    $rules = $referenceApparatus['validation_rules'] ?? [];
    $userComponents = $userApparatus['components'] ?? [];
    $userConnections = $userApparatus['connections'] ?? [];
    $refComponents = $referenceApparatus['components'] ?? [];
    $refConnections = $referenceApparatus['connections'] ?? [];
    
    
    $userComponentTypes = array_map(function($c) {
        return $c['type'] ?? $c['componentType'] ?? '';
    }, $userComponents);
    
    
    if (isset($rules['min_components'])) {
        if (count($userComponents) < $rules['min_components']) {
            $diff = $rules['min_components'] - count($userComponents);
            $result['message'] = 'Aparatura není kompletní.';
            $result['hints'][] = "Na pracovní ploše máte " . count($userComponents) . " " . _plural(count($userComponents), 'komponentu', 'komponenty', 'komponent') . ", ale potřebujete alespoň {$rules['min_components']}. Přidejte ještě {$diff}.";
            $result['feedback_items'][] = ['type' => 'missing_count', 'icon' => 'add_circle', 'text' => "Přidejte ještě {$diff} " . _plural($diff, 'komponentu', 'komponenty', 'komponent') . " na pracovní plochu."];
            return $result;
        }
    }
    
    
    if (isset($rules['required_types'])) {
        foreach ($rules['required_types'] as $requiredType) {
            $found = false;
            foreach ($userComponentTypes as $userType) {
                if ($userType === $requiredType || 
                    strpos($userType, $requiredType) !== false ||
                    strpos($requiredType, $userType) !== false) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $result['missing_components'][] = $requiredType;
            }
        }
        
        if (!empty($result['missing_components'])) {
            $missingNames = array_map(function($id) use ($componentNames) {
                return $componentNames[$id] ?? $id;
            }, $result['missing_components']);
            
            $count = count($missingNames);
            if ($count === 1) {
                $result['message'] = 'V aparatuře chybí jedna komponenta.';
                $result['hints'][] = 'Přidejte na pracovní plochu: ' . $missingNames[0] . '.';
            } else {
                $result['message'] = "V aparatuře chybí {$count} komponenty.";
                $result['hints'][] = 'Přidejte na pracovní plochu: ' . implode(', ', $missingNames) . '.';
            }
            
            
            foreach ($result['missing_components'] as $i => $compId) {
                $result['feedback_items'][] = [
                    'type' => 'missing_component',
                    'icon' => 'add_circle',
                    'component_id' => $compId,
                    'text' => 'Přidejte: ' . ($componentNames[$compId] ?? $compId)
                ];
            }
            return $result;
        }
    }
    
    
    if ($validationType === 'component_check') {
        $result['is_valid'] = true;
        $result['message'] = 'Aparatura je správně sestavena!';
        return $result;
    }
    
    
    if (isset($rules['required_connections'])) {
        if (count($userConnections) < $rules['required_connections']) {
            $diff = $rules['required_connections'] - count($userConnections);
            $result['message'] = 'Komponenty nejsou dostatečně propojeny.';
            $result['hints'][] = "Máte " . count($userConnections) . " " . _plural(count($userConnections), 'propojení', 'propojení', 'propojení') . ", ale potřebujete alespoň {$rules['required_connections']}. Zkuste propojit sousedící komponenty.";
            $result['feedback_items'][] = ['type' => 'missing_connections_count', 'icon' => 'link', 'text' => "Vytvořte ještě {$diff} " . _plural($diff, 'propojení', 'propojení', 'propojení') . " mezi komponentami."];
            return $result;
        }
    }
    
    
    if (!empty($refConnections)) {
        $userInstanceToType = [];
        foreach ($userComponents as $comp) {
            $id = $comp['id'] ?? $comp['instanceId'] ?? '';
            $type = $comp['type'] ?? $comp['componentType'] ?? '';
            if ($id && $type) {
                $userInstanceToType[$id] = $type;
            }
        }
        
        $refInstanceToType = [];
        foreach ($refComponents as $comp) {
            $id = $comp['id'] ?? $comp['instanceId'] ?? '';
            $type = $comp['type'] ?? $comp['componentType'] ?? '';
            if ($id && $type) {
                $refInstanceToType[$id] = $type;
            }
        }
        
        
        $normalizeConnectionFull = function($conn, $instanceToType) {
            $fromComp = $conn['from']['component'] ?? $conn['from']['instance'] ?? '';
            $fromPort = $conn['from']['connector'] ?? $conn['from']['port'] ?? '';
            $toComp = $conn['to']['component'] ?? $conn['to']['instance'] ?? '';
            $toPort = $conn['to']['connector'] ?? $conn['to']['port'] ?? '';
            
            $fromType = $instanceToType[$fromComp] ?? $fromComp;
            $toType = $instanceToType[$toComp] ?? $toComp;
            
            
            $key1 = "{$fromType}:{$fromPort}->{$toType}:{$toPort}";
            $key2 = "{$toType}:{$toPort}->{$fromType}:{$fromPort}";
            
            
            $keySimple1 = "{$fromType}->{$toType}";
            $keySimple2 = "{$toType}->{$fromType}";
            
            return [
                'full' => [$key1, $key2],
                'simple' => [$keySimple1, $keySimple2],
                'from_type' => $fromType,
                'to_type' => $toType,
                'from_port' => $fromPort,
                'to_port' => $toPort
            ];
        };
        
        
        $userConnectionData = [];
        foreach ($userConnections as $conn) {
            $userConnectionData[] = $normalizeConnectionFull($conn, $userInstanceToType);
        }
        
        
        $adjacency = [];
        foreach ($userConnections as $conn) {
            $fromComp = $conn['from']['component'] ?? $conn['from']['instance'] ?? '';
            $toComp   = $conn['to']['component']   ?? $conn['to']['instance']   ?? '';
            if ($fromComp && $toComp) {
                $adjacency[$fromComp][] = $toComp;
                $adjacency[$toComp][]   = $fromComp;
            }
        }
        
        
        $areTypesReachable = function($typeA, $typeB) use ($userInstanceToType, &$adjacency) {
            if ($typeA === $typeB) return true;
            $instancesA = [];
            $targetSet  = [];
            foreach ($userInstanceToType as $id => $type) {
                if ($type === $typeA || strpos($type, $typeA) !== false || strpos($typeA, $type) !== false) {
                    $instancesA[] = $id;
                }
                if ($type === $typeB || strpos($type, $typeB) !== false || strpos($typeB, $type) !== false) {
                    $targetSet[$id] = true;
                }
            }
            if (empty($instancesA) || empty($targetSet)) return false;
            foreach ($instancesA as $startId) {
                $visited = [$startId => true];
                $queue   = [$startId];
                while (!empty($queue)) {
                    $current = array_shift($queue);
                    if (isset($targetSet[$current])) return true;
                    foreach ($adjacency[$current] ?? [] as $neighbor) {
                        if (!isset($visited[$neighbor])) {
                            $visited[$neighbor] = true;
                            $queue[] = $neighbor;
                        }
                    }
                }
            }
            return false;
        };
        
        $missingConnections = [];
        $wrongConnectors = [];
        
        foreach ($refConnections as $refConn) {
            $refData = $normalizeConnectionFull($refConn, $refInstanceToType);
            
            $foundExact = false;
            $foundSimple = false;
            $matchedUserData = null;
            
            foreach ($userConnectionData as $userData) {
                
                if (in_array($userData['full'][0], $refData['full']) || 
                    in_array($userData['full'][1], $refData['full'])) {
                    $foundExact = true;
                    break;
                }
                
                
                if (in_array($userData['simple'][0], $refData['simple']) || 
                    in_array($userData['simple'][1], $refData['simple'])) {
                    $foundSimple = true;
                    $matchedUserData = $userData;
                }
            }
            
            
            $foundReachable = false;
            if (!$foundExact && !$foundSimple) {
                $foundReachable = $areTypesReachable($refData['from_type'], $refData['to_type']);
            }
            
            if ($validationType === 'exact_match') {
                
                if (!$foundExact) {
                    if ($foundSimple) {
                        
                        $wrongConnectors[] = [
                            'components' => "{$refData['from_type']} ↔ {$refData['to_type']}",
                            'expected' => "{$refData['from_port']} → {$refData['to_port']}",
                            'actual' => $matchedUserData ? "{$matchedUserData['from_port']} → {$matchedUserData['to_port']}" : 'neznámé'
                        ];
                    } elseif (!$foundReachable) {
                        $missingConnections[] = "{$refData['from_type']} ↔ {$refData['to_type']}";
                    }
                    
                }
            } else {
                
                if (!$foundExact && !$foundSimple && !$foundReachable) {
                    $missingConnections[] = "{$refData['from_type']} ↔ {$refData['to_type']}";
                }
            }
        }
        
        
        if (!empty($wrongConnectors)) {
            $result['message'] = 'Některé komponenty jsou propojeny do špatných konektorů.';
            $feedbackParts = [];
            $affectedComponents = [];
            foreach ($wrongConnectors as $wc) {
                $parts = explode(' ↔ ', $wc['components']);
                $name1 = $componentNames[trim($parts[0])] ?? trim($parts[0]);
                $name2 = $componentNames[trim($parts[1])] ?? trim($parts[1]);
                $feedbackParts[] = "{$name1} a {$name2}";
                $affectedComponents[] = trim($parts[0]);
                $affectedComponents[] = trim($parts[1]);
                
                $result['feedback_items'][] = [
                    'type' => 'wrong_connector',
                    'icon' => 'swap_horiz',
                    'text' => "Zkontrolujte propojení mezi {$name1} a {$name2} – zkuste je připojit do jiného konektoru."
                ];
            }
            $uniqueAffected = array_unique($affectedComponents);
            
            if (count($feedbackParts) === 1) {
                $result['hints'][] = "Zkontrolujte propojení mezi " . $feedbackParts[0] . " – jsou připojeny do špatných konektorů. Zkuste odpojit a znovu propojit.";
            } else {
                $result['hints'][] = "Zkontrolujte propojení těchto komponent: " . implode('; ', $feedbackParts) . ". Zkuste je odpojit a propojit správnými konektory.";
            }
            $result['wrong_connectors'] = $wrongConnectors;
            $result['affected_components'] = $uniqueAffected;
            return $result;
        }
        
        if (!empty($missingConnections)) {
            $uniqueMissing = array_unique($missingConnections);
            $missingCount = count($uniqueMissing);
            
            if ($missingCount === 1) {
                $result['message'] = 'Chybí jedno důležité propojení.';
            } else {
                $result['message'] = "Chybí {$missingCount} důležitá propojení.";
            }
            
            
            $connectionHints = [];
            foreach ($uniqueMissing as $connStr) {
                $parts = explode(' ↔ ', $connStr);
                $name1 = $componentNames[trim($parts[0])] ?? trim($parts[0]);
                $name2 = $componentNames[trim($parts[1])] ?? trim($parts[1]);
                $connectionHints[] = "{$name1} a {$name2}";
                
                $result['feedback_items'][] = [
                    'type' => 'missing_connection',
                    'icon' => 'link',
                    'component_ids' => [trim($parts[0]), trim($parts[1])],
                    'text' => "Propojte {$name1} s {$name2}."
                ];
            }
            
            if ($missingCount <= 3) {
                $result['hints'][] = 'Propojte tyto komponenty: ' . implode('; ', $connectionHints) . '.';
            } else {
                
                $first3 = array_slice($connectionHints, 0, 3);
                $result['hints'][] = 'Propojte tyto komponenty: ' . implode('; ', $first3) . ' a další.';
            }
            
            $result['missing_connections'] = array_values($uniqueMissing);
            $result['missing_connections_count'] = $missingCount;
            return $result;
        }
    }
    
    
    $result['is_valid'] = true;
    $result['message'] = 'Aparatura je správně sestavena!';
    
    return $result;
}




function saveFeedback($pdo, $attemptId, $userId, $comment, $rating) {
    $checkStmt = $pdo->prepare("
        SELECT ca.id, ca.challenge_id 
        FROM challenge_attempts ca
        WHERE ca.id = ? AND ca.user_id = ?
    ");
    $checkStmt->execute([$attemptId, $userId]);
    $attempt = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$attempt) {
        throw new Exception('Pokus nenalezen');
    }
    
    $updateStmt = $pdo->prepare("
        UPDATE challenge_attempts 
        SET user_comment = ?,
            feedback_rating = ?
        WHERE id = ?
    ");
    $updateStmt->execute([$comment, $rating > 0 ? $rating : null, $attemptId]);
    
    if ($rating > 0 && checkTableExists($pdo, 'challenge_ratings')) {
        $ratingStmt = $pdo->prepare("
            INSERT INTO challenge_ratings 
                (challenge_id, user_id, difficulty_rating, overall_rating, comment, rated_at)
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                overall_rating = VALUES(overall_rating),
                comment = VALUES(comment),
                rated_at = NOW()
        ");
        $ratingStmt->execute([
            $attempt['challenge_id'],
            $userId,
            $rating,
            $rating,
            $comment
        ]);
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Děkujeme za zpětnou vazbu!'
    ]);
}




function getLeaderboard($pdo, $challengeId, $classroomId = 0) {
    if ($challengeId <= 0) {
        echo json_encode([
            'success' => true,
            'leaderboard' => []
        ]);
        return;
    }
    
    
    if ($classroomId > 0 && checkTableExists($pdo, 'classroom_scores')) {
        $stmt = $pdo->prepare("
            SELECT 
                cs.score,
                COALESCE(u.name, 'Anonym') as username,
                cs.user_id,
                cs.time_seconds as best_time
            FROM classroom_scores cs
            LEFT JOIN users u ON cs.user_id = u.id
            WHERE cs.classroom_id = ? AND cs.task_id = ? AND cs.score > 0
            ORDER BY cs.score DESC, cs.time_seconds ASC
            LIMIT 10
        ");
        $stmt->execute([$classroomId, $challengeId]);
        $leaderboard = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'leaderboard' => $leaderboard,
            'source' => 'classroom'
        ]);
        return;
    }
    
    
    if (checkTableExists($pdo, 'user_challenge_scores')) {
        $stmt = $pdo->prepare("
            SELECT 
                ucs.best_score as score,
                COALESCE(u.name, 'Anonym') as username,
                ucs.user_id,
                ucs.best_time_seconds as best_time
            FROM user_challenge_scores ucs
            LEFT JOIN users u ON ucs.user_id = u.id
            WHERE ucs.challenge_id = ? AND ucs.best_score > 0
            ORDER BY ucs.best_score DESC, ucs.best_time_seconds ASC
            LIMIT 10
        ");
        $stmt->execute([$challengeId]);
        $leaderboard = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'leaderboard' => $leaderboard
        ]);
        return;
    }
    
    
    if (checkTableExists($pdo, 'challenge_attempts')) {
        $stmt = $pdo->prepare("
            SELECT 
                MAX(COALESCE(ca.final_score, 0)) as score,
                COALESCE(u.name, 'Anonym') as username,
                ca.user_id
            FROM challenge_attempts ca
            LEFT JOIN users u ON ca.user_id = u.id
            WHERE ca.challenge_id = ? 
              AND ca.status = 'completed' 
              AND ca.is_correct = TRUE
            GROUP BY ca.user_id, u.name
            ORDER BY score DESC, MIN(ca.duration_seconds) ASC
            LIMIT 10
        ");
        $stmt->execute([$challengeId]);
        $leaderboard = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'leaderboard' => $leaderboard
        ]);
        return;
    }
    
    echo json_encode([
        'success' => true,
        'leaderboard' => []
    ]);
}




function getHint($pdo, $challengeId, $hintNumber) {
    $defaultHints = [
        1 => 'Zkontrolujte, zda máte na ploše všechny potřebné komponenty podle zadání.',
        2 => 'Ujistěte se, že jsou všechny konektory správně propojeny. Zkuste přetáhnout spojení z jednoho konektoru na druhý.',
        3 => 'Zkontrolujte pořadí komponent. Aparatura musí být sestavena v logickém pořadí podle zadání.'
    ];
    
    if ($challengeId <= 0) {
        echo json_encode([
            'success' => true,
            'hint' => $defaultHints[$hintNumber] ?? $defaultHints[1]
        ]);
        return;
    }
    
    
    $stmt = $pdo->prepare("SELECT hints, reference_apparatus FROM challenge_tasks WHERE id = ?");
    $stmt->execute([$challengeId]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result && $result['hints']) {
        $hints = json_decode($result['hints'], true);
        if (is_array($hints) && isset($hints[$hintNumber - 1])) {
            echo json_encode([
                'success' => true,
                'hint' => $hints[$hintNumber - 1]
            ]);
            return;
        }
    }
    
    
    if ($result && $result['reference_apparatus']) {
        $variants = getReferenceVariantsFromJson($result['reference_apparatus']);
        $refApp = $variants[0] ?? [];
        $rules = $refApp['validation_rules'] ?? [];
        
        if ($hintNumber == 1 && isset($rules['required_types'])) {
            echo json_encode([
                'success' => true,
                'hint' => 'Potřebujete tyto komponenty: ' . implode(', ', $rules['required_types'])
            ]);
            return;
        }
        if ($hintNumber == 2 && isset($rules['required_connections'])) {
            echo json_encode([
                'success' => true,
                'hint' => 'Musíte vytvořit ' . $rules['required_connections'] . ' propojení mezi komponenty.'
            ]);
            return;
        }
    }
    
    echo json_encode([
        'success' => true,
        'hint' => $defaultHints[$hintNumber] ?? $defaultHints[1]
    ]);
}




function getRequiredComponents($pdo, $challengeId) {
    if ($challengeId <= 0) {
        echo json_encode([
            'success' => false,
            'error' => 'Neplatné ID úlohy'
        ]);
        return;
    }
    
    $stmt = $pdo->prepare("SELECT reference_apparatus FROM challenge_tasks WHERE id = ?");
    $stmt->execute([$challengeId]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result && $result['reference_apparatus']) {
        $variants = getReferenceVariantsFromJson($result['reference_apparatus']);
        $refApp = $variants[0] ?? [];

        
        if (!empty($refApp['components'])) {
            $components = array_map(function($c) {
                $type = $c['type'] ?? $c['componentType'] ?? $c['id'] ?? '';
                return ['type' => $type, 'id' => $type];
            }, $refApp['components']);

            echo json_encode([
                'success' => true,
                'components' => $components
            ]);
            return;
        }

        
        $rules = $refApp['validation_rules'] ?? [];
        if (isset($rules['required_types'])) {
            $components = array_map(function($type) {
                return ['type' => $type, 'id' => $type];
            }, $rules['required_types']);
            
            echo json_encode([
                'success' => true,
                'components' => $components
            ]);
            return;
        }
    }
    
    echo json_encode([
        'success' => false,
        'error' => 'Komponenty nejsou definovány'
    ]);
}





function validateClassroomTask($pdo, $classroomId, $taskId, $userId, $userApparatusJson, $currentScore, $timeSeconds) {
    
    $userApparatus = json_decode($userApparatusJson, true);
    if (!$userApparatus) {
        throw new Exception('Neplatná aparatura');
    }
    
    
    $stmt = $pdo->prepare("SELECT * FROM challenge_tasks WHERE id = ?");
    $stmt->execute([$taskId]);
    $challenge = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$challenge) {
        throw new Exception('Úloha nenalezena');
    }
    
    
    $ctStmt = $pdo->prepare("SELECT * FROM classroom_tasks WHERE classroom_id = ? AND task_id = ?");
    $ctStmt->execute([$classroomId, $taskId]);
    $classroomTask = $ctStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$classroomTask) {
        throw new Exception('Úloha není přiřazena k této učebně');
    }
    
    
    $validationResult = doApparatusValidation($challenge, $userApparatus);
    
    if ($validationResult['is_valid']) {
        
        $multiplier = $classroomTask['points_multiplier'] ?? 1;
        $finalScore = (int)round($currentScore * $multiplier);
        
        
        $saveStmt = $pdo->prepare("
            INSERT INTO classroom_scores 
                (classroom_id, user_id, classroom_task_id, task_id, score, time_seconds, completed_at)
            VALUES 
                (?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE 
                score = GREATEST(score, VALUES(score)),
                time_seconds = CASE 
                    WHEN VALUES(score) > score THEN VALUES(time_seconds)
                    WHEN VALUES(score) = score AND VALUES(time_seconds) < time_seconds THEN VALUES(time_seconds)
                    ELSE time_seconds
                END,
                completed_at = CASE 
                    WHEN VALUES(score) >= score THEN NOW()
                    ELSE completed_at
                END,
                updated_at = NOW()
        ");
        $saveStmt->execute([
            $classroomId,
            $userId,
            $classroomTask['id'],
            $taskId,
            $finalScore,
            $timeSeconds
        ]);
        
        echo json_encode([
            'success' => true,
            'is_valid' => true,
            'final_score' => $finalScore,
            'time_seconds' => $timeSeconds,
            'message' => 'Výborně! Úloha byla úspěšně splněna.'
        ]);
    } else {
        
        echo json_encode([
            'success' => true,
            'is_valid' => false,
            'message' => $validationResult['message'] ?? 'Aparatura nesplňuje požadavky úlohy.',
            'hints' => $validationResult['hints'] ?? [],
            'missing_components' => $validationResult['missing_components'] ?? []
        ]);
    }
}




function doApparatusValidation($challenge, $userApparatus) {
    
    $referenceVariants = getReferenceVariantsFromJson($challenge['reference_apparatus'] ?? null);
    
    if (empty($referenceVariants)) {
        
        return ['is_valid' => true];
    }

    $validationType = $challenge['validation_type'] ?? 'connections_only';
    $failures = [];

    foreach ($referenceVariants as $index => $variant) {
        $result = performValidation($userApparatus, $variant, $validationType);
        if (!empty($result['is_valid'])) {
            return [
                'is_valid' => true,
                'matched_variant_index' => $index,
                'variant_count' => count($referenceVariants)
            ];
        }
        $failures[] = $result;
    }

    return pickBestValidationFailure($failures);
}
?>
