<?php




require_once __DIR__ . '/../dashboard/includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userId   = $_SESSION['user_id'];

logActivity('edulab_balance_sandbox', 'User accessed Sandbox mode');

 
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
  <title>Simulace – Balancování rovnic</title>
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
    .beta-badge{background:rgba(255,255,255,.15);color:rgba(255,255,255,.8);font-size:10px;font-weight:700;padding:3px 8px;border-radius:10px;text-transform:uppercase;letter-spacing:.5px}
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

     
    .sandbox-main{flex:1;display:flex;flex-direction:column;padding:16px 20px;gap:12px;overflow-y:auto;max-width:1400px;width:100%;margin:0 auto}

     
    .top-bar{display:flex;align-items:stretch;gap:16px;background:#fff;border-radius:14px;box-shadow:0 2px 10px rgba(0,0,0,.05);padding:14px 20px;flex-shrink:0}
    .equation-display{flex:1;display:flex;align-items:center;font-size:26px;font-weight:800;color:#1e3a5f;letter-spacing:.5px;min-height:48px}
     
    .reaction-selector{position:relative;border-left:2px solid #e2e8f0;padding-left:16px;display:flex;align-items:center;min-width:220px}
    .reaction-toggle{display:flex;align-items:center;gap:8px;padding:10px 16px;background:#f1f5f9;border:2px solid #e2e8f0;border-radius:10px;cursor:pointer;font-size:14px;font-weight:600;color:#1e3a5f;min-width:200px;transition:all .15s;font-family:inherit}
    .reaction-toggle:hover{background:#e2e8f0;border-color:#cbd5e1}
    .reaction-toggle .material-symbols-rounded{margin-left:auto;font-size:20px;color:#94a3b8;transition:transform .2s}
    .reaction-toggle.open .material-symbols-rounded{transform:rotate(180deg)}
    .reaction-dropdown{display:none;position:absolute;top:calc(100% + 4px);left:16px;right:0;background:#fff;border:2px solid #e2e8f0;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,.12);z-index:500;max-height:300px;overflow-y:auto;padding:6px}
    .reaction-dropdown.show{display:block}
    .reaction-option{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:500;color:#475569;transition:all .15s;border:none;background:none;width:100%;text-align:left;font-family:inherit}
    .reaction-option:hover{background:#f1f5f9}
    .reaction-option.active{background:#dbeafe;color:#1e3a5f;font-weight:700}
    .reaction-option .material-symbols-rounded{font-size:18px;color:#94a3b8}
    .reaction-option.active .material-symbols-rounded{color:#3b82f6}

     
    .play-area{flex:1;display:flex;align-items:stretch;gap:0;min-height:220px}
    .play-box{flex:1;display:flex;flex-direction:column;background:#fff;border-radius:14px;box-shadow:0 2px 10px rgba(0,0,0,.05);overflow:hidden}
    .play-box-header{background:#1e3a5f;color:#fff;font-size:14px;font-weight:700;text-align:center;padding:8px 12px;text-transform:uppercase;letter-spacing:1px}
    .play-box-content{flex:1;position:relative;padding:12px;overflow:hidden;background:#f8fbff;min-height:180px}
    .play-arrow{display:flex;align-items:center;justify-content:center;width:56px;flex-shrink:0}
    .play-arrow .material-symbols-rounded{font-size:40px;color:#1e3a5f;background:#dbeafe;border-radius:50%;width:52px;height:52px;display:flex;align-items:center;justify-content:center}

     
    .control-panel{display:flex;gap:16px;flex-shrink:0}
    .control-half{flex:1;background:#fff;border-radius:14px;box-shadow:0 2px 10px rgba(0,0,0,.05);padding:16px;display:flex;flex-direction:column;gap:8px}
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

    @keyframes fadeIn{from{opacity:0}to{opacity:1}}
  </style>
</head>
<body>

 
<div class="prelab-resolution-guard">
  <div class="prelab-resolution-guard__box">
    <span class="material-symbols-rounded" style="font-size:48px;color:#f59e0b">screen_rotation</span>
    <h2 class="prelab-resolution-guard__title">Příliš malé zobrazení</h2>
    <p class="prelab-resolution-guard__text">Tato aplikace vyžaduje minimální rozlišení 1224 × 650 px.</p>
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
      <h1>Simulace</h1>
      <span class="beta-badge">Ve vývoji</span>
    </div>
  </div>
  <div class="header-right">
    <div class="league-badge" title="Celkové ligové skóre">
      <span class="material-symbols-rounded" style="color:#f59e0b;font-size:18px">emoji_events</span>
      <span style="font-size:14px;font-weight:700;color:#fff"><?= $leagueTotal ?></span>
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

 
<main class="sandbox-main">

  <section class="top-bar">
    <div class="equation-display" id="equationDisplay"></div>
    <div class="reaction-selector" id="reactionSelector"></div>
  </section>

  <section class="play-area">
    <div class="play-box before-box">
      <div class="play-box-header">Před reakcí</div>
      <div class="play-box-content" id="beforeField"></div>
    </div>
    <div class="play-arrow">
      <span class="material-symbols-rounded">arrow_forward</span>
    </div>
    <div class="play-box after-box">
      <div class="play-box-header">Po reakci</div>
      <div class="play-box-content" id="afterField"></div>
    </div>
  </section>

  <section class="control-panel">
    <div class="control-half reactant-controls">
      <div class="controls-row" id="reactantControls"></div>
      <div class="brace-label">
        <div class="brace"></div>
        <span>Reaktanty</span>
      </div>
    </div>
    <div class="control-half results-controls">
      <div class="results-inner">
        <div class="results-section">
          <div class="controls-row" id="productControls"></div>
          <div class="brace-label">
            <div class="brace"></div>
            <span>Produkty</span>
          </div>
        </div>
        <div class="results-section">
          <div class="controls-row" id="leftoverControls"></div>
          <div class="brace-label">
            <div class="brace"></div>
            <span>Zbytky</span>
          </div>
        </div>
      </div>
    </div>
  </section>

</main>

<script>
  window.BALANCE_DATA = <?= $dataJson ?>;
</script>
<script src="sandbox.js"></script>
<script>
   
  function prelabCheckResolution(){
    var tooSmall = window.innerWidth < 1224 || window.innerHeight < 650;
    document.body.classList.toggle('prelab-resolution-blocked', tooSmall);
  }
  prelabCheckResolution();
  window.addEventListener('resize', prelabCheckResolution);
  window.addEventListener('orientationchange', prelabCheckResolution);
</script>

</body>
</html>
