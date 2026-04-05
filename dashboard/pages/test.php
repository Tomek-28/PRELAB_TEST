<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];

logActivity('edulab_quiz', 'User accessed EduLAB quiz');


$componentsFile = __DIR__ . '/../../data/components.yaml';
$components = [];
if (file_exists($componentsFile)) {
    $yaml = file_get_contents($componentsFile);
    preg_match_all('/^\s{2}- id:\s*(.+)$/m', $yaml, $idMatches);
    preg_match_all('/^\s{4}name:\s*(.+)$/m', $yaml, $nameMatches);
    preg_match_all('/^\s{4}type:\s*(.+)$/m', $yaml, $typeMatches);
    
    
    $webpDir = __DIR__ . '/../../components/';
    $webpFiles = glob($webpDir . '*.webp');
    $webpMap = [];
    foreach ($webpFiles as $f) {
        $base = basename($f);
        if (preg_match('/^(.+?)(?:\s*\(\d+\))?\.webp$/', $base, $m)) {
            $cid = trim($m[1]);
            if (!isset($webpMap[$cid])) $webpMap[$cid] = [];
            $webpMap[$cid][] = '../../components/' . rawurlencode($base);
        }
    }
    
    for ($i = 0; $i < count($idMatches[1]); $i++) {
        $id = trim($idMatches[1][$i]);
        $name = trim($nameMatches[1][$i]);
        $type = isset($typeMatches[1][$i]) ? trim($typeMatches[1][$i]) : 'other';
        $svgPath = '../../components/' . $id . '.svg';
        $webps = $webpMap[$id] ?? [];
        $components[] = [
            'id' => $id,
            'name' => $name,
            'type' => $type,
            'svg' => $svgPath,
            'webps' => $webps
        ];
    }
}
$componentsJson = json_encode($components, JSON_UNESCAPED_UNICODE);


