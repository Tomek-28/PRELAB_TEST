<?php





error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];
$currentPage = 'league';

function leagueInitials(string $name): string {
    $name = trim($name);
    if ($name === '') {
        return '?';
    }
    $parts = preg_split('/\s+/u', $name);
    $initials = '';
    foreach ($parts as $part) {
        if ($part === '') continue;
        if (function_exists('mb_substr')) {
            $initials .= mb_substr($part, 0, 1, 'UTF-8');
        } else {
            $initials .= substr($part, 0, 1);
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }
    if ($initials === '') {
        $initials = function_exists('mb_substr') ? mb_substr($name, 0, 1, 'UTF-8') : substr($name, 0, 1);
    }
    return function_exists('mb_strtoupper') ? mb_strtoupper($initials, 'UTF-8') : strtoupper($initials);
}


$leaderboard = [];
$userPosition = null;
$userScore = 0;
$totalPlayers = 0;
$positionRange = '';

try {
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN hide_name_in_league TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'If 1, user name is hidden in league'");
    } catch (Exception $e) {
        
    }

    
    $useNewTable = false;
    try {
        $checkStmt = $pdo->query("SELECT 1 FROM user_challenge_scores LIMIT 1");
        $useNewTable = true;
    } catch (Exception $e) {
        $useNewTable = false;
    }
    
    if ($useNewTable) {
        
        $stmt = $pdo->prepare("
            SELECT 
                u.id as user_id,
                u.name as username,
                u.role,
                COALESCE(u.hide_name_in_league, 1) as hide_name_in_league,
                COALESCE(SUM(ucs.best_score), 0) as total_score,
                COUNT(DISTINCT CASE WHEN ucs.best_score > 0 THEN ucs.challenge_id END) as completed_challenges
            FROM users u
            LEFT JOIN user_challenge_scores ucs ON u.id = ucs.user_id
            GROUP BY u.id, u.name, u.role, u.hide_name_in_league
            HAVING total_score > 0
            ORDER BY total_score DESC, completed_challenges DESC, u.name ASC
        ");
    } else {
        
        $stmt = $pdo->prepare("
            SELECT 
                u.id as user_id,
                u.name as username,
                u.role,
                COALESCE(u.hide_name_in_league, 1) as hide_name_in_league,
                COALESCE(SUM(best_scores.max_score), 0) as total_score,
                COUNT(DISTINCT best_scores.challenge_id) as completed_challenges
            FROM users u
            LEFT JOIN (
                SELECT 
                    user_id,
                    challenge_id,
                    MAX(COALESCE(final_score, 0)) as max_score
                FROM challenge_attempts
                WHERE status = 'completed' AND is_correct = TRUE
                GROUP BY user_id, challenge_id
            ) as best_scores ON u.id = best_scores.user_id
            GROUP BY u.id, u.name, u.role, u.hide_name_in_league
            HAVING total_score > 0
            ORDER BY total_score DESC, completed_challenges DESC, u.name ASC
        ");
    }
    
    $stmt->execute();
    $allUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $totalPlayers = count($allUsers);
    
    
    $currentPosition = 1;
    $previousScore = null;
    $positionStartIndex = 0;
    
    foreach ($allUsers as $index => $user) {
        if ($previousScore !== null && $user['total_score'] < $previousScore) {
            $currentPosition = $index + 1;
            $positionStartIndex = $index;
        }
        
        $allUsers[$index]['position'] = $currentPosition;
        
        
        if ($user['user_id'] == $userId) {
            $userPosition = $currentPosition;
            $userScore = (int)$user['total_score'];
            
            
            $sameScoreCount = 0;
            foreach ($allUsers as $u) {
                if ((int)$u['total_score'] === $userScore) {
                    $sameScoreCount++;
                }
            }
            
            if ($sameScoreCount > 1) {
                $positionRange = $currentPosition . '. - ' . ($currentPosition + $sameScoreCount - 1) . '.';
            } else {
                $positionRange = $currentPosition . '.';
            }
        }
        
        $previousScore = $user['total_score'];
    }
    
    $leaderboard = $allUsers;
    
} catch (Exception $e) {
    error_log("League error: " . $e->getMessage());
}


if ($userPosition === null) {
    $positionRange = 'Mimo žebříček';
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="apple-touch-icon" sizes="76x76" href="../assets/img/apple-icon.png">
    <link rel="icon" type="image/png" href="../../logo.png">
    <title>Liga - Umístění | PRELAB</title>
    
     
    <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
    <link href="../assets/css/nucleo-icons.css" rel="stylesheet" />
    <link href="../assets/css/nucleo-svg.css" rel="stylesheet" />
    <script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
    <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet" />
    
    <style>
        


        
        .league-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .league-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .league-header h1 {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }
        
        .league-header p {
            color: #64748b;
            font-size: 1.1rem;
        }
        
         
        .podium-section {
            margin-bottom: 50px;
        }
        
        .podium {
            display: flex;
            justify-content: center;
            align-items: flex-end;
            gap: 10px;
            height: 320px;
            perspective: 1000px;
        }
        
        .podium-place {
            display: flex;
            flex-direction: column;
            align-items: center;
            animation: podiumRise 0.8s ease-out forwards;
            opacity: 0;
            transform: translateY(50px);
        }
        
        .podium-place:nth-child(1) { animation-delay: 0.4s; }
        .podium-place:nth-child(2) { animation-delay: 0.2s; }
        .podium-place:nth-child(3) { animation-delay: 0.6s; }
        
        @keyframes podiumRise {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .podium-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            color: white;
            margin-bottom: 10px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.2);
            position: relative;
        }
        
        .podium-avatar::after {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 50%;
            border: 3px solid;
            border-color: inherit;
            opacity: 0.3;
        }
        
         
        .podium-place.first .podium-avatar {
            width: 90px;
            height: 90px;
            font-size: 36px;
        }
        
         
        .podium-place.second .podium-avatar {
            width: 70px;
            height: 70px;
            font-size: 28px;
        }
        
         
        .podium-place.third .podium-avatar {
            width: 70px;
            height: 70px;
            font-size: 28px;
        }

        .podium-avatar.is-role-student,
        .lb-avatar.is-role-student {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            border-color: #60a5fa;
        }

        .podium-avatar.is-role-teacher,
        .lb-avatar.is-role-teacher {
            background: linear-gradient(135deg, #8b5cf6, #7c3aed);
            border-color: #a78bfa;
        }

        .podium-avatar.is-hidden,
        .lb-avatar.is-hidden {
            background: linear-gradient(135deg, #94a3b8, #64748b);
            border-color: #cbd5e1;
            color: transparent;
        }
        
        .podium-name {
            font-weight: 700;
            font-size: 1rem;
            color: #1e293b;
            margin-bottom: 5px;
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            text-align: center;
        }
        
        .podium-score {
            font-weight: 800;
            font-size: 1.3rem;
            margin-bottom: 15px;
        }
        
        .podium-place.first .podium-score { color: #f59e0b; }
        .podium-place.second .podium-score { color: #6366f1; }
        .podium-place.third .podium-score { color: #ec4899; }
        
        .podium-stand {
            width: 100px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            font-weight: 900;
            color: white;
            border-radius: 12px 12px 0 0;
            box-shadow: 0 -5px 20px rgba(0,0,0,0.1);
        }
        
        .podium-place.first .podium-stand {
            background: linear-gradient(180deg, #fbbf24, #f59e0b);
            height: 140px;
            width: 120px;
        }
        
        .podium-place.second .podium-stand {
            background: linear-gradient(180deg, #818cf8, #6366f1);
            height: 100px;
        }
        
        .podium-place.third .podium-stand {
            background: linear-gradient(180deg, #f472b6, #ec4899);
            height: 70px;
        }
        
         
        .your-position-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 20px;
            padding: 30px;
            color: white;
            text-align: center;
            margin-bottom: 40px;
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.3);
            position: relative;
            overflow: hidden;
        }
        
        .your-position-card::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 60%);
            animation: shimmer 3s infinite;
        }
        
        @keyframes shimmer {
            0%, 100% { transform: rotate(0deg); }
            50% { transform: rotate(180deg); }
        }
        
        .your-position-label {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        
        .your-position-rank {
            font-size: 4rem;
            font-weight: 900;
            line-height: 1;
            margin-bottom: 10px;
            text-shadow: 0 4px 20px rgba(0,0,0,0.2);
        }
        
        .your-position-score {
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .your-position-total {
            font-size: 0.85rem;
            opacity: 0.8;
            margin-top: 10px;
        }
        
         
        .leaderboard-table {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0,0,0,0.08);
        }
        
        .leaderboard-title {
            padding: 20px 25px;
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
            border-bottom: 1px solid #e2e8f0;
            font-weight: 700;
            font-size: 1.1rem;
            color: #1e293b;
        }
        
        .leaderboard-row {
            display: flex;
            align-items: center;
            padding: 15px 25px;
            border-bottom: 1px solid #f1f5f9;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: default;
            position: relative;
            overflow: hidden;
        }
        
        .leaderboard-row::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--hover-color, linear-gradient(135deg, #667eea, #764ba2));
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .leaderboard-row:hover {
            transform: translateX(8px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.12);
            background: linear-gradient(90deg, rgba(248, 250, 252, 0.8), white);
        }
        
        .leaderboard-row:hover::before {
            opacity: 1;
        }
        
        .leaderboard-row:hover .lb-avatar {
            transform: scale(1.1);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .leaderboard-row.current-user {
            background: linear-gradient(135deg, #ede9fe, #ddd6fe);
            border-left: 4px solid #8b5cf6;
        }
        
        .leaderboard-row.current-user:hover {
            background: linear-gradient(135deg, #e4e0fc, #d4cffc);
        }
        
        .leaderboard-row:last-child {
            border-bottom: none;
        }
        
         
        .leaderboard-row.zero-score {
            opacity: 0.6;
        }
        
        .leaderboard-row.zero-score .lb-score {
            background: #f1f5f9;
            color: #94a3b8;
        }
        
        .lb-rank {
            width: 50px;
            font-weight: 800;
            font-size: 1.1rem;
            color: #64748b;
        }
        
        .lb-rank.top-1 { color: #f59e0b; }
        .lb-rank.top-2 { color: #6366f1; }
        .lb-rank.top-3 { color: #ec4899; }
        
        .lb-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: white;
            margin-right: 15px;
            font-size: 16px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .lb-name {
            flex: 1;
            font-weight: 600;
            color: #1e293b;
        }
        
        .lb-score {
            font-weight: 800;
            font-size: 1.1rem;
            color: #059669;
            background: #d1fae5;
            padding: 6px 14px;
            border-radius: 20px;
        }
        
        .lb-challenges {
            margin-left: 15px;
            font-size: 0.85rem;
            color: #94a3b8;
        }
        
         
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #94a3b8;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
         
        .trophy-badge {
            position: absolute;
            top: -10px;
            right: -10px;
            font-size: 1.5rem;
            animation: bounce 2s infinite;
        }
        
        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
        }
        
         
        @media (max-width: 600px) {
            .podium {
                height: 250px;
                gap: 5px;
            }
            
            .podium-avatar {
                width: 50px;
                height: 50px;
                font-size: 20px;
            }
            
            .podium-place.first .podium-avatar {
                width: 65px;
                height: 65px;
                font-size: 26px;
            }
            
            .podium-stand {
                width: 80px;
            }
            
            .podium-place.first .podium-stand {
                width: 90px;
                height: 100px;
            }
            
            .podium-place.second .podium-stand {
                height: 70px;
            }
            
            .podium-place.third .podium-stand {
                height: 50px;
            }
            
            .your-position-rank {
                font-size: 3rem;
            }
        }
    </style>
</head>

<body class="g-sidenav-show bg-gray-100">
    <?php $currentPage = 'league'; include '../includes/sidebar.php'; ?>
    
    <main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">
         
        <nav class="navbar navbar-main navbar-expand-lg px-0 mx-3 shadow-none border-radius-xl" id="navbarBlur" data-scroll="true">
            <div class="container-fluid py-1 px-3">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb bg-transparent mb-0 pb-0 pt-1 px-0 me-sm-6 me-5">
                        <li class="breadcrumb-item text-sm"><a class="opacity-5 text-dark" href="javascript:;">PRELAB</a></li>
                        <li class="breadcrumb-item text-sm text-dark active" aria-current="page">Liga</li>
                    </ol>
                    <h6 class="font-weight-bolder mb-0">Liga - Umístění</h6>
                </nav>
            </div>
        </nav>
         
        
        <div class="container-fluid py-2">
            <div class="league-container">
                 
                <div class="league-header">
                    <h1>🏆 Liga PRELAB</h1>
                    <p>Celkové body za všechny dokončené úlohy</p>
                </div>
                
                <?php $top3 = array_slice($leaderboard, 0, 3); ?>
                
                <?php if (count($top3) >= 3): ?>
                 
                <div class="podium-section">
                    <div class="podium">
                         
                        <div class="podium-place second">
                            <?php
                                $p2Role = strtolower((string)($top3[1]['role'] ?? 'student'));
                                $p2Hidden = (int)($top3[1]['hide_name_in_league'] ?? 1) === 1;
                                $p2RoleClass = in_array($p2Role, ['teacher', 'admin', 'učitel'], true) ? 'is-role-teacher' : 'is-role-student';
                                $p2Name = $p2Hidden ? 'Skrytý chemik/chemička' : (string)($top3[1]['username'] ?? '---');
                            ?>
                            <div class="podium-avatar <?= $p2Hidden ? 'is-hidden' : $p2RoleClass ?>">
                                <?= $p2Hidden ? '' : htmlspecialchars(leagueInitials((string)$top3[1]['username'])) ?>
                            </div>
                            <div class="podium-name"><?= htmlspecialchars($p2Name) ?></div>
                            <div class="podium-score"><?= number_format($top3[1]['total_score'] ?? 0) ?> b</div>
                            <div class="podium-stand">2</div>
                        </div>
                        
                         
                        <div class="podium-place first">
                            <?php
                                $p1Role = strtolower((string)($top3[0]['role'] ?? 'student'));
                                $p1Hidden = (int)($top3[0]['hide_name_in_league'] ?? 1) === 1;
                                $p1RoleClass = in_array($p1Role, ['teacher', 'admin', 'učitel'], true) ? 'is-role-teacher' : 'is-role-student';
                                $p1Name = $p1Hidden ? 'Skrytý chemik/chemička' : (string)($top3[0]['username'] ?? '---');
                            ?>
                            <div class="podium-avatar <?= $p1Hidden ? 'is-hidden' : $p1RoleClass ?>">
                                <?= $p1Hidden ? '' : htmlspecialchars(leagueInitials((string)$top3[0]['username'])) ?>
                            </div>
                            <div class="podium-name"><?= htmlspecialchars($p1Name) ?></div>
                            <div class="podium-score"><?= number_format($top3[0]['total_score'] ?? 0) ?> b</div>
                            <div class="podium-stand">1</div>
                        </div>
                        
                         
                        <div class="podium-place third">
                            <?php
                                $p3Role = strtolower((string)($top3[2]['role'] ?? 'student'));
                                $p3Hidden = (int)($top3[2]['hide_name_in_league'] ?? 1) === 1;
                                $p3RoleClass = in_array($p3Role, ['teacher', 'admin', 'učitel'], true) ? 'is-role-teacher' : 'is-role-student';
                                $p3Name = $p3Hidden ? 'Skrytý chemik/chemička' : (string)($top3[2]['username'] ?? '---');
                            ?>
                            <div class="podium-avatar <?= $p3Hidden ? 'is-hidden' : $p3RoleClass ?>">
                                <?= $p3Hidden ? '' : htmlspecialchars(leagueInitials((string)$top3[2]['username'])) ?>
                            </div>
                            <div class="podium-name"><?= htmlspecialchars($p3Name) ?></div>
                            <div class="podium-score"><?= number_format($top3[2]['total_score'] ?? 0) ?> b</div>
                            <div class="podium-stand">3</div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                 
                <div class="your-position-card">
                    <div class="your-position-label">Vaše umístění</div>
                    <div class="your-position-rank"><?= $positionRange ?: '—' ?></div>
                    <div class="your-position-score"><?= number_format($userScore) ?> bodů</div>
                    <div class="your-position-total">z <?= $totalPlayers ?> hráčů</div>
                </div>
                
                 
                <div class="leaderboard-table">
                    <div class="leaderboard-title">
                        <i class="fas fa-list-ol me-2"></i> Kompletní žebříček
                    </div>
                    
                    <?php if (empty($leaderboard)): ?>
                    <div class="empty-state">
                        <i class="fas fa-trophy"></i>
                        <h5>Zatím žádné záznamy</h5>
                        <p>Buďte první, kdo dokončí úlohu a získá body!</p>
                        <a href="../../lab/workspace.php" class="btn btn-primary mt-3">
                            <i class="fas fa-flask me-2"></i> Vstoupit do laboratoře
                        </a>
                    </div>
                    <?php else: ?>
                    <?php
                    foreach ($leaderboard as $index => $entry): 
                        $isCurrentUser = $entry['user_id'] == $userId;
                        $entryRole = strtolower((string)($entry['role'] ?? 'student'));
                        $isHiddenName = (int)($entry['hide_name_in_league'] ?? 1) === 1;
                        $avatarClass = in_array($entryRole, ['teacher', 'admin', 'učitel'], true) ? 'is-role-teacher' : 'is-role-student';
                        $displayName = $isHiddenName ? 'Skrytý chemik/chemička' : (string)$entry['username'];
                        $rankClass = '';
                        if ($entry['position'] == 1) $rankClass = 'top-1';
                        else if ($entry['position'] == 2) $rankClass = 'top-2';
                        else if ($entry['position'] == 3) $rankClass = 'top-3';
                        
                        $rowClasses = [];
                        if ($isCurrentUser) $rowClasses[] = 'current-user';
                    ?>
                    <div class="leaderboard-row <?= implode(' ', $rowClasses) ?>">
                        <div class="lb-rank <?= $rankClass ?>"><?= $entry['position'] ?>.</div>
                        <div class="lb-avatar <?= $isHiddenName ? 'is-hidden' : $avatarClass ?>">
                            <?= $isHiddenName ? '' : htmlspecialchars(leagueInitials((string)$entry['username'])) ?>
                        </div>
                        <div class="lb-name">
                            <?= htmlspecialchars($displayName) ?>
                            <?= $isCurrentUser ? '<span class="badge bg-primary ms-2">Vy</span>' : '' ?>
                        </div>
                        <div class="lb-score"><?= number_format($entry['total_score']) ?> b</div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
     
    <script src="../assets/js/core/popper.min.js"></script>
    <script src="../assets/js/core/bootstrap.min.js"></script>
    <script src="../assets/js/plugins/perfect-scrollbar.min.js"></script>
    <script src="../assets/js/plugins/smooth-scrollbar.min.js"></script>
    <script src="../assets/js/material-dashboard.min.js?v=3.2.0"></script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('league');
?>
</body>
</html>
