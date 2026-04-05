<?php





header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_start();


try {
    require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Chyba připojení k databázi']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$userId = $_SESSION['user_id'] ?? null;
$userRole = $_SESSION['user_role'] ?? 'student';




function isClassroomTeacher($pdo, $classroomId, $userId) {
    $stmt = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
    $stmt->execute([$classroomId]);
    $classroom = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($classroom && $classroom['teacher_id'] == $userId) return true;
    
    try {
        $adminCheck = $pdo->prepare("SELECT id FROM class_admins WHERE class_id = ? AND user_id = ?");
        $adminCheck->execute([$classroomId, $userId]);
        return $adminCheck->fetch() !== false;
    } catch (PDOException $e) {
        return false;
    }
}




function isClassroomMember($pdo, $classroomId, $userId) {
    
    if (isClassroomTeacher($pdo, $classroomId, $userId)) {
        return true;
    }
    $stmt = $pdo->prepare("SELECT id FROM class_students WHERE class_id = ? AND student_id = ?");
    $stmt->execute([$classroomId, $userId]);
    return $stmt->fetch() !== false;
}

try {
    switch ($action) {
        
        
        case 'get_classroom':
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            if ($classroomId <= 0) {
                throw new Exception('Neplatné ID učebny');
            }
            
            
            $stmt = $pdo->prepare("
                SELECT c.*, u.name as owner_name, u.email as owner_email
                FROM classrooms c
                LEFT JOIN users u ON c.owner_id = u.id
                WHERE c.id = ?
            ");
            $stmt->execute([$classroomId]);
            $classroom = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$classroom) {
                throw new Exception('Učebna nenalezena');
            }
            
            
            $memberCountStmt = $pdo->prepare("SELECT COUNT(*) FROM classroom_members WHERE classroom_id = ?");
            $memberCountStmt->execute([$classroomId]);
            $classroom['member_count'] = $memberCountStmt->fetchColumn();
            
            
            $classroom['is_member'] = $userId ? isClassroomMember($pdo, $classroomId, $userId) : false;
            $classroom['is_owner'] = $userId && $classroom['owner_id'] == $userId;
            
            echo json_encode(['success' => true, 'classroom' => $classroom]);
            break;
            
        
        case 'get_tasks':
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            if ($classroomId <= 0) {
                throw new Exception('Neplatné ID učebny');
            }
            
            
            $stmt = $pdo->prepare("
                SELECT 
                    ct_link.id as link_id,
                    ct_link.due_date,
                    ct_link.is_required,
                    ct_link.points_multiplier,
                    ct_link.order_index,
                    ct_link.created_at as assigned_at,
                    t.id as task_id,
                    t.name as task_name,
                    t.short_description,
                    t.description,
                    t.default_difficulty,
                    t.estimated_duration,
                    t.icon_emoji,
                    t.category,
                    u.name as assigned_by_name
                FROM classroom_tasks ct_link
                JOIN challenge_tasks t ON ct_link.task_id = t.id
                LEFT JOIN users u ON ct_link.assigned_by = u.id
                WHERE ct_link.classroom_id = ?
                ORDER BY ct_link.order_index ASC, ct_link.created_at DESC
            ");
            $stmt->execute([$classroomId]);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            
            if ($userId) {
                foreach ($tasks as &$task) {
                    $scoreStmt = $pdo->prepare("
                        SELECT score, time_seconds, completed_at 
                        FROM classroom_scores 
                        WHERE classroom_id = ? AND user_id = ? AND task_id = ?
                    ");
                    $scoreStmt->execute([$classroomId, $userId, $task['task_id']]);
                    $score = $scoreStmt->fetch(PDO::FETCH_ASSOC);
                    
                    $task['user_score'] = $score ? (int)$score['score'] : null;
                    $task['user_time'] = $score ? $score['time_seconds'] : null;
                    $task['user_completed'] = $score && $score['completed_at'] ? true : false;
                }
            }
            
            echo json_encode(['success' => true, 'tasks' => $tasks]);
            break;
            
        
        case 'assign_task':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            $taskId = (int)($_POST['task_id'] ?? 0);
            $dueDate = $_POST['due_date'] ?? null;
            $isRequired = isset($_POST['is_required']) ? (int)$_POST['is_required'] : 1;
            $pointsMultiplier = (float)($_POST['points_multiplier'] ?? 1.0);
            
            if ($classroomId <= 0 || $taskId <= 0) {
                throw new Exception('Neplatné parametry');
            }
            
            
            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění přiřazovat úlohy');
            }
            
            
            $stmt = $pdo->prepare("
                INSERT INTO classroom_tasks (classroom_id, task_id, assigned_by, due_date, is_required, points_multiplier)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    due_date = VALUES(due_date),
                    is_required = VALUES(is_required),
                    points_multiplier = VALUES(points_multiplier)
            ");
            $stmt->execute([$classroomId, $taskId, $userId, $dueDate ?: null, $isRequired, $pointsMultiplier]);
            
            echo json_encode(['success' => true, 'message' => 'Úloha přiřazena']);
            break;
            
        
        case 'remove_task':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            $taskId = (int)($_POST['task_id'] ?? 0);
            
            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění odebírat úlohy');
            }
            
            $stmt = $pdo->prepare("DELETE FROM classroom_tasks WHERE classroom_id = ? AND task_id = ?");
            $stmt->execute([$classroomId, $taskId]);
            
            echo json_encode(['success' => true, 'message' => 'Úloha odebrána']);
            break;
            
        
        case 'get_leaderboard':
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            if ($classroomId <= 0) {
                throw new Exception('Neplatné ID učebny');
            }
            
            $stmt = $pdo->prepare("
                SELECT 
                    cs.user_id,
                    u.name as user_name,
                    SUM(cs.score) as total_score,
                    COUNT(DISTINCT cs.task_id) as completed_tasks,
                    MIN(cs.time_seconds) as best_time,
                    ROUND(AVG(cs.score), 1) as avg_score
                FROM classroom_scores cs
                JOIN users u ON cs.user_id = u.id
                WHERE cs.classroom_id = ? AND cs.score > 0
                GROUP BY cs.user_id, u.name
                ORDER BY total_score DESC
                LIMIT 50
            ");
            $stmt->execute([$classroomId]);
            $leaderboard = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            
            $rank = 1;
            foreach ($leaderboard as &$entry) {
                $entry['rank'] = $rank++;
                $entry['is_current_user'] = $userId && $entry['user_id'] == $userId;
            }
            
            
            $taskCountStmt = $pdo->prepare("SELECT COUNT(*) FROM classroom_tasks WHERE classroom_id = ?");
            $taskCountStmt->execute([$classroomId]);
            $totalTasks = $taskCountStmt->fetchColumn();
            
            echo json_encode([
                'success' => true, 
                'leaderboard' => $leaderboard,
                'total_tasks' => (int)$totalTasks
            ]);
            break;

        
        case 'get_members':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }

            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            if ($classroomId <= 0) {
                throw new Exception('Neplatné ID učebny');
            }

            if (!isClassroomMember($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění zobrazit členy učebny');
            }

            $stmt = $pdo->prepare("\n                SELECT u.id as user_id, u.name as user_name\n                FROM class_students cs\n                JOIN users u ON cs.student_id = u.id\n                WHERE cs.class_id = ?\n                ORDER BY u.name ASC\n            ");
            $stmt->execute([$classroomId]);
            $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'members' => $members,
                'member_count' => count($members)
            ]);
            break;

        case 'remove_member':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }

            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);

            if ($classroomId <= 0 || $studentId <= 0) {
                throw new Exception('Neplatné parametry');
            }

            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění odebrat studenta');
            }

            $checkStmt = $pdo->prepare("SELECT id FROM class_students WHERE class_id = ? AND student_id = ?");
            $checkStmt->execute([$classroomId, $studentId]);
            if (!$checkStmt->fetch()) {
                throw new Exception('Student není členem učebny');
            }

            $deleteMemberStmt = $pdo->prepare("DELETE FROM class_students WHERE class_id = ? AND student_id = ?");
            $deleteMemberStmt->execute([$classroomId, $studentId]);

            
            $deleteScoresStmt = $pdo->prepare("DELETE FROM classroom_scores WHERE classroom_id = ? AND user_id = ?");
            $deleteScoresStmt->execute([$classroomId, $studentId]);

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
            $countStmt->execute([$classroomId]);
            $memberCount = (int)$countStmt->fetchColumn();

            echo json_encode([
                'success' => true,
                'message' => 'Student byl odebrán z učebny',
                'member_count' => $memberCount
            ]);
            break;
            
        
        case 'save_score':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            $taskId = (int)($_POST['task_id'] ?? 0);
            $score = (int)($_POST['score'] ?? 0);
            $timeSeconds = (int)($_POST['time_seconds'] ?? 0);
            $attemptId = (int)($_POST['attempt_id'] ?? 0);
            
            if ($classroomId <= 0 || $taskId <= 0) {
                throw new Exception('Neplatné parametry');
            }
            
            
            $checkStmt = $pdo->prepare("SELECT id FROM classroom_tasks WHERE classroom_id = ? AND task_id = ?");
            $checkStmt->execute([$classroomId, $taskId]);
            $classroomTask = $checkStmt->fetch();
            
            if (!$classroomTask) {
                throw new Exception('Úloha není přiřazena k této učebně');
            }
            
            
            $stmt = $pdo->prepare("
                INSERT INTO classroom_scores 
                    (classroom_id, user_id, classroom_task_id, task_id, score, time_seconds, completed_at, attempt_id)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)
                ON DUPLICATE KEY UPDATE
                    score = GREATEST(score, VALUES(score)),
                    time_seconds = LEAST(COALESCE(time_seconds, VALUES(time_seconds)), VALUES(time_seconds)),
                    attempt_id = IF(VALUES(score) > score, VALUES(attempt_id), attempt_id),
                    updated_at = NOW()
            ");
            $stmt->execute([$classroomId, $userId, $classroomTask['id'], $taskId, $score, $timeSeconds, $attemptId]);
            
            echo json_encode(['success' => true, 'message' => 'Skóre uloženo']);
            break;
            
        
        case 'get_available_tasks':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            
            
            $stmt = $pdo->prepare("
                SELECT t.id, t.name, t.short_description, t.default_difficulty, t.icon_emoji, t.category,
                       CASE WHEN ct.id IS NOT NULL THEN 1 ELSE 0 END as is_assigned,
                       ct.due_date
                FROM challenge_tasks t
                LEFT JOIN classroom_tasks ct ON t.id = ct.task_id AND ct.classroom_id = ?
                WHERE (t.is_active = 1 OR t.is_active IS NULL)
                  AND (t.created_by = ? OR t.created_by IS NULL OR ? = 'admin')
                ORDER BY t.name ASC
            ");
            $stmt->execute([$classroomId, $userId, $userRole]);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(['success' => true, 'tasks' => $tasks]);
            break;
            
        
        case 'update_classroom':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            
            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění upravovat učebnu');
            }
            
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            
            if (empty($name)) {
                throw new Exception('Název je povinný');
            }
            
            $stmt = $pdo->prepare("UPDATE classes SET class_name = ?, description = ?, subject = ? WHERE id = ?");
            $stmt->execute([$name, $description, $subject, $classroomId]);
            
            echo json_encode(['success' => true, 'message' => 'Učebna aktualizována']);
            break;
            
        
        case 'get_stats':
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            if ($classroomId <= 0) {
                throw new Exception('Neplatné ID učebny');
            }
            
            
            $taskCount = $pdo->prepare("SELECT COUNT(*) FROM classroom_tasks WHERE classroom_id = ?");
            $taskCount->execute([$classroomId]);
            
            
            $memberCount = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
            $memberCount->execute([$classroomId]);
            
            
            $completionCount = $pdo->prepare("SELECT COUNT(*) FROM classroom_scores WHERE classroom_id = ? AND score > 0");
            $completionCount->execute([$classroomId]);
            
            
            $avgScore = $pdo->prepare("SELECT ROUND(AVG(score), 1) FROM classroom_scores WHERE classroom_id = ? AND score > 0");
            $avgScore->execute([$classroomId]);
            
            echo json_encode([
                'success' => true,
                'stats' => [
                    'task_count' => (int)$taskCount->fetchColumn(),
                    'member_count' => (int)$memberCount->fetchColumn(),
                    'completion_count' => (int)$completionCount->fetchColumn(),
                    'avg_score' => $avgScore->fetchColumn() ?: 0
                ]
            ]);
            break;
            
        
        case 'get_materials':
            $classroomId = (int)($_GET['classroom_id'] ?? 0);
            if ($classroomId <= 0) {
                throw new Exception('Neplatné ID učebny');
            }
            
            $stmt = $pdo->prepare("
                SELECT m.id, m.title, m.url, m.icon, m.created_at, u.name as added_by_name
                FROM class_materials m
                JOIN users u ON m.added_by = u.id
                WHERE m.class_id = ?
                ORDER BY m.created_at DESC
            ");
            $stmt->execute([$classroomId]);
            $materials = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(['success' => true, 'materials' => $materials]);
            break;
            
        
        case 'add_material':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $url   = trim($_POST['url'] ?? '');
            $icon  = trim($_POST['icon'] ?? 'link');
            
            if ($classroomId <= 0 || empty($title) || empty($url)) {
                throw new Exception('Název a URL jsou povinné');
            }
            
            
            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění přidávat materiály');
            }
            
            
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                throw new Exception('Neplatná URL adresa');
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO class_materials (class_id, added_by, title, url, icon)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$classroomId, $userId, $title, $url, $icon]);
            
            echo json_encode(['success' => true, 'message' => 'Materiál přidán', 'id' => (int)$pdo->lastInsertId()]);
            break;
            
        
        case 'delete_material':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }
            
            $materialId  = (int)($_POST['material_id'] ?? 0);
            $classroomId = (int)($_POST['classroom_id'] ?? 0);
            
            if ($materialId <= 0 || $classroomId <= 0) {
                throw new Exception('Neplatné parametry');
            }
            
            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění mazat materiály');
            }
            
            $stmt = $pdo->prepare("DELETE FROM class_materials WHERE id = ? AND class_id = ?");
            $stmt->execute([$materialId, $classroomId]);
            
            echo json_encode(['success' => true, 'message' => 'Materiál smazán']);
            break;

        case 'get_grades':
            if (!$userId) {
                throw new Exception('Musíte být přihlášeni');
            }

            $classroomId = (int)($_GET['classroom_id'] ?? 0);

            if ($classroomId <= 0) {
                throw new Exception('Neplatné classroom_id');
            }

            if (!isClassroomTeacher($pdo, $classroomId, $userId) && $userRole !== 'admin') {
                throw new Exception('Nemáte oprávnění');
            }

            
            $tStmt = $pdo->prepare(
                "SELECT ct.id, ct.task_id, cha.name
                 FROM classroom_tasks ct
                 JOIN challenge_tasks cha ON ct.task_id = cha.id
                 WHERE ct.classroom_id = ?
                 ORDER BY ct.order_index"
            );
            $tStmt->execute([$classroomId]);
            $tasks = $tStmt->fetchAll(PDO::FETCH_ASSOC);

            
            $sStmt = $pdo->prepare(
                "SELECT u.id, u.name
                 FROM class_students cs
                 JOIN users u ON cs.student_id = u.id
                 WHERE cs.class_id = ?
                 ORDER BY u.name"
            );
            $sStmt->execute([$classroomId]); 
            $students = $sStmt->fetchAll(PDO::FETCH_ASSOC);

            
            $scStmt = $pdo->prepare(
                "SELECT user_id, task_id,
                        MAX(score) as score,
                        MIN(time_seconds) as time_seconds
                 FROM classroom_scores
                 WHERE classroom_id = ?
                 GROUP BY user_id, task_id"
            );
            $scStmt->execute([$classroomId]);
            $rawScores = $scStmt->fetchAll(PDO::FETCH_ASSOC);

            
            $scoresMatrix = [];
            foreach ($rawScores as $row) {
                $scoresMatrix[$row['user_id']][$row['task_id']] = [
                    'score'        => (int)$row['score'],
                    'time_seconds' => (int)$row['time_seconds'],
                ];
            }

            echo json_encode([
                'success'  => true,
                'tasks'    => $tasks,
                'students' => $students,
                'scores'   => $scoresMatrix,
            ]);
            break;
            
        default:
            throw new Exception('Neznámá akce: ' . $action);
    }
    
} catch (PDOException $e) {
    error_log("Classroom API DB Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Chyba databáze', 'debug' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
