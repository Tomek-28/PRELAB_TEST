<?php






error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'] ?? 'Uživatel', ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'] ?? 'student', ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'] ?? 0;

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';


try {
    $totalUsersStmt = $pdo->query("SELECT COUNT(*) as total FROM users");
    $totalUsers = $totalUsersStmt->fetch()['total'];
} catch (PDOException $e) { $totalUsers = 0; }

$weekStart = date('Y-m-d 00:00:00', strtotime('monday this week'));
try {
    $newThisWeekStmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM users WHERE created_at >= ?");
    $newThisWeekStmt->execute([$weekStart]);
    $newThisWeek = $newThisWeekStmt->fetch()['cnt'];
} catch (PDOException $e) { $newThisWeek = 0; }

try {
    $totalClassesStmt = $pdo->query("SELECT COUNT(*) as total FROM classes");
    $totalClasses = $totalClassesStmt->fetch()['total'];
} catch (PDOException $e) { $totalClasses = 0; }

try {
    $userClassesStmt = $pdo->prepare("SELECT COUNT(DISTINCT c.id) as cnt FROM classes c LEFT JOIN class_students cs ON c.id = cs.class_id WHERE c.teacher_id = ? OR cs.student_id = ?");
    $userClassesStmt->execute([$userId, $userId]);
    $userClasses = $userClassesStmt->fetch()['cnt'];
} catch (PDOException $e) { $userClasses = 0; }

try {
    $userLayoutsStmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM saved_layouts WHERE user_id = ?");
    $userLayoutsStmt->execute([$userId]);
    $userLayouts = $userLayoutsStmt->fetch()['cnt'];
} catch (PDOException $e) { $userLayouts = 0; }

try {
    $totalLayoutsStmt = $pdo->query("SELECT COUNT(*) as total FROM saved_layouts");
    $totalLayouts = $totalLayoutsStmt->fetch()['total'];
} catch (PDOException $e) { $totalLayouts = 0; }

try {
    $activeUsersStmt = $pdo->query("SELECT COUNT(DISTINCT user_id) as cnt FROM activity_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND user_id IS NOT NULL");
    $activeUsers24h = $activeUsersStmt->fetch()['cnt'];
} catch (PDOException $e) { $activeUsers24h = 0; }

try {
    $sharedLayoutsStmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM layout_shares WHERE shared_with_user_id = ?");
    $sharedLayoutsStmt->execute([$userId]);
    $sharedLayouts = $sharedLayoutsStmt->fetch()['cnt'];
} catch (PDOException $e) { $sharedLayouts = 0; }

try {
    $userPointsStmt = $pdo->prepare("SELECT COALESCE(SUM(best_score), 0) as total_points FROM user_challenge_scores WHERE user_id = ?");
    $userPointsStmt->execute([$userId]);
    $userPoints = $userPointsStmt->fetch()['total_points'];
} catch (PDOException $e) { $userPoints = 0; }

try {
    $userGroupsStmt = $pdo->prepare("SELECT COUNT(DISTINCT g.id) as cnt FROM user_groups g LEFT JOIN user_group_members gm ON g.id = gm.group_id WHERE g.owner_id = ? OR gm.user_id = ?");
    $userGroupsStmt->execute([$userId, $userId]);
    $userGroupsCount = $userGroupsStmt->fetch()['cnt'];
} catch (PDOException $e) { $userGroupsCount = 0; }


$userLeaguePosition = '–';
try {
    $leagueStmt = $pdo->query("SELECT u.id, COALESCE(SUM(ucs.best_score), 0) as total_score FROM users u LEFT JOIN user_challenge_scores ucs ON u.id = ucs.user_id GROUP BY u.id ORDER BY total_score DESC, u.name ASC");
    $allLeague = $leagueStmt->fetchAll(PDO::FETCH_ASSOC);
    $pos = 1; $prevScore = null;
    foreach ($allLeague as $i => $lu) {
        if ($prevScore !== null && (int)$lu['total_score'] < $prevScore) $pos = $i + 1;
        if ((int)$lu['id'] === (int)$userId) { $userLeaguePosition = $pos . '.'; break; }
        $prevScore = (int)$lu['total_score'];
    }
} catch (PDOException $e) { $userLeaguePosition = '–'; }


$totalComponents = 0;
try {
    $compYaml = __DIR__ . '/../../data/components.yaml';
    if (file_exists($compYaml)) {
        if (function_exists('yaml_parse_file')) {
            $compData = yaml_parse_file($compYaml);
        } else {
            
            $compRaw = file_get_contents($compYaml);
            preg_match_all('/^\s{2}- id:\s*.+$/m', $compRaw, $compMatches);
            $totalComponents = count($compMatches[0]);
            $compData = null;
        }
        if ($compData && isset($compData['categories'])) {
            foreach ($compData['categories'] as $cat) {
                if (isset($cat['items'])) $totalComponents += count($cat['items']);
            }
        }
    }
    if ($totalComponents === 0) $totalComponents = '130+';
} catch (Exception $e) { $totalComponents = '130+'; }


$pendingTasks = 0;
$pendingTasksList = [];
try {
    $pendingStmt = $pdo->prepare("
        SELECT ca.id, ca.title, ca.due_date, ca.max_points, c.id as classroom_id, c.class_name, u.name as teacher_name
        FROM class_assignments ca
        JOIN classes c ON ca.class_id = c.id
        JOIN users u ON ca.created_by = u.id
        JOIN class_students cs ON cs.class_id = ca.class_id AND cs.student_id = ?
        LEFT JOIN assignment_submissions asub ON asub.assignment_id = ca.id AND asub.student_id = ?
        WHERE (asub.id IS NULL OR asub.score = 0)
        ORDER BY ca.due_date ASC, ca.created_at DESC
        LIMIT 10
    ");
    $pendingStmt->execute([$userId, $userId]);
    $pendingTasksList = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);
    $pendingTasks = count($pendingTasksList);
} catch (PDOException $e) { $pendingTasks = 0; $pendingTasksList = []; }


try {
    $pendingChallengesStmt = $pdo->prepare("
        SELECT ct.id, cht.name as title, ct.due_date, ct.is_required, ct.classroom_id, c.class_name, u.name as teacher_name
        FROM classroom_tasks ct
        JOIN challenge_tasks cht ON ct.task_id = cht.id
        JOIN classes c ON ct.classroom_id = c.id
        JOIN users u ON ct.assigned_by = u.id
        JOIN class_students cs ON cs.class_id = ct.classroom_id AND cs.student_id = ?
        LEFT JOIN classroom_scores cscore ON cscore.classroom_task_id = ct.id AND cscore.user_id = ?
        WHERE (cscore.id IS NULL OR cscore.score = 0)
        ORDER BY ct.due_date ASC
        LIMIT 10
    ");
    $pendingChallengesStmt->execute([$userId, $userId]);
    $pendingChallengesList = $pendingChallengesStmt->fetchAll(PDO::FETCH_ASSOC);
    $pendingTasks += count($pendingChallengesList);
    $pendingTasksList = array_merge($pendingTasksList, $pendingChallengesList);
} catch (PDOException $e) {   }

try {
    $recentLayoutsStmt = $pdo->prepare("SELECT id, name, description, updated_at FROM saved_layouts WHERE user_id = ? ORDER BY updated_at DESC LIMIT 5");
    $recentLayoutsStmt->execute([$userId]);
    $recentLayouts = $recentLayoutsStmt->fetchAll();
} catch (PDOException $e) { $recentLayouts = []; }

try {
    $sharedWithMeStmt = $pdo->prepare("SELECT sl.id, sl.name, sl.description, u.name as owner_name, ls.created_at FROM layout_shares ls JOIN saved_layouts sl ON ls.layout_id = sl.id JOIN users u ON ls.owner_user_id = u.id WHERE ls.shared_with_user_id = ? ORDER BY ls.created_at DESC LIMIT 3");
    $sharedWithMeStmt->execute([$userId]);
    $sharedWithMe = $sharedWithMeStmt->fetchAll();
} catch (PDOException $e) { $sharedWithMe = []; }

try {
    $myGroupsStmt = $pdo->prepare("SELECT ug.id, ug.name, ug.color, ug.pairing_id, (SELECT COUNT(*) FROM user_group_members WHERE group_id = ug.id) as member_count FROM user_groups ug WHERE ug.owner_user_id = ? ORDER BY ug.created_at DESC LIMIT 4");
    $myGroupsStmt->execute([$userId]);
    $myGroups = $myGroupsStmt->fetchAll();
} catch (PDOException $e) { $myGroups = []; }

try {
    $memberOfGroupsStmt = $pdo->prepare("SELECT ug.id, ug.name, ug.color, u.name as owner_name FROM user_group_members ugm JOIN user_groups ug ON ugm.group_id = ug.id JOIN users u ON ug.owner_user_id = u.id WHERE ugm.user_id = ? ORDER BY ugm.added_at DESC LIMIT 4");
    $memberOfGroupsStmt->execute([$userId]);
    $memberOfGroups = $memberOfGroupsStmt->fetchAll();
} catch (PDOException $e) { $memberOfGroups = []; }

try {
    $myTeachingClassesStmt = $pdo->prepare("SELECT c.id, c.class_name, c.subject, c.class_code, (SELECT COUNT(*) FROM class_students WHERE class_id = c.id) as student_count FROM classes c WHERE c.teacher_id = ? ORDER BY c.created_at DESC LIMIT 3");
    $myTeachingClassesStmt->execute([$userId]);
    $myTeachingClasses = $myTeachingClassesStmt->fetchAll();
} catch (PDOException $e) { $myTeachingClasses = []; }

try {
    $myStudentClassesStmt = $pdo->prepare("SELECT c.id, c.class_name, c.subject, u.name as teacher_name FROM class_students cs JOIN classes c ON cs.class_id = c.id JOIN users u ON c.teacher_id = u.id WHERE cs.student_id = ? ORDER BY cs.enrolled_at DESC LIMIT 3");
    $myStudentClassesStmt->execute([$userId]);
    $myStudentClasses = $myStudentClassesStmt->fetchAll();
} catch (PDOException $e) { $myStudentClasses = []; }

try {
    $projectDistribution = [];
    $stmt = $pdo->prepare("SELECT lf.name as folder_name, COUNT(*) as cnt FROM saved_layouts sl LEFT JOIN layout_folders lf ON sl.folder_id = lf.id WHERE sl.user_id = ? AND sl.folder_id IS NOT NULL GROUP BY sl.folder_id, lf.name");
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $row) {
        if (!empty($row['folder_name'])) $projectDistribution[$row['folder_name']] = (int)$row['cnt'];
    }
    $stmtUnassigned = $pdo->prepare("SELECT COUNT(*) as cnt FROM saved_layouts WHERE user_id = ? AND folder_id IS NULL");
    $stmtUnassigned->execute([$userId]);
    $unassignedCount = (int)$stmtUnassigned->fetch()['cnt'];
    if ($unassignedCount > 0) $projectDistribution['Nezařazené'] = $unassignedCount;
    if (empty($projectDistribution) && $userLayouts > 0) $projectDistribution['Nezařazené'] = $userLayouts;
} catch (PDOException $e) {
    if ($userLayouts > 0) $projectDistribution['Nezařazené'] = $userLayouts;
}

