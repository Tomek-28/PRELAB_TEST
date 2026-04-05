<?php





require_once __DIR__ . '/../dashboard/includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userId   = $_SESSION['user_id'];

$mode = isset($_GET['mode']) && in_array($_GET['mode'], ['products', 'reactants'], true)
      ? $_GET['mode'] : 'products';

$modeLabel = $mode === 'products' ? 'Najdi produkty' : 'Najdi reaktanty';

logActivity('edulab_balance_game', 'User accessed Game mode: ' . $mode);

 
$yamlPath = __DIR__ . '/reactions.yaml';
$data = ['atoms' => [], 'reactions' => []];

if (file_exists($yamlPath)) {
    $raw = file_get_contents($yamlPath);

    if (preg_match('/^atoms:\s*\n(.*?)(?=^reactions:|\z)/ms', $raw, $atomBlock)) {
        $block = $atomBlock[1];
        preg_match_all('/^  (\w+):\s*\n((?:    \w+:.*\n?)+)/m', $block, $atomEntries, PREG_SET_ORDER);
        foreach ($atomEntries as $entry) {
            $symbol = trim($entry[1]);
            $props = [];
            preg_match_all('/^\s+(\w+):\s*"?([^"\n]+)"?\s*$/m', $entry[2], $pMatches, PREG_SET_ORDER);
            foreach ($pMatches as $p) {
                $val = trim($p[2]);
                $props[trim($p[1])] = is_numeric($val) ? (float)$val : $val;
            }
            $data['atoms'][$symbol] = $props;
        }
    }

    $parts = preg_split('/^  - id:\s*/m', $raw);
    array_shift($parts);
    foreach ($parts as $part) {
        $lines = explode("\n", $part);
        $reaction = ['id' => trim($lines[0])];
        if (preg_match('/^\s+title:\s*"(.+)"/m', $part, $m)) $reaction['title'] = $m[1];
        if (preg_match('/^\s+equation:\s*"(.+)"/m', $part, $m)) $reaction['equation'] = $m[1];
        foreach (['reactants', 'products'] as $section) {
            $reaction[$section] = [];
            if (preg_match('/^\s{4}' . $section . ':\s*\n(.*?)(?=^\s{4}\w|\z)/ms', $part, $secBlock)) {
                $items = preg_split('/^\s{6}- formula:/m', $secBlock[1]);
                array_shift($items);
                foreach ($items as $item) {
                    $mol = [];
                    if (preg_match('/^\s*"(.+)"/m', $item, $fm)) $mol['formula'] = $fm[1];
                    if (preg_match('/^\s+coeff:\s*(\d+)/m', $item, $cm)) $mol['coeff'] = (int)$cm[1];
                    $mol['atoms'] = [];
                    preg_match_all('/\{\s*element:\s*(\w+)\s*,\s*dx:\s*([\-\d]+)\s*,\s*dy:\s*([\-\d]+)\s*\}/', $item, $atomDefs, PREG_SET_ORDER);
                    foreach ($atomDefs as $ad) {
                        $mol['atoms'][] = ['element' => $ad[1], 'dx' => (int)$ad[2], 'dy' => (int)$ad[3]];
                    }
                    $reaction[$section][] = $mol;
                }
            }
        }
        $data['reactions'][] = $reaction;
    }
}

$dataJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$leagueTotal = 0;
try {
  require_once dirname(__DIR__, 2) . '/configDB_prelab.php';
    $stmtL = $pdo->prepare("SELECT COALESCE(SUM(best_score), 0) AS total FROM user_challenge_scores WHERE user_id = ?");
    $stmtL->execute([$userId]);
    $leagueTotal = (int)$stmtL->fetchColumn();
} catch (Exception $e) { $leagueTotal = 0; }
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= htmlspecialchars($modeLabel) ?> – Balancování rovnic</title>
  <link rel="icon" type="image/png" href="../logo.png">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    html,body{height:100%;font-family:'Inter',-apple-system,BlinkMacSystemFont,sans-serif;background:#eef4fb;color:#1e293b}
    body{display:flex;flex-direction:column;min-height:100vh}

     
    .prelab-resolution-guard{position:fixed;inset:0;z-index:30000;display:none;align-items:center;justify-content:center;background:radial-gradient(ellipse at center,rgba(15,23,42,.92),rgba(0,0,0,.97));text-align:center;padding:32px}
    body.prelab-resolution-blocked .prelab-resolution-guard{display:flex}
    .prelab-resolution-guard__box{max-width:420px}
    .prelab-resolution-guard__title{color:#fff;font-size:22px;font-weight:800;margin:16px 0 8px}
    .prelab-resolution-guard__text{color:rgba(255,255,255,.7);font-size:14px;line-height:1.6}
    .prelab-resolution-guard__hint{color:rgba(255,255,255,.4);font-size:12px;margin-top:12px}

     
    .edulab-header{background:#0a0a0a;color:#fff;padding:0 24px;display:flex;align-items:center;justify-content:space-between;height:64px;z-index:100;flex-shrink:0}
    .header-left{display:flex;align-items:center;gap:16px}
    .back-btn{background:rgba(255,255,255,.1);color:#fff;border:none;padding:8px 16px;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s;text-decoration:none}
    .back-btn:hover{background:rgba(255,255,255,.2);transform:translateY(-1px)}
    .header-title{display:flex;align-items:center;gap:12px}
    .header-title img{width:32px;height:32px}
    .header-title h1{font-size:18px;font-weight:700;color:#fff}
    .mode-badge{background:<?= $mode === 'products' ? 'rgba(16,185,129,.2);color:#065f46;border:1px solid rgba(16,185,129,.4)' : 'rgba(139,92,246,.2);color:#7c3aed;border:1px solid rgba(139,92,246,.4)' ?>;font-size:11px;font-weight:700;padding:4px 10px;border-radius:10px;text-transform:uppercase;letter-spacing:.5px}
    .header-right{display:flex;align-items:center;gap:12px}
    .league-badge{display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);padding:8px 16px;border-radius:10px}
    .user-menu{position:relative}
    .user-btn{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);padding:8px 12px;border-radius:8px;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s;font-family:inherit}
    .user-btn:hover{background:rgba(255,255,255,.2)}
    .user-btn span{font-size:14px;font-weight:600;color:#fff}
    .user-dropdown{display:none;position:absolute;top:calc(100% + 8px);right:0;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.1);min-width:200px;padding:8px;z-index:1001}
    .user-dropdown.active{display:block}
    .dropdown-item{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:8px;cursor:pointer;text-decoration:none;color:#1e293b;font-size:14px;transition:all .2s}
    .dropdown-item:hover{background:#f8fafc}
    .dropdown-item .material-symbols-rounded{color:#64748b;font-size:16px}
    .dropdown-item.logout{color:#ef4444;border-top:1px solid #f1f5f9;margin-top:4px;padding-top:12px}
    .dropdown-item.logout .material-symbols-rounded{color:#ef4444}

     
    .game-main{flex:1;display:flex;flex-direction:column;padding:16px 20px;gap:12px;overflow-y:auto;max-width:1400px;width:100%;margin:0 auto}

     
    .status-bar{display:flex;align-items:center;gap:16px;background:<?= $mode === 'products' ? '#ecfdf5;border:1px solid #a7f3d0' : '#f5f3ff;border:1px solid #c4b5fd' ?>;border-radius:14px;padding:12px 24px;flex-shrink:0}
    .status-stat{font-size:14px;font-weight:700;color:#1e293b;white-space:nowrap}
    .progress-track{flex:1;height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden;min-width:100px}
    .progress-fill{height:100%;background:linear-gradient(90deg,<?= $mode === 'products' ? '#10b981,#34d399' : '#8b5cf6,#a78bfa' ?>);border-radius:4px;transition:width .4s cubic-bezier(.4,0,.2,1);width:0}
    .status-back{margin-left:auto;background:#fff;border:1px solid #e2e8f0;color:#475569;padding:8px 16px;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;transition:all .2s;font-family:inherit;text-decoration:none}
    .status-back:hover{background:#f1f5f9;border-color:#cbd5e1}

     
    .equation-section{display:flex;flex-direction:column;align-items:center;gap:12px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;flex-shrink:0;position:relative;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,.04)}
    .equation-text{font-size:28px;font-weight:800;color:#1e3a5f;letter-spacing:.5px;min-height:40px;text-align:center;transition:all .2s}
    .equation-text.shuffling{color:#94a3b8;filter:blur(1px)}
    .equation-text.settled{animation:eqSettle .4s cubic-bezier(.4,0,.2,1)}
    @keyframes eqSettle{0%{transform:scale(1.1);color:<?= $mode === 'products' ? '#059669' : '#7c3aed' ?>}100%{transform:scale(1);color:#1e3a5f}}
    .shuffle-btn{background:linear-gradient(135deg,<?= $mode === 'products' ? '#10b981,#059669' : '#8b5cf6,#6d28d9' ?>);color:#fff;border:none;padding:10px 24px;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s;font-family:inherit}
    .shuffle-btn:hover{transform:translateY(-2px);box-shadow:0 8px 24px <?= $mode === 'products' ? 'rgba(16,185,129,.3)' : 'rgba(139,92,246,.3)' ?>}
    .shuffle-btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
    .shuffle-btn.spinning .material-symbols-rounded{animation:spin .2s linear infinite}
    @keyframes spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}

     
    .play-area{flex:1;display:flex;align-items:stretch;gap:0;min-height:200px}
    .play-box{flex:1;display:flex;flex-direction:column;background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,.04)}
    .play-box-header{background:<?= $mode === 'products' ? '#059669' : '#7c3aed' ?>;color:#fff;font-size:13px;font-weight:700;text-align:center;padding:8px 12px;text-transform:uppercase;letter-spacing:1px}
    .play-box-content{flex:1;position:relative;padding:12px;overflow:hidden;min-height:170px;background:#f8fbff}
    .play-arrow{display:flex;align-items:center;justify-content:center;width:56px;flex-shrink:0}
    .play-arrow .material-symbols-rounded{font-size:40px;color:#1e3a5f;background:#dbeafe;border-radius:50%;width:52px;height:52px;display:flex;align-items:center;justify-content:center}
    .game-question-mark{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);font-size:100px;font-weight:900;color:#1e3a5f;opacity:.08;pointer-events:none;user-select:none;line-height:1}

     
    .control-panel{display:flex;gap:16px;flex-shrink:0}
    .control-half{flex:1;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px;display:flex;flex-direction:column;gap:8px;box-shadow:0 2px 10px rgba(0,0,0,.04)}
    .controls-row{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
    .mol-control{display:flex;flex-direction:column;align-items:center;gap:6px;min-width:100px;flex:1;max-width:160px}
    .mol-control .mol-preview{width:64px;height:64px;position:relative;display:flex;align-items:center;justify-content:center}
    .mol-control .mol-formula{font-size:13px;font-weight:600;color:#475569}
    .mol-control .mol-spinner{display:flex;align-items:center;gap:0;user-select:none}
    .mol-control .mol-spinner button{width:32px;height:32px;border:2px solid #cbd5e1;background:#f1f5f9;border-radius:8px;cursor:pointer;font-size:18px;font-weight:700;color:#475569;display:flex;align-items:center;justify-content:center;transition:all .15s;font-family:inherit;line-height:1}
    .mol-control .mol-spinner button:hover{background:#e2e8f0;border-color:#94a3b8}
    .mol-control .mol-spinner button:active{transform:scale(.92)}
    .mol-control .mol-spinner .mol-count{width:40px;text-align:center;font-size:20px;font-weight:800;color:#1e3a5f}
    .mol-control.readonly .mol-spinner button{display:none}
    .brace-label{display:flex;flex-direction:column;align-items:center;gap:2px;margin-top:4px}
    .brace-label .brace{width:80%;height:12px;border:2px solid #94a3b8;border-top:none;border-radius:0 0 12px 12px}
    .brace-label span{font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:1px}
    .results-inner{display:flex;gap:16px;flex:1}
    .results-section{flex:1;display:flex;flex-direction:column;gap:8px}
    .results-section .controls-row{justify-content:center}

     
    .field-molecule{position:absolute;flex-shrink:0}
    .field-molecule svg,.mol-preview svg{display:block}
    .after-separator{width:2px;background:#cbd5e1;flex-shrink:0;border-radius:1px;margin:0 2px;align-self:stretch}
    .after-split{display:flex;width:100%;height:100%;position:absolute;top:0;left:0;right:0;bottom:0;padding:12px}
    .after-split .after-section{flex:1;position:relative;overflow:hidden}

     
    .mol-spinner.feedback-correct .mol-count{color:#16a34a!important}
    .mol-spinner.feedback-wrong .mol-count{color:#dc2626!important}

     
    .action-bar{display:flex;justify-content:center;gap:12px;flex-shrink:0;padding:4px 0}
    .action-btn{padding:14px 32px;background:<?= $mode === 'products' ? 'linear-gradient(135deg,#10b981,#059669)' : 'linear-gradient(135deg,#8b5cf6,#6d28d9)' ?>;color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s;font-family:inherit}
    .action-btn:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.15)}
    .action-btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
    .action-btn.next{background:linear-gradient(135deg,#3b82f6,#1d4ed8)}
    .hidden{display:none!important}

     
    .game-main.dimmed .play-area,.game-main.dimmed .control-panel,.game-main.dimmed .action-bar{opacity:.3;pointer-events:none;transition:opacity .3s}

     
    .results-overlay{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.5);z-index:2000;display:flex;align-items:center;justify-content:center;animation:fadeIn .3s ease;backdrop-filter:blur(4px)}
    .results-card{background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:48px;text-align:center;max-width:440px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.15);animation:popIn .3s ease}
    .results-card .result-icon{font-size:64px;color:#f59e0b;display:block;margin-bottom:16px}
    .results-card h2{font-size:24px;font-weight:800;color:#1e293b;margin-bottom:8px}
    .results-card .result-score{font-size:16px;color:#475569;margin-bottom:24px}
    .results-card .result-score strong{color:<?= $mode === 'products' ? '#059669' : '#7c3aed' ?>}
    .result-actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
    .result-actions .action-btn.secondary{background:#f1f5f9;border:1px solid #e2e8f0;color:#475569}
    .result-actions .action-btn.secondary:hover{background:#e2e8f0}

    @keyframes fadeIn{from{opacity:0}to{opacity:1}}
    @keyframes popIn{from{opacity:0;transform:scale(.9)}to{opacity:1;transform:scale(1)}}

    @media (max-width: 1120px), (max-height: 760px) {
      .edulab-header {
        height: 56px;
        padding: 0 14px;
      }
      .header-left,
      .header-right {
        gap: 8px;
      }
      .back-btn {
        padding: 7px 12px;
        font-size: 12px;
      }
      .header-title {
        gap: 8px;
      }
      .header-title h1 {
        font-size: 16px;
      }
      .mode-badge {
        font-size: 10px;
        padding: 4px 8px;
      }
      .league-badge,
      .user-btn {
        padding: 7px 10px;
      }
      .game-main {
        padding: 10px 12px;
        gap: 10px;
        max-width: 1180px;
      }
      .status-bar {
        gap: 10px;
        padding: 10px 14px;
        border-radius: 12px;
      }
      .status-stat {
        font-size: 13px;
      }
      .status-back {
        padding: 7px 12px;
        font-size: 12px;
      }
      .equation-section {
        padding: 16px;
        gap: 10px;
      }
      .equation-text {
        font-size: 24px;
        min-height: 34px;
      }
      .shuffle-btn {
        padding: 9px 18px;
        font-size: 13px;
      }
      .play-area {
        min-height: 180px;
      }
      .play-box,
      .control-half {
        border-radius: 12px;
      }
      .play-box-content {
        min-height: 150px;
        padding: 10px;
      }
      .play-arrow {
        width: 46px;
      }
      .play-arrow .material-symbols-rounded {
        width: 44px;
        height: 44px;
        font-size: 32px;
      }
      .control-panel {
        gap: 12px;
      }
      .control-half {
        padding: 12px;
        gap: 6px;
      }
      .controls-row,
      .results-inner {
        gap: 10px;
      }
      .mol-control {
        min-width: 84px;
        max-width: 128px;
      }
      .mol-control .mol-preview {
        width: 56px;
        height: 56px;
      }
      .mol-control .mol-formula,
      .brace-label span {
        font-size: 12px;
      }
      .mol-control .mol-spinner button {
        width: 30px;
        height: 30px;
      }
      .mol-control .mol-spinner .mol-count {
        width: 34px;
        font-size: 18px;
      }
      .action-bar {
        padding: 0;
      }
      .action-btn {
        padding: 12px 22px;
        font-size: 14px;
      }
      .results-card {
        padding: 36px 28px;
      }
    }

    @media (max-width: 900px) {
      .edulab-header {
        height: auto;
        padding: 10px 12px;
        flex-wrap: wrap;
        gap: 8px;
      }
      .header-right {
        width: 100%;
        justify-content: space-between;
      }
      .status-bar,
      .control-panel,
      .results-inner,
      .play-area,
      .action-bar {
        flex-direction: column;
      }
      .play-arrow {
        width: 100%;
      }
      .play-arrow .material-symbols-rounded {
        transform: rotate(90deg);
      }
      .status-back {
        margin-left: 0;
      }
    }
  </style>
</head>
<body>

 
<div class="prelab-resolution-guard">
  <div class="prelab-resolution-guard__box">
    <span class="material-symbols-rounded" style="font-size:48px;color:#f59e0b">screen_rotation</span>
    <h2 class="prelab-resolution-guard__title">Příliš malé zobrazení</h2>
    <p class="prelab-resolution-guard__text">Tato aplikace vyžaduje minimální rozlišení 1024 × 700 px.</p>
    <p class="prelab-resolution-guard__hint">Zkuste zvětšit okno prohlížeče nebo použijte větší obrazovku.</p>
  </div>
</div>

 
<header class="edulab-header">
  <div class="header-left">
    <a href="index.php" class="back-btn">
      <span class="material-symbols-rounded" style="font-size:16px">arrow_back</span>
      <span>Zpět na výběr</span>
    </a>
    <div class="header-title">
      <img src="../logo.png" alt="Logo">
      <h1><?= htmlspecialchars($modeLabel) ?></h1>
      <span class="mode-badge"><?= $mode === 'products' ? 'Produkty' : 'Reaktanty' ?></span>
    </div>
  </div>
  <div class="header-right">
    <div class="league-badge" title="Celkové ligové skóre">
      <span class="material-symbols-rounded" style="color:#f59e0b;font-size:18px">emoji_events</span>
      <span id="leagueScore" style="font-size:14px;font-weight:700;color:#fff"><?= $leagueTotal ?></span>
      <span style="font-size:10px;color:rgba(255,255,255,.5)">bodů</span>
    </div>
    <div class="user-menu">
      <button class="user-btn" onclick="this.nextElementSibling.classList.toggle('active')">
        <span class="material-symbols-rounded" style="color:rgba(255,255,255,.7)">person</span>
        <span><?= $userName ?></span>
        <span class="material-symbols-rounded" style="font-size:16px;color:rgba(255,255,255,.5)">expand_more</span>
      </button>
      <div class="user-dropdown">
        <a href="../dashboard/pages/profile.php" class="dropdown-item">
          <span class="material-symbols-rounded">person</span> Profil
        </a>
        <a href="../dashboard/pages/dashboard.php" class="dropdown-item">
          <span class="material-symbols-rounded">dashboard</span> Dashboard
        </a>
        <a href="../dashboard/pages/logout.php" class="dropdown-item logout">
          <span class="material-symbols-rounded">logout</span> Odhlásit se
        </a>
      </div>
    </div>
  </div>
</header>

 
<main class="game-main" id="gameMain">

   
  <section class="status-bar">
    <span class="status-stat" id="statChallenge">Výzva 1 z 5</span>
    <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>
    <span class="status-stat" id="statScore">Skóre: 0</span>
    <a href="index.php" class="status-back">
      <span class="material-symbols-rounded" style="font-size:16px">home</span> Zpět
    </a>
  </section>

   
  <section class="equation-section">
    <div class="equation-text" id="equationText">&nbsp;</div>
    <button class="shuffle-btn" id="shuffleBtn" onclick="window.game.shuffle()">
      <span class="material-symbols-rounded">casino</span>
      <span>Zamíchat reakci</span>
    </button>
  </section>

   
  <section class="play-area">
    <div class="play-box">
      <div class="play-box-header">Před reakcí</div>
      <div class="play-box-content" id="beforeField"></div>
    </div>
    <div class="play-arrow">
      <span class="material-symbols-rounded">arrow_forward</span>
    </div>
    <div class="play-box">
      <div class="play-box-header">Po reakci</div>
      <div class="play-box-content" id="afterField">
        <div class="game-question-mark">?</div>
      </div>
    </div>
  </section>

   
  <section class="control-panel">
    <div class="control-half">
      <div class="controls-row" id="reactantCtrls"></div>
      <div class="brace-label">
        <div class="brace"></div>
        <span>Reaktanty</span>
      </div>
    </div>
    <div class="control-half">
      <div class="results-inner">
        <div class="results-section">
          <div class="controls-row" id="productCtrls"></div>
          <div class="brace-label">
            <div class="brace"></div>
            <span>Produkty</span>
          </div>
        </div>
        <div class="results-section">
          <div class="controls-row" id="leftoverCtrls"></div>
          <div class="brace-label">
            <div class="brace"></div>
            <span>Zbytky</span>
          </div>
        </div>
      </div>
    </div>
  </section>

   
  <section class="action-bar">
    <button class="action-btn" id="checkBtn" onclick="window.game.check()">
      <span class="material-symbols-rounded">check_circle</span> Zkontrolovat
    </button>
    <button class="action-btn next hidden" id="nextBtn" onclick="window.game.next()">
      <span class="material-symbols-rounded">arrow_forward</span> Další výzva
    </button>
  </section>

</main>

 
<div class="results-overlay hidden" id="resultsOverlay">
  <div class="results-card">
    <span class="material-symbols-rounded result-icon" id="resultIcon">emoji_events</span>
    <h2 id="resultTitle">Kolo dokončeno!</h2>
    <p class="result-score" id="resultScore">Získáváš <strong>0 bodů</strong> do ligy!</p>
    <div class="result-actions">
      <button class="action-btn" onclick="window.game.restart()">
        <span class="material-symbols-rounded">replay</span> Hrát znovu
      </button>
      <a href="index.php" class="action-btn secondary">
        <span class="material-symbols-rounded">home</span> Zpět na výběr
      </a>
    </div>
  </div>
</div>

<script>
  window.BALANCE_DATA = <?= $dataJson ?>;
  window.GAME_MODE = '<?= $mode ?>';
</script>
<script src="game.js"></script>
<script>
  function prelabCheckResolution(){
    var tooSmall = window.innerWidth < 1024 || window.innerHeight < 700;
    document.body.classList.toggle('prelab-resolution-blocked', tooSmall);
  }
  prelabCheckResolution();
  window.addEventListener('resize', prelabCheckResolution);
  window.addEventListener('orientationchange', prelabCheckResolution);
</script>

</body>
</html>
