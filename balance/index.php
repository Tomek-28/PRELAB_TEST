<?php




require_once __DIR__ . '/../dashboard/includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userId   = $_SESSION['user_id'];

logActivity('edulab_balance', 'User accessed Balancování rovnic hub');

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
  <title>Balancování rovnic – EduLAB</title>
  <link rel="icon" type="image/png" href="../logo.png">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    :root{--bg:#fafafa;--bg-card:#fff;--text:#0a0a0a;--text-secondary:#6b7280;--text-muted:#9ca3af;--border:#e5e7eb;--border-light:#f3f4f6}
    html,body{height:100%;font-family:'Inter',-apple-system,BlinkMacSystemFont,sans-serif;background:var(--bg);color:var(--text)}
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

     
    .hub-main{flex:1;display:flex;flex-direction:column;align-items:center;padding:48px 24px}
    .hub-hero{text-align:center;margin-bottom:48px;animation:heroFadeIn .6s ease both}
    .hub-hero h2{font-size:36px;font-weight:900;color:var(--text);margin-bottom:12px;letter-spacing:-.5px}
    .hub-hero p{font-size:15px;color:var(--text-secondary);max-width:520px;margin:0 auto;line-height:1.7}

     
    .modes-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;max-width:1000px;width:100%;animation:heroFadeIn .6s ease .15s both}
    .mode-card{background:var(--bg-card);border:1px solid var(--border);border-radius:16px;overflow:hidden;cursor:pointer;text-decoration:none;color:inherit;transition:all .3s cubic-bezier(.4,0,.2,1);position:relative;display:flex;flex-direction:column}
    .mode-card:hover{transform:translateY(-6px);box-shadow:0 20px 40px rgba(0,0,0,.08);border-color:transparent}
    .mode-card__icon{width:100%;aspect-ratio:16/9;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
    .mode-card__icon .material-symbols-rounded{font-size:56px;color:#fff;z-index:1;filter:drop-shadow(0 2px 8px rgba(0,0,0,.2))}
    .mode-card--sandbox .mode-card__icon{background:linear-gradient(135deg,#3b82f6,#1d4ed8)}
    .mode-card--products .mode-card__icon{background:linear-gradient(135deg,#10b981,#059669)}
    .mode-card--reactants .mode-card__icon{background:linear-gradient(135deg,#8b5cf6,#6d28d9)}
    .mode-card__body{padding:20px 20px 16px;flex:1;display:flex;flex-direction:column}
    .mode-card__body h3{font-size:16px;font-weight:700;margin-bottom:8px;letter-spacing:-.2px}
    .mode-card__body p{font-size:13px;color:var(--text-secondary);line-height:1.6;flex:1}
    .mode-card__footer{display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-top:1px solid var(--border-light)}
    .mode-tag{font-size:11px;font-weight:600;padding:4px 12px;border-radius:20px;text-transform:uppercase;letter-spacing:.5px}
    .tag-sim{background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe}
    .tag-game{background:#f0fdf4;color:#15803d;border:1px solid #bbf7d0}
    .mode-card__arrow{color:var(--text-muted);font-size:20px;transition:all .3s cubic-bezier(.4,0,.2,1)}
    .mode-card:hover .mode-card__arrow{transform:translateX(6px);color:var(--text)}

     
    @keyframes heroFadeIn{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
    .modes-grid .mode-card{animation:cardFadeIn .5s cubic-bezier(.4,0,.2,1) both}
    .modes-grid .mode-card:nth-child(1){animation-delay:.2s}
    .modes-grid .mode-card:nth-child(2){animation-delay:.3s}
    .modes-grid .mode-card:nth-child(3){animation-delay:.4s}
    @keyframes cardFadeIn{from{opacity:0;transform:translateY(16px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}
    .mode-card::before{content:'';position:absolute;inset:0;border-radius:16px;background:radial-gradient(circle at var(--mx,50%) var(--my,50%),rgba(99,102,241,.06) 0%,transparent 60%);opacity:0;transition:opacity .3s;pointer-events:none;z-index:0}
    .mode-card:hover::before{opacity:1}

     
    @media(max-width:900px){.modes-grid{grid-template-columns:1fr;max-width:420px}.hub-hero h2{font-size:28px}.hub-main{padding:32px 16px}}
    @media(max-width:600px){.edulab-header{padding:0 12px;height:52px}.header-title h1{font-size:15px}.league-badge span:last-child{display:none}.user-btn span{display:none}.user-btn{padding:6px 8px}.hub-hero h2{font-size:22px}.hub-hero p{font-size:13px}}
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
    <a href="../dashboard/pages/edulab.php" class="back-btn">
      <span class="material-symbols-rounded" style="font-size:16px">arrow_back</span>
      <span>EduLAB</span>
    </a>
    <div class="header-title">
      <img src="../logo.png" alt="Logo">
      <h1>Balancování rovnic</h1>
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

 
<main class="hub-main">
  <div class="hub-hero">
    <h2>Balancování rovnic</h2>
    <p>Interaktivní simulace chemických rovnic inspirovaná PhET. Zkoumej stechiometrii volně nebo soutěž v herních výzvách a sbírej body do ligy.</p>
  </div>

  <div class="modes-grid">
    <a href="sandbox.php" class="mode-card mode-card--sandbox">
      <div class="mode-card__icon">
        <span class="material-symbols-rounded">science</span>
      </div>
      <div class="mode-card__body">
        <h3>Simulace</h3>
        <p>Volná simulace bez skóre. Naklikej počet reaktantů a sleduj, jak vznikají produkty a zbytky.</p>
      </div>
      <div class="mode-card__footer">
        <span class="mode-tag tag-sim">Simulace</span>
        <span class="material-symbols-rounded mode-card__arrow">arrow_forward</span>
      </div>
    </a>

    <a href="game.php?mode=products" class="mode-card mode-card--products">
      <div class="mode-card__icon">
        <span class="material-symbols-rounded">target</span>
      </div>
      <div class="mode-card__body">
        <h3>Hra – najdi produkty</h3>
        <p>Dostaneš reaktanty a musíš správně určit produkty a zbytky. 5 výzev, až 10 bodů do ligy.</p>
      </div>
      <div class="mode-card__footer">
        <span class="mode-tag tag-game">Hra</span>
        <span class="material-symbols-rounded mode-card__arrow">arrow_forward</span>
      </div>
    </a>

    <a href="game.php?mode=reactants" class="mode-card mode-card--reactants">
      <div class="mode-card__icon">
        <span class="material-symbols-rounded">replay</span>
      </div>
      <div class="mode-card__body">
        <h3>Hra – najdi reaktanty</h3>
        <p>Dostaneš produkty a zbytky a musíš najít správný počet reaktantů. 5 výzev, až 10 bodů do ligy.</p>
      </div>
      <div class="mode-card__footer">
        <span class="mode-tag tag-game">Hra</span>
        <span class="material-symbols-rounded mode-card__arrow">arrow_forward</span>
      </div>
    </a>
  </div>
</main>

<script>
   
  function prelabCheckResolution(){
    var tooSmall = window.innerWidth < 1224 || window.innerHeight < 650;
    document.body.classList.toggle('prelab-resolution-blocked', tooSmall);
  }
  prelabCheckResolution();
  window.addEventListener('resize', prelabCheckResolution);
  window.addEventListener('orientationchange', prelabCheckResolution);

   
  document.querySelectorAll('.mode-card').forEach(function(card){
    card.addEventListener('mousemove', function(e){
      var r = card.getBoundingClientRect();
      card.style.setProperty('--mx', (((e.clientX - r.left) / r.width) * 100) + '%');
      card.style.setProperty('--my', (((e.clientY - r.top) / r.height) * 100) + '%');
    });
  });
</script>

</body>
</html>
