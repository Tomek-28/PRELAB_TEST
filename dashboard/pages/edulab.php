<?php





require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];

logActivity('edulab_hub', 'User accessed EduLAB hub');


$leagueTotal = 0;
try {
  require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
    $stmtL = $pdo->prepare("SELECT COALESCE(SUM(best_score), 0) AS total FROM user_challenge_scores WHERE user_id = ?");
    $stmtL->execute([$userId]);
    $leagueTotal = (int)$stmtL->fetchColumn();
} catch (Exception $e) { $leagueTotal = 0; }


$appsFile = __DIR__ . '/../../data/edulab_apps.yaml';
$apps = [];
if (file_exists($appsFile)) {
    $raw = file_get_contents($appsFile);
    $current = null;
    foreach (explode("\n", $raw) as $line) {
        if (preg_match('/^  - id:\s*(.+)$/', $line, $m)) {
            if ($current) $apps[] = $current;
            $current = ['id' => trim($m[1])];
        } elseif ($current && preg_match('/^    (\w+):\s*"?(.+?)"?\s*$/', $line, $m)) {
            $current[trim($m[1])] = trim($m[2], '"');
        }
    }
    if ($current) $apps[] = $current;
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>EduLAB – PRELAB</title>
  <link rel="icon" type="image/png" href="../../logo.png" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --bg: #fafafa; --bg-card: #ffffff; --bg-dark: #0a0a0a;
      --text: #0a0a0a; --text-secondary: #6b7280; --text-muted: #9ca3af;
      --border: #e5e7eb; --border-light: #f3f4f6;
      --accent: #111827; --accent-light: #374151;
    }
    html, body {
      height: 100%;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
      background: var(--bg);
      color: var(--text);
    }
    body { display: flex; flex-direction: column; min-height: 100vh; }

     
    .edulab-header {
      background: var(--bg-dark);
      color: white;
      padding: 0 32px;
      display: flex; align-items: center; justify-content: space-between;
      height: 64px;
      z-index: 100; flex-shrink: 0;
    }
    .header-left { display: flex; align-items: center; gap: 20px; }
    .back-btn {
      background: rgba(255,255,255,0.1); color: white; border: none;
      padding: 8px 16px; border-radius: 8px; font-size: 13px;
      font-weight: 600; cursor: pointer; display: flex;
      align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none;
    }
    .back-btn:hover { background: rgba(255,255,255,0.2); }
    .header-title { display: flex; align-items: center; gap: 12px; }
    .header-title img { width: 28px; height: 28px; }
    .header-title h1 { font-size: 18px; font-weight: 700; color: white; margin: 0; letter-spacing: -0.3px; }
    .header-title .beta-badge {
      background: rgba(255,255,255,0.15); color: rgba(255,255,255,0.8);
      font-size: 9px; font-weight: 700;
      padding: 3px 8px; border-radius: 10px; text-transform: uppercase; letter-spacing: 0.8px;
    }
    .header-right { display: flex; align-items: center; gap: 12px; }
    .league-badge {
      display: flex; align-items: center; gap: 6px;
      background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.12);
      padding: 6px 14px; border-radius: 10px;
    }
    .user-menu { position: relative; }
    .user-btn {
      background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.15);
      padding: 8px 12px; border-radius: 8px; cursor: pointer;
      display: flex; align-items: center; gap: 8px; transition: all 0.2s;
    }
    .user-btn:hover { background: rgba(255,255,255,0.2); border-color: rgba(255,255,255,0.25); }
    .user-btn i { color: rgba(255,255,255,0.7); }
    .user-btn span { font-size: 14px; font-weight: 600; color: white; }
    .user-dropdown {
      display: none; position: absolute; top: calc(100% + 8px); right: 0;
      background: white; border: 1px solid #e2e8f0; border-radius: 12px;
      box-shadow: 0 10px 25px rgba(0,0,0,0.1); min-width: 200px; padding: 8px; z-index: 1001;
    }
    .user-dropdown.active { display: block; }
    .dropdown-item {
      display: flex; align-items: center; gap: 12px; padding: 10px 12px;
      border-radius: 8px; cursor: pointer; text-decoration: none; color: #1e293b; font-size: 14px; transition: all 0.2s;
    }
    .dropdown-item:hover { background: #f8fafc; }
    .dropdown-item i { color: #64748b; font-size: 16px; }
    .dropdown-item.logout { color: #ef4444; border-top: 1px solid #f1f5f9; margin-top: 4px; padding-top: 12px; }
    .dropdown-item.logout i { color: #ef4444; }

     
    .edulab-main {
      flex: 1; display: flex; flex-direction: column;
      align-items: center; padding: 48px 24px;
    }

    .hub-hero {
      text-align: center; margin-bottom: 32px; max-width: 600px;
    }
    .hub-hero h2 {
      font-size: 36px; font-weight: 900; margin-bottom: 12px; letter-spacing: -1px;
      color: var(--text);
      animation: heroFadeIn 0.8s ease both;
    }
    .hub-hero p { font-size: 15px; color: var(--text-secondary); line-height: 1.6; animation: heroFadeIn 0.8s ease 0.15s both; }
    @keyframes heroFadeIn {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }

     
    .search-filter-bar {
      display: flex; align-items: center; gap: 12px;
      max-width: 1100px; width: 100%; margin-bottom: 32px;
      flex-wrap: wrap;
    }
    .search-box {
      flex: 1; min-width: 200px; position: relative;
    }
    .search-box input {
      width: 100%; padding: 12px 16px 12px 44px;
      border: 2px solid var(--border); border-radius: 12px;
      font-size: 14px; font-family: inherit; color: var(--text);
      background: var(--bg-card); transition: all 0.2s; outline: none;
    }
    .search-box input:focus {
      border-color: var(--accent); box-shadow: 0 0 0 3px rgba(0,0,0,0.06);
      transform: scale(1.01);
    }
    .search-box input::placeholder { color: var(--text-muted); }
    .search-box .search-icon {
      position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
      color: var(--text-muted); font-size: 20px; pointer-events: none;
    }
    .filter-tabs {
      display: flex; gap: 4px; background: var(--border-light);
      padding: 4px; border-radius: 12px;
    }
    .filter-tab {
      padding: 8px 18px; border-radius: 10px; border: none;
      background: transparent; font-size: 13px; font-weight: 600;
      color: var(--text-secondary); cursor: pointer; transition: all 0.25s cubic-bezier(0.4,0,0.2,1);
      font-family: inherit; white-space: nowrap;
    }
    .filter-tab:hover { color: var(--text); background: rgba(0,0,0,0.04); transform: scale(1.02); }
    .filter-tab.active {
      background: var(--bg-dark); color: white;
      box-shadow: 0 2px 8px rgba(0,0,0,0.15);
      transform: scale(1.02);
    }

     
    .apps-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
      gap: 20px;
      max-width: 1100px;
      width: 100%;
    }

     
    .app-card {
      background: var(--bg-card); border-radius: 16px;
      border: 1px solid var(--border);
      overflow: hidden; transition: all 0.3s cubic-bezier(0.4,0,0.2,1);
      display: flex; flex-direction: column;
      text-decoration: none; color: inherit; cursor: pointer;
      position: relative;
    }
    .app-card:hover {
      transform: translateY(-6px);
      box-shadow: 0 20px 40px rgba(0,0,0,0.1);
      border-color: transparent;
    }
    .app-card.disabled {
      opacity: 0.5; filter: grayscale(0.5);
    }
    .app-card.disabled:hover {
      transform: none; box-shadow: none; border-color: var(--border);
    }
    .app-card.hidden-by-filter {
      display: none;
    }
    .app-card .coming-badge {
      position: absolute; top: 16px; right: 16px;
      background: var(--bg-dark); color: white;
      font-size: 10px; font-weight: 700; padding: 4px 12px;
      border-radius: 20px; text-transform: uppercase; letter-spacing: 0.8px;
      z-index: 2;
      animation: badgePulse 3s ease-in-out infinite;
    }
    @keyframes badgePulse {
      0%, 100% { opacity: 1; transform: scale(1); }
      50% { opacity: 0.85; transform: scale(1.05); }
    }

    .app-thumb {
      width: 100%; aspect-ratio: 16/9; object-fit: cover;
      background: var(--border-light); display: flex; align-items: center; justify-content: center;
      overflow: hidden;
    }
    .app-thumb img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.5s cubic-bezier(0.4,0,0.2,1); }
    .app-card:hover .app-thumb img { transform: scale(1.08); }
    .app-thumb .thumb-placeholder {
      display: flex; align-items: center; justify-content: center;
      width: 100%; height: 100%;
      background: linear-gradient(135deg, #f9fafb, #e5e7eb);
    }
    .app-thumb .thumb-placeholder .material-symbols-rounded {
      font-size: 48px; color: #d1d5db;
    }

    .app-body { padding: 20px 20px 16px; flex: 1; display: flex; flex-direction: column; }
    .app-body h3 { font-size: 16px; font-weight: 700; margin-bottom: 8px; color: var(--text); letter-spacing: -0.2px; }
    .app-body p { font-size: 13px; color: var(--text-secondary); line-height: 1.6; flex: 1; }

    .app-footer {
      display: flex; align-items: center; justify-content: space-between;
      padding: 14px 20px; border-top: 1px solid var(--border-light);
    }
    .app-tag {
      font-size: 11px; font-weight: 600; padding: 4px 12px;
      border-radius: 20px; text-transform: uppercase; letter-spacing: 0.5px;
    }
    .tag-active { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
    .tag-soon { background: var(--border-light); color: var(--text-muted); border: 1px solid var(--border); }
    .tag-external { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }

    .app-arrow { color: var(--text-muted); font-size: 20px; transition: all 0.3s cubic-bezier(0.4,0,0.2,1); }
    .app-card:hover .app-arrow { transform: translateX(6px); color: var(--text); }

     
    .no-results {
      display: none; text-align: center; padding: 64px 24px;
      max-width: 1100px; width: 100%;
    }
    .no-results.active { display: block; }
    .no-results .material-symbols-rounded { font-size: 48px; color: #d1d5db; margin-bottom: 16px; }
    .no-results h3 { font-size: 18px; font-weight: 700; color: var(--text); margin-bottom: 8px; }
    .no-results p { font-size: 14px; color: var(--text-secondary); }

     
    .hub-footer {
      text-align: left; padding: 0;
      color: white; font-size: 13px;
      border-top: none;
    }
    .site-footer{background:linear-gradient(135deg,#1e293b 0%,#0f172a 100%);color:white;margin-top:40px;flex-shrink:0}
    .footer-inner{max-width:1400px;margin:0 auto;padding:40px 24px}
    .footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:40px;margin-bottom:40px}
    .footer-about p{font-size:13px;line-height:1.7;opacity:.8;margin-bottom:16px}
    .footer-about-logo{display:flex;align-items:center;gap:12px;margin-bottom:16px}
    .footer-about-logo img{width:32px;height:32px}
    .footer-about-logo h4{font-size:18px;font-weight:700;color:white}
    .footer-about-logo span{font-size:11px;opacity:.6}
    .footer-tags{display:flex;gap:8px;flex-wrap:wrap}
    .footer-tag{background:rgba(255,255,255,.08);padding:4px 10px;border-radius:16px;font-size:11px;display:flex;align-items:center;gap:4px;color:white}
    .footer-tag .material-symbols-rounded{font-size:13px}
    .footer-col h5{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:1px;opacity:.5;margin-bottom:16px}
    .footer-col ul{list-style:none;padding:0;margin:0}
    .footer-col li{margin-bottom:10px}
    .footer-col a{color:white;text-decoration:none;font-size:13px;opacity:.75;display:flex;align-items:center;gap:6px;transition:opacity 0.25s}
    .footer-col a:hover{opacity:1}
    .footer-col a .material-symbols-rounded{font-size:15px}
    .footer-institution a{display:inline-block;margin-bottom:12px}
    .footer-institution img{max-width:280px;height:auto;filter:brightness(0) invert(1)}
    .footer-institution p{font-size:12px;line-height:1.6;opacity:.65}
    .footer-institution p a{color:white;text-decoration:none;opacity:.85;display:inline}
    .footer-bottom{border-top:1px solid rgba(255,255,255,.08);padding-top:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:12px;opacity:.5}
    .footer-bottom a{color:white;text-decoration:none;opacity:.8}
    @media(max-width:768px){.footer-grid{grid-template-columns:1fr;gap:24px}.footer-bottom{flex-direction:column;text-align:center}}

    @media (max-width: 768px) {
      .edulab-header { padding: 0 12px; height: 52px; flex-wrap: nowrap; }
      .edulab-main { padding: 20px 12px; }
      .hub-hero h2 { font-size: 24px; }
      .hub-hero p { font-size: 13px; }
      .apps-grid { grid-template-columns: 1fr; gap: 14px; }
      .search-filter-bar { flex-direction: column; gap: 8px; }
      .filter-tabs { overflow-x: auto; -webkit-overflow-scrolling: touch; }
      .back-btn span:last-child { display: none; }
      .back-btn { padding: 6px 10px; font-size: 12px; }
      .header-right { gap: 8px; }
      .league-badge { padding: 4px 10px; font-size: 12px; }
      .league-badge span:last-child { display: none; }
      .user-btn span { display: none; }
      .user-btn { padding: 6px 8px; }
      .header-title { gap: 8px; }
      .header-title .beta-badge { display: none; }
      .header-left { gap: 12px; }
       
      .app-card[data-app-id="prelab_sandbox"] { pointer-events: none; }
      .app-card[data-app-id="prelab_sandbox"] .app-thumb { filter: grayscale(1); opacity: 0.5; }
      .app-card[data-app-id="prelab_sandbox"] .app-tag { display: none; }
      .app-card[data-app-id="prelab_sandbox"] .app-footer::before {
        content: 'NEDOSTUPNÉ';
        font-size: 11px; font-weight: 600; padding: 4px 12px;
        border-radius: 20px; text-transform: uppercase; letter-spacing: 0.5px;
        background: #fef2f2; color: #dc2626; border: 1px solid #fecaca;
      }
    }

    @media (max-width: 480px) {
      .edulab-header { height: 48px; padding: 0 8px; }
      .header-title h1 { font-size: 15px; }
      .header-title img { display: none; }
      .hub-hero { margin-bottom: 16px; }
      .hub-hero h2 { font-size: 20px; }
      .hub-hero p { font-size: 12px; }
      .app-body h3 { font-size: 15px; }
      .app-body p { font-size: 12px; }
    }

    @keyframes fadeIn { from { opacity: 0; transform: translateY(16px) scale(0.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
    .apps-grid .app-card { animation: fadeIn 0.5s cubic-bezier(0.4,0,0.2,1) both; }
    .apps-grid .app-card:nth-child(1) { animation-delay: 0.05s; }
    .apps-grid .app-card:nth-child(2) { animation-delay: 0.1s; }
    .apps-grid .app-card:nth-child(3) { animation-delay: 0.15s; }
    .apps-grid .app-card:nth-child(4) { animation-delay: 0.2s; }
    .apps-grid .app-card:nth-child(5) { animation-delay: 0.25s; }
    .apps-grid .app-card:nth-child(6) { animation-delay: 0.3s; }

     
    .app-card:not(.disabled)::before {
      content: ''; position: absolute; inset: 0;
      border-radius: 16px;
      background: radial-gradient(circle at var(--mouse-x, 50%) var(--mouse-y, 50%), rgba(99,102,241,0.06) 0%, transparent 60%);
      opacity: 0; transition: opacity 0.3s;
      pointer-events: none; z-index: -1;
    }
    .app-card:not(.disabled):hover::before { opacity: 1; }

     
    .app-card {
      transition: all 0.3s cubic-bezier(0.4,0,0.2,1), opacity 0.25s ease, transform 0.3s cubic-bezier(0.4,0,0.2,1);
    }

     
    .tag-active { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; transition: all 0.2s; }
    .app-card:hover .tag-active { background: #dcfce7; border-color: #86efac; }
    .tag-external { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; transition: all 0.2s; }
    .app-card:hover .tag-external { background: #e0f2fe; border-color: #7dd3fc; }

     
    .search-filter-bar { animation: heroFadeIn 0.6s ease 0.25s both; }

     
    .hub-footer { animation: heroFadeIn 0.5s ease 0.4s both; }
  </style>
</head>
<body>

<header class="edulab-header">
  <div class="header-left">
    <a class="back-btn" href="javascript:void(0)" onclick="history.back(); return false;">
      <span class="material-symbols-rounded" style="font-size:16px">arrow_back</span>
      <span>Dashboard</span>
    </a>
    <div class="header-title">
      <img src="../../logo.png" alt="PRELAB">
      <h1>EduLAB</h1>
      <span class="beta-badge">Beta</span>
    </div>
  </div>
  <div class="header-right">
    <div class="league-badge" title="Celkové ligové skóre">
      <span class="material-symbols-rounded" style="color:#a78bfa;font-size:18px;">emoji_events</span>
      <span style="font-size:14px;font-weight:700;color:white;"><?= $leagueTotal ?></span>
      <span style="font-size:10px;color:rgba(255,255,255,0.5);">bodů</span>
    </div>
    <div class="user-menu">
      <div class="user-btn" onclick="toggleUserMenu()">
        <i class="material-symbols-rounded">account_circle</i>
        <span><?= $userName ?></span>
        <span class="material-symbols-rounded" style="font-size:16px;">expand_more</span>
      </div>
      <div class="user-dropdown" id="userDropdown">
        <a href="./profile.php" class="dropdown-item">
          <i class="material-symbols-rounded">person</i>
          <span>Můj profil</span>
        </a>
        <a href="./logout.php" class="dropdown-item logout">
          <i class="material-symbols-rounded">logout</i>
          <span>Odhlásit se</span>
        </a>
      </div>
    </div>
  </div>
</header>

<div class="edulab-main">
  <div class="hub-hero">
    <h2>Vzdělávací aplikace</h2>
    <p>Procvičuj chemii hravou formou. Každá hra přiděluje ligové body – soutěž se spolužáky v celkovém žebříčku!</p>
  </div>

   
  <div class="search-filter-bar">
    <div class="search-box">
      <span class="material-symbols-rounded search-icon">search</span>
      <input type="text" id="searchInput" placeholder="Hledat aplikaci..." oninput="filterApps()">
    </div>
    <div class="filter-tabs">
      <button class="filter-tab active" data-filter="all" onclick="setFilter('all', this)">Vše</button>
      <button class="filter-tab" data-filter="app" onclick="setFilter('app', this)">Aplikace</button>
      <button class="filter-tab" data-filter="game" onclick="setFilter('game', this)">Hry</button>
      <button class="filter-tab" data-filter="link" onclick="setFilter('link', this)">Odkazy</button>
    </div>
  </div>

  <div class="apps-grid" id="appsGrid">
    <?php foreach ($apps as $app):
      $isActive = ($app['status'] ?? '') === 'active';
      $tag = $isActive ? 'a' : 'div';
      $href = $isActive ? ' href="' . htmlspecialchars($app['href'] ?? '#') . '"' : '';
      $target = ($isActive && !empty($app['target']) && $app['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
      $disabledClass = $isActive ? '' : ' disabled';
      $name = htmlspecialchars($app['name'] ?? '');
      $desc = htmlspecialchars($app['description'] ?? '');
      $type = htmlspecialchars($app['type'] ?? 'app');
      $image = $app['image'] ?? '';
      $fallbackIcon = htmlspecialchars($app['image_fallback_icon'] ?? 'apps');
      $tagLabel = htmlspecialchars($app['tag_label'] ?? '');
      $tagClass = htmlspecialchars($app['tag_class'] ?? 'tag-soon');
      $arrowIcon = htmlspecialchars($app['arrow_icon'] ?? 'arrow_forward');
    ?>
    <<?= $tag ?> class="app-card<?= $disabledClass ?>"<?= $href ?><?= $target ?> data-type="<?= $type ?>" data-name="<?= $name ?>" data-app-id="<?= htmlspecialchars($app['id'] ?? '') ?>">
      <?php if (!$isActive): ?><span class="coming-badge">Připravujeme</span><?php endif; ?>
      <div class="app-thumb">
        <?php if ($image): ?>
        <img src="<?= htmlspecialchars($image) ?>" alt="<?= $name ?>"
             onerror="this.parentElement.innerHTML='<div class=\'thumb-placeholder\'><span class=\'material-symbols-rounded\'><?= $fallbackIcon ?></span></div>'" />
        <?php else: ?>
        <div class="thumb-placeholder"><span class="material-symbols-rounded"><?= $fallbackIcon ?></span></div>
        <?php endif; ?>
      </div>
      <div class="app-body">
        <h3><?= $name ?></h3>
        <p><?= $desc ?></p>
      </div>
      <div class="app-footer">
        <span class="app-tag <?= $tagClass ?>"><?= $tagLabel ?></span>
        <span class="material-symbols-rounded app-arrow"><?= $arrowIcon ?></span>
      </div>
    </<?= $tag ?>>
    <?php endforeach; ?>
  </div>

  <div class="no-results" id="noResults">
    <span class="material-symbols-rounded">search_off</span>
    <h3>Žádné výsledky</h3>
    <p>Zkuste jiný hledaný výraz nebo filtr.</p>
  </div>
</div>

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
                    <li><a href="./dashboard.php"><span class="material-symbols-rounded">dashboard</span>Přehled</a></li>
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
            <div>&copy; <?= date('Y') ?> PRELAB &middot; Štěpán Tomek &middot; KITTV a KCHDCH</div>
            <div style="display:flex;gap:20px;">
                <a href="#" onclick="openTermsFromFooter();return false;">Ochrana soukromí</a>
                <span>Verze 2.3.2</span>
            </div>
        </div>
    </div>
</footer>

<script>
  let currentFilter = 'all';

  function setFilter(filter, btn) {
    currentFilter = filter;
    document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
    btn.classList.add('active');
    filterApps();
  }

  function filterApps() {
    const query = document.getElementById('searchInput').value.toLowerCase().trim();
    const cards = document.querySelectorAll('.app-card');
    let visibleCount = 0;

    cards.forEach(card => {
      const type = card.dataset.type || '';
      const name = (card.dataset.name || '').toLowerCase();
      const bodyText = (card.querySelector('.app-body')?.textContent || '').toLowerCase();

      const matchesFilter = currentFilter === 'all' || type === currentFilter;
      const matchesSearch = !query || name.includes(query) || bodyText.includes(query);

      if (matchesFilter && matchesSearch) {
        card.classList.remove('hidden-by-filter');
        visibleCount++;
      } else {
        card.classList.add('hidden-by-filter');
      }
    });

    document.getElementById('noResults').classList.toggle('active', visibleCount === 0);
  }

   
  function toggleUserMenu() {
    document.getElementById('userDropdown').classList.toggle('active');
  }
  document.addEventListener('click', e => {
    if (!e.target.closest('.user-menu')) {
      document.getElementById('userDropdown').classList.remove('active');
    }
  });

   
  document.querySelectorAll('.app-card:not(.disabled)').forEach(card => {
    card.addEventListener('mousemove', e => {
      const rect = card.getBoundingClientRect();
      const x = ((e.clientX - rect.left) / rect.width * 100).toFixed(1);
      const y = ((e.clientY - rect.top) / rect.height * 100).toFixed(1);
      card.style.setProperty('--mouse-x', x + '%');
      card.style.setProperty('--mouse-y', y + '%');
    });
  });
</script>

 
<div class="modal-overlay" id="troubleshootingModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center;">
    <div style="background:white;border-radius:20px;padding:28px;max-width:480px;width:90%;max-height:80vh;overflow-y:auto;box-shadow:0 20px 50px rgba(0,0,0,.2);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
            <h3 style="font-size:18px;font-weight:700;color:#1e293b;display:flex;align-items:center;gap:8px;"><span class="material-symbols-rounded" style="color:#6366f1;">bug_report</span>Nahlásit problém</h3>
            <button onclick="closeTroubleshooting()" style="background:none;border:none;cursor:pointer;padding:6px;"><span class="material-symbols-rounded" style="font-size:22px;color:#64748b;">close</span></button>
        </div>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:12px;font-weight:600;color:#1e293b;margin-bottom:6px;">Kategorie problému</label>
            <select id="troubleCategory" style="width:100%;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;color:#1e293b;background:white;font-family:inherit;">
                <option value="bug">Chyba v aplikaci</option>
                <option value="feature">Návrh na vylepšení</option>
                <option value="ui">Problém s rozhraním</option>
                <option value="performance">Pomalá odezva</option>
                <option value="data">Problém s daty</option>
                <option value="other">Jiné</option>
            </select>
        </div>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:12px;font-weight:600;color:#1e293b;margin-bottom:6px;">Popis problému</label>
            <textarea id="troubleDescription" style="width:100%;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;color:#1e293b;font-family:inherit;min-height:100px;resize:vertical;" placeholder="Popište co se stalo, co jste očekávali a kroky k reprodukci problému"></textarea>
        </div>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button onclick="closeTroubleshooting()" style="padding:10px 20px;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;font-weight:600;color:#64748b;background:white;cursor:pointer;">Zrušit</button>
            <button onclick="submitTroubleshooting()" style="padding:10px 20px;border:none;border-radius:8px;font-size:13px;font-weight:600;color:white;background:linear-gradient(135deg,#6366f1,#8b5cf6);cursor:pointer;">Odeslat</button>
        </div>
    </div>
</div>

 
<div class="modal-overlay" id="termsModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);z-index:10000;align-items:center;justify-content:center;">
    <div style="background:white;border-radius:20px;padding:28px;max-width:640px;width:90%;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 20px 50px rgba(0,0,0,.2);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-shrink:0;">
            <h3 style="font-size:18px;font-weight:700;color:#1e293b;display:flex;align-items:center;gap:8px;"><span class="material-symbols-rounded" style="color:#6366f1;">gavel</span>Podmínky používání</h3>
            <button onclick="closeTermsModal()" style="background:none;border:none;cursor:pointer;padding:6px;"><span class="material-symbols-rounded" style="font-size:22px;color:#64748b;">close</span></button>
        </div>
        <div style="overflow-y:auto;flex:1;font-size:13px;line-height:1.8;color:#334155;">
            <p>Platforma PRELAB je webová aplikace pro podporu výuky laboratorní techniky, vytvořená jako bakalářská práce v rámci KITTV a KCHDCH. Aplikace je ve fázi beta testování. Vaše heslo je hashované a nelze ho přečíst. Používáme cookies pro přihlášení a anonymizované statistiky pro vylepšení aplikace. Kontakt: <a href="mailto:tomekstepan@seznam.cz" style="color:#6366f1;">tomekstepan@seznam.cz</a></p>
        </div>
    </div>
</div>

<script>
function openTroubleshooting(){ document.getElementById('troubleshootingModal').style.display='flex'; }
function closeTroubleshooting(){ document.getElementById('troubleshootingModal').style.display='none'; }
function submitTroubleshooting(){
    const cat=document.getElementById('troubleCategory').value;
    const desc=document.getElementById('troubleDescription').value;
    if(!desc.trim()){alert('Vyplňte prosím popis problému.');return;}
    fetch('../api/troubleshooting.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({category:cat,description:desc})})
    .then(r=>r.json()).then(d=>{alert(d.success?'Děkujeme za nahlášení!':('Chyba: '+(d.error||'Neznámá chyba')));closeTroubleshooting();})
    .catch(()=>{alert('Nepodařilo se odeslat hlášení.');});
}
function openTermsFromFooter(){ document.getElementById('termsModal').style.display='flex'; }
function closeTermsModal(){ document.getElementById('termsModal').style.display='none'; }
document.getElementById('termsModal')?.addEventListener('click',function(e){if(e.target===this)closeTermsModal();});
document.getElementById('troubleshootingModal')?.addEventListener('click',function(e){if(e.target===this)closeTroubleshooting();});
</script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('edulab');
?>

</body>
</html>
