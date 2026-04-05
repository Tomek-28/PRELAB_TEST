<?php






session_start();
$isLoggedIn = !empty($_SESSION['user_id']);
$userName = htmlspecialchars($_SESSION['user_name'] ?? '', ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'] ?? '', ENT_QUOTES, 'UTF-8');





function parseHelpdeskYaml(string $file): array {
    
    if (function_exists('yaml_parse_file')) {
        $r = yaml_parse_file($file);
        if ($r) return $r;
    }

    $content = file_get_contents($file);
    if ($content === false) return ['videos' => [], 'faq' => []];

    
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $lines = explode("\n", $content);

    $result = [];
    $topKey = null;
    $item = null;
    $subArr = null;

    foreach ($lines as $line) {
        $raw = $line;
        $trimmed = trim($raw);
        if ($trimmed === '' || (isset($trimmed[0]) && $trimmed[0] === '#')) continue;

        $indent = strlen($raw) - strlen(ltrim($raw));

        
        if ($indent === 0 && preg_match('/^(\w+):\s*$/', $trimmed, $m)) {
            if ($item !== null && $topKey !== null) { $result[$topKey][] = $item; }
            $topKey = $m[1];
            if (!isset($result[$topKey])) $result[$topKey] = [];
            $item = null; $subArr = null;
            continue;
        }

        
        if ($indent >= 1 && $indent <= 4 && str_starts_with($trimmed, '- ')) {
            if ($item !== null && $topKey !== null) { $result[$topKey][] = $item; }
            $afterDash = substr($trimmed, 2);
            $item = [];
            $subArr = null;
            if (preg_match('/^(\w[\w_]*):\s*(.*)$/', $afterDash, $m)) {
                $val = trim($m[2]);
                
                if (strlen($val) >= 2 && $val[0] === '"' && substr($val, -1) === '"') {
                    $val = substr($val, 1, -1);
                }
                $item[$m[1]] = $val;
            }
            continue;
        }

        
        if ($indent >= 4 && str_starts_with($trimmed, '- ') && $subArr !== null && $item !== null) {
            $val = trim(substr($trimmed, 2));
            if (strlen($val) >= 2 && $val[0] === '"' && substr($val, -1) === '"') {
                $val = substr($val, 1, -1);
            }
            $item[$subArr][] = $val;
            continue;
        }

        
        if ($indent >= 2 && $item !== null && preg_match('/^(\w[\w_]*):\s*(.*)$/', $trimmed, $m)) {
            $val = trim($m[2]);
            if ($val === '' || $val === '[]') {
                
                $subArr = $m[1];
                $item[$m[1]] = [];
            } else {
                if (strlen($val) >= 2 && $val[0] === '"' && substr($val, -1) === '"') {
                    $val = substr($val, 1, -1);
                }
                $item[$m[1]] = $val;
                $subArr = null;
            }
            continue;
        }
    }
    if ($item !== null && $topKey !== null) { $result[$topKey][] = $item; }
    return $result;
}


$helpdeskData = ['videos' => [], 'faq' => []];
$yamlPath = __DIR__ . '/../../data/helpdesk.yaml';
if (file_exists($yamlPath)) {
    $helpdeskData = parseHelpdeskYaml($yamlPath);
    if (!$helpdeskData) $helpdeskData = ['videos' => [], 'faq' => []];
}

$videos = $helpdeskData['videos'] ?? [];
$faq = $helpdeskData['faq'] ?? [];


$sections = [];
foreach ($videos as $v) {
    $sec = $v['section'] ?? 'Ostatní';
    if (!isset($sections[$sec])) $sections[$sec] = [];
    $sections[$sec][] = $v;
}


$sectionIcons = [
    'Začínáme' => 'login',
    'Správa tříd' => 'school',
    'Laboratoř' => 'science',
    'Výzvy' => 'emoji_events',
    'EduLAB' => 'quiz',
    'Ostatní' => 'help',
];




function youtubeEmbedUrl(string $url): string {
    if (preg_match('/[?&]v=([^&]+)/', $url, $m)) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1];
    }
    if (preg_match('/youtu\.be\/([^?&]+)/', $url, $m)) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1];
    }
    return $url;
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Nápověda — PRELAB</title>
<link rel="icon" href="../../logo.png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet">
<link rel="stylesheet" href="../../css/lite-mode.css">
<style>
 
