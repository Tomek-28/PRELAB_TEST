<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$currentUserId = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("
        SELECT
            u.id, u.name, u.email, u.role, u.bio, u.phone,
            u.pairing_id, u.profile_photo, u.created_at,
            al.last_activity,
            CASE
                WHEN al.last_activity IS NULL THEN 'offline'
                WHEN TIMESTAMPDIFF(SECOND, al.last_activity, NOW()) < 60 THEN 'online'
                WHEN TIMESTAMPDIFF(SECOND, al.last_activity, NOW()) < 300 THEN 'away'
                ELSE 'offline'
            END as online_status,
            TIMESTAMPDIFF(SECOND, al.last_activity, NOW()) as seconds_ago
        FROM users u
        LEFT JOIN (
            SELECT user_id, MAX(created_at) as last_activity
            FROM activity_logs GROUP BY user_id
        ) al ON u.id = al.user_id
        ORDER BY
            CASE
                WHEN TIMESTAMPDIFF(SECOND, al.last_activity, NOW()) < 60 THEN 0
                WHEN TIMESTAMPDIFF(SECOND, al.last_activity, NOW()) < 300 THEN 1
                ELSE 2
            END,
            al.last_activity DESC
    ");
    $stmt->execute();
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    $users = [];
}

function getUserClasses($pdo, $userId) {
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT c.class_name FROM classes c
            WHERE c.teacher_id = ?
            UNION
            SELECT DISTINCT c.class_name FROM classes c
            JOIN class_students cs ON c.id = cs.class_id
            WHERE cs.student_id = ?
        ");
        $stmt->execute([$userId, $userId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) { return []; }
}

function formatLastActivity($s) {
    if ($s === null) return 'Nikdy';
    if ($s < 60) return 'Právě teď';
    if ($s < 3600) return 'Před ' . floor($s / 60) . ' min';
    if ($s < 86400) return 'Před ' . floor($s / 3600) . ' h';
    $d = floor($s / 86400);
    return $d == 1 ? 'Včera' : 'Před ' . $d . ' dny';
}

function formatRole($r) {
    return ['admin' => 'Administrátor', 'teacher' => 'Učitel', 'student' => 'Student'][$r] ?? ucfirst($r);
}

function getRoleColor($r) {
    return ['admin' => '#dc2626', 'teacher' => '#7c3aed', 'student' => '#2563eb'][$r] ?? '#6b7280';
}

function getDefaultPhoto($r) {
    return ($r === 'student') ? 'profil-obecny.jpg' : 'profil-obecny2.jpg';
}

function isDefaultPhoto($photo, $role) {
    if (empty($photo)) return true;
    return in_array($photo, ['profil-obecny.jpg', 'profil-obecny2.jpg', 'profile.png']);
}

function resolvePhotoPath($photo) {
  $photo = trim((string)$photo);
  if ($photo === '') return '';
  if (preg_match('#^(https?:)?//#i', $photo) || str_contains($photo, '/')) {
    return $photo;
  }
  return 'img/' . $photo;
}

$onlineCount  = count(array_filter($users, fn($u) => $u['online_status'] === 'online'));
$awayCount    = count(array_filter($users, fn($u) => $u['online_status'] === 'away'));
$offlineCount = count(array_filter($users, fn($u) => $u['online_status'] === 'offline'));

logActivity('tables_view', 'User viewed tables page');
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <link rel="icon" type="image/png" href="../../logo.png">
  <title>Uživatelé - PRELAB Dashboard</title>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
  <link href="../assets/css/nucleo-icons.css" rel="stylesheet" />
  <link href="../assets/css/nucleo-svg.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet" />

  <style>
    * { font-family: 'Inter', sans-serif; }

     
    .stats-row {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 16px;
      margin-bottom: 24px;
    }
    @media(max-width:880px){ .stats-row { grid-template-columns: repeat(2,1fr); } }
    @media(max-width:480px){ .stats-row { grid-template-columns: 1fr; } }

    .stat-card {
      background: white;
      border-radius: 16px;
      padding: 20px 22px;
      box-shadow: 0 2px 12px rgba(0,0,0,.08);
      display: flex; align-items: center; gap: 16px;
      cursor: pointer;
      border: 2px solid transparent;
      transition: all .2s;
    }
    .stat-card:hover  { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,.12); }
    .stat-card.active { border-color: #1a1a1a; }

    .stat-icon {
      width: 48px; height: 48px;
      border-radius: 12px;
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0; color: white; font-size: 20px;
    }
    .stat-icon.total   { background: linear-gradient(135deg,#3b82f6,#2563eb); }
    .stat-icon.online  { background: linear-gradient(135deg,#10b981,#059669); }
    .stat-icon.away    { background: linear-gradient(135deg,#f59e0b,#d97706); }
    .stat-icon.offline { background: linear-gradient(135deg,#6b7280,#4b5563); }

    .stat-info h3 { font-size: 28px; font-weight: 700; color: #1a1a1a; margin: 0; line-height: 1; }
    .stat-info p  { font-size: 13px; color: #6b7280; margin: 4px 0 0; }

     
    .users-panel {
      background: white;
      border-radius: 16px;
      box-shadow: 0 2px 12px rgba(0,0,0,.08);
      overflow: hidden;
    }

    .panel-toolbar {
      display: flex; align-items: center; justify-content: space-between;
      flex-wrap: wrap; gap: 12px;
      padding: 18px 24px;
      border-bottom: 1px solid #f0f4f8;
    }

    .panel-title { font-size: 17px; font-weight: 700; color: #1a1a1a; margin: 0; line-height: 34px; }

    .toolbar-right { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

    .search-box {
      display: flex; align-items: center; gap: 8px;
      background: #f8fafc; border: 1px solid #dbe3ef;
      border-radius: 8px; padding: 0 12px; min-width: 210px;
      height: 34px; box-sizing: border-box;
    }
    .search-box .material-symbols-rounded { font-size: 18px; color: #64748b; }
    .search-box input {
      border: none; background: transparent; width: 100%;
      font-size: 13px; color: #0f172a; outline: none;
    }
    .search-box input::placeholder { color: #94a3b8; }

    .sort-controls { display: flex; gap: 6px; }
    .sort-btn {
      display: inline-flex; align-items: center; gap: 5px;
      padding: 7px 13px; border: 1px solid #e5e7eb;
      border-radius: 8px; background: white;
      font-size: 12px; font-weight: 500; color: #6b7280;
      cursor: pointer; transition: all .2s;
      height: 34px; box-sizing: border-box;
    }
    .sort-btn:hover  { border-color: #d1d5db; background: #f9fafb; }
    .sort-btn.active { background: #1a1a1a; color: white; border-color: #1a1a1a; }

    .view-toggle { display: flex; background: #f1f5f9; border-radius: 8px; padding: 2px; gap: 2px; height: 34px; box-sizing: border-box; align-items: center; }
    .view-btn {
      width: 28px; height: 28px; border: none; background: transparent;
      border-radius: 6px; cursor: pointer;
      display: flex; align-items: center; justify-content: center;
      color: #6b7280; font-size: 14px; transition: all .15s;
    }
    .view-btn.active { background: white; color: #1a1a1a; box-shadow: 0 1px 4px rgba(0,0,0,.1); }

    



     
    .users-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 16px;
      padding: 20px 24px;
    }

    .user-item {
      background: white;
      border: 1px solid #e8ecf2;
      border-radius: 14px;
      padding: 20px 18px 16px;
      cursor: pointer;
      transition: all .2s;
      display: flex; flex-direction: column; align-items: center;
      text-align: center;
      position: relative; overflow: hidden;
    }
    .user-item::before {
      content: ''; position: absolute;
      top: 0; left: 0; right: 0; height: 3px;
      border-radius: 14px 14px 0 0;
    }
    .user-item.role-student::before { background: #2563eb; }
    .user-item.role-teacher::before { background: #7c3aed; }
    .user-item.role-admin::before   { background: #dc2626; }

    .user-item:hover { transform: translateY(-3px); box-shadow: 0 8px 24px rgba(0,0,0,.1); border-color: #d1d9e6; }
    .user-item.filtered { display: none; }

     
    .item-avatar {
      width: 60px; height: 60px;
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      margin: 8px auto 14px;
      position: relative;
      flex-shrink: 0;
      overflow: hidden;
    }
    .item-avatar::after {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(180deg, rgba(15, 23, 42, 0.04), rgba(15, 23, 42, 0.24));
      z-index: 1;
      pointer-events: none;
    }
    .item-avatar img { width: 100%; height: 100%; object-fit: cover; position: absolute; inset: 0; z-index: 0; }
    .item-avatar .avatar-icon {
      font-size: 26px;
      color: white;
      position: relative;
      z-index: 2;
      background: rgba(15, 23, 42, 0.22);
      width: 32px;
      height: 32px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      backdrop-filter: blur(6px);
    }
    .item-avatar .status-dot {
      position: absolute; bottom: -2px; right: -2px;
      width: 16px; height: 16px; border-radius: 50%; border: 2.5px solid white;
      z-index: 3;
    }

    .status-dot.online  { background: #10b981; box-shadow: 0 0 8px rgba(16,185,129,.6); animation: pulse-dot 2s infinite; }
    .status-dot.away    { background: #f59e0b; }
    .status-dot.offline { background: #9ca3af; }
    @keyframes pulse-dot { 0%,100%{transform:scale(1)} 50%{transform:scale(1.15)} }

     
    .item-name {
      font-size: 15px; font-weight: 700; color: #1a1a1a;
      margin-bottom: 3px;
      display: flex; align-items: center; justify-content: center; gap: 6px;
      line-height: 1.3;
    }
    .you-badge {
      font-size: 9px; font-weight: 700;
      background: #dbeafe; color: #2563eb;
      padding: 2px 6px; border-radius: 4px;
    }
    .item-email { font-size: 12px; color: #8594a8; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }

    .item-footer {
      display: flex; align-items: center; justify-content: space-between;
      margin-top: 14px; padding-top: 12px;
      border-top: 1px solid #f0f4f8;
      width: 100%; gap: 8px;
    }

    .item-role-badge { font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 7px; white-space: nowrap; }

    .item-status-label { font-size: 11px; font-weight: 700; }
    .item-status-label.online  { color: #10b981; }
    .item-status-label.away    { color: #f59e0b; }
    .item-status-label.offline { color: #9ca3af; }

     
    .users-grid.list-mode {
      display: flex; flex-direction: column; gap: 0;
      padding: 0;
    }

    .users-grid.list-mode .user-item {
      flex-direction: row; align-items: center; text-align: left;
      border-radius: 0; border-top: none; border-left: 4px solid transparent;
      border-right: none; border-bottom: 1px solid #f4f6f9;
      padding: 13px 24px;
      gap: 0;
      transform: none !important;
    }
    .users-grid.list-mode .user-item::before { display: none; }
    .users-grid.list-mode .user-item:hover { background: #fafbfc; box-shadow: none; }
    .users-grid.list-mode .user-item:last-child { border-bottom: none; }
    .users-grid.list-mode .user-item.role-student { border-left-color: #2563eb; }
    .users-grid.list-mode .user-item.role-teacher { border-left-color: #7c3aed; }
    .users-grid.list-mode .user-item.role-admin   { border-left-color: rgba(220,38,38,.4); }

    .users-grid.list-mode .item-avatar {
      width: 44px; height: 44px;
      border-radius: 12px;
      margin: 0 14px 0 0;
      flex-shrink: 0;
    }
    .users-grid.list-mode .item-avatar img { border-radius: 12px; }

    .users-grid.list-mode .item-name { justify-content: flex-start; font-size: 14px; margin-bottom: 2px; }
    .users-grid.list-mode .item-email { font-size: 12px; }

    .users-grid.list-mode .item-main { flex: 1; min-width: 0; }

    .users-grid.list-mode .item-footer {
      border-top: none; padding-top: 0; margin-top: 0;
      width: auto; flex-shrink: 0; gap: 14px;
    }

    .users-grid.list-mode .item-status-time {
      display: block; font-size: 11px; color: #9ca3af; text-align: right;
    }

     
    .item-status-time { display: none; }

     
    .empty-state { text-align: center; padding: 60px 20px; grid-column: 1/-1; }
    .empty-state i { font-size: 44px; color: #e2e8f0; display: block; margin-bottom: 14px; }
    .empty-state h5 { font-size: 17px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    .empty-state p  { font-size: 13px; color: #9ca3af; margin: 0; }

     
    .user-modal {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,.55); backdrop-filter: blur(8px);
      z-index: 9999; align-items: center; justify-content: center;
    }
    .user-modal.active { display: flex; }

    .modal-card {
      background: white; border-radius: 24px;
      max-width: 520px; width: min(92vw, 520px);
      box-shadow: 0 25px 80px rgba(0,0,0,.3);
      overflow: hidden;
      animation: slideUp .28s cubic-bezier(0.34,1.56,0.64,1);
    }
    @keyframes slideUp {
      from { opacity:0; transform: translateY(28px) scale(0.96); }
      to   { opacity:1; transform: translateY(0) scale(1); }
    }

    .modal-header {
      padding: 26px 24px 28px;
      position: relative;
    }
    .modal-header-content {
      display: flex;
      align-items: center;
      gap: 18px;
      min-width: 0;
      padding-right: 28px;
    }
    .modal-close-btn {
      position: absolute; top: 14px; right: 14px;
      width: 34px; height: 34px; border: none;
      background: rgba(255,255,255,.2); border-radius: 9px;
      cursor: pointer; color: white; font-size: 16px;
      display: flex; align-items: center; justify-content: center;
      transition: all .2s;
    }
    .modal-close-btn:hover { background: rgba(255,255,255,.35); }

    .modal-avatar {
      width: 92px; height: 92px; border-radius: 22px;
      margin: 0;
      background: rgba(255,255,255,.2);
      border: 4px solid rgba(255,255,255,.3);
      box-shadow: 0 8px 24px rgba(0,0,0,.2);
      display: flex; align-items: center; justify-content: center;
      position: relative; overflow: hidden;
      flex-shrink: 0;
    }
    .modal-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .modal-avatar .avatar-icon {
      position: absolute;
      right: 8px;
      bottom: 8px;
      width: 28px;
      height: 28px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: rgba(15, 23, 42, 0.68);
      color: white;
      backdrop-filter: blur(8px);
      z-index: 2;
    }
    .modal-identity {
      min-width: 0;
      flex: 1;
      color: white;
    }

    .modal-status-dot {
      position: absolute; bottom: 5px; right: 5px;
      width: 20px; height: 20px; border-radius: 50%; border: 3px solid white;
    }
    .modal-status-dot.online  { background: #10b981; }
    .modal-status-dot.away    { background: #f59e0b; }
    .modal-status-dot.offline { background: #9ca3af; }

    .modal-name {
      font-size: 17px;
      line-height: 1.35;
      font-weight: 800;
      color: white;
      margin-bottom: 10px;
      max-width: 100%;
    }
    .modal-meta-row {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }
    .modal-role-badge {
      display: inline-block; padding: 5px 14px; border-radius: 20px;
      font-size: 12px; font-weight: 700;
      background: rgba(255,255,255,.2); color: white;
    }
    .modal-presence {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 10px;
      border-radius: 999px;
      background: rgba(255,255,255,.14);
      color: rgba(255,255,255,.94);
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .02em;
    }
    .modal-presence::before {
      content: '';
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: currentColor;
      box-shadow: 0 0 0 3px rgba(255,255,255,.14);
      opacity: .95;
    }
    .modal-presence.online { color: #d1fae5; }
    .modal-presence.away { color: #fde68a; }
    .modal-presence.offline { color: #e2e8f0; }

    .modal-body {
      padding: 24px 24px 22px;
      background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
      border-top: 1px solid rgba(226, 232, 240, 0.75);
      position: relative;
    }

    .detail-group { margin-bottom: 18px; padding-bottom: 16px; border-bottom: 1px solid #f0f4f8; }
    .detail-group:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: none; }
    .detail-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #9ca3af; margin-bottom: 6px; }
    .detail-value { font-size: 14px; color: #1a1a1a; display: flex; align-items: center; gap: 10px; }
    .detail-value i { color: #7c3aed; width: 18px; text-align: center; font-size: 13px; }
    .detail-value.code {
      font-family: 'SF Mono','Monaco','Fira Code',monospace;
      font-size: 16px; font-weight: 700; letter-spacing: 2px;
      background: linear-gradient(135deg,#f5f7fa,#e4e8ec);
      border: 1px solid #e2e8f0; padding: 10px 14px;
      border-radius: 12px; justify-content: center;
      min-height: 44px;
    }
    .detail-value.code.is-empty {
      font-size: 14px;
      letter-spacing: .08em;
      color: #64748b;
    }
    .detail-actions { display: flex; justify-content: flex-end; margin-top: 8px; }
    .copy-btn {
      border: 1px solid #cbd5e1; background: #f8fafc; color: #334155;
      border-radius: 8px; font-size: 11px; font-weight: 700;
      padding: 5px 10px; cursor: pointer; transition: all .2s;
    }
    .copy-btn:hover { border-color: #93c5fd; color: #1d4ed8; background: #eff6ff; }

    .classes-list { display: flex; flex-wrap: wrap; gap: 7px; }
    .class-tag {
      background: linear-gradient(135deg,#e0e7ff,#c7d2fe);
      color: #4338ca; border: 1px solid #c7d2fe;
      padding: 6px 12px; border-radius: 9px; font-size: 12px; font-weight: 700;
    }
    .no-data { color: #9ca3af; font-style: italic; }

    @media(max-width:640px){
      .modal-card {
        width: calc(100vw - 20px);
        border-radius: 20px;
      }
      .modal-header {
        padding: 22px 18px 22px;
      }
      .modal-header-content {
        gap: 14px;
        padding-right: 18px;
      }
      .modal-avatar {
        width: 78px;
        height: 78px;
        border-radius: 18px;
      }
      .modal-name {
        font-size: 15px;
      }
      .modal-body {
        padding: 18px;
      }
      .detail-value.code {
        font-size: 14px;
        letter-spacing: .08em;
      }
    }

     
    .copy-toast {
      position: fixed; right: 20px; bottom: 20px; z-index: 10020;
      background: #0f172a; color: #f8fafc;
      border-radius: 10px; padding: 10px 14px;
      font-size: 12px; font-weight: 600;
      opacity: 0; transform: translateY(8px);
      pointer-events: none; transition: all .2s ease;
    }
    .copy-toast.show { opacity: 1; transform: translateY(0); }

    @media(max-width:900px){
      .panel-toolbar { flex-direction: column; align-items: stretch; }
      .toolbar-right  { justify-content: flex-start; }
      .search-box     { min-width: 100%; }
      .sort-controls  { flex-wrap: wrap; }
    }
  </style>
</head>

<body class="g-sidenav-show bg-gray-100">
  <?php $currentPage = 'tables'; include __DIR__ . '/../includes/sidebar.php'; ?>

  <main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">
    <nav class="navbar navbar-main navbar-expand-lg px-0 mx-3 shadow-none border-radius-xl" id="navbarBlur" data-scroll="true">
      <div class="container-fluid py-1 px-3">
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb bg-transparent mb-0 pb-0 pt-1 px-0 me-sm-6 me-5">
            <li class="breadcrumb-item text-sm"><a class="opacity-5 text-dark" href="javascript:;">Stránky</a></li>
            <li class="breadcrumb-item text-sm text-dark active" aria-current="page">Uživatelé</li>
          </ol>
        </nav>
        <div class="collapse navbar-collapse mt-sm-0 mt-2 me-md-0 me-sm-4" id="navbar">
          <div class="ms-md-auto pe-md-3 d-flex align-items-center"></div>
          <ul class="navbar-nav d-flex align-items-center justify-content-end">
            <li class="nav-item d-flex align-items-center me-3">
              <a href="./profile.php" class="nav-link text-body font-weight-bold px-0">
                <i class="material-symbols-rounded">account_circle</i>
                <span class="d-none d-sm-inline ms-1"><?php echo $userName; ?></span>
              </a>
            </li>
            <li class="nav-item d-flex align-items-center">
              <a href="./logout.php" class="nav-link text-body font-weight-bold px-0">
                <i class="material-symbols-rounded">logout</i>
                <span class="d-none d-sm-inline ms-1">Odhlásit</span>
              </a>
            </li>
          </ul>
        </div>
      </div>
    </nav>

    <div class="container-fluid py-4">

       
      <div class="stats-row">
        <div class="stat-card active" onclick="filterByStatus('all')" data-filter="all">
          <div class="stat-icon total"><i class="fas fa-users"></i></div>
          <div class="stat-info"><h3><?php echo count($users); ?></h3><p>Celkem uživatelů</p></div>
        </div>
        <div class="stat-card" onclick="filterByStatus('online')" data-filter="online">
          <div class="stat-icon online"><i class="fas fa-circle"></i></div>
          <div class="stat-info"><h3><?php echo $onlineCount; ?></h3><p>Online</p></div>
        </div>
        <div class="stat-card" onclick="filterByStatus('away')" data-filter="away">
          <div class="stat-icon away"><i class="fas fa-moon"></i></div>
          <div class="stat-info"><h3><?php echo $awayCount; ?></h3><p>Odpočívá</p></div>
        </div>
        <div class="stat-card" onclick="filterByStatus('offline')" data-filter="offline">
          <div class="stat-icon offline"><i class="fas fa-power-off"></i></div>
          <div class="stat-info"><h3><?php echo $offlineCount; ?></h3><p>Offline</p></div>
        </div>
      </div>

       
      <div class="users-panel">
        <div class="panel-toolbar">
          <h2 class="panel-title">Seznam uživatelů</h2>
          <div class="toolbar-right">
            <label class="search-box" for="searchInput">
              <span class="material-symbols-rounded">search</span>
              <input id="searchInput" type="text" placeholder="Vyhledat podle jména…" autocomplete="off" />
            </label>

            <div class="sort-controls">
              <button class="sort-btn active" onclick="sortItems('activity')" data-sort="activity">
                <i class="fas fa-clock"></i> Aktivita
              </button>
              <button class="sort-btn" onclick="sortItems('name')" data-sort="name">
                <i class="fas fa-sort-alpha-down"></i> Jméno
              </button>
              <button class="sort-btn" onclick="sortItems('role')" data-sort="role">
                <i class="fas fa-user-tag"></i> Role
              </button>
            </div>

            <div class="view-toggle">
              <button class="view-btn active" id="btnGrid" onclick="setView('grid')" title="Karty">
                <i class="fas fa-th-large"></i>
              </button>
              <button class="view-btn" id="btnList" onclick="setView('list')" title="Seznam">
                <i class="fas fa-list"></i>
              </button>
            </div>
          </div>
        </div>

        <div class="users-grid" id="usersGrid">
          <?php if (empty($users)): ?>
          <div class="empty-state">
            <i class="fas fa-users-slash"></i>
            <h5>Žádní uživatelé</h5>
            <p>V systému zatím nejsou žádní registrovaní uživatelé.</p>
          </div>
          <?php else: foreach ($users as $user):
            $isMe       = ($user['id'] == $currentUserId);
            $roleColor  = getRoleColor($user['role']);
            $roleIcon   = match($user['role']) { 'student'=>'school','teacher'=>'cast_for_education','admin'=>'manage_accounts',default=>'person' };
            $photo      = !empty($user['profile_photo']) ? $user['profile_photo'] : getDefaultPhoto($user['role']);
            $photoSrc   = resolvePhotoPath($photo);
            $isDefaultPhoto = isDefaultPhoto($user['profile_photo'], $user['role']);
            $statusLbl  = ['online'=>'Online','away'=>'Odpočívá','offline'=>'Offline'][$user['online_status']];
            $timeLbl    = formatLastActivity($user['seconds_ago']);
            $classes    = getUserClasses($pdo, $user['id']);
            $payload    = htmlspecialchars(json_encode([
              'name'=>$user['name'], 'email'=>$user['email'],
              'role'=>$user['role'], 'roleLabel'=>formatRole($user['role']),
              'roleColor'=>$roleColor, 'bio'=>$user['bio']??'',
              'phone'=>$user['phone']??'', 'pairing_id'=>$user['pairing_id']??'',
              'profile_photo'=>$photo, 'photo_src'=>$photoSrc, 'is_default_photo'=>$isDefaultPhoto,
              'online_status'=>$user['online_status'],
              'classes'=>array_column($classes,'class_name'),
              'role_icon'=>$roleIcon,
            ]), ENT_QUOTES);
          ?>
          <div class="user-item role-<?php echo htmlspecialchars($user['role']); ?>"
               data-status="<?php echo $user['online_status']; ?>"
               data-name="<?php echo htmlspecialchars($user['name']); ?>"
               data-role="<?php echo $user['role']; ?>"
               data-seconds="<?php echo $user['seconds_ago'] ?? 999999999; ?>"
               onclick="showModal(<?php echo $payload; ?>)">

            <div class="item-avatar" style="background:<?php echo $roleColor; ?>;">
              <img src="<?php echo htmlspecialchars($photoSrc); ?>"
                   alt="<?php echo htmlspecialchars($user['name']); ?>"
                   onerror="this.style.display='none'">
              <span class="avatar-icon material-symbols-rounded"><?php echo $roleIcon; ?></span>
              <span class="status-dot <?php echo $user['online_status']; ?>"></span>
            </div>

            <div class="item-main">
              <div class="item-name">
                <?php echo htmlspecialchars($user['name']); ?>
                <?php if ($isMe): ?><span class="you-badge">VY</span><?php endif; ?>
              </div>
              <div class="item-email"><?php echo htmlspecialchars($user['email']); ?></div>
            </div>

            <div class="item-footer">
              <span class="item-role-badge" style="background:<?php echo $roleColor; ?>18;color:<?php echo $roleColor; ?>;">
                <?php echo formatRole($user['role']); ?>
              </span>
              <div>
                <span class="item-status-label <?php echo $user['online_status']; ?>"><?php echo $statusLbl; ?></span>
                <span class="item-status-time"><?php echo $timeLbl; ?></span>
              </div>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

    </div>
  </main>

   
  <div id="userModal" class="user-modal">
    <div class="modal-card">
      <div class="modal-header" id="modalHeader">
        <button class="modal-close-btn" onclick="closeModal()"><i class="fas fa-times"></i></button>
        <div class="modal-header-content">
          <div class="modal-avatar" id="modalAvatar"></div>
          <div class="modal-identity">
            <div class="modal-name" id="modalName"></div>
            <div class="modal-meta-row">
              <span class="modal-role-badge" id="modalRole"></span>
              <span class="modal-presence" id="modalPresence"></span>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-body">
        <div class="detail-group">
          <div class="detail-label">Email</div>
          <div class="detail-value"><i class="fas fa-envelope"></i><span id="modalEmail"></span></div>
        </div>
        <div class="detail-group" id="phoneGroup" style="display:none;">
          <div class="detail-label">Telefon</div>
          <div class="detail-value"><i class="fas fa-phone"></i><span id="modalPhone"></span></div>
        </div>
        <div class="detail-group" id="bioGroup" style="display:none;">
          <div class="detail-label">O mně</div>
          <div class="detail-value"><i class="fas fa-user"></i><span id="modalBio"></span></div>
        </div>
        <div class="detail-group">
          <div class="detail-label">Párovací kód</div>
          <div class="detail-value code" id="modalPairing"></div>
          <div class="detail-actions">
            <button class="copy-btn" id="modalCopyBtn" onclick="doCopy()"><i class="fas fa-copy"></i> Kopírovat</button>
          </div>
        </div>
        <div class="detail-group">
          <div class="detail-label">Třídy</div>
          <div class="classes-list" id="modalClasses"></div>
        </div>
      </div>
    </div>
  </div>

  <div id="toast" class="copy-toast" role="status"></div>

  <script src="../assets/js/core/popper.min.js"></script>
  <script src="../assets/js/core/bootstrap.min.js"></script>
  <script src="../assets/js/plugins/perfect-scrollbar.min.js"></script>
  <script src="../assets/js/plugins/smooth-scrollbar.min.js"></script>
  <script src="../assets/js/material-dashboard.min.js?v=3.2.0"></script>

  <script>
     
    let state = { filter: 'all', sort: 'activity', search: '', view: 'grid' };
    let currentPairing = '';

    const grid = document.getElementById('usersGrid');

     
    function setView(v) {
      state.view = v;
      grid.classList.toggle('list-mode', v === 'list');
      document.getElementById('btnGrid').classList.toggle('active', v === 'grid');
      document.getElementById('btnList').classList.toggle('active', v === 'list');
    }

     
    function filterByStatus(status) {
      state.filter = status;
      document.querySelectorAll('.stat-card').forEach(c =>
        c.classList.toggle('active', c.dataset.filter === status)
      );
      applyFilters();
    }

    function applyFilters() {
      document.querySelectorAll('.user-item').forEach(el => {
        const ok = (state.filter === 'all' || el.dataset.status === state.filter)
                 && (!state.search || el.dataset.name.toLowerCase().includes(state.search));
        el.classList.toggle('filtered', !ok);
      });
    }

    document.getElementById('searchInput').addEventListener('input', function () {
      state.search = this.value.trim().toLowerCase();
      applyFilters();
    });

     
    function sortItems(by) {
      state.sort = by;
      document.querySelectorAll('.sort-btn').forEach(b =>
        b.classList.toggle('active', b.dataset.sort === by)
      );

      const roleOrder = { admin: 0, teacher: 1, student: 2 };
      const items = Array.from(document.querySelectorAll('.user-item'));

      items.sort((a, b) => {
        switch (by) {
          case 'activity': return parseInt(a.dataset.seconds) - parseInt(b.dataset.seconds);
          case 'name':     return a.dataset.name.localeCompare(b.dataset.name, 'cs');
          case 'role':     return (roleOrder[a.dataset.role] ?? 3) - (roleOrder[b.dataset.role] ?? 3);
          default:         return 0;
        }
      });

      items.forEach(el => grid.appendChild(el));
    }

     
    const gradients = {
      student: 'linear-gradient(135deg,#2563eb,#1d4ed8)',
      teacher: 'linear-gradient(135deg,#7c3aed,#5b21b6)',
      admin:   'linear-gradient(135deg,#dc2626,#991b1b)',
    };

    function showModal(u) {
      currentPairing = (u.pairing_id || '').trim();
      copyToClipboard(currentPairing, false);

      document.getElementById('modalHeader').style.background = gradients[u.role] || gradients.teacher;

      const av = document.getElementById('modalAvatar');
      const photoSrc = u.photo_src || (u.profile_photo ? `img/${u.profile_photo}` : '');
      const imgHtml = photoSrc ? `<img src="${photoSrc}" alt="${u.name}" onerror="this.style.display='none'">` : '';
      av.innerHTML = `${imgHtml}<span class="avatar-icon material-symbols-rounded" style="font-size:18px;font-weight:700;">${u.role_icon}</span><span class="modal-status-dot ${u.online_status}"></span>`;

      document.getElementById('modalName').textContent = u.name;
      document.getElementById('modalRole').textContent = u.roleLabel;
      const presence = document.getElementById('modalPresence');
      const presenceLabel = { online: 'Online', away: 'Odpočívá', offline: 'Offline' };
      presence.className = `modal-presence ${u.online_status}`;
      presence.textContent = presenceLabel[u.online_status] || 'Offline';
      document.getElementById('modalEmail').textContent = u.email;

      const pg = document.getElementById('phoneGroup');
      pg.style.display = u.phone ? 'block' : 'none';
      if (u.phone) document.getElementById('modalPhone').textContent = u.phone;

      const bg = document.getElementById('bioGroup');
      bg.style.display = u.bio ? 'block' : 'none';
      if (u.bio) document.getElementById('modalBio').textContent = u.bio;

      const pairingEl = document.getElementById('modalPairing');
      pairingEl.textContent = u.pairing_id || 'Není nastaven';
      pairingEl.classList.toggle('is-empty', !u.pairing_id);
      const copyBtn = document.getElementById('modalCopyBtn');
      copyBtn.disabled = !u.pairing_id;
      copyBtn.style.opacity = u.pairing_id ? '1' : '0.55';
      copyBtn.style.cursor = u.pairing_id ? 'pointer' : 'default';

      const cl = document.getElementById('modalClasses');
      cl.innerHTML = (u.classes?.length)
        ? u.classes.map(c => `<span class="class-tag">${c}</span>`).join('')
        : '<span class="no-data">Žádné třídy</span>';

      document.getElementById('userModal').classList.add('active');
    }

    function closeModal() { document.getElementById('userModal').classList.remove('active'); }

    document.getElementById('userModal').addEventListener('click', e => { if (e.target.id === 'userModal') closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

     
    function showToast(msg) {
      const t = document.getElementById('toast');
      t.textContent = msg; t.classList.add('show');
      clearTimeout(showToast._t);
      showToast._t = setTimeout(() => t.classList.remove('show'), 2400);
    }

    async function copyToClipboard(value, toast = true) {
      if (!value) { if (toast) showToast('Tento uživatel nemá párovací ID.'); return; }
      let ok = false;
      try { if (navigator.clipboard?.writeText) { await navigator.clipboard.writeText(value); ok = true; } } catch (_) {}
      if (!ok) {
        try {
          const ta = Object.assign(document.createElement('textarea'), { value, style: 'position:fixed;opacity:0' });
          document.body.appendChild(ta); ta.select(); ok = document.execCommand('copy'); ta.remove();
        } catch (_) {}
      }
      if (toast) showToast(ok ? `Párovací ID zkopírováno: ${value}` : `Párovací ID: ${value}`);
    }

    function doCopy() { copyToClipboard(currentPairing); }
  </script>
</body>
</html>
