<?php




error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];

$successMessage = '';
$errorMessage = '';
$createdClassCode = '';
$activeClassroom = null;
$activeClassroomId = isset($_GET['classroom']) ? (int)$_GET['classroom'] : null;


try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS class_admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        class_id INT NOT NULL,
        user_id INT NOT NULL,
        added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_class_admin (class_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
} catch (PDOException $e) {
    
}


function isClassOwnerOrAdmin($pdo, $classId, $userId) {
    $stmt = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
    $stmt->execute([$classId]);
    $class = $stmt->fetch();
    if ($class && $class['teacher_id'] == $userId) return true;
    try {
        $adminCheck = $pdo->prepare("SELECT id FROM class_admins WHERE class_id = ? AND user_id = ?");
        $adminCheck->execute([$classId, $userId]);
        return $adminCheck->fetch() !== false;
    } catch (PDOException $e) {
        return false;
    }
}


define('DEFAULT_CLASSROOM_COLOR', '#111827');


$availableColors = [
    '#111827' => 'Tmavě šedá (výchozí)',
    '#1e40af' => 'Modrá',
    '#059669' => 'Zelená',
    '#dc2626' => 'Červená',
    '#7c3aed' => 'Fialová',
    '#ea580c' => 'Oranžová',
    '#0891b2' => 'Tyrkysová',
    '#be185d' => 'Růžová',
    '#4338ca' => 'Indigo',
    '#65a30d' => 'Limetková',
];


