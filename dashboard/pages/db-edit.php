<?php






error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'] ?? 'Uživatel', ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'] ?? 'student', ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'] ?? 0;
$currentPage = 'db-edit';

if ($userRole !== 'teacher' && $userRole !== 'admin' && $userRole !== 'Učitel') {
    header('Location: ./dashboard.php');
    exit;
}

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';


try {
    $pdo->exec("ALTER TABLE challenge_tasks ADD COLUMN IF NOT EXISTS is_challenge TINYINT(1) DEFAULT 1");
    $pdo->exec("UPDATE challenge_tasks SET is_challenge = 1 WHERE is_challenge IS NULL");
    $pdo->exec("UPDATE challenge_tasks SET is_active = 1 WHERE is_active IS NULL");
    $pdo->exec("ALTER TABLE challenge_tasks ADD COLUMN IF NOT EXISTS max_points INT(11) DEFAULT 100 COMMENT 'Maximální počet bodů'");
} catch (PDOException $e) {
    
}

$successMessage = '';
$errorMessage = '';


$emojiOptions = ['⚗️', '🧪', '🔬', '🧫', '💧', '🔥', '❄️', '⚡', '🌡️', '⑂', '∪', '🧯'];


$sortOptions = [
    'newest' => 'Nejnovější',
    'oldest' => 'Nejstarší',
    'name_asc' => 'Název A-Z',
    'name_desc' => 'Název Z-A',
    'difficulty_asc' => 'Obtížnost ↑',
    'difficulty_desc' => 'Obtížnost ↓'
];
$currentSort = $_GET['sort'] ?? 'newest';




function collectReferenceLayoutIdsFromPost(array $post): array {
    $ids = [];

    if (!empty($post['reference_layout_ids']) && is_array($post['reference_layout_ids'])) {
        foreach ($post['reference_layout_ids'] as $id) {
            $intId = (int)$id;
            if ($intId > 0) {
                $ids[] = $intId;
            }
        }
    }

    
    if (empty($ids) && !empty($post['reference_layout_id'])) {
        $intId = (int)$post['reference_layout_id'];
        if ($intId > 0) {
            $ids[] = $intId;
        }
    }

    return array_values(array_unique($ids));
}





function buildReferenceApparatusFromLayouts(PDO $pdo, int $userId, array $layoutIds): array {
    if (empty($layoutIds)) {
        return [null, null];
    }

    $placeholders = implode(',', array_fill(0, count($layoutIds), '?'));
    $params = array_merge($layoutIds, [$userId]);

    $stmt = $pdo->prepare("SELECT id, layout_data, connection_graph FROM saved_layouts WHERE id IN ($placeholders) AND user_id = ?");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
        return [null, null];
    }

    $rowById = [];
    foreach ($rows as $row) {
        $rowById[(int)$row['id']] = $row;
    }

    $variants = [];
    $primaryConnectionGraph = null;

    foreach ($layoutIds as $index => $layoutId) {
        if (!isset($rowById[$layoutId])) {
            continue;
        }

        $row = $rowById[$layoutId];
        if (empty($row['layout_data'])) {
            continue;
        }

        $transformedJson = transformLayoutToValidationFormat($row['layout_data'], $row['connection_graph'] ?? null);
        if (empty($transformedJson)) {
            continue;
        }

        $decoded = json_decode($transformedJson, true);
        if (!is_array($decoded)) {
            continue;
        }

        
        $decoded['_layout_id'] = (int)$layoutId;
        $variants[] = $decoded;

        if ($index === 0) {
            $primaryConnectionGraph = $row['connection_graph'] ?? null;
        }
    }

    if (empty($variants)) {
        return [null, $primaryConnectionGraph];
    }

    if (count($variants) === 1) {
        return [json_encode($variants[0], JSON_UNESCAPED_UNICODE), $primaryConnectionGraph];
    }

    return [json_encode($variants, JSON_UNESCAPED_UNICODE), $primaryConnectionGraph];
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_task'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek (CSRF).';
    } else {
        $editId = (int)$_POST['edit_id'];
        
        try {
            $stmt = $pdo->prepare("
                UPDATE challenge_tasks SET
                    name = ?, description = ?, task_content = ?, default_difficulty = ?,
                    estimated_duration = ?, icon_type = ?, icon_data = ?, icon_emoji = ?,
                    reference_layout_id = ?, reference_connection_graph = ?, reference_apparatus = ?,
                    category = ?, tags = ?, is_active = ?, is_featured = ?, is_challenge = ?,
                    validation_type = ?, time_penalty_interval = ?, hints = ?, short_description = ?,
                    max_points = ?
                WHERE id = ? AND created_by = ?
            ");
            
            $referenceLayoutIds = collectReferenceLayoutIdsFromPost($_POST);
            $refLayoutId = !empty($referenceLayoutIds) ? (int)$referenceLayoutIds[0] : null;
            $tags = !empty($_POST['tags']) ? json_encode(array_map('trim', explode(',', $_POST['tags']))) : null;
            $hintsArr = array_values(array_filter(array_map('trim', [$_POST['hint_1'] ?? '', $_POST['hint_2'] ?? '', $_POST['hint_3'] ?? ''])));
            $hints = !empty($hintsArr) ? json_encode($hintsArr, JSON_UNESCAPED_UNICODE) : null;
            $refGraph = !empty($_POST['reference_connection_graph']) ? trim($_POST['reference_connection_graph']) : null;
            $refApparatus = !empty($_POST['reference_apparatus']) ? trim($_POST['reference_apparatus']) : null;
            
            
            if (!empty($referenceLayoutIds) && empty($refApparatus)) {
                [$generatedRefApparatus, $generatedRefGraph] = buildReferenceApparatusFromLayouts($pdo, (int)$userId, $referenceLayoutIds);
                if (!empty($generatedRefApparatus)) {
                    $refApparatus = $generatedRefApparatus;
                    if (empty($refGraph)) {
                        $refGraph = $generatedRefGraph;
                    }
                }
            }
            
            $stmt->execute([
                trim($_POST['name'] ?? ''),
                trim($_POST['description'] ?? ''),
                trim($_POST['task_content'] ?? ''),
                (int)($_POST['default_difficulty'] ?? 2),
                (int)($_POST['estimated_duration'] ?? 10),
                $_POST['icon_type'] ?? 'emoji',
                trim($_POST['icon_data'] ?? ''),
                trim($_POST['icon_emoji'] ?? '⚗️'),
                $refLayoutId,
                $refGraph,
                $refApparatus,
                trim($_POST['category'] ?? ''),
                $tags,
                isset($_POST['is_active']) ? 1 : 0,
                isset($_POST['is_featured']) ? 1 : 0,
                isset($_POST['is_challenge']) ? 1 : 0,
                $_POST['validation_type'] ?? 'connections_only',
                (int)($_POST['time_penalty_interval'] ?? 30),
                $hints,
                trim($_POST['short_description'] ?? ''),
                max(1, min(10000, (int)($_POST['max_points'] ?? 100))),
                $editId,
                $userId
            ]);
            
            $successMessage = "Úloha byla aktualizována!";
            logActivity('task_updated', 'Updated task ID: ' . $editId);
        } catch (PDOException $e) {
            $errorMessage = 'Chyba: ' . $e->getMessage();
        }
    }
}




