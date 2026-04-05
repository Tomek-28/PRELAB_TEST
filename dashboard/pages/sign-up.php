<?php
require_once __DIR__ . '/../includes/auth.php';

$registerError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $registerError = 'Neplatný požadavek. Obnovte stránku a zkuste to znovu.';
        logActivity('register_failed_csrf', 'CSRF token validation failed');
    }
    elseif (!checkRateLimit('register')) {
        $registerError = 'Příliš mnoho pokusů o registraci. Zkuste to za 15 minut.';
        logActivity('register_failed_rate_limit', 'Too many registration attempts');
    }
    else {
      require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
        
        $name = trim(htmlspecialchars($_POST['name'], ENT_QUOTES, 'UTF-8'));
        $email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
        $password = $_POST['password'];
        $registration_code = isset($_POST['registration_code']) ? trim($_POST['registration_code']) : '';
        $newsletter = isset($_POST['newsletter']) ? 1 : 0;
        
        if (!$email) {
            $registerError = 'Neplatný formát e-mailu.';
        } elseif (strlen($password) < 8) {
            $registerError = 'Heslo musí mít alespoň 8 znaků.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                
                if ($stmt->fetch()) {
                    $registerError = 'Tento e-mail je již registrován.';
                } else {
                    $role = 'student';
                    $codeId = null;
                    $codeValid = true;

                    if (!empty($registration_code)) {
                        $codeStmt = $pdo->prepare("
                            SELECT id, role_granted, max_uses, current_uses, expires_at 
                            FROM registration_codes 
                            WHERE code = ?
                        ");
                        $codeStmt->execute([$registration_code]);
                        $codeData = $codeStmt->fetch();
                        
                        if ($codeData) {
                            if ($codeData['current_uses'] >= $codeData['max_uses']) {
                                $registerError = 'Tento registrační kód již byl plně vyčerpán.';
                                $codeValid = false;
                            } 
                            elseif ($codeData['expires_at'] !== null && new DateTime() > new DateTime($codeData['expires_at'])) {
                                $registerError = 'Platnost tohoto registračního kódu již vypršela.';
                                $codeValid = false;
                            } 
                            else {
                                $role = $codeData['role_granted'];
                                $codeId = $codeData['id'];
                            }
                        } else {
                            $registerError = 'Neplatný registrační kód.';
                            $codeValid = false;
                        }
                    }

                    if ($codeValid) {
                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                        $pdo->beginTransaction();

                        $insertStmt = $pdo->prepare("
                            INSERT INTO users (name, email, password_hash, role, wants_newsletter, used_registration_code_id, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $insertStmt->execute([$name, $email, $hashedPassword, $role, $newsletter, $codeId]);
                        $userId = $pdo->lastInsertId();

                        if ($codeId) {
                            $updateCodeStmt = $pdo->prepare("UPDATE registration_codes SET current_uses = current_uses + 1 WHERE id = ?");
                            $updateCodeStmt->execute([$codeId]);
                        }

                        $pdo->commit();
                        
                        $_SESSION['user_id'] = $userId;
                        $_SESSION['user_name'] = $name;
                        $_SESSION['user_email'] = $email;
                        $_SESSION['user_role'] = $role;
                        
                        header('Location: ./dashboard.php');
                        exit;
                    }
                }
            } catch (\PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Registration error: " . $e->getMessage());
                $registerError = 'Chyba při registraci. Zkuste to prosím později.';
            }
        }
    }
}


$color1 = '#6366f1';
$color2 = '#8b5cf6';

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <link rel="icon" type="image/png" href="../../logo.png">
  <title>Registrace – PRELAB</title>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
  <link rel="stylesheet" href="../../css/lite-mode.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
      min-height: 100vh;
      display: flex;
      background: #0f172a;
      overflow: hidden;
      position: relative;
    }

     
    .bg-gradient {
      position: fixed; inset: 0; z-index: 0;
      background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 40%, #312e81 70%, #1e1b4b 100%);
    }
    .bg-orb {
      position: absolute; border-radius: 50%; filter: blur(80px); opacity: 0.3;
      animation: orbFloat 20s ease-in-out infinite;
    }
    .bg-orb:nth-child(1) { width: 600px; height: 600px; background: #6366f1; top: -200px; left: -100px; animation-delay: 0s; }
    .bg-orb:nth-child(2) { width: 500px; height: 500px; background: #8b5cf6; bottom: -150px; right: -100px; animation-delay: -7s; }
    .bg-orb:nth-child(3) { width: 400px; height: 400px; background: #7c3aed; top: 50%; left: 50%; transform: translate(-50%, -50%); animation-delay: -14s; }

    @keyframes orbFloat {
      0%, 100% { transform: translate(0, 0) scale(1); }
      25% { transform: translate(30px, -40px) scale(1.05); }
      50% { transform: translate(-20px, 20px) scale(0.95); }
      75% { transform: translate(40px, 30px) scale(1.03); }
    }

     
    .bg-grid {
      position: fixed; inset: 0; z-index: 1;
      background-image:
        linear-gradient(rgba(99, 102, 241, 0.03) 1px, transparent 1px),
        linear-gradient(90deg, rgba(99, 102, 241, 0.03) 1px, transparent 1px);
      background-size: 60px 60px;
    }

     
    .particle {
      position: fixed; width: 2px; height: 2px; background: rgba(255,255,255,0.4);
      border-radius: 50%; z-index: 1;
      animation: twinkle 3s ease-in-out infinite;
    }

    @keyframes twinkle {
      0%, 100% { opacity: 0.2; transform: scale(1); }
      50% { opacity: 1; transform: scale(1.5); }
    }

     
    .page-wrapper {
      display: flex; flex-direction: row-reverse; width: 100%; min-height: 100vh; position: relative; z-index: 2;
    }

     
    .brand-panel {
      flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center;
      padding: 48px; position: relative; overflow: hidden;
    }
    .brand-content {
      text-align: center; animation: slideUp 0.8s ease-out;
    }
    .brand-logo {
      width: 80px; height: 80px; margin-bottom: 24px;
      filter: drop-shadow(0 0 30px rgba(99, 102, 241, 0.4));
      animation: logoFloat 6s ease-in-out infinite;
    }
    @keyframes logoFloat {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-12px); }
    }
    .brand-title {
      font-size: 42px; font-weight: 900; color: white; letter-spacing: -1px; margin-bottom: 12px;
      background: linear-gradient(135deg, #e0e7ff, #c7d2fe, #a5b4fc);
      -webkit-background-clip: text; -webkit-text-fill-color: transparent;
    }
    .brand-subtitle {
      font-size: 16px; color: rgba(255,255,255,0.6); line-height: 1.7; max-width: 360px;
    }
    .brand-features {
      display: flex; flex-direction: column; gap: 12px; margin-top: 40px;
      animation: slideUp 0.8s ease-out 0.2s both;
    }
    .brand-feature {
      display: flex; align-items: center; gap: 12px; padding: 10px 16px;
      background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.08);
      border-radius: 12px; backdrop-filter: blur(10px);
      transition: all 0.3s;
    }
    .brand-feature:hover { background: rgba(255,255,255,0.1); transform: translateX(4px); }
    .brand-feature .material-symbols-rounded { color: #a5b4fc; font-size: 20px; }
    .brand-feature span { color: rgba(255,255,255,0.8); font-size: 13px; font-weight: 500; }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }

     
    .form-panel {
      width: 480px; display: flex; align-items: center; justify-content: center;
      padding: 40px 48px; position: relative;
    }

    .form-card {
      width: 100%; max-width: 400px;
      background: rgba(255,255,255,0.95); backdrop-filter: blur(20px);
      border-radius: 22px; padding: 30px 32px;
      box-shadow: 0 25px 60px rgba(0,0,0,0.3), 0 0 0 1px rgba(255,255,255,0.1);
      animation: cardSlide 0.6s ease-out 0.1s both;
    }

    @keyframes cardSlide {
      from { opacity: 0; transform: translateY(20px) scale(0.98); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .form-card h1 {
      font-size: 22px; font-weight: 800; color: #1e293b; margin-bottom: 4px;
      letter-spacing: -0.5px;
    }
    .form-card .form-subtitle {
      font-size: 13px; color: #64748b; margin-bottom: 18px;
    }

    .form-group { margin-bottom: 14px; position: relative; }
    .form-group label {
      display: block; font-size: 12px; font-weight: 600; color: #475569;
      margin-bottom: 5px; letter-spacing: 0.3px;
    }
    .input-wrapper {
      position: relative; display: flex; align-items: center;
    }
    .input-wrapper .material-symbols-rounded {
      position: absolute; left: 14px; color: #94a3b8; font-size: 20px;
      transition: color 0.25s;
    }
    .form-input {
      width: 100%; padding: 12px 16px 12px 44px;
      border: 2px solid #e2e8f0; border-radius: 12px;
      font-size: 14px; font-family: inherit; color: #1e293b;
      background: white; outline: none;
      transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .form-input:focus {
      border-color: #6366f1;
      box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
    }
    .form-input:focus + .material-symbols-rounded,
    .input-wrapper:focus-within .material-symbols-rounded {
      color: #6366f1;
    }

    .form-input.small { padding: 10px 16px 10px 44px; font-size: 13px; }

    .checkbox-row {
      display: flex; align-items: flex-start; gap: 8px; margin-bottom: 8px;
    }
    .checkbox-row input[type="checkbox"] {
      width: 16px; height: 16px; margin-top: 2px; accent-color: #6366f1; cursor: pointer; flex-shrink: 0;
    }
    .checkbox-row label {
      font-size: 12px; color: #64748b; cursor: pointer; line-height: 1.4;
    }
    .checkbox-row label a {
      color: #6366f1; text-decoration: none; font-weight: 600;
    }
    .checkbox-row label a:hover { text-decoration: underline; }

    .btn-register {
      width: 100%; padding: 14px; border: none; border-radius: 12px;
      background: linear-gradient(135deg, #6366f1, #8b5cf6);
      color: white; font-size: 15px; font-weight: 700; font-family: inherit;
      cursor: pointer; position: relative; overflow: hidden;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      box-shadow: 0 4px 16px rgba(99, 102, 241, 0.3);
      margin-top: 8px;
    }
    .btn-register:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(99, 102, 241, 0.4);
    }
    .btn-register:active { transform: translateY(0); }
    .btn-register::after {
      content: ''; position: absolute; inset: 0;
      background: linear-gradient(135deg, rgba(255,255,255,0.2), transparent);
      opacity: 0; transition: opacity 0.3s;
    }
    .btn-register:hover::after { opacity: 1; }

    .form-footer {
      text-align: center; margin-top: 20px; padding-top: 18px;
      border-top: 1px solid #f1f5f9;
    }
    .form-footer span { font-size: 13px; color: #94a3b8; }
    .form-footer a {
      color: #6366f1; font-weight: 600; text-decoration: none;
      transition: color 0.2s;
    }
    .form-footer a:hover { color: #4f46e5; }

    .alert {
      padding: 12px 16px; border-radius: 10px; font-size: 13px; font-weight: 500;
      margin-bottom: 16px; display: flex; align-items: center; gap: 8px;
      animation: shakeIn 0.4s ease;
    }
    .alert-danger {
      background: #fef2f2; color: #dc2626; border: 1px solid #fecaca;
    }

    @keyframes shakeIn {
      0% { transform: translateX(-10px); opacity: 0; }
      50% { transform: translateX(5px); }
      100% { transform: translateX(0); opacity: 1; }
    }

     
    @media (max-width: 960px) {
      .brand-panel { display: none; }
      .form-panel { width: 100%; }
    }
    @media (max-width: 480px) {
      .form-panel { padding: 32px 24px; }
      .form-card { padding: 28px 24px; border-radius: 20px; }
    }
  </style>
</head>

<body>
  <div class="bg-gradient">
    <div class="bg-orb"></div>
    <div class="bg-orb"></div>
    <div class="bg-orb"></div>
  </div>
  <div class="bg-grid"></div>

   
  <script>
    for (let i = 0; i < 30; i++) {
      const p = document.createElement('div');
      p.className = 'particle';
      p.style.left = Math.random() * 100 + '%';
      p.style.top = Math.random() * 100 + '%';
      p.style.animationDelay = Math.random() * 3 + 's';
      p.style.animationDuration = (2 + Math.random() * 4) + 's';
      document.body.appendChild(p);
    }
  </script>

  <div class="page-wrapper">
    <div class="brand-panel">
      <div class="brand-content">
        <img src="../../logo.png" alt="PRELAB" class="brand-logo">
        <h2 class="brand-title">PRELAB</h2>
        <p class="brand-subtitle">Moderní virtuální laboratoř pro výuku chemie. Sestavuj aparatury, procvičuj názvosloví a soupeř s ostatními.</p>
      </div>
      <div class="brand-features">
        <div class="brand-feature">
          <span class="material-symbols-rounded">science</span>
          <span>Virtuální pracovní plocha s reálnými komponenty</span>
        </div>
        <div class="brand-feature">
          <span class="material-symbols-rounded">school</span>
          <span>EduLAB – vzdělávací minihry a kvízy</span>
        </div>
        <div class="brand-feature">
          <span class="material-symbols-rounded">emoji_events</span>
          <span>Ligový systém – soutěž se spolužáky</span>
        </div>
      </div>
    </div>

    <div class="form-panel">
      <div class="form-card">
        <h1>Vytvořit účet</h1>
        <p class="form-subtitle">Vyplňte údaje a začněte experimentovat.</p>

        <?php if ($registerError): ?>
        <div class="alert alert-danger">
          <span class="material-symbols-rounded" style="font-size:18px">error</span>
          <?php echo htmlspecialchars($registerError); ?>
        </div>
        <?php endif; ?>

        <form method="POST" id="registerForm">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

          <div class="form-group">
            <label>Registrační kód <span style="font-weight:400;color:#94a3b8">(nepovinné)</span></label>
            <div class="input-wrapper">
              <input type="text" name="registration_code" class="form-input small" placeholder="XXX-XXXX" maxlength="50" value="<?php echo isset($_POST['registration_code']) ? htmlspecialchars($_POST['registration_code']) : ''; ?>" />
              <span class="material-symbols-rounded">vpn_key</span>
            </div>
          </div>

          <div class="form-group">
            <label>Jméno a příjmení</label>
            <div class="input-wrapper">
              <input type="text" name="name" class="form-input" placeholder="Jan Novák" required maxlength="255" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" />
              <span class="material-symbols-rounded">person</span>
            </div>
          </div>

          <div class="form-group">
            <label>E-mail</label>
            <div class="input-wrapper">
              <input type="email" name="email" class="form-input" placeholder="vas@email.cz" required autocomplete="email" maxlength="255" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" />
              <span class="material-symbols-rounded">mail</span>
            </div>
          </div>

          <div class="form-group">
            <label>Heslo</label>
            <div class="input-wrapper">
              <input type="password" name="password" class="form-input" placeholder="Min. 8 znaků" required minlength="8" maxlength="255" autocomplete="new-password" />
              <span class="material-symbols-rounded">lock</span>
            </div>
          </div>

          <div style="margin: 14px 0 6px;">
            <div class="checkbox-row">
              <input type="checkbox" id="flexCheckTerms" required onclick="if(!this.checked){return}; if(!termsRead){this.checked=false; openTerms(event);}" />
              <label for="flexCheckTerms">Souhlasím s <a href="javascript:;" onclick="openTerms(event)">podmínkami používání</a></label>
            </div>
            <div class="checkbox-row">
              <input type="checkbox" id="flexCheckUpdates" name="newsletter" value="1" />
              <label for="flexCheckUpdates">Chci být informován/a o nových verzích</label>
            </div>
          </div>

          <button type="button" class="btn-register" onclick="handleRegister()">Zaregistrovat se</button>
        </form>

        <div class="form-footer">
          <span>Již máte účet? </span>
          <a href="sign-in.php">Přihlaste se</a>
        </div>
      </div>
    </div>
  </div>

<?php include __DIR__ . '/../includes/chemcaptcha.php'; ?>

<script>
function handleRegister() {
  const form = document.getElementById('registerForm');
  if (!form.checkValidity()) { form.reportValidity(); return; }
  openChemCaptcha(function() {
    const h = document.createElement('input');
    h.type = 'hidden'; h.name = 'register'; h.value = '1';
    form.appendChild(h);
    form.submit();
  });
}
</script>

 
<div id="termsOverlay" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(8px); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:white; border-radius:20px; padding:36px; max-width:560px; width:92%; box-shadow:0 25px 60px rgba(0,0,0,0.3); position:relative; animation: cardSlide 0.3s ease; max-height:80vh; display:flex; flex-direction:column;">
    <button onclick="closeTerms()" style="position:absolute; top:16px; right:16px; background:#f1f5f9; border:none; width:32px; height:32px; border-radius:10px; cursor:pointer; color:#64748b; display:flex; align-items:center; justify-content:center; font-size:18px; transition:all 0.2s; z-index:1;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='#f1f5f9'">&times;</button>
    <h2 style="font-size:20px; font-weight:800; color:#1e293b; margin-bottom:6px; letter-spacing:-0.3px;">Podmínky používání platformy PRELAB</h2>
    <p style="font-size:12px; color:#94a3b8; margin-bottom:16px;">Pro pokračování si prosím přečtěte podmínky a potvrďte souhlas.</p>
    <div id="termsContent" style="flex:1; overflow-y:auto; border:1px solid #e2e8f0; border-radius:12px; padding:20px; font-size:13px; color:#475569; line-height:1.8; margin-bottom:16px; max-height:45vh;" onscroll="checkTermsScroll()">
      <p><strong>Posledn&iacute; aktualizace:</strong> <?php echo date('j. n. Y'); ?></p>
      <h3 style="font-size:15px; color:#1e293b; margin-bottom:8px;">1. Obecn&eacute; informace</h3>
      <p>Platforma PRELAB (d&aacute;le jen &bdquo;aplikace&ldquo;) je webov&aacute; aplikace pro podporu v&yacute;uky laboratorn&iacute; techniky, kter&aacute; vznikla jako <strong>bakal&aacute;&rcaron;sk&aacute; pr&aacute;ce</strong> v r&aacute;mci <strong>Katedry chemie a didaktiky chemie (KCHDCH)</strong> ve spolupr&aacute;ci s <strong>Katedrou informa&ccaron;n&iacute;ch technologi&iacute; a technick&eacute; v&yacute;chovy (KITTV)</strong>. Aplikace je v sou&ccaron;asnosti ve f&aacute;zi <strong>beta testov&aacute;n&iacute;</strong> a m&uring;&zcaron;e obsahovat chyby nebo ne&uacute;pln&eacute; funkce.</p>
      <h3 style="font-size:15px; color:#1e293b; margin:16px 0 8px;">2. Beta testov&aacute;n&iacute;</h3>
      <p>Tato aplikace je poskytov&aacute;na <strong>ve zku&scaron;ebn&iacute; verzi (beta)</strong>. To znamen&aacute;, &zcaron;e:</p>
      <ul style="padding-left:18px;margin:6px 0;"><li>Funkce se mohou m&ecaron;nit bez p&rcaron;edchoz&iacute;ho upozorn&ecaron;n&iacute;.</li><li>Mohou se vyskytnout chyby, v&yacute;padky nebo ztr&aacute;ta dat.</li><li>Aplikace je ur&ccaron;ena prim&aacute;rn&ecaron; pro testovac&iacute; a vzd&ecaron;l&aacute;vac&iacute; &uacute;&ccaron;ely.</li></ul>
      <h3 style="font-size:15px; color:#1e293b; margin:16px 0 8px;">3. Bezpe&ccaron;nost hesel</h3>
      <p>Va&scaron;e heslo je ukl&aacute;d&aacute;no v <strong>hashovan&eacute; (za&scaron;ifrovan&eacute;) podob&ecaron;</strong> a nem&uring;&zcaron;e b&yacute;t p&rcaron;e&ccaron;teno ani administr&aacute;torem (&Scaron;t&ecaron;p&aacute;nem Tomkem) syst&eacute;mu. P&rcaron;esto <strong>d&uring;razn&ecaron; doporu&ccaron;ujeme</strong>:</p>
      <ul style="padding-left:18px;margin:6px 0;"><li><strong>Nepou&zcaron;&iacute;vejte stejn&eacute; heslo</strong>, kter&eacute; pou&zcaron;&iacute;v&aacute;te u jin&yacute;ch slu&zcaron;eb.</li><li>Zvolte si unik&aacute;tn&iacute; heslo ur&ccaron;en&eacute; v&yacute;hradn&ecaron; pro tuto platformu.</li><li>Heslo by m&ecaron;lo m&iacute;t alespo&ncaron; 8 znak&uring;.</li></ul>
      <h3 style="font-size:15px; color:#1e293b; margin:16px 0 8px;">4. Sb&ecaron;r dat a cookies</h3>
      <p>Za &uacute;&ccaron;elem zkvalit&ncaron;&ecaron;n&iacute; a vylep&scaron;en&iacute; aplikace <strong>sb&iacute;r&aacute;me a zpracov&aacute;v&aacute;me</strong> n&aacute;sleduj&iacute;c&iacute; &uacute;daje:</p>
      <ul style="padding-left:18px;margin:6px 0;"><li><strong>Cookies</strong> &ndash; pro zaji&scaron;t&ecaron;n&iacute; p&rcaron;ihl&aacute;&scaron;en&iacute; a spr&aacute;vn&eacute;ho fungov&aacute;n&iacute; relac&iacute;.</li><li><strong>Data o pou&zcaron;&iacute;v&aacute;n&iacute;</strong> &ndash; anonymizovan&eacute; statistiky.</li><li><strong>&Uacute;daje z registrace</strong> &ndash; jm&eacute;no, e-mail, role.</li><li><strong>Technick&eacute; informace</strong> &ndash; typ prohl&iacute;&zcaron;e&ccaron;e, rozli&scaron;en&iacute;, OS.</li></ul>
      <p>Data jsou vyu&zcaron;&iacute;v&aacute;na <strong>v&yacute;hradn&ecaron; pro &uacute;&ccaron;ely vylep&scaron;en&iacute; aplikace a v&yacute;zkumn&eacute; &uacute;&ccaron;ely</strong> v r&aacute;mci bakal&aacute;&rcaron;sk&eacute; pr&aacute;ce.</p>
      <h3 style="font-size:15px; color:#1e293b; margin:16px 0 8px;">5. Akademick&yacute; &uacute;&ccaron;el</h3>
      <p>Aplikace PRELAB je <strong>akademick&yacute; projekt</strong>. V&yacute;sledky testov&aacute;n&iacute; a zp&ecaron;tn&aacute; vazba mohou b&yacute;t anonymizovan&ecaron; pou&zcaron;ity v bakal&aacute;&rcaron;sk&eacute; pr&aacute;ci a souvisej&iacute;c&iacute;ch akademick&yacute;ch publikac&iacute;ch.</p>
      <h3 style="font-size:15px; color:#1e293b; margin:16px 0 8px;">6. Odpov&ecaron;dnost</h3>
      <p>Autor negarantuje nep&rcaron;etr&zcaron;it&yacute; provoz aplikace ani bezchybnost v&scaron;ech funkc&iacute;. Aplikace je poskytov&aacute;na &bdquo;tak, jak je&ldquo; (<em>as is</em>).</p>
      <h3 style="font-size:15px; color:#1e293b; margin:16px 0 8px;">7. Kontakt</h3>
      <p>V p&rcaron;&iacute;pad&ecaron; dotaz&uring; nebo &zcaron;&aacute;dost&iacute; o smaz&aacute;n&iacute; &uacute;&ccaron;tu: <a href="mailto:tomekstepan@seznam.cz" style="color:#6366f1;">tomekstepan@seznam.cz</a></p>
    </div>
    <p id="termsScrollHint" style="font-size:11px; color:#f59e0b; margin-bottom:12px; text-align:center;">↓ Před potvrzením prosím pročtěte celé podmínky ↓</p>
    <button id="termsAcceptBtn" onclick="acceptTerms()" disabled style="width:100%; padding:14px; background:linear-gradient(135deg,#94a3b8,#94a3b8); color:white; border:none; border-radius:12px; font-size:14px; font-weight:700; cursor:not-allowed; font-family:inherit; transition:all 0.3s;">
      Přečteno — souhlasím s podmínkami
    </button>
  </div>
</div>

<script>
var termsRead = false;
function openTerms(e) {
  e.preventDefault();
  document.getElementById('termsOverlay').style.display = 'flex';
  checkTermsScroll();
}
function closeTerms() {
  document.getElementById('termsOverlay').style.display = 'none';
}
function checkTermsScroll() {
  var el = document.getElementById('termsContent');
  var atBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 30;
  if (atBottom) {
    termsRead = true;
    var btn = document.getElementById('termsAcceptBtn');
    btn.disabled = false;
    btn.style.background = 'linear-gradient(135deg,#6366f1,#8b5cf6)';
    btn.style.cursor = 'pointer';
    btn.style.boxShadow = '0 4px 16px rgba(99,102,241,0.3)';
    document.getElementById('termsScrollHint').style.display = 'none';
  }
}
function acceptTerms() {
  if (!termsRead) return;
  document.getElementById('flexCheckTerms').checked = true;
  closeTerms();
}
document.getElementById('termsOverlay').addEventListener('click', function(e) {
  if (e.target === this) closeTerms();
});
</script>

 
<a href="./helpdesk.php" class="fab-help" title="Nápověda">
    <span class="fab-help__icon">?</span>
    <span class="fab-help__label">Nápověda</span>
</a>
<style>
.fab-help {
    position: fixed;
    right: 0;
    display: flex;
    align-items: center;
    gap: 0;
    z-index: 9999;
    text-decoration: none;
    transform: translateX(calc(100% - 52px));
    transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    cursor: pointer;
    border-radius: 26px 0 0 26px;
    overflow: hidden;
}
.fab-help { bottom: 32px; background: linear-gradient(135deg, #6366f1, #8b5cf6); box-shadow: 0 4px 20px rgba(99,102,241,0.4); }
.fab-help:hover, .fab-help:focus {
    transform: translateX(0);
}
.fab-help:hover { box-shadow: 0 6px 28px rgba(99,102,241,0.5); }
.fab-help__icon {
    flex-shrink: 0;
    width: 52px; height: 52px;
    color: #fff;
    display: flex; align-items: center; justify-content: center;
}
.fab-help__icon { font-size: 24px; font-weight: 800; }
.fab-help__label {
    color: #fff;
    font-family: 'Inter', sans-serif;
    font-size: 14px; font-weight: 700;
    padding: 0 24px 0 0;
    height: 52px; line-height: 52px;
    white-space: nowrap;
}
@keyframes fabPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(99,102,241,0.45); }
    50%      { box-shadow: 0 0 0 12px rgba(99,102,241,0); }
}
.fab-help { animation: fabPulse 2.5s ease-in-out infinite; }
.fab-help:hover { animation: none; }
</style>

<script src="../../js/lite-mode.js"></script>
</body>
</html>