function getUserClassroomColor($pdo, $classId, $userId, $isOwner) {
    if ($isOwner) {
        
        $stmt = $pdo->prepare("SELECT theme_color FROM classes WHERE id = ?");
        $stmt->execute([$classId]);
        $result = $stmt->fetch();
        return $result && $result['theme_color'] ? $result['theme_color'] : DEFAULT_CLASSROOM_COLOR;
    } else {
        
        $stmt = $pdo->prepare("SELECT theme_color FROM class_students WHERE class_id = ? AND student_id = ?");
        $stmt->execute([$classId, $userId]);
        $result = $stmt->fetch();
        return $result && $result['theme_color'] ? $result['theme_color'] : DEFAULT_CLASSROOM_COLOR;
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_color'])) {
    $newColor = $_POST['theme_color'] ?? DEFAULT_CLASSROOM_COLOR;
    $colorClassId = (int)($_POST['color_class_id'] ?? 0);
    
    if ($colorClassId > 0 && array_key_exists($newColor, $availableColors)) {
        try {
            
            $ownerCheck = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
            $ownerCheck->execute([$colorClassId]);
            $classOwner = $ownerCheck->fetch();
            
            if ($classOwner && $classOwner['teacher_id'] == $userId) {
                
                $stmt = $pdo->prepare("UPDATE classes SET theme_color = ? WHERE id = ?");
                $stmt->execute([$newColor, $colorClassId]);
            } else {
                
                $stmt = $pdo->prepare("UPDATE class_students SET theme_color = ? WHERE class_id = ? AND student_id = ?");
                $stmt->execute([$newColor, $colorClassId, $userId]);
            }
            $successMessage = 'Barva učebny byla změněna.';
        } catch (PDOException $e) {
            $errorMessage = 'Chyba při změně barvy.';
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_class'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek.';
    } else {
        $editClassId = (int)($_POST['edit_class_id'] ?? 0);
        $editClassName = trim($_POST['edit_class_name'] ?? '');
        $editSubject = trim($_POST['edit_subject'] ?? '');
        $editDescription = trim($_POST['edit_description'] ?? '');
        $editMaxStudents = (int)($_POST['edit_max_students'] ?? 30);

        if ($editClassId <= 0 || empty($editClassName) || empty($editSubject)) {
            $errorMessage = 'Název třídy a předmět jsou povinné.';
        } else {
            try {
                if (!isClassOwnerOrAdmin($pdo, $editClassId, $userId)) {
                    $errorMessage = 'Nemáte oprávnění upravovat tuto učebnu.';
                } else {
                    $stmt = $pdo->prepare("UPDATE classes SET class_name = ?, subject = ?, description = ?, max_students = ? WHERE id = ?");
                    $stmt->execute([$editClassName, $editSubject, $editDescription, $editMaxStudents, $editClassId]);
                    $successMessage = 'Učebna byla úspěšně upravena.';
                    logActivity('class_edited', 'Edited class ID: ' . $editClassId);
                }
            } catch (PDOException $e) {
                error_log("Edit class error: " . $e->getMessage());
                $errorMessage = 'Chyba při úpravě učebny.';
            }
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_admin'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek.';
    } else {
        $adminClassId = (int)($_POST['admin_class_id'] ?? 0);
        $adminPairingId = strtoupper(trim($_POST['admin_pairing_id'] ?? ''));

        if ($adminClassId <= 0 || empty($adminPairingId)) {
            $errorMessage = 'Zadejte párovací kód učitele.';
        } else {
            try {
                
                $ownerCheck = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
                $ownerCheck->execute([$adminClassId]);
                $classData = $ownerCheck->fetch();

                if (!$classData || $classData['teacher_id'] != $userId) {
                    $errorMessage = 'Pouze vlastník učebny může přidávat adminy.';
                } else {
                    
                    $userStmt = $pdo->prepare("SELECT id, name, role FROM users WHERE UPPER(pairing_id) = ?");
                    $userStmt->execute([$adminPairingId]);
                    $targetUser = $userStmt->fetch();

                    if (!$targetUser) {
                        $errorMessage = 'Uživatel s tímto párovacím kódem nebyl nalezen.';
                    } elseif ($targetUser['role'] === 'student') {
                        $errorMessage = 'Jako admina lze přidat pouze učitele.';
                    } elseif ($targetUser['id'] == $userId) {
                        $errorMessage = 'Nemůžete přidat sami sebe jako admina.';
                    } else {
                        
                        $dupCheck = $pdo->prepare("SELECT id FROM class_admins WHERE class_id = ? AND user_id = ?");
                        $dupCheck->execute([$adminClassId, $targetUser['id']]);
                        if ($dupCheck->fetch()) {
                            $errorMessage = 'Tento učitel je již adminem učebny.';
                        } else {
                            $insertStmt = $pdo->prepare("INSERT INTO class_admins (class_id, user_id) VALUES (?, ?)");
                            $insertStmt->execute([$adminClassId, $targetUser['id']]);
                            $successMessage = "Učitel <strong>" . htmlspecialchars($targetUser['name']) . "</strong> byl přidán jako admin.";
                            logActivity('class_admin_added', 'Added admin user ' . $targetUser['id'] . ' to class ' . $adminClassId);
                        }
                    }
                }
            } catch (PDOException $e) {
                error_log("Add admin error: " . $e->getMessage());
                $errorMessage = 'Chyba při přidávání admina.';
            }
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_admin'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek.';
    } else {
        $adminClassId = (int)($_POST['admin_class_id'] ?? 0);
        $removeAdminId = (int)($_POST['remove_admin_id'] ?? 0);

        try {
            $ownerCheck = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
            $ownerCheck->execute([$adminClassId]);
            $classData = $ownerCheck->fetch();

            if ($classData && $classData['teacher_id'] == $userId) {
                $pdo->prepare("DELETE FROM class_admins WHERE class_id = ? AND user_id = ?")->execute([$adminClassId, $removeAdminId]);
                $successMessage = 'Admin byl odebrán z učebny.';
                logActivity('class_admin_removed', 'Removed admin user ' . $removeAdminId . ' from class ' . $adminClassId);
            } else {
                $errorMessage = 'Pouze vlastník může odebírat adminy.';
            }
        } catch (PDOException $e) {
            $errorMessage = 'Chyba při odebírání admina.';
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_class'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek.';
    } else {
        $deleteClassId = (int)($_POST['class_id'] ?? 0);
        
        try {
            
            $ownerCheck = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ?");
            $ownerCheck->execute([$deleteClassId, $userId]);
            
            if ($ownerCheck->fetch()) {
                
                $pdo->prepare("DELETE FROM class_assignments WHERE class_id = ?")->execute([$deleteClassId]);
                
                $pdo->prepare("DELETE FROM class_students WHERE class_id = ?")->execute([$deleteClassId]);
                
                $pdo->prepare("DELETE FROM classes WHERE id = ?")->execute([$deleteClassId]);
                
                $successMessage = 'Učebna byla úspěšně smazána.';
                logActivity('class_deleted', 'Deleted class ID: ' . $deleteClassId);
                
                
                header('Location: classes.php');
                exit;
            } else {
                $errorMessage = 'Nemáte oprávnění smazat tuto učebnu.';
            }
        } catch (PDOException $e) {
            error_log("Delete class error: " . $e->getMessage());
            $errorMessage = 'Chyba při mazání učebny.';
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_class']) && $userRole !== 'student') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek.';
    } else {
        $className = trim($_POST['class_name']);
        $subject = trim($_POST['subject']);
        $description = trim($_POST['description'] ?? '');
        $maxStudents = (int)$_POST['max_students'];
        
        if (empty($className) || empty($subject)) {
            $errorMessage = 'Název třídy a předmět jsou povinné.';
        } else {
            try {
                $attempts = 0;
                do {
                    $classCode = 'CLASS-ID' . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
                    $checkStmt = $pdo->prepare("SELECT id FROM classes WHERE class_code = ?");
                    $checkStmt->execute([$classCode]);
                    $attempts++;
                    if ($attempts > 100) throw new Exception("Nepodařilo se vygenerovat unikátní kód");
                } while ($checkStmt->fetch());
                
                $stmt = $pdo->prepare("
                    INSERT INTO classes (class_code, class_name, subject, description, teacher_id, max_students) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $result = $stmt->execute([$classCode, $className, $subject, $description, $userId, $maxStudents]);
                
                if ($result) {
                    $successMessage = "Třída byla úspěšně vytvořena! Kód: <strong>$classCode</strong>";
                    $createdClassCode = $classCode;
                    logActivity('class_created', 'Created class: ' . $className . ' with code: ' . $classCode);
                } else {
                    $errorMessage = 'Nepodařilo se uložit třídu.';
                }
            } catch (PDOException $e) {
                error_log("Create class PDO error: " . $e->getMessage());
                $errorMessage = 'Chyba při vytváření třídy: ' . $e->getMessage();
            }
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['join_class'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $errorMessage = 'Neplatný požadavek.';
    } else {
        $rawClassCode = strtoupper(trim($_POST['class_code']));
        $normalizedClassCode = preg_replace('/\s+/', '', $rawClassCode);

        if (preg_match('/^\d{4}$/', $normalizedClassCode)) {
          $classCode = 'CLASS-ID' . $normalizedClassCode;
        } elseif (preg_match('/^CLASS-ID\d{4}$/', $normalizedClassCode)) {
          $classCode = $normalizedClassCode;
        } else {
          $errorMessage = 'Kód učebny musí být ve formátu CLASS-ID1234.';
        }
        
        try {
          if (!empty($errorMessage)) {
            throw new Exception($errorMessage);
          }

            $stmt = $pdo->prepare("SELECT id, class_name, max_students, teacher_id FROM classes WHERE class_code = ?");
            $stmt->execute([$classCode]);
            $class = $stmt->fetch();
            
            if (!$class) {
                $errorMessage = 'Třída s tímto kódem nebyla nalezena.';
            } elseif ($class['teacher_id'] == $userId) {
                $errorMessage = 'Nemůžete se přidat do vlastní třídy.';
            } else {
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
                $countStmt->execute([$class['id']]);
                $currentCount = $countStmt->fetchColumn();
                
                if ($currentCount >= $class['max_students']) {
                    $errorMessage = 'Třída je plně obsazená.';
                } else {
                    $checkStmt = $pdo->prepare("SELECT id FROM class_students WHERE class_id = ? AND student_id = ?");
                    $checkStmt->execute([$class['id'], $userId]);
                    
                    if ($checkStmt->fetch()) {
                        $errorMessage = 'Již jste v této třídě.';
                    } else {
                        $insertStmt = $pdo->prepare("INSERT INTO class_students (class_id, student_id) VALUES (?, ?)");
                        $insertStmt->execute([$class['id'], $userId]);
                        $successMessage = "Úspěšně jste se zapsali do třídy: <strong>{$class['class_name']}</strong>";
                        logActivity('class_joined', 'Joined class: ' . $class['class_name']);
                    }
                }
            }
        } catch (PDOException $e) {
            $errorMessage = 'Chyba při zápisu do třídy.';
        } catch (Exception $e) {
          $errorMessage = $e->getMessage();
        }
    }
}


try {
    if ($userRole === 'student') {
        $classesStmt = $pdo->prepare("
            SELECT c.*, u.name as teacher_name, 'enrolled' as class_relation,
                   (SELECT COUNT(*) FROM class_students cs WHERE cs.class_id = c.id) as student_count,
                   COALESCE(cst.theme_color, '#111827') as user_theme_color
            FROM classes c
            JOIN class_students cst ON c.id = cst.class_id AND cst.student_id = ?
            JOIN users u ON c.teacher_id = u.id
            ORDER BY c.created_at DESC
        ");
        $classesStmt->execute([$userId]);
    } else {
        $classesStmt = $pdo->prepare("
            SELECT c.*, u.name as teacher_name, 'owned' as class_relation,
                   (SELECT COUNT(*) FROM class_students cs WHERE cs.class_id = c.id) as student_count,
                   COALESCE(c.theme_color, '#111827') as user_theme_color
            FROM classes c
            JOIN users u ON c.teacher_id = u.id
            WHERE c.teacher_id = ?
            UNION
            SELECT c.*, u.name as teacher_name, 'admin' as class_relation,
                   (SELECT COUNT(*) FROM class_students cs WHERE cs.class_id = c.id) as student_count,
                   COALESCE(c.theme_color, '#111827') as user_theme_color
            FROM classes c
            JOIN users u ON c.teacher_id = u.id
            JOIN class_admins ca ON c.id = ca.class_id AND ca.user_id = ?
            WHERE c.teacher_id != ?
            UNION
            SELECT c.*, u.name as teacher_name, 'enrolled' as class_relation,
                   (SELECT COUNT(*) FROM class_students cs WHERE cs.class_id = c.id) as student_count,
                   COALESCE(cst.theme_color, '#111827') as user_theme_color
            FROM classes c
            JOIN class_students cst ON c.id = cst.class_id AND cst.student_id = ?
            JOIN users u ON c.teacher_id = u.id
            WHERE c.teacher_id != ?
            ORDER BY created_at DESC
        ");
        $classesStmt->execute([$userId, $userId, $userId, $userId, $userId]);
    }
    $classes = $classesStmt->fetchAll();
} catch (PDOException $e) {
    $classes = [];
    $errorMessage = 'Chyba při načítání tříd.';
}


if ($activeClassroomId) {
    try {
        
        $stmt = $pdo->prepare("
            SELECT c.*, u.name as teacher_name, u.email as teacher_email
            FROM classes c
            JOIN users u ON c.teacher_id = u.id
            WHERE c.id = ?
        ");
        $stmt->execute([$activeClassroomId]);
        $activeClassroom = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($activeClassroom) {
            
            $memberStmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
            $memberStmt->execute([$activeClassroomId]);
            $activeClassroom['member_count'] = $memberStmt->fetchColumn();
            
            
            $activeClassroom['is_owner'] = ($activeClassroom['teacher_id'] == $userId);
            
            
            $activeClassroom['is_admin'] = false;
            try {
                $adminCheckStmt = $pdo->prepare("SELECT id FROM class_admins WHERE class_id = ? AND user_id = ?");
                $adminCheckStmt->execute([$activeClassroomId, $userId]);
                $activeClassroom['is_admin'] = $adminCheckStmt->fetch() !== false;
            } catch (PDOException $e) {}
            
            
            $activeClassroom['can_manage'] = $activeClassroom['is_owner'] || $activeClassroom['is_admin'];
            
            
            $memberCheckStmt = $pdo->prepare("SELECT id FROM class_students WHERE class_id = ? AND student_id = ?");
            $memberCheckStmt->execute([$activeClassroomId, $userId]);
            $activeClassroom['is_member'] = $memberCheckStmt->fetch() !== false || $activeClassroom['is_owner'] || $activeClassroom['is_admin'];
            
            
            $activeClassroom['admins'] = [];
            try {
                $adminsStmt = $pdo->prepare("SELECT ca.id, ca.user_id, u.name, u.pairing_id FROM class_admins ca JOIN users u ON ca.user_id = u.id WHERE ca.class_id = ?");
                $adminsStmt->execute([$activeClassroomId]);
                $activeClassroom['admins'] = $adminsStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {}
        }
    } catch (PDOException $e) {
        $activeClassroom = null;
    }
}

$csrfToken = generateCsrfToken();
logActivity('classes_view', 'User viewed classes page');
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <link rel="icon" type="image/png" href="../../logo.png">
  <title><?php echo $activeClassroom ? htmlspecialchars($activeClassroom['class_name']) . ' - ' : ''; ?>Učebny - PRELAB</title>
  <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
  <link href="../assets/css/nucleo-icons.css" rel="stylesheet" />
  <link href="../assets/css/nucleo-svg.css" rel="stylesheet" />
  <script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet" />
  
  <style>
    :root {
      --classroom-color-1: <?php 
        if ($activeClassroom) {
          echo getUserClassroomColor($pdo, $activeClassroomId, $userId, $activeClassroom['is_owner']);
        } else {
          echo DEFAULT_CLASSROOM_COLOR;
        }
      ?>;
      --classroom-color-2: <?php 
        if ($activeClassroom) {
          echo getUserClassroomColor($pdo, $activeClassroomId, $userId, $activeClassroom['is_owner']);
        } else {
          echo DEFAULT_CLASSROOM_COLOR;
        }
      ?>;
    }
    
    * { font-family: 'Inter', sans-serif; }
    
     
    .classrooms-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
      gap: 24px;
      margin-top: 24px;
    }
    
    .classroom-card {
      --classroom-card-color: #111827;
      background: white;
      border-radius: 20px;
      overflow: hidden;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      transition: all 0.3s ease;
      cursor: pointer;
      position: relative;
    }
    
    .classroom-card:hover {
      transform: translateY(-8px);
      box-shadow: 0 12px 40px rgba(0,0,0,0.15);
    }
    
    .classroom-card-header {
      height: 100px;
      background: var(--classroom-card-color, #111827);
      position: relative;
      display: flex;
      align-items: flex-end;
      padding: 20px;
    }
    
    .classroom-card-badge {
      position: absolute;
      top: 16px;
      right: 16px;
      padding: 6px 12px;
      background: rgba(255,255,255,0.25);
      backdrop-filter: blur(10px);
      border-radius: 20px;
      font-size: 11px;
      font-weight: 600;
      color: white;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .classroom-card-body {
      padding: 24px;
    }
    
    .classroom-card-name {
      font-size: 20px;
      font-weight: 700;
      color: #1a1a1a;
      margin-bottom: 8px;
    }
    
    .classroom-card-subject {
      font-size: 14px;
      color: #666;
      margin-bottom: 16px;
    }
    
    .classroom-card-stats {
      display: flex;
      gap: 20px;
    }
    
    .classroom-card-stat {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 13px;
      color: #888;
    }
    
    .classroom-card-stat .material-symbols-rounded {
      font-size: 18px;
    }
    
     
    .classroom-detail {
      animation: fadeInUp 0.4s ease;
    }
    
    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .classroom-detail-header {
      background: var(--classroom-color-1);
      border-radius: 24px;
      padding: 40px 170px 40px 40px;  
      color: white;
      margin-bottom: 32px;
      position: relative;
      overflow: hidden;
    }
    
    .classroom-detail-header::before {
      content: '';
      position: absolute;
      top: -50%;
      right: -20%;
      width: 60%;
      height: 200%;
      background: rgba(255,255,255,0.05);
      border-radius: 50%;
    }
    
     
    .header-actions-group {
      position: absolute;
      top: 16px;
      right: 16px;
      display: flex;
      flex-direction: column;
      gap: 8px;
      z-index: 2;
    }
    
    .color-picker-btn {
      background: rgba(255,255,255,0.2);
      border: none;
      border-radius: 12px;
      padding: 10px 16px;
      color: white;
      font-size: 13px;
      font-weight: 500;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
      white-space: nowrap;
    }
    
    .color-picker-btn:hover {
      background: rgba(255,255,255,0.3);
    }
    
     
    .info-actions-group {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .info-actions-group .btn-classroom {
      padding: 8px 12px;
      font-size: 13px;
      border-radius: 10px;
    }
    .btn-classroom-danger {
      background: #ef4444;
      color: white;
    }
    .btn-classroom-danger:hover {
      background: #dc2626;
    }
    
    .color-grid {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 12px;
      margin-top: 20px;
    }
    
    .color-option {
      width: 50px;
      height: 50px;
      border-radius: 12px;
      cursor: pointer;
      border: 3px solid transparent;
      transition: all 0.2s;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    
    .color-option:hover {
      transform: scale(1.1);
    }
    
    .color-option.selected {
      border-color: #333;
    }
    
    .color-option .material-symbols-rounded {
      color: white;
      font-size: 24px;
    }
    
     
    .progress-circle-container {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 16px;
    }
    
    .progress-circle {
      position: relative;
      width: 120px;
      height: 120px;
    }
    
    .progress-circle svg {
      transform: rotate(-90deg);
    }
    
    .progress-circle-bg {
      fill: none;
      stroke: #e5e7eb;
      stroke-width: 10;
    }
    
    .progress-circle-fill {
      fill: none;
      stroke: var(--classroom-color-1);
      stroke-width: 10;
      stroke-linecap: round;
      transition: stroke-dashoffset 0.5s ease;
    }
    
    .progress-circle-text {
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      text-align: center;
    }
    
    .progress-percent {
      font-size: 28px;
      font-weight: 700;
      color: #1a1a1a;
    }
    
    .progress-label {
      font-size: 12px;
      color: #666;
    }
    
    .progress-stats {
      display: flex;
      gap: 24px;
      text-align: center;
    }
    
    .progress-stat-value {
      font-size: 24px;
      font-weight: 700;
      color: #1a1a1a;
    }
    
    .progress-stat-label {
      font-size: 12px;
      color: #666;
    }
    
    .classroom-back-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 36px;
      height: 36px;
      color: rgba(255,255,255,0.8);
      font-size: 14px;
      font-weight: 500;
      margin-bottom: 20px;
      text-decoration: none;
      transition: all 0.2s;
      border-radius: 50%;
    }
    
    .classroom-back-btn:hover {
      color: white;
    }
    
    .classroom-detail-title {
      font-size: 36px;
      font-weight: 800;
      margin-bottom: 8px;
      position: relative;
      color: white;
    }
    
    .classroom-detail-subtitle {
      font-size: 18px;
      opacity: 0.9;
      margin-bottom: 24px;
      color: white;
    }
    
    .classroom-detail-meta {
      display: flex;
      flex-wrap: wrap;
      gap: 24px;
    }
    
    .classroom-meta-item {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 14px;
      opacity: 0.9;
    }
    
     
    .classroom-content-grid {
      display: grid;
      grid-template-columns: 2fr 1fr;
      gap: 24px;
      min-width: 0;
    }

    .classroom-column {
      display: flex;
      flex-direction: column;
      gap: 24px;
      min-width: 0;
    }

    .classroom-actions {
      display: flex;
      gap: 8px;
      align-items: center;
      flex-wrap: wrap;
      justify-content: flex-end;
    }
    
    @media (max-width: 1450px) {
      .classroom-content-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 992px) {
      .classroom-detail-header {
        padding: 20px 18px 24px;
      }
      .header-actions-group {
        position: static;
        flex-direction: row;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 16px;
      }
      .color-picker-btn {
        padding: 8px 12px;
        font-size: 12px;
      }

      .classroom-box-header {
        padding: 18px;
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
      }

      .classroom-box-body {
        padding: 18px;
      }

      .classroom-actions {
        width: 100%;
        justify-content: flex-start;
      }
    }

    @media (max-width: 768px) {
      .classroom-content-grid {
        gap: 16px;
      }

      .classroom-column {
        gap: 16px;
      }

      .classroom-detail-meta {
        gap: 12px;
      }

      .classroom-meta-item {
        font-size: 12px;
      }

      .classroom-actions .btn-classroom {
        width: 100%;
        justify-content: center;
      }
    }

    .member-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    .member-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 10px 12px;
    }

    .member-item-left {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }

    .member-avatar {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 12px;
      font-weight: 700;
      color: #0f172a;
      background: #dbeafe;
      flex-shrink: 0;
    }

    .member-name {
      font-size: 14px;
      font-weight: 600;
      color: #1e293b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .member-remove-btn {
      border: none;
      border-radius: 8px;
      background: #fee2e2;
      color: #b91c1c;
      font-size: 12px;
      font-weight: 600;
      padding: 7px 10px;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 4px;
      flex-shrink: 0;
    }

    .member-remove-btn:hover {
      background: #fecaca;
    }

    .member-modal-note {
      font-size: 12px;
      color: #64748b;
      margin-bottom: 12px;
    }
    
     
    .classroom-box {
      background: white;
      border-radius: 20px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      overflow: hidden;
      overflow: hidden;
    }
    
    .classroom-box-header {
      padding: 24px;
      border-bottom: 1px solid #f0f0f0;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    
    .classroom-box-title {
      font-size: 18px;
      font-weight: 700;
      color: #1a1a1a;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .classroom-box-title .material-symbols-rounded {
      color: var(--classroom-color-1);
    }
    
    .classroom-box-body {
      padding: 24px;
      overflow: hidden;
      min-width: 0;
    }
    
     
    .material-item {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 14px 16px;
      background: #f8f9fa;
      border-radius: 12px;
      transition: all 0.2s;
      cursor: pointer;
      text-decoration: none;
      color: inherit;
      margin-bottom: 10px;
      overflow: hidden;
      min-width: 0;
    }
    .material-item:last-child { margin-bottom: 0; }
    .material-item:hover {
      background: #eef2ff;
      transform: translateX(4px);
    }
    .material-item-icon {
      width: 40px; height: 40px; border-radius: 10px;
      display: flex; align-items: center; justify-content: center;
      background: linear-gradient(135deg, var(--classroom-color-1), var(--classroom-color-2));
      flex-shrink: 0;
    }
    .material-item-icon .material-symbols-rounded { color: #fff; font-size: 20px; }
    .material-item-content { flex: 1; min-width: 0; }
    .material-item-title {
      font-weight: 600; font-size: 14px; color: #1a1a2e;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .material-item-url {
      font-size: 12px; color: #888; margin-top: 2px;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
      max-width: 100%;
    }
    .material-item-delete {
      background: none; border: none; cursor: pointer;
      color: #ccc; padding: 4px; border-radius: 6px; transition: all 0.2s;
      display: flex; align-items: center; justify-content: center;
    }
    .material-item-delete:hover { color: #ef4444; background: #fef2f2; }
    .material-icon-btn {
      width: 40px; height: 40px; border-radius: 10px;
      border: 2px solid #e5e7eb; background: #fff;
      cursor: pointer; display: flex; align-items: center; justify-content: center;
      transition: all 0.2s; color: #666;
    }
    .material-icon-btn:hover { border-color: #6366f1; color: #6366f1; }
    .material-icon-btn.selected { border-color: #6366f1; background: #eef2ff; color: #6366f1; }

     
    .task-list {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }
    
    .task-item {
      display: flex;
      align-items: center;
      gap: 16px;
      padding: 20px;
      background: #f8f9fa;
      border-radius: 16px;
      transition: all 0.2s;
      cursor: pointer;
      position: relative;
    }
    
    .task-item:hover {
      background: #f0f1f3;
      transform: translateX(4px);
    }
    
    .task-item.completed {
      background: linear-gradient(135deg, rgba(67, 233, 123, 0.1), rgba(56, 249, 215, 0.1));
    }
    
    .task-item-icon {
      width: 50px;
      height: 50px;
      border-radius: 14px;
      background: var(--classroom-color-1);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 24px;
      flex-shrink: 0;
    }
    
    .task-item-content {
      flex: 1;
      min-width: 0;
    }
    
    .task-item-name {
      font-size: 16px;
      font-weight: 600;
      color: #1a1a1a;
      margin-bottom: 4px;
    }
    
    .task-item-desc {
      font-size: 13px;
      color: #666;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .task-item-meta {
      display: flex;
      gap: 16px;
      margin-top: 8px;
    }
    
    .task-item-badge {
      font-size: 11px;
      padding: 4px 10px;
      border-radius: 20px;
      font-weight: 600;
    }
    
    .task-item-badge.easy { background: #d4edda; color: #155724; }
    .task-item-badge.medium { background: #fff3cd; color: #856404; }
    .task-item-badge.hard { background: #f8d7da; color: #721c24; }
    
    .task-item-status {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 14px;
      font-weight: 600;
    }
    
    .task-item-status.completed {
      color: #28a745;
    }
    
    .task-item-status.pending {
      color: #666;
    }
    
    .task-item-score {
      font-size: 20px;
      font-weight: 700;
      color: var(--classroom-color-1);
    }
    
     
    .leaderboard-list {
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    
    .leaderboard-item {
      display: flex;
      align-items: center;
      gap: 16px;
      padding: 16px;
      background: #f8f9fa;
      border-radius: 14px;
      transition: all 0.2s;
    }
    
    .leaderboard-item:nth-child(1) {
      background: linear-gradient(135deg, #ffd700, #ffed4e);
    }
    
    .leaderboard-item:nth-child(2) {
      background: linear-gradient(135deg, #c0c0c0, #e8e8e8);
    }
    
    .leaderboard-item:nth-child(3) {
      background: linear-gradient(135deg, #cd7f32, #daa06d);
    }
    
    .leaderboard-item.current-user {
      border: 2px solid var(--classroom-color-1);
    }
    
    .leaderboard-rank {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: rgba(0,0,0,0.1);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 14px;
      font-weight: 700;
      color: #333;
    }
    
    .leaderboard-item:nth-child(1) .leaderboard-rank,
    .leaderboard-item:nth-child(2) .leaderboard-rank,
    .leaderboard-item:nth-child(3) .leaderboard-rank {
      background: rgba(255,255,255,0.4);
    }
    
    .leaderboard-user {
      flex: 1;
    }
    
    .leaderboard-user-name {
      font-size: 15px;
      font-weight: 600;
      color: #1a1a1a;
    }
    
    .leaderboard-user-tasks {
      font-size: 12px;
      color: #666;
    }
    
    .leaderboard-score {
      font-size: 18px;
      font-weight: 700;
      color: #1a1a1a;
    }
    
     
    .empty-state {
      text-align: center;
      padding: 60px 20px;
      color: #999;
    }
    
    .empty-state .material-symbols-rounded {
      font-size: 64px;
      margin-bottom: 16px;
      opacity: 0.5;
    }
    
    .empty-state p {
      font-size: 15px;
      margin-bottom: 20px;
    }
    
     
    .btn-classroom {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 12px 24px;
      border-radius: 12px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      border: none;
      text-decoration: none;
    }
    
    .btn-classroom-primary {
      background: var(--classroom-color-1);
      color: white;
    }
    
    .btn-classroom-primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(17, 24, 39, 0.4);
      color: white;
      filter: brightness(1.1);
    }
    
    .btn-classroom-secondary {
      background: #f1f5f9;
      color: #334155;
      border: 1px solid #e2e8f0;
    }

    .btn-classroom-secondary:hover {
      background: #e2e8f0;
      color: #1e293b;
    }

    .btn-classroom-outline {
      background: transparent;
      color: #333;
      border: 2px solid #e0e0e0;
    }
    
    .btn-classroom-outline:hover {
      border-color: var(--classroom-color-1);
      color: var(--classroom-color-1);
    }

     
    .grades-outer {
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    .grades-wrap {
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      overflow: hidden;
    }

    .grades-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
      table-layout: fixed;
    }

    .grades-table th {
      background: #f8fafc;
      color: #475569;
      font-weight: 600;
      padding: 10px 14px;
      text-align: left;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
      max-width: 140px;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .grades-table .task-col-header {
      text-align: center;
      min-width: 130px;
      max-width: 180px;
    }

    .grades-task-head {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 4px;
      line-height: 1.15;
      text-align: center;
    }

    .grades-task-head-name {
      max-width: 100%;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      font-weight: 700;
      color: #334155;
    }

    .grades-task-head-sub {
      font-size: 10px;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #94a3b8;
    }

    .grades-table td {
      padding: 9px 14px;
      border-bottom: 1px solid #f1f5f9;
      color: #334155;
    }

    .grades-table .grades-cell,
    .grades-table td.grades-cell {
      text-align: center;
      vertical-align: middle;
    }

    .grades-table tr:last-child td {
      border-bottom: none;
    }

    .grades-table tr:hover td {
      background: #f8fafc;
    }

    .grades-cell {
      text-align: center;
    }

    .grades-score {
      display: inline-flex;
      flex-direction: column;
      align-items: center;
      gap: 2px;
    }

    .grades-score-val {
      font-weight: 600;
      color: #1e293b;
    }

    .grades-score-time {
      font-size: 11px;
      color: #94a3b8;
    }

    .grades-empty-cell {
      color: #cbd5e1;
      text-align: center;
    }

    .grades-avg-row td {
      background: #f8fafc;
      font-weight: 600;
      border-top: 2px solid #e2e8f0;
      color: #475569;
    }

     
    .info-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 16px;
    }
    
    .info-item {
      padding: 16px;
      background: #f8f9fa;
      border-radius: 12px;
    }
    
    .info-item-label {
      font-size: 12px;
      color: #888;
      margin-bottom: 4px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .info-item-value {
      font-size: 15px;
      font-weight: 600;
      color: #1a1a1a;
    }
    
     
    .class-modal {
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
      animation: fadeIn 0.2s ease;
    }
    
    .class-modal.active { display: flex; }
    
    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    
    .modal-content {
      background: white;
      padding: 40px;
      border-radius: 20px;
      max-width: 500px;
      width: 90%;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
      animation: slideUp 0.3s ease;
      position: relative;
      max-height: 90vh;
      overflow-y: auto;
    }
    
    @keyframes slideUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .modal-close {
      position: absolute;
      top: 20px;
      right: 20px;
      background: transparent;
      border: none;
      font-size: 24px;
      color: #999;
      cursor: pointer;
      transition: all 0.2s;
    }
    
    .modal-close:hover { color: #333; transform: rotate(90deg); }
    
    .modal-header-custom {
      text-align: center;
      margin-bottom: 30px;
    }
    
    .modal-header-custom h2 {
      font-size: 28px;
      font-weight: 700;
      color: #1a1a1a;
      margin-bottom: 8px;
    }
    
    .modal-input-group { margin-bottom: 20px; }
    
    .modal-label {
      display: block;
      font-size: 14px;
      font-weight: 600;
      color: #333;
      margin-bottom: 8px;
    }
    
    .modal-input, .modal-textarea, .modal-select {
      width: 100%;
      padding: 14px 16px;
      border: 2px solid #e0e0e0;
      border-radius: 12px;
      font-size: 15px;
      font-family: 'Inter', sans-serif;
      transition: all 0.2s;
      background: #fafafa;
    }
    
    .modal-input:focus, .modal-textarea:focus, .modal-select:focus {
      outline: none;
      border-color: #333;
      background: white;
    }
    
    .modal-textarea { min-height: 100px; resize: vertical; }
    
    .modal-btn {
      width: 100%;
      padding: 16px 24px;
      border: none;
      border-radius: 12px;
      font-size: 15px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
      margin-top: 10px;
    }
    
    .modal-btn-submit {
      background: #1a1a1a;
      color: white;
    }
    
    .modal-btn-submit:hover {
      background: #000;
      transform: translateY(-2px);
    }
    
    .modal-btn-cancel {
      background: #f5f5f5;
      color: #666;
    }
    
    .modal-btn-cancel:hover { background: #e8e8e8; }
    
     
    .assign-task-modal .modal-content {
      max-width: 700px;
    }
    
    .available-tasks-list {
      max-height: 400px;
      overflow-y: auto;
    }
    
    .available-task-item {
      display: flex;
      align-items: center;
      gap: 16px;
      padding: 16px;
      border: 2px solid #e0e0e0;
      border-radius: 12px;
      margin-bottom: 12px;
      cursor: pointer;
      transition: all 0.2s;
    }
    
    .available-task-item:hover {
      border-color: var(--classroom-color-1);
    }
    
    .available-task-item.assigned {
      background: #f0fff4;
      border-color: #28a745;
    }
    
    .available-task-item input[type="checkbox"] {
      width: 20px;
      height: 20px;
      accent-color: var(--classroom-color-1);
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
  </style>
</head>
<body class="g-sidenav-show bg-gray-100">
  <?php $currentPage = 'classes'; include __DIR__ . '/../includes/sidebar.php'; ?>
  
  <main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">
    <div class="container-fluid py-4">
      <?php if (!$activeClassroom): ?>
      <div class="row mb-4">
        <div class="col-12">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h4 class="font-weight-bolder mb-0">Moje učebny</h4>
              <p class="text-sm mb-0 text-secondary">Správa učeben a tříd</p>
            </div>
            <div class="d-flex gap-2">
              <?php if ($userRole !== 'student'): ?>
              <button class="btn-create-class" onclick="showClassModal()">
                <span class="material-symbols-rounded" style="font-size:18px;">add</span>
                Vytvořit učebnu
              </button>
              <?php endif; ?>
              <button class="btn-create-class" style="background:#059669;" onclick="showJoinModal()">
                <span class="material-symbols-rounded" style="font-size:18px;">login</span>
                Zapsat se kódem
              </button>
            </div>
          </div>
        </div>
      </div>
      <?php endif; ?>
      <?php if ($errorMessage): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php echo $errorMessage; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
      <?php endif; ?>
      
      <?php if ($successMessage): ?>
      <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?php echo $successMessage; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
      <?php endif; ?>
      
      <?php if ($activeClassroom): ?>
       
      <div class="classroom-detail">
         
        <div class="classroom-detail-header">
          <div class="header-actions-group">
            <button class="color-picker-btn" onclick="showColorModal()">
              <span class="material-symbols-rounded">palette</span>
              Změnit barvu
            </button>
            <?php if ($activeClassroom['is_owner']): ?>
            <button class="color-picker-btn" onclick="showAdminModal()">
              <span class="material-symbols-rounded">admin_panel_settings</span>
              Admini
            </button>
            <?php endif; ?>
          </div>
          <a href="javascript:void(0)" onclick="history.back(); return false;" class="classroom-back-btn" title="Zpět na seznam učeben">
            <span class="material-symbols-rounded">arrow_back</span>
          </a>
          <h1 class="classroom-detail-title"><?php echo htmlspecialchars($activeClassroom['class_name']); ?></h1>
          <p class="classroom-detail-subtitle"><?php echo htmlspecialchars($activeClassroom['subject']); ?></p>
          <div class="classroom-detail-meta">
            <div class="classroom-meta-item">
              <span class="material-symbols-rounded">person</span>
              <?php echo htmlspecialchars($activeClassroom['teacher_name']); ?>
            </div>
            <div class="classroom-meta-item">
              <span class="material-symbols-rounded">group</span>
              <span id="classroomMemberCountMeta"><?php echo $activeClassroom['member_count']; ?></span> členů
            </div>
            <div class="classroom-meta-item">
              <span class="material-symbols-rounded">tag</span>
              <?php echo htmlspecialchars($activeClassroom['class_code']); ?>
            </div>
          </div>
        </div>
        
         
          <div class="classroom-content-grid">
           
          <div class="classroom-column">
            <div class="classroom-box">
              <div class="classroom-box-header">
                <h3 class="classroom-box-title">
                  <span class="material-symbols-rounded">assignment</span>
                  Úlohy k dokončení
                </h3>
                <div class="classroom-actions">
                  <button class="btn-classroom btn-classroom-secondary" onclick="showMembersModal()" id="btnMembers">
                    <span class="material-symbols-rounded">group</span>
                    Žáci
                  </button>
                  <?php if ($activeClassroom['can_manage']): ?>
                  <button class="btn-classroom btn-classroom-secondary" onclick="toggleGradesTable()" id="btnGrades">
                    <span class="material-symbols-rounded">grade</span>
                    Hodnocení
                  </button>
                  <button class="btn-classroom btn-classroom-primary" onclick="showAssignTaskModal()">
                    <span class="material-symbols-rounded">add</span>
                    Přiřadit úlohu
                  </button>
                  <?php endif; ?>
                </div>
              </div>
              <div class="classroom-box-body">
                <div class="task-list" id="taskList">
                  <div class="empty-state" id="tasksEmpty">
                    <span class="material-symbols-rounded">hourglass_empty</span>
                    <p>Načítám úlohy...</p>
                  </div>
                </div>
                 
                <div id="gradesTable" style="display:none;margin-top:16px;overflow-x:auto;"></div>
              </div>
            </div>
            
             
            <div class="classroom-box">
              <div class="classroom-box-header">
                <h3 class="classroom-box-title">
                  <span class="material-symbols-rounded">check_circle</span>
                  Můj postup
                </h3>
              </div>
              <div class="classroom-box-body">
                <div class="progress-circle-container" id="progressContainer">
                  <div class="progress-circle">
                    <svg width="120" height="120" viewBox="0 0 120 120">
                      <circle class="progress-circle-bg" cx="60" cy="60" r="50"></circle>
                      <circle class="progress-circle-fill" cx="60" cy="60" r="50" 
                              stroke-dasharray="314" stroke-dashoffset="314" id="progressCircle"></circle>
                    </svg>
                    <div class="progress-circle-text">
                      <div class="progress-percent" id="progressPercent">0%</div>
                      <div class="progress-label">dokončeno</div>
                    </div>
                  </div>
                  <div class="progress-stats">
                    <div>
                      <div class="progress-stat-value" id="completedCount">0</div>
                      <div class="progress-stat-label">Hotovo</div>
                    </div>
                    <div>
                      <div class="progress-stat-value" id="remainingCount">0</div>
                      <div class="progress-stat-label">Zbývá</div>
                    </div>
                    <div>
                      <div class="progress-stat-value" id="totalScore">0</div>
                      <div class="progress-stat-label">Bodů</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
           
          <div class="classroom-column">
             
            <div class="classroom-box">
              <div class="classroom-box-header">
                <h3 class="classroom-box-title">
                  <span class="material-symbols-rounded">info</span>
                  O učebně
                </h3>
                <?php if ($activeClassroom['can_manage']): ?>
                <div class="info-actions-group">
                  <button class="btn-classroom btn-classroom-secondary" onclick="showEditClassModal()" title="Upravit">
                    <span class="material-symbols-rounded">edit</span>
                  </button>
                  <?php if ($activeClassroom['is_owner']): ?>
                  <button class="btn-classroom btn-classroom-danger" onclick="confirmDeleteClass()" title="Smazat učebnu">
                    <span class="material-symbols-rounded">delete</span>
                  </button>
                  <?php endif; ?>
                </div>
                <?php endif; ?>
              </div>
              <div class="classroom-box-body">
                <?php if (!empty($activeClassroom['description'])): ?>
                <p style="color: #666; margin-bottom: 20px;"><?php echo nl2br(htmlspecialchars($activeClassroom['description'])); ?></p>
                <?php endif; ?>
                <div class="info-grid">
                  <div class="info-item">
                    <div class="info-item-label">Učitel</div>
                    <div class="info-item-value"><?php echo htmlspecialchars($activeClassroom['teacher_name']); ?></div>
                  </div>
                  <div class="info-item">
                    <div class="info-item-label">Předmět</div>
                    <div class="info-item-value"><?php echo htmlspecialchars($activeClassroom['subject']); ?></div>
                  </div>
                  <div class="info-item">
                    <div class="info-item-label">Členů</div>
                    <div class="info-item-value"><span id="classroomMemberCountInfo"><?php echo $activeClassroom['member_count']; ?></span> / <?php echo $activeClassroom['max_students']; ?></div>
                  </div>
                  <div class="info-item">
                    <div class="info-item-label">Kód</div>
                    <div class="info-item-value"><?php echo htmlspecialchars($activeClassroom['class_code']); ?></div>
                  </div>
                </div>
              </div>
            </div>
            
             
            <div class="classroom-box">
              <div class="classroom-box-header">
                <h3 class="classroom-box-title">
                  <span class="material-symbols-rounded">emoji_events</span>
                  Třídní liga
                </h3>
              </div>
              <div class="classroom-box-body">
                <div class="leaderboard-list" id="leaderboardList">
                  <div class="empty-state">
                    <span class="material-symbols-rounded">hourglass_empty</span>
                    <p>Načítám žebříček...</p>
                  </div>
                </div>
              </div>
            </div>
            
             
            <div class="classroom-box">
              <div class="classroom-box-header">
                <h3 class="classroom-box-title">
                  <span class="material-symbols-rounded">folder_open</span>
                  Sdílené materiály
                </h3>
                <?php if ($activeClassroom['can_manage']): ?>
                <button class="btn-classroom btn-classroom-primary" onclick="showAddMaterialModal()" style="font-size: 13px; padding: 6px 14px;">
                  <span class="material-symbols-rounded" style="font-size: 18px;">add</span>
                  Přidat
                </button>
                <?php endif; ?>
              </div>
              <div class="classroom-box-body">
                <div id="materialsList">
                  <div class="empty-state" style="padding: 30px;">
                    <span class="material-symbols-rounded">hourglass_empty</span>
                    <p>Načítám materiály...</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      
      <?php else: ?>
       
      
      <?php if (empty($classes)): ?>
      <div class="classroom-box">
        <div class="empty-state">
          <span class="material-symbols-rounded">school</span>
          <p>Zatím nejste v žádné učebně.<br>Přidejte se pomocí kódu nebo vytvořte vlastní.</p>
          <button class="btn-classroom btn-classroom-primary" onclick="showJoinModal()">
            <span class="material-symbols-rounded">login</span>
            Přidat se do učebny
          </button>
        </div>
      </div>
      <?php else: ?>
      <div class="classrooms-grid">
        <?php foreach ($classes as $class): 
          $cardColor = $class['user_theme_color'] ?? '#111827';
        ?>
        <div class="classroom-card" style="--classroom-card-color: <?php echo htmlspecialchars($cardColor); ?>" onclick="window.location.href='classes.php?classroom=<?php echo $class['id']; ?>'">
          <div class="classroom-card-header">
            <span class="classroom-card-badge">
              <?php echo $class['class_relation'] === 'owned' ? 'Vaše' : 'Člen'; ?>
            </span>
          </div>
          <div class="classroom-card-body">
            <h3 class="classroom-card-name"><?php echo htmlspecialchars($class['class_name']); ?></h3>
            <p class="classroom-card-subject"><?php echo htmlspecialchars($class['subject']); ?></p>
            <div class="classroom-card-stats">
              <div class="classroom-card-stat">
                <span class="material-symbols-rounded">group</span>
                <?php echo $class['student_count']; ?> členů
              </div>
              <div class="classroom-card-stat">
                <span class="material-symbols-rounded">person</span>
                <?php echo htmlspecialchars($class['teacher_name']); ?>
              </div>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </main>
  
   
  <div class="class-modal" id="classModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideClassModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Vytvořit učebnu</h2>
        <p>Vytvořte novou učebnu pro své studenty</p>
      </div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <div class="modal-input-group">
          <label class="modal-label">Název učebny</label>
          <input type="text" name="class_name" class="modal-input" placeholder="např. Chemie 2.A" required>
        </div>
        <div class="modal-input-group">
          <label class="modal-label">Předmět / Kurz</label>
          <input type="text" name="subject" class="modal-input" placeholder="např. Laboratorní cvičení" required>
        </div>
        <div class="modal-input-group">
          <label class="modal-label">Popis (volitelné)</label>
          <textarea name="description" class="modal-textarea" placeholder="Krátký popis učebny..."></textarea>
        </div>
        <div class="modal-input-group">
          <label class="modal-label">Max. počet studentů</label>
          <input type="number" name="max_students" class="modal-input" value="30" min="1" max="200">
        </div>
        <button type="submit" name="create_class" class="modal-btn modal-btn-submit">
          <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">add</span>
          Vytvořit učebnu
        </button>
        <button type="button" class="modal-btn modal-btn-cancel" onclick="hideClassModal()">Zrušit</button>
      </form>
    </div>
  </div>
  
   
  <div class="class-modal" id="joinModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideJoinModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Přidat se do učebny</h2>
        <p>Zadejte kód učebny od vašeho učitele</p>
      </div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <div class="modal-input-group">
          <label class="modal-label">Kód učebny</label>
          <input type="text" id="joinClassCode" name="class_code" class="modal-input" value="CLASS-ID" placeholder="CLASS-ID1234" maxlength="12" style="text-transform: uppercase;" required>
        </div>
        <button type="submit" name="join_class" class="modal-btn modal-btn-submit">
          <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">login</span>
          Přidat se
        </button>
        <button type="button" class="modal-btn modal-btn-cancel" onclick="hideJoinModal()">Zrušit</button>
      </form>
    </div>
  </div>
  
  <?php if ($activeClassroom && $activeClassroom['can_manage']): ?>
   
  <div class="class-modal assign-task-modal" id="assignTaskModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideAssignTaskModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Přiřadit úlohy</h2>
        <p>Vyberte úlohy, které chcete přiřadit do učebny</p>
      </div>
      <div class="available-tasks-list" id="availableTasksList">
        <div class="empty-state">
          <span class="material-symbols-rounded">hourglass_empty</span>
          <p>Načítám dostupné úlohy...</p>
        </div>
      </div>
      <button class="modal-btn modal-btn-cancel" onclick="hideAssignTaskModal()" style="margin-top: 20px;">Zavřít</button>
    </div>
  </div>
  <?php endif; ?>
  
  <?php if ($activeClassroom): ?>
   
  <div class="class-modal" id="membersModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideMembersModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Zapsaní žáci</h2>
        <p><?php echo $activeClassroom['can_manage'] ? 'Můžete odebrat žáky z učebny.' : 'Seznam vašich spolužáků v učebně.'; ?></p>
      </div>
      <div class="member-modal-note" id="membersModalCount">Načítám seznam žáků...</div>
      <div class="member-list" id="classroomMembersList">
        <div class="empty-state" style="padding: 28px;">
          <span class="material-symbols-rounded">hourglass_empty</span>
          <p>Načítám žáky...</p>
        </div>
      </div>
      <button type="button" class="modal-btn modal-btn-cancel" onclick="hideMembersModal()" style="margin-top: 16px;">Zavřít</button>
    </div>
  </div>

   
  <div class="class-modal" id="colorModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideColorModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Změnit barvu učebny</h2>
        <p>Vyberte barvu pro banner a kartu učebny</p>
      </div>
      <form method="post">
        <input type="hidden" name="color_class_id" value="<?php echo $activeClassroomId; ?>">
        <div class="color-grid">
          <?php 
          $currentColor = getUserClassroomColor($pdo, $activeClassroomId, $userId, $activeClassroom['is_owner']);
          foreach ($availableColors as $color => $name): 
          ?>
          <div class="color-option <?php echo $color === $currentColor ? 'selected' : ''; ?>" 
               style="background: <?php echo $color; ?>;"
               onclick="selectColor('<?php echo $color; ?>')"
               title="<?php echo $name; ?>">
            <?php if ($color === $currentColor): ?>
            <span class="material-symbols-rounded">check</span>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="theme_color" id="selectedColor" value="<?php echo $currentColor; ?>">
        <button type="submit" name="change_color" class="modal-btn modal-btn-submit" style="margin-top: 24px;">
          <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">palette</span>
          Uložit barvu
        </button>
        <button type="button" class="modal-btn modal-btn-cancel" onclick="hideColorModal()">Zrušit</button>
      </form>
    </div>
  </div>
  
  <?php if ($activeClassroom['can_manage']): ?>
   
  <div class="class-modal" id="addMaterialModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideAddMaterialModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Přidat materiál</h2>
        <p>Sdílejte odkaz na studijní materiál se studenty</p>
      </div>
      <div class="modal-input-group">
        <label class="modal-label">Název materiálu</label>
        <input type="text" id="materialTitle" class="modal-input" placeholder="např. Prezentace — Destilace">
      </div>
      <div class="modal-input-group">
        <label class="modal-label">URL adresa</label>
        <input type="url" id="materialUrl" class="modal-input" placeholder="https://...">
      </div>
      <div class="modal-input-group">
        <label class="modal-label">Ikona (volitelné)</label>
        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 4px;">
          <button type="button" class="material-icon-btn selected" data-icon="link" onclick="selectMaterialIcon(this)"><span class="material-symbols-rounded">link</span></button>
          <button type="button" class="material-icon-btn" data-icon="description" onclick="selectMaterialIcon(this)"><span class="material-symbols-rounded">description</span></button>
          <button type="button" class="material-icon-btn" data-icon="slideshow" onclick="selectMaterialIcon(this)"><span class="material-symbols-rounded">slideshow</span></button>
          <button type="button" class="material-icon-btn" data-icon="video_library" onclick="selectMaterialIcon(this)"><span class="material-symbols-rounded">video_library</span></button>
          <button type="button" class="material-icon-btn" data-icon="quiz" onclick="selectMaterialIcon(this)"><span class="material-symbols-rounded">quiz</span></button>
          <button type="button" class="material-icon-btn" data-icon="science" onclick="selectMaterialIcon(this)"><span class="material-symbols-rounded">science</span></button>
        </div>
      </div>
      <button class="modal-btn modal-btn-submit" onclick="submitMaterial()">
        <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">add</span>
        Přidat materiál
      </button>
      <button type="button" class="modal-btn modal-btn-cancel" onclick="hideAddMaterialModal()">Zrušit</button>
    </div>
  </div>

   
  <div class="class-modal" id="deleteClassModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideDeleteClassModal()">&times;</button>
      <div class="modal-header-custom" style="text-align: center;">
        <span class="material-symbols-rounded" style="font-size: 64px; color: #ef4444; margin-bottom: 16px;">warning</span>
        <h2 style="color: #ef4444;">Smazat učebnu?</h2>
        <p style="color: #666;">Tato akce je nevratná! Budou smazáni všichni studenti a jejich výsledky.</p>
      </div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="class_id" value="<?php echo $activeClassroomId; ?>">
        <p style="text-align: center; margin-bottom: 24px; font-weight: 600;">
          Učebna: <?php echo htmlspecialchars($activeClassroom['class_name']); ?>
        </p>
        <button type="submit" name="delete_class" class="modal-btn" style="background: #ef4444; color: white;">
          <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">delete_forever</span>
          Ano, smazat učebnu
        </button>
        <button type="button" class="modal-btn modal-btn-cancel" onclick="hideDeleteClassModal()">Zrušit</button>
      </form>
    </div>
  </div>
  <?php endif; ?>

   
  <div class="class-modal" id="editClassModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideEditClassModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Upravit učebnu</h2>
        <p>Změňte parametry učebny</p>
      </div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="edit_class_id" value="<?php echo $activeClassroomId; ?>">
        <div class="modal-input-group">
          <label class="modal-label">Název učebny</label>
          <input type="text" name="edit_class_name" class="modal-input" value="<?php echo htmlspecialchars($activeClassroom['class_name']); ?>" required>
        </div>
        <div class="modal-input-group">
          <label class="modal-label">Předmět / Kurz</label>
          <input type="text" name="edit_subject" class="modal-input" value="<?php echo htmlspecialchars($activeClassroom['subject']); ?>" required>
        </div>
        <div class="modal-input-group">
          <label class="modal-label">Popis (volitelné)</label>
          <textarea name="edit_description" class="modal-textarea"><?php echo htmlspecialchars($activeClassroom['description'] ?? ''); ?></textarea>
        </div>
        <div class="modal-input-group">
          <label class="modal-label">Max. počet studentů</label>
          <input type="number" name="edit_max_students" class="modal-input" value="<?php echo (int)$activeClassroom['max_students']; ?>" min="1" max="200">
        </div>
        <button type="submit" name="edit_class" class="modal-btn modal-btn-submit">
          <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">save</span>
          Uložit změny
        </button>
        <button type="button" class="modal-btn modal-btn-cancel" onclick="hideEditClassModal()">Zrušit</button>
      </form>
    </div>
  </div>

  <?php if ($activeClassroom['is_owner']): ?>
   
  <div class="class-modal" id="adminModal">
    <div class="modal-content">
      <button class="modal-close" onclick="hideAdminModal()">&times;</button>
      <div class="modal-header-custom">
        <h2>Správa adminů</h2>
        <p>Přidejte další učitele jako adminy – uvidí hodnocení a mohou spravovat úlohy</p>
      </div>
      
      <form method="post" style="margin-bottom: 20px;">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="admin_class_id" value="<?php echo $activeClassroomId; ?>">
        <div class="modal-input-group">
          <label class="modal-label">Párovací kód učitele</label>
          <input type="text" name="admin_pairing_id" class="modal-input" placeholder="Např. @ABC123" required style="text-transform: uppercase;">
        </div>
        <button type="submit" name="add_admin" class="modal-btn modal-btn-submit">
          <span class="material-symbols-rounded" style="vertical-align: middle; margin-right: 8px;">person_add</span>
          Přidat admina
        </button>
      </form>

      <?php if (!empty($activeClassroom['admins'])): ?>
      <div style="border-top: 1px solid #f0f0f0; padding-top: 16px;">
        <h4 style="font-size: 14px; font-weight: 700; color: #1a1a1a; margin-bottom: 12px;">Aktuální admini</h4>
        <?php foreach ($activeClassroom['admins'] as $admin): ?>
        <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; margin-bottom: 8px;">
          <div style="display: flex; align-items: center; gap: 10px;">
            <div style="width: 34px; height: 34px; border-radius: 50%; background: #7c3aed; display: flex; align-items: center; justify-content: center;">
              <span class="material-symbols-rounded" style="color: white; font-size: 16px;">person</span>
            </div>
            <div>
              <div style="font-weight: 600; font-size: 14px; color: #1e293b;"><?php echo htmlspecialchars($admin['name']); ?></div>
              <div style="font-size: 12px; color: #64748b;"><?php echo htmlspecialchars($admin['pairing_id']); ?></div>
            </div>
          </div>
          <form method="post" style="display: inline;">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="admin_class_id" value="<?php echo $activeClassroomId; ?>">
            <input type="hidden" name="remove_admin_id" value="<?php echo $admin['user_id']; ?>">
            <button type="submit" name="remove_admin" class="member-remove-btn" onclick="return confirm('Opravdu odebrat tohoto admina?')">
              <span class="material-symbols-rounded" style="font-size: 14px;">close</span>
              Odebrat
            </button>
          </form>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div style="text-align: center; padding: 20px; color: #9ca3af; font-size: 13px;">
        <span class="material-symbols-rounded" style="font-size: 32px; display: block; margin-bottom: 8px;">group_off</span>
        Zatím žádní admini
      </div>
      <?php endif; ?>
      
      <button type="button" class="modal-btn modal-btn-cancel" onclick="hideAdminModal()" style="margin-top: 16px;">Zavřít</button>
    </div>
  </div>
  <?php endif; ?>

  <?php endif; ?>
  
  <script src="../assets/js/core/popper.min.js"></script>
  <script src="../assets/js/core/bootstrap.min.js"></script>
  <script src="../assets/js/plugins/perfect-scrollbar.min.js"></script>
  <script src="../assets/js/material-dashboard.min.js?v=3.2.0"></script>
  
  <script>
    const classroomId = <?php echo $activeClassroomId ?: 'null'; ?>;
    const isOwner = <?php echo ($activeClassroom && $activeClassroom['is_owner']) ? 'true' : 'false'; ?>;
    const isAdmin = <?php echo ($activeClassroom && $activeClassroom['is_admin']) ? 'true' : 'false'; ?>;
    const canManage = <?php echo ($activeClassroom && $activeClassroom['can_manage']) ? 'true' : 'false'; ?>;
    const userId = <?php echo $userId; ?>;
    
     
    function showClassModal() { document.getElementById('classModal').classList.add('active'); }
    function hideClassModal() { document.getElementById('classModal').classList.remove('active'); }
    function showJoinModal() {
      document.getElementById('joinModal').classList.add('active');
      const codeInput = document.getElementById('joinClassCode');
      if (codeInput) {
        if (!codeInput.value || !codeInput.value.startsWith('CLASS-ID')) {
          codeInput.value = 'CLASS-ID';
        }
        codeInput.focus();
        const endPos = codeInput.value.length;
        codeInput.setSelectionRange(endPos, endPos);
      }
    }
    function hideJoinModal() { document.getElementById('joinModal').classList.remove('active'); }
    function showMembersModal() {
      document.getElementById('membersModal')?.classList.add('active');
      loadClassroomMembers();
    }
    function hideMembersModal() { document.getElementById('membersModal')?.classList.remove('active'); }
    function showAssignTaskModal() { 
      document.getElementById('assignTaskModal').classList.add('active');
      loadAvailableTasks();
    }
    function hideAssignTaskModal() { document.getElementById('assignTaskModal').classList.remove('active'); }
    function showEditClassModal() { document.getElementById('editClassModal')?.classList.add('active'); }
    function hideEditClassModal() { document.getElementById('editClassModal')?.classList.remove('active'); }
    function showAdminModal() { document.getElementById('adminModal')?.classList.add('active'); }
    function hideAdminModal() { document.getElementById('adminModal')?.classList.remove('active'); }

    const joinClassCodeInput = document.getElementById('joinClassCode');
    if (joinClassCodeInput) {
      joinClassCodeInput.addEventListener('input', () => {
        const raw = (joinClassCodeInput.value || '').toUpperCase().replace(/\s+/g, '');
        let digits = raw;
        if (raw.startsWith('CLASS-ID')) {
          digits = raw.slice(8);
        }
        digits = digits.replace(/\D/g, '').slice(0, 4);
        joinClassCodeInput.value = 'CLASS-ID' + digits;
      });

      joinClassCodeInput.addEventListener('keydown', (e) => {
        const start = joinClassCodeInput.selectionStart || 0;
        if ((e.key === 'Backspace' || e.key === 'Delete') && start <= 8) {
          e.preventDefault();
        }
      });
    }
    
     
    document.querySelectorAll('.class-modal').forEach(modal => {
      modal.addEventListener('click', e => {
        if (e.target !== modal) return;
         
        if (modal.id === 'classModal') return;
        modal.classList.remove('active');
      });
    });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') {
        document.querySelectorAll('.class-modal.active').forEach(m => {
           
          if (m.id === 'classModal') return;
          m.classList.remove('active');
        });
      }
    });
    
     
    if (classroomId) {
      loadClassroomTasks();
      loadLeaderboard();
      loadMaterials();
    }

    function getInitials(name) {
      const parts = (name || '').trim().split(/\s+/).filter(Boolean);
      if (parts.length === 0) return '??';
      if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
      return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    function updateMemberCountUI(memberCount) {
      const metaCount = document.getElementById('classroomMemberCountMeta');
      if (metaCount) metaCount.textContent = memberCount;

      const infoCount = document.getElementById('classroomMemberCountInfo');
      if (infoCount) infoCount.textContent = memberCount;
    }

    async function loadClassroomMembers() {
      const listEl = document.getElementById('classroomMembersList');
      const countEl = document.getElementById('membersModalCount');
      if (!listEl) return;

      listEl.innerHTML = '<div class="empty-state" style="padding:28px;"><span class="material-symbols-rounded">hourglass_empty</span><p>Načítám žáky...</p></div>';
      if (countEl) countEl.textContent = 'Načítám seznam žáků...';

      try {
        const res = await fetch(`../api/classroom.php?action=get_members&classroom_id=${classroomId}`);
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Nepodařilo se načíst žáky');

        const members = data.members || [];
        if (countEl) countEl.textContent = `Počet zapsaných žáků: ${members.length}`;
        updateMemberCountUI(members.length);

        if (members.length === 0) {
          listEl.innerHTML = '<div class="empty-state" style="padding:28px;"><span class="material-symbols-rounded">group_off</span><p>V učebně zatím nejsou zapsaní žádní žáci.</p></div>';
          return;
        }

        listEl.innerHTML = members.map(member => `
          <div class="member-item">
            <div class="member-item-left">
              <div class="member-avatar">${getInitials(member.user_name)}</div>
              <div class="member-name">${escapeHtml(member.user_name)}</div>
            </div>
            ${isOwner ? `
              <button class="member-remove-btn" onclick="removeClassroomMember(${member.user_id}, '${encodeURIComponent(member.user_name)}')">
                <span class="material-symbols-rounded" style="font-size:16px;">person_remove</span>
                Odebrat
              </button>
            ` : ''}
          </div>
        `).join('');
      } catch (e) {
        if (countEl) countEl.textContent = 'Nepodařilo se načíst seznam žáků.';
        listEl.innerHTML = `<div class="empty-state" style="padding:28px;"><span class="material-symbols-rounded">error</span><p>${escapeHtml(e.message)}</p></div>`;
      }
    }

    async function removeClassroomMember(studentId, studentNameEncoded) {
      if (!isOwner) return;
      const studentName = decodeURIComponent(studentNameEncoded || '');
      if (!confirm(`Odebrat žáka „${studentName}“ z učebny?`)) return;

      try {
        const fd = new FormData();
        fd.append('action', 'remove_member');
        fd.append('classroom_id', classroomId);
        fd.append('student_id', String(studentId));

        const res = await fetch('../api/classroom.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Nepodařilo se odebrat žáka');

        updateMemberCountUI(data.member_count ?? 0);
        await loadClassroomMembers();
        await loadLeaderboard();
      } catch (e) {
        alert(e.message || 'Chyba při odebírání žáka');
      }
    }

    function toggleGradesTable() {
      const wrap = document.getElementById('gradesTable');
      const btn = document.getElementById('btnGrades');
      if (wrap.style.display === 'none') {
        wrap.style.display = 'block';
        btn.querySelector('span.material-symbols-rounded').textContent = 'expand_less';
        loadGrades();
      } else {
        wrap.style.display = 'none';
        btn.querySelector('span.material-symbols-rounded').textContent = 'grade';
      }
    }

    async function loadGrades() {
      const wrap = document.getElementById('gradesTable');
      wrap.innerHTML = '<div class="empty-state"><span class="material-symbols-rounded">hourglass_empty</span><p>Načítám hodnocení…</p></div>';
      try {
        const response = await fetch(`../api/classroom.php?action=get_grades&classroom_id=${classroomId}`);
        const data = await response.json();
        if (!data.success) throw new Error(data.error || 'Chyba');

        const tasks = data.tasks;      
        const students = data.students;  
        const scores = data.scores;    

        if (students.length === 0) {
          wrap.innerHTML = '<div class="empty-state"><span class="material-symbols-rounded">group_off</span><p>Žádní studenti v učebně</p></div>';
          return;
        }

         
        let html = '<div class="grades-outer"><div class="grades-wrap"><table class="grades-table"><thead><tr><th style="width:140px">Student</th>';
        tasks.forEach(t => {
          html += `<th class="grades-cell task-col-header" title="${t.name}"><div class="grades-task-head"><span class="grades-task-head-name">${t.name}</span><span class="grades-task-head-sub">Skóre / čas</span></div></th>`;
        });
        if (tasks.length > 1) html += '<th class="grades-cell">Průměr</th>';
        html += '</tr></thead><tbody>';

         
        const taskTotals = {};
        const taskCounts = {};
        const taskTimeTotals = {};
        tasks.forEach(t => { taskTotals[t.task_id] = 0; taskCounts[t.task_id] = 0; taskTimeTotals[t.task_id] = 0; });

        students.forEach(student => {
          const sScores = scores[student.id] || {};
          let rowSum = 0, rowCount = 0;
          html += `<tr><td>${student.name}</td>`;
          tasks.forEach(t => {
            const s = sScores[t.task_id];
            if (s) {
              const mins = Math.floor(s.time_seconds / 60);
              const secs = String(s.time_seconds % 60).padStart(2, '0');
              html += `<td class="grades-cell"><div class="grades-score"><span class="grades-score-val">${s.score} b</span><span class="grades-score-time">${mins}:${secs}</span></div></td>`;
              rowSum += s.score; rowCount++;
              taskTotals[t.task_id] += s.score; taskCounts[t.task_id]++;
              taskTimeTotals[t.task_id] += (s.time_seconds || 0);
            } else {
              html += '<td class="grades-empty-cell">—</td>';
            }
          });
          if (tasks.length > 1) {
            html += rowCount > 0 ? `<td class="grades-cell grades-score-val">${(rowSum / rowCount).toFixed(1)} b</td>` : '<td class="grades-empty-cell">—</td>';
          }
          html += '</tr>';
        });

         
        html += '<tr class="grades-avg-row"><td>Průměr</td>';
        tasks.forEach(t => {
          if (taskCounts[t.task_id] > 0) {
            const avgScore = (taskTotals[t.task_id] / taskCounts[t.task_id]).toFixed(1);
            const avgTimeS = Math.round(taskTimeTotals[t.task_id] / taskCounts[t.task_id]);
            const avgMins = Math.floor(avgTimeS / 60);
            const avgSecs = String(avgTimeS % 60).padStart(2, '0');
            html += `<td class="grades-cell"><div class="grades-score"><span class="grades-score-val">${avgScore} b</span><span class="grades-score-time">${avgMins}:${avgSecs}</span></div></td>`;
          } else {
            html += '<td class="grades-empty-cell">—</td>';
          }
        });
        if (tasks.length > 1) html += '<td></td>';
        html += '</tr></tbody></table></div></div>';

        wrap.innerHTML = html;
      } catch (e) {
        wrap.innerHTML = `<div class="empty-state"><span class="material-symbols-rounded">error</span><p>${e.message}</p></div>`;
      }
    }
    
    async function loadClassroomTasks() {
      const container = document.getElementById('taskList');
      try {
        const response = await fetch(`../api/classroom.php?action=get_tasks&classroom_id=${classroomId}`);
        const data = await response.json();
        
        if (data.success && data.tasks && data.tasks.length > 0) {
          container.innerHTML = data.tasks.map(task => {
            const diffClass = task.default_difficulty <= 2 ? 'easy' : (task.default_difficulty <= 3 ? 'medium' : 'hard');
            const diffText = task.default_difficulty <= 2 ? 'Snadná' : (task.default_difficulty <= 3 ? 'Střední' : 'Těžká');
            const isCompleted = task.user_completed;
            
            return `
              <div class="task-item ${isCompleted ? 'completed' : ''}" onclick="startTask(${task.task_id})">
                <div class="task-item-icon">${task.icon_emoji || '⚗️'}</div>
                <div class="task-item-content">
                  <div class="task-item-name">${escapeHtml(task.task_name)}</div>
                  <div class="task-item-desc">${escapeHtml(task.short_description || task.description || '')}</div>
                  <div class="task-item-meta">
                    <span class="task-item-badge ${diffClass}">${diffText}</span>
                    ${task.due_date ? `<span style="font-size:12px;color:#888;">Termín: ${task.due_date}</span>` : ''}
                  </div>
                </div>
                <div class="task-item-status ${isCompleted ? 'completed' : 'pending'}">
                  ${isCompleted ? `
                    <span class="task-item-score">${task.user_score || 0} b</span>
                    <span class="material-symbols-rounded">check_circle</span>
                  ` : `
                    <span class="material-symbols-rounded">arrow_forward</span>
                  `}
                </div>
              </div>
            `;
          }).join('');
        } else {
          container.innerHTML = `
            <div class="empty-state">
              <span class="material-symbols-rounded">assignment</span>
              <p>Zatím nejsou přiřazeny žádné úlohy</p>
            </div>
          `;
        }
      } catch (error) {
        container.innerHTML = `
          <div class="empty-state">
            <span class="material-symbols-rounded">error</span>
            <p>Chyba při načítání úloh</p>
          </div>
        `;
      }
    }
    
    async function loadLeaderboard() {
      const container = document.getElementById('leaderboardList');
      try {
        const response = await fetch(`../api/classroom.php?action=get_leaderboard&classroom_id=${classroomId}`);
        const data = await response.json();
        
        if (data.success && data.leaderboard && data.leaderboard.length > 0) {
          container.innerHTML = data.leaderboard.map((entry, index) => `
            <div class="leaderboard-item ${entry.is_current_user ? 'current-user' : ''}">
              <div class="leaderboard-rank">${entry.rank}</div>
              <div class="leaderboard-user">
                <div class="leaderboard-user-name">${escapeHtml(entry.user_name)}</div>
                <div class="leaderboard-user-tasks">${entry.completed_tasks} / ${data.total_tasks || '?'} úloh</div>
              </div>
              <div class="leaderboard-score">${entry.total_score} b</div>
            </div>
          `).join('');
        } else {
          container.innerHTML = `
            <div class="empty-state" style="padding:30px;">
              <span class="material-symbols-rounded">leaderboard</span>
              <p>Zatím žádné výsledky</p>
            </div>
          `;
        }
      } catch (error) {
        container.innerHTML = `
          <div class="empty-state" style="padding:30px;">
            <span class="material-symbols-rounded">error</span>
            <p>Chyba při načítání</p>
          </div>
        `;
      }
    }
    
    async function loadAvailableTasks() {
      const container = document.getElementById('availableTasksList');
      try {
        const response = await fetch(`../api/classroom.php?action=get_available_tasks&classroom_id=${classroomId}`);
        const data = await response.json();
        
        if (data.success && data.tasks && data.tasks.length > 0) {
          container.innerHTML = data.tasks.map(task => {
            const dueDateVal = task.due_date ? task.due_date.slice(0, 10) : '';
            const dueDateHtml = task.is_assigned ? `
              <div class="task-due-date-row" onclick="event.stopPropagation()">
                <label style="font-size:12px;color:#64748b;">Termín:</label>
                <input type="date" class="task-due-input" data-task-id="${task.id}" value="${dueDateVal}"
                  onchange="setDeadline(${task.id}, this.value)"
                  style="font-size:12px;padding:2px 6px;border:1px solid #e2e8f0;border-radius:6px;color:#334155;">
                ${dueDateVal ? `<button title="Odstranit termín" onclick="setDeadline(${task.id},'')" style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:14px;line-height:1;">✕</button>` : ''}
              </div>` : '';
            return `
              <div class="available-task-item ${task.is_assigned ? 'assigned' : ''}" onclick="toggleTaskAssignment(${task.id}, ${task.is_assigned})">
                <input type="checkbox" ${task.is_assigned ? 'checked' : ''} onclick="event.stopPropagation(); toggleTaskAssignment(${task.id}, ${task.is_assigned})">
                <div style="flex:1">
                  <div style="font-weight:600;color:#1a1a1a;">${task.icon_emoji || '⚗️'} ${escapeHtml(task.name)}</div>
                  <div style="font-size:13px;color:#666;">${escapeHtml(task.short_description || '')}</div>
                  ${dueDateHtml}
                </div>
                <span style="font-size:12px;color:#888;">${task.is_assigned ? '✓ Přiřazeno' : 'Nepřiřazeno'}</span>
              </div>
            `;
          }).join('');
        } else {
          container.innerHTML = `
            <div class="empty-state">
              <span class="material-symbols-rounded">science</span>
              <p>Nemáte žádné úlohy k přiřazení.<br>Vytvořte je ve Správci úloh.</p>
            </div>
          `;
        }
      } catch (error) {
        container.innerHTML = `
          <div class="empty-state">
            <span class="material-symbols-rounded">error</span>
            <p>Chyba při načítání</p>
          </div>
        `;
      }
    }
    
    async function toggleTaskAssignment(taskId, isCurrentlyAssigned) {
      const action = isCurrentlyAssigned ? 'remove_task' : 'assign_task';
      
      try {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('classroom_id', classroomId);
        formData.append('task_id', taskId);
        
        const response = await fetch('../api/classroom.php', {
          method: 'POST',
          body: formData
        });
        const data = await response.json();
        
        if (data.success) {
          loadAvailableTasks();
          loadClassroomTasks();
          loadProgress();
        } else {
          alert(data.error || 'Chyba při změně přiřazení');
        }
      } catch (error) {
        alert('Chyba při komunikaci se serverem');
      }
    }

    async function setDeadline(taskId, dateValue) {
      try {
        const formData = new FormData();
        formData.append('action', 'assign_task');
        formData.append('classroom_id', classroomId);
        formData.append('task_id', taskId);
        formData.append('due_date', dateValue || '');

        const response = await fetch('../api/classroom.php', { method: 'POST', body: formData });
        const data = await response.json();
        if (data.success) {
          loadAvailableTasks();
          loadClassroomTasks();
        } else {
          alert(data.error || 'Chyba při nastavení termínu');
        }
      } catch (error) {
        alert('Chyba při komunikaci se serverem');
      }
    }
    
     
    let selectedMaterialIcon = 'link';
    
    function showAddMaterialModal() { 
      document.getElementById('addMaterialModal').classList.add('active');
      document.getElementById('materialTitle').value = '';
      document.getElementById('materialUrl').value = '';
      selectedMaterialIcon = 'link';
      document.querySelectorAll('.material-icon-btn').forEach(b => b.classList.remove('selected'));
      document.querySelector('.material-icon-btn[data-icon="link"]').classList.add('selected');
    }
    function hideAddMaterialModal() { 
      document.getElementById('addMaterialModal').classList.remove('active'); 
    }
    
    function selectMaterialIcon(btn) {
      document.querySelectorAll('.material-icon-btn').forEach(b => b.classList.remove('selected'));
      btn.classList.add('selected');
      selectedMaterialIcon = btn.dataset.icon;
    }
    
    async function submitMaterial() {
      const title = document.getElementById('materialTitle').value.trim();
      const url   = document.getElementById('materialUrl').value.trim();
      
      if (!title || !url) { alert('Vyplňte název a URL.'); return; }
      
      try {
        const fd = new FormData();
        fd.append('action', 'add_material');
        fd.append('classroom_id', classroomId);
        fd.append('title', title);
        fd.append('url', url);
        fd.append('icon', selectedMaterialIcon);
        
        const res = await fetch('../api/classroom.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.success) {
          hideAddMaterialModal();
          loadMaterials();
        } else {
          alert(data.error || 'Chyba při přidávání materiálu');
        }
      } catch (e) {
        alert('Chyba při komunikaci se serverem');
      }
    }
    
    async function deleteMaterial(materialId) {
      if (!confirm('Opravdu smazat tento materiál?')) return;
      try {
        const fd = new FormData();
        fd.append('action', 'delete_material');
        fd.append('classroom_id', classroomId);
        fd.append('material_id', materialId);
        
        const res = await fetch('../api/classroom.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.success) {
          loadMaterials();
        } else {
          alert(data.error || 'Chyba při mazání');
        }
      } catch (e) {
        alert('Chyba při komunikaci se serverem');
      }
    }
    
    async function loadMaterials() {
      const container = document.getElementById('materialsList');
      if (!container) return;
      try {
        const res = await fetch(`../api/classroom.php?action=get_materials&classroom_id=${classroomId}`);
        const data = await res.json();
        
        if (data.success && data.materials && data.materials.length > 0) {
          container.innerHTML = data.materials.map(m => `
            <a href="${escapeHtml(m.url)}" target="_blank" rel="noopener" class="material-item">
              <div class="material-item-icon">
                <span class="material-symbols-rounded">${escapeHtml(m.icon || 'link')}</span>
              </div>
              <div class="material-item-content">
                <div class="material-item-title">${escapeHtml(m.title)}</div>
              </div>
              ${isOwner ? `<button class="material-item-delete" onclick="event.preventDefault();event.stopPropagation();deleteMaterial(${m.id})" title="Smazat">
                <span class="material-symbols-rounded" style="font-size:18px;">delete</span>
              </button>` : ''}
            </a>
          `).join('');
        } else {
          container.innerHTML = `
            <div class="empty-state" style="padding:30px;">
              <span class="material-symbols-rounded">folder_off</span>
              <p>Zatím žádné materiály</p>
            </div>
          `;
        }
      } catch (e) {
        container.innerHTML = `
          <div class="empty-state" style="padding:30px;">
            <span class="material-symbols-rounded">error</span>
            <p>Chyba při načítání materiálů</p>
          </div>
        `;
      }
    }
    
    function startTask(taskId) {
       
      window.location.href = `../../lab/workspace.php?task=${taskId}&classroom=${classroomId}`;
    }
    
    function escapeHtml(text) {
      if (!text) return '';
      const div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML;
    }
    
     
    function showColorModal() { 
      document.getElementById('colorModal')?.classList.add('active'); 
    }
    function hideColorModal() { 
      document.getElementById('colorModal')?.classList.remove('active'); 
    }
    
     
    function confirmDeleteClass() {
      document.getElementById('deleteClassModal')?.classList.add('active');
    }
    function hideDeleteClassModal() {
      document.getElementById('deleteClassModal')?.classList.remove('active');
    }
    
    function selectColor(color) {
      document.getElementById('selectedColor').value = color;
      document.querySelectorAll('.color-option').forEach(el => {
        el.classList.remove('selected');
        el.innerHTML = '';
      });
      const selected = document.querySelector(`.color-option[style*="${color}"]`);
      if (selected) {
        selected.classList.add('selected');
        selected.innerHTML = '<span class="material-symbols-rounded">check</span>';
      }
    }
    
     
    async function loadProgress() {
      try {
        const response = await fetch(`../api/classroom.php?action=get_tasks&classroom_id=${classroomId}`);
        const data = await response.json();
        
        if (data.success && data.tasks) {
          const total = data.tasks.length;
          const completed = data.tasks.filter(t => t.user_completed).length;
          const remaining = total - completed;
          const totalScore = data.tasks.reduce((sum, t) => sum + (t.user_score || 0), 0);
          const percent = total > 0 ? Math.round((completed / total) * 100) : 0;
          
           
          const circle = document.getElementById('progressCircle');
          if (circle) {
            const circumference = 314;  
            const offset = circumference - (percent / 100) * circumference;
            circle.style.strokeDashoffset = offset;
          }
          
           
          const percentEl = document.getElementById('progressPercent');
          if (percentEl) percentEl.textContent = percent + '%';
          
          const completedEl = document.getElementById('completedCount');
          if (completedEl) completedEl.textContent = completed;
          
          const remainingEl = document.getElementById('remainingCount');
          if (remainingEl) remainingEl.textContent = remaining;
          
          const scoreEl = document.getElementById('totalScore');
          if (scoreEl) scoreEl.textContent = totalScore;
        }
      } catch (error) {
        console.error('Error loading progress:', error);
      }
    }
    
     
    if (classroomId) {
      loadProgress();
    }
  </script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('classes');
?>
</body>
</html>