function transformLayoutToValidationFormat($layoutData, $connectionGraph) {
    $layout = is_string($layoutData) ? json_decode($layoutData, true) : $layoutData;
    $graph = is_string($connectionGraph) ? json_decode($connectionGraph, true) : $connectionGraph;
    
    if (!$layout || !isset($layout['components'])) {
        return null;
    }
    
    $result = [
        'components' => [],
        'connections' => [],
        'validation_rules' => [
            'min_components' => 0,
            'required_types' => [],
            'required_connections' => 0
        ]
    ];
    
    
    $instanceToRef = [];
    $typeCounts = [];
    
    
    foreach ($layout['components'] as $instanceId => $comp) {
        $ref = $comp['ref'] ?? $instanceId;
        $instanceToRef[$instanceId] = $ref;
        
        $result['components'][] = [
            'type' => $ref,
            'id' => $instanceId
        ];
        
        
        if (!isset($typeCounts[$ref])) {
            $typeCounts[$ref] = 0;
        }
        $typeCounts[$ref]++;
    }
    
    
    if ($graph && isset($graph['edges'])) {
        foreach ($graph['edges'] as $edge) {
            if (isset($edge['from']) && isset($edge['to'])) {
                $result['connections'][] = [
                    'from' => [
                        'component' => $edge['from']['instance'] ?? '',
                        'connector' => $edge['from']['port'] ?? ''
                    ],
                    'to' => [
                        'component' => $edge['to']['instance'] ?? '',
                        'connector' => $edge['to']['port'] ?? ''
                    ]
                ];
            }
        }
    }
    
    
    $result['validation_rules']['min_components'] = count($result['components']);
    $result['validation_rules']['required_types'] = array_keys($typeCounts);
    $result['validation_rules']['required_connections'] = count($result['connections']);
    
    return json_encode($result, JSON_UNESCAPED_UNICODE);
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_task'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek (CSRF).';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO challenge_tasks (
                    name, description, task_content, default_difficulty, estimated_duration,
                    icon_type, icon_data, icon_emoji, reference_layout_id, reference_connection_graph,
                    reference_apparatus, category, tags, is_active, is_featured, is_challenge, validation_type,
                    time_penalty_interval, hints, short_description, max_points, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $referenceLayoutIds = collectReferenceLayoutIdsFromPost($_POST);
            $refLayoutId = !empty($referenceLayoutIds) ? (int)$referenceLayoutIds[0] : null;
            $tags = !empty($_POST['tags']) ? json_encode(array_map('trim', explode(',', $_POST['tags']))) : null;
            $hintsArr = array_values(array_filter(array_map('trim', [$_POST['hint_1'] ?? '', $_POST['hint_2'] ?? '', $_POST['hint_3'] ?? ''])));
            $hints = !empty($hintsArr) ? json_encode($hintsArr, JSON_UNESCAPED_UNICODE) : null;
            $refGraph = !empty($_POST['reference_connection_graph']) ? trim($_POST['reference_connection_graph']) : null;
            $refApparatus = !empty($_POST['reference_apparatus']) ? trim($_POST['reference_apparatus']) : null;
            
            
            if (!empty($referenceLayoutIds) && empty($refApparatus)) {
                [$generatedRefApparatus, $generatedRefGraph] = buildReferenceApparatusFromLayouts($pdo, (int)$userId, $referenceLayoutIds);
                if (!empty($generatedRefApparatus)) {
                    $refApparatus = $generatedRefApparatus;
                    if (empty($refGraph)) {
                        $refGraph = $generatedRefGraph;
                    }
                }
            }
            
            $stmt->execute([
                trim($_POST['name'] ?? ''),
                trim($_POST['description'] ?? ''),
                trim($_POST['task_content'] ?? ''),
                (int)($_POST['default_difficulty'] ?? 2),
                (int)($_POST['estimated_duration'] ?? 10),
                $_POST['icon_type'] ?? 'emoji',
                trim($_POST['icon_data'] ?? ''),
                trim($_POST['icon_emoji'] ?? '⚗️'),
                $refLayoutId,
                $refGraph,
                $refApparatus,
                trim($_POST['category'] ?? ''),
                $tags,
                isset($_POST['is_active']) ? 1 : 0,
                isset($_POST['is_featured']) ? 1 : 0,
                isset($_POST['is_challenge']) ? 1 : 0,
                $_POST['validation_type'] ?? 'connections_only',
                (int)($_POST['time_penalty_interval'] ?? 30),
                $hints,
                trim($_POST['short_description'] ?? ''),
                max(1, min(10000, (int)($_POST['max_points'] ?? 100))),
                $userId
            ]);
            
            $successMessage = "Úloha byla vytvořena!";
            logActivity('task_created', 'Created task: ' . $_POST['name']);
        } catch (PDOException $e) {
            $errorMessage = 'Chyba: ' . $e->getMessage();
        }
    }
}


