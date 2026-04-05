<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];

$successMessage = '';
$errorMessage = '';


function generateGroupPairingId($pdo) {
    $attempts = 0;
    do {
        $pairingId = '@G' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 5));
        $checkStmt = $pdo->prepare("SELECT id FROM user_groups WHERE pairing_id = ?");
        $checkStmt->execute([$pairingId]);
        $attempts++;
        if ($attempts > 100) {
            throw new Exception("Nepodařilo se vygenerovat unikátní ID");
        }
    } while ($checkStmt->fetch());
    return $pairingId;
}


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if ($token !== $_SESSION['csrf_token']) {
        $errorMessage = 'Neplatný CSRF token';
    } else {
        
        if (isset($_POST['create_group'])) {
            $groupName = trim($_POST['group_name'] ?? '');
            $groupColor = $_POST['group_color'] ?? '#6b7280';
            
            if (empty($groupName)) {
                $errorMessage = 'Zadejte název skupiny';
            } else {
                try {
                    $pairingId = generateGroupPairingId($pdo);
                    $stmt = $pdo->prepare("INSERT INTO user_groups (owner_user_id, name, pairing_id, color) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$userId, $groupName, $pairingId, $groupColor]);
                    $newGroupId = $pdo->lastInsertId();
                    header("Location: groups.php?group=$newGroupId&created=1");
                    exit;
                } catch (PDOException $e) {
                    $errorMessage = 'Chyba při vytváření skupiny';
                }
            }
        }
        
        
        if (isset($_POST['rename_group'])) {
            $groupId = (int)($_POST['group_id'] ?? 0);
            $groupName = trim($_POST['group_name'] ?? '');
            $groupColor = $_POST['group_color'] ?? '#6b7280';
            
            if (!empty($groupName)) {
                try {
                    $stmt = $pdo->prepare("UPDATE user_groups SET name = ?, color = ? WHERE id = ? AND owner_user_id = ?");
                    $stmt->execute([$groupName, $groupColor, $groupId, $userId]);
                    $successMessage = 'Skupina byla aktualizována';
                } catch (PDOException $e) {
                    $errorMessage = 'Chyba při aktualizaci skupiny';
                }
            }
        }
        
        
        if (isset($_POST['delete_group'])) {
            $groupId = (int)($_POST['group_id'] ?? 0);
            try {
                $stmt = $pdo->prepare("DELETE FROM user_group_members WHERE group_id = ?");
                $stmt->execute([$groupId]);
                $stmt = $pdo->prepare("DELETE FROM user_groups WHERE id = ? AND owner_user_id = ?");
                $stmt->execute([$groupId, $userId]);
                header("Location: groups.php?deleted=1");
                exit;
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při mazání skupiny';
            }
        }
        
        
        if (isset($_POST['add_member'])) {
            $groupId = (int)($_POST['group_id'] ?? 0);
            $memberUserId = (int)($_POST['member_user_id'] ?? 0);
            $memberPairingId = strtoupper(trim($_POST['member_pairing_id'] ?? ''));
            
            try {
                
                $checkGroup = $pdo->prepare("SELECT id FROM user_groups WHERE id = ? AND owner_user_id = ?");
                $checkGroup->execute([$groupId, $userId]);
                if (!$checkGroup->fetch()) {
                    $errorMessage = 'Skupina nebyla nalezena';
                } else {
                    $targetUserId = null;
                    
                    
                    if ($memberUserId > 0) {
                        $targetUserId = $memberUserId;
                    } 
                    
                    elseif (!empty($memberPairingId)) {
                        if ($memberPairingId[0] !== '@') {
                            $memberPairingId = '@' . $memberPairingId;
                        }
                        $userStmt = $pdo->prepare("SELECT id FROM users WHERE UPPER(pairing_id) = ? AND id != ?");
                        $userStmt->execute([$memberPairingId, $userId]);
                        $memberUser = $userStmt->fetch();
                        if ($memberUser) {
                            $targetUserId = $memberUser['id'];
                        } else {
                            $errorMessage = 'Uživatel s tímto párovacím ID nebyl nalezen';
                        }
                    }
                    
                    if ($targetUserId && $targetUserId != $userId) {
                        
                        $checkMember = $pdo->prepare("SELECT id FROM user_group_members WHERE group_id = ? AND user_id = ?");
                        $checkMember->execute([$groupId, $targetUserId]);
                        if ($checkMember->fetch()) {
                            $errorMessage = 'Uživatel již je členem této skupiny';
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO user_group_members (group_id, user_id) VALUES (?, ?)");
                            $stmt->execute([$groupId, $targetUserId]);
                            $successMessage = 'Člen byl přidán do skupiny';
                        }
                    } elseif ($targetUserId == $userId) {
                        $errorMessage = 'Nemůžete přidat sám sebe';
                    }
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při přidávání člena';
            }
        }
        
        
        if (isset($_POST['remove_member'])) {
            $groupId = (int)($_POST['group_id'] ?? 0);
            $memberId = (int)($_POST['member_id'] ?? 0);
            
            try {
                $checkGroup = $pdo->prepare("SELECT id FROM user_groups WHERE id = ? AND owner_user_id = ?");
                $checkGroup->execute([$groupId, $userId]);
                if ($checkGroup->fetch()) {
                    $stmt = $pdo->prepare("DELETE FROM user_group_members WHERE group_id = ? AND user_id = ?");
                    $stmt->execute([$groupId, $memberId]);
                    $successMessage = 'Člen byl odebrán ze skupiny';
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při odebírání člena';
            }
        }
    }
}


if (isset($_GET['created'])) $successMessage = 'Skupina byla vytvořena!';
if (isset($_GET['deleted'])) $successMessage = 'Skupina byla smazána';


$groups = [];
try {
    $groupsStmt = $pdo->prepare("
        SELECT g.*, 
               (SELECT COUNT(*) FROM user_group_members gm WHERE gm.group_id = g.id) as member_count
        FROM user_groups g
        WHERE g.owner_user_id = ?
        ORDER BY g.name ASC
    ");
    $groupsStmt->execute([$userId]);
    $groups = $groupsStmt->fetchAll();
} catch (PDOException $e) {
    $groups = [];
}


$groupMembers = [];
try {
    $membersStmt = $pdo->prepare("
        SELECT gm.group_id, gm.user_id, u.name, u.pairing_id, u.role
        FROM user_group_members gm
        JOIN users u ON gm.user_id = u.id
        JOIN user_groups g ON gm.group_id = g.id
        WHERE g.owner_user_id = ?
        ORDER BY u.name ASC
    ");
    $membersStmt->execute([$userId]);
    while ($row = $membersStmt->fetch()) {
        $groupMembers[$row['group_id']][] = $row;
    }
} catch (PDOException $e) {
    $groupMembers = [];
}


$friends = [];
try {
    $friendsStmt = $pdo->prepare("
        SELECT u.id, u.name, u.pairing_id, u.role 
        FROM friends f
        JOIN users u ON (f.friend_user_id = u.id)
        WHERE f.user_id = ?
        ORDER BY u.name ASC
    ");
    $friendsStmt->execute([$userId]);
    $friends = $friendsStmt->fetchAll();
} catch (PDOException $e) {
    $friends = [];
}


$currentGroupId = isset($_GET['group']) ? (int)$_GET['group'] : null;
$currentGroup = null;
if ($currentGroupId) {
    foreach ($groups as $g) {
        if ($g['id'] == $currentGroupId) {
            $currentGroup = $g;
            break;
        }
    }
}


$currentGroupMemberIds = [];
if ($currentGroup && isset($groupMembers[$currentGroup['id']])) {
    foreach ($groupMembers[$currentGroup['id']] as $m) {
        $currentGroupMemberIds[] = $m['user_id'];
    }
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <link rel="icon" type="image/png" href="../../logo.png">
  <title>Skupiny - PRELAB Dashboard</title>
  <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
  <link href="../assets/css/nucleo-icons.css" rel="stylesheet" />
  <link href="../assets/css/nucleo-svg.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet" />
  
  <style>
    * { font-family: 'Inter', sans-serif; }
    
    .groups-container {
      display: grid;
      grid-template-columns: 280px 1fr;
      gap: 20px;
      min-height: auto;
    }
    
    .groups-sidebar {
      background: white;
      border-radius: 12px;
      padding: 16px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
      height: fit-content;
      max-height: calc(100vh - 180px);
      overflow-y: auto;
    }
    
    .sidebar-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 12px;
    }
    
    .sidebar-title {
      font-size: 15px;
      font-weight: 700;
      color: #1a1a1a;
    }
    
     
    .btn-create-class {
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
    
    .btn-create-class:hover {
      background: #000;
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
    }
    
    .btn-new-group {
      background: #1a1a1a;
      color: white;
      border: none;
      width: 28px;
      height: 28px;
      border-radius: 6px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.15s;
      font-size: 12px;
    }
    
    .btn-new-group:hover {
      background: #000;
      transform: scale(1.05);
    }
    
    .group-list {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    
    .group-item {
      display: flex;
      align-items: center;
      padding: 10px 12px;
      border-radius: 8px;
      text-decoration: none;
      color: inherit;
      transition: all 0.1s;
      gap: 10px;
    }
    
    .group-item:hover { background: #f5f5f5; }
    .group-item.active { background: #f0f0f0; }
    
    .group-icon {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      font-size: 14px;
    }
    
    .group-name {
      flex: 1;
      font-size: 13px;
      font-weight: 500;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .group-count {
      background: #e5e5e5;
      color: #666;
      padding: 2px 6px;
      border-radius: 8px;
      font-size: 11px;
      font-weight: 600;
    }
    
    .group-pairing-id {
      font-size: 10px;
      color: #999;
    }
    
    .groups-content {
      background: white;
      border-radius: 12px;
      padding: 20px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
    }
    
    .content-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      margin-bottom: 20px;
      padding-bottom: 16px;
      border-bottom: 1px solid #f0f0f0;
    }
    
    .content-header h2 {
      font-size: 20px;
      font-weight: 700;
      color: #1a1a1a;
      margin: 0;
    }
    
    .content-header p {
      font-size: 13px;
      color: #666;
      margin: 2px 0 0;
    }
    
    .group-pairing-badge {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      padding: 6px 14px;
      border-radius: 20px;
      font-weight: 600;
      font-size: 13px;
      color: white;
      letter-spacing: 0.5px;
    }
    
    .header-actions {
      display: flex;
      gap: 6px;
    }
    
    .btn-action {
      background: #f5f5f5;
      color: #666;
      border: none;
      padding: 6px 12px;
      border-radius: 6px;
      font-size: 12px;
      font-weight: 500;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 4px;
      transition: all 0.15s;
    }
    
    .btn-action:hover { background: #e5e5e5; }
    .btn-action.danger:hover { background: #fee2e2; color: #dc2626; }
    
    .members-section { margin-top: 16px; }
    
    .members-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 12px;
    }
    
    .members-header h4 {
      font-size: 14px;
      font-weight: 600;
      color: #333;
      margin: 0;
    }
    
    .btn-add-member {
      background: #1a1a1a;
      color: white;
      border: none;
      padding: 6px 12px;
      border-radius: 6px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 4px;
      transition: all 0.15s;
    }
    
    .btn-add-member:hover { background: #000; }
    
    .members-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
      gap: 8px;
    }
    
    .member-card {
      display: flex;
      align-items: center;
      padding: 10px 12px;
      background: #fafafa;
      border-radius: 8px;
      gap: 10px;
      transition: all 0.15s;
    }
    
    .member-card:hover { background: #f0f0f0; }
    
    .member-avatar {
      width: 32px;
      height: 32px;
      background: linear-gradient(135deg, #667eea, #764ba2);
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-weight: 600;
      font-size: 13px;
    }
    
    .member-info { flex: 1; min-width: 0; }
    .member-name { font-size: 13px; font-weight: 600; color: #1a1a1a; }
    .member-meta { font-size: 11px; color: #888; }
    
    .member-remove {
      background: transparent;
      border: none;
      color: #ccc;
      cursor: pointer;
      padding: 6px;
      border-radius: 4px;
      transition: all 0.15s;
    }
    
    .member-remove:hover { background: #fee2e2; color: #dc2626; }
    
    .empty-state {
      text-align: center;
      padding: 40px 20px;
    }
    
    .empty-state i { font-size: 40px; color: #ddd; margin-bottom: 12px; }
    .empty-state h4 { font-size: 16px; font-weight: 600; color: #333; margin-bottom: 4px; }
    .empty-state p { font-size: 13px; color: #888; }
    
     
    .modal-overlay {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.4);
      backdrop-filter: blur(3px);
      z-index: 9999;
      align-items: center;
      justify-content: center;
      animation: fadeIn 0.15s ease;
    }
    
    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    
    @keyframes slideUp {
      from { opacity: 0; transform: translateY(10px) scale(0.98); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }
    
    .modal-overlay.active { display: flex; }
    
    .modal-content {
      background: white;
      padding: 24px;
      border-radius: 14px;
      max-width: 380px;
      width: 90%;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
      animation: slideUp 0.2s ease;
    }
    
    .modal-header {
      margin-bottom: 20px;
    }
    
    .modal-header h3 {
      font-size: 18px;
      font-weight: 700;
      color: #1a1a1a;
      margin: 0 0 2px;
    }
    
    .modal-header p {
      font-size: 13px;
      color: #666;
      margin: 0;
    }
    
    .modal-input {
      width: 100%;
      padding: 10px 14px;
      border: 2px solid #e5e5e5;
      border-radius: 8px;
      font-size: 14px;
      margin-bottom: 12px;
      transition: all 0.15s;
    }
    
    .modal-input:focus {
      outline: none;
      border-color: #333;
    }
    
    .color-picker-row {
      display: flex;
      gap: 6px;
      margin-bottom: 16px;
    }
    
    .color-option {
      width: 28px;
      height: 28px;
      border-radius: 6px;
      cursor: pointer;
      border: 2px solid transparent;
      transition: all 0.15s;
    }
    
    .color-option:hover { transform: scale(1.1); }
    .color-option.active { border-color: #1a1a1a; }
    
    .modal-buttons {
      display: flex;
      gap: 10px;
      margin-top: 4px;
    }
    
    .modal-btn {
      flex: 1;
      padding: 10px 16px;
      border: none;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.15s;
    }
    
    .modal-btn-primary { background: #1a1a1a; color: white; }
    .modal-btn-primary:hover { background: #000; }
    .modal-btn-secondary { background: #f5f5f5; color: #666; }
    .modal-btn-secondary:hover { background: #e5e5e5; }
    .modal-btn-danger { background: #dc2626; color: white; }
    .modal-btn-danger:hover { background: #b91c1c; }
    
     
    .friend-picker {
      margin-bottom: 12px;
    }
    
    .friend-picker-label {
      font-size: 12px;
      font-weight: 600;
      color: #333;
      margin-bottom: 8px;
      display: block;
    }
    
    .friend-list-scroll {
      max-height: 150px;
      overflow-y: auto;
      border: 1px solid #e5e5e5;
      border-radius: 8px;
    }
    
    .friend-option {
      display: flex;
      align-items: center;
      padding: 8px 12px;
      gap: 10px;
      cursor: pointer;
      transition: all 0.1s;
      border-bottom: 1px solid #f0f0f0;
      user-select: none;
    }
    
    .friend-option:last-child { border-bottom: none; }
    .friend-option:hover:not(.disabled) { background: #f5f5f5; }
    .friend-option.disabled { opacity: 0.4; cursor: not-allowed; }
    
    .friend-option .avatar {
      width: 28px;
      height: 28px;
      background: linear-gradient(135deg, #667eea, #764ba2);
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-weight: 600;
      font-size: 11px;
    }
    
    .friend-option .info { flex: 1; }
    .friend-option .name { font-size: 13px; font-weight: 500; color: #333; }
    .friend-option .meta { display: flex; align-items: center; gap: 6px; margin-top: 2px; }
    .friend-option .id { font-size: 10px; color: #999; }
    .friend-option .role-badge { font-size: 9px; padding: 2px 6px; border-radius: 4px; font-weight: 600; }
    .friend-option .role-teacher { background: #dbeafe; color: #1d4ed8; }
    .friend-option .role-student { background: #f3e8ff; color: #7c3aed; }
    .friend-option .check { color: #22c55e; font-size: 14px; }
    .friend-option .add-icon { color: #ccc; font-size: 12px; transition: all 0.15s; }
    .friend-option:hover .add-icon { color: #22c55e; }
    
    .divider-or {
      display: flex;
      align-items: center;
      gap: 12px;
      margin: 10px 0;
      color: #999;
      font-size: 11px;
    }
    
    .divider-or::before,
    .divider-or::after {
      content: '';
      flex: 1;
      height: 1px;
      background: #e5e5e5;
    }
    
    .info-box {
      background: #f0f9ff;
      border: 1px solid #bae6fd;
      border-radius: 10px;
      padding: 12px 14px;
      margin-bottom: 16px;
    }
    
    .info-box h5 {
      font-size: 13px;
      font-weight: 600;
      color: #0369a1;
      margin: 0 0 4px;
      display: flex;
      align-items: center;
      gap: 6px;
    }
    
    .info-box p {
      font-size: 12px;
      color: #0c4a6e;
      margin: 0;
      line-height: 1.5;
    }
    
    @media (max-width: 900px) {
      .groups-container { grid-template-columns: 1fr; }
    }
  </style>
</head>

<body class="g-sidenav-show bg-gray-100">
  <?php $currentPage = 'groups'; include __DIR__ . '/../includes/sidebar.php'; ?>
  
  <main class="main-content">
    <div class="container-fluid py-4">
      <?php if ($errorMessage): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <strong>Chyba!</strong> <?php echo htmlspecialchars($errorMessage); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
      <?php endif; ?>
      
      <?php if ($successMessage): ?>
      <div class="alert alert-success alert-dismissible fade show" role="alert">
        <strong>Hotovo!</strong> <?php echo $successMessage; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
      <?php endif; ?>
      
      <div class="row mb-4">
        <div class="col-12">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h4 class="font-weight-bolder mb-0">Moje skupiny</h4>
              <p class="text-sm mb-0 text-secondary">Správa skupin pro sdílení projektů</p>
            </div>
            <div class="d-flex gap-2">
              <button type="button" class="btn-create-class" onclick="showGroupModal()">
                <i class="fas fa-plus"></i>
                Vytvořit skupinu
              </button>
            </div>
          </div>
        </div>
      </div>
      
      <div class="info-box">
        <h5><i class="fas fa-info-circle"></i> Co jsou skupiny?</h5>
        <p>
          Skupiny slouží k rychlému sdílení projektů s více lidmi najednou. 
          Sdílejte projekt s ID skupiny (např. <strong>@G12ABC</strong>) místo jednotlivých uživatelů.
        </p>
      </div>
      
      <div class="groups-container">
        <div class="groups-sidebar">
          <div class="sidebar-header">
            <span class="sidebar-title">Moje skupiny</span>
            <button class="btn-new-group" onclick="showGroupModal()" title="Nová skupina">
              <i class="fas fa-plus"></i>
            </button>
          </div>
          
          <div class="group-list">
            <?php if (empty($groups)): ?>
            <div class="empty-state" style="padding: 24px 10px;">
              <i class="fas fa-users"></i>
              <p style="font-size: 12px;">Zatím žádné skupiny</p>
              <p style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Vytvořte skupinu tlačítkem <strong>+</strong> nahoře nebo se přidejte k existující.</p>
            </div>
            <?php else: ?>
            <?php foreach ($groups as $group): ?>
            <a href="groups.php?group=<?php echo $group['id']; ?>" 
               class="group-item <?php echo $currentGroupId == $group['id'] ? 'active' : ''; ?>">
              <div class="group-icon" style="background: <?php echo htmlspecialchars($group['color']); ?>20; color: <?php echo htmlspecialchars($group['color']); ?>;">
                <i class="fas fa-users"></i>
              </div>
              <div style="flex: 1; min-width: 0;">
                <div class="group-name"><?php echo htmlspecialchars($group['name']); ?></div>
                <div class="group-pairing-id"><?php echo htmlspecialchars($group['pairing_id']); ?></div>
              </div>
              <span class="group-count"><?php echo $group['member_count']; ?></span>
            </a>
            <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
        
        <div class="groups-content">
          <?php if ($currentGroup): ?>
          <div class="content-header">
            <div>
              <h2><?php echo htmlspecialchars($currentGroup['name']); ?></h2>
              <p><?php echo $currentGroup['member_count']; ?> členů</p>
            </div>
            <div style="display: flex; align-items: center; gap: 12px;">
              <span class="group-pairing-badge"><?php echo htmlspecialchars($currentGroup['pairing_id']); ?></span>
              <div class="header-actions">
                <button class="btn-action" onclick="showEditGroupModal(<?php echo $currentGroup['id']; ?>, '<?php echo htmlspecialchars(addslashes($currentGroup['name'])); ?>', '<?php echo htmlspecialchars($currentGroup['color']); ?>')">
                  <i class="fas fa-pen"></i>
                </button>
                <button class="btn-action danger" onclick="showDeleteGroupModal(<?php echo $currentGroup['id']; ?>, '<?php echo htmlspecialchars(addslashes($currentGroup['name'])); ?>')">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
            </div>
          </div>
          
          <div class="members-section">
            <div class="members-header">
              <h4>Členové</h4>
              <button class="btn-add-member" onclick="showAddMemberModal(<?php echo $currentGroup['id']; ?>)">
                <i class="fas fa-plus"></i> Přidat
              </button>
            </div>
            
            <?php $members = $groupMembers[$currentGroup['id']] ?? []; ?>
            <?php if (empty($members)): ?>
            <div class="empty-state">
              <i class="fas fa-user-plus"></i>
              <h4>Zatím žádní členové</h4>
              <p>Přidejte členy z přátel nebo pomocí ID</p>
            </div>
            <?php else: ?>
            <div class="members-grid">
              <?php foreach ($members as $member): ?>
              <div class="member-card">
                <div class="member-avatar">
                  <?php echo strtoupper(substr($member['name'], 0, 1)); ?>
                </div>
                <div class="member-info">
                  <div class="member-name"><?php echo htmlspecialchars($member['name']); ?></div>
                  <div class="member-meta"><?php echo htmlspecialchars($member['pairing_id']); ?></div>
                </div>
                <form method="POST" style="margin: 0;">
                  <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                  <input type="hidden" name="group_id" value="<?php echo $currentGroup['id']; ?>">
                  <input type="hidden" name="member_id" value="<?php echo $member['user_id']; ?>">
                  <button type="submit" name="remove_member" class="member-remove" title="Odebrat" onclick="return confirm('Odebrat člena?')">
                    <i class="fas fa-times"></i>
                  </button>
                </form>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          
          <?php else: ?>
          <div class="empty-state" style="padding: 80px 20px;">
            <i class="fas fa-users" style="font-size: 50px;"></i>
            <h4>Vyberte skupinu</h4>
            <p>Skupiny slouží ke spolupráci s ostatními uživateli. Vyberte skupinu v levém panelu nebo vytvořte novou kliknutím na <strong>+</strong>.</p>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </main>
  
   
  <div class="modal-overlay" id="groupModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3 id="groupModalTitle">Nová skupina</h3>
        <p>Vytvořte skupinu pro organizaci přátel</p>
      </div>
      <form method="POST" id="groupForm">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="group_id" id="editGroupId" value="">
        <input type="text" name="group_name" id="groupNameInput" class="modal-input" placeholder="Název skupiny" required>
        <div class="color-picker-row">
          <div class="color-option active" style="background: #6b7280;" data-color="#6b7280"></div>
          <div class="color-option" style="background: #3b82f6;" data-color="#3b82f6"></div>
          <div class="color-option" style="background: #8b5cf6;" data-color="#8b5cf6"></div>
          <div class="color-option" style="background: #10b981;" data-color="#10b981"></div>
          <div class="color-option" style="background: #f59e0b;" data-color="#f59e0b"></div>
          <div class="color-option" style="background: #ef4444;" data-color="#ef4444"></div>
          <div class="color-option" style="background: #ec4899;" data-color="#ec4899"></div>
        </div>
        <input type="hidden" name="group_color" id="groupColorInput" value="#6b7280">
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideGroupModal()">Zrušit</button>
          <button type="submit" name="create_group" id="groupSubmitBtn" class="modal-btn modal-btn-primary">Vytvořit</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="deleteGroupModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Smazat skupinu</h3>
        <p>Opravdu chcete smazat "<span id="deleteGroupName"></span>"?</p>
      </div>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="group_id" id="deleteGroupIdInput">
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideDeleteGroupModal()">Zrušit</button>
          <button type="submit" name="delete_group" class="modal-btn modal-btn-danger">Smazat</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="addMemberModal">
    <div class="modal-content" style="max-width: 440px;">
      <div class="modal-header">
        <h3>Přidat člena</h3>
        <p>Vyberte z přátel nebo zadejte ID</p>
      </div>
      <form method="POST" id="addMemberForm" action="groups.php?group=<?php echo $currentGroupId; ?>">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="group_id" id="addMemberGroupId" value="<?php echo $currentGroupId; ?>">
        <input type="hidden" name="member_user_id" id="addMemberUserId" value="">
        <input type="hidden" name="add_member" value="1">
        
        <?php if (!empty($friends)): ?>
        <div class="friend-picker">
          <span class="friend-picker-label">Moji přátelé</span>
          <div class="friend-list-scroll">
            <?php foreach ($friends as $friend): 
              $isInGroup = in_array($friend['id'], $currentGroupMemberIds);
              $roleLabel = ($friend['role'] === 'teacher') ? 'Učitel' : 'Student';
              $roleClass = ($friend['role'] === 'teacher') ? 'role-teacher' : 'role-student';
            ?>
            <div class="friend-option <?php echo $isInGroup ? 'disabled' : ''; ?>" 
                 data-user-id="<?php echo $friend['id']; ?>"
                 <?php if (!$isInGroup): ?>onclick="selectFriend(<?php echo $friend['id']; ?>)"<?php endif; ?>>
              <div class="avatar"><?php echo strtoupper(substr($friend['name'], 0, 1)); ?></div>
              <div class="info">
                <div class="name"><?php echo htmlspecialchars($friend['name']); ?></div>
                <div class="meta">
                  <span class="id"><?php echo htmlspecialchars($friend['pairing_id']); ?></span>
                  <span class="role-badge <?php echo $roleClass; ?>"><?php echo $roleLabel; ?></span>
                </div>
              </div>
              <?php if ($isInGroup): ?>
              <span class="check"><i class="fas fa-check"></i></span>
              <?php else: ?>
              <span class="add-icon"><i class="fas fa-plus"></i></span>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        
        <div class="divider-or">nebo zadejte ID</div>
        <?php endif; ?>
        
        <input type="text" name="member_pairing_id" id="memberPairingIdInput" class="modal-input" placeholder="@ABC123" style="text-transform: uppercase; margin-bottom: 16px;">
        
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideAddMemberModal()">Zrušit</button>
          <button type="submit" name="add_member" class="modal-btn modal-btn-primary">Přidat</button>
        </div>
      </form>
    </div>
  </div>
  
  <script src="../assets/js/core/popper.min.js"></script>
  <script src="../assets/js/core/bootstrap.min.js"></script>
  <script src="../assets/js/material-dashboard.min.js?v=3.2.0"></script>
  
  <script>
    function showGroupModal() {
      document.getElementById('groupModalTitle').textContent = 'Nová skupina';
      document.getElementById('groupNameInput').value = '';
      document.getElementById('editGroupId').value = '';
      document.getElementById('groupSubmitBtn').textContent = 'Vytvořit';
      document.getElementById('groupSubmitBtn').name = 'create_group';
      selectColor('#6b7280');
      document.getElementById('groupModal').classList.add('active');
      setTimeout(() => document.getElementById('groupNameInput').focus(), 100);
    }
    
    function showEditGroupModal(id, name, color) {
      document.getElementById('groupModalTitle').textContent = 'Upravit skupinu';
      document.getElementById('groupNameInput').value = name;
      document.getElementById('editGroupId').value = id;
      document.getElementById('groupSubmitBtn').textContent = 'Uložit';
      document.getElementById('groupSubmitBtn').name = 'rename_group';
      selectColor(color);
      document.getElementById('groupModal').classList.add('active');
    }
    
    function hideGroupModal() {
      document.getElementById('groupModal').classList.remove('active');
    }
    
    document.querySelectorAll('.color-option').forEach(opt => {
      opt.addEventListener('click', () => selectColor(opt.dataset.color));
    });
    
    function selectColor(color) {
      document.querySelectorAll('.color-option').forEach(o => o.classList.remove('active'));
      document.querySelector(`.color-option[data-color="${color}"]`)?.classList.add('active');
      document.getElementById('groupColorInput').value = color;
    }
    
    function showDeleteGroupModal(id, name) {
      document.getElementById('deleteGroupName').textContent = name;
      document.getElementById('deleteGroupIdInput').value = id;
      document.getElementById('deleteGroupModal').classList.add('active');
    }
    
    function hideDeleteGroupModal() {
      document.getElementById('deleteGroupModal').classList.remove('active');
    }
    
    function showAddMemberModal(groupId) {
      document.getElementById('addMemberGroupId').value = groupId;
      document.getElementById('addMemberUserId').value = '';
      document.getElementById('memberPairingIdInput').value = '';
      document.querySelectorAll('.friend-option').forEach(o => o.classList.remove('selected'));
      document.getElementById('addMemberModal').classList.add('active');
    }
    
    function hideAddMemberModal() {
      document.getElementById('addMemberModal').classList.remove('active');
    }
    
    function selectFriend(userId) {
      var form = document.getElementById('addMemberForm');
      var userIdInput = document.getElementById('addMemberUserId');
      var pairingInput = document.getElementById('memberPairingIdInput');
      
      if (form && userIdInput) {
        userIdInput.value = userId;
        if (pairingInput) pairingInput.value = '';
        form.submit();
      }
    }
    
    document.querySelectorAll('.modal-overlay').forEach(modal => {
      modal.addEventListener('click', function(e) {
        if (e.target === this) this.classList.remove('active');
      });
    });
    
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('active'));
      }
    });
  </script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('groups');
?>
</body>
</html>
