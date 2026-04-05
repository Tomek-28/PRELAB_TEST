<?php
session_start();
header('Content-Type: application/json');


if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Nepřihlášen']);
    exit;
}

$currentUserId = $_SESSION['user_id'];
$layoutId = (int)($_GET['layout_id'] ?? 0);

if ($layoutId <= 0) {
    echo json_encode(['error' => 'Neplatné ID layoutu']);
    exit;
}

try {
    require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
    
    
    $checkStmt = $pdo->prepare("SELECT id FROM saved_layouts WHERE id = ? AND user_id = ?");
    $checkStmt->execute([$layoutId, $currentUserId]);
    if (!$checkStmt->fetch()) {
        echo json_encode(['error' => 'Layout nenalezen nebo nemáte oprávnění']);
        exit;
    }
    
    
    $stmt = $pdo->prepare("
        SELECT ls.id as share_id, u.name, u.pairing_id, u.role
        FROM layout_shares ls
        JOIN users u ON ls.shared_with_user_id = u.id
        WHERE ls.layout_id = ? AND ls.owner_user_id = ?
        ORDER BY ls.created_at DESC
    ");
    $stmt->execute([$layoutId, $currentUserId]);
    $shares = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    
    $roleNames = [
        'student' => 'Student',
        'teacher' => 'Učitel',
        'admin' => 'Administrátor'
    ];
    
    foreach ($shares as &$share) {
        $share['role'] = $roleNames[$share['role']] ?? ucfirst($share['role']);
    }
    
    echo json_encode([
        'success' => true,
        'shares' => $shares
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['error' => 'Chyba databáze', 'shares' => []]);
}
