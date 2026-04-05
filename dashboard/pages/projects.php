<?php
require_once __DIR__ . '/../includes/auth.php';

$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userRole = $_SESSION['user_role'];


require_once dirname(__DIR__, 3) . '/configDB_prelab.php';


function findComponentImage($compId) {
  $basePath = '../../components/';
  
  $possibleFiles = [
    $compId . '.svg',
    $compId . '.png',
    $compId . '-small.png',
  ];
  foreach ($possibleFiles as $file) {
    $fullPath = __DIR__ . '/../../components/' . $file;
    if (file_exists($fullPath)) {
      return $basePath . $file;
    }
  }
  return null;
}

$errorMessage = '';
$successMessage = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if ($csrfToken !== $_SESSION['csrf_token']) {
        $errorMessage = 'Neplatný CSRF token';
    } else {
        
        if (isset($_POST['create_folder'])) {
            $folderName = trim($_POST['folder_name'] ?? '');
            $folderColor = $_POST['folder_color'] ?? '#6b7280';
            
            if (empty($folderName)) {
                $errorMessage = 'Zadejte název složky';
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO layout_folders (user_id, name, color) VALUES (?, ?, ?)");
                    $stmt->execute([$userId, $folderName, $folderColor]);
                    $successMessage = 'Složka byla vytvořena';
                } catch (PDOException $e) {
                    $errorMessage = 'Chyba při vytváření složky: ' . $e->getMessage();
                }
            }
        }
        
        
        if (isset($_POST['delete_folder'])) {
            $folderId = (int)($_POST['folder_id'] ?? 0);
            try {
                
                try {
                    $stmt = $pdo->prepare("UPDATE saved_layouts SET folder_id = NULL WHERE folder_id = ? AND user_id = ?");
                    $stmt->execute([$folderId, $userId]);
                } catch (PDOException $e2) {
                    
                }
                
                $stmt = $pdo->prepare("DELETE FROM layout_folders WHERE id = ? AND user_id = ?");
                $stmt->execute([$folderId, $userId]);
                $successMessage = 'Složka byla smazána';
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při mazání složky';
            }
        }
        
        
        if (isset($_POST['move_layout'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            $folderId = $_POST['target_folder_id'] === '' ? null : (int)$_POST['target_folder_id'];
            try {
                $stmt = $pdo->prepare("UPDATE saved_layouts SET folder_id = ? WHERE id = ? AND user_id = ?");
                $stmt->execute([$folderId, $layoutId, $userId]);
                $successMessage = 'Layout byl přesunut';
            } catch (PDOException $e) {
                $errorMessage = 'Funkce složek není aktivní. Spusťte SQL migraci.';
            }
        }
        
        
        if (isset($_POST['duplicate_layout'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            try {
                $stmt = $pdo->prepare("SELECT * FROM saved_layouts WHERE id = ? AND user_id = ?");
                $stmt->execute([$layoutId, $userId]);
                $original = $stmt->fetch();
                
                if ($original) {
                    $newName = $original['name'] . ' (kopie)';
                    
                    $stmt = $pdo->prepare("INSERT INTO saved_layouts (name, description, user_id, author_name, layout_data) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$newName, $original['description'] ?? '', $userId, $userName, $original['layout_data']]);
                    $successMessage = 'Layout byl zduplikován';
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při duplikaci layoutu: ' . $e->getMessage();
            }
        }
        
        
        if (isset($_POST['duplicate_shared_layout'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            try {
                
                $checkStmt = $pdo->prepare("
                    SELECT sl.* FROM layout_shares ls
                    JOIN saved_layouts sl ON ls.layout_id = sl.id
                    WHERE ls.layout_id = ? AND ls.shared_with_user_id = ?
                ");
                $checkStmt->execute([$layoutId, $userId]);
                $original = $checkStmt->fetch();
                
                if ($original) {
                    $newName = $original['name'] . ' (sdíleno)';
                    $stmt = $pdo->prepare("INSERT INTO saved_layouts (name, description, user_id, author_name, layout_data) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$newName, $original['description'] ?? '', $userId, $userName, $original['layout_data']]);
                    $successMessage = 'Layout byl zkopírován do vašich aparatur';
                    
                    header('Location: projects.php');
                    exit;
                } else {
                    $errorMessage = 'Nemáte oprávnění kopírovat tento layout';
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při kopírování layoutu';
            }
        }
        
        
        if (isset($_POST['delete_layout'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            try {
                $stmt = $pdo->prepare("DELETE FROM saved_layouts WHERE id = ? AND user_id = ?");
                $stmt->execute([$layoutId, $userId]);
                $successMessage = 'Layout byl smazán';
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při mazání layoutu';
            }
        }
        
        
        if (isset($_POST['toggle_favorite'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            try {
                
                $stmt = $pdo->prepare("SELECT name FROM saved_layouts WHERE id = ? AND user_id = ?");
                $stmt->execute([$layoutId, $userId]);
                $layout = $stmt->fetch();
                
                if ($layout) {
                    $currentName = $layout['name'];
                    
                    if (strpos($currentName, '⭐ ') === 0) {
                        
                        $newName = substr($currentName, 4); 
                        $successMessage = 'Hvězdička byla odebrána';
                    } else {
                        
                        $newName = '⭐ ' . $currentName;
                        $successMessage = 'Layout označen hvězdičkou';
                    }
                    $stmt = $pdo->prepare("UPDATE saved_layouts SET name = ? WHERE id = ? AND user_id = ?");
                    $stmt->execute([$newName, $layoutId, $userId]);
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při označování hvězdičkou';
            }
        }
        
        
        if (isset($_POST['share_layout'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            $sharePairingId = strtoupper(trim($_POST['share_pairing_id'] ?? ''));
            
            
            if (!empty($sharePairingId) && $sharePairingId[0] !== '@') {
                $sharePairingId = '@' . $sharePairingId;
            }
            
            try {
                
                if (strpos($sharePairingId, '@G') === 0) {
                    
                    $groupStmt = $pdo->prepare("SELECT id, owner_user_id FROM user_groups WHERE UPPER(pairing_id) = ?");
                    $groupStmt->execute([$sharePairingId]);
                    $group = $groupStmt->fetch();
                    
                    if ($group) {
                        
                        $membersStmt = $pdo->prepare("SELECT user_id FROM user_group_members WHERE group_id = ?");
                        $membersStmt->execute([$group['id']]);
                        $members = $membersStmt->fetchAll();
                        
                        if (empty($members)) {
                            $errorMessage = 'Skupina nemá žádné členy';
                        } else {
                            $sharedCount = 0;
                            $alreadySharedCount = 0;
                            
                            foreach ($members as $member) {
                                $targetUserId = $member['user_id'];
                                
                                
                                if ($targetUserId == $userId) continue;
                                
                                
                                $checkStmt = $pdo->prepare("SELECT id FROM layout_shares WHERE layout_id = ? AND shared_with_user_id = ?");
                                $checkStmt->execute([$layoutId, $targetUserId]);
                                
                                if ($checkStmt->fetch()) {
                                    $alreadySharedCount++;
                                } else {
                                    
                                    $insertStmt = $pdo->prepare("INSERT INTO layout_shares (layout_id, owner_user_id, shared_with_user_id) VALUES (?, ?, ?)");
                                    $insertStmt->execute([$layoutId, $userId, $targetUserId]);
                                    $sharedCount++;
                                }
                            }
                            
                            if ($sharedCount > 0) {
                                $successMessage = "Layout byl sdílen s $sharedCount členy skupiny";
                                if ($alreadySharedCount > 0) {
                                    $successMessage .= " ($alreadySharedCount již mělo přístup)";
                                }
                            } elseif ($alreadySharedCount > 0) {
                                $errorMessage = 'Všichni členové skupiny již mají přístup k tomuto layoutu';
                            }
                        }
                    } else {
                        $errorMessage = 'Skupina s tímto ID nebyla nalezena';
                    }
                } else {
                    
                    $targetUserId = null;
                    
                    
                    if (!empty($sharePairingId)) {
                        $stmt = $pdo->prepare("SELECT id FROM users WHERE UPPER(pairing_id) = ?");
                        $stmt->execute([$sharePairingId]);
                        $user = $stmt->fetch();
                        if ($user) $targetUserId = $user['id'];
                    }
                    
                    if ($targetUserId && $targetUserId != $userId) {
                        
                        try {
                            $checkStmt = $pdo->prepare("SELECT id FROM layout_shares WHERE layout_id = ? AND shared_with_user_id = ?");
                            $checkStmt->execute([$layoutId, $targetUserId]);
                            if ($checkStmt->fetch()) {
                                $errorMessage = 'Layout již byl s tímto uživatelem sdílen';
                            } else {
                                
                                $stmt = $pdo->prepare("INSERT INTO layout_shares (layout_id, owner_user_id, shared_with_user_id) VALUES (?, ?, ?)");
                                $stmt->execute([$layoutId, $userId, $targetUserId]);
                                $successMessage = 'Layout byl úspěšně sdílen';
                            }
                        } catch (PDOException $e2) {
                            
                            $errorMessage = 'Funkce sdílení vyžaduje vytvoření tabulky layout_shares v databázi';
                        }
                    } elseif ($targetUserId == $userId) {
                        $errorMessage = 'Nemůžete sdílet layout sám se sebou';
                    } else {
                        $errorMessage = 'Uživatel s tímto párovacím ID nebyl nalezen';
                    }
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při sdílení layoutu';
            }
        }
        
        
        if (isset($_POST['unshare_layout'])) {
            $shareId = (int)($_POST['share_id'] ?? 0);
            try {
                
                $stmt = $pdo->prepare("DELETE FROM layout_shares WHERE id = ? AND owner_user_id = ?");
                $stmt->execute([$shareId, $userId]);
                if ($stmt->rowCount() > 0) {
                    $successMessage = 'Sdílení bylo zrušeno';
                }
            } catch (PDOException $e) {
                $errorMessage = 'Chyba při rušení sdílení';
            }
        }
        
        
        if (isset($_POST['edit_layout'])) {
            $layoutId = (int)($_POST['layout_id'] ?? 0);
            $layoutName = trim($_POST['layout_name'] ?? '');
            $layoutDescription = trim($_POST['layout_description'] ?? '');
            $bgColor = trim($_POST['bg_color'] ?? '');
            
            if (empty($layoutName)) {
                $errorMessage = 'Zadejte název layoutu';
            } else {
                try {
                    
                    try {
                        $stmt = $pdo->prepare("UPDATE saved_layouts SET name = ?, description = ?, bg_color = ? WHERE id = ? AND user_id = ?");
                        $stmt->execute([$layoutName, $layoutDescription, $bgColor, $layoutId, $userId]);
                    } catch (PDOException $e2) {
                        
                        $stmt = $pdo->prepare("UPDATE saved_layouts SET name = ?, description = ? WHERE id = ? AND user_id = ?");
                        $stmt->execute([$layoutName, $layoutDescription, $layoutId, $userId]);
                    }
                    $successMessage = 'Layout byl aktualizován';
                } catch (PDOException $e) {
                    $errorMessage = 'Chyba při aktualizaci layoutu';
                }
            }
        }
        
        
        if (isset($_POST['rename_folder'])) {
            $folderId = (int)($_POST['folder_id'] ?? 0);
            $folderName = trim($_POST['folder_name'] ?? '');
            $folderColor = $_POST['folder_color'] ?? '#6b7280';
            
            if (!empty($folderName)) {
                try {
                    $stmt = $pdo->prepare("UPDATE layout_folders SET name = ?, color = ? WHERE id = ? AND user_id = ?");
                    $stmt->execute([$folderName, $folderColor, $folderId, $userId]);
                    $successMessage = 'Složka byla aktualizována';
                } catch (PDOException $e) {
                    $errorMessage = 'Chyba při aktualizaci složky';
                }
            }
        }
    }
}


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];


try {
    $foldersStmt = $pdo->prepare("SELECT * FROM layout_folders WHERE user_id = ? ORDER BY name");
    $foldersStmt->execute([$userId]);
    $folders = $foldersStmt->fetchAll();
} catch (PDOException $e) {
    
    $folders = [];
}


$currentView = $_GET['view'] ?? 'all'; 


try {
    
    $layoutsStmt = $pdo->prepare("
        SELECT * FROM saved_layouts 
        WHERE user_id = ? 
        ORDER BY updated_at DESC
    ");
    $layoutsStmt->execute([$userId]);
    $layouts = $layoutsStmt->fetchAll();
} catch (PDOException $e) {
    $layouts = [];
    $errorMessage = 'Chyba při načítání layoutů: ' . $e->getMessage();
}


$sharedLayouts = [];
if ($currentView === 'shared') {
    try {
        $sharedStmt = $pdo->prepare("
            SELECT sl.*, ls.owner_user_id, ls.created_at as shared_at, u.name as owner_name
            FROM layout_shares ls
            JOIN saved_layouts sl ON ls.layout_id = sl.id
            JOIN users u ON ls.owner_user_id = u.id
            WHERE ls.shared_with_user_id = ?
            ORDER BY ls.created_at DESC
        ");
        $sharedStmt->execute([$userId]);
        $sharedLayouts = $sharedStmt->fetchAll();
    } catch (PDOException $e) {
        
        $sharedLayouts = [];
    }
}


$currentFolder = isset($_GET['folder']) ? (int)$_GET['folder'] : null;

if ($currentView === 'favorites') {
    
    $filteredLayouts = array_filter($layouts, function($l) {
        return strpos($l['name'], '⭐') !== false;
    });
} elseif ($currentView === 'shared') {
    
    $filteredLayouts = $sharedLayouts;
} else {
    
    $filteredLayouts = array_filter($layouts, function($l) use ($currentFolder) {
        if ($currentFolder === null) {
            return true; 
        } elseif ($currentFolder === 0) {
            return !isset($l['folder_id']) || $l['folder_id'] === null; 
        } else {
            return isset($l['folder_id']) && $l['folder_id'] == $currentFolder;
        }
    });
}


$currentFolderData = null;
if ($currentFolder && $currentFolder > 0) {
    foreach ($folders as $f) {
        if ($f['id'] == $currentFolder) {
            $currentFolderData = $f;
            break;
        }
    }
}


$folderCounts = [];
foreach ($layouts as $l) {
    $fid = isset($l['folder_id']) ? $l['folder_id'] : 0;
    if ($fid === null) $fid = 0;
    $folderCounts[$fid] = ($folderCounts[$fid] ?? 0) + 1;
}


$favoritesCount = 0;
foreach ($layouts as $l) {
    if (strpos($l['name'], '⭐') !== false) {
        $favoritesCount++;
    }
}


$sharedCount = 0;
try {
    $sharedCountStmt = $pdo->prepare("SELECT COUNT(*) FROM layout_shares WHERE shared_with_user_id = ?");
    $sharedCountStmt->execute([$userId]);
    $sharedCount = (int)$sharedCountStmt->fetchColumn();
} catch (PDOException $e) {
    $sharedCount = 0;
}


$myShares = [];
try {
    $mySharesStmt = $pdo->prepare("
        SELECT ls.id as share_id, ls.layout_id, ls.shared_with_user_id, 
               u.name as shared_with_name, u.pairing_id as shared_with_pairing_id,
               sl.name as layout_name
        FROM layout_shares ls
        JOIN users u ON ls.shared_with_user_id = u.id
        JOIN saved_layouts sl ON ls.layout_id = sl.id
        WHERE ls.owner_user_id = ?
        ORDER BY ls.created_at DESC
    ");
    $mySharesStmt->execute([$userId]);
    $myShares = $mySharesStmt->fetchAll();
} catch (PDOException $e) {
    $myShares = [];
}
?>
<!DOCTYPE html>
<html lang="cs">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <link rel="apple-touch-icon" sizes="76x76" href="../assets/img/apple-icon.png">
  <link rel="icon" type="image/png" href="../../logo.png">
  <title>Moje aparatury | PRELAB</title>
  <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
  <link href="../assets/css/nucleo-icons.css" rel="stylesheet" />
  <link href="../assets/css/nucleo-svg.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet" />
  <style>
    * { font-family: 'Inter', sans-serif; }
    
    .projects-container {
      display: grid;
      grid-template-columns: 280px 1fr;
      gap: 24px;
      min-height: calc(100vh - 180px);
    }
    
     
    .folders-sidebar {
      background: white;
      border-radius: 16px;
      padding: 20px;
      box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
      height: fit-content;
      position: sticky;
      top: 24px;
    }
    
    .sidebar-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 16px;
    }
    
    .sidebar-title {
      font-size: 14px;
      font-weight: 600;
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
      text-decoration: none;
    }
    
    .btn-create-class:hover {
      background: #000;
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
      color: white;
    }
    
    .btn-new-folder {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      border: none;
      background: #f5f5f5;
      color: #666;
      cursor: pointer;
      transition: all 0.2s;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    
    .btn-new-folder:hover {
      background: #1a1a1a;
      color: white;
    }
    
    .folder-list {
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    
    .folder-item {
      display: flex;
      align-items: center;
      padding: 10px 12px;
      border-radius: 10px;
      cursor: pointer;
      transition: all 0.15s;
      text-decoration: none;
      color: #333;
      position: relative;
    }
    
    .folder-item:hover {
      background: #f5f5f5;
    }
    
    .folder-item.active {
      background: #1a1a1a;
      color: white;
    }
    
    .folder-item.active .folder-count {
      background: rgba(255,255,255,0.2);
      color: white;
    }
    
    .folder-icon {
      width: 28px;
      height: 28px;
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-right: 10px;
      font-size: 14px;
    }
    
    .folder-name {
      flex: 1;
      font-size: 14px;
      font-weight: 500;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .folder-count {
      background: #f0f0f0;
      padding: 2px 8px;
      border-radius: 10px;
      font-size: 11px;
      font-weight: 600;
      color: #666;
    }
    
    .folder-actions {
      position: absolute;
      right: 8px;
      display: none;
      gap: 4px;
    }
    
    .folder-item:hover .folder-actions {
      display: flex;
    }
    
    .folder-item.active .folder-actions {
      display: flex;
    }
    
    .folder-action-btn {
      width: 24px;
      height: 24px;
      border: none;
      background: rgba(0,0,0,0.1);
      border-radius: 4px;
      cursor: pointer;
      font-size: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: inherit;
      opacity: 0.7;
    }
    
    .folder-action-btn:hover {
      opacity: 1;
      background: rgba(0,0,0,0.2);
    }
    
    .folder-divider {
      height: 1px;
      background: #f0f0f0;
      margin: 12px 0;
    }
    
     
    .layouts-content {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }
    
    .content-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    
    .content-title-section h2 {
      font-size: 24px;
      font-weight: 700;
      color: #1a1a1a;
      margin-bottom: 4px;
    }
    
    .content-title-section p {
      font-size: 14px;
      color: #666;
    }
    
    .btn-new-layout {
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
      text-decoration: none;
    }
    
    .btn-new-layout:hover {
      background: #000;
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
      color: white;
    }
    
    .btn-new-layout-small {
      background: #1a1a1a;
      color: white;
      border: none;
      padding: 8px 14px;
      border-radius: 8px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      text-decoration: none;
    }
    
    .btn-new-layout-small:hover {
      background: #333;
      color: white;
    }
    
     
    .layouts-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 16px;
    }
    
    .layout-card {
      background: white;
      border-radius: 16px;
      overflow: visible;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
      transition: all 0.2s;
      cursor: pointer;
      position: relative;
      z-index: 1;
    }
    
    .layout-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 12px 32px rgba(0, 0, 0, 0.12);
      z-index: 100;
    }
    
    .layout-card:has(.dropdown-menu.active) {
      z-index: 1000;
    }
    
    .layout-preview {
      height: 140px;
      background: #f8f9fa;
      display: flex;
      align-items: stretch;
      justify-content: stretch;
      position: relative;
      cursor: pointer;
      border-bottom: 1px solid #e5e5e5;
      border-radius: 16px 16px 0 0;
      overflow: hidden;
      padding: 0;
    }
    
    .layout-preview:hover {
      background: #f0f2f5;
    }
    
     
    .inventory-grid {
      display: grid;
      grid-template-columns: repeat(6, 1fr);
      grid-template-rows: repeat(3, 1fr);
      gap: 1px;
      background: #e5e5e5;
      width: 100%;
      height: 100%;
    }
    
    .inventory-slot {
      background: #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
      padding: 4px;
    }
    
    .inventory-slot.filled {
      background: #ffffff;
    }
    
    .inventory-slot.empty {
      background: #fafafa;
    }
    
    .inventory-grid .inventory-slot img {
      max-width: 100%;
      max-height: 100%;
      width: auto;
      height: auto;
      object-fit: contain;
      object-position: center center;
      display: block;
    }
    
    .inventory-slot .slot-count {
      position: absolute;
      bottom: 2px;
      right: 3px;
      font-size: 10px;
      font-weight: 700;
      color: #1a1a1a;
      background: rgba(255,255,255,0.9);
      padding: 1px 4px;
      border-radius: 8px;
      line-height: 1;
      box-shadow: 0 1px 2px rgba(0,0,0,0.1);
    }
    
     
    .inventory-slot .empty-icon {
      font-size: 14px;
      opacity: 0.15;
    }
    
     
    .mini-workspace {
      position: relative;
      width: 100%;
      height: 100%;
      overflow: hidden;
    }
    
    .mini-component {
      position: absolute;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: transform 0.2s ease;
    }
    
    .mini-component img {
      max-width: 100%;
      max-height: 100%;
      object-fit: contain;
      filter: drop-shadow(0 1px 2px rgba(0,0,0,0.1));
    }
    
    .layout-card:hover .mini-component {
      transform: scale(1.05);
    }
    
     
    .preview-components {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      justify-content: center;
      align-items: center;
      padding: 10px;
    }
    
    .component-icon-bubble {
      width: 44px;
      height: 44px;
      background: white;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 22px;
      box-shadow: 0 2px 8px rgba(0,0,0,0.08);
      transition: all 0.2s;
    }
    
    .component-icon-bubble.component-img-bubble {
      padding: 4px;
      overflow: hidden;
    }
    
    .component-icon-bubble.component-img-bubble img {
      width: 100%;
      height: 100%;
      object-fit: contain;
    }
    
    .layout-card:hover .component-icon-bubble {
      transform: scale(1.1);
      box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    
    .preview-count-badge {
      position: absolute;
      bottom: 6px;
      right: 6px;
      background: rgba(26, 26, 26, 0.85);
      color: #fff;
      padding: 3px 8px;
      border-radius: 10px;
      font-size: 10px;
      font-weight: 600;
      backdrop-filter: blur(4px);
    }
    
    .preview-placeholder {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 10px;
    }
    
    .preview-placeholder i {
      font-size: 48px;
      color: #94a3b8;
    }
    
    .preview-placeholder span {
      font-size: 11px;
      color: #94a3b8;
      font-weight: 500;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .layout-preview img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    
    .layout-info {
      padding: 14px 16px;
    }
    
    .layout-info-top {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 8px;
    }
    
    .layout-name-wrap {
      flex: 1;
      min-width: 0;
      cursor: pointer;
    }
    
    .layout-name {
      font-size: 15px;
      font-weight: 600;
      color: #1a1a1a;
      margin-bottom: 4px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .layout-meta {
      font-size: 12px;
      color: #666;
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .layout-meta span {
      display: flex;
      align-items: center;
      gap: 4px;
    }
    
    .layout-actions {
      position: relative;
    }
    
    .layout-action-btn {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      border: none;
      background: #f5f5f5;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.15s;
      color: #666;
    }
    
    .layout-action-btn:hover {
      background: #e5e5e5;
      color: #333;
    }
    
     
    .dropdown-menu {
      position: absolute;
      top: calc(100% + 4px);
      right: 0;
      background: white;
      border-radius: 12px;
      box-shadow: 0 8px 32px rgba(0,0,0,0.25);
      min-width: 180px;
      z-index: 9999;
      display: none;
      border: 1px solid #e5e5e5;
    }
    
    .dropdown-menu.active {
      display: block;
    }
    
    .dropdown-item {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 12px 16px;
      font-size: 13px;
      color: #333;
      cursor: pointer;
      transition: background 0.15s;
      border: none;
      background: none;
      width: 100%;
      text-align: left;
    }
    
    .dropdown-item:hover {
      background: #f5f5f5;
    }
    
    .dropdown-item.danger {
      color: #dc2626;
    }
    
    .dropdown-item.danger:hover {
      background: #fef2f2;
    }
    
    .dropdown-divider {
      height: 1px;
      background: #f0f0f0;
      margin: 4px 0;
    }
    
     
    .empty-state {
      text-align: center;
      padding: 48px 32px;
      background: white;
      border-radius: 16px;
    }
    
    .empty-state i {
      font-size: 48px;
      color: #e0e0e0;
      margin-bottom: 16px;
    }
    
    .empty-state h4 {
      font-size: 17px;
      font-weight: 600;
      color: #333;
      margin-bottom: 6px;
    }
    
    .empty-state p {
      font-size: 13px;
      color: #999;
      margin-bottom: 20px;
    }
    
     
    .modal-overlay {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      backdrop-filter: blur(4px);
      z-index: 10000;
      align-items: center;
      justify-content: center;
    }
    
    .modal-overlay.active {
      display: flex;
    }
    
    .modal-overlay .modal-content {
      background: white;
      padding: 32px;
      border-radius: 20px;
      max-width: 480px;
      width: 90%;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
      animation: slideUp 0.3s ease;
      display: block;
    }
    
    @keyframes slideUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .modal-overlay .modal-header {
      margin-bottom: 24px;
      display: block;
    }
    
    .modal-overlay .modal-header h3 {
      display: block !important;
      font-size: 20px !important;
      font-weight: 700 !important;
      color: #1a1a1a !important;
      margin: 0 0 8px 0 !important;
      padding: 0 !important;
    }
    
    .modal-overlay .modal-header p {
      display: block !important;
      font-size: 14px !important;
      color: #666 !important;
      margin: 0 !important;
      padding: 0 !important;
    }
    
    .modal-overlay .modal-input {
      width: 100%;
      padding: 14px 16px;
      border: 2px solid #e5e5e5;
      border-radius: 12px;
      font-size: 15px;
      margin-bottom: 16px;
      transition: border-color 0.2s;
    }
    
    .modal-input:focus {
      outline: none;
      border-color: #333;
    }
    
    .modal-textarea {
      width: 100%;
      padding: 14px 16px;
      border: 2px solid #e5e5e5;
      border-radius: 12px;
      font-size: 15px;
      margin-bottom: 16px;
      min-height: 100px;
      resize: vertical;
      font-family: inherit;
    }
    
    .modal-textarea:focus {
      outline: none;
      border-color: #333;
    }
    
    .color-picker-row {
      display: flex;
      gap: 8px;
      margin-bottom: 16px;
    }
    
    .color-option {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      cursor: pointer;
      border: 3px solid transparent;
      transition: all 0.15s;
    }
    
    .color-option:hover, .color-option.active {
      transform: scale(1.1);
      border-color: #1a1a1a;
    }
    
    .modal-buttons {
      display: flex;
      gap: 12px;
      margin-top: 24px;
    }
    
    .modal-btn {
      flex: 1;
      padding: 14px 20px;
      border-radius: 12px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      border: none;
    }
    
    .modal-btn-primary {
      background: #1a1a1a;
      color: white;
    }
    
    .modal-btn-primary:hover {
      background: #000;
    }
    
    .modal-btn-secondary {
      background: #f5f5f5;
      color: #666;
    }
    
    .modal-btn-secondary:hover {
      background: #e5e5e5;
    }
    
    .modal-btn-danger {
      background: #dc2626;
      color: white;
    }
    
    .modal-btn-danger:hover {
      background: #b91c1c;
    }
    
     
    .folder-select-list {
      max-height: 250px;
      overflow-y: auto;
      margin-bottom: 16px;
    }
    
    .folder-select-item {
      display: flex;
      align-items: center;
      padding: 12px;
      border-radius: 10px;
      cursor: pointer;
      transition: background 0.15s;
      gap: 10px;
    }
    
    .folder-select-item:hover {
      background: #f5f5f5;
    }
    
    .folder-select-item.selected {
      background: #1a1a1a;
      color: white;
    }
    
    .folder-select-item input[type="radio"] {
      display: none;
    }
    
     
    @media (max-width: 992px) {
      .projects-container {
        grid-template-columns: 1fr;
      }
      
      .folders-sidebar {
        position: relative;
        top: 0;
      }
      
      .folder-list {
        flex-direction: row;
        flex-wrap: wrap;
        gap: 8px;
      }
      
      .folder-item {
        padding: 8px 12px;
      }
      
      .folder-divider {
        display: none;
      }
    }
  </style>
</head>

<body class="g-sidenav-show bg-gray-100">
  <?php 
  
  if ($currentView === 'favorites') {
      $currentPage = 'favorites';
  } elseif ($currentView === 'shared') {
      $currentPage = 'shared';
  } else {
      $currentPage = 'layouts';
  }
  include __DIR__ . '/../includes/sidebar.php'; 
  ?>
  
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
        <strong>Hotovo!</strong> <?php echo htmlspecialchars($successMessage); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
      <?php endif; ?>
      
      <div class="row mb-4">
        <div class="col-12">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h4 class="font-weight-bolder mb-0">Moje aparatury</h4>
              <p class="text-sm mb-0 text-secondary">Správa uložených aparatur</p>
            </div>
            <div class="d-flex gap-2">
              <a href="../../lab/workspace.php" class="btn-create-class" style="background: #10b981;">
                <i class="fas fa-flask"></i>
                Otevřít laboratoř
              </a>
            </div>
          </div>
        </div>
      </div>
      
      <div class="projects-container">
         
        <div class="folders-sidebar">
          <div class="sidebar-header">
            <span class="sidebar-title">Složky</span>
            <button class="btn-new-folder" onclick="showFolderModal()" title="Nová složka">
              <i class="fas fa-plus"></i>
            </button>
          </div>
          
          <div class="folder-list">
            <a href="projects.php" class="folder-item <?php echo $currentView === 'all' && $currentFolder === null ? 'active' : ''; ?>">
              <div class="folder-icon" style="background: #f0f0f0; color: #666;">
                <i class="fas fa-layer-group"></i>
              </div>
              <span class="folder-name">Všechny aparatury</span>
              <span class="folder-count"><?php echo count($layouts); ?></span>
            </a>
            
            <a href="projects.php?folder=0" class="folder-item <?php echo $currentView === 'all' && $currentFolder === 0 ? 'active' : ''; ?>">
              <div class="folder-icon" style="background: #e5e5e5; color: #666;">
                <i class="fas fa-inbox"></i>
              </div>
              <span class="folder-name">Nezařazené</span>
              <span class="folder-count"><?php echo $folderCounts[0] ?? 0; ?></span>
            </a>
            
            <a href="projects.php?view=favorites" class="folder-item <?php echo $currentView === 'favorites' ? 'active' : ''; ?>">
              <div class="folder-icon" style="background: #fef3c7; color: #f59e0b;">
                <i class="fas fa-star"></i>
              </div>
              <span class="folder-name">S hvězdičkou</span>
              <span class="folder-count"><?php echo $favoritesCount; ?></span>
            </a>
            
            <a href="projects.php?view=shared" class="folder-item <?php echo $currentView === 'shared' ? 'active' : ''; ?>">
              <div class="folder-icon" style="background: #dbeafe; color: #3b82f6;">
                <i class="fas fa-users"></i>
              </div>
              <span class="folder-name">Sdíleno se mnou</span>
              <span class="folder-count"><?php echo $sharedCount; ?></span>
            </a>
            
            <div class="folder-divider"></div>
            
            <?php foreach ($folders as $folder): ?>
            <a href="projects.php?folder=<?php echo $folder['id']; ?>" 
               class="folder-item <?php echo $currentView === 'all' && $currentFolder == $folder['id'] ? 'active' : ''; ?>"
               data-folder-id="<?php echo $folder['id']; ?>">
              <div class="folder-icon" style="background: <?php echo htmlspecialchars($folder['color']); ?>20; color: <?php echo htmlspecialchars($folder['color']); ?>;">
                <i class="fas fa-folder"></i>
              </div>
              <span class="folder-name"><?php echo htmlspecialchars($folder['name']); ?></span>
              <span class="folder-count"><?php echo $folderCounts[$folder['id']] ?? 0; ?></span>
              <div class="folder-actions" onclick="event.preventDefault(); event.stopPropagation();">
                <button class="folder-action-btn" onclick="showEditFolderModal(<?php echo $folder['id']; ?>, '<?php echo htmlspecialchars(addslashes($folder['name'])); ?>', '<?php echo htmlspecialchars($folder['color']); ?>')" title="Upravit">
                  <i class="fas fa-pen"></i>
                </button>
                <button class="folder-action-btn" onclick="showDeleteFolderModal(<?php echo $folder['id']; ?>, '<?php echo htmlspecialchars(addslashes($folder['name'])); ?>')" title="Smazat">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
            </a>
            <?php endforeach; ?>
          </div>
        </div>
        
         
        <div class="layouts-content">
          <div class="content-header">
            <div class="content-title-section">
              <?php 
              if ($currentView === 'favorites') {
                  $pageTitle = '⭐ S hvězdičkou';
              } elseif ($currentView === 'shared') {
                  $pageTitle = '👁 Sdíleno se mnou';
              } elseif ($currentFolderData) {
                  $pageTitle = htmlspecialchars($currentFolderData['name']);
              } elseif ($currentFolder === 0) {
                  $pageTitle = 'Nezařazené';
              } else {
                  $pageTitle = 'Moje aparatury';
              }
              ?>
              <h2><?php echo $pageTitle; ?></h2>
              <p><?php echo count($filteredLayouts); ?> aparatur</p>
            </div>
            <a href="../../lab/workspace.php" class="btn-new-layout">
              <i class="fas fa-plus"></i>
              Nová aparatura
            </a>
          </div>
          
          <?php if (empty($filteredLayouts)): ?>
          <div class="empty-state">
            <i class="material-symbols-rounded">science</i>
            <h4><?php echo $currentFolder !== null ? 'Prázdná složka' : 'Žádné aparatury'; ?></h4>
            <p><?php echo $currentFolder !== null ? 'V této složce nejsou žádné aparatury.' : 'Svou první aparaturu sestavíte v Laboratoři – přetáhněte komponenty z katalogu na pracovní plochu, propojte je a uložte. Zde ji pak najdete mezi svými aparaturami.'; ?></p>

          </div>
          <?php else: ?>
          <div class="layouts-grid">
            <?php foreach ($filteredLayouts as $layout): 
              
              $componentCount = 0;
              $components = [];
              
              if (!empty($layout['layout_data'])) {
                $layoutData = json_decode($layout['layout_data'], true);
                
                
                if (isset($layoutData['components']) && is_array($layoutData['components'])) {
                  $componentCount = count($layoutData['components']);
                  foreach ($layoutData['components'] as $instanceId => $comp) {
                    $compId = $comp['ref'] ?? '';
                    if (!empty($compId)) {
                      $components[] = [
                        'id' => $compId,
                        'img' => findComponentImage($compId)
                      ];
                    }
                  }
                }
              }
              
              $hasComponents = count($components) > 0;
              $isSharedLayout = $currentView === 'shared';
            ?>
            <div class="layout-card" data-layout-id="<?php echo $layout['id']; ?>">
              <div class="layout-preview" onclick="window.location.href='../../lab/workspace.php?layout=<?php echo $layout['id']; ?><?php echo $isSharedLayout ? '&readonly=1' : ''; ?>'">
                <div class="inventory-grid">
                  <?php 
                  
                  $totalSlots = 18;
                  
                  
                  $componentCounts = [];
                  foreach ($components as $comp) {
                    $key = $comp['id'];
                    if (!isset($componentCounts[$key])) {
                      $componentCounts[$key] = ['comp' => $comp, 'count' => 0];
                    }
                    $componentCounts[$key]['count']++;
                  }
                  
                  $uniqueComponents = array_values($componentCounts);
                  $displayUnique = array_slice($uniqueComponents, 0, $totalSlots);
                  
                  for ($i = 0; $i < $totalSlots; $i++): 
                    if (isset($displayUnique[$i])):
                      $comp = $displayUnique[$i]['comp'];
                      $count = $displayUnique[$i]['count'];
                  ?>
                  <div class="inventory-slot filled">
                    <?php if ($comp['img']): ?>
                    <img src="<?php echo htmlspecialchars($comp['img']); ?>" alt="<?php echo htmlspecialchars($comp['id']); ?>">
                    <?php else: ?>
                    <span class="empty-icon">⚗️</span>
                    <?php endif; ?>
                    <?php if ($count > 1): ?>
                    <span class="slot-count"><?php echo $count; ?></span>
                    <?php endif; ?>
                  </div>
                  <?php else: ?>
                  <div class="inventory-slot empty"></div>
                  <?php endif; ?>
                  <?php endfor; ?>
                </div>
                <?php if (count($uniqueComponents) > 18): ?>
                <div class="preview-count-badge">+<?php echo count($uniqueComponents) - 18; ?></div>
                <?php endif; ?>
              </div>
              <div class="layout-info">
                <div class="layout-info-top">
                  <div class="layout-name-wrap" onclick="window.location.href='../../lab/workspace.php?layout=<?php echo $layout['id']; ?><?php echo $isSharedLayout ? '&readonly=1' : ''; ?>'">
                    <div class="layout-name"><?php echo htmlspecialchars($layout['name']); ?></div>
                    <div class="layout-meta">
                      <?php if ($isSharedLayout && isset($layout['owner_name'])): ?>
                      <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($layout['owner_name']); ?></span>
                      <?php else: ?>
                      <span><i class="fas fa-clock"></i> <?php echo date('j.n.Y H:i', strtotime($layout['updated_at'])); ?></span>
                      <?php endif; ?>
                      <?php if ($componentCount > 0): ?>
                      <span><i class="fas fa-cubes"></i> <?php echo $componentCount; ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                  <div class="layout-actions">
                    <button class="layout-action-btn" onclick="event.stopPropagation(); toggleLayoutMenu(<?php echo $layout['id']; ?>)" title="Možnosti">
                      <i class="fas fa-ellipsis-v"></i>
                    </button>
                    <div class="dropdown-menu" id="menu-<?php echo $layout['id']; ?>">
                      <?php if ($isSharedLayout): ?>
                       
                      <button class="dropdown-item" onclick="event.stopPropagation(); window.location.href='../../lab/workspace.php?layout=<?php echo $layout['id']; ?>&readonly=1'">
                        <i class="fas fa-eye"></i> Zobrazit
                      </button>
                      <button class="dropdown-item" onclick="event.stopPropagation(); duplicateSharedLayout(<?php echo $layout['id']; ?>)">
                        <i class="fas fa-copy"></i> Duplikovat k sobě
                      </button>
                      <?php else: ?>
                       
                      <button class="dropdown-item" onclick="event.stopPropagation(); window.location.href='../../lab/workspace.php?layout=<?php echo $layout['id']; ?>'">
                        <i class="fas fa-external-link-alt"></i> Otevřít
                      </button>
                      <?php 
                      $hasStar = strpos($layout['name'], '⭐') !== false;
                      ?>
                      <button class="dropdown-item" onclick="event.stopPropagation(); toggleFavorite(<?php echo $layout['id']; ?>)">
                        <i class="fas fa-star"<?php echo $hasStar ? ' style="color: #f59e0b;"' : ''; ?>></i> <?php echo $hasStar ? 'Odebrat hvězdičku' : 'Označit hvězdičkou'; ?>
                      </button>
                      <button class="dropdown-item" onclick="event.stopPropagation(); showEditLayoutModal(<?php echo $layout['id']; ?>, '<?php echo htmlspecialchars(addslashes($layout['name'])); ?>', '<?php echo htmlspecialchars(addslashes($layout['description'] ?? '')); ?>')">
                        <i class="fas fa-pen"></i> Upravit
                      </button>
                      <button class="dropdown-item" onclick="event.stopPropagation(); showShareModal(<?php echo $layout['id']; ?>, '<?php echo htmlspecialchars(addslashes($layout['name'])); ?>')">
                        <i class="fas fa-share-alt"></i> Sdílet
                      </button>
                      <button class="dropdown-item" onclick="event.stopPropagation(); showMoveModal(<?php echo $layout['id']; ?>, '<?php echo htmlspecialchars(addslashes($layout['name'])); ?>')">
                        <i class="fas fa-folder"></i> Přesunout
                      </button>
                      <button class="dropdown-item" onclick="event.stopPropagation(); duplicateLayout(<?php echo $layout['id']; ?>)">
                        <i class="fas fa-copy"></i> Duplikovat
                      </button>
                      <div class="dropdown-divider"></div>
                      <button class="dropdown-item danger" onclick="event.stopPropagation(); showDeleteLayoutModal(<?php echo $layout['id']; ?>, '<?php echo htmlspecialchars(addslashes($layout['name'])); ?>')">
                        <i class="fas fa-trash"></i> Smazat
                      </button>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </main>
  
   
  <div class="modal-overlay" id="folderModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3 id="folderModalTitle">Nová složka</h3>
        <p>Zadejte název a vyberte barvu</p>
      </div>
      <form method="POST" id="folderForm">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="folder_id" id="editFolderId" value="">
        <input type="text" name="folder_name" id="folderNameInput" class="modal-input" placeholder="Název složky" required>
        <div class="color-picker-row">
          <div class="color-option active" style="background: #6b7280;" data-color="#6b7280"></div>
          <div class="color-option" style="background: #3b82f6;" data-color="#3b82f6"></div>
          <div class="color-option" style="background: #8b5cf6;" data-color="#8b5cf6"></div>
          <div class="color-option" style="background: #10b981;" data-color="#10b981"></div>
          <div class="color-option" style="background: #f59e0b;" data-color="#f59e0b"></div>
          <div class="color-option" style="background: #ef4444;" data-color="#ef4444"></div>
          <div class="color-option" style="background: #ec4899;" data-color="#ec4899"></div>
        </div>
        <input type="hidden" name="folder_color" id="folderColorInput" value="#6b7280">
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideFolderModal()">Zrušit</button>
          <button type="submit" name="create_folder" id="folderSubmitBtn" class="modal-btn modal-btn-primary">Vytvořit</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="deleteFolderModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Smazat složku</h3>
        <p>Opravdu chcete smazat složku "<span id="deleteFolderName"></span>"?</p>
      </div>
      <p style="font-size: 14px; color: #666; margin-bottom: 16px;">
        <i class="fas fa-info-circle"></i> Layouty ve složce nebudou smazány, pouze přesunuty do nezařazených.
      </p>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="folder_id" id="deleteFolderIdInput">
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideDeleteFolderModal()">Zrušit</button>
          <button type="submit" name="delete_folder" class="modal-btn modal-btn-danger">Smazat</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="editLayoutModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Upravit layout</h3>
        <p>Změňte název a popis aparatury</p>
      </div>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="layout_id" id="editLayoutId">
        <input type="text" name="layout_name" id="editLayoutName" class="modal-input" placeholder="Název layoutu" required>
        <textarea name="layout_description" id="editLayoutDescription" class="modal-textarea" placeholder="Popis (volitelný)"></textarea>
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideEditLayoutModal()">Zrušit</button>
          <button type="submit" name="edit_layout" class="modal-btn modal-btn-primary">Uložit</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="deleteLayoutModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Smazat layout</h3>
        <p>Opravdu chcete smazat layout "<span id="deleteLayoutName"></span>"?</p>
      </div>
      <p style="font-size: 14px; color: #666; margin-bottom: 16px;">
        <i class="fas fa-exclamation-triangle" style="color: #f59e0b;"></i> Tato akce je nevratná.
      </p>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="layout_id" id="deleteLayoutIdInput">
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideDeleteLayoutModal()">Zrušit</button>
          <button type="submit" name="delete_layout" class="modal-btn modal-btn-danger">Smazat</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="shareModal">
    <div class="modal-content" style="max-width: 480px;">
      <div class="modal-header">
        <h3>Sdílet layout</h3>
        <p>Sdílejte "<span id="shareLayoutName"></span>" s ostatními</p>
      </div>
      <form method="POST" id="shareForm">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="layout_id" id="shareLayoutId">
        
        <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 6px;">Párovací ID uživatele nebo skupiny</label>
        <input type="text" name="share_pairing_id" id="sharePairingId" class="modal-input" placeholder="Např. @ABC123 nebo @G12ABC" oninput="lookupUser('pairing')" style="text-transform: uppercase;">
        <p style="font-size: 12px; color: #666; margin-top: 4px; margin-bottom: 16px;">
          <i class="fas fa-info-circle"></i> Zadejte ID uživatele (z profilu) nebo skupiny (ze Skupiny)
        </p>
        
        <div id="shareUserPreview" style="display: none; padding: 12px; background: #f0fdf4; border-radius: 8px; margin-bottom: 16px; border: 1px solid #86efac;">
          <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-user-check" style="color: #22c55e; font-size: 20px;"></i>
            <div>
              <div style="font-weight: 600; color: #166534;" id="shareUserName">-</div>
              <div style="font-size: 12px; color: #15803d;" id="shareUserRole">-</div>
            </div>
          </div>
        </div>
        
        <div id="shareUserError" style="display: none; padding: 12px; background: #fef2f2; border-radius: 8px; margin-bottom: 16px; border: 1px solid #fca5a5; color: #dc2626; font-size: 13px;">
          <i class="fas fa-exclamation-circle"></i> <span id="shareUserErrorText">Uživatel nenalezen</span>
        </div>
        
         
        <div id="existingShares" style="display: none; margin-bottom: 16px;">
          <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 8px;">Již sdíleno s:</label>
          <div id="existingSharesList" style="max-height: 150px; overflow-y: auto;"></div>
        </div>
        
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideShareModal()">Zrušit</button>
          <button type="submit" name="share_layout" id="shareSubmitBtn" class="modal-btn modal-btn-primary" disabled>Sdílet</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <div class="modal-overlay" id="moveModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Přesunout layout</h3>
        <p>Vyberte cílovou složku pro "<span id="moveLayoutName"></span>"</p>
      </div>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="layout_id" id="moveLayoutId">
        <div class="folder-select-list">
          <label class="folder-select-item">
            <input type="radio" name="target_folder_id" value="" checked>
            <div class="folder-icon" style="background: #e5e5e5; color: #666;">
              <i class="fas fa-inbox"></i>
            </div>
            <span>Nezařazené</span>
          </label>
          <?php foreach ($folders as $folder): ?>
          <label class="folder-select-item">
            <input type="radio" name="target_folder_id" value="<?php echo $folder['id']; ?>">
            <div class="folder-icon" style="background: <?php echo htmlspecialchars($folder['color']); ?>20; color: <?php echo htmlspecialchars($folder['color']); ?>;">
              <i class="fas fa-folder"></i>
            </div>
            <span><?php echo htmlspecialchars($folder['name']); ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <div class="modal-buttons">
          <button type="button" class="modal-btn modal-btn-secondary" onclick="hideMoveModal()">Zrušit</button>
          <button type="submit" name="move_layout" class="modal-btn modal-btn-primary">Přesunout</button>
        </div>
      </form>
    </div>
  </div>
  
   
  <form method="POST" id="duplicateForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
    <input type="hidden" name="layout_id" id="duplicateLayoutId">
    <input type="hidden" name="duplicate_layout" value="1">
  </form>
  
  <form method="POST" id="duplicateSharedForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
    <input type="hidden" name="layout_id" id="duplicateSharedLayoutId">
    <input type="hidden" name="duplicate_shared_layout" value="1">
  </form>
  
  <script src="../assets/js/core/popper.min.js"></script>
  <script src="../assets/js/core/bootstrap.min.js"></script>
  <script src="../assets/js/material-dashboard.min.js?v=3.2.0"></script>
  
  <script>
     
    function showFolderModal() {
      document.getElementById('folderModalTitle').textContent = 'Nová složka';
      document.getElementById('folderNameInput').value = '';
      document.getElementById('editFolderId').value = '';
      document.getElementById('folderSubmitBtn').name = 'create_folder';
      document.getElementById('folderSubmitBtn').textContent = 'Vytvořit';
      selectColor('#6b7280');
      document.getElementById('folderModal').classList.add('active');
    }
    
    function showEditFolderModal(id, name, color) {
      document.getElementById('folderModalTitle').textContent = 'Upravit složku';
      document.getElementById('folderNameInput').value = name;
      document.getElementById('editFolderId').value = id;
      document.getElementById('folderSubmitBtn').name = 'rename_folder';
      document.getElementById('folderSubmitBtn').textContent = 'Uložit';
      selectColor(color);
      document.getElementById('folderModal').classList.add('active');
    }
    
    function hideFolderModal() {
      document.getElementById('folderModal').classList.remove('active');
    }
    
     
    document.querySelectorAll('.color-option').forEach(opt => {
      opt.addEventListener('click', () => selectColor(opt.dataset.color));
    });
    
    function selectColor(color) {
      document.querySelectorAll('.color-option').forEach(o => o.classList.remove('active'));
      document.querySelector(`.color-option[data-color="${color}"]`)?.classList.add('active');
      document.getElementById('folderColorInput').value = color;
    }
    
     
    function showDeleteFolderModal(id, name) {
      document.getElementById('deleteFolderName').textContent = name;
      document.getElementById('deleteFolderIdInput').value = id;
      document.getElementById('deleteFolderModal').classList.add('active');
    }
    
    function hideDeleteFolderModal() {
      document.getElementById('deleteFolderModal').classList.remove('active');
    }
    
     
    function showEditLayoutModal(id, name, description) {
      document.getElementById('editLayoutId').value = id;
      document.getElementById('editLayoutName').value = name;
      document.getElementById('editLayoutDescription').value = description;
      
      document.getElementById('editLayoutModal').classList.add('active');
    }
    
    function hideEditLayoutModal() {
      document.getElementById('editLayoutModal').classList.remove('active');
    }
    
     
    let lookupTimeout = null;
    let validatedUserId = null;
    let currentShareLayoutId = null;
    
    function showShareModal(id, name) {
      currentShareLayoutId = id;
      document.getElementById('shareLayoutId').value = id;
      document.getElementById('shareLayoutName').textContent = name;
      document.getElementById('sharePairingId').value = '';
      document.getElementById('shareUserPreview').style.display = 'none';
      document.getElementById('shareUserError').style.display = 'none';
      document.getElementById('shareSubmitBtn').disabled = true;
      validatedUserId = null;
      
       
      loadExistingShares(id);
      
      document.getElementById('shareModal').classList.add('active');
    }
    
    function hideShareModal() {
      document.getElementById('shareModal').classList.remove('active');
    }
    
    function loadExistingShares(layoutId) {
      const container = document.getElementById('existingShares');
      const list = document.getElementById('existingSharesList');
      
      fetch(`../api/get_layout_shares.php?layout_id=${layoutId}`)
        .then(r => r.json())
        .then(data => {
          if (data.success && data.shares && data.shares.length > 0) {
            list.innerHTML = data.shares.map(share => `
              <div style="display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; background: #f8fafc; border-radius: 6px; margin-bottom: 6px;">
                <div>
                  <div style="font-weight: 500; font-size: 13px;">${share.name}</div>
                  <div style="font-size: 11px; color: #64748b;">${share.pairing_id} · ${share.role}</div>
                </div>
                <button type="button" onclick="unshareLayout(${share.share_id})" 
                        style="background: #fee2e2; color: #dc2626; border: none; padding: 4px 10px; border-radius: 4px; font-size: 12px; cursor: pointer;"
                        title="Zrušit sdílení">
                  <i class="fas fa-times"></i> Zrušit
                </button>
              </div>
            `).join('');
            container.style.display = 'block';
          } else {
            container.style.display = 'none';
          }
        })
        .catch(() => {
          container.style.display = 'none';
        });
    }
    
    function unshareLayout(shareId) {
      if (!confirm('Opravdu chcete zrušit toto sdílení?')) return;
      
      const form = document.createElement('form');
      form.method = 'POST';
      form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="share_id" value="${shareId}">
        <input type="hidden" name="unshare_layout" value="1">
      `;
      document.body.appendChild(form);
      form.submit();
    }
    
    function lookupUser(type) {
      const pairingInput = document.getElementById('sharePairingId');
      const preview = document.getElementById('shareUserPreview');
      const error = document.getElementById('shareUserError');
      const submitBtn = document.getElementById('shareSubmitBtn');
      
      let value = pairingInput.value.trim();
      
       
      preview.style.display = 'none';
      error.style.display = 'none';
      submitBtn.disabled = true;
      validatedUserId = null;
      
      if (!value) return;
      
       
      clearTimeout(lookupTimeout);
      lookupTimeout = setTimeout(() => {
        fetch(`../api/lookup_user.php?type=pairing&value=${encodeURIComponent(value)}`)
          .then(r => r.json())
          .then(data => {
            if (data.success) {
              document.getElementById('shareUserName').textContent = data.name;
              document.getElementById('shareUserRole').textContent = `${data.pairing_id} · ${data.role}`;
              
               
              const iconEl = preview.querySelector('i');
              if (data.type === 'group') {
                iconEl.className = 'fas fa-users';
                iconEl.style.color = '#8b5cf6';
                preview.style.background = '#f5f3ff';
                preview.style.borderColor = '#c4b5fd';
                document.getElementById('shareUserName').style.color = '#5b21b6';
                document.getElementById('shareUserRole').style.color = '#6d28d9';
              } else {
                iconEl.className = 'fas fa-user-check';
                iconEl.style.color = '#22c55e';
                preview.style.background = '#f0fdf4';
                preview.style.borderColor = '#86efac';
                document.getElementById('shareUserName').style.color = '#166534';
                document.getElementById('shareUserRole').style.color = '#15803d';
              }
              
              preview.style.display = 'block';
              error.style.display = 'none';
              submitBtn.disabled = false;
              validatedUserId = data.id;
            } else if (data.error && data.error !== 'empty') {
              document.getElementById('shareUserErrorText').textContent = data.error;
              error.style.display = 'block';
              preview.style.display = 'none';
              submitBtn.disabled = true;
            }
          })
          .catch(err => {
            document.getElementById('shareUserErrorText').textContent = 'Chyba při vyhledávání';
            error.style.display = 'block';
            preview.style.display = 'none';
            submitBtn.disabled = true;
          });
      }, 400);
    }
    
     
    function showDeleteLayoutModal(id, name) {
      document.getElementById('deleteLayoutName').textContent = name;
      document.getElementById('deleteLayoutIdInput').value = id;
      document.getElementById('deleteLayoutModal').classList.add('active');
    }
    
    function hideDeleteLayoutModal() {
      document.getElementById('deleteLayoutModal').classList.remove('active');
    }
    
     
    function showMoveModal(id, name) {
      document.getElementById('moveLayoutName').textContent = name;
      document.getElementById('moveLayoutId').value = id;
      document.getElementById('moveModal').classList.add('active');
      
       
      document.querySelectorAll('.folder-select-item').forEach(item => {
        item.classList.remove('selected');
        if (item.querySelector('input').checked) {
          item.classList.add('selected');
        }
      });
    }
    
    function hideMoveModal() {
      document.getElementById('moveModal').classList.remove('active');
    }
    
     
    document.querySelectorAll('.folder-select-item').forEach(item => {
      item.addEventListener('click', function() {
        document.querySelectorAll('.folder-select-item').forEach(i => i.classList.remove('selected'));
        this.classList.add('selected');
      });
    });
    
     
    function toggleFavorite(id) {
       
      document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('active'));
       
      const form = document.createElement('form');
      form.method = 'POST';
      form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="layout_id" value="${id}">
        <input type="hidden" name="toggle_favorite" value="1">
      `;
      document.body.appendChild(form);
      form.submit();
    }
    
     
    function duplicateLayout(id) {
      document.getElementById('duplicateLayoutId').value = id;
      document.getElementById('duplicateForm').submit();
    }
    
     
    function duplicateSharedLayout(id) {
      document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('active'));
      document.getElementById('duplicateSharedLayoutId').value = id;
      document.getElementById('duplicateSharedForm').submit();
    }
    
     
    function toggleLayoutMenu(id) {
      const menu = document.getElementById('menu-' + id);
      const wasActive = menu.classList.contains('active');
      
       
      document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('active'));
      
      if (!wasActive) {
        menu.classList.add('active');
      }
    }
    
     
    document.addEventListener('click', function(e) {
      if (!e.target.closest('.layout-action-btn') && !e.target.closest('.dropdown-menu')) {
        document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('active'));
      }
    });
    
     
    document.querySelectorAll('.modal-overlay').forEach(modal => {
      modal.addEventListener('click', function(e) {
        if (e.target === this) {
          this.classList.remove('active');
        }
      });
    });
    
     
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('active'));
        document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('active'));
      }
    });
  </script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('projects');
?>
</body>
</html>
