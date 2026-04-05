<?php
session_start();


$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
header("Access-Control-Allow-Origin: $origin");
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}


require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$method = $_SERVER['REQUEST_METHOD'];


$currentUserId = $_SESSION['user_id'] ?? null;
$currentUserName = $_SESSION['user_name'] ?? 'anonymous';


error_log("[SaveLayout] user_id: $currentUserId, user_name: $currentUserName, method: $method");

try {
    switch ($method) {
        case 'GET':
            handleGet($pdo, $currentUserId);
            break;
            
        case 'POST':
            handlePost($pdo, $currentUserId, $currentUserName);
            break;
            
        case 'PUT':
            handlePut($pdo, $currentUserId);
            break;
            
        case 'DELETE':
            handleDelete($pdo, $currentUserId);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Metoda není podporována']);
    }
} catch (PDOException $e) {
    error_log("Database error in save-layout.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Chyba databáze: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log("Error in save-layout.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}






function handleGet($pdo, $currentUserId) {
    if (!empty($_GET['id'])) {
        
        $id = (int)$_GET['id'];
        
        
        $stmt = $pdo->prepare("
            SELECT id, name, description, user_id, author_name, 
                   created_at, updated_at, layout_data, connection_graph 
            FROM saved_layouts 
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$id, $currentUserId]);
        $layout = $stmt->fetch();
        
        
        if (!$layout) {
            try {
                $sharedStmt = $pdo->prepare("
                    SELECT sl.id, sl.name, sl.description, sl.user_id, sl.author_name,
                           sl.created_at, sl.updated_at, sl.layout_data, sl.connection_graph
                    FROM saved_layouts sl
                    JOIN layout_shares ls ON ls.layout_id = sl.id
                    WHERE sl.id = ? AND ls.shared_with_user_id = ?
                ");
                $sharedStmt->execute([$id, $currentUserId]);
                $layout = $sharedStmt->fetch();
            } catch (PDOException $e) {
                
                $layout = null;
            }
        }
        
        
        if (!$layout && !empty($_SESSION['shared_layout_access'][$id])) {
            $sessionStmt = $pdo->prepare("
                SELECT id, name, description, user_id, author_name,
                       created_at, updated_at, layout_data, connection_graph
                FROM saved_layouts WHERE id = ?
            ");
            $sessionStmt->execute([$id]);
            $layout = $sessionStmt->fetch();
        }
        
        if ($layout) {
            
            $layout['layout_data'] = json_decode($layout['layout_data'], true);
            
            if (!empty($layout['connection_graph'])) {
                $layout['connection_graph'] = json_decode($layout['connection_graph'], true);
            } else {
                $layout['connection_graph'] = null;
            }
            echo json_encode(['success' => true, 'layout' => $layout]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Layout nenalezen nebo nemáte oprávnění']);
        }
    } else {
        
        $stmt = $pdo->prepare("
            SELECT id, name, description, author_name, created_at, updated_at 
            FROM saved_layouts 
            WHERE user_id = ?
            ORDER BY updated_at DESC
        ");
        $stmt->execute([$currentUserId]);
        $layouts = $stmt->fetchAll();
        
        echo json_encode(['success' => true, 'layouts' => $layouts]);
    }
}




function handlePost($pdo, $currentUserId, $currentUserName) {
    $payload = json_decode(file_get_contents('php://input'), true);
    
    if (empty($payload['name']) || empty($payload['layout_data'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Vyžadováno: name a layout_data']);
        return;
    }
    
    
    $userId = $currentUserId;
    $authorName = $currentUserName;
    
    
    if (!$userId) {
        $userId = $payload['user_id'] ?? 0;
        $authorName = $payload['user_name'] ?? 'anonymous';
    }
    
    
    $connectionGraph = null;
    if (!empty($payload['connection_graph'])) {
        $connectionGraph = json_encode($payload['connection_graph'], JSON_UNESCAPED_UNICODE);
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO saved_layouts (name, description, user_id, author_name, layout_data, connection_graph)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        trim($payload['name']),
        $payload['description'] ?? '',
        $userId,
        $authorName,
        json_encode($payload['layout_data'], JSON_UNESCAPED_UNICODE),
        $connectionGraph
    ]);
    
    $newId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true, 
        'id' => $newId, 
        'message' => 'Layout uložen'
    ]);
}




function handlePut($pdo, $currentUserId) {
    $payload = json_decode(file_get_contents('php://input'), true);
    
    if (empty($payload['id'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Vyžadováno: id']);
        return;
    }
    
    $id = (int)$payload['id'];
    
    
    $stmt = $pdo->prepare("SELECT id FROM saved_layouts WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $currentUserId]);
    
    if (!$stmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Layout nenalezen nebo nemáte oprávnění']);
        return;
    }
    
    
    $updates = [];
    $params = [];
    
    if (!empty($payload['name'])) {
        $updates[] = "name = ?";
        $params[] = trim($payload['name']);
    }
    
    if (isset($payload['description'])) {
        $updates[] = "description = ?";
        $params[] = $payload['description'];
    }
    
    if (!empty($payload['layout_data'])) {
        $updates[] = "layout_data = ?";
        $params[] = json_encode($payload['layout_data'], JSON_UNESCAPED_UNICODE);
    }
    
    
    if (isset($payload['connection_graph'])) {
        $updates[] = "connection_graph = ?";
        $params[] = !empty($payload['connection_graph']) 
            ? json_encode($payload['connection_graph'], JSON_UNESCAPED_UNICODE) 
            : null;
    }
    
    if (empty($updates)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Žádná data k aktualizaci']);
        return;
    }
    
    $params[] = $id;
    $params[] = $currentUserId;
    
    $sql = "UPDATE saved_layouts SET " . implode(", ", $updates) . " WHERE id = ? AND user_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    echo json_encode(['success' => true, 'message' => 'Layout aktualizován']);
}




function handleDelete($pdo, $currentUserId) {
    $payload = json_decode(file_get_contents('php://input'), true);
    
    if (empty($payload['id'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Vyžadováno: id']);
        return;
    }
    
    $id = (int)$payload['id'];
    
    $stmt = $pdo->prepare("DELETE FROM saved_layouts WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $currentUserId]);
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Layout smazán']);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Layout nenalezen nebo nemáte oprávnění']);
    }
}
?>
