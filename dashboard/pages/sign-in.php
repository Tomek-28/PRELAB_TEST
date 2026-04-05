<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/auth.php';

$loginError = '';
$loginSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $loginError = 'Neplatný požadavek. Obnovte stránku a zkuste to znovu.';
    } 
    elseif (!checkRateLimit('login')) {
        $loginError = 'Příliš mnoho pokusů o přihlášení. Zkuste to za 15 minut.';
    } 
    else {
      require_once dirname(__DIR__, 3) . '/configDB_prelab.php';
        
        $email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
        $password = $_POST['password'] ?? '';
        
        if (!$email) {
            $loginError = 'Neplatný formát e-mailu.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($password, $user['password_hash'])) {
                    session_regenerate_id(true);
                    
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['login_time'] = time();
                    
                    unset($_SESSION['rate_limit']);
                    
                    
                    logActivity('login_success', 'User logged in successfully');
                    
                    header('Location: ./dashboard.php');
                    exit;
                } else {
                    $loginError = 'Nesprávný e-mail nebo heslo.';
                    sleep(1);
                }
            } catch (\PDOException $e) {
                error_log("Login error: " . $e->getMessage());
                $loginError = 'Chyba připojení k databázi. Zkuste to prosím později.';
            }
        }
    }
}

if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    $loginSuccess = 'Byli jste úspěšně odhlášeni.';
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
  <title>Přihlášení – PRELAB</title>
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
      display: flex; width: 100%; min-height: 100vh; position: relative; z-index: 2;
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
      font-size: 13px; color: #64748b; margin-bottom: 20px;
    }

    .form-group { margin-bottom: 16px; position: relative; }
    .form-group label {
      display: block; font-size: 12px; font-weight: 600; color: #475569;
      margin-bottom: 6px; letter-spacing: 0.3px;
    }
    .input-wrapper {
      position: relative; display: flex; align-items: center;
    }
    .input-wrapper .material-symbols-rounded {
      position: absolute; left: 14px; color: #94a3b8; font-size: 20px;
      transition: color 0.25s;
    }
    .form-input {
      width: 100%; padding: 14px 16px 14px 44px;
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

    .form-options {
      display: flex; justify-content: flex-end; margin-bottom: 24px;
    }
    .form-options a {
      font-size: 13px; color: #6366f1; text-decoration: none; font-weight: 500;
      transition: color 0.2s;
    }
    .form-options a:hover { color: #4f46e5; text-decoration: underline; }

    .btn-login {
      width: 100%; padding: 14px; border: none; border-radius: 12px;
      background: linear-gradient(135deg, #6366f1, #8b5cf6);
      color: white; font-size: 15px; font-weight: 700; font-family: inherit;
      cursor: pointer; position: relative; overflow: hidden;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      box-shadow: 0 4px 16px rgba(99, 102, 241, 0.3);
    }
    .btn-login:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(99, 102, 241, 0.4);
    }
    .btn-login:active { transform: translateY(0); }
    .btn-login::after {
      content: ''; position: absolute; inset: 0;
      background: linear-gradient(135deg, rgba(255,255,255,0.2), transparent);
      opacity: 0; transition: opacity 0.3s;
    }
    .btn-login:hover::after { opacity: 1; }

    .form-footer {
      text-align: center; margin-top: 24px; padding-top: 20px;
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
      margin-bottom: 20px; display: flex; align-items: center; gap: 8px;
      animation: shakeIn 0.4s ease;
    }
    .alert-danger {
      background: #fef2f2; color: #dc2626; border: 1px solid #fecaca;
    }
    .alert-success {
      background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0;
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
        <h1>Přihlášení</h1>
        <p class="form-subtitle">Vítejte zpět! Zadejte své přihlašovací údaje.</p>

        <?php if ($loginError): ?>
        <div class="alert alert-danger">
          <span class="material-symbols-rounded" style="font-size:18px">error</span>
          <?php echo htmlspecialchars($loginError); ?>
        </div>
        <?php endif; ?>

        <?php if ($loginSuccess): ?>
        <div class="alert alert-success">
          <span class="material-symbols-rounded" style="font-size:18px">check_circle</span>
          <?php echo htmlspecialchars($loginSuccess); ?>
        </div>
        <?php endif; ?>

        <form method="POST" id="loginForm">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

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
              <input type="password" name="password" class="form-input" placeholder="••••••••" required autocomplete="current-password" maxlength="255" />
              <span class="material-symbols-rounded">lock</span>
            </div>
          </div>

          <div class="form-options">
            <a href="#" onclick="showPasswordReset(event)">Zapomenuté heslo?</a>
          </div>

          <button type="button" class="btn-login" onclick="handleLogin()">Přihlásit se</button>
        </form>

        <div class="form-footer">
          <span>Nemáte účet? </span>
          <a href="sign-up.php">Zaregistrujte se</a>
        </div>
      </div>
    </div>
  </div>

 
<div id="pwResetOverlay" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(8px); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:white; border-radius:20px; padding:36px; max-width:420px; width:92%; box-shadow:0 25px 60px rgba(0,0,0,0.3); position:relative; animation: cardSlide 0.3s ease;">
    <button onclick="closePwReset()" style="position:absolute; top:16px; right:16px; background:#f1f5f9; border:none; width:32px; height:32px; border-radius:10px; cursor:pointer; color:#64748b; display:flex; align-items:center; justify-content:center; font-size:18px; transition:all 0.2s;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='#f1f5f9'">&times;</button>
    <h2 style="font-size:20px; font-weight:800; color:#1e293b; margin-bottom:6px; letter-spacing:-0.3px;">Zapomenuté heslo</h2>
    <p style="font-size:13px; color:#64748b; margin-bottom:24px; line-height:1.6;">Zadejte svůj registrovaný e-mail. Na tuto adresu vám do 24 hodin zašleme odkaz pro obnovení hesla.</p>
    
    <div id="pwResetForm">
      <div style="position:relative; margin-bottom:16px;">
        <input type="email" id="pwResetEmail" placeholder="vas@email.cz"
          style="width:100%; padding:14px 16px 14px 44px; border:2px solid #e2e8f0; border-radius:12px; font-size:14px; font-family:inherit; outline:none; transition:all 0.25s; color:#1e293b;"
          onfocus="this.style.borderColor='#6366f1';this.style.boxShadow='0 0 0 4px rgba(99,102,241,0.1)'"
          onblur="this.style.borderColor='#e2e8f0';this.style.boxShadow='none'" />
        <span class="material-symbols-rounded" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:20px;">mail</span>
      </div>
      <button onclick="checkPwResetEmail()" id="pwResetBtn"
        style="width:100%; padding:14px; background:linear-gradient(135deg,#6366f1,#8b5cf6); color:white; border:none; border-radius:12px; font-size:14px; font-weight:700; cursor:pointer; font-family:inherit; transition:all 0.3s; box-shadow:0 4px 16px rgba(99,102,241,0.3);"
        onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 8px 25px rgba(99,102,241,0.4)'"
        onmouseout="this.style.transform='translateY(0)';this.style.boxShadow='0 4px 16px rgba(99,102,241,0.3)'"
      >Odeslat žádost o reset hesla</button>
    </div>
    
    <div id="pwResetResult" style="display:none; margin-top:16px;"></div>
  </div>
</div>

<script>
function showPasswordReset(e) {
  e.preventDefault();
  document.getElementById('pwResetOverlay').style.display = 'flex';
  document.getElementById('pwResetResult').style.display = 'none';
  document.getElementById('pwResetForm').style.display = 'block';
  document.getElementById('pwResetEmail').value = '';
  setTimeout(() => document.getElementById('pwResetEmail').focus(), 100);
}

function closePwReset() {
  document.getElementById('pwResetOverlay').style.display = 'none';
}

document.getElementById('pwResetOverlay').addEventListener('click', function(e) {
  if (e.target === this) closePwReset();
});

async function checkPwResetEmail() {
  const email = document.getElementById('pwResetEmail').value.trim();
  if (!email) {
    document.getElementById('pwResetEmail').style.borderColor = '#dc2626';
    return;
  }
  
  const btn = document.getElementById('pwResetBtn');
  btn.textContent = 'Odesílám...';
  btn.disabled = true;
  
  try {
    const resp = await fetch('./check_email_reset.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: email })
    });
    const data = await resp.json();
    const resultDiv = document.getElementById('pwResetResult');
    resultDiv.style.display = 'block';
    
    if (data.found) {
       
      document.getElementById('pwResetForm').style.display = 'none';
      resultDiv.innerHTML = `
        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:20px; text-align:center;">
          <span class="material-symbols-rounded" style="font-size:40px;color:#16a34a;display:block;margin-bottom:10px;">mark_email_read</span>
          <p style="font-size:15px; color:#16a34a; font-weight:700; margin-bottom:8px;">Žádost odeslána</p>
          <p style="font-size:13px; color:#333; line-height:1.7;">
            Na e-mail <strong>${data.email}</strong> vám bude do <strong>24 hodin</strong> zaslán odkaz pro obnovení hesla.
          </p>
          <p style="font-size:12px; color:#64748b; margin-top:12px; line-height:1.5;">
            Pokud e-mail nenajdete, zkontrolujte složku spam.
          </p>
        </div>
      `;
    } else {
      resultDiv.innerHTML = `
        <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:16px;">
          <p style="font-size:14px; color:#dc2626; font-weight:600; margin-bottom:6px;">✕ E-mail nenalezen</p>
          <p style="font-size:13px; color:#666; line-height:1.5;">Tento e-mail není v systému registrován. Zkontrolujte prosím správnost adresy nebo se zaregistrujte.</p>
        </div>
      `;
    }
  } catch (err) {
    document.getElementById('pwResetResult').style.display = 'block';
    document.getElementById('pwResetResult').innerHTML = `
      <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:16px;">
        <p style="font-size:14px; color:#dc2626;">Chyba při odesílání žádosti. Zkuste to prosím později.</p>
      </div>
    `;
  } finally {
    btn.textContent = 'Odeslat žádost o reset hesla';
    btn.disabled = false;
  }
}
</script>

<?php include __DIR__ . '/../includes/chemcaptcha.php'; ?>

<script>
function handleLogin() {
  const form = document.getElementById('loginForm');
  if (!form.checkValidity()) { form.reportValidity(); return; }
  openChemCaptcha(function() {
    const h = document.createElement('input');
    h.type = 'hidden'; h.name = 'login'; h.value = '1';
    form.appendChild(h);
    form.submit();
  });
}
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
