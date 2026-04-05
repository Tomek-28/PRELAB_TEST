<?php




header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once dirname(__DIR__, 3) . '/configDB_prelab.php';


if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Nepřihlášen']);
    exit;
}


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Neplatná metoda']);
    exit;
}


$input = json_decode(file_get_contents('php://input'), true);

$category = trim($input['category'] ?? 'other');
$description = trim($input['description'] ?? '');

if (empty($description)) {
    echo json_encode(['success' => false, 'error' => 'Popis je povinný']);
    exit;
}


$validCategories = ['bug', 'feature', 'ui', 'performance', 'data', 'other'];
if (!in_array($category, $validCategories)) {
    $category = 'other';
}

$userId = $_SESSION['user_id'];
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
$pageUrl = $_SERVER['HTTP_REFERER'] ?? '';

try {
    $stmt = $pdo->prepare("
        INSERT INTO troubleshooting_reports 
        (user_id, category, description, user_agent, ip_address, page_url, status, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, 'new', NOW())
    ");
    $stmt->execute([$userId, $category, $description, $userAgent, $ipAddress, $pageUrl]);
    
    $reportId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true, 
        'message' => 'Report byl úspěšně odeslán',
        'report_id' => $reportId
    ]);
} catch (PDOException $e) {
    
    echo json_encode([
        'success' => false, 
        'error' => 'Chyba při ukládání: ' . $e->getMessage()
    ]);
}
