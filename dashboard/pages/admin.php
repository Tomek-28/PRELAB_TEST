<?php





error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userEmail = $_SESSION['user_email'] ?? '';
$userId = $_SESSION['user_id'];


$allowedEmail = 'tomekstepan@seznam.cz';
$isAdmin = ($userEmail === $allowedEmail);
$showLoginForm = false;
$loginError = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPassword = $_POST['admin_password'] ?? '';
    
    if ($adminEmail === $allowedEmail) {
        try {
            $stmt = $pdo->prepare("SELECT id, name, role, password_hash FROM users WHERE email = ?");
            $stmt->execute([$allowedEmail]);
            $adminUser = $stmt->fetch();
            
            if ($adminUser && password_verify($adminPassword, $adminUser['password_hash'])) {
                
                $_SESSION['user_id'] = $adminUser['id'];
                $_SESSION['user_email'] = $allowedEmail;
                $_SESSION['user_name'] = $adminUser['name'] ?? 'Administrátor';
                $_SESSION['user_role'] = $adminUser['role'] ?? 'admin';
                header('Location: admin.php');
                exit;
            } else {
                $loginError = 'Nesprávné heslo.';
            }
        } catch (PDOException $e) {
            $loginError = 'Chyba při ověřování.';
        }
    } else {
        $loginError = 'Nesprávný email administrátora.';
    }
}


if (!$isAdmin) {
    $showLoginForm = true;
}

$successMessage = '';
$errorMessage = '';
$currentTab = $_GET['tab'] ?? 'troubleshooting';
$csrfToken = generateCsrfToken();