:root {
    --bg: #ffffff;
    --bg-card: #f8fafc;
    --bg-dark: #0f172a;
    --text: #1e293b;
    --text-muted: #64748b;
    --accent: #6366f1;
    --accent-light: #e0e7ff;
    --border: #e2e8f0;
    --radius: 16px;
    --shadow: 0 1px 3px rgba(0,0,0,0.06), 0 1px 2px rgba(0,0,0,0.04);
    --shadow-md: 0 4px 16px rgba(0,0,0,0.08);
    --shadow-lg: 0 10px 30px rgba(0,0,0,0.1);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html {
    scroll-behavior: smooth;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: var(--bg);
    color: var(--text);
    scrollbar-width: none;
}
html::-webkit-scrollbar { display: none; }
body { display: flex; flex-direction: column; min-height: 100vh; }

 
.helpdesk-header {
    background: #000;
    color: white;
    padding: 0 32px;
    display: flex; align-items: center; justify-content: space-between;
    height: 64px;
    z-index: 100; flex-shrink: 0;
    position: sticky; top: 0;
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
.header-right { display: flex; align-items: center; gap: 12px; }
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
    background: white; border: 1px solid var(--border); border-radius: 12px;
    box-shadow: var(--shadow-lg); min-width: 200px; padding: 8px; z-index: 1001;
}
.user-dropdown.show { display: block; }
.dropdown-item {
    display: flex; align-items: center; gap: 10px; padding: 10px 12px;
    border-radius: 8px; color: var(--text); text-decoration: none; font-size: 14px;
    transition: background 0.15s;
}
.dropdown-item:hover { background: #f1f5f9; }
.dropdown-item.logout { color: #ef4444; }
.dropdown-item i { font-size: 18px; }

 
.hero {
    background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #a78bfa 100%);
    color: white;
    padding: 60px 32px 48px;
    text-align: center;
    position: relative;
    overflow: hidden;
}
.hero::before {
    content: '';
    position: absolute; inset: 0;
    background:
        radial-gradient(ellipse 600px 300px at 20% 80%, rgba(255,255,255,0.12) 0%, transparent 70%),
        radial-gradient(ellipse 400px 250px at 80% 20%, rgba(255,255,255,0.10) 0%, transparent 70%);
    animation: heroShimmer 6s ease-in-out infinite alternate;
    pointer-events: none;
}
@keyframes heroShimmer {
    0%   { opacity: 0.5; transform: translateX(-30px) scale(1); }
    50%  { opacity: 1;   transform: translateX(30px) scale(1.05); }
    100% { opacity: 0.5; transform: translateX(-30px) scale(1); }
}
.hero::after {
    content: '';
    position: absolute; inset: 0;
    background: repeating-linear-gradient(
        90deg,
        transparent,
        transparent 60px,
        rgba(255,255,255,0.03) 60px,
        rgba(255,255,255,0.03) 61px
    );
    animation: heroLines 20s linear infinite;
    pointer-events: none;
}
@keyframes heroLines {
    from { transform: translateX(0); }
    to   { transform: translateX(61px); }
}
.hero > * { position: relative; z-index: 1; }
.hero h2 {
    font-size: 32px; font-weight: 800; margin-bottom: 12px;
    letter-spacing: -0.5px;
    animation: heroTitle 0.8s ease-out both;
}
@keyframes heroTitle {
    from { opacity: 0; transform: translateY(20px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
.hero p {
    font-size: 16px; opacity: 0.85; max-width: 560px; margin: 0 auto 28px;
    line-height: 1.6;
    animation: heroTitle 0.8s 0.15s ease-out both;
}
.search-wrap {
    animation: heroTitle 0.8s 0.3s ease-out both;
}

 
.search-wrap {
    max-width: 560px; margin: 0 auto; position: relative;
}
.search-wrap input {
    width: 100%; padding: 14px 20px 14px 48px;
    border: none; border-radius: 14px;
    font-size: 15px; font-family: inherit;
    background: rgba(255,255,255,0.95);
    color: var(--text);
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    outline: none;
    transition: box-shadow 0.2s;
}
.search-wrap input:focus {
    box-shadow: 0 4px 24px rgba(0,0,0,0.2);
}
.search-wrap input::placeholder { color: #94a3b8; }
.search-wrap .search-icon {
    position: absolute; left: 16px; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: 20px; pointer-events: none;
}

 
.content { max-width: 1100px; margin: 0 auto; padding: 40px 24px 60px; width: 100%; }

 
.section-nav {
    display: flex; gap: 8px; flex-wrap: wrap; justify-content: center;
    margin-bottom: 40px;
}
.section-pill {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 18px; border-radius: 24px;
    background: var(--bg-card); border: 1px solid var(--border);
    color: var(--text-muted); font-size: 13px; font-weight: 600;
    cursor: pointer; transition: all 0.2s; text-decoration: none;
}
.section-pill:hover, .section-pill.active {
    background: var(--accent); color: white; border-color: var(--accent);
}
.section-pill .material-symbols-rounded { font-size: 16px; }

 
.faq-section { margin-bottom: 48px; }
.faq-section h3 {
    font-size: 22px; font-weight: 700; margin-bottom: 20px;
    display: flex; align-items: center; gap: 10px;
}
.faq-section h3 .material-symbols-rounded { color: var(--accent); font-size: 26px; }

.faq-item {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 12px;
    margin-bottom: 8px;
    overflow: hidden;
    transition: box-shadow 0.2s;
}
.faq-item:hover { box-shadow: var(--shadow); }
.faq-question {
    display: flex; align-items: center; justify-content: space-between;
    padding: 16px 20px; cursor: pointer; font-weight: 600;
    font-size: 14px; gap: 12px; user-select: none;
}
.faq-question .material-symbols-rounded {
    font-size: 20px; color: var(--text-muted);
    transition: transform 0.3s;
}
.faq-item.open .faq-question .material-symbols-rounded { transform: rotate(180deg); }
.faq-answer {
    max-height: 0; overflow: hidden;
    transition: max-height 0.35s ease;
}
.faq-answer-inner {
    padding: 0 20px 16px;
    font-size: 14px; line-height: 1.7; color: var(--text-muted);
}

 
.faq-pagination {
    display: flex; align-items: center; justify-content: center;
    gap: 8px; margin-top: 20px; flex-wrap: wrap;
}
.faq-page-btn {
    min-width: 36px; height: 36px; padding: 0 10px;
    border: 1px solid var(--border); background: var(--bg-card);
    border-radius: 8px; font-size: 13px; font-weight: 600;
    cursor: pointer; color: var(--text); transition: all 0.2s;
    display: flex; align-items: center; justify-content: center; gap: 4px;
}
.faq-page-btn:hover { border-color: var(--accent); color: var(--accent); }
.faq-page-btn.active { background: var(--accent); color: #fff; border-color: var(--accent); }
.faq-page-btn:disabled { opacity: 0.4; cursor: not-allowed; }
.faq-page-info { font-size: 13px; color: var(--text-muted); margin: 0 4px; }

 
.video-section { margin-bottom: 48px; }
.video-section h3 {
    font-size: 22px; font-weight: 700; margin-bottom: 20px;
    display: flex; align-items: center; gap: 10px;
}
.video-section h3 .material-symbols-rounded { color: var(--accent); font-size: 26px; }

.video-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 20px;
}

.video-card {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    overflow: hidden;
    transition: box-shadow 0.3s, transform 0.3s;
}
.video-card:hover {
    box-shadow: var(--shadow-lg);
    transform: translateY(-2px);
}
.video-card[hidden] { display: none; }

.video-thumb {
    position: relative;
    width: 100%; aspect-ratio: 21/9;
    background: #0f172a;
    cursor: pointer;
    overflow: hidden;
}
.video-thumb img {
    width: 100%; height: 100%; object-fit: cover;
    transition: opacity 0.3s;
}
.video-thumb .play-overlay {
    position: absolute; inset: 0;
    display: flex; align-items: center; justify-content: center;
    background: rgba(0,0,0,0.3);
    transition: background 0.3s;
}
.video-thumb:hover .play-overlay { background: rgba(0,0,0,0.15); }
.play-overlay .material-symbols-rounded {
    font-size: 56px; color: white;
    filter: drop-shadow(0 2px 8px rgba(0,0,0,0.3));
    transition: transform 0.3s;
}
.video-thumb:hover .play-overlay .material-symbols-rounded { transform: scale(1.1); }

.video-thumb iframe {
    position: absolute; inset: 0;
    width: 100%; height: 100%; border: none;
}

.video-info { padding: 16px 20px; }
.video-info h4 {
    font-size: 15px; font-weight: 700; margin-bottom: 6px;
    color: var(--text);
}
.video-info p {
    font-size: 13px; line-height: 1.6; color: var(--text-muted);
    margin-bottom: 10px;
}
.video-tags { display: flex; flex-wrap: wrap; gap: 4px; }
.video-tag {
    background: var(--accent-light); color: var(--accent);
    font-size: 11px; font-weight: 600;
    padding: 3px 8px; border-radius: 6px;
}

 
.no-results {
    text-align: center; padding: 60px 20px;
    color: var(--text-muted); display: none;
}
.no-results .material-symbols-rounded { font-size: 48px; margin-bottom: 12px; display: block; color: #cbd5e1; }
.no-results p { font-size: 15px; }

 
.site-footer{background:linear-gradient(135deg,#1e293b 0%,#0f172a 100%);color:white;margin-top:auto;flex-shrink:0}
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
.footer-institution img{max-width:280px;opacity:.85;transition:opacity .25s;filter:brightness(0) invert(1)}
.footer-institution img:hover{opacity:1}
.footer-institution p{font-size:12px;line-height:1.8;opacity:.7}
.footer-institution p a{display:inline;font-size:12px;opacity:.85}
.footer-bottom{border-top:1px solid rgba(255,255,255,.08);padding-top:20px;display:flex;align-items:center;justify-content:space-between;font-size:12px;opacity:.5}
.footer-bottom a{color:white;text-decoration:none;opacity:.8;transition:opacity .25s}
.footer-bottom a:hover{opacity:1}

 
@media (max-width: 900px) {
    .footer-grid { grid-template-columns: 1fr 1fr; gap: 24px; }
    .hero { padding: 40px 20px 36px; }
    .hero h2 { font-size: 24px; }
    .hero p { font-size: 14px; margin-bottom: 20px; }
    .video-grid { grid-template-columns: 1fr 1fr; }
    .content { padding: 32px 16px 48px; }
    .faq-section h3,
    .video-section h3 { font-size: 19px; }
}
@media (max-width: 700px) {
    .video-grid { grid-template-columns: 1fr; }
    .footer-grid { grid-template-columns: 1fr; gap: 20px; }
}
@media (max-width: 600px) {
     
    .helpdesk-header { padding: 0 12px; height: 52px; }
    .back-btn span:last-child { display: none; }
    .header-title h1 { font-size: 15px; }
    .header-title img { display: none; }
    .header-right .user-btn span { display: none; }
    .header-right .user-btn { padding: 6px 10px; }

     
    .hero { padding: 32px 16px 28px; }
    .hero h2 { font-size: 20px; margin-bottom: 8px; }
    .hero p { font-size: 13px; line-height: 1.5; margin-bottom: 16px; }
    .search-wrap input { padding: 12px 16px 12px 42px; font-size: 14px; border-radius: 12px; }
    .search-wrap .search-icon { left: 14px; font-size: 18px; }

     
    .section-nav { gap: 6px; justify-content: flex-start; flex-wrap: wrap; padding-bottom: 8px; margin-bottom: 28px; }
    .section-pill { padding: 6px 12px; font-size: 12px; }
    .section-pill .material-symbols-rounded { font-size: 14px; }

     
    .content { padding: 20px 10px 36px; }

     
    .faq-section h3 { font-size: 17px; margin-bottom: 14px; }
    .faq-section h3 .material-symbols-rounded { font-size: 22px; }
    .faq-question { padding: 12px 14px; font-size: 13px; gap: 8px; }
    .faq-question .material-symbols-rounded { font-size: 18px; }
    .faq-answer-inner { padding: 0 14px 12px; font-size: 13px; }
    .faq-item { border-radius: 10px; }

     
    .video-section h3 { font-size: 17px; margin-bottom: 14px; }
    .video-section h3 .material-symbols-rounded { font-size: 22px; }
    .video-grid { gap: 14px; }
    .video-card { border-radius: 12px; }
    .video-info { padding: 12px 14px; }
    .video-info h4 { font-size: 14px; }
    .video-info p { font-size: 12px; margin-bottom: 8px; }
    .video-tag { font-size: 10px; padding: 2px 6px; }
    .play-overlay .material-symbols-rounded { font-size: 42px; }

     
    .footer-inner { padding: 28px 16px; }
    .footer-about-logo h4 { font-size: 15px; }
    .footer-about p { font-size: 12px; }
    .footer-col h5 { font-size: 11px; margin-bottom: 10px; }
    .footer-col a { font-size: 12px; }
    .footer-bottom { flex-direction: column; gap: 8px; text-align: center; font-size: 11px; }
}
@media (max-width: 400px) {
    .hero { padding: 24px 12px 20px; }
    .hero h2 { font-size: 18px; }
    .hero p { font-size: 12px; }
    .search-wrap input { font-size: 13px; padding: 10px 14px 10px 38px; }
    .content { padding: 16px 8px 28px; }
    .faq-question { padding: 10px 12px; font-size: 12px; }
    .faq-answer-inner { font-size: 12px; padding: 0 12px 10px; }
    .section-nav { margin-bottom: 20px; }
}

 
@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(20px); }
    to   { opacity: 1; transform: translateY(0); }
}
.faq-section, .video-section { animation: fadeInUp 0.5s ease both; }
.video-section:nth-child(2) { animation-delay: 0.05s; }
.video-section:nth-child(3) { animation-delay: 0.1s; }
.video-section:nth-child(4) { animation-delay: 0.15s; }
</style>
</head>
<body class="page-helpdesk">

 
<header class="helpdesk-header">
    <div class="header-left">
        <a class="back-btn" href="javascript:void(0)" onclick="history.back(); return false;">
            <span class="material-symbols-rounded" style="font-size:16px">arrow_back</span>
            <span>Zpět</span>
        </a>

        <div class="header-title">
            <img src="../../logo.png" alt="PRELAB">
            <h1>Nápověda</h1>
        </div>
    </div>
    <div class="header-right">
        <?php if ($isLoggedIn): ?>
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
                <a href="./dashboard.php" class="dropdown-item">
                    <i class="material-symbols-rounded">dashboard</i>
                    <span>Dashboard</span>
                </a>
                <a href="./logout.php" class="dropdown-item logout">
                    <i class="material-symbols-rounded">logout</i>
                    <span>Odhlásit se</span>
                </a>
            </div>
        </div>
        <?php else: ?>
        <a href="./sign-in.php" class="back-btn">
            <span class="material-symbols-rounded" style="font-size:16px;">login</span>
            <span>Přihlásit se</span>
        </a>
        <?php endif; ?>
    </div>
</header>

 
<section class="hero">
    <h2>Jak vám můžeme pomoci?</h2>
    <p>Najděte odpovědi na nejčastější dotazy nebo si pusťte video tutoriály ke každé části aplikace PRELAB.</p>
    <div class="search-wrap">
        <span class="material-symbols-rounded search-icon">search</span>
        <input type="text" id="searchInput" placeholder="Hledejte – např. „konektory", „uložení", „třída"…" autocomplete="off">
    </div>
</section>

 
<div class="content">

     
    <nav class="section-nav" id="sectionNav">
        <button class="section-pill active" data-filter="all" onclick="filterSection('all', this)">
            <span class="material-symbols-rounded">apps</span> Vše
        </button>
        <button class="section-pill" data-filter="faq" onclick="filterSection('faq', this)">
            <span class="material-symbols-rounded">help</span> FAQ
        </button>
        <?php foreach ($sections as $secName => $vids): ?>
        <button class="section-pill" data-filter="<?= htmlspecialchars($secName) ?>" onclick="filterSection('<?= htmlspecialchars($secName, ENT_QUOTES) ?>', this)">
            <span class="material-symbols-rounded"><?= $sectionIcons[$secName] ?? 'help' ?></span>
            <?= htmlspecialchars($secName) ?>
        </button>
        <?php endforeach; ?>
    </nav>

     
    <div class="faq-section" data-section="faq" id="faqSection">
        <h3><span class="material-symbols-rounded">quiz</span> Nejčastější dotazy</h3>
        <div id="faqList">
        <?php foreach ($faq as $i => $item): ?>
        <div class="faq-item" data-keywords="<?= htmlspecialchars(mb_strtolower($item['question'] . ' ' . $item['answer']), ENT_QUOTES, 'UTF-8') ?>">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span><?= htmlspecialchars($item['question']) ?></span>
                <span class="material-symbols-rounded">expand_more</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner"><?= htmlspecialchars($item['answer']) ?></div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <div class="faq-pagination" id="faqPagination"></div>
    </div>

     
    <?php foreach ($sections as $secName => $vids): ?>
    <div class="video-section" data-section="<?= htmlspecialchars($secName) ?>">
        <h3><span class="material-symbols-rounded"><?= $sectionIcons[$secName] ?? 'help' ?></span> <?= htmlspecialchars($secName) ?></h3>
        <div class="video-grid">
            <?php foreach ($vids as $v):
                $embedUrl = youtubeEmbedUrl($v['youtube_url']);
                preg_match('/embed\/([^?&]+)/', $embedUrl, $idMatch);
                $videoId = $idMatch[1] ?? '';
                $thumbUrl = $videoId ? "https://img.youtube.com/vi/$videoId/hqdefault.jpg" : '';
                $kw = implode(' ', array_map('mb_strtolower', $v['keywords'] ?? []));
            ?>
            <div class="video-card" data-keywords="<?= htmlspecialchars(mb_strtolower($v['title'] . ' ' . $v['description'] . ' ' . $kw), ENT_QUOTES, 'UTF-8') ?>">
                <div class="video-thumb" data-embed="<?= htmlspecialchars($embedUrl) ?>" onclick="playVideo(this)">
                    <?php if ($thumbUrl): ?>
                    <img src="<?= $thumbUrl ?>" alt="<?= htmlspecialchars($v['title']) ?>" loading="lazy">
                    <?php endif; ?>
                    <div class="play-overlay">
                        <span class="material-symbols-rounded">play_circle</span>
                    </div>
                </div>
                <div class="video-info">
                    <h4><?= htmlspecialchars($v['title']) ?></h4>
                    <p><?= htmlspecialchars($v['description']) ?></p>
                    <div class="video-tags">
                        <?php foreach (($v['keywords'] ?? []) as $kw): ?>
                        <span class="video-tag"><?= htmlspecialchars($kw) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

     
    <div class="no-results" id="noResults">
        <span class="material-symbols-rounded">search_off</span>
        <p>Žádné výsledky pro zadaný dotaz.</p>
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
                    <li><a href="./projects.php"><span class="material-symbols-rounded">folder</span>Moje aparatury</a></li>
                    <li><a href="./classes.php"><span class="material-symbols-rounded">school</span>Třídy</a></li>
                    <li><a href="./dashboard.php"><span class="material-symbols-rounded">dashboard</span>Přehled</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h5>Podpora</h5>
                <ul>
                    <li><a href="./helpdesk.php"><span class="material-symbols-rounded">help</span>Nápověda</a></li>
                    <li><a href="mailto:tomekstepan@seznam.cz"><span class="material-symbols-rounded">mail</span>Kontakt</a></li>
                    <li><a href="https://is.cuni.cz/studium/dipl_st/index.php?id=a4a5e785a9980382b74ee6df33cbdb8a&tid=1&doo=detail&did=293731" target="_blank"><span class="material-symbols-rounded">description</span>Zadání SIS</a></li>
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
                <span>Verze 2.3.2</span>
            </div>
        </div>
    </div>
</footer>

<script>
(function() {
    'use strict';

     
    window.toggleUserMenu = function() {
        document.getElementById('userDropdown').classList.toggle('show');
    };
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.user-menu')) {
            document.getElementById('userDropdown')?.classList.remove('show');
        }
    });

     
    window.toggleFaq = function(el) {
        const item = el.closest('.faq-item');
        const answer = item.querySelector('.faq-answer');
        const isOpen = item.classList.contains('open');

         
        document.querySelectorAll('.faq-item.open').forEach(other => {
            if (other !== item) {
                other.classList.remove('open');
                other.querySelector('.faq-answer').style.maxHeight = '0';
            }
        });

        if (isOpen) {
            item.classList.remove('open');
            answer.style.maxHeight = '0';
        } else {
            item.classList.add('open');
            answer.style.maxHeight = answer.scrollHeight + 'px';
        }
    };

     
    const FAQ_PER_PAGE = 10;
    let faqCurrentPage = 1;
    let filteredFaqItems = [];

    function renderFaqPage(items, page) {
        const start = (page - 1) * FAQ_PER_PAGE;
        const end = start + FAQ_PER_PAGE;
        items.forEach((item, idx) => {
            item.style.display = (idx >= start && idx < end) ? '' : 'none';
             
            if (idx < start || idx >= end) {
                item.classList.remove('open');
                const ans = item.querySelector('.faq-answer');
                if (ans) ans.style.maxHeight = '0';
            }
        });
        renderFaqPagination(items.length, page);
    }

    function renderFaqPagination(total, page) {
        const container = document.getElementById('faqPagination');
        if (!container) return;
        const totalPages = Math.ceil(total / FAQ_PER_PAGE);
        if (totalPages <= 1) { container.innerHTML = ''; return; }

        let html = '';
        html += `<button class="faq-page-btn" onclick="goFaqPage(${page - 1})" ${page === 1 ? 'disabled' : ''}><span class="material-symbols-rounded" style="font-size:16px;">chevron_left</span></button>`;
        for (let p = 1; p <= totalPages; p++) {
            html += `<button class="faq-page-btn${p === page ? ' active' : ''}" onclick="goFaqPage(${p})">${p}</button>`;
        }
        html += `<button class="faq-page-btn" onclick="goFaqPage(${page + 1})" ${page === totalPages ? 'disabled' : ''}><span class="material-symbols-rounded" style="font-size:16px;">chevron_right</span></button>`;
        html += `<span class="faq-page-info">${(page - 1) * FAQ_PER_PAGE + 1}–${Math.min(page * FAQ_PER_PAGE, total)} z ${total}</span>`;
        container.innerHTML = html;
    }

    window.goFaqPage = function(page) {
        faqCurrentPage = page;
        renderFaqPage(filteredFaqItems, page);
    };

     
    window.playVideo = function(thumbEl) {
        const embedUrl = thumbEl.dataset.embed;
        if (!embedUrl) return;
        thumbEl.innerHTML = '<iframe src="' + embedUrl + '?autoplay=1&rel=0" allow="autoplay; encrypted-media" allowfullscreen></iframe>';
    };

     
    let currentFilter = 'all';
    window.filterSection = function(filter, btn) {
        currentFilter = filter;
        document.querySelectorAll('.section-pill').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        applyFilters();
    };

     
    const searchInput = document.getElementById('searchInput');
    let searchTimeout;
    searchInput.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(applyFilters, 200);
    });

    function applyFilters() {
        const query = searchInput.value.trim().toLowerCase();
        const faqSection = document.getElementById('faqSection');
        const videoSections = document.querySelectorAll('.video-section');
        const faqItems = Array.from(document.querySelectorAll('.faq-item'));
        let anyVisible = false;

         
        if (currentFilter === 'all' || currentFilter === 'faq') {
            faqSection.style.display = '';
            filteredFaqItems = faqItems.filter(item => {
                const kw = item.dataset.keywords || '';
                return !query || kw.includes(query);
            });
            if (filteredFaqItems.length === 0 && query) {
                faqSection.style.display = 'none';
            } else {
                anyVisible = true;
                faqCurrentPage = 1;
                renderFaqPage(filteredFaqItems, 1);
                 
                faqItems.forEach(item => {
                    if (!filteredFaqItems.includes(item)) item.style.display = 'none';
                });
            }
        } else {
            faqSection.style.display = 'none';
            faqItems.forEach(item => item.style.display = 'none');
        }

         
        videoSections.forEach(sec => {
            const secName = sec.dataset.section;
            if (currentFilter !== 'all' && currentFilter !== 'faq' && currentFilter !== secName) {
                sec.style.display = 'none';
                return;
            }
            sec.style.display = '';
            let secVisible = false;
            sec.querySelectorAll('.video-card').forEach(card => {
                const kw = card.dataset.keywords || '';
                const match = !query || kw.includes(query);
                card.hidden = !match;
                if (match) secVisible = true;
            });
            if (!secVisible) sec.style.display = 'none';
            else anyVisible = true;
        });

        document.getElementById('noResults').style.display = anyVisible ? 'none' : 'block';
    }

     
    filteredFaqItems = Array.from(document.querySelectorAll('.faq-item'));
    renderFaqPage(filteredFaqItems, 1);
})();
</script>
<script src="../../js/lite-mode.js"></script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('helpdesk');
?>
</body>
</html>