$leagueTotal = 0;
try {
  require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
    $stmtLeague = $pdo->prepare("SELECT COALESCE(SUM(best_score), 0) AS total FROM user_challenge_scores WHERE user_id = ?");
    $stmtLeague->execute([$userId]);
    $leagueTotal = (int)$stmtLeague->fetchColumn();
} catch (Exception $e) {
    $leagueTotal = 0;
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Poznávačka – EduLAB</title>
  <link rel="icon" type="image/png" href="../../logo.png" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body {
      height: 100%;
      font-family: 'Inter', sans-serif;
      background: #f1f5f9;
      color: #1e293b;
    }
    body { display: flex; flex-direction: column; min-height: 100vh; }

    .edulab-header {
      background: #0a0a0a;
      border-bottom: none;
      padding: 0 24px;
      display: flex; align-items: center; justify-content: space-between;
      height: 64px;
      box-shadow: none;
      z-index: 100; flex-shrink: 0;
    }
    .header-left { display: flex; align-items: center; gap: 16px; }
    .back-btn {
      background: rgba(255,255,255,0.1); color: white; border: none;
      padding: 8px 16px; border-radius: 8px; font-size: 14px;
      font-weight: 600; cursor: pointer; display: flex;
      align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none;
    }
    .back-btn:hover { background: rgba(255,255,255,0.2); transform: translateY(-1px); }
    .header-title { display: flex; align-items: center; gap: 12px; }
    .header-title img { width: 32px; height: 32px; }
    .header-title h1 { font-size: 18px; font-weight: 700; color: white; margin: 0; }
    .header-title .beta-badge {
      background: rgba(255,255,255,0.15); color: rgba(255,255,255,0.8);
      font-size: 10px; font-weight: 700;
      padding: 3px 8px; border-radius: 10px; text-transform: uppercase; letter-spacing: 0.5px;
    }
    .header-right { display: flex; align-items: center; gap: 12px; }
    .score-display {
      display: flex; align-items: center; gap: 12px;
      background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.12); padding: 8px 16px; border-radius: 10px;
    }
    .score-item { display: flex; align-items: center; gap: 6px; }
    .score-item .material-symbols-rounded { font-size: 18px; }
    .score-item .score-value { font-size: 15px; font-weight: 700; color: white; }
    .score-item .score-label { font-size: 10px; color: rgba(255,255,255,0.5); }
    .score-sep { width: 1px; height: 24px; background: rgba(255,255,255,0.15); }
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
      align-items: center; padding: 32px 24px; overflow-y: auto;
    }

    .setup-screen { max-width: 700px; width: 100%; animation: fadeIn 0.3s ease; }
    .setup-card {
      background: white; border-radius: 16px;
      box-shadow: 0 4px 24px rgba(0,0,0,0.06); padding: 40px; margin-bottom: 24px;
    }
    .setup-card h2 { font-size: 24px; font-weight: 700; margin-bottom: 8px; display: flex; align-items: center; gap: 12px; }
    .setup-card .subtitle { color: #64748b; font-size: 14px; margin-bottom: 32px; }

    .option-group { margin-bottom: 32px; }
    .option-group h3 { font-size: 13px; font-weight: 700; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 12px; }
    .option-cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
    .option-card {
      background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 12px;
      padding: 20px 16px; text-align: center; cursor: pointer; transition: all 0.2s;
    }
    .option-card:hover { border-color: #94a3b8; background: #f1f5f9; }
    .option-card.selected { border-color: #1a1a1a; background: #f8fafc; box-shadow: 0 0 0 1px #1a1a1a; }
    .option-card .card-icon { font-size: 32px; margin-bottom: 8px; display: block; color: #64748b; }
    .option-card.selected .card-icon { color: #1a1a1a; }
    .option-card .card-title { font-size: 14px; font-weight: 600; color: #1e293b; margin-bottom: 4px; }
    .option-card .card-desc { font-size: 11px; color: #94a3b8; line-height: 1.4; }

    .mode-cards { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
    .mode-card {
      background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 12px;
      padding: 20px; cursor: pointer; transition: all 0.2s;
    }
    .mode-card:hover { border-color: #94a3b8; }
    .mode-card.selected { border-color: #1a1a1a; box-shadow: 0 0 0 1px #1a1a1a; }
    .mode-card .mode-icon { font-size: 28px; margin-bottom: 8px; display: block; color: #64748b; }
    .mode-card.selected .mode-icon { color: #1a1a1a; }
    .mode-card .mode-title { font-size: 15px; font-weight: 600; color: #1e293b; margin-bottom: 4px; }
    .mode-card .mode-desc { font-size: 12px; color: #94a3b8; line-height: 1.5; }
    .mode-card .mode-difficulty { display: inline-block; font-size: 10px; font-weight: 700; padding: 3px 8px; border-radius: 6px; margin-top: 8px; text-transform: uppercase; letter-spacing: 0.5px; }
    .mode-card .mode-difficulty.easy { background: #dcfce7; color: #16a34a; }
    .mode-card .mode-difficulty.medium { background: #fef3c7; color: #d97706; }
    .mode-card .mode-difficulty.hard { background: #fecaca; color: #dc2626; }

    .direction-toggle { display: flex; gap: 8px; margin-top: 16px; }
    .dir-btn {
      flex: 1; padding: 14px; border: 2px solid #e2e8f0; border-radius: 10px;
      background: #f8fafc; cursor: pointer; text-align: center; transition: all 0.2s; font-family: inherit;
    }
    .dir-btn:hover { border-color: #94a3b8; }
    .dir-btn.selected { border-color: #1a1a1a; background: white; box-shadow: 0 0 0 1px #1a1a1a; }
    .dir-btn .dir-icon { font-size: 24px; display: block; margin-bottom: 4px; }
    .dir-btn .dir-title { font-size: 13px; font-weight: 600; color: #1e293b; }
    .dir-btn .dir-desc { font-size: 11px; color: #94a3b8; }

    .start-btn {
      width: 100%; padding: 16px; background: #1a1a1a; color: white;
      border: none; border-radius: 12px; font-size: 16px; font-weight: 700;
      cursor: pointer; transition: all 0.2s; margin-top: 24px;
      display: flex; align-items: center; justify-content: center; gap: 8px; font-family: inherit;
    }
    .start-btn:hover { background: #000; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(0,0,0,0.2); }

    .game-screen { max-width: 900px; width: 100%; display: none; animation: fadeIn 0.3s ease; }
    .game-screen.active { display: block; }
    .setup-screen.hidden { display: none; }

    .game-header-bar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; gap: 16px; }
    .game-progress { flex: 1; background: #e2e8f0; border-radius: 100px; height: 8px; overflow: hidden; }
    .game-progress-fill { height: 100%; background: linear-gradient(90deg, #1a1a1a, #374151); border-radius: 100px; transition: width 0.4s ease; }
    .game-counter { font-size: 14px; font-weight: 600; color: #64748b; white-space: nowrap; }
    .game-streak { display: flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 600; color: #f59e0b; white-space: nowrap; }

    .quiz-card {
      background: white; border-radius: 16px;
      box-shadow: 0 4px 24px rgba(0,0,0,0.06); padding: 40px; text-align: center;
    }
    .quiz-card .question-label { font-size: 13px; font-weight: 600; color: #94a3b8; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 16px; }
    .quiz-card .svg-display {
      background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px;
      padding: 24px; margin-bottom: 24px; display: flex; align-items: center;
      justify-content: center; min-height: 200px; max-height: 300px;
    }
    .quiz-card .svg-display img { max-width: 100%; max-height: 250px; object-fit: contain; image-orientation: from-image; }
    .quiz-card .name-display {
      font-size: 24px; font-weight: 700; color: #1e293b; margin-bottom: 24px;
      padding: 24px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px;
    }

     
    .choices-container { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
    .choice-btn {
      padding: 18px 16px; border: 2px solid #e2e8f0; border-radius: 12px;
      background: white; cursor: pointer; font-size: 14px; font-weight: 600;
      color: #1e293b; transition: all 0.2s; font-family: inherit;
    }
    .choice-btn:hover { border-color: #1a1a1a; background: #f8fafc; }
    .choice-btn.correct { border-color: #16a34a; background: #dcfce7; color: #16a34a; }
    .choice-btn.wrong { border-color: #dc2626; background: #fecaca; color: #dc2626; }
    .choice-btn.choice-svg { display: flex; align-items: center; justify-content: center; min-height: 120px; padding: 12px; }
    .choice-btn.choice-svg img { max-width: 100%; max-height: 100px; object-fit: contain; }

    .text-input-container { margin-top: 16px; }
    .text-input {
      width: 100%; padding: 16px 20px; border: 2px solid #e2e8f0; border-radius: 12px;
      font-size: 16px; font-family: inherit; text-align: center; outline: none; transition: all 0.2s;
    }
    .text-input:focus { border-color: #1a1a1a; }
    .text-input.correct { border-color: #16a34a; background: #dcfce7; }
    .text-input.wrong { border-color: #dc2626; background: #fecaca; }
    .submit-answer-btn {
      margin-top: 12px; padding: 14px 32px; background: #1a1a1a; color: white;
      border: none; border-radius: 10px; font-size: 14px; font-weight: 600;
      cursor: pointer; transition: all 0.2s; font-family: inherit;
    }
    .submit-answer-btn:hover { background: #000; }
    .hint-text { margin-top: 12px; font-size: 13px; color: #94a3b8; }

     
    .matching-container { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    .matching-column { display: flex; flex-direction: column; gap: 8px; }
    .matching-column h4 { font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; text-align: center; }

    .match-item {
      border: 2px solid #e2e8f0; border-radius: 10px; background: white;
      cursor: pointer; transition: all 0.2s; text-align: center;
      font-size: 13px; font-weight: 500; color: #1e293b;
      display: flex; align-items: center; justify-content: center;
      padding: 6px 10px; overflow: hidden;
    }
    .match-item.match-right { height: 64px; }
    .match-item.match-left { height: 136px; }
    .match-item:hover { border-color: #94a3b8; }
    .match-item.selected { border-color: #1a1a1a; background: #f1f5f9; box-shadow: 0 0 0 1px #1a1a1a; }
    .match-item.matched { border-color: #16a34a; background: #dcfce7; color: #16a34a; cursor: default; opacity: 0.7; }
    .match-item.wrong-match { border-color: #dc2626; background: #fecaca; }
    .match-item img { max-height: 100%; max-width: 100%; object-fit: contain; }
    .match-item.match-left img { max-height: 120px; }
    .match-item.match-right img { max-height: 48px; }
    .match-status { grid-column: 1 / -1; text-align: center; font-size: 14px; font-weight: 500; color: #64748b; margin-top: 8px; }

     
    .results-screen { display: none; max-width: 600px; width: 100%; animation: fadeIn 0.3s ease; }
    .results-screen.active { display: block; }
    .results-card { background: white; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.06); padding: 48px; text-align: center; }
    .results-icon { font-size: 64px; margin-bottom: 16px; }
    .results-card h2 { font-size: 28px; font-weight: 700; margin-bottom: 8px; }
    .results-card .results-subtitle { font-size: 15px; color: #64748b; margin-bottom: 32px; }
    .results-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 32px; }
    .stat-box { background: #f8fafc; border-radius: 12px; padding: 20px; }
    .stat-box .stat-value { font-size: 28px; font-weight: 700; color: #1e293b; }
    .stat-box .stat-label { font-size: 12px; color: #94a3b8; margin-top: 4px; }
    .league-notice {
      background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px;
      padding: 12px 16px; font-size: 13px; color: #92400e; margin-bottom: 24px;
      display: flex; align-items: center; gap: 8px; justify-content: center;
    }
    .league-notice .material-symbols-rounded { font-size: 18px; }
    .results-actions { display: flex; gap: 12px; }
    .results-actions button {
      flex: 1; padding: 14px; border-radius: 10px; font-size: 14px; font-weight: 600;
      cursor: pointer; transition: all 0.2s; font-family: inherit; border: none;
    }
    .btn-secondary { background: #f1f5f9; color: #1e293b; }
    .btn-secondary:hover { background: #e2e8f0; }
    .btn-primary { background: #1a1a1a; color: white; }
    .btn-primary:hover { background: #000; }

    .feedback-toast {
      position: fixed; bottom: 32px; left: 50%; transform: translateX(-50%) translateY(100px);
      padding: 14px 28px; border-radius: 12px; font-size: 15px; font-weight: 600;
      z-index: 200; transition: transform 0.3s ease; pointer-events: none;
      box-shadow: 0 8px 32px rgba(0,0,0,0.15);
    }
    .feedback-toast.show { transform: translateX(-50%) translateY(0); }
    .feedback-toast.success { background: #16a34a; color: white; }
    .feedback-toast.error { background: #dc2626; color: white; }

    @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes shake { 0%, 100% { transform: translateX(0); } 25% { transform: translateX(-6px); } 75% { transform: translateX(6px); } }
    .shake { animation: shake 0.3s ease; }

     
    .selection-modal-overlay {
      display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5);
      backdrop-filter: blur(4px); z-index: 500; align-items: center; justify-content: center;
    }
    .selection-modal-overlay.active { display: flex; }
    .selection-modal {
      background: white; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.2);
      width: 90%; max-width: 640px; max-height: 80vh; display: flex; flex-direction: column;
      animation: fadeIn 0.25s ease;
    }
    .modal-header {
      display: flex; align-items: center; justify-content: space-between;
      padding: 20px 24px; border-bottom: 1px solid #e2e8f0;
    }
    .modal-header h3 { font-size: 16px; font-weight: 700; color: #1e293b; }
    .modal-close {
      background: #f1f5f9; border: none; width: 32px; height: 32px; border-radius: 8px;
      cursor: pointer; display: flex; align-items: center; justify-content: center;
      color: #64748b; transition: all 0.2s;
    }
    .modal-close:hover { background: #e2e8f0; color: #1e293b; }
    .modal-body { flex: 1; overflow-y: auto; padding: 20px 24px; }
    .modal-footer {
      padding: 16px 24px; border-top: 1px solid #e2e8f0;
      display: flex; align-items: center; justify-content: space-between;
    }
    .modal-count { font-size: 13px; color: #64748b; font-weight: 500; }
    .modal-actions { display: flex; gap: 8px; }
    .modal-actions button {
      padding: 8px 20px; border-radius: 8px; font-size: 13px; font-weight: 600;
      cursor: pointer; transition: all 0.2s; font-family: inherit; border: none;
    }
    .modal-btn-secondary { background: #f1f5f9; color: #1e293b; }
    .modal-btn-secondary:hover { background: #e2e8f0; }
    .modal-btn-primary { background: #1a1a1a; color: white; }
    .modal-btn-primary:hover { background: #000; }

    .cat-group { margin-bottom: 20px; }
    .cat-group-header {
      display: flex; align-items: center; gap: 10px; margin-bottom: 8px;
      cursor: pointer; user-select: none;
    }
    .cat-checkbox {
      width: 18px; height: 18px; border-radius: 4px; border: 2px solid #cbd5e1;
      appearance: none; -webkit-appearance: none; cursor: pointer; position: relative; flex-shrink: 0;
    }
    .cat-checkbox:checked { background: #1a1a1a; border-color: #1a1a1a; }
    .cat-checkbox:checked::after { content: '✓'; color: white; position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; }
    .cat-label { font-size: 14px; font-weight: 600; color: #1e293b; }
    .cat-count { font-size: 11px; color: #94a3b8; font-weight: 500; }

    .comp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 8px; padding-left: 28px; }
    .comp-chip {
      display: flex; align-items: center; gap: 6px; padding: 6px 10px;
      border: 1.5px solid #e2e8f0; border-radius: 8px; cursor: pointer;
      font-size: 12px; color: #475569; transition: all 0.15s; background: white;
    }
    .comp-chip:hover { border-color: #94a3b8; background: #f8fafc; }
    .comp-chip.selected { border-color: #1a1a1a; background: #f0f0f0; color: #1a1a1a; font-weight: 600; }
    .comp-chip img { width: 24px; height: 24px; object-fit: contain; flex-shrink: 0; }

    .selection-summary {
      display: flex; align-items: center; gap: 6px; font-size: 12px; color: #64748b;
      margin-top: 4px;
    }
    .selection-summary .material-symbols-rounded { font-size: 14px; }

    @media (max-width: 768px) {
      .edulab-header { padding: 0 12px; height: 52px; flex-wrap: nowrap; }
      .edulab-main { padding: 20px 16px; }
      .setup-card, .quiz-card, .results-card { padding: 24px; }
      .option-cards, .mode-cards, .choices-container, .matching-container, .results-stats { grid-template-columns: 1fr; }
      .direction-toggle { flex-direction: column; }
      .back-btn span:last-child { display: none; }
      .back-btn { padding: 6px 10px; font-size: 12px; }
      .header-right { gap: 8px; }
      .score-display { padding: 6px 10px; gap: 8px; }
      .score-item .score-value { font-size: 13px; }
      .score-item .material-symbols-rounded { font-size: 16px; }
      .user-btn span { display: none; }
      .user-btn { padding: 6px 8px; }
      .header-title { gap: 8px; }
      .header-title .beta-badge { display: none; }
      .header-left { gap: 12px; }
    }

    @media (max-width: 480px) {
      .edulab-header { height: 48px; padding: 0 8px; }
      .header-title h1 { font-size: 15px; }
      .header-title img { display: none; }
      .score-display { padding: 4px 8px; }
      .score-item .score-label { display: none; }
      .score-sep { height: 16px; }
      .setup-card, .quiz-card, .results-card { padding: 16px; }
      .setup-card h2 { font-size: 20px; }
    }
  </style>
</head>
<body>

<header class="edulab-header">
  <div class="header-left">
    <a class="back-btn" href="javascript:void(0)" onclick="history.back(); return false;">
      <span class="material-symbols-rounded" style="font-size:16px">arrow_back</span>
      EduLAB
    </a>
    <div class="header-title">
      <img src="../../logo.png" alt="PRELAB">
      <h1>Poznávačka</h1>
      <span class="beta-badge">Beta</span>
    </div>
  </div>
  <div class="header-right">
    <div class="score-display">
      <div class="score-item">
        <span class="material-symbols-rounded" style="color:#f59e0b">stars</span>
        <div>
          <div class="score-value" id="totalScore">0</div>
          <div class="score-label">kolo</div>
        </div>
      </div>
      <div class="score-sep"></div>
      <div class="score-item">
        <span class="material-symbols-rounded" style="color:#a78bfa">emoji_events</span>
        <div>
          <div class="score-value" id="leagueScore"><?= $leagueTotal ?></div>
          <div class="score-label">liga</div>
        </div>
      </div>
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
  <div class="setup-screen" id="setupScreen">
    <div class="setup-card">
      <h2>
        <span class="material-symbols-rounded" style="color:#f59e0b">science</span>
        Poznávačka chemického nádobí
      </h2>
      <p class="subtitle">Procvič si rozpoznávání laboratorních pomůcek a získej ligové body (max 15 za kolo).</p>

      <div class="option-group">
        <h3>Typ zobrazení</h3>
        <div class="option-cards">
          <div class="option-card selected" data-type="schemas" onclick="selectType(this)">
            <span class="material-symbols-rounded card-icon">draw</span>
            <div class="card-title">Schémata</div>
            <div class="card-desc">SVG ilustrace pomůcek</div>
          </div>
          <div class="option-card" data-type="images" onclick="selectType(this)">
            <span class="material-symbols-rounded card-icon">photo_camera</span>
            <div class="card-title">Fotografie</div>
            <div class="card-desc">Reálné WebP fotografie</div>
          </div>
          <div class="option-card" data-type="both" onclick="selectType(this)">
            <span class="material-symbols-rounded card-icon">collections</span>
            <div class="card-title">Mix</div>
            <div class="card-desc">Náhodně SVG i WebP</div>
          </div>
        </div>
      </div>

      <div class="option-group">
        <h3>Herní mód</h3>
        <div class="mode-cards">
          <div class="mode-card selected" data-mode="easy" onclick="selectMode(this)">
            <span class="material-symbols-rounded mode-icon">touch_app</span>
            <div class="mode-title">Výběr ze tří</div>
            <div class="mode-desc">Uvidíš pomůcku a vybereš správný název ze tří možností.</div>
            <span class="mode-difficulty easy">Lehké</span>
          </div>
          <div class="mode-card" data-mode="matching" onclick="selectMode(this)">
            <span class="material-symbols-rounded mode-icon">hub</span>
            <div class="mode-title">Spojovačka</div>
            <div class="mode-desc">Spoj 5 pomůcek s jejich správnými názvy (5 navíc).</div>
            <span class="mode-difficulty medium">Střední</span>
          </div>
          <div class="mode-card" data-mode="pro" onclick="selectMode(this)">
            <span class="material-symbols-rounded mode-icon">keyboard</span>
            <div class="mode-title">Profi mód</div>
            <div class="mode-desc">Napiš přesný název laboratorní pomůcky.</div>
            <span class="mode-difficulty hard">Těžké</span>
          </div>
        </div>
      </div>

      <div class="option-group">
        <h3>Směr poznávačky</h3>
        <div class="direction-toggle">
          <div class="dir-btn selected" data-dir="img2name" onclick="selectDir(this)">
            <span class="material-symbols-rounded dir-icon">image</span>
            <div class="dir-title">Obrázek → Název</div>
            <div class="dir-desc">Z obrázku poznej název</div>
          </div>
          <div class="dir-btn" data-dir="name2img" onclick="selectDir(this)">
            <span class="material-symbols-rounded dir-icon">text_fields</span>
            <div class="dir-title">Název → Obrázek</div>
            <div class="dir-desc">Z názvu najdi grafiku</div>
          </div>
        </div>
      </div>

      <div class="option-group">
        <h3>Výběr komponent</h3>
        <div class="option-cards">
          <div class="option-card selected" data-selection="all" onclick="selectSelection(this)">
            <span class="material-symbols-rounded card-icon">select_all</span>
            <div class="card-title">Vše</div>
            <div class="card-desc">Všechny pomůcky</div>
          </div>
          <div class="option-card" data-selection="categories" onclick="selectSelection(this)">
            <span class="material-symbols-rounded card-icon">category</span>
            <div class="card-title">Kategorie</div>
            <div class="card-desc">Vyber skupiny</div>
          </div>
          <div class="option-card" data-selection="custom" onclick="selectSelection(this)">
            <span class="material-symbols-rounded card-icon">checklist</span>
            <div class="card-title">Vlastní výběr</div>
            <div class="card-desc">Konkrétní kusy</div>
          </div>
        </div>
        <div class="selection-summary" id="selectionSummary" style="display:none">
          <span class="material-symbols-rounded">info</span>
          <span id="selectionSummaryText"></span>
        </div>
      </div>

      <button class="start-btn" onclick="startGame()">
        <span class="material-symbols-rounded">play_arrow</span>
        Začít poznávačku
      </button>
    </div>
  </div>

  <div class="game-screen" id="gameScreen">
    <div class="game-header-bar">
      <div class="game-counter" id="gameCounter">1 / 10</div>
      <div class="game-progress"><div class="game-progress-fill" id="gameProgress" style="width:10%"></div></div>
      <div class="game-streak" id="gameStreak">
        <span class="material-symbols-rounded" style="font-size:16px">local_fire_department</span>
        <span id="streakValue">0</span>
      </div>
    </div>
    <div class="quiz-card" id="quizCard"></div>
  </div>

  <div class="results-screen" id="resultsScreen">
    <div class="results-card">
      <div class="results-icon" id="resultsIcon">🏆</div>
      <h2 id="resultsTitle">Skvělá práce!</h2>
      <p class="results-subtitle" id="resultsSubtitle">Dokončil jsi poznávačku</p>
      <div class="results-stats">
        <div class="stat-box"><div class="stat-value" id="statCorrect">0</div><div class="stat-label">Správně</div></div>
        <div class="stat-box"><div class="stat-value" id="statTotal">0</div><div class="stat-label">Celkem</div></div>
        <div class="stat-box"><div class="stat-value" id="statPoints">0</div><div class="stat-label">Ligové body</div></div>
      </div>
      <div class="league-notice" id="leagueNotice" style="display:none">
        <span class="material-symbols-rounded">emoji_events</span>
        <span id="leagueNoticeText"></span>
      </div>
      <div class="results-actions">
        <button class="btn-secondary" onclick="backToSetup()">
          <span class="material-symbols-rounded" style="font-size:16px;vertical-align:middle">settings</span>
          Nastavení
        </button>
        <button class="btn-primary" onclick="startGame()">
          <span class="material-symbols-rounded" style="font-size:16px;vertical-align:middle">replay</span>
          Hrát znovu
        </button>
      </div>
    </div>
  </div>
</div>

<div class="feedback-toast" id="feedbackToast"></div>

 
<div class="selection-modal-overlay" id="selectionModal">
  <div class="selection-modal">
    <div class="modal-header">
      <h3 id="modalTitle">Vybrat kategorie</h3>
      <button class="modal-close" onclick="closeSelectionModal()">
        <span class="material-symbols-rounded" style="font-size:18px">close</span>
      </button>
    </div>
    <div class="modal-body" id="modalBody"></div>
    <div class="modal-footer">
      <div class="modal-count" id="modalCount">0 vybráno</div>
      <div class="modal-actions">
        <button class="modal-btn-secondary" onclick="closeSelectionModal()">Zrušit</button>
        <button class="modal-btn-primary" onclick="confirmSelection()">Potvrdit</button>
      </div>
    </div>
  </div>
</div>

<script>
const ALL_COMPONENTS = <?= $componentsJson ?>;
let LEAGUE_TOTAL = <?= $leagueTotal ?>;
const TOTAL_QUESTIONS = 10;
const MATCH_COUNT = 5;
const MATCH_EXTRA = 5;
const MAX_ROUND_POINTS = 15;

const COMPONENTS_WITH_WEBPS = ALL_COMPONENTS.filter(c => c.webps && c.webps.length > 0);

 
const CATEGORY_LABELS = {
  assembly: 'Sestavy a nádoby',
  connections: 'Spojovací prvky',
  tools: 'Nástroje',
  measurement: 'Měřidla',
  containers: 'Nádoby',
  devices: 'Přístroje',
  other: 'Ostatní'
};

 
let selectionMode = 'all';  
let selectedCategories = new Set();
let selectedComponents = new Set();
let tempCategories = new Set();
let tempComponents = new Set();

let gameState = {
  type: 'schemas', mode: 'easy', direction: 'img2name',
  currentIndex: 0, questions: [], score: 0, streak: 0, correct: 0, answered: false
};

function selectType(el) {
  document.querySelectorAll('.option-card').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected'); gameState.type = el.dataset.type;
}
function selectMode(el) {
  document.querySelectorAll('.mode-card').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected'); gameState.mode = el.dataset.mode;
}
function selectDir(el) {
  document.querySelectorAll('.dir-btn').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected'); gameState.direction = el.dataset.dir;
}

 
function toggleUserMenu() {
  document.getElementById('userDropdown').classList.toggle('active');
}
document.addEventListener('click', e => {
  if (!e.target.closest('.user-menu')) document.getElementById('userDropdown').classList.remove('active');
});

 
function selectSelection(el) {
  document.querySelectorAll('[data-selection]').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected');
  selectionMode = el.dataset.selection;
  if (selectionMode === 'categories') {
    openSelectionModal('categories');
  } else if (selectionMode === 'custom') {
    openSelectionModal('custom');
  } else {
    selectedCategories.clear();
    selectedComponents.clear();
    updateSelectionSummary();
  }
}

function openSelectionModal(mode) {
  const modal = document.getElementById('selectionModal');
  const body = document.getElementById('modalBody');
  const title = document.getElementById('modalTitle');

  if (mode === 'categories') {
    title.textContent = 'Vybrat kategorie';
    tempCategories = new Set(selectedCategories);

     
    const groups = {};
    ALL_COMPONENTS.forEach(c => {
      const t = c.type || 'other';
      if (!groups[t]) groups[t] = [];
      groups[t].push(c);
    });

    body.innerHTML = Object.entries(groups).map(([type, comps]) => `
      <div class="cat-group">
        <label class="cat-group-header">
          <input type="checkbox" class="cat-checkbox" data-cat="${type}"
            ${tempCategories.has(type) ? 'checked' : ''}
            onchange="toggleCategory('${type}', this.checked)">
          <span class="cat-label">${CATEGORY_LABELS[type] || type}</span>
          <span class="cat-count">(${comps.length})</span>
        </label>
      </div>
    `).join('');
  } else {
    title.textContent = 'Vybrat konkrétní pomůcky';
    tempComponents = new Set(selectedComponents);

    const groups = {};
    ALL_COMPONENTS.forEach(c => {
      const t = c.type || 'other';
      if (!groups[t]) groups[t] = [];
      groups[t].push(c);
    });

    body.innerHTML = Object.entries(groups).map(([type, comps]) => `
      <div class="cat-group">
        <label class="cat-group-header">
          <input type="checkbox" class="cat-checkbox" data-cat-all="${type}"
            ${comps.every(c => tempComponents.has(c.id)) ? 'checked' : ''}
            onchange="toggleAllInCategory('${type}', this.checked)">
          <span class="cat-label">${CATEGORY_LABELS[type] || type}</span>
          <span class="cat-count">(${comps.length})</span>
        </label>
        <div class="comp-grid">
          ${comps.map(c => `
            <div class="comp-chip ${tempComponents.has(c.id) ? 'selected' : ''}" data-id="${c.id}" onclick="toggleComp('${c.id}', this)">
              <img src="${c.svg}" alt="" onerror="this.style.display='none'">
              <span>${c.name}</span>
            </div>
          `).join('')}
        </div>
      </div>
    `).join('');
  }
  updateModalCount();
  modal.classList.add('active');
}

function toggleCategory(cat, checked) {
  if (checked) tempCategories.add(cat); else tempCategories.delete(cat);
  updateModalCount();
}

function toggleComp(id, el) {
  if (tempComponents.has(id)) { tempComponents.delete(id); el.classList.remove('selected'); }
  else { tempComponents.add(id); el.classList.add('selected'); }
   
  const comp = ALL_COMPONENTS.find(c => c.id === id);
  if (comp) {
    const catCheckbox = document.querySelector(`[data-cat-all="${comp.type}"]`);
    if (catCheckbox) {
      const catComps = ALL_COMPONENTS.filter(c => c.type === comp.type);
      catCheckbox.checked = catComps.every(c => tempComponents.has(c.id));
    }
  }
  updateModalCount();
}

function toggleAllInCategory(type, checked) {
  ALL_COMPONENTS.filter(c => c.type === type).forEach(c => {
    if (checked) tempComponents.add(c.id); else tempComponents.delete(c.id);
  });
  document.querySelectorAll(`.comp-chip`).forEach(el => {
    const comp = ALL_COMPONENTS.find(c => c.id === el.dataset.id);
    if (comp && comp.type === type) {
      el.classList.toggle('selected', checked);
    }
  });
  updateModalCount();
}

function updateModalCount() {
  const countEl = document.getElementById('modalCount');
  if (selectionMode === 'categories') {
    const n = tempCategories.size;
    const total = new Set(ALL_COMPONENTS.map(c => c.type || 'other')).size;
    countEl.textContent = `${n} z ${total} kategorií`;
  } else {
    countEl.textContent = `${tempComponents.size} z ${ALL_COMPONENTS.length} pomůcek`;
  }
}

function closeSelectionModal() {
  document.getElementById('selectionModal').classList.remove('active');
   
  if (selectionMode === 'categories' && selectedCategories.size === 0) {
    selectionMode = 'all';
    document.querySelectorAll('[data-selection]').forEach(c => c.classList.remove('selected'));
    document.querySelector('[data-selection="all"]').classList.add('selected');
  }
  if (selectionMode === 'custom' && selectedComponents.size === 0) {
    selectionMode = 'all';
    document.querySelectorAll('[data-selection]').forEach(c => c.classList.remove('selected'));
    document.querySelector('[data-selection="all"]').classList.add('selected');
  }
  updateSelectionSummary();
}

function confirmSelection() {
  if (selectionMode === 'categories') {
    selectedCategories = new Set(tempCategories);
    if (selectedCategories.size === 0) { selectionMode = 'all'; }
  } else {
    selectedComponents = new Set(tempComponents);
    if (selectedComponents.size === 0) { selectionMode = 'all'; }
  }
  document.getElementById('selectionModal').classList.remove('active');
   
  document.querySelectorAll('[data-selection]').forEach(c => c.classList.remove('selected'));
  document.querySelector(`[data-selection="${selectionMode}"]`).classList.add('selected');
  updateSelectionSummary();
}

function updateSelectionSummary() {
  const sumEl = document.getElementById('selectionSummary');
  const sumText = document.getElementById('selectionSummaryText');
  if (selectionMode === 'categories' && selectedCategories.size > 0) {
    const names = [...selectedCategories].map(c => CATEGORY_LABELS[c] || c).join(', ');
    const count = ALL_COMPONENTS.filter(c => selectedCategories.has(c.type || 'other')).length;
    sumText.textContent = `${names} (${count} pomůcek)`;
    sumEl.style.display = 'flex';
  } else if (selectionMode === 'custom' && selectedComponents.size > 0) {
    sumText.textContent = `${selectedComponents.size} pomůcek vybráno`;
    sumEl.style.display = 'flex';
  } else {
    sumEl.style.display = 'none';
  }
}

function getFilteredComponents() {
  if (selectionMode === 'categories' && selectedCategories.size > 0) {
    return ALL_COMPONENTS.filter(c => selectedCategories.has(c.type || 'other'));
  }
  if (selectionMode === 'custom' && selectedComponents.size > 0) {
    return ALL_COMPONENTS.filter(c => selectedComponents.has(c.id));
  }
  return ALL_COMPONENTS;
}

function shuffle(arr) {
  const a = [...arr];
  for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; }
  return a;
}

function showToast(text, type) {
  const t = document.getElementById('feedbackToast');
  t.textContent = text; t.className = 'feedback-toast ' + type + ' show';
  setTimeout(() => t.classList.remove('show'), 1500);
}

function normalizeAnswer(str) {
  return str.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9\s]/g, '').trim();
}

function getImgHtml(comp) {
  const type = gameState.type;
  let useWebp = false;
  if (type === 'images') useWebp = comp.webps && comp.webps.length > 0;
  else if (type === 'both') useWebp = comp.webps && comp.webps.length > 0 && Math.random() > 0.5;

  if (useWebp) {
    const webp = comp.webps[0];
    return `<img src="${webp}" alt="${comp.name}" style="border-radius:8px;image-orientation:from-image" onerror="this.src='${comp.svg}'" />`;
  }
  return `<img src="${comp.svg}" alt="${comp.name}" onerror="this.parentElement.innerHTML='<span style=\\'color:#94a3b8\\'>Nenalezeno</span>'" />`;
}

function getPool() {
  const filtered = getFilteredComponents();
  const filteredWithWebps = filtered.filter(c => c.webps && c.webps.length > 0);
  if (gameState.type === 'images') return filteredWithWebps.length >= 20 ? filteredWithWebps : filtered;
  return filtered;
}

function awardPoints(raw) {
  if (gameState.score >= MAX_ROUND_POINTS) return 0;
  const actual = Math.min(raw, MAX_ROUND_POINTS - gameState.score);
  gameState.score += actual; return actual;
}

function startGame() {
  gameState.currentIndex = 0; gameState.score = 0; gameState.streak = 0;
  gameState.correct = 0; gameState.wrong = 0; gameState.penaltySent = 0;
  gameState.roundDelta = 0; gameState.answered = false;
  const pool = shuffle(getPool());

   
  const minNeeded = gameState.mode === 'matching' ? (MATCH_COUNT + MATCH_EXTRA) * 2 : TOTAL_QUESTIONS;
  if (pool.length < minNeeded) {
    showToast(`Málo pomůcek (${pool.length}), potřeba min. ${minNeeded}. Přidej více nebo zvol "Vše".`, 'error');
    return;
  }

  if (gameState.mode === 'matching') {
    gameState.questions = [];
    for (let r = 0; r < 2; r++) {
      const s = r * (MATCH_COUNT + MATCH_EXTRA);
      gameState.questions.push({ targets: pool.slice(s, s + MATCH_COUNT), extras: pool.slice(s + MATCH_COUNT, s + MATCH_COUNT + MATCH_EXTRA) });
    }
  } else {
    gameState.questions = pool.slice(0, TOTAL_QUESTIONS);
  }
  document.getElementById('setupScreen').classList.add('hidden');
  document.getElementById('resultsScreen').classList.remove('active');
  document.getElementById('gameScreen').classList.add('active');
  renderQuestion();
}

function renderQuestion() {
  const card = document.getElementById('quizCard'); gameState.answered = false;
  if (gameState.mode === 'matching') renderMatching(card);
  else if (gameState.mode === 'easy') renderEasy(card);
  else renderPro(card);
  updateProgress();
}

function updateProgress() {
  let total, current;
  if (gameState.mode === 'matching') { total = gameState.questions.length; current = gameState.currentIndex + 1; }
  else { total = TOTAL_QUESTIONS; current = gameState.currentIndex + 1; }
  document.getElementById('gameCounter').textContent = `${current} / ${total}`;
  document.getElementById('gameProgress').style.width = `${(current / total) * 100}%`;
  document.getElementById('streakValue').textContent = gameState.streak;
  document.getElementById('totalScore').textContent = Math.min(gameState.score, MAX_ROUND_POINTS);
}

 
function renderEasy(card) {
  const comp = gameState.questions[gameState.currentIndex];
  const pool = getPool();
  const wrongs = [];
  while (wrongs.length < 2) {
    const r = pool[Math.floor(Math.random() * pool.length)];
    if (r.id !== comp.id && !wrongs.find(w => w.id === r.id)) wrongs.push(r);
  }
  const isReverse = gameState.direction === 'name2img';

  if (isReverse) {
    const options = shuffle([comp, ...wrongs]);
    card.innerHTML = `<div class="question-label">Který obrázek odpovídá tomuto názvu?</div>
      <div class="name-display">${comp.name}</div>
      <div class="choices-container">${options.map(o => `<button class="choice-btn choice-svg" data-id="${o.id}" onclick="checkEasy(this, '${comp.id}')">${getImgHtml(o)}</button>`).join('')}</div>`;
  } else {
    const options = shuffle([comp, ...wrongs]);
    card.innerHTML = `<div class="question-label">Jak se jmenuje tato pomůcka?</div>
      <div class="svg-display">${getImgHtml(comp)}</div>
      <div class="choices-container">${options.map(o => `<button class="choice-btn" data-id="${o.id}" onclick="checkEasy(this, '${comp.id}')">${o.name}</button>`).join('')}</div>`;
  }
}

function checkEasy(btn, correctId) {
  if (gameState.answered) return; gameState.answered = true;
  const isCorrect = btn.dataset.id === correctId;
  btn.parentElement.querySelectorAll('.choice-btn').forEach(b => {
    if (b.dataset.id === correctId) b.classList.add('correct'); else b.classList.add('wrong');
  });
  if (isCorrect) {
    gameState.streak++; gameState.correct++;
    const pts = awardPoints(1 + (gameState.streak >= 3 ? 1 : 0));
    showToast(pts > 0 ? `+${pts}` : 'Správně!', 'success');
    if (pts > 0) addLeaguePoints(pts);
  } else {
    gameState.streak = 0; gameState.wrong++;
    if (gameState.penaltySent < 10) { gameState.penaltySent++; addLeaguePoints(-1); showToast('Špatně (−1 bod)', 'error'); }
    else showToast('Špatně', 'error');
    btn.classList.add('shake');
  }
  setTimeout(() => { gameState.currentIndex++; if (gameState.currentIndex >= TOTAL_QUESTIONS) showResults(); else renderQuestion(); }, 1200);
}

 
function renderPro(card) {
  const comp = gameState.questions[gameState.currentIndex];
  const isReverse = gameState.direction === 'name2img';
  const pool = getPool();

  if (isReverse) {
    const wrongs = [];
    while (wrongs.length < 3) { const r = pool[Math.floor(Math.random() * pool.length)]; if (r.id !== comp.id && !wrongs.find(w => w.id === r.id)) wrongs.push(r); }
    const options = shuffle([comp, ...wrongs]);
    card.innerHTML = `<div class="question-label">Vyber správný obrázek pro:</div>
      <div class="name-display">${comp.name}</div>
      <div class="choices-container" style="grid-template-columns: repeat(2, 1fr);">${options.map(o => `<button class="choice-btn choice-svg" data-id="${o.id}" onclick="checkPro4(this, '${comp.id}')">${getImgHtml(o)}</button>`).join('')}</div>`;
  } else {
    const hint = comp.name.charAt(0) + '...';
    card.innerHTML = `<div class="question-label">Napiš název této pomůcky</div>
      <div class="svg-display">${getImgHtml(comp)}</div>
      <div class="text-input-container">
        <input type="text" class="text-input" id="proInput" placeholder="Název pomůcky..." autocomplete="off" autofocus />
        <br><button class="submit-answer-btn" onclick="checkProText('${comp.id}')"><span class="material-symbols-rounded" style="font-size:16px;vertical-align:middle">check</span> Potvrdit</button>
        <div class="hint-text">Nápověda: začíná na „${hint}"</div>
      </div>`;
    setTimeout(() => { const inp = document.getElementById('proInput'); if (inp) { inp.focus(); inp.addEventListener('keydown', e => { if (e.key === 'Enter') checkProText(comp.id); }); } }, 100);
  }
}

function checkPro4(btn, correctId) {
  if (gameState.answered) return; gameState.answered = true;
  const isCorrect = btn.dataset.id === correctId;
  btn.parentElement.querySelectorAll('.choice-btn').forEach(b => { if (b.dataset.id === correctId) b.classList.add('correct'); else b.classList.add('wrong'); });
  if (isCorrect) {
    gameState.streak++; gameState.correct++;
    const pts = awardPoints(1 + (gameState.streak >= 2 ? 1 : 0));
    showToast(pts > 0 ? `+${pts}!` : 'Správně!', 'success');
    if (pts > 0) addLeaguePoints(pts);
  } else {
    gameState.streak = 0; gameState.wrong++;
    if (gameState.penaltySent < 10) { gameState.penaltySent++; addLeaguePoints(-1); showToast('Špatně (−1 bod)', 'error'); }
    else showToast('Špatně', 'error');
    btn.classList.add('shake');
  }
  setTimeout(() => { gameState.currentIndex++; if (gameState.currentIndex >= TOTAL_QUESTIONS) showResults(); else renderQuestion(); }, 1200);
}

function checkProText(compId) {
  if (gameState.answered) return; gameState.answered = true;
  const comp = ALL_COMPONENTS.find(c => c.id === compId);
  const inp = document.getElementById('proInput');
  const userAnswer = normalizeAnswer(inp.value), correctAnswer = normalizeAnswer(comp.name);
  
   
  function levenshtein(a, b) {
    const m = a.length, n = b.length;
    const dp = Array.from({length: m+1}, () => Array(n+1).fill(0));
    for (let i = 0; i <= m; i++) dp[i][0] = i;
    for (let j = 0; j <= n; j++) dp[0][j] = j;
    for (let i = 1; i <= m; i++)
      for (let j = 1; j <= n; j++)
        dp[i][j] = Math.min(dp[i-1][j]+1, dp[i][j-1]+1, dp[i-1][j-1] + (a[i-1]!==b[j-1] ? 1 : 0));
    return dp[m][n];
  }
  
  const dist = levenshtein(userAnswer, correctAnswer);
  const isCorrect = dist <= 3 && userAnswer.length >= Math.max(correctAnswer.length - 3, 3);

  if (isCorrect) {
    inp.classList.add('correct'); gameState.streak++; gameState.correct++;
    const pts = awardPoints(2 + (gameState.streak >= 3 ? 1 : 0));
    showToast(`${pts > 0 ? '+' + pts + ' ' : ''}Správně: ${comp.name}`, 'success');
    if (pts > 0) addLeaguePoints(pts);
  } else {
    inp.classList.add('wrong'); gameState.streak = 0; gameState.wrong++;
    if (gameState.penaltySent < 10) { gameState.penaltySent++; addLeaguePoints(-1); showToast(`Správná odpověď: ${comp.name} (−1 bod)`, 'error'); }
    else showToast(`Správná odpověď: ${comp.name}`, 'error');
  }
  setTimeout(() => { gameState.currentIndex++; if (gameState.currentIndex >= TOTAL_QUESTIONS) showResults(); else renderQuestion(); }, 2000);
}

 
let matchState = { selectedLeft: null, selectedRight: null, matched: new Set() };

function renderMatching(card) {
  const { targets, extras } = gameState.questions[gameState.currentIndex];
  matchState = { selectedLeft: null, selectedRight: null, matched: new Set() };
  const isReverse = gameState.direction === 'name2img';
  const allRight = shuffle([...targets, ...extras]);
  let leftHtml, rightHtml;

  if (isReverse) {
    leftHtml = targets.map(t => `<div class="match-item match-left" data-id="${t.id}" onclick="matchSelect('left', this)">${t.name}</div>`).join('');
    rightHtml = allRight.map(t => `<div class="match-item match-right" data-id="${t.id}" onclick="matchSelect('right', this)">${getImgHtml(t)}</div>`).join('');
  } else {
    leftHtml = targets.map(t => `<div class="match-item match-left" data-id="${t.id}" onclick="matchSelect('left', this)">${getImgHtml(t)}</div>`).join('');
    rightHtml = allRight.map(t => `<div class="match-item match-right" data-id="${t.id}" onclick="matchSelect('right', this)">${t.name}</div>`).join('');
  }

  card.innerHTML = `<div class="question-label">Spoj ${MATCH_COUNT} pomůcek s jejich názvy</div>
    <div class="matching-container">
      <div class="matching-column"><h4>${isReverse ? 'Názvy' : 'Pomůcky'}</h4>${leftHtml}</div>
      <div class="matching-column"><h4>${isReverse ? 'Pomůcky' : 'Názvy'} (${MATCH_EXTRA} navíc)</h4>${rightHtml}</div>
      <div class="match-status" id="matchStatus">Vyber vždy dvojici (vlevo + vpravo)</div>
    </div>`;
}

function matchSelect(side, el) {
  if (el.classList.contains('matched')) return;
  el.parentElement.querySelectorAll('.match-item:not(.matched)').forEach(m => m.classList.remove('selected'));
  el.classList.add('selected');
  if (side === 'left') matchState.selectedLeft = el; else matchState.selectedRight = el;

  if (matchState.selectedLeft && matchState.selectedRight) {
    const leftId = matchState.selectedLeft.dataset.id, rightId = matchState.selectedRight.dataset.id;
    if (leftId === rightId) {
      matchState.selectedLeft.classList.add('matched'); matchState.selectedLeft.classList.remove('selected');
      matchState.selectedRight.classList.add('matched'); matchState.selectedRight.classList.remove('selected');
      matchState.matched.add(leftId); gameState.correct++; gameState.streak++;
      const pts = awardPoints(1 + (gameState.streak >= 3 ? 1 : 0));
      showToast(pts > 0 ? `+${pts} ✓` : 'Správně! ✓', 'success');
      if (pts > 0) addLeaguePoints(pts);
      document.getElementById('matchStatus').textContent = `Spojeno: ${matchState.matched.size} / ${MATCH_COUNT}`;
      if (matchState.matched.size === MATCH_COUNT) {
        setTimeout(() => { gameState.currentIndex++; if (gameState.currentIndex >= gameState.questions.length) showResults(); else renderQuestion(); }, 800);
      }
    } else {
      matchState.selectedLeft.classList.add('wrong-match'); matchState.selectedRight.classList.add('wrong-match');
      gameState.streak = 0; gameState.wrong++;
      if (gameState.penaltySent < 10) { gameState.penaltySent++; addLeaguePoints(-1); showToast('Nesedí to (−1 bod)', 'error'); }
      else showToast('Nesedí to', 'error');
      setTimeout(() => {
        if (matchState.selectedLeft) matchState.selectedLeft.classList.remove('wrong-match', 'selected');
        if (matchState.selectedRight) matchState.selectedRight.classList.remove('wrong-match', 'selected');
        matchState.selectedLeft = null; matchState.selectedRight = null;
      }, 600); return;
    }
    matchState.selectedLeft = null; matchState.selectedRight = null; updateProgress();
  }
}

 
function showResults() {
  document.getElementById('gameScreen').classList.remove('active');
  document.getElementById('resultsScreen').classList.add('active');
  const totalQ = gameState.mode === 'matching' ? gameState.questions.length * MATCH_COUNT : TOTAL_QUESTIONS;
  const pct = Math.round((gameState.correct / totalQ) * 100);
  const rd = gameState.roundDelta;

  let icon, title, subtitle;
  if (pct >= 90) { icon = '🏆'; title = 'Vynikající!'; subtitle = 'Jsi expert na laboratorní sklo!'; }
  else if (pct >= 70) { icon = '🎉'; title = 'Velmi dobře!'; subtitle = 'Jen pár chyb, pokračuj dál!'; }
  else if (pct >= 50) { icon = '👍'; title = 'Dobrá práce!'; subtitle = 'Ještě je co zlepšovat.'; }
  else { icon = '💪'; title = 'Nevzdávej to!'; subtitle = 'Zkus to znovu a zlepši se.'; }

  document.getElementById('resultsIcon').textContent = icon;
  document.getElementById('resultsTitle').textContent = title;
  document.getElementById('resultsSubtitle').textContent = subtitle;
  document.getElementById('statCorrect').textContent = gameState.correct;
  document.getElementById('statTotal').textContent = totalQ;
  const pointsLabel = rd >= 0 ? '+' + rd : '' + rd;
  document.getElementById('statPoints').textContent = pointsLabel;

  const notice = document.getElementById('leagueNotice'), noticeText = document.getElementById('leagueNoticeText');
  notice.style.display = 'flex';
  if (rd >= 0) {
    noticeText.textContent = `+${rd} bodů přičteno do ligového skóre (celkem ${LEAGUE_TOTAL})`;
  } else {
    noticeText.textContent = `${rd} bodů z ligového skóre (celkem ${LEAGUE_TOTAL})`;
  }
}

function addLeaguePoints(delta) {
  gameState.roundDelta += delta;
  LEAGUE_TOTAL += delta;
  document.getElementById('leagueScore').textContent = LEAGUE_TOTAL;
  document.getElementById('totalScore').textContent = (gameState.roundDelta >= 0 ? '+' : '') + gameState.roundDelta;
   
  fetch('./edulab_save_score.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ game: 'poznavacka', mode: gameState.mode, score: delta })
  }).catch(e => console.error('Score save error:', e));
}

function backToSetup() {
  document.getElementById('gameScreen').classList.remove('active');
  document.getElementById('resultsScreen').classList.remove('active');
  document.getElementById('setupScreen').classList.remove('hidden');
}
</script>
</body>
</html>