if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['admin_login'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný CSRF token.';
    } else {
        $password = $_POST['password'] ?? '';
        
        
        try {
            $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE email = ?");
            $stmt->execute([$allowedEmail]);
            $adminUser = $stmt->fetch();
            
            if (!$adminUser || !password_verify($password, $adminUser['password_hash'])) {
                $errorMessage = 'Nesprávné heslo.';
            } else {
                
                if (isset($_POST['delete_troubleshooting'])) {
                    $deleteId = (int)$_POST['delete_id'];
                    try {
                        $stmt = $pdo->prepare("DELETE FROM troubleshooting_reports WHERE id = ?");
                        $stmt->execute([$deleteId]);
                        $successMessage = 'Report byl úspěšně smazán.';
                    } catch (PDOException $e) {
                        $errorMessage = 'Chyba při mazání reportu: ' . $e->getMessage();
                    }
                }
                
                
                if (isset($_POST['delete_class'])) {
                    $deleteId = (int)$_POST['delete_id'];
                    try {
                        
                        $pdo->prepare("DELETE FROM class_assignments WHERE class_id = ?")->execute([$deleteId]);
                        
                        $pdo->prepare("DELETE FROM class_students WHERE class_id = ?")->execute([$deleteId]);
                        
                        $pdo->prepare("DELETE FROM classes WHERE id = ?")->execute([$deleteId]);
                        $successMessage = 'Třída byla úspěšně smazána.';
                    } catch (PDOException $e) {
                        $errorMessage = 'Chyba při mazání třídy: ' . $e->getMessage();
                    }
                }
                
                
                if (isset($_POST['delete_user'])) {
                    $deleteId = (int)$_POST['delete_id'];
                    
                    if ($deleteId === $userId) {
                        $errorMessage = 'Nelze smazat vlastní účet.';
                    } else {
                        try {
                            
                            $pdo->prepare("DELETE FROM class_students WHERE student_id = ?")->execute([$deleteId]);
                            $pdo->prepare("DELETE FROM activity_logs WHERE user_id = ?")->execute([$deleteId]);
                            $pdo->prepare("DELETE FROM user_challenge_scores WHERE user_id = ?")->execute([$deleteId]);
                            $pdo->prepare("DELETE FROM layout_shares WHERE owner_user_id = ? OR shared_with_user_id = ?")->execute([$deleteId, $deleteId]);
                            $pdo->prepare("DELETE FROM saved_layouts WHERE user_id = ?")->execute([$deleteId]);
                            
                            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$deleteId]);
                            $successMessage = 'Uživatel byl úspěšně smazán.';
                        } catch (PDOException $e) {
                            $errorMessage = 'Chyba při mazání uživatele: ' . $e->getMessage();
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            $errorMessage = 'Chyba při ověřování hesla.';
        }
    }
}


$troubleshootingReports = [];
$classes = [];
$users = [];

if (!$showLoginForm) {
    
    try {
        $troubleshootingStmt = $pdo->query("
            SELECT tr.*, u.name as user_name, u.email as user_email 
            FROM troubleshooting_reports tr 
            LEFT JOIN users u ON tr.user_id = u.id 
            ORDER BY tr.created_at DESC
        ");
        $troubleshootingReports = $troubleshootingStmt->fetchAll();
    } catch (PDOException $e) {
        $troubleshootingReports = [];
    }
    
    
    try {
        $classesStmt = $pdo->query("
            SELECT c.*, u.name as teacher_name, u.email as teacher_email,
                   (SELECT COUNT(*) FROM class_students cs WHERE cs.class_id = c.id) as student_count
            FROM classes c
            LEFT JOIN users u ON c.teacher_id = u.id
            ORDER BY c.created_at DESC
        ");
        $classes = $classesStmt->fetchAll();
    } catch (PDOException $e) {
        $classes = [];
    }
    
    
    try {
        $usersStmt = $pdo->query("
            SELECT u.*, 
                   (SELECT COUNT(*) FROM saved_layouts sl WHERE sl.user_id = u.id) as layout_count,
                   (SELECT COUNT(*) FROM class_students cs WHERE cs.student_id = u.id) as class_count
            FROM users u
            ORDER BY u.created_at DESC
        ");
        $users = $usersStmt->fetchAll();
    } catch (PDOException $e) {
        $users = [];
    }
    
    logActivity('admin_view', 'Admin viewed admin panel');
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="icon" type="image/png" href="../../logo.png">
    <title>Admin Panel - PRELAB</title>
    <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
    <link href="../assets/css/nucleo-icons.css" rel="stylesheet" />
    <link href="../assets/css/nucleo-svg.css" rel="stylesheet" />
    <script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
    <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet" />
    
    <style>
        .admin-container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .admin-header {
            background: linear-gradient(135deg, #374151 0%, #1f2937 100%);
            color: white;
            padding: 32px 40px;
            border-radius: 20px;
            margin-bottom: 24px;
        }
        
        .admin-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
            color: #ffffff;
        }
        
        .admin-header p {
            color: rgba(255, 255, 255, 0.95);
            font-size: 14px;
            font-weight: 500;
        }
        
        .admin-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            background: white;
            padding: 8px;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .admin-tab {
            padding: 12px 24px;
            border-radius: 12px;
            text-decoration: none;
            color: #6b7280;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .admin-tab:hover {
            background: #f3f4f6;
            color: #374151;
        }
        
        .admin-tab.active {
            background: #111827;
            color: white;
        }
        
        .admin-tab .badge {
            background: rgba(255,255,255,0.2);
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 12px;
        }
        
        .admin-tab.active .badge {
            background: rgba(255,255,255,0.2);
        }
        
        .data-table {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        
        .data-table-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .data-table-header h2 {
            font-size: 18px;
            font-weight: 700;
            color: #111827;
        }
        
        .data-table table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th {
            text-align: left;
            padding: 14px 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #6b7280;
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .data-table td {
            padding: 16px 20px;
            font-size: 14px;
            color: #374151;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .data-table tr:hover td {
            background: #f9fafb;
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-badge.new { background: #dbeafe; color: #1d4ed8; }
        .status-badge.in_progress { background: #fef3c7; color: #d97706; }
        .status-badge.resolved { background: #d1fae5; color: #059669; }
        .status-badge.closed { background: #f3f4f6; color: #6b7280; }
        
        .category-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .category-badge.bug { background: #fef2f2; color: #dc2626; }
        .category-badge.feature { background: #eff6ff; color: #2563eb; }
        .category-badge.ui { background: #faf5ff; color: #7c3aed; }
        .category-badge.performance { background: #fff7ed; color: #ea580c; }
        .category-badge.data { background: #ecfdf5; color: #059669; }
        .category-badge.other { background: #f3f4f6; color: #6b7280; }
        
        .role-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .role-badge.admin { background: #fef2f2; color: #dc2626; }
        .role-badge.teacher { background: #faf5ff; color: #7c3aed; }
        .role-badge.student { background: #eff6ff; color: #2563eb; }
        
        .btn-delete {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .btn-delete:hover {
            background: #fee2e2;
            border-color: #fca5a5;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
        }
        
        .empty-state .material-symbols-rounded {
            font-size: 48px;
            margin-bottom: 16px;
        }
        
         
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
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
            max-width: 400px;
            width: 90%;
            animation: modalIn 0.2s ease;
        }
        
        @keyframes modalIn {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }
        
        .modal-header {
            text-align: center;
            margin-bottom: 24px;
        }
        
        .modal-header .material-symbols-rounded {
            font-size: 48px;
            color: #dc2626;
            margin-bottom: 12px;
        }
        
        .modal-header h3 {
            font-size: 20px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 8px;
        }
        
        .modal-header p {
            font-size: 14px;
            color: #6b7280;
        }
        
        .modal-body {
            margin-bottom: 24px;
        }
        
        .modal-body label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
        }
        
        .modal-body input {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.2s;
        }
        
        .modal-body input:focus {
            outline: none;
            border-color: #dc2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
        }
        
        .modal-footer {
            display: flex;
            gap: 12px;
        }
        
        .modal-btn {
            flex: 1;
            padding: 12px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .modal-btn.cancel {
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            color: #374151;
        }
        
        .modal-btn.cancel:hover {
            background: #e5e7eb;
        }
        
        .modal-btn.confirm {
            background: #dc2626;
            border: none;
            color: white;
        }
        
        .modal-btn.confirm:hover {
            background: #b91c1c;
        }
        
        .description-cell {
            max-width: 400px;
            white-space: normal;
            line-height: 1.5;
        }
        
        .browser-info {
            font-size: 11px;
            color: #9ca3af;
            margin-top: 6px;
            padding: 6px 10px;
            background: #f9fafb;
            border-radius: 6px;
            word-break: break-all;
        }
        
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            font-weight: 500;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        
        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
    </style>
</head>
<body class="g-sidenav-show bg-gray-100">
    <?php 
    $currentPage = 'admin';
    include __DIR__ . '/../includes/sidebar.php'; 
    ?>
    
    <main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">
        <div class="container-fluid py-4">
            <div class="admin-container">
                 
                <div class="admin-header">
                    <h1>🔐 Admin Panel</h1>
                    <p>Správa troubleshooting reportů, tříd a uživatelů. Přístup pouze pro: <?php echo htmlspecialchars($allowedEmail); ?></p>
                </div>
                
                <?php if ($showLoginForm): ?>
                 
                <div class="data-table" style="max-width: 500px; margin: 40px auto;">
                    <div class="data-table-header">
                        <h2>🔒 Přihlášení administrátora</h2>
                    </div>
                    <div style="padding: 32px;">
                        <p style="color: #6b7280; margin-bottom: 24px; text-align: center;">
                            Tato stránka je dostupná pouze pro administrátora.<br>
                            Pro přístup se přihlaste pomocí admin účtu.
                        </p>
                        
                        <?php if ($loginError): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($loginError); ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <input type="hidden" name="admin_login" value="1">
                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 8px;">Email administrátora</label>
                                <input type="email" name="admin_email" required placeholder="admin@email.cz" 
                                       style="width: 100%; padding: 12px 16px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 14px;">
                            </div>
                            <div style="margin-bottom: 24px;">
                                <label style="display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 8px;">Heslo</label>
                                <input type="password" name="admin_password" required placeholder="Heslo k admin účtu"
                                       style="width: 100%; padding: 12px 16px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 14px;">
                            </div>
                            <button type="submit" style="width: 100%; padding: 14px; background: #374151; color: white; border: none; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                Přihlásit se jako Admin
                            </button>
                        </form>
                        
                        <p style="color: #9ca3af; font-size: 12px; text-align: center; margin-top: 20px;">
                            Po přihlášení budete přepnuti na admin účet.
                        </p>
                    </div>
                </div>
                <?php else: ?>
                
                <?php if ($errorMessage): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($errorMessage); ?></div>
                <?php endif; ?>
                
                <?php if ($successMessage): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($successMessage); ?></div>
                <?php endif; ?>
                
                 
                <div class="admin-tabs">
                    <a href="?tab=troubleshooting" class="admin-tab <?php echo $currentTab === 'troubleshooting' ? 'active' : ''; ?>">
                        <span class="material-symbols-rounded">bug_report</span>
                        Troubleshooting
                        <span class="badge"><?php echo count($troubleshootingReports); ?></span>
                    </a>
                    <a href="?tab=classes" class="admin-tab <?php echo $currentTab === 'classes' ? 'active' : ''; ?>">
                        <span class="material-symbols-rounded">school</span>
                        Třídy
                        <span class="badge"><?php echo count($classes); ?></span>
                    </a>
                    <a href="?tab=users" class="admin-tab <?php echo $currentTab === 'users' ? 'active' : ''; ?>">
                        <span class="material-symbols-rounded">group</span>
                        Uživatelé
                        <span class="badge"><?php echo count($users); ?></span>
                    </a>
                </div>
                
                 
                <?php if ($currentTab === 'troubleshooting'): ?>
                <div class="data-table">
                    <div class="data-table-header">
                        <h2>Troubleshooting Reports</h2>
                    </div>
                    <?php if (count($troubleshootingReports) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Uživatel</th>
                                <th>Kategorie</th>
                                <th>Popis</th>
                                <th>Status</th>
                                <th>Datum</th>
                                <th>Akce</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($troubleshootingReports as $report): ?>
                            <tr>
                                <td>#<?php echo $report['id']; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($report['user_name'] ?? 'Neznámý'); ?></strong><br>
                                    <small style="color:#9ca3af;"><?php echo htmlspecialchars($report['user_email'] ?? ''); ?></small>
                                </td>
                                <td>
                                    <span class="category-badge <?php echo htmlspecialchars($report['category']); ?>">
                                        <?php echo htmlspecialchars($report['category']); ?>
                                    </span>
                                </td>
                                <td class="description-cell">
                                    <?php echo htmlspecialchars($report['description']); ?>
                                    <?php if (!empty($report['user_agent'])): ?>
                                    <div class="browser-info">
                                        <strong>Prohlížeč:</strong> <?php echo htmlspecialchars($report['user_agent']); ?>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo htmlspecialchars($report['status']); ?>">
                                        <?php echo htmlspecialchars($report['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d.m.Y H:i', strtotime($report['created_at'])); ?></td>
                                <td>
                                    <button class="btn-delete" onclick="showDeleteModal('troubleshooting', <?php echo $report['id']; ?>, 'report #<?php echo $report['id']; ?>')">
                                        <span class="material-symbols-rounded" style="font-size:16px;">delete</span>
                                        Smazat
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <span class="material-symbols-rounded">inbox</span>
                        <p>Žádné troubleshooting reporty</p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                 
                <?php if ($currentTab === 'classes'): ?>
                <div class="data-table">
                    <div class="data-table-header">
                        <h2>Třídy</h2>
                    </div>
                    <?php if (count($classes) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Název</th>
                                <th>Kód</th>
                                <th>Předmět</th>
                                <th>Učitel</th>
                                <th>Studentů</th>
                                <th>Vytvořeno</th>
                                <th>Akce</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classes as $class): ?>
                            <tr>
                                <td>#<?php echo $class['id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($class['class_name']); ?></strong></td>
                                <td><code style="background:#f3f4f6;padding:4px 8px;border-radius:6px;"><?php echo htmlspecialchars($class['class_code']); ?></code></td>
                                <td><?php echo htmlspecialchars($class['subject']); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($class['teacher_name'] ?? 'Neznámý'); ?><br>
                                    <small style="color:#9ca3af;"><?php echo htmlspecialchars($class['teacher_email'] ?? ''); ?></small>
                                </td>
                                <td><?php echo $class['student_count']; ?> / <?php echo $class['max_students']; ?></td>
                                <td><?php echo date('d.m.Y', strtotime($class['created_at'])); ?></td>
                                <td>
                                    <button class="btn-delete" onclick="showDeleteModal('class', <?php echo $class['id']; ?>, 'třídu <?php echo htmlspecialchars(addslashes($class['class_name'])); ?>')">
                                        <span class="material-symbols-rounded" style="font-size:16px;">delete</span>
                                        Smazat
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <span class="material-symbols-rounded">school</span>
                        <p>Žádné třídy</p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                 
                <?php if ($currentTab === 'users'): ?>
                <div class="data-table">
                    <div class="data-table-header">
                        <h2>Uživatelé</h2>
                    </div>
                    <?php if (count($users) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Jméno</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Projektů</th>
                                <th>Tříd</th>
                                <th>Registrace</th>
                                <th>Akce</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td>#<?php echo $user['id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($user['name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <span class="role-badge <?php echo htmlspecialchars($user['role']); ?>">
                                        <?php echo htmlspecialchars($user['role']); ?>
                                    </span>
                                </td>
                                <td><?php echo $user['layout_count']; ?></td>
                                <td><?php echo $user['class_count']; ?></td>
                                <td><?php echo date('d.m.Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <?php if ($user['id'] !== $userId): ?>
                                    <button class="btn-delete" onclick="showDeleteModal('user', <?php echo $user['id']; ?>, 'uživatele <?php echo htmlspecialchars(addslashes($user['name'])); ?>')">
                                        <span class="material-symbols-rounded" style="font-size:16px;">delete</span>
                                        Smazat
                                    </button>
                                    <?php else: ?>
                                    <span style="color:#9ca3af;font-size:13px;">Váš účet</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <span class="material-symbols-rounded">group</span>
                        <p>Žádní uživatelé</p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    
     
    <div class="modal-overlay" id="deleteModal">
        <div class="modal-content">
            <div class="modal-header">
                <span class="material-symbols-rounded">warning</span>
                <h3>Potvrdit smazání</h3>
                <p id="deleteModalText">Opravdu chcete smazat tento záznam?</p>
            </div>
            <form method="POST" id="deleteForm">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="delete_id" id="deleteId">
                <input type="hidden" name="delete_type" id="deleteType">
                <div class="modal-body">
                    <label for="password">Zadejte své heslo pro potvrzení:</label>
                    <input type="password" name="password" id="password" required placeholder="Vaše heslo">
                </div>
                <div class="modal-footer">
                    <button type="button" class="modal-btn cancel" onclick="hideDeleteModal()">Zrušit</button>
                    <button type="submit" class="modal-btn confirm">Smazat</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/core/popper.min.js"></script>
    <script src="../assets/js/core/bootstrap.min.js"></script>
    <script src="../assets/js/plugins/perfect-scrollbar.min.js"></script>
    <script src="../assets/js/plugins/smooth-scrollbar.min.js"></script>
    <script src="../assets/js/material-dashboard.min.js?v=3.2.0"></script>
    
    <script>
        function showDeleteModal(type, id, name) {
            document.getElementById('deleteModal').classList.add('active');
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteModalText').textContent = 'Opravdu chcete smazat ' + name + '?';
            document.getElementById('password').value = '';
            
             
            const form = document.getElementById('deleteForm');
            
             
            const existingInputs = form.querySelectorAll('input[name^="delete_"]');
            existingInputs.forEach(input => {
                if (input.name !== 'delete_id') {
                    input.remove();
                }
            });
            
             
            const typeInput = document.createElement('input');
            typeInput.type = 'hidden';
            if (type === 'troubleshooting') {
                typeInput.name = 'delete_troubleshooting';
            } else if (type === 'class') {
                typeInput.name = 'delete_class';
            } else if (type === 'user') {
                typeInput.name = 'delete_user';
            }
            typeInput.value = '1';
            form.appendChild(typeInput);
        }
        
        function hideDeleteModal() {
            document.getElementById('deleteModal').classList.remove('active');
        }
        
         
        document.getElementById('deleteModal').addEventListener('click', function(e) {
            if (e.target === this) hideDeleteModal();
        });
        
         
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') hideDeleteModal();
        });
    </script>
    <?php endif; ?>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('admin');
?>
</body>
</html>
