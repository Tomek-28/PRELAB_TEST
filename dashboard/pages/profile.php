<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$updateSuccess = '';
$updateError = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_friend'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $updateError = 'Neplatný požadavek.';
    } else {
        $userId = $_SESSION['user_id'];
        $friendId = (int)$_POST['friend_id'];
        
        try {
            $pdo->beginTransaction();
            
            
            $deleteStmt1 = $pdo->prepare("DELETE FROM friends WHERE user_id = ? AND friend_user_id = ?");
            $deleteStmt1->execute([$userId, $friendId]);
            
            $deleteStmt2 = $pdo->prepare("DELETE FROM friends WHERE user_id = ? AND friend_user_id = ?");
            $deleteStmt2->execute([$friendId, $userId]);
            
            $pdo->commit();
            
            $updateSuccess = 'Přítel byl úspěšně odebrán z vašeho seznamu.';
            logActivity('friend_removed', 'Removed friend ID: ' . $friendId);
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Remove friend error: " . $e->getMessage());
            $updateError = 'Chyba při odebírání přítele.';
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_friend'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $updateError = 'Neplatný požadavek.';
    } else {
        $userId = $_SESSION['user_id'];
        $pairingCode = strtoupper(trim($_POST['pairing_code']));
        
        try {
            
            $stmt = $pdo->prepare("SELECT id, name FROM users WHERE UPPER(pairing_id) = ? AND id != ?");
            $stmt->execute([$pairingCode, $userId]);
            $targetUser = $stmt->fetch();
            
            if (!$targetUser) {
                $updateError = 'Uživatel s tímto párovacím ID nebyl nalezen.';
            } else {
                
                $checkFriendStmt = $pdo->prepare("
                    SELECT id FROM friends 
                    WHERE (user_id = ? AND friend_user_id = ?) 
                       OR (user_id = ? AND friend_user_id = ?)
                ");
                $checkFriendStmt->execute([$userId, $targetUser['id'], $targetUser['id'], $userId]);
                
                if ($checkFriendStmt->fetch()) {
                    $updateError = 'Již jste přáteli s tímto uživatelem.';
                } else {
                    
                    $checkRequestStmt = $pdo->prepare("
                        SELECT id, status, sender_id, receiver_id FROM friend_requests 
                        WHERE ((sender_id = ? AND receiver_id = ?) 
                           OR (sender_id = ? AND receiver_id = ?))
                        AND status = 'pending'
                    ");
                    $checkRequestStmt->execute([$userId, $targetUser['id'], $targetUser['id'], $userId]);
                    $existingRequest = $checkRequestStmt->fetch();
                    
                    if ($existingRequest) {
                        $updateError = 'Žádost o přátelství již existuje.';
                    } else {
                        
                        $insertStmt = $pdo->prepare("
                            INSERT INTO friend_requests (sender_id, receiver_id, status) 
                            VALUES (?, ?, 'pending')
                        ");
                        $insertStmt->execute([$userId, $targetUser['id']]);
                        $updateSuccess = 'Žádost o přátelství byla odeslána uživateli ' . htmlspecialchars($targetUser['name']) . '!';
                        logActivity('friend_request_sent', 'Sent friend request to user ID: ' . $targetUser['id']);
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("Add friend error: " . $e->getMessage());
            $updateError = 'Chyba při přidávání přítele: ' . $e->getMessage();
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['handle_request'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $updateError = 'Neplatný požadavek.';
    } else {
        $userId = $_SESSION['user_id'];
        $requestId = (int)$_POST['request_id'];
        $action = $_POST['action'];
        
        try {
            $pdo->beginTransaction();
            
            
            $stmt = $pdo->prepare("
                SELECT sender_id, receiver_id FROM friend_requests 
                WHERE id = ? AND receiver_id = ? AND status = 'pending'
            ");
            $stmt->execute([$requestId, $userId]);
            $request = $stmt->fetch();
            
            if (!$request) {
                $updateError = 'Žádost nebyla nalezena.';
            } else {
                if ($action === 'accept') {
                    
                    $insertFriend1 = $pdo->prepare("INSERT INTO friends (user_id, friend_user_id) VALUES (?, ?)");
                    $insertFriend1->execute([$userId, $request['sender_id']]);
                    
                    $insertFriend2 = $pdo->prepare("INSERT INTO friends (user_id, friend_user_id) VALUES (?, ?)");
                    $insertFriend2->execute([$request['sender_id'], $userId]);
                    
                    
                    $updateStmt = $pdo->prepare("UPDATE friend_requests SET status = 'accepted' WHERE id = ?");
                    $updateStmt->execute([$requestId]);
                    
                    $updateSuccess = 'Žádost o přátelství byla přijata!';
                    logActivity('friend_request_accepted', 'Accepted friend request ID: ' . $requestId);
                } else {
                    
                    $updateStmt = $pdo->prepare("UPDATE friend_requests SET status = 'rejected' WHERE id = ?");
                    $updateStmt->execute([$requestId]);
                    
                    $updateSuccess = 'Žádost o přátelství byla odmítnuta.';
                    logActivity('friend_request_rejected', 'Rejected friend request ID: ' . $requestId);
                }
                
                $pdo->commit();
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Handle request error: " . $e->getMessage());
            $updateError = 'Chyba při zpracování žádosti.';
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $updateError = 'Neplatný požadavek. Obnovte stránku.';
    } else {
        $userId = $_SESSION['user_id'];
        $bio = trim($_POST['bio']);
        $phone = trim($_POST['phone']);
        $hideNameInLeague = isset($_POST['hide_name_in_league']) ? 1 : 0;
        
        
        if (strlen($bio) > 2000) {
            $updateError = 'Popis profilu může mít maximálně 2000 znaků.';
        } elseif (!empty($phone) && !preg_match('/^[+]?[0-9\s\-()]{9,20}$/', $phone)) {
            $updateError = 'Neplatné telefonní číslo.';
        } else {
            try {
            $stmt = $pdo->prepare("UPDATE users SET bio = ?, phone = ?, hide_name_in_league = ? WHERE id = ?");
            $stmt->execute([$bio, $phone, $hideNameInLeague, $userId]);
                $updateSuccess = 'Profil byl úspěšně uložen!';
                logActivity('profile_update', 'User updated profile information');
            } catch (PDOException $e) {
                error_log("Profile update error: " . $e->getMessage());
                $updateError = 'Chyba při ukládání profilu.';
            }
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_tutorials_setting'])) {
    
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        exit;
    }
    $tutDisabled = intval($_POST['tutorials_disabled'] ?? 0) ? 1 : 0;
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN tutorials_disabled TINYINT(1) NOT NULL DEFAULT 0");
    } catch (PDOException $e) {   }
    try {
        $stmt = $pdo->prepare("UPDATE users SET tutorials_disabled = ? WHERE id = ?");
        $stmt->execute([$tutDisabled, $_SESSION['user_id']]);
    } catch (PDOException $e) {
        error_log("Tutorial setting save error: " . $e->getMessage());
    }
    echo 'OK';
    exit;
}


try {
    $pdo->exec("ALTER TABLE users ADD COLUMN tutorials_disabled TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Tutorials globally disabled'");
} catch (PDOException $e) {
    
}


try {
  $pdo->exec("ALTER TABLE users ADD COLUMN hide_name_in_league TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'If 1, user name is hidden in league' AFTER tutorials_disabled");
} catch (PDOException $e) {
  
}


$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare("
    SELECT id, name, email, role, bio, phone, pairing_id, total_usage_time, 
       profile_photo, created_at, tutorials_disabled, hide_name_in_league
    FROM users WHERE id = ? LIMIT 1
");
$stmt->execute([$userId]);
$userData = $stmt->fetch();

if (!$userData) {
    header('Location: ./sign-in.php');
    exit;
}


if (empty($userData['pairing_id'])) {
    $pairingId = '@' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 6));
    $updateStmt = $pdo->prepare("UPDATE users SET pairing_id = ? WHERE id = ?");
    $updateStmt->execute([$pairingId, $userId]);
    $userData['pairing_id'] = $pairingId;
}

$userName = htmlspecialchars($userData['name'], ENT_QUOTES, 'UTF-8');
$userEmail = htmlspecialchars($userData['email'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($userData['role'], ENT_QUOTES, 'UTF-8');
$userBio = $userData['bio'] ?? '';
$userPhone = htmlspecialchars($userData['phone'] ?? '', ENT_QUOTES, 'UTF-8');
$userPairingId = htmlspecialchars($userData['pairing_id'], ENT_QUOTES, 'UTF-8');
$userCreatedAt = date('d.m.Y', strtotime($userData['created_at']));
$userTutorialsDisabled = intval($userData['tutorials_disabled'] ?? 0);
$userHideNameInLeague = intval($userData['hide_name_in_league'] ?? 1);


$profilePhoto = ($userRole === 'student') ? 'profil-obecny.jpg' : 'profil-obecny2.jpg';


$backgroundPhoto = ($userRole === 'student') ? 'pozadi-profil.jpg' : 'pozadi-profil2.jpg';


$totalSeconds = $userData['total_usage_time'] ?? 0;
$hours = floor($totalSeconds / 3600);
$minutes = floor(($totalSeconds % 3600) / 60);
$usageTimeFormatted = sprintf('%d hodin, %d minut', $hours, $minutes);


$roleCzech = [
    'admin' => 'Administrátor',
    'teacher' => 'Učitel',
    'Učitel' => 'Učitel',
    'student' => 'Student'
];
$userRoleCzech = $roleCzech[$userRole] ?? ucfirst($userRole);


$friendsStmt = $pdo->prepare("
    SELECT u.id, u.name, u.email, u.role, u.pairing_id 
    FROM friends f
    JOIN users u ON (f.friend_user_id = u.id)
    WHERE f.user_id = ?
    ORDER BY u.name ASC
");
$friendsStmt->execute([$userId]);
$friends = $friendsStmt->fetchAll();
$friendsCount = count($friends);


$requestsStmt = $pdo->prepare("
    SELECT fr.id, u.id as user_id, u.name, u.email, u.role, u.pairing_id, fr.created_at
    FROM friend_requests fr
    JOIN users u ON (fr.sender_id = u.id)
    WHERE fr.receiver_id = ? AND fr.status = 'pending'
    ORDER BY fr.created_at DESC
");
$requestsStmt->execute([$userId]);
$friendRequests = $requestsStmt->fetchAll();


$projectsStmt = $pdo->prepare("
    SELECT id, name, description, created_at, updated_at
    FROM saved_layouts
    WHERE user_id = ?
    ORDER BY updated_at DESC
    LIMIT 5
");
$projectsStmt->execute([$userId]);
$recentProjects = $projectsStmt->fetchAll();


$totalProjectsStmt = $pdo->prepare("SELECT COUNT(*) FROM saved_layouts WHERE user_id = ?");
$totalProjectsStmt->execute([$userId]);
$totalProjects = $totalProjectsStmt->fetchColumn();

$csrfToken = generateCsrfToken();
logActivity('profile_view', 'User viewed profile page');
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <link rel="icon" type="image/png" href="../../logo.png">
  <title>Profil – PRELAB Dashboard</title>
  <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900">
  <link href="../assets/css/nucleo-icons.css" rel="stylesheet">
  <link href="../assets/css/nucleo-svg.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
  <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet">
  
  <style>
    * { font-family: 'Inter', sans-serif; }
    
    body {
      background: #f5f7fa;
      margin: 0;
      padding: 0;
    }
    
    .main-content {
      margin-left: 250px;
      min-height: 100vh;
    }
    
     
    .profile-header {
      height: 200px;
      background-image: url('img/<?php echo $backgroundPhoto; ?>');
      background-size: cover;
      background-position: center;
      position: relative;
      border-radius: 0 0 24px 24px;
      margin: 0 16px;
    }
    
    .profile-header-overlay {
      position: absolute;
      inset: 0;
      background: linear-gradient(180deg, rgba(0,0,0,0.1) 0%, rgba(0,0,0,0.4) 100%);
      border-radius: 0 0 24px 24px;
    }
    
     
    .profile-content {
      padding: 0 32px 32px;
      margin-top: 24px;
      position: relative;
      z-index: 10;
    }
    
     
    .profile-card {
      background: white;
      border-radius: 20px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      overflow: hidden;
    }
    
    .profile-card-header {
      display: flex;
      align-items: center;
      gap: 24px;
      padding: 24px 32px;
      border-bottom: 1px solid #f0f0f0;
    }
    
    .profile-avatar {
      width: 100px;
      height: 100px;
      border-radius: 16px;
      border: 3px solid #f0f0f0;
      box-shadow: 0 4px 12px rgba(0,0,0,0.1);
      object-fit: cover;
      object-position: center top;
      background: linear-gradient(135deg, #f0f4f8 0%, #d9e2ec 100%);
      flex-shrink: 0;
    }
    
    .profile-info {
      flex: 1;
      padding-bottom: 8px;
    }
    
    .profile-name {
      font-size: 28px;
      font-weight: 700;
      color: #1a1a1a;
      margin: 0 0 8px;
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .role-badge {
      padding: 6px 14px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .role-badge.student {
      background: linear-gradient(135deg, #1a73e8 0%, #004db3 100%);
      color: white;
    }
    
    .role-badge.teacher {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      color: white;
    }
    
    .profile-pairing {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 14px;
      color: #666;
    }
    
    .pairing-code {
      font-family: 'Courier New', monospace;
      font-weight: 700;
      font-size: 16px;
      letter-spacing: 0.5px;
    }
    
    .pairing-code.student { color: #1a73e8; }
    .pairing-code.teacher { color: #764ba2; }
    
    .profile-actions {
      display: flex;
      gap: 12px;
      padding-bottom: 8px;
    }
    
    .btn-save {
      background: #1a1a1a;
      color: white;
      border: none;
      padding: 12px 24px;
      border-radius: 12px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    
    .btn-save:hover {
      background: #000;
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(0,0,0,0.2);
    }
    
     
    .profile-body {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 24px;
      padding: 24px 32px;
    }
    
    .profile-section {
      background: #fafafa;
      border-radius: 16px;
      padding: 24px;
      min-height: 250px;
    }
    
    .section-title {
      font-size: 16px;
      font-weight: 700;
      color: #1a1a1a;
      margin: 0 0 16px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .section-title i {
      color: #1a73e8;
    }
    
     
    .info-list {
      list-style: none;
      padding: 0;
      margin: 0;
    }
    
    .info-list li {
      padding: 12px 0;
      border-bottom: 1px solid #eee;
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 14px;
    }
    
    .info-list li:last-child {
      border-bottom: none;
    }
    
    .info-label {
      color: #666;
      font-weight: 500;
    }
    
    .info-value {
      color: #1a1a1a;
      font-weight: 600;
    }
    
     
    .bio-section {
      display: flex;
      flex-direction: column;
      min-height: 320px;
    }
    
    .bio-textarea {
      width: 100%;
      min-height: 190px;
      flex: 1;
      padding: 16px;
      border: 2px solid #e5e7eb;
      border-radius: 12px;
      font-family: 'Inter', sans-serif;
      font-size: 14px;
      line-height: 1.6;
      resize: vertical;
      transition: all 0.2s;
      background: white;
    }
    
    .bio-textarea:focus {
      outline: none;
      border-color: #1a73e8;
      box-shadow: 0 0 0 3px rgba(26,115,232,0.1);
    }
    
    .char-counter {
      text-align: right;
      font-size: 12px;
      color: #888;
      margin-top: 8px;
    }
    
    .char-counter.warning { color: #ef4444; font-weight: 600; }

    .settings-note {
      font-size: 12px;
      color: #94a3b8;
      margin-top: 12px;
      padding: 0;
      text-align: left;
    }
    
     
    .tables-section {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 24px;
      padding: 0 32px 32px;
    }
    
    .data-card {
      background: white;
      border-radius: 20px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      overflow: hidden;
    }
    
    .data-card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 20px 24px;
      border-bottom: 1px solid #f0f0f0;
    }
    
    .data-card-title {
      font-size: 16px;
      font-weight: 700;
      color: #1a1a1a;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .data-card-title i {
      color: #1a73e8;
    }
    
    .data-card-count {
      font-size: 13px;
      color: #888;
      font-weight: 500;
    }
    
    .data-card-actions {
      display: flex;
      gap: 8px;
    }
    
    .btn-small {
      padding: 8px 16px;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      border: none;
      text-decoration: none;
    }
    
    .btn-primary {
      background: #1a1a1a;
      color: white;
    }
    
    .btn-primary:hover {
      background: #000;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    }
    
    .btn-secondary {
      background: #f5f5f5;
      color: #333;
      border: 1px solid #e0e0e0;
    }
    
    .btn-secondary:hover {
      background: #eee;
      color: #333;
    }
    
    .badge-count {
      background: #6366f1;
      color: white;
      padding: 2px 8px;
      border-radius: 10px;
      font-size: 11px;
      font-weight: 700;
    }
    
     
    .table-wrapper {
      max-height: 320px;
      overflow-y: auto;
    }
    
    .table-wrapper::-webkit-scrollbar {
      width: 6px;
    }
    
    .table-wrapper::-webkit-scrollbar-track {
      background: #f5f5f5;
    }
    
    .table-wrapper::-webkit-scrollbar-thumb {
      background: #ddd;
      border-radius: 3px;
    }
    
    .table-wrapper::-webkit-scrollbar-thumb:hover {
      background: #ccc;
    }
    
     
    .data-table {
      width: 100%;
      border-collapse: collapse;
    }
    
    .data-table th {
      padding: 12px 24px;
      text-align: left;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #888;
      background: #fafafa;
      position: sticky;
      top: 0;
      z-index: 1;
    }
    
    .data-table td {
      padding: 14px 24px;
      border-bottom: 1px solid #f5f5f5;
      font-size: 14px;
    }
    
    .data-table tr:last-child td {
      border-bottom: none;
    }
    
    .data-table tr:hover {
      background: #fafafa;
    }
    
    .user-cell {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    
    .user-name {
      font-weight: 600;
      color: #1a1a1a;
    }
    
    .user-email {
      font-size: 12px;
      color: #888;
    }
    
    .pairing-id-small {
      font-family: 'Courier New', monospace;
      font-weight: 700;
      font-size: 13px;
    }
    
    .pairing-id-small.student { color: #1a73e8; }
    .pairing-id-small.teacher { color: #764ba2; }
    
    .action-link {
      color: #94a3b8;
      font-weight: 500;
      font-size: 12px;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 10px;
      border-radius: 8px;
      background: rgba(0,0,0,0.03);
    }
    
    .action-link:hover {
      color: #ef4444;
      background: rgba(239,68,68,0.08);
    }
    
    .project-cell {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    
    .project-name {
      font-weight: 600;
      color: #1a1a1a;
    }
    
    .project-desc {
      font-size: 12px;
      color: #888;
      max-width: 200px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .project-date {
      font-size: 13px;
      color: #666;
    }
    
    .btn-open {
      padding: 6px 12px;
      background: #f0f7ff;
      color: #1a73e8;
      border: none;
      border-radius: 6px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }
    
    .btn-open:hover {
      background: #1a73e8;
      color: white;
    }
    
     
    .empty-state {
      padding: 40px 24px;
      text-align: center;
      color: #888;
    }
    
    .empty-state i {
      font-size: 40px;
      color: #ddd;
      margin-bottom: 12px;
      display: block;
    }
    
    .empty-state p {
      margin: 0;
      font-size: 14px;
    }
    
     
    .alert {
      padding: 16px 24px;
      border-radius: 12px;
      margin: 0 0 24px;
      display: flex;
      align-items: center;
      gap: 12px;
      font-size: 14px;
      font-weight: 500;
    }
    
    .alert-success {
      background: #d1fae5;
      color: #059669;
    }
    
    .alert-error {
      background: #fee2e2;
      color: #dc2626;
    }
    
    .alert-close {
      margin-left: auto;
      background: none;
      border: none;
      font-size: 18px;
      cursor: pointer;
      opacity: 0.6;
      transition: opacity 0.2s;
    }
    
    .alert-close:hover {
      opacity: 1;
    }
    
     
    .modal-overlay {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.6);
      backdrop-filter: blur(5px);
      z-index: 9999;
      align-items: center;
      justify-content: center;
    }
    
    .modal-overlay.active {
      display: flex;
    }
    
    .modal-content {
      background: white;
      border-radius: 20px;
      padding: 32px;
      max-width: 450px;
      width: 90%;
      box-shadow: 0 20px 40px rgba(0,0,0,0.3);
      animation: modalSlide 0.3s ease;
    }
    
    @keyframes modalSlide {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .modal-header {
      display: flex;
      align-items: center;
      gap: 16px;
      margin-bottom: 24px;
    }
    
    .modal-icon {
      width: 48px;
      height: 48px;
      background: linear-gradient(135deg, #1a73e8, #004db3);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 20px;
    }
    
    .modal-title {
      font-size: 20px;
      font-weight: 700;
      color: #1a1a1a;
      margin: 0;
    }
    
    .modal-close {
      position: absolute;
      top: 16px;
      right: 16px;
      background: #f5f5f5;
      border: none;
      width: 32px;
      height: 32px;
      border-radius: 8px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s;
    }
    
    .modal-close:hover {
      background: #eee;
    }
    
    .modal-input-group {
      margin-bottom: 20px;
    }
    
    .modal-label {
      display: block;
      font-size: 14px;
      font-weight: 600;
      color: #333;
      margin-bottom: 8px;
    }
    
    .modal-input {
      width: 100%;
      padding: 14px 16px;
      border: 2px solid #e5e7eb;
      border-radius: 12px;
      font-size: 16px;
      font-family: 'Inter', monospace;
      text-transform: uppercase;
      background: #fafafa;
      transition: all 0.2s;
    }
    
    .modal-input:focus {
      outline: none;
      border-color: #1a73e8;
      background: white;
    }
    
    .modal-hint {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-top: 10px;
      padding: 12px;
      background: #f5f7fa;
      border-radius: 8px;
      font-size: 13px;
      color: #666;
    }
    
    .modal-hint i {
      color: #1a73e8;
    }
    
    .modal-actions {
      display: flex;
      gap: 12px;
      margin-top: 24px;
    }
    
    .modal-btn {
      flex: 1;
      padding: 14px 24px;
      border: none;
      border-radius: 12px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }
    
    .modal-btn-cancel {
      background: #f5f5f5;
      color: #666;
    }
    
    .modal-btn-cancel:hover {
      background: #eee;
    }
    
    .modal-btn-submit {
      background: linear-gradient(135deg, #1a73e8, #004db3);
      color: white;
    }
    
    .modal-btn-submit:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(26,115,232,0.3);
    }
    
     
    .confirm-icon {
      width: 60px;
      height: 60px;
      background: linear-gradient(135deg, #f59e0b, #dc2626);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 20px;
      color: white;
      font-size: 28px;
    }
    
    .confirm-title {
      text-align: center;
      font-size: 20px;
      font-weight: 700;
      color: #1a1a1a;
      margin-bottom: 12px;
    }
    
    .confirm-message {
      text-align: center;
      font-size: 14px;
      color: #666;
      line-height: 1.6;
      margin-bottom: 24px;
    }
    
    .modal-btn-danger {
      background: linear-gradient(135deg, #ef4444, #dc2626);
      color: white;
    }
    
    .modal-btn-danger:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(239,68,68,0.3);
    }
    
     
    @media (max-width: 1200px) {
      .profile-body,
      .tables-section {
        grid-template-columns: 1fr;
      }
    }
    
    @media (max-width: 768px) {
      .main-content {
        margin-left: 0;
      }
      
      .profile-content,
      .tables-section {
        padding-left: 16px;
        padding-right: 16px;
      }
      
      .profile-card-header {
        flex-direction: column;
        align-items: center;
        text-align: center;
        padding: 0 16px 24px;
      }
      
      .profile-actions {
        justify-content: center;
      }
      
      .profile-body {
        padding: 16px;
      }
    }

     
    .toggle-switch { position: relative; display: inline-block; width: 42px; height: 24px; flex-shrink: 0; }
    .toggle-switch input { opacity: 0; width: 0; height: 0; }
    .toggle-slider {
      position: absolute; cursor: pointer; inset: 0;
      background: #d1d5db; border-radius: 24px; transition: background 0.2s;
    }
    .toggle-slider::before {
      content: ''; position: absolute;
      height: 18px; width: 18px; bottom: 3px; left: 3px;
      background: white; border-radius: 50%; transition: transform 0.2s;
      box-shadow: 0 1px 3px rgba(0,0,0,0.15);
    }
    .toggle-switch input:checked + .toggle-slider { background: #6366f1; }
    .toggle-switch input:checked + .toggle-slider::before { transform: translateX(18px); }
  </style>
</head>

<body class="g-sidenav-show bg-gray-100">
  <?php $currentPage = 'profile'; include __DIR__ . '/../includes/sidebar.php'; ?>
  
  <div class="main-content">
     
    <div class="profile-header">
      <div class="profile-header-overlay"></div>
    </div>
    
     
    <div class="profile-content">
      <?php if ($updateSuccess): ?>
      <div class="alert alert-success">
        <i class="fas fa-check-circle"></i>
        <?php echo $updateSuccess; ?>
        <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
      </div>
      <?php endif; ?>
      
      <?php if ($updateError): ?>
      <div class="alert alert-error">
        <i class="fas fa-exclamation-circle"></i>
        <?php echo $updateError; ?>
        <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
      </div>
      <?php endif; ?>
      
       
      <form method="POST" id="profileForm">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
        
        <div class="profile-card">
          <div class="profile-card-header">
            <img src="img/<?php echo $profilePhoto; ?>" alt="Profile" class="profile-avatar">
            <div class="profile-info">
              <h1 class="profile-name">
                <?php echo $userName; ?>
                <span class="role-badge <?php echo $userRole; ?>"><?php echo $userRoleCzech; ?></span>
              </h1>
              <div class="profile-pairing">
                <span>Párovací ID:</span>
                <span class="pairing-code <?php echo $userRole; ?>"><?php echo $userPairingId; ?></span>
              </div>
            </div>
            <div class="profile-actions">
              <button type="submit" name="save_profile" class="btn-save">
                <i class="fas fa-save"></i>
                Uložit změny
              </button>
            </div>
          </div>
          
          <div class="profile-body">
            <div class="profile-section">
              <h3 class="section-title"><i class="fas fa-user"></i> Osobní údaje</h3>
              <ul class="info-list">
                <li>
                  <span class="info-label">E-mail</span>
                  <span class="info-value"><?php echo $userEmail; ?></span>
                </li>
                <li>
                  <span class="info-label">Telefon</span>
                  <input type="tel" name="phone" class="info-value" style="border:none;background:transparent;text-align:right;font-weight:600;width:auto;" value="<?php echo $userPhone; ?>" placeholder="+420...">
                </li>
                <li>
                  <span class="info-label">Registrován</span>
                  <span class="info-value"><?php echo $userCreatedAt; ?></span>
                </li>
                <li>
                  <span class="info-label">ID uživatele</span>
                  <span class="info-value">#<?php echo $userId; ?></span>
                </li>
              </ul>
            </div>
            
            <div class="profile-section">
              <h3 class="section-title"><i class="fas fa-chart-bar"></i> Statistiky</h3>
              <ul class="info-list">
                <li>
                  <span class="info-label">Celkový čas</span>
                  <span class="info-value"><?php echo $usageTimeFormatted; ?></span>
                </li>
                <li>
                  <span class="info-label">Počet aparatur</span>
                  <span class="info-value"><?php echo $totalProjects; ?></span>
                </li>
                <li>
                  <span class="info-label">Počet přátel</span>
                  <span class="info-value"><?php echo $friendsCount; ?></span>
                </li>
                <li>
                  <span class="info-label">Role</span>
                  <span class="info-value"><?php echo $userRoleCzech; ?></span>
                </li>
              </ul>
            </div>
            
            <div class="profile-section bio-section">
              <h3 class="section-title"><i class="fas fa-pen"></i> O mně</h3>
              <textarea name="bio" id="bioTextarea" class="bio-textarea" maxlength="2000" placeholder="Napište něco o sobě..."><?php echo htmlspecialchars($userBio); ?></textarea>
              <div class="char-counter" id="charCounter">
                <span id="currentChars">0</span> / 2000 znaků
              </div>
            </div>

            <div class="profile-section">
              <h3 class="section-title"><i class="fas fa-cog"></i> Nastavení</h3>
              <ul class="info-list">
                <li>
                  <span class="info-label">Průvodci stránkami</span>
                  <label class="toggle-switch" title="Zapnout/vypnout průvodce při načtení stránek">
                    <input type="checkbox" id="toggleTutorials">
                    <span class="toggle-slider"></span>
                  </label>
                </li>
                <li>
                  <span class="info-label">Skrýt jméno v lize</span>
                  <label class="toggle-switch" title="V lize se místo vašeho jména zobrazí Skrytý chemik/chemička">
                    <input type="checkbox" name="hide_name_in_league" id="toggleHideNameInLeague" <?php echo $userHideNameInLeague ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                  </label>
                </li>
                <li>
                  <span class="info-label">Newsletter</span>
                  <label class="toggle-switch" title="Přihlásit/odhlásit newsletter o novinkách v PRELAB">
                    <input type="checkbox" id="toggleNewsletter">
                    <span class="toggle-slider"></span>
                  </label>
                </li>
              </ul>
              <p class="settings-note">Nastavení průvodců je uloženo na serveru a platí na všech zařízeních.</p>
            </div>
            
          </div>
        </div>
      </form>
    </div>
    
     
    <div class="tables-section">
       
      <div class="data-card">
        <div class="data-card-header">
          <div>
            <div class="data-card-title">
              <i class="fas fa-users"></i>
              <span id="friendsTitle">Moji přátelé</span>
            </div>
            <div class="data-card-count"><?php echo $friendsCount; ?> přátel celkem</div>
          </div>
          <div class="data-card-actions">
            <button type="button" class="btn-small btn-primary" onclick="showAddFriendModal()">
              <i class="fas fa-user-plus"></i> Přidat
            </button>
            <button type="button" class="btn-small btn-secondary" id="toggleRequestsBtn" onclick="toggleFriendRequests()">
              <i class="fas fa-inbox"></i> Žádosti
              <?php if (count($friendRequests) > 0): ?>
              <span class="badge-count"><?php echo count($friendRequests); ?></span>
              <?php endif; ?>
            </button>
          </div>
        </div>
        
        <div class="table-wrapper" style="padding: 8px 16px 16px;">
           
          <div id="friendsList">
              <?php if (empty($friends)): ?>
                  <div class="empty-state">
                    <i class="fas fa-user-friends"></i>
                    <p>Zatím nemáte žádné přátele.</p>
                    <p style="font-size:12px;color:var(--text-muted);margin-top:4px;">Přátelé vám umožní sdílet aparatury a zakládat skupiny. Přidejte je pomocí jejich párovacího ID – najdete ho na jejich profilu.</p>
                  </div>
              <?php else: ?>
              <?php foreach ($friends as $friend): 
                $friendRoleCzech = $roleCzech[$friend['role']] ?? ucfirst($friend['role']);
                $isStudent = ($friend['role'] === 'student');
              ?>
              <div style="display:flex; align-items:center; gap:14px; padding:12px 14px; border-radius:14px; background:#fafbfc; margin-bottom:8px; transition:background .2s;" onmouseover="this.style.background='#f0f4ff'" onmouseout="this.style.background='#fafbfc'">
                <div style="width:40px;height:40px;border-radius:12px;background:<?php echo $isStudent ? 'linear-gradient(135deg,#3b82f6,#60a5fa)' : 'linear-gradient(135deg,#8b5cf6,#a78bfa)'; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:15px;flex-shrink:0;">
                  <?php echo mb_strtoupper(mb_substr($friend['name'], 0, 1)); ?>
                </div>
                <div style="flex:1;min-width:0;">
                  <div style="font-weight:600;font-size:14px;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($friend['name']); ?></div>
                  <div style="font-size:12px;color:#94a3b8;display:flex;align-items:center;gap:8px;margin-top:2px;">
                    <span><?php echo htmlspecialchars($friend['email']); ?></span>
                    <span style="font-family:monospace;font-weight:700;color:<?php echo $isStudent ? '#3b82f6' : '#8b5cf6'; ?>;font-size:11px;background:<?php echo $isStudent ? 'rgba(59,130,246,.08)' : 'rgba(139,92,246,.08)'; ?>;padding:1px 6px;border-radius:4px;"><?php echo htmlspecialchars($friend['pairing_id']); ?></span>
                  </div>
                </div>
                <span class="action-link" onclick="confirmRemoveFriend('<?php echo htmlspecialchars($friend['name']); ?>', <?php echo $friend['id']; ?>)">
                  <i class="fas fa-times" style="font-size:10px;"></i> Odebrat
                </span>
              </div>
              <?php endforeach; ?>
              <?php endif; ?>
          </div>
          
           
          <table class="data-table" id="requestsList" style="display: none;">
            <thead>
              <tr>
                <th>Jméno</th>
                <th>Párovací ID</th>
                <th>Datum</th>
                <th>Akce</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($friendRequests)): ?>
              <tr>
                <td colspan="4">
                  <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>Nemáte žádné nevyřízené žádosti o přátelství.</p>
                  </div>
                </td>
              </tr>
              <?php else: ?>
              <?php foreach ($friendRequests as $request): 
                $requestIsStudent = ($request['role'] === 'student');
              ?>
              <tr>
                <td>
                  <div class="user-cell">
                    <span class="user-name"><?php echo htmlspecialchars($request['name']); ?></span>
                    <span class="user-email"><?php echo htmlspecialchars($request['email']); ?></span>
                  </div>
                </td>
                <td>
                  <span class="pairing-id-small <?php echo $requestIsStudent ? 'student' : 'teacher'; ?>">
                    <?php echo htmlspecialchars($request['pairing_id']); ?>
                  </span>
                </td>
                <td><?php echo date('d.m.Y', strtotime($request['created_at'])); ?></td>
                <td>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                    <input type="hidden" name="action" value="accept">
                    <button type="submit" name="handle_request" class="btn-open" style="background:#d1fae5;color:#059669;">
                      <i class="fas fa-check"></i>
                    </button>
                  </form>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" name="handle_request" class="btn-open" style="background:#fee2e2;color:#dc2626;">
                      <i class="fas fa-times"></i>
                    </button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      
       
      <div class="data-card">
        <div class="data-card-header">
          <div>
            <div class="data-card-title">
              <i class="fas fa-folder"></i>
              Poslední aparatury
            </div>
            <div class="data-card-count"><?php echo $totalProjects; ?> aparatur celkem</div>
          </div>
          <div class="data-card-actions">
            <a href="projects.php" class="btn-small btn-secondary">
              <i class="fas fa-external-link-alt"></i> Všechny aparatury
            </a>
          </div>
        </div>
        
        <div class="table-wrapper">
          <table class="data-table">
            <thead>
              <tr>
                <th>Název</th>
                <th>Poslední úprava</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recentProjects)): ?>
              <tr>
                <td colspan="3">
                  <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <p>Zatím nemáte žádné aparatury.</p>
                    <p style="font-size:12px;color:var(--text-muted);margin-top:4px;">Svou první aparaturu sestavíte v <a href="../../lab/workspace.php" style="color:var(--primary);text-decoration:underline;">Laboratoři</a> – přetáhněte komponenty na plochu a uložte.</p>
                  </div>
                </td>
              </tr>
              <?php else: ?>
              <?php foreach ($recentProjects as $project): ?>
              <tr>
                <td>
                  <div class="project-cell">
                    <span class="project-name"><?php echo htmlspecialchars($project['name']); ?></span>
                    <span class="project-desc"><?php echo htmlspecialchars($project['description'] ?: 'Bez popisu'); ?></span>
                  </div>
                </td>
                <td class="project-date">
                  <?php echo date('d.m.Y H:i', strtotime($project['updated_at'])); ?>
                </td>
                <td>
                  <a href="../../lab/workspace.php?layout=<?php echo $project['id']; ?>" class="btn-open">
                    <i class="fas fa-external-link-alt"></i> Otevřít
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
  
   
  <div id="addFriendModal" class="modal-overlay">
    <div class="modal-content" style="position:relative;">
      <button type="button" class="modal-close" onclick="hideAddFriendModal()">
        <i class="fas fa-times"></i>
      </button>
      
      <div class="modal-header">
        <div class="modal-icon">
          <i class="fas fa-user-plus"></i>
        </div>
        <h3 class="modal-title">Přidat přítele</h3>
      </div>
      
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
        
        <div class="modal-input-group">
          <label class="modal-label">Párovací ID přítele</label>
          <input type="text" name="pairing_code" class="modal-input" placeholder="@ABC123" required>
          <div class="modal-hint">
            <i class="fas fa-info-circle"></i>
            <span>Zadejte unikátní párovací ID ve formátu @ABC123</span>
          </div>
        </div>
        
        <div class="modal-actions">
          <button type="button" class="modal-btn modal-btn-cancel" onclick="hideAddFriendModal()">
            Zrušit
          </button>
          <button type="submit" name="add_friend" class="modal-btn modal-btn-submit">
            <i class="fas fa-paper-plane"></i> Odeslat žádost
          </button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div id="confirmModal" class="modal-overlay">
    <div class="modal-content" style="position:relative;max-width:400px;">
      <div class="confirm-icon">
        <i class="fas fa-exclamation-triangle"></i>
      </div>
      <h3 class="confirm-title">Odebrat přítele?</h3>
      <p class="confirm-message" id="confirmMessage"></p>
      <div class="modal-actions">
        <button type="button" class="modal-btn modal-btn-cancel" onclick="hideConfirm()">
          Zrušit
        </button>
        <button type="button" class="modal-btn modal-btn-danger" onclick="removeFriendConfirmed()">
          <i class="fas fa-trash"></i> Odebrat
        </button>
      </div>
    </div>
  </div>
  
   
  <form id="removeFriendForm" method="POST" style="display: none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="friend_id" id="removeFriendId">
    <input type="hidden" name="remove_friend" value="1">
  </form>
  
  <script src="../assets/js/core/popper.min.js"></script>
  <script src="../assets/js/core/bootstrap.min.js"></script>
  
  <script>
     
    const bioTextarea = document.getElementById('bioTextarea');
    const charCounter = document.getElementById('charCounter');
    const currentCharsSpan = document.getElementById('currentChars');
    
    function updateCharCounter() {
      const currentLength = bioTextarea.value.length;
      currentCharsSpan.textContent = currentLength;
      
      if (currentLength > 1800) {
        charCounter.classList.add('warning');
      } else {
        charCounter.classList.remove('warning');
      }
    }
    
    bioTextarea.addEventListener('input', updateCharCounter);
    updateCharCounter();

     
    let showingRequests = false;
    
    function toggleFriendRequests() {
      const friendsList = document.getElementById('friendsList');
      const requestsList = document.getElementById('requestsList');
      const toggleBtn = document.getElementById('toggleRequestsBtn');
      const friendsTitle = document.getElementById('friendsTitle');
      
      showingRequests = !showingRequests;
      
      if (showingRequests) {
        friendsList.style.display = 'none';
        requestsList.style.display = 'table';
        toggleBtn.innerHTML = '<i class="fas fa-arrow-left"></i> Zpět';
        friendsTitle.textContent = 'Žádosti o přátelství';
      } else {
        friendsList.style.display = 'table';
        requestsList.style.display = 'none';
        toggleBtn.innerHTML = '<i class="fas fa-inbox"></i> Žádosti <?php echo count($friendRequests) > 0 ? '<span class="badge-count">' . count($friendRequests) . '</span>' : ''; ?>';
        friendsTitle.textContent = 'Moji přátelé';
      }
    }
    
     
    function showAddFriendModal() {
      document.getElementById('addFriendModal').classList.add('active');
      setTimeout(() => {
        document.querySelector('#addFriendModal input[name="pairing_code"]').focus();
      }, 100);
    }
    
    function hideAddFriendModal() {
      document.getElementById('addFriendModal').classList.remove('active');
    }
    
     
    document.getElementById('addFriendModal').addEventListener('click', function(e) {
      if (e.target === this) hideAddFriendModal();
    });
    
     
    let friendToRemove = null;
    
    function confirmRemoveFriend(friendName, friendId) {
      friendToRemove = friendId;
      document.getElementById('confirmMessage').innerHTML = 
        `Opravdu chcete odebrat uživatele <strong>${friendName}</strong> ze seznamu přátel?`;
      document.getElementById('confirmModal').classList.add('active');
    }
    
    function hideConfirm() {
      document.getElementById('confirmModal').classList.remove('active');
      friendToRemove = null;
    }
    
    function removeFriendConfirmed() {
      if (friendToRemove) {
        document.getElementById('removeFriendId').value = friendToRemove;
        document.getElementById('removeFriendForm').submit();
      }
    }
    
     
    document.getElementById('confirmModal').addEventListener('click', function(e) {
      if (e.target === this) hideConfirm();
    });
    
     
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        hideAddFriendModal();
        hideConfirm();
      }
    });

     
    (function() {
      var TUTORIAL_DISABLE_KEY = 'prelab_tutorials_all_disabled';
      var NEWSLETTER_KEY = 'prelab_newsletter_enabled';

      var tutToggle = document.getElementById('toggleTutorials');
      var newsToggle = document.getElementById('toggleNewsletter');

       
      var tutorialsDisabledDB = <?php echo $userTutorialsDisabled; ?>;
      if (tutToggle) {
        tutToggle.checked = !tutorialsDisabledDB;
         
        if (tutorialsDisabledDB) {
          localStorage.setItem(TUTORIAL_DISABLE_KEY, '1');
        } else {
          localStorage.removeItem(TUTORIAL_DISABLE_KEY);
        }
        tutToggle.addEventListener('change', function() {
          var disabled = this.checked ? 0 : 1;
           
          if (disabled) {
            localStorage.setItem(TUTORIAL_DISABLE_KEY, '1');
          } else {
            localStorage.removeItem(TUTORIAL_DISABLE_KEY);
          }
           
          fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'save_tutorials_setting=1&tutorials_disabled=' + disabled + '&csrf_token=' + encodeURIComponent(document.querySelector('input[name="csrf_token"]').value)
          }).catch(function(e) { console.warn('Failed to save tutorial setting', e); });
        });
      }
      if (newsToggle) {
        newsToggle.checked = localStorage.getItem(NEWSLETTER_KEY) === '1';
        newsToggle.addEventListener('change', function() {
          localStorage.setItem(NEWSLETTER_KEY, this.checked ? '1' : '0');
        });
      }
    })();
  </script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('profile');
?>
</body>
</html>