try { if (function_exists('logActivity')) logActivity('dashboard_view', 'User viewed dashboard'); } catch (Exception $e) {}

$hour = (int)date('H');
if ($hour < 12) $greeting = 'Dobré ráno';
elseif ($hour < 18) $greeting = 'Dobré odpoledne';
else $greeting = 'Dobrý večer';
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="icon" type="image/png" href="../../logo.png">
    <title>Přehled  PRELAB</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{
            --primary:#6366f1;--primary-dark:#4f46e5;--primary-light:#818cf8;
            --accent:#8b5cf6;--accent-light:#a78bfa;--accent-pale:#c4b5fd;
            --bg:#f8fafc;--bg-card:#ffffff;
            --text:#1e293b;--text-secondary:#64748b;--text-muted:#94a3b8;
            --border:#e2e8f0;--border-light:#f1f5f9;
            --success:#22c55e;--warning:#f59e0b;--danger:#ef4444;
            --radius-sm:8px;--radius:12px;--radius-lg:16px;--radius-xl:20px;
            --shadow-sm:0 1px 3px rgba(0,0,0,0.06);--shadow:0 4px 12px rgba(0,0,0,0.06);--shadow-lg:0 8px 25px rgba(0,0,0,0.08);
            --transition:0.25s cubic-bezier(0.4,0,0.2,1);
        }
        body{font-family:'Inter',-apple-system,BlinkMacSystemFont,sans-serif;background:var(--bg);min-height:100vh;color:var(--text);line-height:1.5}

         
        .header{background:var(--bg-card);padding:0 24px;position:sticky;top:0;z-index:100;border-bottom:1px solid var(--border);box-shadow:var(--shadow-sm)}
        .header-inner{max-width:1400px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;height:64px;gap:16px}
        .logo-section{display:flex;align-items:center;gap:10px;text-decoration:none;flex-shrink:0}
        .logo-section img{width:36px;height:36px;min-width:36px;min-height:36px}
        .logo-section h1{font-size:20px;font-weight:800;background:linear-gradient(135deg,var(--primary),var(--accent));-webkit-background-clip:text;-webkit-text-fill-color:transparent;white-space:nowrap}
        .nav-links{display:flex;gap:2px;align-items:center;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none}
        .nav-links::-webkit-scrollbar{display:none}
        .nav-link{padding:8px 14px;border-radius:var(--radius-sm);text-decoration:none;color:var(--text-secondary);font-weight:500;font-size:13px;transition:all var(--transition);display:flex;align-items:center;gap:6px;white-space:nowrap}
        .nav-link .material-symbols-rounded{font-size:18px}
        .nav-link:hover{background:var(--border-light);color:var(--text)}
        .nav-link.active{background:linear-gradient(135deg,var(--primary),var(--accent));color:white}
        .nav-link.blocked{opacity:0.4;pointer-events:none;cursor:not-allowed}
        .user-section{display:flex;align-items:center;gap:12px;flex-shrink:0}
        .btn-workspace{background:linear-gradient(135deg,var(--primary),var(--accent));color:white;padding:8px 18px;border-radius:var(--radius-sm);text-decoration:none;font-weight:600;font-size:13px;display:flex;align-items:center;gap:6px;transition:all var(--transition);box-shadow:0 2px 8px rgba(99,102,241,0.25)}
        .btn-workspace:hover{transform:translateY(-1px);box-shadow:0 4px 16px rgba(99,102,241,0.35)}
        .btn-workspace.blocked{opacity:0.4;pointer-events:none}
        .btn-workspace .material-symbols-rounded{font-size:18px}
        .user-dropdown{position:relative}
        .user-avatar{width:38px;height:38px;border-radius:50%;cursor:pointer;border:2px solid var(--border);overflow:hidden;transition:border-color var(--transition)}
        .user-avatar:hover{border-color:var(--primary)}
        .user-avatar img{width:100%;height:100%;object-fit:cover;border-radius:50%}
        .dropdown-menu{position:absolute;top:calc(100% + 8px);right:0;background:var(--bg-card);border-radius:var(--radius);box-shadow:var(--shadow-lg);min-width:200px;display:none;overflow:hidden;z-index:1000;border:1px solid var(--border)}
        .dropdown-menu.show{display:block;animation:fadeIn .2s ease}
        @keyframes fadeIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
        .dropdown-header{padding:14px 16px;border-bottom:1px solid var(--border-light)}
        .dropdown-header strong{display:block;font-size:14px;color:var(--text)}
        .dropdown-header span{font-size:12px;color:var(--text-secondary)}
        .dropdown-item{display:flex;align-items:center;gap:10px;padding:10px 16px;text-decoration:none;color:var(--text);font-size:13px;transition:background var(--transition)}
        .dropdown-item:hover{background:var(--border-light)}
        .dropdown-item .material-symbols-rounded{font-size:18px;color:var(--text-secondary)}
        .dropdown-item.danger{color:var(--danger)}
        .dropdown-item.danger .material-symbols-rounded{color:var(--danger)}

         
        .main{max-width:1400px;margin:0 auto;padding:24px;width:100%}

         
        .welcome{background:linear-gradient(135deg,var(--primary) 0%,var(--accent) 50%,#7c3aed 100%);border-radius:var(--radius-xl);padding:36px 40px;color:white;margin-bottom:24px;position:relative;overflow:hidden}
        .welcome::before{content:'';position:absolute;top:-50%;right:-15%;width:50%;height:200%;background:rgba(255,255,255,0.08);transform:rotate(25deg);pointer-events:none}
        .welcome h2{font-size:26px;font-weight:700;margin-bottom:6px;position:relative;z-index:1}
        .welcome>p{font-size:14px;opacity:.85;margin-bottom:20px;position:relative;z-index:1}
        .quick-stats{display:flex;gap:16px;flex-wrap:wrap;position:relative;z-index:1}
        .quick-stat{background:rgba(255,255,255,.15);padding:12px 20px;border-radius:var(--radius);backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,.15);min-width:100px}
        .quick-stat-value{font-size:24px;font-weight:700}
        .quick-stat-label{font-size:12px;opacity:.85}

         
        .stat-cards{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px}
        .stat-card{background:var(--bg-card);border-radius:var(--radius-lg);padding:20px;display:flex;align-items:center;gap:14px;border:1px solid var(--border);transition:all var(--transition)}
        .stat-card:hover{transform:translateY(-2px);box-shadow:var(--shadow)}
        .stat-icon{width:48px;height:48px;border-radius:var(--radius);display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .stat-icon .material-symbols-rounded{font-size:24px;color:white}
        .stat-info h3{font-size:24px;font-weight:700;line-height:1;color:var(--text)}
        .stat-info p{font-size:12px;color:var(--text-secondary);margin-top:2px}

         
        .dashboard-grid{display:grid;grid-template-columns:repeat(12,1fr);gap:20px}

         
        .card{background:var(--bg-card);border-radius:var(--radius-lg);border:1px solid var(--border);overflow:hidden;transition:box-shadow var(--transition)}
        .card:hover{box-shadow:var(--shadow)}
        .card-header{padding:16px 20px;border-bottom:1px solid var(--border-light);display:flex;justify-content:space-between;align-items:center}
        .card-title{font-size:14px;font-weight:600;display:flex;align-items:center;gap:8px;color:var(--text)}
        .card-title .material-symbols-rounded{color:var(--primary);font-size:20px}
        .card-body{padding:16px 20px}
        .card-link{font-size:12px;color:var(--primary);text-decoration:none;font-weight:500;padding:5px 10px;border-radius:6px;transition:background var(--transition)}
        .card-link:hover{background:rgba(99,102,241,0.06)}

         
        .compat-card{grid-column:span 4}

         
        .compat-status{padding:0;border-radius:0;border:none;transition:border-color var(--transition)}
        .compat-status.compat-ok{border-color:var(--success)}
        .compat-status.compat-fail{border-color:var(--danger)}
        .compat-header{display:flex;align-items:center;gap:10px;margin-bottom:12px}
        .compat-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
        .compat-dot.loading{background:var(--warning);animation:compatPulse 1s ease-in-out infinite}
        .compat-dot.ok{background:var(--success);animation:compatPulse 2s ease-in-out infinite}
        .compat-dot.fail{background:var(--danger);animation:none}
        @keyframes compatPulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.6;transform:scale(.85)}}
        .compat-label{font-size:12px;font-weight:600;color:var(--text)}
        .compat-progress{height:2px;background:var(--border);border-radius:2px;margin-bottom:10px;overflow:hidden}
        .compat-progress-bar{height:100%;background:linear-gradient(90deg,var(--primary),var(--accent));border-radius:2px;transition:width .4s ease;width:0}
        .compat-checks{display:flex;flex-direction:column;gap:5px}
        .compat-check{display:flex;align-items:center;gap:6px;font-size:11px;color:var(--text-secondary);padding:5px 8px;border-radius:var(--radius-sm);background:var(--border-light);transition:all var(--transition)}
        .compat-check .material-symbols-rounded{font-size:14px;flex-shrink:0}
        .compat-check.pass .material-symbols-rounded{color:var(--success)}
        .compat-check.pass{background:rgba(34,197,94,0.06)}
        .compat-check.fail .material-symbols-rounded{color:var(--danger)}
        .compat-check.fail{color:var(--danger);font-weight:500;background:rgba(239,68,68,0.06)}
        .compat-check .compat-value{margin-left:auto;font-weight:600;font-size:10px;color:var(--text-muted)}
        .compat-check.pass .compat-value{color:var(--success)}
        .compat-check.fail .compat-value{color:var(--danger)}
        .compat-browser-info{margin-top:8px;padding:8px 12px;background:rgba(99,102,241,0.04);border-radius:var(--radius-sm);border-left:3px solid var(--primary);font-size:11px;color:var(--text-secondary);line-height:1.6}
        .compat-browser-info strong{color:var(--text);font-weight:600}
        .compat-reason{margin-top:8px;padding:8px 12px;background:rgba(239,68,68,0.06);border-radius:var(--radius-sm);border-left:3px solid var(--danger);font-size:11px;color:var(--danger);line-height:1.4}

         
        .recent-projects{grid-column:span 8}
        .project-list{display:flex;flex-direction:column;gap:6px}
        .project-item{display:flex;align-items:center;gap:14px;padding:12px 14px;border-radius:var(--radius);background:var(--border-light);transition:all var(--transition);text-decoration:none;color:inherit;border:1px solid transparent}
        .project-item:hover{background:white;border-color:var(--border);transform:translateX(3px)}
        .project-icon{width:40px;height:40px;border-radius:var(--radius-sm);display:flex;align-items:center;justify-content:center;color:white;flex-shrink:0;background:linear-gradient(135deg,var(--primary),var(--accent))}
        .project-icon .material-symbols-rounded{font-size:20px}
        .project-info{flex:1;min-width:0}
        .project-name{font-weight:600;font-size:13px;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .project-desc{font-size:11px;color:var(--text-secondary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .project-time{font-size:11px;color:var(--text-muted);white-space:nowrap}
        .empty-state{text-align:center;padding:32px;color:var(--text-secondary)}
        .empty-state .material-symbols-rounded{font-size:40px;margin-bottom:12px;opacity:.25;color:var(--primary)}
        .empty-state p{font-size:13px}
        .pending-section.no-tasks .card-body{display:flex;align-items:center;justify-content:center;flex:1}

         
        .groups-section{grid-column:span 6}
        .group-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:8px}
        .group-card{padding:12px 14px;border-radius:var(--radius);border-left:3px solid var(--primary);background:var(--border-light);transition:all var(--transition)}
        .group-card:hover{transform:translateX(3px);box-shadow:var(--shadow-sm)}
        .group-name{font-weight:600;font-size:13px;margin-bottom:3px;color:var(--text)}
        .group-meta{font-size:11px;color:var(--text-secondary)}
        .group-meta code{font-size:10px;background:rgba(99,102,241,0.08);padding:2px 6px;border-radius:4px;color:var(--primary)}

         
        .classes-section{grid-column:span 6}
        .class-list{display:flex;flex-direction:column;gap:8px}
        .class-item{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:var(--radius);background:var(--border-light);transition:all var(--transition)}
        .class-item:hover{background:white;box-shadow:var(--shadow-sm)}
        .class-avatar{width:40px;height:40px;border-radius:var(--radius-sm);display:flex;align-items:center;justify-content:center;color:white;font-weight:700;font-size:14px;flex-shrink:0;background:linear-gradient(135deg,var(--accent),#7c3aed)}
        .class-info{flex:1}
        .class-name{font-weight:600;font-size:13px;color:var(--text)}
        .class-subject{font-size:11px;color:var(--text-secondary)}
        .class-code{font-size:10px;background:var(--primary);color:white;padding:3px 7px;border-radius:5px;font-family:monospace}

         
        .shared-section{grid-column:span 6}
        .shared-item{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:var(--radius);background:var(--border-light);transition:all var(--transition);text-decoration:none;color:inherit;margin-bottom:6px}
        .shared-item:last-child{margin-bottom:0}
        .shared-item:hover{background:white;box-shadow:var(--shadow-sm)}
        .shared-icon{width:40px;height:40px;border-radius:var(--radius-sm);display:flex;align-items:center;justify-content:center;color:white;background:linear-gradient(135deg,var(--primary-light),var(--accent))}
        .shared-icon .material-symbols-rounded{font-size:20px}
        .shared-info{flex:1}
        .shared-name{font-weight:600;font-size:13px;color:var(--text)}
        .shared-owner{font-size:11px;color:var(--text-secondary)}

         
        .pending-section{grid-column:span 6}
        .pending-section.no-tasks{grid-column:span 6}

         
        .card.dashboard-blocked{position:relative;pointer-events:none;opacity:0.5;user-select:none}
        .card.dashboard-blocked::after{content:'';position:absolute;inset:0;z-index:10;cursor:not-allowed}
        .card.dashboard-blocked .card-link,.card.dashboard-blocked a{pointer-events:none}

         
        .news-section{grid-column:span 6;display:flex;flex-direction:column}
        .news-scroll{flex:1;overflow-y:auto;display:flex;flex-direction:column;gap:10px;max-height:320px;padding-right:4px;scrollbar-width:thin;scrollbar-color:#cbd5e1 transparent}
        .news-scroll::-webkit-scrollbar{width:5px}
        .news-scroll::-webkit-scrollbar-track{background:transparent}
        .news-scroll::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:3px}
        .news-item{padding:12px 16px;border-radius:var(--radius);border-left:3px solid;transition:all var(--transition)}
        .news-item:hover{transform:translateX(3px);box-shadow:var(--shadow-sm)}
        .news-version{font-weight:700;font-size:13px;margin-bottom:2px;display:flex;align-items:center;gap:8px}
        .news-version .version-badge{font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px;text-transform:uppercase;letter-spacing:.3px}
        .news-date{font-size:11px;color:var(--text-secondary);margin-bottom:4px}
        .news-changes{font-size:12px;color:var(--text-secondary);line-height:1.6}
        .news-changes ul{margin:4px 0 0;padding-left:16px;list-style:disc}
        .news-changes li{margin-bottom:2px}

         
        a.group-card{text-decoration:none;color:inherit;display:block}
        a.class-item-link{text-decoration:none;color:inherit;display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:var(--radius);background:var(--border-light);transition:all var(--transition)}
        a.class-item-link:hover{background:white;box-shadow:var(--shadow-sm);transform:translateX(3px)}

         
        .distribution-section{grid-column:span 6}
        .chart-container{height:100%;min-height:220px;display:flex;align-items:center;justify-content:center;position:relative}

         
        .site-footer{background:linear-gradient(135deg,var(--text) 0%,#0f172a 100%);color:white;margin-top:40px}
        .footer-inner{max-width:1400px;margin:0 auto;padding:40px 24px}
        .footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:40px;margin-bottom:40px}
        .footer-about p{font-size:13px;line-height:1.7;opacity:.8;margin-bottom:16px}
        .footer-about-logo{display:flex;align-items:center;gap:12px;margin-bottom:16px}
        .footer-about-logo img{width:32px;height:32px}
        .footer-about-logo h4{font-size:18px;font-weight:700}
        .footer-about-logo span{font-size:11px;opacity:.6}
        .footer-tags{display:flex;gap:8px;flex-wrap:wrap}
        .footer-tag{background:rgba(255,255,255,.08);padding:4px 10px;border-radius:16px;font-size:11px;display:flex;align-items:center;gap:4px}
        .footer-tag .material-symbols-rounded{font-size:13px}
        .footer-col h5{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:1px;opacity:.5;margin-bottom:16px}
        .footer-col ul{list-style:none}
        .footer-col li{margin-bottom:10px}
        .footer-col a{color:white;text-decoration:none;font-size:13px;opacity:.75;display:flex;align-items:center;gap:6px;transition:opacity var(--transition)}
        .footer-col a:hover{opacity:1}
        .footer-col a .material-symbols-rounded{font-size:15px}
        .footer-institution a{display:inline-block;margin-bottom:12px}
        .footer-institution img{max-width:280px;height:auto;filter:brightness(0) invert(1)}
        .footer-institution p{font-size:12px;line-height:1.6;opacity:.65}
        .footer-institution p a{color:white;text-decoration:none;opacity:.85;display:inline}
        .footer-bottom{border-top:1px solid rgba(255,255,255,.08);padding-top:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:12px;opacity:.5}
        .footer-bottom a{color:white;text-decoration:none;opacity:.8}

         
        @keyframes slideUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
        .animate-in{animation:slideUp .4s ease forwards;opacity:0}
        .animate-in:nth-child(1){animation-delay:.05s}
        .animate-in:nth-child(2){animation-delay:.1s}
        .animate-in:nth-child(3){animation-delay:.15s}
        .animate-in:nth-child(4){animation-delay:.2s}

         
        .incompat-banner{display:none;background:rgba(239,68,68,0.06);border:1px solid rgba(239,68,68,0.15);border-radius:var(--radius);padding:14px 20px;margin-bottom:20px;font-size:13px;color:var(--danger);align-items:center;gap:10px}
        .incompat-banner .material-symbols-rounded{font-size:20px;flex-shrink:0}
        .incompat-banner.show{display:flex}

         
        .hamburger{display:none;background:none;border:none;cursor:pointer;padding:6px}
        .hamburger .material-symbols-rounded{font-size:28px;color:var(--text)}

         
        .mobile-nav-overlay{display:none;position:fixed;inset:0;z-index:200;background:rgba(0,0,0,.4);backdrop-filter:blur(4px)}
        .mobile-nav-overlay.show{display:block}
        .mobile-nav-panel{position:absolute;top:0;right:0;width:min(320px,85vw);height:100%;background:var(--bg-card);box-shadow:-8px 0 30px rgba(0,0,0,.15);padding:20px;display:flex;flex-direction:column;animation:slideFromRight .25s ease}
        @keyframes slideFromRight{from{transform:translateX(100%)}to{transform:translateX(0)}}
        .mobile-nav-close{align-self:flex-end;background:none;border:none;cursor:pointer;padding:4px}
        .mobile-nav-close .material-symbols-rounded{font-size:24px;color:var(--text-secondary)}
        .mobile-nav-links{margin-top:16px;display:flex;flex-direction:column;gap:4px}
        .mobile-nav-links .nav-link{padding:12px 14px;font-size:14px}

         
        .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center}
        .modal-overlay.show{display:flex}
        .modal-box{background:var(--bg-card);border-radius:var(--radius-xl);padding:28px;max-width:480px;width:90%;max-height:80vh;overflow-y:auto;box-shadow:0 20px 50px rgba(0,0,0,.2)}
        .modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px}
        .modal-header h3{font-size:18px;font-weight:700;color:var(--text);display:flex;align-items:center;gap:8px}
        .modal-header h3 .material-symbols-rounded{color:var(--primary)}
        .modal-close{background:none;border:none;cursor:pointer;padding:6px}
        .modal-close .material-symbols-rounded{font-size:22px;color:var(--text-secondary)}
        .form-group{margin-bottom:16px}
        .form-label{display:block;font-size:12px;font-weight:600;color:var(--text);margin-bottom:6px}
        .form-select,.form-textarea{width:100%;padding:10px 14px;border:1px solid var(--border);border-radius:var(--radius-sm);font-size:13px;color:var(--text);background:var(--bg-card);font-family:inherit;transition:border-color var(--transition)}
        .form-select:focus,.form-textarea:focus{outline:none;border-color:var(--primary)}
        .form-textarea{min-height:100px;resize:vertical}
        .modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:4px}
        .btn-cancel{padding:10px 20px;border:1px solid var(--border);border-radius:var(--radius-sm);font-size:13px;font-weight:600;color:var(--text-secondary);background:var(--bg-card);cursor:pointer}
        .btn-submit{padding:10px 20px;border:none;border-radius:var(--radius-sm);font-size:13px;font-weight:600;color:white;background:linear-gradient(135deg,var(--primary),var(--accent));cursor:pointer;transition:all var(--transition)}
        .btn-submit:hover{box-shadow:0 4px 12px rgba(99,102,241,0.3)}

         
        @media(max-width:1200px){
            .stat-cards{grid-template-columns:repeat(2,1fr)}
            .recent-projects,.compat-card,.groups-section,.classes-section,.shared-section,.distribution-section,.pending-section,.pending-section.no-tasks,.news-section{grid-column:span 12}
            .footer-grid{grid-template-columns:1fr 1fr}
        }
        @media(max-width:960px){
            .nav-link{padding:6px 10px;font-size:12px}
            .nav-link .material-symbols-rounded{font-size:16px}
            .btn-workspace{padding:6px 12px;font-size:12px}
            .btn-workspace .material-symbols-rounded{font-size:16px}
            .header-inner{gap:8px}
            .logo-section h1{font-size:17px}
        }
        @media(max-width:850px){
            .nav-links .nav-link span:not(.material-symbols-rounded){display:none}
            .nav-link{padding:8px}
            .btn-workspace span:last-child{display:none}
        }
        @media(max-width:768px){
            .header-inner{height:56px}
            .nav-links{display:none}
            .hamburger{display:block}
            .main{padding:16px}
            .stat-cards{grid-template-columns:1fr 1fr;gap:10px}
            .stat-card{padding:16px}
            .stat-icon{width:42px;height:42px}
            .stat-icon .material-symbols-rounded{font-size:20px}
            .stat-info h3{font-size:20px}
            .welcome{padding:24px;border-radius:var(--radius-lg)}
            .welcome h2{font-size:22px}
            .quick-stats{gap:10px}
            .quick-stat{padding:10px 14px;min-width:80px}
            .quick-stat-value{font-size:18px}
            .dashboard-grid{gap:16px}
            .group-grid{grid-template-columns:1fr}
            .footer-grid{grid-template-columns:1fr;gap:24px}
            .footer-bottom{flex-direction:column;text-align:center}
            .btn-workspace span:last-child{display:none}
        }
        @media(max-width:480px){
            .stat-cards{grid-template-columns:1fr}
            .main{padding:12px}
            .welcome{padding:20px}
            .welcome h2{font-size:20px}
            .quick-stats{flex-direction:column}
            .header-inner{padding:0}
            .logo-section h1{font-size:17px}
            .dashboard-grid{gap:12px}
            .pending-section .project-item{flex-wrap:wrap;gap:10px;padding:10px 12px}
            .pending-section .project-icon{width:34px;height:34px}
            .pending-section .project-icon .material-symbols-rounded{font-size:18px}
            .pending-section .project-info{flex:1;min-width:calc(100% - 56px)}
            .pending-section .project-time{width:100%;text-align:right;font-size:10px;padding-left:44px;margin-top:-4px}
            .pending-section .card-body{padding:12px}
            .news-section .card-body{padding:12px}
            .news-scroll{max-height:260px}
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-inner">
            <a href="./dashboard.php" class="logo-section" style="text-decoration:none;">
                <img src="../../logo.png" alt="PRELAB">
                <h1>PRELAB</h1>
            </a>
            <nav class="nav-links" id="desktopNav">
                <a href="./dashboard.php" class="nav-link active"><span class="material-symbols-rounded">dashboard</span>Přehled</a>
                <a href="./projects.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">folder</span>Aparatury</a>
                <a href="./classes.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">school</span>Třídy</a>
                <a href="./league.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">emoji_events</span>Liga</a>
            </nav>
            <div class="user-section">
                <a href="./edulab.php" class="btn-workspace" id="edulabBtn" style="background:linear-gradient(135deg,#8b5cf6,#7c3aed);box-shadow:0 2px 8px rgba(139,92,246,0.25);">
                    <span class="material-symbols-rounded">school</span><span>EduLAB</span>
                </a>
                <a href="../../lab/workspace.php" class="btn-workspace nav-blockable" id="labBtn" style="background:linear-gradient(135deg,#3b82f6,#2563eb);box-shadow:0 2px 8px rgba(59,130,246,0.25);">
                    <span class="material-symbols-rounded">science</span><span>Laboratoř</span>
                </a>
                <button class="hamburger" onclick="toggleMobileNav()" aria-label="Menu">
                    <span class="material-symbols-rounded">menu</span>
                </button>
                <div class="user-dropdown">
                    <div class="user-avatar" onclick="toggleDropdown()">
                        <?php $profilePhoto = ($userRole === 'student') ? 'profil-obecny.jpg' : 'profil-obecny2.jpg'; ?>
                        <img src="img/<?php echo $profilePhoto; ?>" alt="profil">
                    </div>
                    <div class="dropdown-menu" id="userDropdown">
                        <div class="dropdown-header">
                            <strong><?php echo $userName; ?></strong>
                            <span><?php echo $userRole; ?></span>
                        </div>
                        <a href="./profile.php" class="dropdown-item"><span class="material-symbols-rounded">person</span>Můj profil</a>
                        <a href="./logout.php" class="dropdown-item danger"><span class="material-symbols-rounded">logout</span>Odhlásit se</a>
                    </div>
                </div>
            </div>
        </div>
    </header>

     
    <div class="mobile-nav-overlay" id="mobileNavOverlay" onclick="closeMobileNav()">
        <div class="mobile-nav-panel" onclick="event.stopPropagation()">
            <button class="mobile-nav-close" onclick="closeMobileNav()"><span class="material-symbols-rounded">close</span></button>
            <div class="mobile-nav-links" id="mobileNavLinks">
                <a href="./dashboard.php" class="nav-link active"><span class="material-symbols-rounded">dashboard</span>Přehled</a>
                <a href="./projects.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">folder</span>Projekty</a>
                <a href="./classes.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">school</span>Třídy</a>
                <a href="./league.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">emoji_events</span>Liga</a>
                <a href="./edulab.php" class="nav-link"><span class="material-symbols-rounded">school</span>EduLAB (beta)</a>
                <a href="../../lab/workspace.php" class="nav-link nav-blockable"><span class="material-symbols-rounded">science</span>Laboratoř</a>
            </div>
        </div>
    </div>

    <main class="main">
        <div class="incompat-banner" id="incompatBannerMain" style="display:none;">
            <span class="material-symbols-rounded">warning</span>
            <span id="incompatMessageMain"></span>
        </div>

        <section class="welcome animate-in">
            <h2 data-no-infopoint style="display:inline-flex;align-items:center;gap:8px;"><?php echo $greeting; ?>, <?php echo $userName; ?>! <span class="prelab-infopoint-inline" title="Zobrazit průvodce stránkou" onclick="if(window.PrelabTutorial)PrelabTutorial.forceShow();"><span class="material-symbols-rounded" style="font-size:16px;">info</span></span></h2>
            <p>Přehled vaší aktivity ve virtuální laboratoři PRELAB.</p>
            <div class="quick-stats">
                <div class="quick-stat"><div class="quick-stat-value"><?php echo $userPoints; ?></div><div class="quick-stat-label">Mých bodů</div></div>
                <div class="quick-stat"><div class="quick-stat-value"><?php echo $userLayouts; ?></div><div class="quick-stat-label">Mých projektů</div></div>
                <div class="quick-stat"><div class="quick-stat-value"><?php echo $userGroupsCount; ?></div><div class="quick-stat-label">Mých skupin</div></div>
                <div class="quick-stat"><div class="quick-stat-value"><?php echo $userLeaguePosition; ?></div><div class="quick-stat-label">Mé umístění</div></div>
            </div>
        </section>

        <div class="stat-cards">
            <div class="stat-card animate-in">
                <div class="stat-icon" style="background:linear-gradient(135deg,#6366f1,#4f46e5);"><span class="material-symbols-rounded">folder</span></div>
                <div class="stat-info"><h3><?php echo $totalLayouts; ?></h3><p>Celkem projektů</p></div>
            </div>
            <div class="stat-card animate-in">
                <div class="stat-icon" style="background:linear-gradient(135deg,#8b5cf6,#7c3aed);"><span class="material-symbols-rounded">science</span></div>
                <div class="stat-info"><h3><?php echo $totalComponents; ?></h3><p>Celkem komponent</p></div>
            </div>
            <div class="stat-card animate-in">
                <div class="stat-icon" style="background:linear-gradient(135deg,#ef4444,#dc2626);"><span class="material-symbols-rounded">assignment_late</span></div>
                <div class="stat-info"><h3><?php echo $pendingTasks; ?></h3><p>Nesplněných úkolů</p></div>
            </div>
            <div class="stat-card animate-in">
                <div class="stat-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><span class="material-symbols-rounded">emoji_events</span></div>
                <div class="stat-info"><h3><?php echo $userPoints; ?></h3><p>Ligových bodů</p></div>
            </div>
        </div>
        <div class="dashboard-grid">
             
            <div class="card recent-projects animate-in">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">history</span>Naposledy otevřené projekty</span>
                    <a href="./projects.php" class="card-link">Zobrazit vše </a>
                </div>
                <div class="card-body">
                    <?php if (count($recentLayouts) > 0): ?>
                    <div class="project-list">
                        <?php foreach ($recentLayouts as $layout): ?>
                        <a href="../../lab/workspace.php?layout=<?php echo $layout['id']; ?>" class="project-item nav-blockable-link">
                            <div class="project-icon"><span class="material-symbols-rounded">science</span></div>
                            <div class="project-info">
                                <div class="project-name"><?php echo htmlspecialchars($layout['name']); ?></div>
                                <div class="project-desc"><?php echo htmlspecialchars($layout['description'] ?: 'Bez popisu'); ?></div>
                            </div>
                            <div class="project-time"><?php
                                $updated = new DateTime($layout['updated_at']);
                                $now = new DateTime();
                                $diff = $now->diff($updated);
                                if ($diff->days < 1) echo 'Dnes';
                                elseif ($diff->days == 1) echo 'Včera';
                                elseif ($diff->days < 7) echo 'Před ' . $diff->days . ' dny';
                                else echo date('j. n. Y', strtotime($layout['updated_at']));
                            ?></div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="empty-state"><span class="material-symbols-rounded">folder_open</span><p>Zatím nemáte žádné projekty</p><p style="font-size:12px;color:var(--text-muted);margin-top:4px;">Aparaturu si sestavíte v <a href="../../lab/workspace.php" style="color:var(--primary);text-decoration:underline;">Laboratoři</a> a poté ji uložíte. Všechny vaše projekty najdete v sekci <a href="./projects.php" style="color:var(--primary);text-decoration:underline;">Projekty</a>.</p></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card compat-card animate-in">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">verified</span>Kompatibilita systému</span>
                </div>
                <div class="card-body">
                    <div class="compat-status" id="compatStatus">
                        <div class="compat-header">
                            <div class="compat-dot loading" id="compatDot"></div>
                            <span class="compat-label" id="compatLabel">Kontroluji kompatibilitu...</span>
                        </div>
                        <div class="compat-progress" id="compatProgress"><div class="compat-progress-bar" id="compatProgressBar"></div></div>
                        <div class="compat-checks" id="compatChecks">
                            <div class="compat-check" style="opacity:.5;"><span class="material-symbols-rounded">hourglass_top</span> Probíhá kontrola...</div>
                        </div>
                        <div class="compat-browser-info" id="compatBrowserInfo" style="display:none;"></div>
                        <div class="compat-reason" id="compatReason" style="display:none;"></div>
                    </div>
                </div>
            </div>

             
            <div class="card pending-section animate-in <?php echo ($pendingTasks == 0) ? 'no-tasks' : ''; ?>">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">assignment_late</span>Nesplněné úkoly</span>
                    <a href="./classes.php" class="card-link">Třídy </a>
                </div>
                <div class="card-body">
                    <?php if ($pendingTasks > 0): ?>
                    <div class="project-list">
                        <?php foreach (array_slice($pendingTasksList, 0, 5) as $task): ?>
                        <?php $classLink = !empty($task['classroom_id']) ? 'classes.php?classroom=' . intval($task['classroom_id']) : 'classes.php'; ?>
                        <a href="<?php echo $classLink; ?>" class="project-item" style="cursor:pointer;">
                            <div class="project-icon" style="background:linear-gradient(135deg,#ef4444,#dc2626);"><span class="material-symbols-rounded">assignment</span></div>
                            <div class="project-info">
                                <div class="project-name"><?php echo htmlspecialchars($task['title']); ?></div>
                                <div class="project-desc"><?php echo htmlspecialchars($task['class_name']); ?> · <?php echo htmlspecialchars($task['teacher_name']); ?></div>
                            </div>
                            <?php if (!empty($task['due_date'])): ?>
                            <?php
                                $dueTs = strtotime($task['due_date']);
                                $now = time();
                                $diffDays = (int)ceil(($dueTs - $now) / 86400);
                                if ($dueTs < $now) {
                                    $countdownText = 'po termínu';
                                    $countdownStyle = 'color:var(--danger);font-weight:600;';
                                } elseif ($diffDays === 0) {
                                    $countdownText = 'dnes';
                                    $countdownStyle = 'color:#f97316;font-weight:600;';
                                } elseif ($diffDays === 1) {
                                    $countdownText = 'zítra';
                                    $countdownStyle = 'color:#f97316;font-weight:600;';
                                } elseif ($diffDays <= 7) {
                                    $countdownText = 'zbývá ' . $diffDays . ' dní';
                                    $countdownStyle = 'color:#eab308;font-weight:500;';
                                } else {
                                    $countdownText = date('j. n. Y', $dueTs);
                                    $countdownStyle = 'color:var(--text-muted);';
                                }
                            ?>
                            <div class="project-time" style="<?php echo $countdownStyle; ?>" title="<?php echo date('j. n. Y', $dueTs); ?>">
                                <?php echo $countdownText; ?>
                            </div>
                            <?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="empty-state" style="display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;min-height:180px;"><span class="material-symbols-rounded">task_alt</span><p>Nemáte žádné nesplněné úkoly 🎉</p></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card news-section animate-in">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">campaign</span>Aktuality</span>
                    <span style="font-size:11px;color:var(--text-muted);">Changelog</span>
                </div>
                <div class="card-body">
                    <div class="news-scroll">
                        <?php
                        
                        $aktualityFile = __DIR__ . '/../../data/aktuality.yaml';
                        $aktualityItems = [];
                        if (file_exists($aktualityFile)) {
                            if (function_exists('yaml_parse_file')) {
                                $parsed = yaml_parse_file($aktualityFile);
                                $aktualityItems = $parsed['aktuality'] ?? [];
                            } else {
                                
                                $raw = file_get_contents($aktualityFile);
                                $current = null;
                                foreach (explode("\n", $raw) as $line) {
                                    if (preg_match('/^\s{2}- version:\s*"(.+)"/', $line, $m)) {
                                        if ($current) $aktualityItems[] = $current;
                                        $current = ['version' => $m[1], 'badge' => null, 'date' => null, 'color' => [], 'changes' => []];
                                    } elseif ($current !== null) {
                                        if (preg_match('/^\s{4}badge:\s*"(.+)"/', $line, $m)) $current['badge'] = $m[1];
                                        elseif (preg_match('/^\s{4}date:\s*"(.+)"/', $line, $m)) $current['date'] = $m[1];
                                        elseif (preg_match('/^\s{6}bg:\s*"(.+)"/', $line, $m)) $current['color']['bg'] = $m[1];
                                        elseif (preg_match('/^\s{6}border:\s*"(.+)"/', $line, $m)) $current['color']['border'] = $m[1];
                                        elseif (preg_match('/^\s{6}badge_bg:\s*"(.+)"/', $line, $m)) $current['color']['badge_bg'] = $m[1];
                                        elseif (preg_match('/^\s{6}badge_text:\s*"(.+)"/', $line, $m)) $current['color']['badge_text'] = $m[1];
                                        elseif (preg_match('/^\s{6}- "(.+)"/', $line, $m)) $current['changes'][] = $m[1];
                                    }
                                }
                                if ($current) $aktualityItems[] = $current;
                            }
                        }
                        foreach ($aktualityItems as $item):
                            $bg = htmlspecialchars($item['color']['bg'] ?? '#f8fafc');
                            $border = htmlspecialchars($item['color']['border'] ?? '#94a3b8');
                        ?>
                        <div class="news-item" style="background:<?= $bg ?>;border-left-color:<?= $border ?>;">
                            <div class="news-version">
                                <span>Verze <?= htmlspecialchars($item['version']) ?></span>
                                <?php if (!empty($item['badge'])): ?>
                                <span class="version-badge" style="background:<?= htmlspecialchars($item['color']['badge_bg'] ?? '#e2e8f0') ?>;color:<?= htmlspecialchars($item['color']['badge_text'] ?? '#475569') ?>;"><?= htmlspecialchars($item['badge']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($item['date'])): ?>
                            <div class="news-date"><?= htmlspecialchars($item['date']) ?></div>
                            <?php endif; ?>
                            <div class="news-changes"><ul>
                                <?php foreach ($item['changes'] as $change): ?>
                                <li><?= htmlspecialchars($change) ?></li>
                                <?php endforeach; ?>
                            </ul></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

             
            <div class="card groups-section animate-in">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">groups</span>Moje skupiny</span>
                    <a href="./groups.php" class="card-link">Spravovat </a>
                </div>
                <div class="card-body">
                    <?php if (count($myGroups) > 0): ?>
                    <div class="group-grid">
                        <?php foreach ($myGroups as $group): ?>
                        <a href="./groups.php" class="group-card" style="border-left-color:<?php echo htmlspecialchars($group['color'] ?: 'var(--primary)'); ?>;">
                            <div class="group-name"><?php echo htmlspecialchars($group['name']); ?></div>
                            <div class="group-meta"><?php echo $group['member_count']; ?> členů  <code><?php echo htmlspecialchars($group['pairing_id']); ?></code></div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="empty-state"><span class="material-symbols-rounded">group_add</span><p>Zatím nejste v žádné skupině</p><p style="font-size:12px;color:var(--text-muted);margin-top:4px;">Skupiny slouží ke spolupráci s ostatními uživateli. Vytvořte si vlastní nebo se přidejte k existující na stránce <a href="./groups.php" style="color:var(--primary);text-decoration:underline;">Skupiny</a>.</p></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card classes-section animate-in">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">school</span>Moje třídy</span>
                    <a href="./classes.php" class="card-link">Spravovat </a>
                </div>
                <div class="card-body">
                    <?php
                    
                    $allClasses = [];
                    $seenIds = [];
                    foreach ($myTeachingClasses as $c) {
                        $c['_role'] = 'teacher';
                        $allClasses[] = $c;
                        $seenIds[] = $c['id'];
                    }
                    foreach ($myStudentClasses as $c) {
                        if (!in_array($c['id'], $seenIds)) {
                            $c['_role'] = 'student';
                            $allClasses[] = $c;
                        }
                    }
                    if (count($allClasses) > 0): ?>
                    <div class="class-list">
                        <?php foreach (array_slice($allClasses, 0, 6) as $class): ?>
                        <a href="./classes.php<?php echo isset($class['id']) ? '?classroom=' . $class['id'] : ''; ?>" class="class-item-link">
                            <div class="class-avatar"><?php echo strtoupper(substr($class['class_name'], 0, 2)); ?></div>
                            <div class="class-info">
                                <div class="class-name"><?php echo htmlspecialchars($class['class_name']); ?></div>
                                <div class="class-subject"><?php echo htmlspecialchars($class['subject'] ?? ''); ?><?php if ($class['_role'] === 'teacher'): ?> <span style="font-size:10px;color:#6366f1;font-weight:600;">Vedu</span><?php else: ?> <span style="font-size:10px;color:#22c55e;font-weight:600;">Zapsán/a</span><?php endif; ?></div>
                            </div>
                            <?php if (isset($class['class_code'])): ?><span class="class-code"><?php echo htmlspecialchars($class['class_code']); ?></span><?php endif; ?>
                            <?php if (isset($class['student_count'])): ?><span class="class-code"><?php echo $class['student_count']; ?> žáků</span><?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="empty-state"><span class="material-symbols-rounded">school</span><p>Zatím nejste v žádné třídě</p><p style="font-size:12px;color:var(--text-muted);margin-top:4px;">Třídy vám umožní plnit úkoly od učitele a sledovat pokrok. Požádejte svého učitele o kód třídy a zadejte ho v sekci <a href="./classes.php" style="color:var(--primary);text-decoration:underline;">Třídy</a>.</p></div>
                    <?php endif; ?>
                </div>
            </div>

             
            <div class="card shared-section animate-in">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">share</span>Sdíleno se mnou</span>
                    <a href="./projects.php?view=shared" class="card-link">Zobrazit vše </a>
                </div>
                <div class="card-body">
                    <?php if (count($sharedWithMe) > 0): ?>
                    <div class="project-list">
                        <?php foreach ($sharedWithMe as $shared): ?>
                        <a href="../../lab/workspace.php?layout=<?php echo $shared['id']; ?>&readonly=1" class="shared-item nav-blockable-link">
                            <div class="shared-icon"><span class="material-symbols-rounded">share</span></div>
                            <div class="shared-info">
                                <div class="shared-name"><?php echo htmlspecialchars($shared['name']); ?></div>
                                <div class="shared-owner">od <?php echo htmlspecialchars($shared['owner_name']); ?></div>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="empty-state"><span class="material-symbols-rounded">folder_shared</span><p>Nikdo s vámi zatím nesdílel projekt</p><p style="font-size:12px;color:var(--text-muted);margin-top:4px;">Když s vámi někdo sdílí svou aparaturu, zobrazí se zde. Sdílet můžete i vy – v sekci <a href="./projects.php" style="color:var(--primary);text-decoration:underline;">Projekty</a> klikněte na tlačítko sdílení u libovolného projektu.</p></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card distribution-section animate-in" style="min-height:280px;">
                <div class="card-header">
                    <span class="card-title"><span class="material-symbols-rounded">bar_chart</span>Projekty podle složek</span>
                </div>
                <div class="card-body" style="flex:1;display:flex;align-items:center;justify-content:center;">
                    <div class="chart-container" style="width:100%;"><canvas id="distributionChart"></canvas></div>
                </div>
            </div>
        </div>
    </main>

     
    <footer class="site-footer">
        <div class="footer-inner">
            <div class="footer-grid">
                <div class="footer-about">
                    <div class="footer-about-logo">
                        <img src="../../logo.png" alt="PRELAB">
                        <div><h4>PRELAB</h4><span>Virtuální laboratoř</span></div>
                    </div>
                    <p>PRELAB je webová aplikace pro podporu výuky laboratorní techniky, která umožňuje studentům sestavovat virtuální chemické aparatury. Projekt vznikl jako iniciativa <a href="https://it.pedf.cuni.cz/" style="color:white;text-decoration:underline;opacity:0.9;">KITTV</a> a <a href="https://kchdch.pedf.cuni.cz/" style="color:white;text-decoration:underline;opacity:0.9;">KCHDCH</a> jako studijní opora na podporu vzdělávání.</p>
                    <div class="footer-tags">
                        <span class="footer-tag"><span class="material-symbols-rounded">science</span>Chemie</span>
                        <span class="footer-tag"><span class="material-symbols-rounded">school</span>Vzdělávání</span>
                        <span class="footer-tag"><span class="material-symbols-rounded">devices</span>Web App</span>
                    </div>
                </div>
                <div class="footer-col">
                    <h5>Rychlé odkazy</h5>
                    <ul>
                        <li><a href="../../lab/workspace.php"><span class="material-symbols-rounded">science</span>Laboratoř</a></li>
                        <li><a href="./projects.php"><span class="material-symbols-rounded">folder</span>Moje projekty</a></li>
                        <li><a href="./classes.php"><span class="material-symbols-rounded">school</span>Třídy</a></li>
                        <li><a href="./library.php"><span class="material-symbols-rounded">library_books</span>Knihovna</a></li>
                        <li><a href="./profile.php"><span class="material-symbols-rounded">person</span>Můj profil</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h5>Podpora</h5>
                    <ul>
                        <li><a href="./helpdesk.php"><span class="material-symbols-rounded">help</span>Nápověda</a></li>
                        <li><a href="#" onclick="openTroubleshooting();return false;"><span class="material-symbols-rounded">bug_report</span>Nahlásit problém</a></li>
                        <li><a href="mailto:tomekstepan@seznam.cz"><span class="material-symbols-rounded">mail</span>Kontakt</a></li>
                        <li><a href="https://is.cuni.cz/studium/dipl_st/index.php?id=a4a5e785a9980382b74ee6df33cbdb8a&tid=1&doo=detail&did=293731" target="_blank"><span class="material-symbols-rounded">description</span>Zadání SIS</a></li>
                        <li><a href="#" onclick="openTermsFromFooter();return false;"><span class="material-symbols-rounded">gavel</span>Podmínky užití</a></li>
                    </ul>
                </div>
                <div class="footer-col footer-institution">
                    <h5>Instituce</h5>
                    <a href="https://pedf.cuni.cz/PEDF-1.html" target="_blank" rel="noopener"><img src="../../pedf_logo.png" alt="Pedagogická fakulta UK"></a>
                    <p>
                        <a href="https://it.pedf.cuni.cz/">Katedra informačních technologií a technické výchovy (KITTV)</a><br>
                        <a href="https://kchdch.pedf.cuni.cz/">Katedra chemie a didaktiky chemie (KCHDCH)</a>
                    </p>
                </div>
            </div>
            <div class="footer-bottom">
                <div>&copy; <?php echo date('Y'); ?> PRELAB &middot; Štěpán Tomek &middot; KITTV a KCHDCH</div>
                <div style="display:flex;gap:20px;">
                    <a href="#" onclick="openTermsFromFooter();return false;">Ochrana soukromí</a>
                    <span>Verze 2.3.2</span>
                </div>
            </div>
        </div>
    </footer>

     
    <div class="modal-overlay" id="troubleshootingModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><span class="material-symbols-rounded">bug_report</span>Nahlásit problém</h3>
                <button class="modal-close" onclick="closeTroubleshooting()"><span class="material-symbols-rounded">close</span></button>
            </div>
            <div class="form-group">
                <label class="form-label">Kategorie problému</label>
                <select id="troubleCategory" class="form-select">
                    <option value="bug">Chyba v aplikaci</option>
                    <option value="feature">Návrh na vylepšení</option>
                    <option value="ui">Problém s rozhraním</option>
                    <option value="performance">Pomalá odezva</option>
                    <option value="data">Problém s daty</option>
                    <option value="other">Jiné</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Popis problému</label>
                <textarea id="troubleDescription" class="form-textarea" placeholder="Popište co se stalo, co jste očekávali a kroky k reprodukci problému"></textarea>
            </div>
            <div class="modal-actions">
                <button class="btn-cancel" onclick="closeTroubleshooting()">Zrušit</button>
                <button class="btn-submit" onclick="submitTroubleshooting()">Odeslat</button>
            </div>
        </div>
    </div>

     
    <div class="modal-overlay" id="termsModal" style="z-index:10000;">
        <div class="modal-box" style="max-width:640px;max-height:85vh;display:flex;flex-direction:column;">
            <div class="modal-header" style="flex-shrink:0;">
                <h3><span class="material-symbols-rounded">gavel</span>Podmínky používání platformy PRELAB</h3>
                <button class="modal-close" onclick="closeTermsModal()"><span class="material-symbols-rounded">close</span></button>
            </div>
            <div style="padding:20px;overflow-y:auto;flex:1;font-size:13px;line-height:1.8;color:#334155;">
                <p><strong>Poslední aktualizace:</strong> <?php echo date('j. n. Y'); ?></p>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">1. Obecné informace</h4>
                <p>Platforma PRELAB (dále jen „aplikace") je webová aplikace pro podporu výuky laboratorní techniky, která vznikla jako <strong>bakalářská práce</strong> v rámci <strong>Katedry chemie a didaktiky chemie (KCHDCH)</strong> ve spolupráci s <strong>Katedrou informačních technologií a technické výchovy (KITTV)</strong>. Aplikace je v současnosti ve fázi <strong>beta testování</strong> a může obsahovat chyby nebo neúplné funkce.</p>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">2. Beta testování</h4>
                <p>Tato aplikace je poskytována <strong>ve zkušební verzi (beta)</strong>. To znamená, že:</p>
                <ul style="padding-left:18px;margin:6px 0;"><li>Funkce se mohou měnit bez předchozího upozornění.</li><li>Mohou se vyskytnout chyby, výpadky nebo ztráta dat.</li><li>Aplikace je určena primárně pro testovací a vzdělávací účely.</li></ul>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">3. Bezpečnost hesel</h4>
                <p>Vaše heslo je ukládáno v <strong>hashované (zašifrované) podobě</strong> a nemůže být přečteno ani administrátorem (Štěpánem Tomkem) systému. Přesto <strong>důrazně doporučujeme</strong>:</p>
                <ul style="padding-left:18px;margin:6px 0;"><li><strong>Nepoužívejte stejné heslo</strong>, které používáte u jiných služeb.</li><li>Zvolte si unikátní heslo určené výhradně pro tuto platformu.</li><li>Heslo by mělo mít alespoň 8 znaků.</li></ul>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">4. Sběr dat a cookies</h4>
                <p>Za účelem zkvalitnění a vylepšení aplikace <strong>sbíráme a zpracováváme</strong> následující údaje:</p>
                <ul style="padding-left:18px;margin:6px 0;"><li><strong>Cookies</strong> – pro zajištění přihlášení a správného fungování relací.</li><li><strong>Data o používání</strong> – anonymizované statistiky.</li><li><strong>Údaje z registrace</strong> – jméno, e-mail, role.</li><li><strong>Technické informace</strong> – typ prohlížeče, rozlišení, OS.</li></ul>
                <p>Data jsou využívána <strong>výhradně pro účely vylepšení aplikace a výzkumné účely</strong> v rámci bakalářské práce.</p>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">5. Akademický účel</h4>
                <p>Aplikace PRELAB je <strong>akademický projekt</strong>. Výsledky testování a zpětná vazba mohou být anonymizovaně použity v bakalářské práci a souvisejících akademických publikacích.</p>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">6. Odpovědnost</h4>
                <p>Autor negarantuje nepřetržitý provoz aplikace ani bezchybnost všech funkcí. Aplikace je poskytována „tak, jak je" (<em>as is</em>).</p>
                <h4 style="font-size:14px;font-weight:700;color:#1e293b;margin:18px 0 6px;">7. Kontakt</h4>
                <p>V případě dotazů nebo žádostí o smazání účtu: <a href="mailto:tomekstepan@seznam.cz" style="color:#6366f1;">tomekstepan@seznam.cz</a></p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
     
    function checkCompatibility() {
        const results = [];
        const ua = navigator.userAgent;

         
        const isChrome = /Chrome\//.test(ua) && !/Edg\//.test(ua) && !/OPR\//.test(ua);
        const isEdge = /Edg\//.test(ua);
        const isFirefox = /Firefox\//.test(ua);
        const isOpera = /OPR\//.test(ua);
        const isSafari = /Safari\//.test(ua) && !/Chrome\//.test(ua);
        let browserName = 'Neznámý';
        let browserVersion = '';
        if (isChrome) { browserName = 'Google Chrome'; browserVersion = (ua.match(/Chrome\/(\d+)/) || [])[1] || ''; }
        else if (isEdge) { browserName = 'Microsoft Edge'; browserVersion = (ua.match(/Edg\/(\d+)/) || [])[1] || ''; }
        else if (isFirefox) { browserName = 'Mozilla Firefox'; browserVersion = (ua.match(/Firefox\/(\d+)/) || [])[1] || ''; }
        else if (isOpera) { browserName = 'Opera'; browserVersion = (ua.match(/OPR\/(\d+)/) || [])[1] || ''; }
        else if (isSafari) { browserName = 'Safari'; browserVersion = (ua.match(/Version\/(\d+)/) || [])[1] || ''; }
        const browserOk = isChrome || isEdge || isFirefox || isOpera || isSafari;
        results.push({ label: 'Prohlížeč', value: browserName + (browserVersion ? ' v' + browserVersion : ''), ok: browserOk, reason: browserOk ? '' : 'Nepodporovaný prohlížeč. Použijte Chrome, Edge, Firefox, Opera nebo Safari.' });

         
        const sw = window.innerWidth;
        const swOk = sw >= 1024;
        results.push({ label: 'Šířka okna', value: sw + 'px', ok: swOk, reason: swOk ? '' : 'Minimální šířka okna je 1024px. Zvětšete okno prohlížeče.' });

         
        const rw = screen.width, rh = screen.height;
        const resOk = rw >= 1024 && rh >= 600;
        results.push({ label: 'Rozlišení', value: rw + '×' + rh, ok: resOk, reason: resOk ? '' : 'Minimální rozlišení je 1024×600.' });

         
        const hasTouch = 'ontouchstart' in window || navigator.maxTouchPoints > 0;
        const isMobile = /Android|iPhone|iPad|iPod|Opera Mini|IEMobile|WPDesktop/i.test(ua) && hasTouch && sw < 1024;
        results.push({ label: 'Zařízení', value: isMobile ? 'Mobilní telefon' : (hasTouch ? 'Tablet / Dotykové' : 'Desktop'), ok: !isMobile, reason: isMobile ? 'Aplikace není plně kompatibilní s mobilními telefony.' : '' });

         
        const svgOk = !!document.createElementNS && !!document.createElementNS('http://www.w3.org/2000/svg', 'svg').createSVGRect;
        results.push({ label: 'SVG podpora', value: svgOk ? 'Podporováno' : 'Nepodporováno', ok: svgOk, reason: svgOk ? '' : 'Prohlížeč nepodporuje SVG. Je vyžadován moderní prohlížeč.' });

         
        let es6Ok = false;
        try { eval('let x = () => {}; class A {}'); es6Ok = true; } catch(e) {}
        results.push({ label: 'JavaScript ES6+', value: es6Ok ? 'Podporováno' : 'Nepodporováno', ok: es6Ok, reason: es6Ok ? '' : 'Prohlížeč nepodporuje moderní JavaScript. Aktualizujte prohlížeč.' });

         
        results._browser = browserName + (browserVersion ? ' ' + browserVersion : '');
        results._os = /Windows/i.test(ua) ? 'Windows' : /Mac/i.test(ua) ? 'macOS' : /Linux/i.test(ua) ? 'Linux' : /Android/i.test(ua) ? 'Android' : /iPhone|iPad|iPod/i.test(ua) ? 'iOS' : 'Neznámý';
        results._screen = rw + '×' + rh;
        results._window = sw + '×' + window.innerHeight;
        results._touch = hasTouch;
        results._dpr = window.devicePixelRatio || 1;

        return results;
    }

    function renderCompatibility() {
        const dot = document.getElementById('compatDot');
        const label = document.getElementById('compatLabel');
        const checksEl = document.getElementById('compatChecks');
        const reasonEl = document.getElementById('compatReason');
        const browserInfoEl = document.getElementById('compatBrowserInfo');
        const banner = document.getElementById('incompatBannerMain');
        const progressBar = document.getElementById('compatProgressBar');
        const statusEl = document.getElementById('compatStatus');

         
        if (dot) dot.className = 'compat-dot loading';
        if (label) label.textContent = 'Kontroluji kompatibilitu...';
        if (progressBar) progressBar.style.width = '0%';

         
        const results = checkCompatibility();
        const totalChecks = results.length;
        let currentCheck = 0;

        function showNextCheck() {
            if (currentCheck >= totalChecks) {
                finishCheck();
                return;
            }
            const r = results[currentCheck];
            const pct = Math.round(((currentCheck + 1) / totalChecks) * 100);
            if (progressBar) progressBar.style.width = pct + '%';

             
            if (checksEl) {
                checksEl.innerHTML = results.slice(0, currentCheck + 1).map(r =>
                    '<div class="compat-check ' + (r.ok ? 'pass' : 'fail') + '">' +
                    '<span class="material-symbols-rounded">' + (r.ok ? 'check_circle' : 'cancel') + '</span>' +
                    '<span>' + r.label + '</span>' +
                    '<span class="compat-value">' + r.value + '</span>' +
                    '</div>'
                ).join('');
            }

            currentCheck++;
            setTimeout(showNextCheck, 180);
        }

        function finishCheck() {
            const allOk = results.every(r => r.ok);

            if (dot) dot.className = 'compat-dot ' + (allOk ? 'ok' : 'fail');
            if (label) label.textContent = allOk ? 'Systém je kompatibilní' : 'Zjištěny problémy s kompatibilitou';
            if (statusEl) statusEl.className = 'compat-status ' + (allOk ? 'compat-ok' : 'compat-fail');

             
            if (browserInfoEl) {
                browserInfoEl.style.display = 'block';
                browserInfoEl.innerHTML =
                    '<strong>Prohlížeč:</strong> ' + results._browser + '<br>' +
                    '<strong>OS:</strong> ' + results._os + '<br>' +
                    '<strong>Rozlišení:</strong> ' + results._screen + ' (okno ' + results._window + ')' + '<br>' +
                    '<strong>DPR:</strong> ' + results._dpr.toFixed(1) + 'x' +
                    (results._touch ? ' &nbsp;|&nbsp; <strong>Dotyk:</strong> Ano' : '');
            }

            if (!allOk) {
                const reasons = results.filter(r => !r.ok).map(r => r.reason);
                if (reasonEl) { reasonEl.style.display = 'block'; reasonEl.innerHTML = '<strong>Důvod:</strong> ' + reasons.join(' '); }
                if (banner) {
                    banner.style.display = 'flex';
                    document.getElementById('incompatMessageMain').textContent = reasons.join(' ');
                }
                 
                document.querySelectorAll('.nav-blockable').forEach(el => el.classList.add('blocked'));
                document.querySelectorAll('.nav-blockable a, .nav-blockable-link').forEach(link => {
                    link.addEventListener('click', function(e) {
                        if (this.closest('.blocked') || this.classList.contains('blocked')) {
                            e.preventDefault();
                            e.stopPropagation();
                            alert('Váš systém nesplňuje minimální požadavky:\n\n' + reasons.join('\n') + '\n\nPřed použitím aplikace prosím vyřešte tyto problémy.');
                        }
                    }, true);
                });
                 
                document.querySelectorAll('.card.recent-projects, .card.shared-section, .card.distribution-section').forEach(el => {
                    el.classList.add('dashboard-blocked');
                });
            } else {
                if (reasonEl) { reasonEl.style.display = 'none'; reasonEl.innerHTML = ''; }
                if (banner) banner.style.display = 'none';
                document.querySelectorAll('.nav-blockable').forEach(el => el.classList.remove('blocked'));
            }
        }

         
        setTimeout(showNextCheck, 400);
    }

     
    renderCompatibility();
     
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(renderCompatibility, 500);
    });

     
    function toggleDropdown() {
        const dd = document.getElementById('userDropdown');
        if (dd) dd.classList.toggle('show');
    }
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.user-section')) {
            const dd = document.getElementById('userDropdown');
            if (dd) dd.classList.remove('show');
        }
    });

     
    function toggleMobileNav() {
        const overlay = document.getElementById('mobileNavOverlay');
        if (overlay) {
            overlay.classList.toggle('show');
            document.body.style.overflow = overlay.classList.contains('show') ? 'hidden' : '';
        }
    }
    function closeMobileNav() {
        const overlay = document.getElementById('mobileNavOverlay');
        if (overlay) {
            overlay.classList.remove('show');
            document.body.style.overflow = '';
        }
    }

     
    (function() {
        const ctx = document.getElementById('distributionChart');
        if (!ctx) return;
        const rawData = <?php echo json_encode(array_values($projectDistribution)); ?>;
        const rawLabels = <?php echo json_encode(array_keys($projectDistribution)); ?>;
        if (!rawData.length) {
            ctx.parentElement.innerHTML = '<div style="text-align:center;color:var(--text-muted);font-size:13px;padding:20px;"><span class="material-symbols-rounded" style="font-size:36px;display:block;margin-bottom:8px;opacity:.3;">folder_open</span>Zatím nemáte projekty ve složkách<br><span style="font-size:11px;">Složky si vytvoříte v sekci <a href="./projects.php" style="color:var(--primary);">Projekty</a> pro lepší organizaci.</span></div>';
            return;
        }
        const colors = ['#6366f1','#8b5cf6','#a78bfa','#c4b5fd','#818cf8','#6d28d9','#7c3aed','#5b21b6'];
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rawLabels,
                datasets: [{
                    label: 'Počet projektů',
                    data: rawData,
                    backgroundColor: rawLabels.map((_, i) => colors[i % colors.length]),
                    borderRadius: 6,
                    borderSkipped: false,
                    maxBarThickness: 48
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1e293b',
                        titleFont: { size: 12, weight: '600' },
                        bodyFont: { size: 12 },
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: function(c) { return c.parsed.y + (c.parsed.y === 1 ? ' projekt' : c.parsed.y < 5 ? ' projekty' : ' projektů'); }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 11, weight: '500' }, color: '#64748b' }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1, font: { size: 11 }, color: '#94a3b8' },
                        grid: { color: 'rgba(0,0,0,0.04)' }
                    }
                }
            }
        });
    })();

     
    function openTroubleshooting() {
        const m = document.getElementById('troubleshootingModal');
        if (m) m.classList.add('show');
    }
    function closeTroubleshooting() {
        const m = document.getElementById('troubleshootingModal');
        if (m) m.classList.remove('show');
    }
    function submitTroubleshooting() {
        const cat = document.getElementById('troubleCategory').value;
        const desc = document.getElementById('troubleDescription').value;
        if (!desc.trim()) { alert('Vyplňte prosím popis problému.'); return; }
        fetch('../api/troubleshooting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ category: cat, description: desc })
        })
        .then(r => r.json())
        .then(d => { alert(d.success ? 'Děkujeme za nahlášení!' : ('Chyba: ' + (d.error || 'Neznámá chyba'))); closeTroubleshooting(); })
        .catch(() => { alert('Nepodařilo se odeslat hlášení.'); });
    }

     
    function openTermsFromFooter() {
        const m = document.getElementById('termsModal');
        if (m) m.classList.add('show');
    }
    function closeTermsModal() {
        const m = document.getElementById('termsModal');
        if (m) m.classList.remove('show');
    }
    document.getElementById('termsModal')?.addEventListener('click', function(e) {
        if (e.target === this) closeTermsModal();
    });

     
    document.querySelectorAll('.animate-in').forEach((el, i) => { el.style.animationDelay = (i * 0.06) + 's'; });
    </script>

