<?php
require_once __DIR__ . '/../dashboard/includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];

logActivity('workspace_access', 'User accessed workspace');


$isReadOnly = isset($_GET['readonly']) && $_GET['readonly'] == '1';
$layoutIdParam = isset($_GET['layout']) ? (int)$_GET['layout'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);


$classroomId = isset($_GET['classroom']) ? (int)$_GET['classroom'] : 0;
$classroomTaskId = isset($_GET['task']) ? (int)$_GET['task'] : 0;
$isClassroomMode = $classroomId > 0 && $classroomTaskId > 0;
$classroomTask = null;
$classroomInfo = null;


require_once dirname(__DIR__, 2) . '/configDB_prelab.php';
$recentLayouts = [];
try {
    $stmt = $pdo->prepare("SELECT id, name FROM saved_layouts WHERE user_id = ? ORDER BY updated_at DESC LIMIT 3");
    $stmt->execute([$userId]);
    $recentLayouts = $stmt->fetchAll();
} catch (PDOException $e) {
    $recentLayouts = [];
}


if ($isClassroomMode) {
    try {
        
        $taskStmt = $pdo->prepare("
            SELECT t.*, ct.due_date, ct.is_required, ct.points_multiplier
            FROM challenge_tasks t
            JOIN classroom_tasks ct ON t.id = ct.task_id
            WHERE ct.classroom_id = ? AND ct.task_id = ?
        ");
        $taskStmt->execute([$classroomId, $classroomTaskId]);
        $classroomTask = $taskStmt->fetch(PDO::FETCH_ASSOC);
        
        
        $classStmt = $pdo->prepare("
            SELECT c.*, u.name as teacher_name 
            FROM classes c 
            JOIN users u ON c.teacher_id = u.id 
            WHERE c.id = ?
        ");
        $classStmt->execute([$classroomId]);
        $classroomInfo = $classStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$classroomTask || !$classroomInfo) {
            
            header('Location: ../dashboard/pages/classes.php');
            exit;
        }
    } catch (PDOException $e) {
        $isClassroomMode = false;
    }
}


$sharedLayoutOwner = '';
$preloadedLayout = null;
if (!isset($_SESSION['shared_layout_access'])) {
    $_SESSION['shared_layout_access'] = [];
}
if ($isReadOnly && $layoutIdParam > 0) {
    try {
        
        $ownCheckStmt = $pdo->prepare("
            SELECT name, author_name FROM saved_layouts WHERE id = ? AND user_id = ?
        ");
        $ownCheckStmt->execute([$layoutIdParam, $userId]);
        $ownData = $ownCheckStmt->fetch();
        
        if ($ownData) {
            
            $sharedLayoutOwner = $ownData['author_name'] ?: $userName;
            $_SESSION['shared_layout_access'][$layoutIdParam] = true;
        } else {
            
            $checkStmt = $pdo->prepare("
                SELECT sl.name, u.name as owner_name FROM layout_shares ls
                JOIN saved_layouts sl ON ls.layout_id = sl.id
                JOIN users u ON ls.owner_user_id = u.id
                WHERE ls.layout_id = ? AND ls.shared_with_user_id = ?
            ");
            $checkStmt->execute([$layoutIdParam, $userId]);
            $sharedData = $checkStmt->fetch();
            if ($sharedData) {
                $sharedLayoutOwner = $sharedData['owner_name'];
                $_SESSION['shared_layout_access'][$layoutIdParam] = true;
            } else {
                
                header('Location: ../dashboard/pages/projects.php?view=shared');
                exit;
            }
        }

        
        try {
            $preloadStmt = $pdo->prepare("SELECT id, name, description, user_id, author_name, created_at, updated_at, layout_data, connection_graph FROM saved_layouts WHERE id = ?");
            $preloadStmt->execute([$layoutIdParam]);
            $row = $preloadStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['layout_data'] = json_decode($row['layout_data'], true) ?: ['components' => [], 'texts' => []];
                $row['connection_graph'] = !empty($row['connection_graph'])
                    ? (json_decode($row['connection_graph'], true) ?: null)
                    : null;
                $preloadedLayout = $row;
            }
        } catch (PDOException $e) {
            $preloadedLayout = null;
        }
    } catch (PDOException $e) {
        
        try {
            $ownFallback = $pdo->prepare("SELECT id, name, description, user_id, author_name, created_at, updated_at, layout_data, connection_graph FROM saved_layouts WHERE id = ? AND user_id = ?");
            $ownFallback->execute([$layoutIdParam, $userId]);
            $fallbackRow = $ownFallback->fetch(PDO::FETCH_ASSOC);
            if ($fallbackRow) {
                
                $sharedLayoutOwner = $fallbackRow['author_name'] ?: $userName;
                $_SESSION['shared_layout_access'][$layoutIdParam] = true;
                $fallbackRow['layout_data'] = json_decode($fallbackRow['layout_data'], true) ?: ['components' => [], 'texts' => []];
                $fallbackRow['connection_graph'] = !empty($fallbackRow['connection_graph'])
                    ? (json_decode($fallbackRow['connection_graph'], true) ?: null)
                    : null;
                $preloadedLayout = $fallbackRow;
            } else {
                
                $isReadOnly = false;
            }
        } catch (PDOException $e2) {
            $isReadOnly = false;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Virtuální laboratoř - PRELAB</title>
  <link rel="icon" type="image/png" href="../logo.png" />
  <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
  <link href="../dashboard/assets/css/nucleo-icons.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  
  <style>
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }
    
    html, body {
      height: 100%;
      font-family: 'Inter', sans-serif;
      background: #f1f5f9;
      color: #1e293b;
      overflow: hidden;
    }
    
    body {
      display: flex;
      flex-direction: column;
    }
    
     
    .workspace-header {
      background: #0a0a0a;
      border-bottom: none;
      padding: 0 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      height: 64px;
      box-shadow: none;
      z-index: 1000;
    }
    
     
    .readonly-banner {
      background: linear-gradient(90deg, #3b82f6, #1d4ed8);
      color: white;
      padding: 10px 24px;
      display: flex;
      align-items: center;
      gap: 12px;
      font-size: 14px;
      font-weight: 500;
    }
    
    .readonly-banner i {
      font-size: 16px;
    }
    
    .readonly-banner strong {
      font-weight: 700;
    }
    
    .readonly-back-link {
      margin-left: auto;
      color: white;
      text-decoration: none;
      background: rgba(255,255,255,0.2);
      padding: 6px 14px;
      border-radius: 6px;
      font-size: 13px;
      transition: background 0.2s;
    }
    
    .readonly-back-link:hover {
      background: rgba(255,255,255,0.3);
    }
    
    .readonly-duplicate-btn {
      position: fixed;
      bottom: 24px;
      right: 24px;
      background: #1a1a1a;
      color: white;
      border: none;
      border-radius: 14px;
      padding: 14px 24px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 10px;
      z-index: 9999;
      box-shadow: 0 8px 32px rgba(0,0,0,0.3);
      transition: all 0.2s;
      font-family: 'Inter', sans-serif;
    }
    .readonly-duplicate-btn:hover {
      background: #000;
      transform: translateY(-2px);
      box-shadow: 0 12px 40px rgba(0,0,0,0.4);
    }
    .readonly-duplicate-btn .material-symbols-rounded {
      font-size: 20px;
    }
    
    .header-left {
      display: flex;
      align-items: center;
      gap: 16px;
    }
    
    .back-btn {
      background: rgba(255,255,255,0.1);
      color: white;
      border: none;
      padding: 8px 16px;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
      text-decoration: none;
    }
    
    .back-btn i {
      font-size: 16px;
    }
    
    .back-btn:hover {
      background: rgba(255,255,255,0.2);
      transform: translateY(-1px);
    }
    
    .header-title {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .header-title img {
      width: 32px;
      height: 32px;
    }
    
    .header-title h1 {
      font-size: 18px;
      font-weight: 700;
      color: white;
      margin: 0;
    }
    
    .header-title .prelab-infopoint-inline {
      color: white;
      width: 26px;
      height: 26px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .header-title .prelab-infopoint-inline .material-symbols-rounded {
      font-size: 20px;
    }
    .header-title .prelab-infopoint-inline:hover {
      color: #a5b4fc;
      background: rgba(255,255,255,0.12);
    }
    
    .header-title span {
      font-size: 13px;
      color: rgba(255,255,255,0.5);
      font-weight: 400;
    }
    
    .header-right {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
     
    .quick-layouts {
      display: flex;
      align-items: center;
      gap: 6px;
      margin-right: 8px;
      padding-right: 16px;
      border-right: 1px solid rgba(255,255,255,0.15);
    }
    
    .quick-layout-btn {
      background: rgba(255,255,255,0.1);
      border: none;
      padding: 6px 12px;
      border-radius: 6px;
      font-size: 12px;
      font-weight: 500;
      color: rgba(255,255,255,0.7);
      cursor: pointer;
      transition: all 0.15s;
      max-width: 120px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .quick-layout-btn:hover {
      background: rgba(255,255,255,0.2);
      color: white;
    }
    
    .user-menu {
      position: relative;
    }
    
    .user-btn {
      background: rgba(255,255,255,0.1);
      border: 1px solid rgba(255,255,255,0.15);
      padding: 8px 12px;
      border-radius: 8px;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
    }
    
    .user-btn:hover {
      background: rgba(255,255,255,0.2);
      border-color: rgba(255,255,255,0.25);
    }
    
    .user-btn i {
      color: rgba(255,255,255,0.7);
    }
    
    .user-btn span {
      font-size: 14px;
      font-weight: 600;
      color: white;
    }
    
    .user-dropdown {
      display: none;
      position: absolute;
      top: calc(100% + 8px);
      right: 0;
      background: white;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
      min-width: 200px;
      padding: 8px;
      z-index: 1001;
    }
    
    .user-dropdown.active {
      display: block;
    }
    
    .dropdown-item {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px 12px;
      border-radius: 8px;
      cursor: pointer;
      text-decoration: none;
      color: #1e293b;
      font-size: 14px;
      transition: all 0.2s;
    }
    
    .dropdown-item:hover {
      background: #f8fafc;
    }
    
    .dropdown-item i {
      color: #64748b;
      font-size: 16px;
    }
    
    .dropdown-item.logout {
      color: #ef4444;
      border-top: 1px solid #f1f5f9;
      margin-top: 4px;
      padding-top: 12px;
    }
    
    .dropdown-item.logout i {
      color: #ef4444;
    }
    
     
    .api-config-btn {
      background: rgba(255,255,255,0.1);
      border: 1px solid rgba(255,255,255,0.15);
      padding: 8px 12px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 14px;
      color: rgba(255,255,255,0.7);
      transition: all 0.2s;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .api-config-btn:hover {
      background: rgba(255,255,255,0.2);
      border-color: rgba(255,255,255,0.25);
    }
    
    .api-status-indicator {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: #ef4444;
      box-shadow: 0 0 8px rgba(239, 68, 68, 0.5);
      animation: pulse 2s infinite;
    }
    
    .api-status-indicator.connected {
      background: #10b981;
      box-shadow: 0 0 8px rgba(16, 185, 129, 0.5);
    }
    
    @keyframes pulse {
      0%, 100% {
        opacity: 1;
      }
      50% {
        opacity: 0.5;
      }
    }
    
     
    main {
      display: block;
      position: relative;
      flex: 1;
      min-height: 0;
      overflow: hidden;
      font-size: 0.85em;
    }
    
    main > * {
      min-height: 0;
    }
    
     
    #canvasSection {
      position: absolute;
      inset: 0;
      z-index: 1;
      border-radius: 0;
      border: none;
      box-shadow: none;
      background: #f1f5f9;
    }
    
     
    .stack {
      position: absolute;
      z-index: 10;
      display: flex;
      flex-direction: column;
      gap: 12px;
      min-height: 0;
      overflow-y: auto;
      overflow-x: hidden;
      padding: 4px;
      max-height: calc(100% - 68px);
      scrollbar-gutter: stable;
    }
    
    #leftStack {
      left: 12px;
      top: 52px;
      width: 240px;
    }
    
    #rightStack {
      right: 12px;
      top: 52px;
      width: 340px;
      scrollbar-width: none;
    }
    
    .stack::-webkit-scrollbar {
      display: none;
    }
    
     
    section {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(12px);
      border: 1px solid rgba(226, 232, 240, 0.8);
      border-radius: 12px;
      padding: 16px;
      box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08);
      transition: box-shadow 0.2s;
      overflow: visible;
      flex-shrink: 0;
    }
    
    section:hover {
      box-shadow: 0 6px 24px rgba(0, 0, 0, 0.12);
    }
    
     
    .panel-drag-handle {
      cursor: move;
      display: flex;
      align-items: center;
      gap: 4px;
      color: #94a3b8;
      font-size: 14px;
      user-select: none;
      padding: 2px 0;
    }
    
    .panel-drag-handle .material-symbols-rounded {
      font-size: 16px;
    }
    
     
    section h2 {
      margin: 0 0 12px;
      color: #1e293b;
      font-size: 14px;
      font-weight: 700;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding-bottom: 8px;
      border-bottom: 2px solid #f1f5f9;
      cursor: move;
      user-select: none;
    }
    
    .section-controls {
      display: flex;
      align-items: center;
      gap: 2px;
      margin-left: auto;
    }
    
     
    .panel-minimize-btn {
      background: none;
      border: none;
      cursor: pointer;
      color: #94a3b8;
      padding: 2px;
      border-radius: 4px;
      display: flex;
      align-items: center;
      transition: all 0.2s;
    }
    .panel-minimize-btn:hover { color: #1e293b; background: #f1f5f9; }
    .panel-minimize-btn .material-symbols-rounded { font-size: 18px; }

     
    .minimized-buttons-container {
      position: absolute;
      bottom: 12px;
      left: 50%;
      transform: translateX(-50%);
      display: flex;
      gap: 6px;
      z-index: 50;
      pointer-events: none;
    }
    .minimized-buttons-container.has-items {
      pointer-events: auto;
    }
    .minimized-btn {
      display: none;
      align-items: center;
      gap: 5px;
      padding: 6px 14px;
      background: rgba(15, 23, 42, 0.85);
      backdrop-filter: blur(8px);
      border: 1px solid rgba(255,255,255,0.15);
      border-radius: 20px;
      color: white;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      white-space: nowrap;
      animation: minBtnPop 0.25s cubic-bezier(0.34,1.56,0.64,1) both;
      box-shadow: 0 4px 16px rgba(0,0,0,0.25);
    }
    .minimized-btn.visible {
      display: inline-flex;
    }
    @keyframes minBtnPop {
      from { opacity: 0; transform: scale(0.7) translateY(10px); }
      to { opacity: 1; transform: scale(1) translateY(0); }
    }
    .minimized-btn:hover {
      background: rgba(15, 23, 42, 0.95);
      transform: translateY(-3px);
      box-shadow: 0 6px 20px rgba(0,0,0,0.35);
    }
    .minimized-btn .material-symbols-rounded {
      font-size: 15px;
    }
    .minimized-btn .restore-icon {
      font-size: 14px;
      opacity: 0.7;
    }

     
    section.minimizing {
      animation: sectionMinimize 0.3s ease forwards;
    }
    @keyframes sectionMinimize {
      0% { opacity: 1; transform: scale(1); }
      100% { opacity: 0; transform: scale(0.8) translateY(20px); }
    }
    section.restoring {
      animation: sectionRestore 0.3s ease both;
    }
    @keyframes sectionRestore {
      0% { opacity: 0; transform: scale(0.8) translateY(20px); }
      100% { opacity: 1; transform: scale(1) translateY(0); }
    }
    
     
    .comp-tile {
      display: flex;
      align-items: center;
      padding: 8px 10px;
      border-radius: 8px;
      cursor: pointer;
      user-select: none;
      transition: all 0.15s;
      margin-bottom: 2px;
      background: transparent;
      border: none;
    }
    
    .comp-tile:hover {
      background: #f5f5f5;
    }
    
    .comp-tile.active {
      background: #1a1a1a;
      color: white;
    }
    
    .comp-tile.active strong {
      color: white;
    }
    
    .comp-tile.active .tile-icon {
      background: rgba(255,255,255,0.2) !important;
    }
    
    .tile-icon {
      width: 28px;
      height: 28px;
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-right: 10px;
    }
    
    .comp-tile svg {
      width: 16px;
      height: 16px;
      color: white;
    }
    
    .comp-tile strong {
      flex: 1;
      color: #1e293b;
      font-size: 12px;
      font-weight: 500;
    }
    
    .comp-tile .tile-count {
      background: #f0f0f0;
      padding: 2px 6px;
      border-radius: 8px;
      font-size: 10px;
      font-weight: 600;
      color: #666;
    }
    
    .comp-tile.active .tile-count {
      background: rgba(255,255,255,0.2);
      color: white;
    }
    
     
    #dynamicCategoriesContainer {
      display: flex;
      flex-direction: column;
      gap: 4px;  
    }
    
    #dynamicCategoriesContainer .comp-tile {
      margin-bottom: 0;  
    }
    
    #dynamicCategoriesContainer .comp-grid {
      margin-top: 8px;
      margin-bottom: 4px;
    }

    .comp-grid {
      list-style: none;
      padding: 0;
      margin: 0;
      margin-top: 8px;
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 8px;
      max-height: 280px;
      overflow-y: auto;
      overflow-x: hidden;
      scrollbar-width: thin;
      scrollbar-color: #cbd5e1 transparent;
      align-content: start;
    }
    
    .comp-grid::-webkit-scrollbar {
      width: 6px;
    }
    
    .comp-grid::-webkit-scrollbar-track {
      background: transparent;
    }
    
    .comp-grid::-webkit-scrollbar-thumb {
      background: #cbd5e1;
      border-radius: 3px;
    }
    
    .comp-grid::-webkit-scrollbar-thumb:hover {
      background: #94a3b8;
    }
    
    .comp-grid[hidden] {
      display: none !important;
    }
    
    .comp-section {
      margin-top: 16px;  
    }
    
     
    .comp-card {
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 8px;
      border: 1px solid #e2e8f0;
      background: white;
      border-radius: 10px;
      min-height: 72px;
      height: 72px;
      cursor: pointer;
      transition: all 0.2s ease;
      position: relative;
      overflow: hidden;
      box-sizing: border-box;
      flex-shrink: 0;
    }
    
    .comp-card:hover {
      background: #f8fafc;
      border-color: #3b82f6;
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(59, 130, 246, 0.15);
    }
    
    .comp-card svg,
    .comp-card img {
      width: 100% !important;
      height: 100% !important;
      object-fit: contain;
      transition: transform 0.2s ease;
    }
    
    .comp-card:hover svg,
    .comp-card:hover img {
      transform: scale(1.05);
    }
    
     
    .comp-card::after,
    .comp-card::before,
    .comp-card span {
      display: none !important;
    }
    
     
    #canvasSection {
      display: flex;
      flex-direction: column;
      min-height: 0;
      padding: 0;
      border: none;
      border-radius: 0;
      background: #f1f5f9;
    }
    
    .canvas-toolbar {
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 8px 12px;
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(226, 232, 240, 0.8);
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
      z-index: 5;
    }
    
    .preset-select {
      flex: 1;
      max-width: 240px;
      padding: 8px 12px;
      border-radius: 8px;
      background: white;
      border: 1px solid #e2e8f0;
      color: #1e293b;
      font-size: 14px;
      cursor: pointer;
    }
    
    .preset-select:focus {
      outline: none;
      border-color: #1a73e8;
    }
    
    .toolbar-btn {
      background: #1a1a1a;
      color: white;
      border: none;
      padding: 8px 16px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      height: 32px;
      box-sizing: border-box;
    }
    
    .toolbar-btn.uniform-btn {
      height: 32px;
      padding: 0 14px;
      box-sizing: border-box;
    }
    
    .toolbar-btn:hover {
      background: #000;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    }
    
    .toolbar-btn.validate-btn {
      background: #059669;
    }
    
    .toolbar-btn.validate-btn:hover {
      background: #047857;
    }
    
    .toolbar-btn.undo-redo-btn {
      background: #1a1a1a;
      padding: 6px 8px;
      min-width: unset;
    }
    .toolbar-btn.undo-redo-btn:hover:not(:disabled) {
      background: #000;
    }
    .toolbar-btn.undo-redo-btn:disabled {
      opacity: 0.35;
      cursor: not-allowed;
      transform: none;
      box-shadow: none;
    }
    
    .toolbar-divider {
      width: 1px;
      height: 24px;
      background: #e2e8f0;
      margin: 0 4px;
    }

     
    #canvas.hide-connectors .connector-group,
    #canvas.hide-connectors .merged-connector-group {
      display: none !important;
    }
    
    #canvasWrap {
      background: linear-gradient(180deg, #f8fafc, #ffffff);
      border: none;
      border-radius: 0;
      padding: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      min-height: 0;
      flex: 1;
    }
    
    #canvasWrap.panning {
      cursor: grabbing;
    }
    
    #canvas {
      width: 100%;
      height: 100%;
      display: block;
      position: relative;
      z-index: 1;
    }
    
    #canvas g[data-ref] {
      cursor: grab;
    }
    
    #canvas g.dragging {
      cursor: grabbing;
    }
    
    #canvas g.selected .comp {
      stroke: #1a73e8 !important;
      stroke-width: 3 !important;
    }
    
    .zoom-controls {
      position: absolute;
      right: 16px;
      bottom: 16px;
      display: flex;
      flex-direction: column;
      gap: 8px;
      background: rgba(255, 255, 255, 0.95);
      padding: 8px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
      z-index: 5;
    }
    
    .zoom-controls button {
      background: white;
      color: #1e293b;
      border: 1px solid #e2e8f0;
      width: 40px;
      height: 40px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 20px;
      font-weight: 700;
      line-height: 1;
      transition: all 0.2s;
    }
    
    .zoom-controls button:hover {
      background: #f8fafc;
      border-color: #cbd5e1;
    }
    
    


    
    


    
     
    #canvas g.connector-group circle.conn,
    svg g.connector-group circle.conn,
    #canvas circle.conn,
    svg circle.conn {
      fill: #3b82f6 !important;
      stroke: #2563eb !important;
      stroke-width: 2px !important;
      cursor: pointer !important;
      transition: all 0.15s ease !important;
       
      transform-box: fill-box;
      transform-origin: center center;
    }
    
     
    #canvas g.connector-group circle.conn.merged-hidden,
    svg g.connector-group circle.conn.merged-hidden,
    #canvas g.connector-group.merged-hidden,
    svg g.connector-group.merged-hidden {
      opacity: 0 !important;
      pointer-events: none !important;
    }
    
     
    #connector-overlay .merged-connector-circle {
      fill: #a855f7;
      stroke: #9333ea;
      stroke-width: 3px;
      cursor: pointer;
      filter: drop-shadow(0 0 8px rgba(168, 85, 247, 0.7));
      transition: transform 0.15s ease;
    }
    
    #connector-overlay .merged-connector-circle:hover {
      transform: scale(1.15);
    }
    
    #canvas g.connector-group circle.conn:hover,
    svg g.connector-group circle.conn:hover {
      fill: #60a5fa !important;
      transform: scale(1.15);
      transform-box: fill-box;
      transform-origin: center center;
    }
    
     
    #canvas g.connector-group circle.conn.nearby,
    svg g.connector-group circle.conn.nearby {
      fill: #22c55e !important;
      stroke: #16a34a !important;
      stroke-width: 3px !important;
      filter: drop-shadow(0 0 8px rgba(34, 197, 94, 0.8));
      animation: connPulse 0.8s ease-in-out infinite;
      transform-box: fill-box;
      transform-origin: center center;
    }
    
    @keyframes connPulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.25); }
    }
    
     
    #canvas g.connector-group circle.conn.connected,
    svg g.connector-group circle.conn.connected {
      fill: #a855f7 !important;
      stroke: #9333ea !important;
      stroke-width: 2px !important;
      filter: drop-shadow(0 0 4px rgba(168, 85, 247, 0.5));
    }
    
     
    #canvas g.connector-group circle.conn.partial,
    svg g.connector-group circle.conn.partial,
    #canvas g.connector-group circle.conn.multi-free,
    svg g.connector-group circle.conn.multi-free {
      fill: #a855f7 !important;
      stroke: #9333ea !important;
      stroke-width: 2px !important;
      filter: drop-shadow(0 0 4px rgba(168, 85, 247, 0.5));
    }
    
     
    #canvas g.connector-group circle.conn.invalid,
    svg g.connector-group circle.conn.invalid {
      fill: #f97316 !important;
      stroke: #ea580c !important;
      stroke-width: 3px !important;
      filter: drop-shadow(0 0 10px rgba(249, 115, 22, 0.9));
      animation: invalidPulse 0.5s ease-in-out 4;
      transform-box: fill-box;
      transform-origin: center center;
    }
    
    @keyframes invalidPulse {
      0%, 100% { transform: scale(1); opacity: 1; }
      50% { transform: scale(1.4); opacity: 0.7; }
    }
    
     
    #canvas g.connector-group.connected text,
    svg g.connector-group.connected text {
      opacity: 0 !important;
      pointer-events: none !important;
      transition: opacity 0.2s ease;
    }
    
     
    g.connector-group {
      pointer-events: auto !important;
      z-index: 1000 !important;
    }
    
     
    g.connector-group circle.conn {
      pointer-events: auto !important;
      fill: #3b82f6 !important;
    }
    
     
    .svg-content-wrapper {
      pointer-events: auto;
    }
    
    .svg-content-wrapper .comp {
      pointer-events: auto;
    }
    
     
    #canvas g[data-ref] {
      pointer-events: auto;
      cursor: grab;
    }
    
    #canvas g[data-ref]:active,
    #canvas g[data-ref].dragging {
      cursor: grabbing;
    }
    
     
    .external-svg {
      pointer-events: auto;
    }
    
    .external-svg-content {
      pointer-events: auto;
      cursor: grab;
    }
    
    .external-placeholder {
      pointer-events: none;
    }
    
     
    #connectorInfoPanel {
      max-height: 300px;
      overflow-y: auto;
    }
    
    #connectorInfoPanel h4 {
      position: sticky;
      top: 0;
      background: white;
      padding-bottom: 8px;
      margin-bottom: 12px;
    }
    
     
    .connector-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 8px 10px;
      margin: 4px 0;
      border-radius: 8px;
      border-left: 3px solid;
      transition: all 0.2s;
      gap: 8px;
    }
    
    .connector-item.free {
      background: #eff6ff;
      border-left-color: #3b82f6;
    }
    
    .connector-item.connected {
      background: #faf5ff;
      border-left-color: #a855f7;
    }
    
    .connector-item .conn-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 22px;
      height: 22px;
      min-width: 22px;
      border-radius: 50%;
      font-weight: 700;
      font-size: 11px;
      color: white;
      flex-shrink: 0;
    }
    
    .connector-item.free .conn-badge {
      background: #3b82f6;
    }
    
    .connector-item.connected .conn-badge {
      background: #a855f7;
    }
    
    .connector-item .disconnect-btn {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 28px;
      height: 28px;
      min-width: 28px;
      padding: 0;
      background: #ef4444;
      color: white;
      border: none;
      border-radius: 50%;
      cursor: pointer;
      transition: all 0.2s;
      flex-shrink: 0;
    }
    
    .connector-item .disconnect-btn:hover {
      background: #dc2626;
      transform: scale(1.1);
    }
    
     
    .connector-item.partial {
      background: #faf5ff;
      border-left-color: #a855f7;
    }
    
    .connector-item.partial .conn-badge {
      background: #a855f7;
    }

     
    .task-browser {
      padding: 0;
    }
    
    .task-navigation {
      display: flex;
      align-items: center;
      gap: 12px;
      min-height: 200px;
    }
    
    .nav-arrow {
      background: rgba(26, 115, 232, 0.1);
      border: 1px solid rgba(26, 115, 232, 0.3);
      color: #1a73e8;
      font-size: 20px;
      font-weight: bold;
      width: 40px;
      height: 40px;
      border-radius: 8px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s;
    }
    
    .nav-arrow:hover {
      background: rgba(26, 115, 232, 0.2);
      border-color: #1a73e8;
    }
    
    .task-card {
      flex: 1;
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
      padding: 20px;
      gap: 12px;
    }
    
    .task-icon {
      width: 64px;
      height: 64px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: rgba(26, 115, 232, 0.1);
      border-radius: 16px;
      color: #1a73e8;
    }
    
    .component-icon {
      width: 40px;
      height: 40px;
    }
    
    .task-title {
      font-size: 15px;
      font-weight: 700;
      color: #1e293b;
      line-height: 1.4;
    }
    
    .task-difficulty {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 6px;
      font-size: 13px;
      color: #64748b;
    }
    
    .stars {
      display: flex;
      gap: 4px;
    }
    
    .star {
      color: #fbbf24;
      font-size: 16px;
    }
    
    .star.empty {
      color: #cbd5e1;
    }
    
    .load-task-btn {
      background: #1a1a1a;
      color: white;
      border: none;
      padding: 10px 20px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      transition: all 0.2s;
    }
    
    .load-task-btn:hover {
      background: #000;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    }
    
     
    .challenge-loading {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 40px 20px;
      gap: 16px;
      color: #64748b;
    }
    
    .challenge-loading .loading-spinner {
      width: 40px;
      height: 40px;
      border: 3px solid #e2e8f0;
      border-top-color: #1a73e8;
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }
    
    .challenge-error {
      display: flex;
      flex-direction: column;
      align-items: center;
      padding: 40px 20px;
      gap: 12px;
      color: #ef4444;
      text-align: center;
    }
    
    .challenge-error i {
      font-size: 32px;
    }
    
    .retry-btn {
      margin-top: 8px;
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
      padding: 8px 16px;
      border-radius: 8px;
      cursor: pointer;
      color: #1e293b;
      font-weight: 500;
      transition: all 0.2s;
    }
    
    .retry-btn:hover {
      background: #e2e8f0;
    }
    
    .task-duration {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 6px;
    }
    
    .task-duration i {
      font-size: 11px;
    }
    
    .emoji-icon {
      font-size: 32px;
    }
    
     
    #tasksTitle {
      display: flex;
      flex-direction: row;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    #tasksTitle.task-title-hidden {
      display: none;
    }
    #tasksTitle .task-name-text {
      flex: 1;
      min-width: 0;
    }
    
     
    .challenge-timer {
      background: linear-gradient(135deg, #1a73e8, #0d47a1);
      color: white;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 14px;
      font-weight: 600;
      font-family: 'Inter', monospace;
      letter-spacing: 0.5px;
      width: fit-content;
    }
    
     
    .active-challenge-view {
      padding: 16px 0;
    }

    .active-task-strip {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 8px 10px;
      margin-bottom: 10px;
      background: linear-gradient(135deg, #eef2ff, #eff6ff);
      border: 1px solid #dbeafe;
      border-radius: 10px;
    }

    .active-task-strip-label {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #334155;
    }

    .active-task-strip-timer {
      font-family: 'Inter', monospace;
      font-size: 14px;
      font-weight: 700;
      color: #1e3a8a;
      background: rgba(255, 255, 255, 0.7);
      border: 1px solid #bfdbfe;
      border-radius: 999px;
      padding: 3px 10px;
      letter-spacing: 0.03em;
      min-width: 68px;
      text-align: center;
    }
    
    .challenge-status {
      display: flex;
      align-items: center;
      gap: 16px;
      padding: 16px;
      background: linear-gradient(135deg, #ecfdf5, #d1fae5);
      border-radius: 12px;
      margin-bottom: 16px;
    }
    
    .status-icon {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
    }
    
    .status-icon.running {
      background: linear-gradient(135deg, #10b981, #059669);
      color: white;
      animation: pulse 2s ease-in-out infinite;
    }
    
    .status-text {
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    
    .status-label {
      font-size: 14px;
      font-weight: 600;
      color: #065f46;
    }
    
    .status-time {
      font-size: 13px;
      color: #047857;
      font-family: 'Inter', monospace;
    }
    
    .challenge-actions {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    
    .challenge-action-btn {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 12px 16px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      transition: all 0.2s;
    }
    
    .challenge-action-btn.primary {
      background: #1a1a1a;
      color: white;
    }
    
    .challenge-action-btn.primary:hover {
      background: #000;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    }
    
    .challenge-action-btn.secondary {
      background: #f8fafc;
      color: #1e293b;
      border: 1px solid #e2e8f0;
    }
    
    .challenge-action-btn.secondary:hover {
      background: #f1f5f9;
      border-color: #cbd5e1;
    }
    
    .challenge-action-btn.danger {
      background: #fef2f2;
      color: #dc2626;
      border: 1px solid #fecaca;
    }
    
    .challenge-action-btn.danger:hover {
      background: #fee2e2;
      border-color: #fca5a5;
    }
    
     
    .challenge-modal {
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
    
    .challenge-modal.active {
      display: flex;
    }
    
    .challenge-modal-content {
      background: white;
      border-radius: 16px;
      max-width: 600px;
      width: 90%;
      max-height: 85vh;
      overflow: hidden;
      box-shadow: 0 25px 50px rgba(0, 0, 0, 0.25);
      animation: modalSlideIn 0.3s ease;
      display: flex;
      flex-direction: column;
    }
    
    .challenge-modal-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 20px 24px;
      border-bottom: 1px solid #e2e8f0;
      background: linear-gradient(135deg, #f8fafc, #f1f5f9);
    }
    
    .challenge-modal-header h3 {
      margin: 0;
      font-size: 16px;
      font-weight: 700;
      color: #1e293b;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      min-width: 0;
      flex: 1;
    }
    
    .close-modal-btn {
      background: none;
      border: none;
      width: 32px;
      height: 32px;
      border-radius: 8px;
      cursor: pointer;
      color: #64748b;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s;
      flex-shrink: 0;
    }
    
    .close-modal-btn:hover {
      background: #e2e8f0;
      color: #1e293b;
    }
    
    .challenge-modal-body {
      padding: 24px;
      overflow-y: auto;
      flex: 1;
    }
    
    .challenge-meta {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
      gap: 12px 16px;
      margin-bottom: 20px;
      padding-bottom: 16px;
      border-bottom: 1px solid #e2e8f0;
    }
    
    .meta-item {
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: 0;
    }

    .meta-item.rating-meta {
      align-items: center;
    }

    .rating-stack {
      display: flex;
      flex-direction: row;
      align-items: center;
      gap: 6px;
      min-width: 0;
    }
    
    .meta-item .rating-count {
      font-size: 12px;
      color: #94a3b8;
      margin-left: 0;
      line-height: 1;
    }
    
    .meta-label {
      font-size: 13px;
      color: #64748b;
    }
    
    .meta-value {
      font-size: 13px;
      font-weight: 600;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 6px;
    }
    
    .meta-value i {
      color: #64748b;
    }
    
    .meta-value.avg-time {
      color: #059669;
      font-weight: 600;
    }
    
    .meta-value.avg-time i {
      color: #059669;
    }
    
    .challenge-task-content {
      font-size: 14px;
      line-height: 1.7;
      color: #334155;
    }
    
    .challenge-task-content h3, 
    .challenge-task-content h4 {
      margin: 16px 0 12px 0;
      color: #1e293b;
    }
    
    .challenge-task-content h3:first-child {
      margin-top: 0;
    }
    
    .challenge-task-content ul, 
    .challenge-task-content ol {
      padding-left: 20px;
      margin: 12px 0;
    }
    
    .challenge-task-content li {
      margin: 8px 0;
    }
    
    .challenge-task-content .task-warning {
      background: #fef3c7;
      border: 1px solid #fcd34d;
      border-radius: 8px;
      padding: 12px 16px;
      margin: 16px 0;
      color: #92400e;
    }
    
    .challenge-task-content .task-info {
      background: #dbeafe;
      border: 1px solid #93c5fd;
      border-radius: 8px;
      padding: 12px 16px;
      margin: 16px 0;
      color: #1e40af;
    }
    
    .challenge-task-content .task-tip {
      color: #059669;
      font-style: italic;
    }

     
    .challenge-long-desc {
      font-size: 13.5px;
      color: #475569;
      line-height: 1.7;
      padding: 12px 16px;
      background: #f8fafc;
      border-left: 3px solid #6366f1;
      border-radius: 0 8px 8px 0;
      margin-bottom: 20px;
    }
    
    .challenge-modal-footer {
      padding: 16px 24px;
      border-top: 1px solid #e2e8f0;
      display: flex;
      justify-content: flex-end;
      gap: 12px;
      background: #f8fafc;
    }
    
    .challenge-btn {
      padding: 10px 20px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
    }
    
    .challenge-btn.cancel {
      background: white;
      color: #64748b;
      border: 1px solid #e2e8f0;
    }
    
    .challenge-btn.cancel:hover {
      background: #f1f5f9;
      color: #1e293b;
    }
    
    .challenge-btn.start {
      background: linear-gradient(135deg, #10b981, #059669);
      color: white;
    }
    
    .challenge-btn.start:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);
    }
    
    


    .challenge-card-v2 {
      --card-indigo: #334155;
      --card-blue: #0f172a;
      background: linear-gradient(155deg, #ffffff 0%, #f8fafc 42%, #eef2ff 100%);
      border-radius: 18px;
      overflow: hidden;
      border: 1px solid #dbe3f3;
      box-shadow: 0 16px 36px rgba(15, 23, 42, 0.14);
      transition: transform 0.24s ease, box-shadow 0.24s ease, opacity 0.2s ease;
      position: relative;
      isolation: isolate;
    }

    .challenge-card-v2::before {
      content: '';
      position: absolute;
      right: -52px;
      top: -54px;
      width: 180px;
      height: 180px;
      border-radius: 50%;
      background: radial-gradient(circle at center, rgba(59,130,246,0.26) 0%, rgba(59,130,246,0) 70%);
      pointer-events: none;
      z-index: -1;
    }

    .challenge-card-v2.shuffling {
      transform: scale(0.965) rotateY(8deg);
      opacity: 0.45;
    }

    .challenge-card-v2.completed {
      box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
    }

    .challenge-card-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 12px;
      background: linear-gradient(140deg, #0f172a 0%, #1e293b 55%, #334155 100%);
      gap: 8px;
      border-bottom: 1px solid rgba(148, 163, 184, 0.22);
    }

    .challenge-toolbar {
      display: flex;
      align-items: center;
      gap: 8px;
      width: 100%;
      justify-content: space-between;
    }

    .challenge-type-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 10px;
      border-radius: 999px;
      background: rgba(148, 163, 184, 0.2);
      color: #e2e8f0;
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      white-space: nowrap;
    }

    .challenge-type-pill .material-symbols-rounded {
      font-size: 14px;
    }

    .filter-checkbox {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      cursor: pointer;
      font-size: 11px;
      color: rgba(226, 232, 240, 0.96);
      user-select: none;
      white-space: nowrap;
    }

    .filter-checkbox input { display: none; }

    .filter-checkbox .checkmark {
      width: 15px;
      height: 15px;
      border: 1.5px solid rgba(203, 213, 225, 0.7);
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s;
      background: rgba(15, 23, 42, 0.24);
    }

    .filter-checkbox input:checked + .checkmark {
      background: #60a5fa;
      border-color: #93c5fd;
    }

    .filter-checkbox input:checked + .checkmark::after {
      content: '✓';
      color: #082f49;
      font-size: 10px;
      font-weight: 900;
    }

    .shuffle-btn {
      width: 32px;
      height: 32px;
      border-radius: 10px;
      border: 1px solid rgba(191, 219, 254, 0.35);
      background: rgba(59, 130, 246, 0.22);
      color: #eff6ff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }

    .shuffle-btn:hover {
      background: rgba(59, 130, 246, 0.38);
      transform: translateY(-1px) rotate(18deg);
    }

    .challenge-card-body {
      padding: 14px 14px 10px;
      text-align: left;
    }

    .challenge-main-row {
      display: grid;
      grid-template-columns: 58px 1fr;
      gap: 14px;
      align-items: start;
      margin-bottom: 10px;
    }

    .challenge-orb {
      width: 58px;
      height: 58px;
      border-radius: 14px;
      background: linear-gradient(145deg, #dbeafe, #e0e7ff);
      border: 1px solid #bfdbfe;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: inset 0 1px 0 rgba(255,255,255,0.8), 0 6px 14px rgba(37,99,235,0.15);
    }

    .challenge-emoji {
      font-size: 35px;
      line-height: 1;
      margin: 0 0 2px;
      filter: drop-shadow(0 2px 2px rgba(30, 64, 175, 0.18));
    }

    .challenge-name {
      font-size: 18px;
      font-weight: 800;
      color: #0f172a;
      margin: 0 0 6px;
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      line-height: 1.2;
    }

    .completed-badge {
      font-size: 10px;
      background: #ffedd5;
      color: #9a3412;
      border: 1px solid #fdba74;
      padding: 3px 8px;
      border-radius: 999px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }

    .challenge-description {
      font-size: 12.5px;
      color: #475569;
      margin: 0;
      line-height: 1.45;
    }

    .challenge-tags {
      display: flex;
      flex-wrap: wrap;
      gap: 7px;
      margin: 8px 0 10px;
    }

    .challenge-tag {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      font-size: 10.5px;
      background: linear-gradient(135deg, #ffffff, #eef4ff);
      color: #1e3a8a;
      padding: 4px 10px;
      border-radius: 999px;
      font-weight: 700;
      border: 1px solid #bfdbfe;
      box-shadow: 0 2px 8px rgba(59, 130, 246, 0.12);
      transition: all 0.2s ease;
    }

    .challenge-tag::before {
      content: '';
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: linear-gradient(135deg, #38bdf8, #2563eb);
      box-shadow: 0 0 0 2px rgba(147, 197, 253, 0.3);
    }

    .challenge-tag:hover {
      background: linear-gradient(135deg, #e6f0ff, #dbeafe);
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(37, 99, 235, 0.18);
    }

    .challenge-meta {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 8px;
      padding-top: 0;
    }

    .challenge-card-body .meta-item {
      min-height: 54px;
      border-radius: 10px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 6px 8px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 4px;
      text-align: center;
    }

    .challenge-card-body .meta-label {
      font-size: 9px;
      text-transform: uppercase;
      letter-spacing: 0.07em;
      color: #64748b;
      font-weight: 700;
      line-height: 1;
    }

    .challenge-card-body .meta-value {
      font-size: 12px;
      color: #0f172a;
      font-weight: 700;
      line-height: 1.1;
    }

    .difficulty-dots {
      display: flex;
      gap: 4px;
      justify-content: center;
    }

    .difficulty-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: #cbd5e1;
      transition: all 0.2s;
    }

    .difficulty-dot.filled {
      background: linear-gradient(135deg, #f97316, #f59e0b);
      box-shadow: 0 0 0 1px rgba(249, 115, 22, 0.22);
    }

    .challenge-card-footer {
      padding: 10px 14px 14px;
      background: #ffffff;
      border-top: 1px solid #e2e8f0;
    }

    .classroom-toolbar {
      justify-content: space-between;
      gap: 8px;
      flex-wrap: nowrap;
    }

    .classroom-pill {
      background: #dbeafe;
      color: #1e3a8a;
      border-color: #bfdbfe;
    }

    .classroom-pill .material-symbols-rounded {
      font-size: 13px;
    }

    .classroom-name {
      font-size: 11px;
      font-weight: 700;
      color: #475569;
      max-width: 60%;
      text-overflow: ellipsis;
      white-space: nowrap;
      overflow: hidden;
      text-align: right;
    }

    .classroom-orb {
      background: linear-gradient(145deg, #dbeafe, #e0e7ff);
      border: 1px solid #bfdbfe;
      box-shadow: inset 0 1px 0 rgba(255,255,255,0.8), 0 6px 14px rgba(37,99,235,0.15);
    }

    .classroom-card-v2 {
      border-color: #d8def5;
    }

    .classroom-card-v2::before {
      background: radial-gradient(circle at center, rgba(99, 102, 241, 0.24) 0%, rgba(99, 102, 241, 0) 74%);
    }

    .classroom-card-v2 .challenge-card-header {
      background: linear-gradient(140deg, #0f172a 0%, #1e293b 55%, #334155 100%);
    }

    .classroom-card-v2 .challenge-description {
      margin-top: 8px;
    }

    .classroom-card-v2 .start-challenge-btn {
      background: linear-gradient(135deg, #0f172a, #1e293b 55%, #334155);
    }

    .classroom-card-v2 .start-challenge-btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.24);
      filter: brightness(1.06);
    }

    .classroom-badges {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-top: 2px;
    }

    .classroom-badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      border-radius: 999px;
      padding: 3px 8px;
      font-size: 10px;
      font-weight: 700;
      border: 1px solid transparent;
      line-height: 1;
    }

    .classroom-badge.required {
      background: #dcfce7;
      color: #166534;
      border-color: #86efac;
    }

    .classroom-badge.due {
      background: #e0f2fe;
      color: #075985;
      border-color: #bae6fd;
    }

    .classroom-badge.overdue {
      background: #fee2e2;
      color: #991b1b;
      border-color: #fecaca;
    }

    .classroom-badge.mult {
      background: #fef3c7;
      color: #92400e;
      border-color: #fcd34d;
    }

    .start-challenge-btn {
      width: 100%;
      padding: 12px 14px;
      border-radius: 11px;
      border: none;
      background: linear-gradient(135deg, #0f172a, #1e293b 55%, #334155);
      color: #f8fafc;
      font-size: 14px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: all 0.2s ease;
      letter-spacing: 0.01em;
    }

    .start-challenge-btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.24);
      filter: brightness(1.06);
    }

    .start-challenge-btn:active {
      transform: translateY(0);
    }

    .btn-icon {
      font-size: 12px;
      line-height: 1;
    }

    @media (max-width: 1320px) {
      .challenge-toolbar {
        flex-wrap: wrap;
        justify-content: flex-start;
      }

      .challenge-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    
     
    .challenge-task-content .task-header {
      margin-bottom: 16px;
    }
    
    .challenge-task-content .task-badge {
      display: inline-block;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .challenge-task-content .task-badge.beginner {
      background: #d1fae5;
      color: #059669;
    }
    
    .challenge-task-content .task-badge.intermediate {
      background: #fef3c7;
      color: #b45309;
    }
    
    .challenge-task-content .task-badge.advanced {
      background: #fee2e2;
      color: #dc2626;
    }
    
    .challenge-task-content .component-list {
      display: grid;
      gap: 8px;
      margin: 12px 0;
    }
    
    .challenge-task-content .component-item {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 10px 14px;
      background: #f8fafc;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
    }
    
    .challenge-task-content .component-icon {
      font-size: 18px;
    }
    
    .challenge-task-content .schema {
      background: #1e293b;
      color: #94a3b8;
      padding: 16px;
      border-radius: 8px;
      font-family: 'Fira Code', 'Consolas', monospace;
      font-size: 12px;
      line-height: 1.6;
      overflow-x: auto;
    }

    


    
    .validation-error {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      padding: 12px 16px;
      background: linear-gradient(135deg, #fef2f2, #fee2e2);
      border: 1px solid #fca5a5;
      border-radius: 10px;
      margin-bottom: 12px;
      animation: slideIn 0.3s ease;
    }
    
    .validation-error.shake {
      animation: shake 0.5s ease;
    }
    
    .validation-error.fade-out {
      opacity: 0;
      transform: translateY(-10px);
      transition: all 0.3s ease;
    }
    
    .validation-error .error-icon {
      color: #dc2626;
      font-size: 20px;
      flex-shrink: 0;
    }
    
    .validation-error .error-content {
      flex: 1;
    }
    
    .validation-error .error-content strong {
      color: #991b1b;
      display: block;
      margin-bottom: 4px;
    }
    
    .validation-error .validation-hints {
      margin: 8px 0 0 0;
      padding-left: 16px;
      font-size: 12px;
      color: #b91c1c;
    }
    
    .validation-error .validation-hints li {
      margin: 4px 0;
    }
    
    @keyframes shake {
      0%, 100% { transform: translateX(0); }
      20% { transform: translateX(-8px); }
      40% { transform: translateX(8px); }
      60% { transform: translateX(-8px); }
      80% { transform: translateX(8px); }
    }
    
    @keyframes slideIn {
      from { opacity: 0; transform: translateY(-10px); }
      to { opacity: 1; transform: translateY(0); }
    }

    


    
    .completion-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.7);
      backdrop-filter: blur(8px);
      z-index: 10001;
      align-items: center;
      justify-content: center;
      opacity: 0;
      transition: opacity 0.3s ease;
    }
    
    .completion-modal.active {
      display: flex;
      opacity: 1;
    }
    
    .completion-modal-content {
      background: white;
      border-radius: 24px;
      max-width: 480px;
      width: 90%;
      max-height: 85vh;
      overflow: hidden;
      box-shadow: 0 25px 80px rgba(0, 0, 0, 0.4);
      animation: celebrationPop 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
      position: relative;
      display: flex;
      flex-direction: column;
    }
    
    @keyframes celebrationPop {
      0% { transform: scale(0.5); opacity: 0; }
      50% { transform: scale(1.05); }
      100% { transform: scale(1); opacity: 1; }
    }
    
     
    .confetti-container {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      pointer-events: none;
      overflow: hidden;
      z-index: 1;
    }
    
    .confetti {
      position: absolute;
      top: -20px;
      border-radius: 2px;
      animation: confettiFall 3s ease-in-out forwards;
      animation-play-state: paused;
    }
    
    @keyframes confettiFall {
      0% { 
        transform: translateY(0) rotate(0deg); 
        opacity: 1;
      }
      100% { 
        transform: translateY(500px) rotate(720deg); 
        opacity: 0;
      }
    }
    
     
    .completion-body {
      padding: 24px 24px 16px;
      text-align: center;
      position: relative;
      z-index: 2;
      overflow-y: auto;
      flex: 1;
      min-height: 0;
    }
    
    .completion-icon {
      position: relative;
      display: inline-block;
      margin-bottom: 16px;
    }
    
    .completion-icon .trophy {
      font-size: 64px;
      animation: trophyBounce 1s ease infinite;
    }
    
    .completion-icon .sparkles {
      position: absolute;
      top: -10px;
      right: -10px;
      font-size: 24px;
      animation: sparkle 1.5s ease infinite;
    }
    
    @keyframes trophyBounce {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-8px); }
    }
    
    @keyframes sparkle {
      0%, 100% { opacity: 1; transform: scale(1); }
      50% { opacity: 0.5; transform: scale(1.2); }
    }
    
    .completion-title {
      font-size: 22px;
      font-weight: 800;
      color: #1e293b;
      margin: 0 0 6px 0;
      background: linear-gradient(135deg, #10b981, #059669);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    
    .completion-subtitle {
      font-size: 14px;
      color: #64748b;
      margin: 0 0 16px 0;
    }
    
    .completion-stats {
      display: flex;
      justify-content: center;
      gap: 20px;
      margin-bottom: 16px;
    }
    
    .stat-item {
      text-align: center;
    }
    
    .stat-icon {
      font-size: 24px;
      margin-bottom: 4px;
    }
    
    .stat-value {
      font-size: 24px;
      font-weight: 700;
      color: #1e293b;
      font-family: 'Inter', monospace;
    }
    
    .stat-label {
      font-size: 12px;
      color: #94a3b8;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .completion-message {
      background: linear-gradient(135deg, #ecfdf5, #d1fae5);
      border-radius: 10px;
      padding: 12px;
      margin-bottom: 16px;
      color: #065f46;
      font-size: 13px;
    }
    
     
    .completion-rating {
      margin-bottom: 12px;
    }
    
    .rating-label {
      font-size: 13px;
      color: #64748b;
      margin-bottom: 8px;
    }
    
    .star-rating {
      display: flex;
      justify-content: center;
      gap: 6px;
    }
    
    .rating-star {
      font-size: 28px;
      color: #e2e8f0;
      cursor: pointer;
      transition: all 0.2s;
    }
    
    .rating-star:hover,
    .rating-star.hover {
      color: #fbbf24;
      transform: scale(1.1);
    }
    
    .rating-star.active {
      color: #f59e0b;
    }
    
     
    .completion-comment {
      text-align: left;
    }
    
    .completion-comment label {
      display: block;
      font-size: 12px;
      color: #64748b;
      margin-bottom: 6px;
    }
    
    .completion-comment textarea {
      width: 100%;
      min-height: 60px;
      max-height: 100px;
      padding: 10px;
      border: 2px solid #e2e8f0;
      border-radius: 8px;
      font-size: 13px;
      resize: vertical;
      font-family: inherit;
      transition: border-color 0.2s;
      box-sizing: border-box;
    }
    
    .completion-comment textarea:focus {
      outline: none;
      border-color: #10b981;
    }
    
    .completion-comment textarea::placeholder {
      color: #94a3b8;
    }
    
     
    .completion-footer {
      padding: 12px 20px;
      background: #f8fafc;
      border-top: 1px solid #e2e8f0;
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      flex-shrink: 0;
      border-radius: 0 0 24px 24px;
    }
    
    .completion-btn {
      padding: 10px 20px;
      border-radius: 10px;
      border: none;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 6px;
      transition: all 0.2s;
    }
    
    .completion-btn.secondary {
      background: white;
      color: #64748b;
      border: 1px solid #e2e8f0;
    }
    
    .completion-btn.secondary:hover {
      background: #f1f5f9;
      color: #1e293b;
    }
    
    .completion-btn.primary {
      background: linear-gradient(135deg, #10b981, #059669);
      color: white;
    }
    
    .completion-btn.primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);
    }

     
    .api-warning {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      backdrop-filter: blur(5px);
      z-index: 9999;
      display: none;
      align-items: center;
      justify-content: center;
    }
    
    .api-warning.active {
      display: flex;
    }
    
    .api-warning-content {
      background: white;
      border-radius: 20px;
      padding: 40px;
      max-width: 500px;
      text-align: center;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    }
    
    .api-warning-content h3 {
      color: #ef4444;
      margin: 0 0 20px;
      font-size: 20px;
    }
    
    .api-warning-content p {
      color: #64748b;
      margin: 12px 0;
      line-height: 1.6;
    }
    
    .api-warning-content .contact {
      background: #fef2f2;
      border: 1px solid #fee2e2;
      color: #dc2626;
      padding: 16px;
      border-radius: 12px;
      margin: 20px 0;
      font-weight: 600;
    }
    
    .api-warning-content button {
      background: #ef4444;
      color: white;
      border: none;
      padding: 12px 24px;
      border-radius: 10px;
      cursor: pointer;
      margin-top: 20px;
      font-weight: 600;
    }
    
     
    .api-config-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      backdrop-filter: blur(5px);
      z-index: 9999;
      align-items: center;
      justify-content: center;
    }
    
    .api-config-modal.active {
      display: flex;
    }
    
    .api-modal-content {
      background: white;
      border-radius: 20px;
      padding: 32px;
      max-width: 500px;
      width: 90%;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    }
    
    .api-modal-content h3 {
      margin: 0 0 24px;
      font-size: 20px;
      color: #1e293b;
    }
    
    .api-modal-content label {
      display: block;
      font-size: 14px;
      font-weight: 600;
      color: #475569;
      margin-bottom: 8px;
    }
    
    .api-modal-content input {
      width: 100%;
      padding: 12px;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      font-size: 14px;
      margin-bottom: 20px;
    }
    
    .api-modal-content input:focus {
      outline: none;
      border-color: #1a73e8;
    }
    
    .api-modal-actions {
      display: flex;
      gap: 12px;
      justify-content: flex-end;
    }
    
    .api-modal-btn {
      padding: 10px 20px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      transition: all 0.2s;
    }
    
    .api-modal-btn.cancel {
      background: #f1f5f9;
      color: #64748b;
    }
    
    .api-modal-btn.cancel:hover {
      background: #e2e8f0;
    }
    
    .api-modal-btn.save {
      background: #1a1a1a;
      color: white;
    }
    
    .api-modal-btn.save:hover {
      background: #000;
    }
    
     
    .save-layout-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      backdrop-filter: blur(5px);
      z-index: 9999;
      align-items: center;
      justify-content: center;
    }
    
    .save-layout-modal.active {
      display: flex;
    }
    
    .save-layout-content {
      background: white;
      border-radius: 20px;
      padding: 32px;
      max-width: 500px;
      width: 90%;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    }
    
    .save-layout-content h3 {
      margin: 0 0 24px;
      font-size: 20px;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .save-layout-content label {
      display: block;
      font-size: 14px;
      font-weight: 600;
      color: #475569;
      margin-bottom: 8px;
    }
    
    .save-layout-content input,
    .save-layout-content textarea {
      width: 100%;
      padding: 12px;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      font-size: 14px;
      margin-bottom: 20px;
      font-family: 'Inter', sans-serif;
    }
    
    .save-layout-content textarea {
      min-height: 80px;
      resize: vertical;
    }
    
    .save-layout-content input:focus,
    .save-layout-content textarea:focus {
      outline: none;
      border-color: #1a73e8;
    }
    
    .save-layout-actions {
      display: flex;
      gap: 12px;
      justify-content: flex-end;
    }
    
    .save-layout-btn {
      padding: 10px 20px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      transition: all 0.2s;
    }
    
    .save-layout-btn.cancel {
      background: #f1f5f9;
      color: #64748b;
    }
    
    .save-layout-btn.cancel:hover {
      background: #e2e8f0;
    }
    
    .save-layout-btn.save,
    .save-layout-btn.save-as {
      background: #1a73e8;
      color: white;
    }
    
    .save-layout-btn.save:hover,
    .save-layout-btn.save-as:hover {
      background: #1557b0;
    }
    
     
    .save-dialog-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      backdrop-filter: blur(5px);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 10000;
    }
    
    .save-dialog {
      background: white;
      border-radius: 16px;
      padding: 32px;
      max-width: 500px;
      width: 90%;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    }
    
    .save-dialog h3 {
      margin: 0 0 24px 0;
      font-size: 20px;
      color: #1e293b;
      font-weight: 700;
    }
    
    .save-dialog .form-group {
      margin-bottom: 20px;
    }
    
    .save-dialog label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      color: #475569;
      margin-bottom: 6px;
    }
    
    .save-dialog input,
    .save-dialog textarea {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      font-family: 'Inter', sans-serif;
      transition: border-color 0.2s;
    }
    
    .save-dialog input:focus,
    .save-dialog textarea:focus {
      outline: none;
      border-color: #1a73e8;
    }
    
    .save-dialog textarea {
      resize: vertical;
    }
    
    .dialog-actions {
      display: flex;
      gap: 12px;
      justify-content: flex-end;
      margin-top: 24px;
    }
    
    .btn-cancel,
    .btn-save {
      padding: 10px 20px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      transition: all 0.2s;
    }
    
    .btn-cancel {
      background: #f1f5f9;
      color: #64748b;
    }
    
    .btn-cancel:hover {
      background: #e2e8f0;
    }
    
    .btn-save {
      background: #1a73e8;
      color: white;
    }
    
    .btn-save:hover {
      background: #1557b0;
    }
    
     
    .apparatus-notification {
      position: fixed;
      top: 80px;
      right: 20px;
      padding: 16px 20px;
      border-radius: 12px;
      font-size: 14px;
      font-weight: 600;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
      transform: translateX(400px);
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      z-index: 10001;
    }
    
    .apparatus-notification.show {
      transform: translateX(0);
    }
    
    .apparatus-notification-success {
      background: #10b981;
      color: white;
    }
    
    .apparatus-notification-error {
      background: #ef4444;
      color: white;
    }
    
    .apparatus-notification-warning {
      background: #f59e0b;
      color: white;
    }
    
    .apparatus-notification-info {
      background: #1a73e8;
      color: white;
    }

    


    
    .score-display {
      background: linear-gradient(135deg, #10b981, #059669);
      border-radius: 16px;
      padding: 16px 20px;
      margin-bottom: 16px;
      color: white;
      transition: background 0.3s;
    }
    
    .score-display.score-high {
      background: linear-gradient(135deg, #10b981, #059669);
    }
    
    .score-display.score-medium {
      background: linear-gradient(135deg, #f59e0b, #d97706);
    }
    
    .score-display.score-low {
      background: linear-gradient(135deg, #ef4444, #dc2626);
    }
    
    .score-value {
      display: flex;
      align-items: baseline;
      justify-content: center;
      gap: 8px;
      margin-bottom: 8px;
    }
    
    .score-value #scoreCounter {
      font-size: 36px;
      font-weight: 800;
      font-family: 'Inter', sans-serif;
      transition: transform 0.15s, color 0.15s;
    }
    
    .score-value #scoreCounter.penalty-flash {
      transform: scale(0.9);
      animation: penaltyFlash 0.3s ease;
    }
    
    @keyframes penaltyFlash {
      0%, 100% { opacity: 1; }
      50% { opacity: 0.5; }
    }
    
    .score-label {
      font-size: 14px;
      opacity: 0.9;
      text-transform: uppercase;
      letter-spacing: 1px;
    }
    
    .score-progress {
      height: 6px;
      background: rgba(255, 255, 255, 0.3);
      border-radius: 3px;
      overflow: hidden;
    }
    
    .score-bar {
      height: 100%;
      background: white;
      border-radius: 3px;
      transition: width 0.3s ease;
    }
    
     
    .score-breakdown {
      font-size: 12px;
      color: #64748b;
      text-align: center;
      padding: 8px 12px;
      background: #f8fafc;
      border-radius: 8px;
      margin-bottom: 16px;
    }
    
    .score-breakdown.perfect {
      background: linear-gradient(135deg, #ecfdf5, #d1fae5);
      color: #059669;
      font-weight: 600;
    }

    


    
    .hints-section {
      background: #f8fafc;
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 16px;
    }
    
    .hints-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 12px;
    }
    
    .hints-title {
      font-size: 13px;
      font-weight: 600;
      color: #475569;
    }
    
    .hints-cost {
      font-size: 11px;
      color: #94a3b8;
      background: #e2e8f0;
      padding: 2px 8px;
      border-radius: 10px;
    }
    
    .hints-buttons {
      display: flex;
      gap: 8px;
      margin-bottom: 12px;
    }
    
    .hint-btn {
      flex: 1;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
      padding: 12px 8px;
      background: white;
      border: 2px solid #e2e8f0;
      border-radius: 10px;
      cursor: pointer;
      transition: all 0.2s;
    }
    
    .hint-btn:hover:not(.used) {
      border-color: #fbbf24;
      background: #fffbeb;
    }
    
    .hint-btn.used {
      background: #f1f5f9;
      border-color: #e2e8f0;
      cursor: default;
      opacity: 0.6;
    }
    
    .hint-icon {
      font-size: 20px;
    }
    
    .hint-label {
      font-size: 11px;
      color: #64748b;
      font-weight: 500;
    }
    
     
    .special-hint-section {
      text-align: center;
    }
    
    .special-hint-btn {
      width: 100%;
      padding: 12px 16px;
      background: #f8fafc;
      color: #1e293b;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: all 0.2s;
    }
    
    .special-hint-btn:hover:not(.used) {
      background: #f1f5f9;
      border-color: #cbd5e1;
      transform: none;
      box-shadow: none;
    }
    
    .special-hint-btn.used {
      background: #e2e8f0;
      color: #64748b;
      cursor: default;
    }
    
    .special-hint-icon {
      font-size: 18px;
    }
    
    .special-hint-desc {
      font-size: 11px;
      color: #94a3b8;
      margin: 8px 0 0 0;
    }

    


    
    .leaderboard-section {
      background: white;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      overflow: hidden;
      margin-bottom: 16px;
    }
    
    .leaderboard-header {
      padding: 12px 16px;
      background: linear-gradient(135deg, #f8fafc, #f1f5f9);
      border-bottom: 1px solid #e2e8f0;
      font-size: 13px;
      font-weight: 600;
      color: #475569;
    }
    
    .leaderboard-header i {
      color: #f59e0b;
      margin-right: 8px;
    }
    
    .leaderboard-content {
      max-height: 180px;
      overflow-y: auto;
    }
    
    .leaderboard-entry {
      display: flex;
      align-items: center;
      padding: 10px 16px;
      border-bottom: 1px solid #f1f5f9;
      font-size: 13px;
    }
    
    .leaderboard-entry:last-child {
      border-bottom: none;
      border-bottom-left-radius: 11px;
      border-bottom-right-radius: 11px;
    }
    
    .leaderboard-entry:first-child {
      border-top-left-radius: 0;
      border-top-right-radius: 0;
    }
    
    .leaderboard-entry.top-1 {
      background: linear-gradient(135deg, #fef3c7, #fde68a);
    }
    
    .leaderboard-entry.top-2 {
      background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
    }
    
    .leaderboard-entry.top-3 {
      background: linear-gradient(135deg, #fef3c7, #fed7aa);
    }
    
    .leaderboard-rank {
      width: 24px;
      font-weight: 700;
      color: #64748b;
    }
    
    .leaderboard-entry.top-1 .leaderboard-rank { color: #b45309; }
    .leaderboard-entry.top-2 .leaderboard-rank { color: #64748b; }
    .leaderboard-entry.top-3 .leaderboard-rank { color: #c2410c; }
    
    .leaderboard-name {
      flex: 1;
      color: #1e293b;
      font-weight: 500;
    }
    
    .leaderboard-score {
      font-size: 13px;
      font-weight: 600;
      color: #059669;
      background: #d1fae5;
      padding: 4px 10px;
      border-radius: 10px;
    }
    
    .leaderboard-loading,
    .leaderboard-empty {
      padding: 24px;
      text-align: center;
      color: #94a3b8;
      font-size: 13px;
    }
    
     
    .leaderboard-entry.current-user {
      background: linear-gradient(135deg, #dbeafe, #bfdbfe) !important;
      border: 2px solid #3b82f6;
    }
    
    .leaderboard-entry.current-user .leaderboard-name {
      color: #1d4ed8;
      font-weight: 700;
    }

    


    
    .challenge-abandon {
      margin-top: 8px;
    }
    
    .challenge-abandon-btn {
      width: 100%;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 12px 16px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      transition: all 0.2s;
      background: #ef4444;
      color: white;
    }
    
    .challenge-abandon-btn:hover {
      background: #dc2626;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
    }

    


    
    .validation-error-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      backdrop-filter: blur(4px);
      z-index: 10001;
      align-items: center;
      justify-content: center;
    }
    
    .validation-error-modal.active {
      display: flex;
    }
    
    .validation-error-modal-content {
      background: white;
      border-radius: 20px;
      padding: 32px;
      max-width: 400px;
      width: 90%;
      text-align: center;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
      animation: errorPop 0.3s ease;
    }
    
    .validation-error-modal-content.shake {
      animation: errorShake 0.5s ease;
    }
    
    @keyframes errorPop {
      from { transform: scale(0.9); opacity: 0; }
      to { transform: scale(1); opacity: 1; }
    }
    
    @keyframes errorShake {
      0%, 100% { transform: translateX(0); }
      10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
      20%, 40%, 60%, 80% { transform: translateX(5px); }
    }
    
    .validation-error-icon {
      width: 64px;
      height: 64px;
      background: linear-gradient(135deg, #fef2f2, #fee2e2);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 16px;
    }
    
    .validation-error-icon i {
      font-size: 28px;
      color: #ef4444;
    }
    
    .validation-error-title {
      font-size: 20px;
      font-weight: 700;
      color: #1e293b;
      margin: 0 0 8px 0;
    }
    
    .validation-error-message {
      font-size: 14px;
      color: #64748b;
      line-height: 1.6;
      margin-bottom: 16px;
    }
    
    .validation-error-penalty {
      background: #fef2f2;
      border-radius: 10px;
      padding: 12px;
      margin-bottom: 20px;
    }
    
    .penalty-badge {
      display: inline-block;
      background: #ef4444;
      color: white;
      font-size: 12px;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 20px;
      margin-bottom: 4px;
    }
    
    .penalty-info {
      display: block;
      font-size: 12px;
      color: #94a3b8;
    }
    
    .validation-error-btn {
      width: 100%;
      padding: 14px;
      background: linear-gradient(135deg, #3b82f6, #2563eb);
      color: white;
      border: none;
      border-radius: 10px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: all 0.2s;
    }
    
    .validation-error-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
    }

    


    
    .hint-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.5);
      backdrop-filter: blur(4px);
      z-index: 10001;
      align-items: center;
      justify-content: center;
    }
    
    .hint-modal.active {
      display: flex;
    }
    
    .hint-modal-content {
      background: white;
      border-radius: 16px;
      max-width: 380px;
      width: 90%;
      overflow: hidden;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
      animation: hintSlide 0.3s ease;
    }
    
    @keyframes hintSlide {
      from { transform: translateY(-20px); opacity: 0; }
      to { transform: translateY(0); opacity: 1; }
    }
    
    .hint-modal-header {
      background: linear-gradient(135deg, #fef3c7, #fde68a);
      padding: 16px 20px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .hint-modal-icon {
      font-size: 24px;
    }
    
    .hint-modal-title {
      font-size: 16px;
      font-weight: 700;
      color: #92400e;
    }
    
    .hint-modal-body {
      padding: 20px;
      font-size: 14px;
      color: #475569;
      line-height: 1.6;
    }
    
    .hint-modal-footer {
      padding: 16px 20px;
      border-top: 1px solid #e2e8f0;
    }
    
    .hint-modal-btn {
      width: 100%;
      padding: 12px;
      background: #fbbf24;
      color: #92400e;
      border: none;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
    }
    
    .hint-modal-btn:hover {
      background: #f59e0b;
    }

    


    .panel-toggle-bar {
      display: none;  
      position: fixed;
      bottom: 16px;
      left: 50%;
      transform: translateX(-50%);
      z-index: 900;
      background: rgba(255,255,255,0.95);
      backdrop-filter: blur(12px);
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 6px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.12);
      gap: 4px;
    }

    .panel-toggle-btn {
      background: #f1f5f9;
      border: none;
      padding: 10px 16px;
      border-radius: 10px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      color: #475569;
      display: flex;
      align-items: center;
      gap: 6px;
      transition: all 0.2s;
      white-space: nowrap;
    }

    .panel-toggle-btn:hover {
      background: #e2e8f0;
      color: #1e293b;
    }

    .panel-toggle-btn.active {
      background: #1a1a1a;
      color: white;
    }

    .panel-toggle-btn .material-symbols-rounded {
      font-size: 18px;
    }

     
    .panel-overlay {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.3);
      backdrop-filter: blur(2px);
      z-index: 800;
    }

    .panel-overlay.active {
      display: block;
    }

    


    
     
    @media (max-width: 1200px) {
      #leftStack {
        width: 220px;
      }

      #rightStack {
        width: 270px;
      }

      .workspace-header {
        padding: 0 16px;
        height: 56px;
      }

      .quick-layouts {
        display: none;
      }

      .header-title span {
        display: none;
      }

      .header-title h1 {
        font-size: 16px;
      }

      .back-btn {
        padding: 6px 12px;
        font-size: 13px;
      }

      .api-config-btn {
        padding: 6px 10px;
        font-size: 13px;
      }

      .api-config-btn i,
      .api-config-btn span:last-child {
        display: none;
      }

      .api-config-btn .api-status-indicator {
        display: block;
      }

      .user-btn span {
        display: none;
      }

      .canvas-toolbar {
        gap: 4px;
        padding: 6px 10px;
      }

      .toolbar-btn {
        padding: 5px 10px;
        font-size: 12px;
      }

      .comp-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 6px;
      }

      .comp-card {
        min-height: 68px;
        height: 68px;
      }

      section h2 {
        font-size: 13px;
        margin-bottom: 10px;
      }

      section {
        padding: 12px;
      }
    }

     
    @media (min-width: 851px) and (max-width: 1120px),
           (min-width: 851px) and (max-height: 760px) {
      #leftStack {
        width: 210px;
      }

      #rightStack {
        width: 300px;
      }

      .classroom-challenge-panel {
        padding-bottom: 16px;
      }

      .classroom-header-bar {
        gap: 8px;
        margin: -14px -14px 12px;
        padding: 10px 12px;
      }

      .classroom-header-bar .class-badge {
        max-width: 132px;
        padding: 5px 8px;
        font-size: 10px;
      }

      .classroom-header-timer {
        min-width: 74px;
        font-size: 16px;
        padding: 5px 10px;
      }

      .active-challenge-view {
        padding: 10px 0 0;
      }

      .active-task-strip {
        gap: 8px;
        padding: 7px 8px;
        margin-bottom: 8px;
      }

      .active-task-strip-label {
        font-size: 10px;
      }

      .active-task-strip-timer {
        min-width: 62px;
        padding: 3px 8px;
        font-size: 13px;
      }

      .score-display {
        padding: 14px 16px;
        margin-bottom: 12px;
        border-radius: 14px;
      }

      .score-value {
        gap: 6px;
      }

      .score-value #scoreCounter {
        font-size: 32px;
      }

      .score-label {
        font-size: 12px;
        letter-spacing: 0.08em;
      }

      .challenge-actions {
        gap: 6px;
      }

      .challenge-action-btn {
        padding: 10px 12px;
        font-size: 12px;
        border-radius: 10px;
      }

      .hints-section {
        padding: 12px;
        margin-bottom: 12px;
      }

      .hints-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 6px;
        margin-bottom: 10px;
      }

      .hints-buttons {
        gap: 6px;
        margin-bottom: 10px;
      }

      .hint-btn {
        padding: 10px 6px;
      }

      .hint-icon {
        font-size: 18px;
      }

      .hint-label {
        font-size: 10px;
      }

      .special-hint-btn {
        padding: 10px 12px;
        font-size: 12px;
        gap: 6px;
      }

      .special-hint-desc {
        font-size: 10px;
        margin-top: 6px;
      }
    }

     
    @media (max-width: 850px) {
      .panel-toggle-bar {
        display: flex;
      }

      #leftStack {
        position: fixed;
        top: 0;
        left: 0;
        width: min(300px, 80vw);
        height: 100%;
        max-height: 100%;
        z-index: 850;
        background: #f1f5f9;
        padding: 16px;
        transform: translateX(-100%);
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 4px 0 20px rgba(0,0,0,0.1);
        border-radius: 0;
        overflow-y: auto;
      }

      #leftStack.panel-open {
        transform: translateX(0);
      }

      #rightStack {
        position: fixed;
        top: 0;
        right: 0;
        width: min(320px, 85vw);
        height: 100%;
        max-height: 100%;
        z-index: 850;
        background: #f1f5f9;
        padding: 16px;
        transform: translateX(100%);
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: -4px 0 20px rgba(0,0,0,0.1);
        border-radius: 0;
        overflow-y: auto;
      }

      #rightStack.panel-open {
        transform: translateX(0);
      }

      .canvas-toolbar {
        flex-wrap: wrap;
      }

      .preset-select {
        max-width: 140px;
        font-size: 12px;
      }

      .toolbar-btn {
        padding: 5px 8px;
        font-size: 11px;
      }

      .toolbar-divider {
        display: none;
      }
    }

     
    @media (max-width: 700px) {
      .workspace-header {
        padding: 6px 12px;
        flex-wrap: wrap;
        gap: 8px;
        height: auto;
        min-height: 48px;
      }

      .header-left {
        gap: 10px;
      }

      .header-title img {
        width: 26px;
        height: 26px;
      }

      .header-title h1 {
        font-size: 14px;
      }

      .back-btn {
        padding: 5px 10px;
        font-size: 12px;
        border-radius: 6px;
      }

      .back-btn i {
        display: none;
      }

      .header-title img {
        display: none;
      }

      .header-right {
        gap: 8px;
      }

      .api-config-btn {
        padding: 5px 8px;
        border-radius: 6px;
      }

      .user-btn {
        padding: 5px 8px;
        border-radius: 6px;
      }

      .user-btn i.material-symbols-rounded {
        font-size: 20px;
      }

      section {
        padding: 10px;
        border-radius: 10px;
      }

      .canvas-toolbar {
        padding: 6px;
        border-radius: 8px;
        gap: 4px;
      }

      .toolbar-btn {
        padding: 5px 8px;
        font-size: 10px;
      }

      .zoom-controls {
        right: 8px;
        bottom: 8px;
        padding: 4px;
        gap: 4px;
      }

      .zoom-controls button {
        width: 34px;
        height: 34px;
        font-size: 18px;
      }

      .panel-toggle-bar {
        bottom: 12px;
        padding: 4px;
        border-radius: 12px;
      }

      .panel-toggle-btn {
        padding: 8px 12px;
        font-size: 12px;
        border-radius: 8px;
      }

      #canvasWrap {
        min-height: 50vh;
      }

       
      .challenge-modal-content,
      .save-layout-content,
      .api-modal-content,
      .save-dialog,
      .validation-modal-content,
      .completion-modal-content {
        width: 95%;
        max-width: none;
        border-radius: 12px;
      }
    }

    .prelab-resolution-guard {
      position: fixed;
      inset: 0;
      z-index: 30000;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 24px;
      background: radial-gradient(circle at 20% 10%, #1e293b 0%, #0f172a 55%, #020617 100%);
      color: #e2e8f0;
      text-align: center;
    }

    .prelab-resolution-guard__box {
      width: min(100%, 560px);
      border: 1px solid rgba(148, 163, 184, 0.28);
      background: rgba(15, 23, 42, 0.88);
      border-radius: 16px;
      box-shadow: 0 24px 60px rgba(2, 6, 23, 0.55);
      padding: 24px;
    }

    .prelab-resolution-guard__title {
      margin: 0 0 10px;
      font-size: 24px;
      font-weight: 800;
      color: #f8fafc;
    }

    .prelab-resolution-guard__text {
      margin: 0;
      color: #cbd5e1;
      line-height: 1.55;
      font-size: 15px;
    }

    .prelab-resolution-guard__hint {
      margin-top: 14px;
      font-size: 13px;
      color: #93c5fd;
      font-weight: 600;
    }

    body.prelab-resolution-blocked {
      overflow: hidden !important;
    }

    body.prelab-resolution-blocked .prelab-resolution-guard {
      display: flex;
    }
  </style>
</head>

<body>
  <div id="prelabResolutionGuard" class="prelab-resolution-guard" aria-live="polite" role="dialog" aria-modal="true" aria-label="Nedostatečné rozlišení">
    <div class="prelab-resolution-guard__box">
      <h2 class="prelab-resolution-guard__title">PRELAB potřebuje větší plochu</h2>
      <p class="prelab-resolution-guard__text">
        Virtuální laboratoř je dostupná od rozlišení 650 × 700 px. Zvětšete okno, otočte tablet na šířku nebo nastavte menší přiblížení stránky.
      </p>
      <div class="prelab-resolution-guard__hint">Aktuální minimum: šířka 650 px a výška 700 px</div>
    </div>
  </div>

  <?php if ($isReadOnly): ?>
  <div class="readonly-banner">
    <span class="material-symbols-rounded" style="font-size:18px;">visibility</span>
    <span>Sdílený layout od: <strong><?php echo htmlspecialchars($sharedLayoutOwner); ?></strong> — Pouze pro čtení</span>
    <a href="../dashboard/pages/projects.php?view=shared" class="readonly-back-link">Zpět na sdílené</a>
  </div>
  <button class="readonly-duplicate-btn" id="duplicateLayoutBtn" title="Vytvoří kopii tohoto layoutu ve vašich aparaturách">
    <span class="material-symbols-rounded">content_copy</span>
    Duplikovat k sobě a upravit
  </button>
  <?php endif; ?>
  
   
  <header class="workspace-header">
    <div class="header-left">
      <a href="javascript:void(0)" class="back-btn" onclick="goBack()">
        <span class="material-symbols-rounded" style="font-size:16px;">arrow_back</span>
        Zpět
      </a>
      <div class="header-title">
        <img src="../logo.png" alt="PRELAB">
        <div>
          <h1>Virtuální laboratoř</h1>
        </div>
      </div>
    </div>
    
    <div class="header-right">
      <?php if (!empty($recentLayouts)): ?>
      <div class="quick-layouts">
        <?php foreach ($recentLayouts as $layout): ?>
        <button class="quick-layout-btn" onclick="loadLayoutById(<?php echo $layout['id']; ?>)" title="<?php echo htmlspecialchars($layout['name']); ?>">
          <?php echo htmlspecialchars($layout['name']); ?>
        </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      
      <button class="api-config-btn" onclick="showApiConfig()">
        <span class="api-status-indicator" id="apiStatusIndicator"></span>
        <span class="material-symbols-rounded" style="font-size:16px;">settings</span> API konfigurace
      </button>
      
      <div class="user-menu">
        <div class="user-btn" onclick="toggleUserMenu()">
          <i class="material-symbols-rounded">account_circle</i>
          <span><?php echo $userName; ?></span>
          <span class="material-symbols-rounded" style="font-size:16px;">expand_more</span>
        </div>
        <div class="user-dropdown" id="userDropdown">
          <a href="../dashboard/pages/profile.php" class="dropdown-item">
            <i class="material-symbols-rounded">person</i>
            <span>Můj profil</span>
          </a>
          <a href="../dashboard/pages/logout.php" class="dropdown-item logout">
            <i class="material-symbols-rounded">logout</i>
            <span>Odhlásit se</span>
          </a>
        </div>
      </div>
    </div>
  </header>

  <main>
     
    <div id="leftStack" class="stack">
      <?php include __DIR__ . '/components/components-box.php'; ?>
      <?php include __DIR__ . '/components/parameters-box.php'; ?>
      <?php include __DIR__ . '/components/controls-box.php'; ?>
    </div>

     
    <section id="canvasSection">
      <div class="canvas-toolbar" style="cursor:default;">
        <select id="presetSelect" class="preset-select"></select>
        <div class="toolbar-divider"></div>
        <button id="btnValidate" class="toolbar-btn validate-btn" onclick="validateApparatus()">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 12l2 2 4-4"/>
            <circle cx="12" cy="12" r="10"/>
          </svg>
          Validovat
        </button>
        <button id="btnUndo" class="toolbar-btn undo-redo-btn" onclick="window.undoAction()" title="Zpět (Ctrl+Z)" disabled>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="1 4 1 10 7 10"/>
            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
          </svg>
        </button>
        <button id="btnRedo" class="toolbar-btn undo-redo-btn" onclick="window.redoAction()" title="Vpřed (Ctrl+Y)" disabled>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="23 4 23 10 17 10"/>
            <path d="M20.49 15a9 9 0 1 1-2.13-9.36L23 10"/>
          </svg>
        </button>
        <button id="btnFitAll" class="toolbar-btn undo-redo-btn" onclick="window.fitAllComponents()" title="Vycentrovat vše">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>
          </svg>
        </button>
        <button id="btnRecompose" class="toolbar-btn undo-redo-btn" onclick="window.resetAllPanels && window.resetAllPanels()" title="Resetovat rozmístění panelů">
          <span class="material-symbols-rounded" style="font-size:16px;">view_quilt</span>
        </button>
        <button id="btnToggleConnectors" class="toolbar-btn undo-redo-btn" onclick="window.toggleConnectors && window.toggleConnectors()" title="Zobrazit/skrýt přípojná místa">
          <span class="material-symbols-rounded" style="font-size:16px;">visibility</span>
        </button>
        <button id="btnZoomIn" class="toolbar-btn undo-redo-btn" onclick="window.zoomAt && window.zoomAt(1.2)" title="Přiblížit (+)">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/>
          </svg>
        </button>
        <button id="btnZoomOut" class="toolbar-btn undo-redo-btn" onclick="window.zoomAt && window.zoomAt(1/1.2)" title="Oddálit (-)">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/>
          </svg>
        </button>
        <button id="btnSave" class="toolbar-btn uniform-btn">Uložit</button>
        <button id="btnExport" class="toolbar-btn uniform-btn">Export</button>
        <a href="../dashboard/pages/helpdesk.php" class="toolbar-btn uniform-btn" style="text-decoration:none;" title="Nápověda">
          <span class="material-symbols-rounded" style="font-size:16px;">help</span> Nápověda
        </a>
        <div style="flex: 1;"></div>
        <button id="btnDisconnect" class="toolbar-btn disconnect-btn" title="Rozpojit všechna existující spojení">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M18 6L6 18"/>
            <path d="M6 6l12 12"/>
          </svg>
          <span>Rozpojit vše</span>
        </button>

        <style>
          .disconnect-btn {
            background: #ef4444 !important;
            display: flex;
            align-items: center;
            gap: 6px;
          }
          .disconnect-btn:hover {
            background: #dc2626 !important;
          }
        </style>
      </div>
      <div id="canvasWrap">
        <svg id="canvas" preserveAspectRatio="xMidYMid meet" role="img" aria-label="pracovní plocha"></svg>
      </div>
    </section>

     
    <div id="rightStack" class="stack">
      <?php if ($isClassroomMode && $classroomTask): ?>
       
      <section class="panel classroom-challenge-panel" aria-labelledby="tasksTitle">
        <style>
          .classroom-challenge-panel {
            border: 1px solid #cbd5e1;
            overflow: hidden;
            flex-shrink: 0;
            padding-bottom: 24px;
            min-height: -webkit-min-content;
            min-height: min-content;
          }
          .classroom-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: -18px -18px 14px;
            padding: 12px 14px;
            background: linear-gradient(140deg, #0f172a 0%, #1e293b 55%, #334155 100%);
            border-bottom: 1px solid rgba(148, 163, 184, 0.3);
          }
          .classroom-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
          }
          .classroom-header-bar .class-badge {
            padding: 6px 10px;
            background: rgba(148, 163, 184, 0.22);
            color: #f8fafc;
            border: 1px solid rgba(191, 219, 254, 0.35);
            font-size: 11px;
            font-weight: 600;
            border-radius: 20px;
            max-width: 170px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
          }
          .classroom-back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 500;
            color: #cbd5e1;
            text-decoration: none;
            transition: all 0.2s;
            white-space: nowrap;
          }
          .classroom-back-link:hover {
            color: #f8fafc;
          }
          .classroom-header-timer {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 12px;
            border-radius: 999px;
            background: rgba(96, 165, 250, 0.24);
            color: #e0f2fe;
            border: 1px solid rgba(125, 211, 252, 0.45);
            font-weight: 700;
            font-size: 18px;
            min-width: 84px;
            line-height: 1;
          }
          .classroom-task-title,
          #tasksTitle.classroom-task-title {
            display: none !important;
          }
          .classroom-challenge-panel.challenge-active .classroom-header-timer,
          .classroom-challenge-panel.challenge-active .classroom-task-title {
            display: none !important;
          }
          @media (max-width: 700px) {
            .classroom-task-title {
              font-size: 20px;
            }
            .classroom-header-timer {
              min-width: 78px;
              font-size: 16px;
            }
          }
        </style>
        
        <div class="classroom-header-bar">
          <div class="classroom-header-left">
            <a href="javascript:void(0)" onclick="history.back(); return false;" class="classroom-back-link">
              <span class="material-symbols-rounded" style="font-size: 18px;">arrow_back</span>
              Zpět do učebny
            </a>
            <span class="class-badge"><?php echo htmlspecialchars($classroomInfo['class_name']); ?></span>
          </div>
          <span id="classroomHeaderTimer" class="classroom-header-timer">00:00</span>
        </div>

        <h2 id="tasksTitle" class="classroom-task-title"><?php echo htmlspecialchars($classroomTask['name']); ?></h2>
        
        <div id="tasksContent" class="task-browser">
           
          <div class="challenge-loading">
            <div class="loading-spinner"></div>
            <span>Připravuji úlohu...</span>
          </div>
        </div>
      </section>
      <?php else: ?>
       
      <section class="panel" aria-labelledby="tasksTitle">
        <h2 id="tasksTitle">Náhodná úloha</h2>
        <div id="tasksContent" class="task-browser">
          <div class="challenge-loading">
            <div class="loading-spinner"></div>
            <span>Načítám náhodnou úlohu...</span>
          </div>
        </div>
      </section>
      <?php endif; ?>

      <?php include __DIR__ . '/components/knowledge-box.php'; ?>
    </div>

     
    <div class="minimized-buttons-container" id="minimizedBtnContainer"></div>
  </main>

   
  <div class="panel-toggle-bar" id="panelToggleBar">
    <button class="panel-toggle-btn" id="toggleLeftPanel" onclick="togglePanel('left')">
      <span class="material-symbols-rounded">science</span>
      Komponenty
    </button>
    <button class="panel-toggle-btn" id="toggleRightPanel" onclick="togglePanel('right')">
      <span class="material-symbols-rounded">emoji_events</span>
      Úlohy
    </button>
  </div>
  <div class="panel-overlay" id="panelOverlay" onclick="closeAllPanels()"></div>

   
  <div id="saveLayoutModal" class="save-layout-modal">
    <div class="save-layout-content">
      <h3>
        <span class="material-symbols-rounded" style="font-size:20px;">save</span>
        Uložit layout
      </h3>
      <label for="layoutName">Název *</label>
      <input id="layoutName" type="text" placeholder="např. Destilace" required />
      
      <label for="layoutDescription">Popis</label>
      <textarea id="layoutDescription" placeholder="Popis..."></textarea>
      
      <div class="save-layout-actions">
        <button class="save-layout-btn cancel" onclick="hideSaveLayoutModal()">Zrušit</button>
        <button class="save-layout-btn save" onclick="saveLayoutFromModal(false)">Uložit</button>
        <button class="save-layout-btn save-as" onclick="saveLayoutFromModal(true)">Uložit jako</button>
      </div>
    </div>
  </div>

   
  <div id="apiConfigModal" class="api-config-modal">
    <div class="api-modal-content">
      <h3>API konfigurace</h3>
      <label>API Base URL:</label>
      <input id="apiBaseForModal" type="text" value="api" placeholder="api nebo https://..." />
      <p style="font-size: 13px; color: #64748b; margin-top: 8px; margin-bottom: 20px;">
        <span class="material-symbols-rounded" style="font-size:14px;color:#1a73e8;vertical-align:-2px;">info</span>
        Výchozí: "api" (lokální PHP), nebo externí URL
      </p>
      <div class="api-modal-actions">
        <button class="api-modal-btn cancel" onclick="hideApiConfig()">Zrušit</button>
        <button id="btnValidateModal" class="api-modal-btn save" onclick="validateAndSaveApiFromModal()">Validovat a uložit</button>
      </div>
      <div id="apiValidationStatus" style="margin-top: 16px; padding: 12px; border-radius: 8px; display: none;"></div>
    </div>
  </div>

   
  <div id="apiWarning" class="api-warning">
    <div class="api-warning-content">
      <h3>Upozornění na API</h3>
      <p>Bylo zjištěno, že API není dostupné. Zkontrolujte prosím připojení a zkuste to znovu.</p>
      <div class="contact">
        <strong>Kontakt pro podporu:</strong>
        <p>Štěpán Tomek (KITTV)</p>
        <p>Email: <a href="mailto:stepan.tomek@pedf.cuni.cz">stepan.tomek@pedf.cuni.cz</a></p>
      </div>
      <button onclick="hideApiWarningManual()">Rozumím</button>
    </div>
  </div>

   
  <input id="apiBase" type="hidden" value="api" />
  <span id="status" style="display:none;"></span>
  <button id="btnLoad" style="display:none;"></button>

   
  <div id="validationModal" class="validation-modal">
    <div class="validation-modal-content">
       
      <div id="validationLoading" class="validation-loading">
        <div class="validation-spinner"></div>
        <div class="validation-status" id="validationStatus">Připravuji kontrolu aparatury...</div>
        <div class="validation-progress">
          <div class="validation-progress-bar" id="validationProgressBar"></div>
        </div>
      </div>
      
       
      <div id="validationResults" class="validation-results" style="display: none;">
        <div class="validation-header" id="validationHeader">
           
        </div>
        <div class="validation-errors" id="validationErrors">
           
        </div>
        <div class="validation-actions">
          <button class="validation-btn close" onclick="hideValidationModal()">Zavřít</button>
        </div>
      </div>
    </div>
  </div>
  
  <style>
    .validation-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      z-index: 10000;
      align-items: center;
      justify-content: center;
      backdrop-filter: blur(4px);
    }
    
    .validation-modal.active {
      display: flex;
    }
    
    .validation-modal-content {
      background: white;
      border-radius: 16px;
      max-width: 600px;
      width: 90%;
      max-height: 80vh;
      overflow: hidden;
      box-shadow: 0 25px 50px rgba(0, 0, 0, 0.25);
      animation: modalSlideIn 0.3s ease;
    }
    
    @keyframes modalSlideIn {
      from {
        opacity: 0;
        transform: translateY(-20px) scale(0.95);
      }
      to {
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }
    
    .validation-loading {
      padding: 48px 32px;
      text-align: center;
    }
    
    .validation-spinner {
      width: 64px;
      height: 64px;
      border: 4px solid #e2e8f0;
      border-top-color: #059669;
      border-radius: 50%;
      animation: spin 1s linear infinite;
      margin: 0 auto 24px;
    }
    
    @keyframes spin {
      to { transform: rotate(360deg); }
    }
    
    .validation-status {
      font-size: 16px;
      font-weight: 600;
      color: #1e293b;
      margin-bottom: 16px;
      min-height: 24px;
    }
    
    .validation-progress {
      background: #e2e8f0;
      border-radius: 8px;
      height: 8px;
      overflow: hidden;
      margin-top: 16px;
    }
    
    .validation-progress-bar {
      height: 100%;
      background: linear-gradient(90deg, #059669, #10b981);
      border-radius: 8px;
      width: 0%;
      transition: width 0.3s ease;
    }
    
    .validation-results {
      padding: 0;
    }
    
    .validation-header {
      padding: 24px 32px;
      border-bottom: 1px solid #e2e8f0;
    }
    
    .validation-header.success {
      background: linear-gradient(135deg, #d1fae5, #ecfdf5);
    }
    
    .validation-header.error {
      background: linear-gradient(135deg, #fee2e2, #fef2f2);
    }
    
    .validation-header h3 {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 18px;
      font-weight: 700;
      margin: 0 0 8px 0;
      line-height: 1.2;
    }
    
    .validation-header h3 svg {
      flex-shrink: 0;
      width: 22px;
      height: 22px;
    }
    
    .validation-header.success h3 {
      color: #059669;
    }
    
    .validation-header.error h3 {
      color: #dc2626;
    }
    
    .validation-header.warning h3 {
      color: #d97706;
    }
    
    .validation-header p {
      margin: 0;
      font-size: 14px;
      color: #64748b;
    }
    
    .validation-errors {
      max-height: 350px;
      overflow-y: auto;
      padding: 16px 32px;
    }
    
    .validation-error-item {
      background: #fef2f2;
      border: 1px solid #fecaca;
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 12px;
    }
    
    .validation-error-item:last-child {
      margin-bottom: 0;
    }
    
    .validation-warning-item {
      background: #fffbeb;
      border: 1px solid #fde68a;
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 12px;
    }
    
    .validation-warning-item:last-child {
      margin-bottom: 0;
    }
    
    .error-components {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 12px;
    }
    
    .error-component {
      display: flex;
      align-items: center;
      gap: 8px;
      background: white;
      padding: 8px 12px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
    }
    
    .error-component img {
      width: 24px;
      height: 24px;
      object-fit: contain;
    }
    
    .error-component-name {
      font-weight: 600;
      font-size: 13px;
      color: #1e293b;
    }
    
    .error-component-port {
      font-size: 11px;
      color: #64748b;
      background: #f1f5f9;
      padding: 2px 6px;
      border-radius: 4px;
    }
    
    .error-arrow {
      color: #dc2626;
      font-size: 18px;
    }
    
    .error-message {
      font-size: 13px;
      color: #7f1d1d;
      line-height: 1.5;
      padding: 12px;
      background: #fef2f2;
      border-left: 3px solid #dc2626;
      border-radius: 0 8px 8px 0;
    }
    
    .warning-message {
      font-size: 13px;
      color: #92400e;
      line-height: 1.5;
      padding: 12px;
      background: #fffbeb;
      border-left: 3px solid #f59e0b;
      border-radius: 0 8px 8px 0;
    }
    
    .warning-component {
      display: flex;
      align-items: center;
      gap: 12px;
      background: white;
      padding: 12px 16px;
      border-radius: 10px;
      border: 1px solid #fde68a;
      margin-bottom: 12px;
    }
    
    .warning-component img {
      width: 32px;
      height: 32px;
      object-fit: contain;
    }
    
    .warning-component-name {
      font-weight: 600;
      font-size: 14px;
      color: #1e293b;
    }
    
    .validation-actions {
      padding: 16px 32px 24px;
      display: flex;
      justify-content: flex-end;
      gap: 12px;
      border-top: 1px solid #e2e8f0;
    }
    
    .validation-btn {
      padding: 10px 20px;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      border: none;
    }
    
    .validation-btn.close {
      background: #1a1a1a;
      color: white;
    }
    
    .validation-btn.close:hover {
      background: #000;
    }
  </style>
  
  <script>
     
    function goBack() {
       
      const hist = window.history.length;
      if (hist > 1 && document.referrer) {
        window.history.back();
      } else if (document.referrer) {
        window.location.href = document.referrer;
      } else {
        window.location.href = '../dashboard/pages/projects.php';
      }
    }

     
     
     
    
    const validationMessages = [
      'Připravuji kontrolu aparatury...',
      'Analyzuji zapojení spojů...',
      'Ověřuji kompatibilitu komponent...',
      'Kontroluji chemickou správnost...',
      'Vyhodnocuji výsledky...'
    ];
    
    function showValidationModal() {
      const modal = document.getElementById('validationModal');
      modal.classList.add('active');
      
       
      document.getElementById('validationLoading').style.display = 'block';
      document.getElementById('validationResults').style.display = 'none';
      document.getElementById('validationProgressBar').style.width = '0%';
      document.getElementById('validationStatus').textContent = validationMessages[0];
    }
    
    function hideValidationModal() {
      document.getElementById('validationModal').classList.remove('active');
    }
    
    function showValidationResults(errors, warnings = []) {
      document.getElementById('validationLoading').style.display = 'none';
      document.getElementById('validationResults').style.display = 'block';
      
      const header = document.getElementById('validationHeader');
      const errorList = document.getElementById('validationErrors');
      
      if (errors.length === 0 && warnings.length === 0) {
        header.className = 'validation-header success';
        header.innerHTML = `
          <h3>
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
              <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            Aparatura je v pořádku!
          </h3>
          <p>Všechna zapojení jsou kompatibilní. Tvoje aparatura je správně sestavena.</p>
        `;
        errorList.innerHTML = '';
      } else if (errors.length === 0 && warnings.length > 0) {
         
        header.className = 'validation-header warning';
        header.innerHTML = `
          <h3>
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="10"/>
              <line x1="12" y1="8" x2="12" y2="12"/>
              <line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            Upozornění (${warnings.length})
          </h3>
          <p>Aparatura je funkční, ale některé komponenty nejsou zapojeny.</p>
        `;
        
        errorList.innerHTML = warnings.map(warn => `
          <div class="validation-warning-item">
            <div class="warning-component">
              ${warn.thumbnail ? `<img src="${warn.thumbnail}" alt="" onerror="this.style.display='none'">` : ''}
              <span class="warning-component-name">${warn.name}</span>
            </div>
            <div class="warning-message">${warn.message}</div>
          </div>
        `).join('');
      } else {
        header.className = 'validation-header error';
        header.innerHTML = `
          <h3>
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
              <line x1="12" y1="9" x2="12" y2="13"/>
              <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
            Nalezeny problémy (${errors.length})${warnings.length > 0 ? ` + ${warnings.length} upozornění` : ''}
          </h3>
          <p>Některá zapojení nejsou kompatibilní. Nesprávné spoje jsem musel rozpojit.</p>
        `;
        
        let html = errors.map(err => `
          <div class="validation-error-item">
            <div class="error-components">
              <div class="error-component">
                ${err.compA.thumbnail ? `<img src="${err.compA.thumbnail}" alt="" onerror="this.style.display='none'">` : ''}
                <span class="error-component-name">${err.compA.name}</span>
                <span class="error-component-port">${err.portA}</span>
              </div>
              <span class="error-arrow">✖</span>
              <div class="error-component">
                ${err.compB.thumbnail ? `<img src="${err.compB.thumbnail}" alt="" onerror="this.style.display='none'">` : ''}
                <span class="error-component-name">${err.compB.name}</span>
                <span class="error-component-port">${err.portB}</span>
              </div>
            </div>
            <div class="error-message">${err.message}</div>
          </div>
        `).join('');
        
        if (warnings.length > 0) {
          html += `<div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
            <div style="font-size: 12px; font-weight: 600; color: #92400e; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.5px;">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -2px; margin-right: 4px;">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8" x2="12" y2="12"/>
                <line x1="12" y1="16" x2="12.01" y2="16"/>
              </svg>
              Upozornění
            </div>`;
          html += warnings.map(warn => `
            <div class="validation-warning-item">
              <div class="warning-component">
                ${warn.thumbnail ? `<img src="${warn.thumbnail}" alt="" onerror="this.style.display='none'">` : ''}
                <span class="warning-component-name">${warn.name}</span>
              </div>
              <div class="warning-message">${warn.message}</div>
            </div>
          `).join('');
          html += '</div>';
        }
        
        errorList.innerHTML = html;
      }
    }
    
    



    function isConnectionCompatible(compA, portA, compB, portB) {
       
      const connA = compA.connectors?.find(c => c.id === portA);
      const connB = compB.connectors?.find(c => c.id === portB);
      
      if (!connA || !connB) return true;  
      
      const compatA = connA.compatibility || [];
      const compatB = connB.compatibility || [];
      
       
      if (compatA.length === 0 && compatB.length === 0) return true;
      
       
       
      const aAllowsB = compatA.length === 0 || compatA.includes(compB.id);
      
       
      const bAllowsA = compatB.length === 0 || compatB.includes(compA.id);
      
      return aAllowsB && bAllowsA;
    }
    
    


    function getComponentDef(instanceId) {
      const groupData = window.currentGroups?.[instanceId];
      if (!groupData?.meta?.ref) return null;
      
      const compId = groupData.meta.ref;
      return window.catalog?.components?.find(c => c.id === compId);
    }
    
    


    function markConnectorInvalid(instanceId, portId) {
      const groupData = window.currentGroups?.[instanceId];
      if (!groupData?.groupEl) return;
      
       
      const connGroup = groupData.groupEl.querySelector(`g[data-conn="${portId}"]`);
      if (connGroup) {
        const circle = connGroup.querySelector('circle');
        if (circle) {
          circle.classList.add('invalid');
           
          setTimeout(() => circle.classList.remove('invalid'), 4000);
        }
      }
    }
    
    


    async function validateApparatus() {
      if (!window.DockingEngine || !window.catalog?.components) {
        alert('Systém není připraven. Počkejte na načtení všech komponent.');
        return;
      }
      
      showValidationModal();
      
      const connections = Array.from(window.DockingEngine.connections.entries());
      
       
      const allInstances = Object.keys(window.currentGroups || {}).filter(instanceId => {
        const groupData = window.currentGroups[instanceId];
        const compId = groupData?.meta?.ref;
         
        if (!compId) return false;
        if (compId.startsWith('text')) return false;
        const compDef = window.catalog?.components?.find(c => c.id === compId);
        if (compDef?.type === 'text' || compDef?.type === 'annotation') return false;
        return true;
      });
      
      if (connections.length === 0 && allInstances.length === 0) {
         
        setTimeout(() => {
          document.getElementById('validationProgressBar').style.width = '100%';
          document.getElementById('validationStatus').textContent = 'Hotovo!';
          setTimeout(() => showValidationResults([], []), 500);
        }, 1000);
        return;
      }
      
       
      const totalDuration = 4000;  
      const stepDuration = totalDuration / validationMessages.length;
      
      for (let i = 0; i < validationMessages.length; i++) {
        await new Promise(resolve => {
          setTimeout(() => {
            document.getElementById('validationStatus').textContent = validationMessages[i];
            document.getElementById('validationProgressBar').style.width = `${((i + 1) / validationMessages.length) * 100}%`;
            resolve();
          }, stepDuration);
        });
      }
      
       
      const errors = [];
      const warnings = [];
      
       
      const connectedInstances = new Set();
      
      for (const [key, conn] of connections) {
        connectedInstances.add(conn.from.instance);
        connectedInstances.add(conn.to.instance);
        
        const compA = getComponentDef(conn.from.instance);
        const compB = getComponentDef(conn.to.instance);
        
        if (!compA || !compB) continue;
        
        const isCompatible = isConnectionCompatible(compA, conn.from.port, compB, conn.to.port);
        
        if (!isCompatible) {
           
          const connNameA = conn.from.port;
          const connNameB = conn.to.port;
          
          errors.push({
            connection: conn,
            compA: {
              name: compA.name || compA.id,
              thumbnail: `../components/${compA.id}.svg`
            },
            portA: connNameA,
            compB: {
              name: compB.name || compB.id,
              thumbnail: `../components/${compB.id}.svg`
            },
            portB: connNameB,
            message: `Konektor <strong>${connNameA}</strong> na <strong>${compA.name || compA.id}</strong> nemůže být spojen s <strong>${compB.name || compB.id}</strong> pomocí konektoru <strong>${connNameB}</strong>. Objekty jsem ti musel rozpojit – zkus to vymyslet jinak.`
          });
          
           
          window.DockingEngine.disconnect(
            conn.from.instance, conn.from.port,
            conn.to.instance, conn.to.port
          );
          
           
          markConnectorInvalid(conn.from.instance, conn.from.port);
          markConnectorInvalid(conn.to.instance, conn.to.port);
        }
      }
      
       
      for (const instanceId of allInstances) {
        if (!connectedInstances.has(instanceId)) {
          const compDef = getComponentDef(instanceId);
          if (compDef) {
             
            const hasConnectors = compDef.connectors && compDef.connectors.length > 0;
            if (hasConnectors) {
              warnings.push({
                instanceId: instanceId,
                name: compDef.name || compDef.id,
                thumbnail: `../components/${compDef.id}.svg`,
                message: `Komponenta <strong>${compDef.name || compDef.id}</strong> není připojena k žádné jiné komponentě. Buď ji zapoj, nebo odeber z pracovní plochy.`
              });
            }
          }
        }
      }
      
       
      showValidationResults(errors, warnings);
    }
  </script>

   
  <script src="scripts/workspace-init.js" defer></script>
  <script src="../scripts/grouping.js" defer></script>
  <script src="scripts/docking-engine.js" defer></script>
  <script src="app.js" defer></script>
  <script src="scripts/text.js" defer></script>
  <script src="scripts/apparatus-manager.js" defer></script>
  <script src="scripts/challenge-system.js?v=583979" defer></script>
  <script src="scripts/settings-overlay.js" defer></script>
  <script src="scripts/saved-layouts.js" defer></script>
  <script>
     
    window.PRELAB_READONLY = <?php echo $isReadOnly ? 'true' : 'false'; ?>;
    window.PRELAB_LAYOUT_ID = <?php echo (int)$layoutIdParam; ?>;
    window.PRELAB_INITIAL_LAYOUT = <?php echo $preloadedLayout ? json_encode($preloadedLayout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : 'null'; ?>;
     
    window.prelabUserName = <?php echo json_encode($userName); ?>;
    window.prelabLayoutName = 'Pracovní plocha';
    window.prelabLayoutDescription = '';
    
     
    document.addEventListener('DOMContentLoaded', function() {
       
      function tryInitSavedLayouts(attempt) {
        if (window.savedLayouts && typeof window.savedLayouts.init === 'function') {
          console.log('[Workspace] Initializing saved-layouts module (attempt ' + attempt + ')');
          window.savedLayouts.init();
          return true;
        }
        if (attempt < 10) {
          setTimeout(function() { tryInitSavedLayouts(attempt + 1); }, 500);
        } else {
          console.error('[Workspace] saved-layouts module not available after 10 attempts');
        }
        return false;
      }
      setTimeout(function() {
        tryInitSavedLayouts(1);
        
         
        if (window.PRELAB_READONLY) {
          console.log('[Workspace] Read-only mode active – hiding editing UI');
           
          document.querySelectorAll('.save-btn, .new-layout-btn, #apparatusLibrary').forEach(el => {
            if (el) el.style.display = 'none';
          });
           
          document.querySelectorAll('#leftStack, #rightStack').forEach(el => {
            if (el) el.style.display = 'none';
          });
           
          document.querySelectorAll('.header-actions button, .header-actions a').forEach(el => {
            if (el && !el.classList.contains('back-btn')) {
              el.style.opacity = '0.3';
              el.style.pointerEvents = 'none';
            }
          });
           
          document.querySelectorAll('.quick-layouts, .header-btn-validate, .header-btn-save, .header-btn-export, .header-btn-challenge').forEach(el => {
            if (el) el.style.display = 'none';
          });
           
          document.querySelectorAll('.component-item').forEach(el => {
            el.style.pointerEvents = 'none';
            el.draggable = false;
          });
           
          document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
            return false;
          });
           
          var dupBtn = document.getElementById('duplicateLayoutBtn');
          if (dupBtn) {
            dupBtn.addEventListener('click', function() {
              var layout = window.PRELAB_INITIAL_LAYOUT;
              if (!layout) {
                alert('Layout nebyl načten, nelze duplikovat.');
                return;
              }
              dupBtn.disabled = true;
              dupBtn.textContent = 'Duplikuji...';
              fetch('api/save-layout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  name: 'Kopie – ' + (layout.name || 'Bez názvu'),
                  description: layout.description || '',
                  layout_data: layout.layout_data || { components: [], texts: [] },
                  connection_graph: layout.connection_graph || null
                })
              })
              .then(function(r) { return r.json(); })
              .then(function(data) {
                if (data.success && data.id) {
                  window.location.href = 'workspace.php?layout=' + data.id;
                } else {
                  alert('Chyba při duplikaci: ' + (data.error || 'Neznámá chyba'));
                  dupBtn.disabled = false;
                  dupBtn.innerHTML = '<span class="material-symbols-rounded">content_copy</span> Duplikovat k sobě a upravit';
                }
              })
              .catch(function(err) {
                alert('Chyba sítě: ' + err.message);
                dupBtn.disabled = false;
                dupBtn.innerHTML = '<span class="material-symbols-rounded">content_copy</span> Duplikovat k sobě a upravit';
              });
            });
          }
        }
      }, 500);
    });
    
     
    function loadLayoutById(layoutId) {
      if (window.PRELAB_READONLY) {
        const currentLayoutId = Number(window.PRELAB_LAYOUT_ID || 0);
        const requestedLayoutId = Number(layoutId || 0);
        if (currentLayoutId && requestedLayoutId === currentLayoutId && window.savedLayouts && typeof window.savedLayouts.loadLayout === 'function') {
          window.savedLayouts.loadLayout(requestedLayoutId);
        }
        return;
      }
      if (window.savedLayouts && typeof window.savedLayouts.loadLayout === 'function') {
        window.savedLayouts.loadLayout(layoutId);
      } else {
         
        window.location.href = 'workspace.php?layout=' + layoutId;
      }
    }
    
    <?php if ($isClassroomMode): ?>
     
    const CLASSROOM_ID = <?php echo $classroomId; ?>;
    const CLASSROOM_TASK_ID = <?php echo $classroomTaskId; ?>;
    const CLASSROOM_TASK = <?php echo json_encode($classroomTask); ?>;
    const CLASSROOM_INFO = <?php echo json_encode($classroomInfo); ?>;
    
     
    window.CLASSROOM_MODE = true;
    window.CLASSROOM_CHALLENGE_DATA = {
      id: CLASSROOM_TASK_ID,
      classroom_id: CLASSROOM_ID,
      classroom_info: CLASSROOM_INFO,
      ...CLASSROOM_TASK
    };
    
     
    document.addEventListener('DOMContentLoaded', function() {
       
       
      console.log('[Workspace] Classroom mode enabled with task:', CLASSROOM_TASK.name);
    });
    <?php endif; ?>

     
    function togglePanel(side) {
      const leftStack = document.getElementById('leftStack');
      const rightStack = document.getElementById('rightStack');
      const overlay = document.getElementById('panelOverlay');
      const leftBtn = document.getElementById('toggleLeftPanel');
      const rightBtn = document.getElementById('toggleRightPanel');

      if (side === 'left') {
        const isOpen = leftStack.classList.contains('panel-open');
         
        rightStack.classList.remove('panel-open');
        rightBtn.classList.remove('active');

        if (isOpen) {
          leftStack.classList.remove('panel-open');
          leftBtn.classList.remove('active');
          overlay.classList.remove('active');
        } else {
          leftStack.classList.add('panel-open');
          leftBtn.classList.add('active');
          overlay.classList.add('active');
        }
      } else {
        const isOpen = rightStack.classList.contains('panel-open');
         
        leftStack.classList.remove('panel-open');
        leftBtn.classList.remove('active');

        if (isOpen) {
          rightStack.classList.remove('panel-open');
          rightBtn.classList.remove('active');
          overlay.classList.remove('active');
        } else {
          rightStack.classList.add('panel-open');
          rightBtn.classList.add('active');
          overlay.classList.add('active');
        }
      }
    }

    function closeAllPanels() {
      document.getElementById('leftStack').classList.remove('panel-open');
      document.getElementById('rightStack').classList.remove('panel-open');
      document.getElementById('panelOverlay').classList.remove('active');
      document.getElementById('toggleLeftPanel').classList.remove('active');
      document.getElementById('toggleRightPanel').classList.remove('active');
    }

     
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') closeAllPanels();
    });

     
    window.addEventListener('resize', function() {
      if (window.innerWidth > 500) closeAllPanels();
    });

     
    (function() {
      const btnContainer = document.getElementById('minimizedBtnContainer');
      const minimizedPanels = new Map();

       
      function makeSectionDraggable(sectionEl) {
        let isDragging = false;
        let startX, startY, startLeft, startTop;

        sectionEl.addEventListener('mousedown', function(e) {
          const handle = e.target.closest('h2, .panel-drag-handle');
          if (!handle) return;
          if (e.target.closest('button, a, input, select, textarea, .section-controls')) return;

          e.preventDefault();
          isDragging = true;

          const stack = sectionEl.parentElement;
          if (stack && stack.classList.contains('stack')) {
            const rect = sectionEl.getBoundingClientRect();
            const mainEl = document.querySelector('main');
            const mainRect = mainEl.getBoundingClientRect();
            sectionEl.style.position = 'absolute';
            sectionEl.style.left = (rect.left - mainRect.left) + 'px';
            sectionEl.style.top = (rect.top - mainRect.top) + 'px';
            sectionEl.style.width = rect.width + 'px';
            sectionEl.style.zIndex = 20;
            mainEl.appendChild(sectionEl);
          }

          const rect = sectionEl.getBoundingClientRect();
          const mainRect = sectionEl.parentElement.getBoundingClientRect();
          startX = e.clientX;
          startY = e.clientY;
          startLeft = rect.left - mainRect.left;
          startTop = rect.top - mainRect.top;

          sectionEl.style.transition = 'none';
          sectionEl.style.cursor = 'grabbing';
          sectionEl.style.zIndex = 30;

          document.addEventListener('mousemove', onMouseMove);
          document.addEventListener('mouseup', onMouseUp);
        });

        function onMouseMove(e) {
          if (!isDragging) return;
          const dx = e.clientX - startX;
          const dy = e.clientY - startY;
          let newLeft = startLeft + dx;
          let newTop = startTop + dy;
          const mainRect = sectionEl.parentElement.getBoundingClientRect();
          const secRect = sectionEl.getBoundingClientRect();
          newLeft = Math.max(0, Math.min(newLeft, mainRect.width - secRect.width));
          newTop = Math.max(0, Math.min(newTop, mainRect.height - 40));
          sectionEl.style.left = newLeft + 'px';
          sectionEl.style.top = newTop + 'px';
        }

        function onMouseUp() {
          isDragging = false;
          sectionEl.style.cursor = '';
          sectionEl.style.transition = '';
          sectionEl.style.zIndex = 20;
          document.removeEventListener('mousemove', onMouseMove);
          document.removeEventListener('mouseup', onMouseUp);
        }
      }

       
      function minimizeSection(sectionEl) {
        const title = sectionEl.querySelector('h2');
        const titleText = title ? (title.childNodes[0]?.textContent || title.textContent).trim() : 'Panel';
        const icon = getIconForSection(sectionEl);
        const id = sectionEl.id || 'section-' + Math.random().toString(36).slice(2, 8);
        if (!sectionEl.id) sectionEl.id = id;

        minimizedPanels.set(id, {
          el: sectionEl,
          display: sectionEl.style.display
        });

        sectionEl.classList.add('minimizing');
        setTimeout(() => {
          sectionEl.style.display = 'none';
          sectionEl.classList.remove('minimizing');

          const btn = document.createElement('button');
          btn.className = 'minimized-btn visible';
          btn.dataset.sectionId = id;
          btn.innerHTML = '<span class="material-symbols-rounded restore-icon">add</span><span class="material-symbols-rounded">' + icon + '</span> ' + titleText;
          btn.title = 'Obnovit: ' + titleText;
          btn.onclick = () => restoreSection(id);
          btnContainer.appendChild(btn);
          btnContainer.classList.add('has-items');
        }, 250);
      }

      function restoreSection(id) {
        const data = minimizedPanels.get(id);
        if (!data) return;
        data.el.style.display = '';
        data.el.classList.add('restoring');
        setTimeout(() => data.el.classList.remove('restoring'), 300);

        const btn = btnContainer.querySelector('[data-section-id="' + id + '"]');
        if (btn) btn.remove();

        minimizedPanels.delete(id);
        if (minimizedPanels.size === 0) {
          btnContainer.classList.remove('has-items');
        }
      }

      function getIconForSection(el) {
        const h2 = el.querySelector('h2');
        if (!h2) return 'widgets';
        const text = h2.textContent.toLowerCase();
        if (text.includes('komponent')) return 'science';
        if (text.includes('parametr')) return 'tune';
        if (text.includes('ovládání') || text.includes('konekt')) return 'settings';
        if (text.includes('úloh') || text.includes('challenge') || text.includes('náhodn')) return 'emoji_events';
        if (text.includes('knowledge') || text.includes('znalost')) return 'auto_stories';
        return 'widgets';
      }

       
      function enhanceSections() {
        const allSections = document.querySelectorAll('#leftStack section, #rightStack section, main > section:not(#canvasSection)');
        allSections.forEach(sec => {
          const h2 = sec.querySelector('h2');
          if (!h2 || h2.querySelector('.section-controls')) return;

           
          if (sec.classList.contains('classroom-challenge-panel')) return;

          const controls = document.createElement('span');
          controls.className = 'section-controls';

          const minimizeBtn = document.createElement('button');
          minimizeBtn.className = 'panel-minimize-btn';
          minimizeBtn.title = 'Minimalizovat';
          minimizeBtn.innerHTML = '<span class="material-symbols-rounded">remove</span>';
          minimizeBtn.onclick = (e) => {
            e.stopPropagation();
            minimizeSection(sec);
          };

          controls.appendChild(minimizeBtn);
          h2.appendChild(controls);
        });
      }

      document.addEventListener('DOMContentLoaded', function() {
         
        document.querySelectorAll('#leftStack section, #rightStack section').forEach(sec => {
          if (!sec.dataset.originalStack) {
            sec.dataset.originalStack = sec.parentElement.id;
          }
        });

        if (window.innerWidth > 500) {
          document.querySelectorAll('#leftStack section, #rightStack section').forEach(sec => {
            makeSectionDraggable(sec);
          });
        }
        enhanceSections();

        const observer = new MutationObserver(() => enhanceSections());
        const leftStack = document.getElementById('leftStack');
        const rightStack = document.getElementById('rightStack');
        if (leftStack) observer.observe(leftStack, { childList: true, subtree: true });
        if (rightStack) observer.observe(rightStack, { childList: true, subtree: true });
      });

      function resetAllPanels() {
         
        const allMinimized = Array.from(minimizedPanels.keys());
        allMinimized.forEach(id => restoreSection(id));

         
        document.querySelectorAll('main > section[data-original-stack]').forEach(sec => {
          const stackId = sec.dataset.originalStack;
          const stack = document.getElementById(stackId);
          if (stack) {
            sec.style.position = '';
            sec.style.left = '';
            sec.style.top = '';
            sec.style.width = '';
            sec.style.zIndex = '';
            stack.appendChild(sec);
          }
        });
      }

      window.minimizeSection = minimizeSection;
      window.restoreSection = restoreSection;
      window.resetAllPanels = resetAllPanels;
    })();
  </script>

  <script>
    (function() {
      function prelabCheckResolution() {
        var tooSmall = window.innerWidth < 650 || window.innerHeight < 550;
        document.body.classList.toggle('prelab-resolution-blocked', tooSmall);
      }

      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', prelabCheckResolution);
      } else {
        prelabCheckResolution();
      }

      window.addEventListener('resize', prelabCheckResolution, { passive: true });
      window.addEventListener('orientationchange', prelabCheckResolution, { passive: true });
    })();
  </script>

<?php

require_once __DIR__ . '/../includes/tutorial.php';
renderTutorialFromYaml('workspace');
?>
</body>
</html>
