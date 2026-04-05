<?php

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Uživatel není přihlášen']);
    exit;
}

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            if (!empty($_GET['id'])) {
                $stmt = $pdo->prepare("SELECT * FROM saved_apparatus WHERE id = ? AND user_id = ?");
                $stmt->execute([$_GET['id'], $userId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($row) {
                    $row['apparatus_data'] = json_decode($row['apparatus_data'], true);
                    echo json_encode(['success' => true, 'apparatus' => $row]);
                } else {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Aparatura nenalezena']);
                }
            } else {
                $stmt = $pdo->prepare("SELECT id, name, description, created_at, updated_at FROM saved_apparatus WHERE user_id = ? ORDER BY updated_at DESC, created_at DESC");
                $stmt->execute([$userId]);
                echo json_encode(['success' => true, 'apparatuses' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            }
            break;

        case 'POST':
            $payload = json_decode(file_get_contents('php://input'), true);
            
            if (empty($payload['name']) || empty($payload['apparatus_data'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Vyžadováno: name a apparatus_data']);
                exit;
            }
            
            $stmt = $pdo->prepare("INSERT INTO saved_apparatus (user_id, name, description, apparatus_data) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $userId,
                trim($payload['name']),
                $payload['description'] ?? null,
                json_encode($payload['apparatus_data'], JSON_UNESCAPED_UNICODE)
            ]);
            
            echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId()]);
            break;

        case 'PUT':
            $payload = json_decode(file_get_contents('php://input'), true);
            
            if (empty($payload['id']) || empty($payload['apparatus_data'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Vyžadováno: id a apparatus_data']);
                exit;
            }
            
            $id = (int)$payload['id'];
            
            $check = $pdo->prepare("SELECT id FROM saved_apparatus WHERE id = ? AND user_id = ?");
            $check->execute([$id, $userId]);
            
            if (!$check->fetch()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Nemáte oprávnění']);
                exit;
            }
            
            $stmt = $pdo->prepare("UPDATE saved_apparatus SET apparatus_data = ?, updated_at = NOW() WHERE id = ? AND user_id = ?");
            $stmt->execute([
                json_encode($payload['apparatus_data'], JSON_UNESCAPED_UNICODE),
                $id,
                $userId
            ]);
            
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Metoda není podporována']);
            break;
    }
} catch (Throwable $e) {
    error_log('Apparatus API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Serverová chyba']);
}
?>