<?php

require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('dashboard');
?>

 
<script>
(function() {
  function injectTutorialToggle() {
    const nav = document.querySelector('.prelab-tutorial__nav');
    if (!nav || nav.querySelector('#tutToggleLabel')) return;
    const isDisabled = localStorage.getItem('prelab_tutorials_all_disabled') === '1';
    const label = document.createElement('label');
    label.id = 'tutToggleLabel';
    label.className = 'tut-onoff-toggle';
    label.title = 'Zapnout / vypnout průvodce';
    label.innerHTML = `
      <input type="checkbox" id="tutToggleInput" ${isDisabled ? '' : 'checked'}>
      <span class="tut-toggle-track"><span class="tut-toggle-thumb"></span></span>
      <span class="tut-toggle-text">${isDisabled ? 'Vypnuto' : 'Zapnuto'}</span>
    `;
     
    const nextBtn = nav.querySelector('#tutNext');
    nav.insertBefore(label, nextBtn);
    label.querySelector('#tutToggleInput').addEventListener('change', function() {
      if (this.checked) {
        try { localStorage.removeItem('prelab_tutorials_all_disabled'); } catch(e) {}
        label.querySelector('.tut-toggle-text').textContent = 'Zapnuto';
      } else {
        try { localStorage.setItem('prelab_tutorials_all_disabled', '1'); } catch(e) {}
        label.querySelector('.tut-toggle-text').textContent = 'Vypnuto';
        if (window.PrelabTutorial) window.PrelabTutorial.close();
      }
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', injectTutorialToggle);
  } else {
    injectTutorialToggle();
  }
})();
</script>
<style>
.tut-onoff-toggle {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  cursor: pointer;
  user-select: none;
  padding: 4px 8px;
  border-radius: 20px;
  transition: background 0.15s;
}
.tut-onoff-toggle:hover { background: rgba(255,255,255,0.1); }
.tut-onoff-toggle input { display: none; }
.tut-toggle-track {
  width: 36px; height: 20px;
  background: rgba(255,255,255,0.25);
  border-radius: 10px;
  position: relative;
  transition: background 0.2s;
  flex-shrink: 0;
}
.tut-onoff-toggle input:checked ~ .tut-toggle-track { background: #22c55e; }
.tut-toggle-thumb {
  position: absolute;
  top: 3px; left: 3px;
  width: 14px; height: 14px;
  background: white;
  border-radius: 50%;
  transition: transform 0.2s;
  box-shadow: 0 1px 3px rgba(0,0,0,0.3);
}
.tut-onoff-toggle input:checked ~ .tut-toggle-track .tut-toggle-thumb { transform: translateX(16px); }
.tut-toggle-text {
  font-size: 12px;
  font-weight: 600;
  color: rgba(255,255,255,0.85);
  min-width: 46px;
}
</style>
</body>
</html>
