<?php





header('Content-Type: application/json; charset=utf-8');


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$now = time();
$_SESSION['pw_reset_attempts'] = $_SESSION['pw_reset_attempts'] ?? [];


$_SESSION['pw_reset_attempts'] = array_filter(
    $_SESSION['pw_reset_attempts'],
    fn($t) => ($now - $t) < 300
);

if (count($_SESSION['pw_reset_attempts']) >= 5) {
    http_response_code(429);
    echo json_encode(['error' => 'Příliš mnoho pokusů. Zkuste to za 5 minut.', 'found' => false]);
    exit;
}

$_SESSION['pw_reset_attempts'][] = $now;


$input = json_decode(file_get_contents('php://input'), true);
$email = filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL);

if (!$email) {
    echo json_encode(['found' => false, 'error' => 'Neplatný e-mail']);
    exit;
}

try {
    require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
    
    $stmt = $pdo->prepare("SELECT id, pairing_id, email, name FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user) {
        
        try {
            $reportStmt = $pdo->prepare("
                INSERT INTO troubleshooting_reports (user_id, category, description, status, created_at)
                VALUES (?, 'other', ?, 'new', NOW())
            ");
            $description = "Žádost o reset hesla\n"
                . "Jméno: " . ($user['name'] ?? 'N/A') . "\n"
                . "E-mail: " . $user['email'] . "\n"
                . "User ID: " . $user['id'] . "\n"
                . "Pairing ID: " . ($user['pairing_id'] ?? 'N/A');
            $reportStmt->execute([$user['id'], $description]);
        } catch (PDOException $e) {
            
            error_log("Password reset report insert error: " . $e->getMessage());
        }
        
        echo json_encode([
            'found' => true,
            'email' => $user['email']
        ]);
    } else {
        echo json_encode(['found' => false]);
    }
} catch (PDOException $e) {
    error_log("Password reset email check error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['found' => false, 'error' => 'Chyba databáze']);
}
