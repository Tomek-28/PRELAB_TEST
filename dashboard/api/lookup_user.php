<?php
session_start();
header('Content-Type: application/json');


if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Nepřihlášen']);
    exit;
}

$currentUserId = $_SESSION['user_id'];
$type = $_GET['type'] ?? '';
$value = trim($_GET['value'] ?? '');

if (empty($value)) {
    echo json_encode(['error' => 'empty']);
    exit;
}

try {
    require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
    
    if ($type === 'pairing') {
        
        $pairingId = strtoupper($value);
        if ($pairingId[0] !== '@') {
            $pairingId = '@' . $pairingId;
        }
        
        
        if (strpos($pairingId, '@G') === 0) {
            $stmt = $pdo->prepare("SELECT g.id, g.name, g.pairing_id, g.owner_user_id,
                                          (SELECT COUNT(*) FROM user_group_members WHERE group_id = g.id) as member_count
                                   FROM user_groups g 
                                   WHERE UPPER(g.pairing_id) = ?");
            $stmt->execute([$pairingId]);
            $group = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($group) {
                
                
                echo json_encode([
                    'success' => true,
                    'type' => 'group',
                    'id' => $group['id'],
                    'name' => $group['name'],
                    'role' => 'Skupina (' . $group['member_count'] . ' členů)',
                    'pairing_id' => $group['pairing_id'],
                    'member_count' => $group['member_count'],
                    'is_owner' => ($group['owner_user_id'] == $currentUserId)
                ]);
                exit;
            }
        }
        
        
        $stmt = $pdo->prepare("SELECT id, name, role, pairing_id FROM users WHERE UPPER(pairing_id) = ?");
        $stmt->execute([$pairingId]);
    } elseif ($type === 'id') {
        $stmt = $pdo->prepare("SELECT id, name, role, pairing_id FROM users WHERE id = ?");
        $stmt->execute([$value]);
    } elseif ($type === 'email') {
        $stmt = $pdo->prepare("SELECT id, name, role, pairing_id FROM users WHERE email = ?");
        $stmt->execute([$value]);
    } else {
        echo json_encode(['error' => 'Neplatný typ']);
        exit;
    }
    
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        if ($user['id'] == $currentUserId) {
            echo json_encode(['error' => 'Nemůžete sdílet sám se sebou']);
        } else {
            
            $roleNames = [
                'student' => 'Student',
                'teacher' => 'Učitel',
                'admin' => 'Administrátor'
            ];
            $roleName = $roleNames[$user['role']] ?? ucfirst($user['role']);
            
            echo json_encode([
                'success' => true,
                'id' => $user['id'],
                'name' => $user['name'],
                'role' => $roleName,
                'pairing_id' => $user['pairing_id']
            ]);
        }
    } else {
        echo json_encode(['error' => 'Uživatel nenalezen']);
    }
} catch (PDOException $e) {
    echo json_encode(['error' => 'Chyba databáze']);
}