if (isset($_GET['action']) && $_GET['action'] === 'get_ratings' && isset($_GET['task_id'])) {
    header('Content-Type: application/json');
    try {
        $taskId = (int)$_GET['task_id'];
        
        
        $isAdmin = ($userRole === 'admin');
        if (!$isAdmin) {
            $checkStmt = $pdo->prepare("SELECT id FROM challenge_tasks WHERE id = ? AND created_by = ?");
            $checkStmt->execute([$taskId, $userId]);
            if (!$checkStmt->fetch()) {
                echo json_encode(['success' => false, 'error' => 'Nemáte oprávnění']);
                exit;
            }
        }
        
        
        
        $stmt = $pdo->prepare("
            SELECT cr.*, 
                   COALESCE(u.name, 'Neznámý uživatel') as user_name, 
                   u.email as user_email,
                   DATE_FORMAT(cr.rated_at, '%d.%m.%Y %H:%i') as formatted_date,
                   (SELECT MAX(ca.final_score) FROM challenge_attempts ca 
                    WHERE ca.challenge_id = cr.challenge_id AND ca.user_id = cr.user_id AND ca.status = 'completed' AND ca.is_correct = 1) as best_score,
                   (SELECT MIN(ca.duration_seconds) FROM challenge_attempts ca 
                    WHERE ca.challenge_id = cr.challenge_id AND ca.user_id = cr.user_id AND ca.status = 'completed' AND ca.is_correct = 1) as best_time
            FROM challenge_ratings cr
            LEFT JOIN users u ON cr.user_id = u.id
            WHERE cr.challenge_id = ?
            ORDER BY cr.rated_at DESC
        ");
        $stmt->execute([$taskId]);
        $ratings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        
        error_log("Ratings for task $taskId: " . count($ratings) . " found");
        
        echo json_encode(['success' => true, 'ratings' => $ratings, 'count' => count($ratings)]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_task'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek (CSRF).';
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM challenge_tasks WHERE id = ? AND created_by = ?");
            $stmt->execute([(int)$_POST['delete_id'], $userId]);
            $successMessage = 'Úloha smazána.';
        } catch (PDOException $e) {
            $errorMessage = 'Chyba: ' . $e->getMessage();
        }
    }
}


$orderBy = match($currentSort) {
    'oldest' => 'ct.created_at ASC',
    'name_asc' => 'ct.name ASC',
    'name_desc' => 'ct.name DESC',
    'difficulty_asc' => 'ct.default_difficulty ASC',
    'difficulty_desc' => 'ct.default_difficulty DESC',
    default => 'ct.created_at DESC'
};

try {
    $stmt = $pdo->prepare("
        SELECT ct.*, u.name as creator_name,
               COALESCE(AVG(cr.overall_rating), 0) as avg_rating,
               COUNT(cr.id) as rating_count
        FROM challenge_tasks ct
        LEFT JOIN users u ON ct.created_by = u.id
        LEFT JOIN challenge_ratings cr ON ct.id = cr.challenge_id
        WHERE ct.created_by = ?
        GROUP BY ct.id 
        ORDER BY {$orderBy}
    ");
    $stmt->execute([$userId]);
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $tasks = [];
}


try {
    $layoutsStmt = $pdo->prepare("SELECT id, name FROM saved_layouts WHERE user_id = ? ORDER BY updated_at DESC, created_at DESC");
    $layoutsStmt->execute([$userId]);
    $savedLayouts = $layoutsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $savedLayouts = [];
}

$csrfToken = generateCsrfToken();

$difficultyLabels = [
    1 => ['color' => '#10b981', 'text' => 'Velmi snadná'],
    2 => ['color' => '#22c55e', 'text' => 'Snadná'],
    3 => ['color' => '#f59e0b', 'text' => 'Střední'],
    4 => ['color' => '#f97316', 'text' => 'Těžká'],
    5 => ['color' => '#ef4444', 'text' => 'Velmi těžká']
];
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="../../logo.png">
    <title>Správa úloh - PRELAB</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
    
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
        body { background: #f3f4f6; min-height: 100vh; }
        
        .main-content {
            position: relative;
            min-height: 100vh;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }
        
        .page-header h4 { font-weight: 700; font-size: 22px; color: #111827; }
        .page-header p { font-size: 13px; color: #6b7280; margin-top: 4px; }
        
        .topbar-right { display: flex; align-items: center; gap: 16px; }
        
        .sort-select {
            padding: 8px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            font-size: 13px;
            font-family: inherit;
            background: white;
            cursor: pointer;
        }
        
        .btn {
            padding: 10px 18px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.15s;
        }
        
        .btn-primary { background: #111827; color: white; }
        .btn-primary:hover { background: #1f2937; }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
        }
        
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 14px;
            border: 1px solid #e5e7eb;
            transition: all 0.2s;
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        
        .stat-card h3 { font-size: 28px; font-weight: 700; color: #111827; }
        .stat-card p { font-size: 12px; color: #6b7280; margin-top: 2px; }
        
        .tasks-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
        }
        
        .task-card {
            background: white;
            border-radius: 14px;
            border: 1px solid #e5e7eb;
            overflow: hidden;
            transition: all 0.2s;
            cursor: pointer;
            display: flex;
            flex-direction: column;
            height: 100%;
        }
        
        .task-card:hover { box-shadow: 0 8px 20px rgba(0,0,0,0.06); transform: translateY(-2px); }
        
        .task-card-header {
            padding: 14px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .task-emoji { font-size: 28px; }
        
        .task-header-right { display: flex; align-items: center; gap: 8px; }
        
        .task-id-badge {
            font-family: monospace;
            font-size: 11px;
            background: #f3f4f6;
            color: #6b7280;
            padding: 3px 8px;
            border-radius: 6px;
        }
        
        .challenge-badge {
            font-size: 10px;
            background: #dbeafe;
            color: #1d4ed8;
            padding: 3px 7px;
            border-radius: 6px;
            font-weight: 600;
        }
        
        .status-dot { width: 8px; height: 8px; border-radius: 50%; }
        .status-dot.active { background: #10b981; }
        .status-dot.inactive { background: #d1d5db; }
        
        .task-card-body { padding: 16px; flex: 1; }
        
        .task-name { font-size: 16px; font-weight: 700; color: #111827; margin-bottom: 6px; }
        
        .task-description {
            font-size: 13px;
            color: #6b7280;
            line-height: 1.5;
            margin-bottom: 12px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        
        .task-meta { display: flex; flex-wrap: wrap; gap: 10px; }
        
        .task-meta-item {
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            color: #6b7280;
        }
        
        .task-meta-item .material-symbols-rounded { font-size: 15px; }
        
        .difficulty-badge {
            font-size: 11px;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 6px;
            color: white;
        }
        
        .task-card-footer {
            padding: 12px 16px;
            background: #fafafa;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .task-rating { display: flex; align-items: center; gap: 3px; }
        .task-rating .material-symbols-rounded { font-size: 14px; }
        .task-rating .count { color: #9ca3af; font-size: 11px; margin-left: 4px; }
        .task-rating.clickable { cursor: pointer; padding: 4px 8px; margin: -4px -8px; border-radius: 6px; transition: background 0.15s; }
        .task-rating.clickable:hover { background: #f3f4f6; }
        .task-rating.clickable:hover .view-icon { color: #3b82f6; }
        
         
        .ratings-modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.2s;
        }
        .ratings-modal-overlay.active { opacity: 1; visibility: visible; }
        
        .ratings-modal {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow: hidden;
            transform: scale(0.95);
            transition: transform 0.2s;
        }
        .ratings-modal-overlay.active .ratings-modal { transform: scale(1); }
        
        .ratings-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .ratings-modal-header h3 { font-size: 16px; font-weight: 600; color: #1f2937; }
        .ratings-modal-close {
            width: 32px; height: 32px;
            border: none; background: #f3f4f6;
            border-radius: 8px; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            color: #6b7280; transition: all 0.15s;
        }
        .ratings-modal-close:hover { background: #ef4444; color: white; }
        
        .ratings-modal-body {
            padding: 16px 24px;
            overflow-y: auto;
            max-height: calc(80vh - 80px);
        }
        
        .rating-item {
            padding: 16px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            margin-bottom: 12px;
        }
        .rating-item:last-child { margin-bottom: 0; }
        
        .rating-item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }
        .rating-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .rating-user-avatar {
            width: 36px; height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            display: flex; align-items: center; justify-content: center;
            font-weight: 600; font-size: 14px;
        }
        .rating-user-name { font-weight: 600; color: #1f2937; font-size: 14px; }
        .rating-user-date { font-size: 12px; color: #9ca3af; }
        
        .rating-stars {
            display: flex;
            gap: 2px;
        }
        .rating-stars .material-symbols-rounded {
            font-size: 18px;
            color: #e5e7eb;
        }
        .rating-stars .material-symbols-rounded.filled { color: #f59e0b; }
        
        .rating-details {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 12px;
        }
        .rating-detail-item {
            background: #f9fafb;
            padding: 10px;
            border-radius: 8px;
            text-align: center;
        }
        .rating-detail-label { font-size: 11px; color: #6b7280; margin-bottom: 4px; }
        .rating-detail-value { font-size: 14px; font-weight: 600; color: #1f2937; }
        .rating-detail-item.highlight-time { background: #ecfdf5; }
        .rating-detail-item.highlight-time .rating-detail-value { color: #059669; }
        .rating-detail-item.highlight-score { background: #eff6ff; }
        .rating-detail-item.highlight-score .rating-detail-value { color: #2563eb; }
        
        .rating-comment {
            background: #f9fafb;
            padding: 12px;
            border-radius: 8px;
            font-size: 13px;
            color: #374151;
            line-height: 1.5;
        }
        .rating-comment-label {
            font-size: 11px;
            color: #6b7280;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .ratings-empty {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }
        .ratings-empty .material-symbols-rounded { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        
        .task-actions { display: flex; gap: 6px; }
        
        .task-action-btn {
            width: 30px; height: 30px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s;
        }
        
        .task-action-btn.edit { background: #f3f4f6; color: #6b7280; }
        .task-action-btn.edit:hover { background: #111827; color: white; }
        .task-action-btn.delete { background: #fef2f2; color: #ef4444; }
        .task-action-btn.delete:hover { background: #ef4444; color: white; }

        .reference-layouts-stack {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .reference-layout-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .reference-layout-row .form-select {
            flex: 1;
        }

        .reference-remove-btn {
            width: 34px;
            height: 34px;
            border: 1px solid #fecaca;
            border-radius: 8px;
            background: #fff;
            color: #ef4444;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s;
        }

        .reference-remove-btn:hover {
            background: #fee2e2;
        }

        .reference-help {
            font-size: 12px;
            color: #6b7280;
            margin-top: 6px;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 14px;
            border: 1px solid #e5e7eb;
        }
        
        .empty-state .material-symbols-rounded { font-size: 60px; color: #d1d5db; margin-bottom: 16px; }
        .empty-state h3 { font-size: 18px; font-weight: 600; margin-bottom: 8px; }
        .empty-state p { color: #6b7280; margin-bottom: 20px; }
        
         
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: flex-start;
            justify-content: center;
            padding: 40px 20px;
            overflow-y: auto;
        }
        
        .modal-overlay.active { display: flex; }
        
        .modal-content {
            background: white;
            border-radius: 16px;
            max-width: 720px;
            width: 100%;
            max-height: calc(100vh - 80px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            background: white;
            flex-shrink: 0;
        }
        
        .modal-header h3 { font-size: 18px; font-weight: 700; }
        
        .modal-close {
            width: 34px; height: 34px;
            border-radius: 8px;
            border: none;
            background: #f3f4f6;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-close:hover { background: #e5e7eb; }
        
        .modal-body {
            padding: 24px;
            overflow-y: auto;
            flex: 1;
        }
        
        .form-group { margin-bottom: 16px; }
        
        .form-label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 5px;
        }
        
        .form-label .req { color: #ef4444; }
        
        .form-input, .form-textarea, .form-select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            font-size: 13px;
            font-family: inherit;
        }
        
        .form-input:focus, .form-textarea:focus, .form-select:focus {
            outline: none;
            border-color: #111827;
        }
        
        .form-textarea { min-height: 80px; resize: vertical; }
        .form-textarea.tall { min-height: 120px; }
        .form-textarea.code { font-family: monospace; font-size: 11px; }
        
        .form-hint { font-size: 10px; color: #9ca3af; margin-top: 3px; }
        
         
        .field-info {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #e5e7eb;
            color: #6b7280;
            cursor: help;
            vertical-align: middle;
            margin-left: 4px;
            position: relative;
            transition: background .2s, color .2s;
        }
        .field-info .material-symbols-rounded { font-size: 12px; }
        .field-info:hover { background: #6366f1; color: #fff; }
        
         
        .wysiwyg-wrap { border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
        .wysiwyg-toolbar {
            display: flex;
            gap: 2px;
            padding: 6px 8px;
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            flex-wrap: wrap;
        }
        .wysiwyg-toolbar button {
            background: none;
            border: 1px solid transparent;
            border-radius: 4px;
            padding: 4px 7px;
            cursor: pointer;
            font-size: 13px;
            color: #374151;
            display: flex;
            align-items: center;
            gap: 3px;
            transition: background .15s;
        }
        .wysiwyg-toolbar button:hover { background: #e5e7eb; }
        .wysiwyg-toolbar button .material-symbols-rounded { font-size: 16px; }
        .wysiwyg-toolbar .sep { width: 1px; background: #e5e7eb; margin: 0 4px; }
        .wysiwyg-wrap textarea { border: none; border-radius: 0; }
        .wysiwyg-wrap textarea:focus { outline: none; }
        
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; }
        
        .form-checkbox {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-size: 13px;
        }
        
        .form-checkbox input[type="checkbox"] {
            width: 16px; height: 16px;
            accent-color: #111827;
        }
        
        .form-section {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }
        
        .form-section-title {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .emoji-picker {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 6px;
        }
        
        .emoji-option {
            width: 42px;
            height: 42px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.15s;
            background: white;
        }
        
        .emoji-option:hover { border-color: #9ca3af; }
        .emoji-option.selected { border-color: #111827; background: #f3f4f6; }
        
        .btn-submit {
            width: 100%;
            padding: 13px;
            background: #111827;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 16px;
        }
        
        .btn-submit:hover { background: #1f2937; }
        
        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 16px;
        }
        
        .btn-cancel {
            flex: 1;
            padding: 13px;
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.15s;
        }
        
        .btn-cancel:hover { background: #e5e7eb; border-color: #d1d5db; }
        
        .form-actions .btn-submit {
            flex: 2;
            margin-top: 0;
        }
        
        .checkbox-highlight {
            background: #eff6ff;
            padding: 12px 14px;
            border-radius: 10px;
            border: 1px solid #dbeafe;
        }
        
        @media (max-width: 768px) {
            .page-header { flex-direction: column; align-items: flex-start; gap: 12px; }
            .topbar-right { width: 100%; }
            .tasks-grid { grid-template-columns: 1fr; }
            .form-row, .form-row-3 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
    
    <main class="main-content">
      <div style="max-width: 1400px; margin: 0 auto;">
        <div style="margin-bottom: 24px;">
            <div class="page-header">
              <div>
                <h4 class="font-weight-bolder mb-0">Moje challenge úlohy</h4>
                <p class="text-sm mb-0 text-secondary">Vytvářejte a upravujte své vlastní úlohy</p>
              </div>
              <div class="topbar-right">
                <select class="sort-select" onchange="window.location.href='?sort='+this.value">
                    <?php foreach ($sortOptions as $val => $label): ?>
                    <option value="<?php echo $val; ?>" <?php echo $currentSort === $val ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary" onclick="openCreateModal()">
                    <span class="material-symbols-rounded">add</span>
                    Nová úloha
                </button>
              </div>
            </div>
          </div>
        
        <?php if ($successMessage): ?>
        <div class="alert alert-success">
            <span class="material-symbols-rounded">check_circle</span>
            <?php echo $successMessage; ?>
        </div>
        <?php endif; ?>
        
        <?php if ($errorMessage): ?>
        <div class="alert alert-error">
            <span class="material-symbols-rounded">error</span>
            <?php echo htmlspecialchars($errorMessage); ?>
        </div>
        <?php endif; ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3><?php echo count($tasks); ?></h3>
                <p>Mých úloh</p>
            </div>
            <div class="stat-card">
                <h3><?php echo count(array_filter($tasks, fn($t) => ($t['is_challenge'] ?? 0) == 1)); ?></h3>
                <p>V challenge</p>
            </div>
            <div class="stat-card">
                <h3><?php echo count(array_filter($tasks, fn($t) => ($t['is_active'] ?? 0) == 1)); ?></h3>
                <p>Aktivních</p>
            </div>
            <div class="stat-card">
                <h3><?php echo count(array_filter($tasks, fn($t) => ($t['default_difficulty'] ?? 3) >= 4)); ?></h3>
                <p>Těžkých</p>
            </div>
        </div>
        
        <?php if (count($tasks) > 0): ?>
        <div class="tasks-grid">
            <?php foreach ($tasks as $task): 
                $diff = $task['default_difficulty'] ?? 3;
                $diffInfo = $difficultyLabels[$diff] ?? $difficultyLabels[3];
                $isActive = ($task['is_active'] ?? 0) == 1;
                $isChallenge = ($task['is_challenge'] ?? 0) == 1;
                $emoji = $task['icon_emoji'] ?? '⚗️';
                $avgRating = round($task['avg_rating'] ?? 0, 1);
                $ratingCount = $task['rating_count'] ?? 0;
            ?>
            <div class="task-card" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($task), ENT_QUOTES); ?>)">
                <div class="task-card-header">
                    <span class="task-emoji"><?php echo $emoji; ?></span>
                    <div class="task-header-right">
                        <?php if ($isChallenge): ?>
                        <span class="challenge-badge">Challenge</span>
                        <?php endif; ?>
                        <span class="task-id-badge">ID: <?php echo $task['id']; ?></span>
                        <span class="status-dot <?php echo $isActive ? 'active' : 'inactive'; ?>" title="<?php echo $isActive ? 'Aktivní' : 'Neaktivní'; ?>"></span>
                    </div>
                </div>
                <div class="task-card-body">
                    <h3 class="task-name"><?php echo htmlspecialchars($task['name'] ?? ''); ?></h3>
                    <p class="task-description"><?php echo htmlspecialchars($task['description'] ?? $task['short_description'] ?? ''); ?></p>
                    <div class="task-meta">
                        <span class="difficulty-badge" style="background: <?php echo $diffInfo['color']; ?>">
                            <?php echo $diffInfo['text']; ?>
                        </span>
                        <span class="task-meta-item">
                            <span class="material-symbols-rounded">schedule</span>
                            <?php echo $task['estimated_duration'] ?? 10; ?> min
                        </span>
                        <?php if (!empty($task['category'])): ?>
                        <span class="task-meta-item">
                            <span class="material-symbols-rounded">category</span>
                            <?php echo htmlspecialchars($task['category']); ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="task-card-footer">
                    <div class="task-rating <?php echo $ratingCount > 0 ? 'clickable' : ''; ?>" 
                         onclick="<?php echo $ratingCount > 0 ? 'event.stopPropagation(); showRatingsModal(' . $task['id'] . ', \'' . addslashes($task['name']) . '\')' : ''; ?>">
                        <?php if ($ratingCount > 0): ?>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <span class="material-symbols-rounded" style="color: <?php echo $i <= round($avgRating) ? '#f59e0b' : '#e5e7eb'; ?>">star</span>
                            <?php endfor; ?>
                            <span class="count">(<?php echo $ratingCount; ?>)</span>
                        <?php else: ?>
                            <span class="material-symbols-rounded" style="color:#e5e7eb;">star</span>
                            <span class="count" style="color:#94a3b8;">Bez hodnocen&iacute;</span>
                        <?php endif; ?>
                    </div>
                    <div class="task-actions">
                        <button class="task-action-btn edit" onclick="event.stopPropagation(); openEditModal(<?php echo htmlspecialchars(json_encode($task), ENT_QUOTES); ?>)" title="Upravit">
                            <span class="material-symbols-rounded">edit</span>
                        </button>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Opravdu smazat?');">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                            <input type="hidden" name="delete_task" value="1">
                            <input type="hidden" name="delete_id" value="<?php echo $task['id']; ?>">
                            <button type="submit" class="task-action-btn delete" onclick="event.stopPropagation();" title="Smazat">
                                <span class="material-symbols-rounded">delete</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <span class="material-symbols-rounded" style="font-size:48px;color:#94a3b8;">science</span>
            <h3>Nemáte žádné úlohy</h3>
            <p>Klikněte na &bdquo;Nová úloha&ldquo; pro vytvoření.</p>
        </div>
        <?php endif; ?>
    </div>

     
    <div class="modal-overlay" id="createModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Nová úloha</h3>
                <button class="modal-close" onclick="closeCreateModal()">
                    <span class="material-symbols-rounded">close</span>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="create_task" value="1">
                    
                    <div class="form-group">
                        <label class="form-label">Název úlohy <span class="req">*</span></label>
                        <input type="text" name="name" class="form-input" required placeholder="např. Sestavte destilační aparaturu">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Krátký popis</label>
                        <input type="text" name="short_description" class="form-input" placeholder="Jednořádkový popis">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Popis</label>
                        <textarea name="description" class="form-textarea" placeholder="Delší popis úlohy..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Obsah zadání (HTML)</label>
                        <div class="wysiwyg-wrap">
                            <div class="wysiwyg-toolbar">
                                <button type="button" onclick="wysInsert(this,'b')" title="Tučné"><span class="material-symbols-rounded">format_bold</span></button>
                                <button type="button" onclick="wysInsert(this,'i')" title="Kurzíva"><span class="material-symbols-rounded">format_italic</span></button>
                                <button type="button" onclick="wysInsert(this,'u')" title="Podtržené"><span class="material-symbols-rounded">format_underlined</span></button>
                                <div class="sep"></div>
                                <button type="button" onclick="wysInsert(this,'h3')" title="Nadpis H3">H3</button>
                                <button type="button" onclick="wysInsert(this,'h4')" title="Nadpis H4">H4</button>
                                <button type="button" onclick="wysInsert(this,'p')" title="Odstavec">P</button>
                                <div class="sep"></div>
                                <button type="button" onclick="wysInsert(this,'ul')" title="Odrážkový seznam"><span class="material-symbols-rounded">format_list_bulleted</span></button>
                                <button type="button" onclick="wysInsert(this,'ol')" title="Číslovaný seznam"><span class="material-symbols-rounded">format_list_numbered</span></button>
                                <div class="sep"></div>
                                <button type="button" onclick="wysInsert(this,'a')" title="Odkaz"><span class="material-symbols-rounded">link</span></button>
                                <button type="button" onclick="wysInsert(this,'code')" title="Kód"><span class="material-symbols-rounded">code</span></button>
                            </div>
                            <textarea name="task_content" class="form-textarea tall code" placeholder="<h3>Zadání</h3><p>...</p>"></textarea>
                        </div>
                        <div class="form-hint">Můžete použít tlačítka nahoře nebo psát přímo HTML kód</div>
                    </div>
                    
                    <div class="form-row-3">
                        <div class="form-group">
                            <label class="form-label">Obtížnost</label>
                            <select name="default_difficulty" class="form-select">
                                <option value="1">1 - Velmi snadná</option>
                                <option value="2" selected>2 - Snadná</option>
                                <option value="3">3 - Střední</option>
                                <option value="4">4 - Těžká</option>
                                <option value="5">5 - Velmi těžká</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Čas (min)</label>
                            <input type="number" name="estimated_duration" class="form-input" value="10" min="1" max="120">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Kategorie</label>
                            <input type="text" name="category" class="form-input" placeholder="destilace">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Štítky (oddělené čárkou)</label>
                        <input type="text" name="tags" class="form-input" placeholder="začátečník, rychlá, hadice">
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">emoji_emotions</span>
                            Ikona úlohy
                        </div>
                        <input type="hidden" name="icon_emoji" id="create_icon_emoji" value="⚗️">
                        <input type="hidden" name="icon_type" value="emoji">
                        <div class="emoji-picker" id="createEmojiPicker">
                            <?php foreach ($emojiOptions as $em): ?>
                            <div class="emoji-option <?php echo $em === '⚗️' ? 'selected' : ''; ?>" data-emoji="<?php echo $em; ?>" onclick="selectCreateEmoji('<?php echo $em; ?>')"><?php echo $em; ?></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-group" style="margin-top: 12px;">
                            <label class="form-label">Vlastní SVG/URL</label>
                            <input type="text" name="icon_data" class="form-input" placeholder="URL nebo SVG cesta">
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">check_circle</span>
                            Validace
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Typ validace</label>
                                <select name="validation_type" class="form-select">
                                    <option value="connections_only">Pouze spojení</option>
                                    <option value="exact_match" selected>Plná shoda</option>
                                    <option value="component_check">Pouze komponenty</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Penalizace (s)</label>
                                <input type="number" name="time_penalty_interval" class="form-input" value="30" min="0">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Max. bodů</label>
                                <input type="number" name="max_points" class="form-input" value="100" min="1" max="10000">
                            </div>
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">science</span>
                            Referenční aparatura
                        </div>
                        <div class="form-group">
                            <label class="form-label">Z mých projektů</label>
                            <div class="reference-layouts-stack" id="create_reference_layouts"></div>
                            <div class="reference-help">Po výběru se automaticky objeví další pole. Už vybrané aparatury se znovu nenabízí.</div>
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">lightbulb</span>
                            Nápovědy
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nápověda 1</label>
                            <input type="text" name="hint_1" class="form-input" placeholder="První nápověda (nejlehčí)">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nápověda 2</label>
                            <input type="text" name="hint_2" class="form-input" placeholder="Druhá nápověda">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nápověda 3</label>
                            <input type="text" name="hint_3" class="form-input" placeholder="Třetí nápověda (nejdetailnější)">
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">toggle_on</span>
                            Nastavení viditelnosti
                        </div>
                        <div class="form-row" style="gap:16px;flex-wrap:wrap;">
                            <label class="form-checkbox" style="flex:1;min-width:160px;">
                                <input type="checkbox" name="is_challenge" checked>
                                <span><strong>Veřejná úloha</strong> — zobrazí se všem jako náhodná výzva</span>
                            </label>
                            <label class="form-checkbox" style="flex:0 0 auto;">
                                <input type="checkbox" name="is_active" checked>
                                <span>Aktivní</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-cancel" onclick="closeCreateModal()">Zrušit</button>
                        <button type="submit" class="btn-submit">Vytvořit úlohu</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

     
    <div class="modal-overlay" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Upravit úlohu</h3>
                <button class="modal-close" onclick="closeEditModal()">
                    <span class="material-symbols-rounded">close</span>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="edit_task" value="1">
                    <input type="hidden" name="edit_id" id="edit_id">
                    
                    <div class="form-group">
                        <label class="form-label">ID</label>
                        <input type="text" id="edit_display_id" class="form-input" disabled style="background:#f9fafb;">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Název <span class="req">*</span></label>
                        <input type="text" name="name" id="edit_name" class="form-input" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Krátký popis</label>
                        <input type="text" name="short_description" id="edit_short_description" class="form-input">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Popis</label>
                        <textarea name="description" id="edit_description" class="form-textarea"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Obsah zadání (HTML)</label>
                        <div class="wysiwyg-wrap">
                            <div class="wysiwyg-toolbar">
                                <button type="button" onclick="wysInsert(this,'b')" title="Tučné"><span class="material-symbols-rounded">format_bold</span></button>
                                <button type="button" onclick="wysInsert(this,'i')" title="Kurzíva"><span class="material-symbols-rounded">format_italic</span></button>
                                <button type="button" onclick="wysInsert(this,'u')" title="Podtržené"><span class="material-symbols-rounded">format_underlined</span></button>
                                <div class="sep"></div>
                                <button type="button" onclick="wysInsert(this,'h3')" title="Nadpis H3">H3</button>
                                <button type="button" onclick="wysInsert(this,'h4')" title="Nadpis H4">H4</button>
                                <button type="button" onclick="wysInsert(this,'p')" title="Odstavec">P</button>
                                <div class="sep"></div>
                                <button type="button" onclick="wysInsert(this,'ul')" title="Odrážkový seznam"><span class="material-symbols-rounded">format_list_bulleted</span></button>
                                <button type="button" onclick="wysInsert(this,'ol')" title="Číslovaný seznam"><span class="material-symbols-rounded">format_list_numbered</span></button>
                                <div class="sep"></div>
                                <button type="button" onclick="wysInsert(this,'a')" title="Odkaz"><span class="material-symbols-rounded">link</span></button>
                                <button type="button" onclick="wysInsert(this,'code')" title="Kód"><span class="material-symbols-rounded">code</span></button>
                            </div>
                            <textarea name="task_content" id="edit_task_content" class="form-textarea tall code"></textarea>
                        </div>
                        <div class="form-hint">Můžete použít tlačítka nahoře nebo psát přímo HTML kód</div>
                    </div>
                    
                    <div class="form-row-3">
                        <div class="form-group">
                            <label class="form-label">Obtížnost</label>
                            <select name="default_difficulty" id="edit_difficulty" class="form-select">
                                <option value="1">1</option>
                                <option value="2">2</option>
                                <option value="3">3</option>
                                <option value="4">4</option>
                                <option value="5">5</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Čas (min)</label>
                            <input type="number" name="estimated_duration" id="edit_duration" class="form-input" min="1">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Kategorie</label>
                            <input type="text" name="category" id="edit_category" class="form-input">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Štítky</label>
                        <input type="text" name="tags" id="edit_tags" class="form-input">
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">emoji_emotions</span>
                            Ikona
                        </div>
                        <input type="hidden" name="icon_emoji" id="edit_icon_emoji" value="⚗️">
                        <input type="hidden" name="icon_type" id="edit_icon_type" value="emoji">
                        <div class="emoji-picker" id="editEmojiPicker">
                            <?php foreach ($emojiOptions as $em): ?>
                            <div class="emoji-option" data-emoji="<?php echo $em; ?>" onclick="selectEditEmoji('<?php echo $em; ?>')"><?php echo $em; ?></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-group" style="margin-top: 12px;">
                            <label class="form-label">SVG/URL</label>
                            <input type="text" name="icon_data" id="edit_icon_data" class="form-input">
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">check_circle</span>
                            Validace
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Typ</label>
                                <select name="validation_type" id="edit_validation_type" class="form-select">
                                    <option value="connections_only">Pouze spojení</option>
                                    <option value="exact_match">Plná shoda</option>
                                    <option value="component_check">Pouze komponenty</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Penalizace (s)</label>
                                <input type="number" name="time_penalty_interval" id="edit_time_penalty" class="form-input" min="0">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Max. bodů</label>
                                <input type="number" name="max_points" id="edit_max_points" class="form-input" min="1" max="10000" value="100">
                            </div>
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">science</span>
                            Referenční aparatura
                        </div>
                        <div class="form-group">
                            <label class="form-label">Z mých projektů <span class="field-info" title="Vyberte jednu z vašich uložených aparatur jako vzorové řešení. Data se načtou automaticky."><span class="material-symbols-rounded">info</span></span></label>
                            <div class="reference-layouts-stack" id="edit_reference_layouts"></div>
                            <div class="reference-help">První vybraná aparatura je primární (použije se pro akci „Vložit komponenty“).</div>
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">lightbulb</span>
                            Nápovědy
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nápověda 1</label>
                            <input type="text" name="hint_1" id="edit_hint_1" class="form-input" placeholder="První nápověda (nejlehčí)">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nápověda 2</label>
                            <input type="text" name="hint_2" id="edit_hint_2" class="form-input" placeholder="Druhá nápověda">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nápověda 3</label>
                            <input type="text" name="hint_3" id="edit_hint_3" class="form-input" placeholder="Třetí nápověda (nejdetailnější)">
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-section-title">
                            <span class="material-symbols-rounded">analytics</span>
                            Statistiky
                        </div>
                        <div class="form-row-3">
                            <div class="form-group">
                                <label class="form-label">Pokusů</label>
                                <input type="text" id="edit_total_attempts" class="form-input" disabled style="background:#f9fafb;">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Úspěšných</label>
                                <input type="text" id="edit_successful_attempts" class="form-input" disabled style="background:#f9fafb;">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Prům. čas</label>
                                <input type="text" id="edit_avg_time" class="form-input" disabled style="background:#f9fafb;">
                            </div>
                        </div>
                    </div>
                    
                     
                    <div class="form-section">
                        <div class="form-row" style="gap:16px;flex-wrap:wrap;">
                            <label class="form-checkbox" style="flex:1;min-width:160px;">
                                <input type="checkbox" name="is_challenge" id="edit_is_challenge">
                                <span><strong>Veřejná úloha</strong> — v náhodných úlohách</span>
                            </label>
                            <label class="form-checkbox" style="flex:0 0 auto;">
                                <input type="checkbox" name="is_active" id="edit_is_active">
                                <span>Aktivní</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-cancel" onclick="closeEditModal()">Zrušit</button>
                        <button type="submit" class="btn-submit">Uložit změny</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        const savedLayouts = <?php echo json_encode($savedLayouts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

        function normalizeReferenceLayoutIds(ids) {
            const availableIds = new Set((savedLayouts || []).map(layout => String(layout.id)));
            const normalized = [];
            for (const rawId of ids || []) {
                const id = String(rawId || '').trim();
                if (!id || !availableIds.has(id) || normalized.includes(id)) {
                    continue;
                }
                normalized.push(id);
            }
            return normalized;
        }

        function parseReferenceLayoutIdsFromTask(task) {
            const ids = [];

            if (task && task.reference_apparatus) {
                try {
                    const parsed = typeof task.reference_apparatus === 'string'
                        ? JSON.parse(task.reference_apparatus)
                        : task.reference_apparatus;

                    const variants = Array.isArray(parsed)
                        ? parsed
                        : (parsed && Array.isArray(parsed.reference_variants) ? parsed.reference_variants : [parsed]);

                    for (const variant of variants) {
                        if (!variant || typeof variant !== 'object') {
                            continue;
                        }
                        const layoutId = variant._layout_id || variant.layout_id;
                        if (layoutId) {
                            ids.push(String(layoutId));
                        }
                    }
                } catch (e) {
                     
                }
            }

            if (ids.length === 0 && task && task.reference_layout_id) {
                ids.push(String(task.reference_layout_id));
            }

            return normalizeReferenceLayoutIds(ids);
        }

        function createReferenceLayoutsController(containerId) {
            const container = document.getElementById(containerId);
            let selectedIds = [];

            function render() {
                if (!container) {
                    return;
                }

                container.innerHTML = '';

                const allLayouts = savedLayouts || [];
                const hasAvailable = selectedIds.length < allLayouts.length;
                const rowValues = [...selectedIds];

                if (hasAvailable) {
                    rowValues.push('');
                }

                 
                if (rowValues.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'reference-help';
                    empty.textContent = 'Nemáte dostupné uložené aparatury.';
                    container.appendChild(empty);
                    return;
                }

                rowValues.forEach((rowValue, index) => {
                    const row = document.createElement('div');
                    row.className = 'reference-layout-row';

                    const select = document.createElement('select');
                    select.name = 'reference_layout_ids[]';
                    select.className = 'form-select';

                    const placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = '-- Nevybráno --';
                    select.appendChild(placeholder);

                    allLayouts.forEach((layout) => {
                        const optionId = String(layout.id);
                        const isAlreadySelected = selectedIds.includes(optionId);
                        if (!isAlreadySelected || optionId === String(rowValue)) {
                            const option = document.createElement('option');
                            option.value = optionId;
                            option.textContent = layout.name;
                            select.appendChild(option);
                        }
                    });

                    select.value = String(rowValue || '');
                    select.addEventListener('change', () => {
                        const value = String(select.value || '').trim();
                        const next = selectedIds.filter((_, i) => i !== index);
                        if (value && !next.includes(value)) {
                            next.splice(index, 0, value);
                        }
                        selectedIds = normalizeReferenceLayoutIds(next);
                        render();
                    });

                    row.appendChild(select);

                    if (rowValue) {
                        const removeBtn = document.createElement('button');
                        removeBtn.type = 'button';
                        removeBtn.className = 'reference-remove-btn';
                        removeBtn.title = 'Odstranit tuto referenci';
                        removeBtn.innerHTML = '<span class="material-symbols-rounded" style="font-size:18px;">delete</span>';
                        removeBtn.addEventListener('click', () => {
                            selectedIds = selectedIds.filter((_, i) => i !== index);
                            render();
                        });
                        row.appendChild(removeBtn);
                    }

                    container.appendChild(row);
                });
            }

            return {
                setSelected(ids) {
                    selectedIds = normalizeReferenceLayoutIds(ids);
                    render();
                },
                getSelected() {
                    return [...selectedIds];
                },
                render
            };
        }

        const createReferenceLayouts = createReferenceLayoutsController('create_reference_layouts');
        const editReferenceLayouts = createReferenceLayoutsController('edit_reference_layouts');
        createReferenceLayouts.setSelected([]);
        editReferenceLayouts.setSelected([]);

        function openCreateModal() { document.getElementById('createModal').classList.add('active'); }
        function closeCreateModal() { document.getElementById('createModal').classList.remove('active'); }
        
        function selectCreateEmoji(emoji) {
            document.getElementById('create_icon_emoji').value = emoji;
            document.querySelectorAll('#createEmojiPicker .emoji-option').forEach(el => {
                el.classList.toggle('selected', el.dataset.emoji === emoji);
            });
        }
        
        function selectEditEmoji(emoji) {
            document.getElementById('edit_icon_emoji').value = emoji;
            document.querySelectorAll('#editEmojiPicker .emoji-option').forEach(el => {
                el.classList.toggle('selected', el.dataset.emoji === emoji);
            });
        }
        
        function openEditModal(task) {
            document.getElementById('edit_id').value = task.id;
            document.getElementById('edit_display_id').value = task.id;
            document.getElementById('edit_name').value = task.name || '';
            document.getElementById('edit_short_description').value = task.short_description || '';
            document.getElementById('edit_description').value = task.description || '';
            document.getElementById('edit_task_content').value = task.task_content || '';
            document.getElementById('edit_difficulty').value = task.default_difficulty || 2;
            document.getElementById('edit_duration').value = task.estimated_duration || 10;
            document.getElementById('edit_category').value = task.category || '';
            
            let tags = '';
            if (task.tags) {
                try {
                    const arr = typeof task.tags === 'string' ? JSON.parse(task.tags) : task.tags;
                    tags = Array.isArray(arr) ? arr.join(', ') : '';
                } catch(e) {}
            }
            document.getElementById('edit_tags').value = tags;
            
            const emoji = task.icon_emoji || '⚗️';
            document.getElementById('edit_icon_emoji').value = emoji;
            document.getElementById('edit_icon_type').value = task.icon_type || 'emoji';
            document.getElementById('edit_icon_data').value = task.icon_data || '';
            selectEditEmoji(emoji);
            
            document.getElementById('edit_validation_type').value = task.validation_type || 'connections_only';
            document.getElementById('edit_time_penalty').value = task.time_penalty_interval || 30;
            document.getElementById('edit_max_points').value = task.max_points || 100;
            
            editReferenceLayouts.setSelected(parseReferenceLayoutIdsFromTask(task));
            
            let hintsArr = [];
            if (task.hints) {
                try {
                    const arr = typeof task.hints === 'string' ? JSON.parse(task.hints) : task.hints;
                    hintsArr = Array.isArray(arr) ? arr : [];
                } catch(e) {}
            }
            document.getElementById('edit_hint_1').value = hintsArr[0] || '';
            document.getElementById('edit_hint_2').value = hintsArr[1] || '';
            document.getElementById('edit_hint_3').value = hintsArr[2] || '';
            
            document.getElementById('edit_total_attempts').value = task.total_attempts || 0;
            document.getElementById('edit_successful_attempts').value = task.successful_attempts || 0;
            document.getElementById('edit_avg_time').value = task.avg_completion_time || '-';
            
            document.getElementById('edit_is_active').checked = task.is_active == 1;
            document.getElementById('edit_is_challenge').checked = task.is_challenge == 1;
            
            document.getElementById('editModal').classList.add('active');
        }
        
        function closeEditModal() { document.getElementById('editModal').classList.remove('active'); }
        
         
        document.getElementById('editModal').addEventListener('click', e => { if (e.target === document.getElementById('editModal')) closeEditModal(); });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') {
                 
                closeEditModal();
                closeRatingsModal();
            }
        });
        
         

         
        function wysInsert(btn, tag) {
            const wrap = btn.closest('.wysiwyg-wrap');
            const ta = wrap.querySelector('textarea');
            ta.focus();
            const start = ta.selectionStart, end = ta.selectionEnd;
            const sel = ta.value.substring(start, end);
            let insert = '';
            if (tag === 'ul') {
                insert = sel ? '<ul>\n' + sel.split('\n').map(l => '  <li>' + l.trim() + '</li>').join('\n') + '\n</ul>' : '<ul>\n  <li></li>\n</ul>';
            } else if (tag === 'ol') {
                insert = sel ? '<ol>\n' + sel.split('\n').map(l => '  <li>' + l.trim() + '</li>').join('\n') + '\n</ol>' : '<ol>\n  <li></li>\n</ol>';
            } else if (tag === 'a') {
                const url = prompt('URL odkazu:', 'https://');
                if (!url) return;
                insert = '<a href="' + url + '">' + (sel || 'text odkazu') + '</a>';
            } else {
                insert = '<' + tag + '>' + (sel || '') + '</' + tag + '>';
            }
            ta.value = ta.value.substring(0, start) + insert + ta.value.substring(end);
            const newPos = start + insert.length;
            ta.setSelectionRange(newPos, newPos);
        }

        async function showRatingsModal(taskId, taskName) {
            const overlay = document.getElementById('ratingsModalOverlay');
            const titleEl = document.getElementById('ratingsModalTitle');
            const bodyEl = document.getElementById('ratingsModalBody');
            
            titleEl.textContent = 'Hodnocení: ' + taskName;
            bodyEl.innerHTML = '<div class="ratings-empty"><span class="material-symbols-rounded">hourglass_empty</span><p>Načítám...</p></div>';
            overlay.classList.add('active');
            
            try {
                const response = await fetch(`?action=get_ratings&task_id=${taskId}`);
                const data = await response.json();
                
                if (data.success && data.ratings && data.ratings.length > 0) {
                    bodyEl.innerHTML = data.ratings.map(r => {
                        const initials = (r.user_name || 'A').split(' ').map(n => n[0]).join('').toUpperCase().substring(0, 2);
                        const overallStars = generateStars(r.overall_rating || 0);
                        const bestTime = r.best_time ? formatTime(r.best_time) : '-';
                        const bestScore = r.best_score !== null ? r.best_score + ' b' : '-';
                        
                        return `
                            <div class="rating-item">
                                <div class="rating-item-header">
                                    <div class="rating-user">
                                        <div class="rating-user-avatar">${initials}</div>
                                        <div>
                                            <div class="rating-user-name">${escapeHtml(r.user_name || 'Anonymní')}</div>
                                            <div class="rating-user-date">${r.formatted_date || ''}</div>
                                        </div>
                                    </div>
                                    <div class="rating-stars">${overallStars}</div>
                                </div>
                                <div class="rating-details">
                                    <div class="rating-detail-item">
                                        <div class="rating-detail-label">Hodnocení</div>
                                        <div class="rating-detail-value">${r.overall_rating || '-'}/5</div>
                                    </div>
                                    <div class="rating-detail-item highlight-time">
                                        <div class="rating-detail-label">Nejlepší čas</div>
                                        <div class="rating-detail-value">${bestTime}</div>
                                    </div>
                                    <div class="rating-detail-item highlight-score">
                                        <div class="rating-detail-label">Nejlepší skóre</div>
                                        <div class="rating-detail-value">${bestScore}</div>
                                    </div>
                                </div>
                                ${r.comment ? `
                                    <div class="rating-comment">
                                        <div class="rating-comment-label">
                                            <span class="material-symbols-rounded" style="font-size:14px">comment</span>
                                            Komentář
                                        </div>
                                        ${escapeHtml(r.comment)}
                                    </div>
                                ` : ''}
                            </div>
                        `;
                    }).join('');
                } else {
                    bodyEl.innerHTML = '<div class="ratings-empty"><span class="material-symbols-rounded">star_border</span><p>Zatím žádná hodnocení</p></div>';
                }
            } catch (error) {
                bodyEl.innerHTML = '<div class="ratings-empty"><span class="material-symbols-rounded">error</span><p>Chyba při načítání</p></div>';
            }
        }
        
        function formatTime(seconds) {
            if (!seconds || seconds < 0) return '-';
            const mins = Math.floor(seconds / 60);
            const secs = seconds % 60;
            return mins + ':' + String(secs).padStart(2, '0');
        }
        
        function generateStars(rating) {
            let html = '';
            for (let i = 1; i <= 5; i++) {
                html += `<span class="material-symbols-rounded ${i <= rating ? 'filled' : ''}">star</span>`;
            }
            return html;
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function closeRatingsModal() {
            document.getElementById('ratingsModalOverlay').classList.remove('active');
        }
    </script>
    
     
    <div class="ratings-modal-overlay" id="ratingsModalOverlay" onclick="if(event.target === this) closeRatingsModal()">
        <div class="ratings-modal">
            <div class="ratings-modal-header">
                <h3 id="ratingsModalTitle">Hodnocení úlohy</h3>
                <button class="ratings-modal-close" onclick="closeRatingsModal()">
                    <span class="material-symbols-rounded">close</span>
                </button>
            </div>
            <div class="ratings-modal-body" id="ratingsModalBody">
                 
            </div>
        </div>
    </div>

<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('db-edit');
?>
</body>
</html>
