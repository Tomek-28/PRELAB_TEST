<?php








$ccComponentsFile = __DIR__ . '/../../data/components.yaml';
$ccComponents = [];

if (file_exists($ccComponentsFile)) {
    $ccYaml = file_get_contents($ccComponentsFile);
    preg_match_all('/^\s{2}- id:\s*(.+)$/m', $ccYaml, $ccIdMatches);
    preg_match_all('/^\s{4}name:\s*(.+)$/m', $ccYaml, $ccNameMatches);
    
    $ccSvgDir = __DIR__ . '/../../components/';
    
    for ($i = 0; $i < count($ccIdMatches[1]); $i++) {
        $ccId = trim($ccIdMatches[1][$i]);
        $ccName = trim($ccNameMatches[1][$i]);
        $ccSvgPath = $ccSvgDir . $ccId . '.svg';
        $ccWebpPath = $ccSvgDir . $ccId . '.webp';
        
        
        if (file_exists($ccSvgPath)) {
            $ccComponents[] = [
                'id' => $ccId,
                'name' => $ccName,
                'svg' => '../../components/' . $ccId . '.svg'
            ];
        } elseif (file_exists($ccWebpPath)) {
            $ccComponents[] = [
                'id' => $ccId,
                'name' => $ccName,
                'svg' => '../../components/' . $ccId . '.webp'
            ];
        }
    }
}


shuffle($ccComponents);
$ccPool = array_slice($ccComponents, 0, 9);
$ccTarget = $ccPool[array_rand($ccPool)];

$ccPoolJson = json_encode($ccPool, JSON_UNESCAPED_UNICODE);
$ccTargetJson = json_encode($ccTarget, JSON_UNESCAPED_UNICODE);
?>

 
<div class="chemcaptcha-overlay" id="chemCaptchaOverlay">
  <div class="chemcaptcha-modal">
    <div class="chemcaptcha-header">
      <div class="chemcaptcha-title-row">
        <span class="material-symbols-rounded" style="font-size:22px;color:white;">science</span>
        <h3>ChemCaptcha</h3>
      </div>
      <button class="chemcaptcha-close" onclick="closeChemCaptcha()">&times;</button>
    </div>
    <div class="chemcaptcha-instruction">
      <p>Označte: <strong id="ccTargetName"></strong></p>
    </div>
    <div class="chemcaptcha-grid" id="ccGrid">
       
    </div>
    <div class="chemcaptcha-footer">
      <div class="chemcaptcha-status" id="ccStatus">
        <span class="material-symbols-rounded" style="font-size:14px;">shield</span>
        <span>Ověření identity</span>
      </div>
      <button class="chemcaptcha-verify" id="ccVerifyBtn" onclick="verifyChemCaptcha()" disabled>
        Ověřit
      </button>
    </div>
  </div>
</div>

<style>
  .chemcaptcha-overlay {
    display: none; position: fixed; inset: 0;
    background: rgba(0,0,0,0.65); backdrop-filter: blur(8px);
    z-index: 10000; align-items: center; justify-content: center;
  }
  .chemcaptcha-overlay.active { display: flex; }

  .chemcaptcha-modal {
    background: white; border-radius: 16px; width: 340px; max-width: 95vw;
    box-shadow: 0 25px 60px rgba(0,0,0,0.4);
    animation: ccSlideIn 0.3s ease;
    overflow: hidden;
  }

  @keyframes ccSlideIn {
    from { opacity: 0; transform: translateY(20px) scale(0.96); }
    to { opacity: 1; transform: translateY(0) scale(1); }
  }

  .chemcaptcha-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: 14px 16px; background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: white; transition: background 0.6s ease;
  }
  .chemcaptcha-header.success {
    background: linear-gradient(135deg, #16a34a, #22c55e);
  }
  .chemcaptcha-title-row {
    display: flex; align-items: center; gap: 8px;
  }
  .chemcaptcha-title-row .material-symbols-rounded { color: rgba(255,255,255,0.9); }
  .chemcaptcha-title-row h3 {
    font-size: 16px; font-weight: 700; color: white; margin: 0;
    letter-spacing: -0.3px;
  }
  .chemcaptcha-close {
    background: rgba(255,255,255,0.2); border: none; color: white;
    width: 28px; height: 28px; border-radius: 8px; cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; transition: all 0.2s;
  }
  .chemcaptcha-close:hover { background: rgba(255,255,255,0.3); }

  .chemcaptcha-instruction {
    padding: 14px 16px 10px; text-align: center;
    font-size: 14px; color: #334155;
  }
  .chemcaptcha-instruction strong {
    color: #1e293b; font-size: 15px;
  }

  .chemcaptcha-grid {
    display: grid; grid-template-columns: repeat(3, 1fr);
    gap: 3px; padding: 0 16px 12px; margin: 0 auto;
  }

  .cc-cell {
    aspect-ratio: 1; background: #f8fafc; border: 2px solid #e2e8f0;
    border-radius: 10px; cursor: pointer; display: flex;
    align-items: center; justify-content: center;
    padding: 8px; transition: all 0.2s; position: relative;
    overflow: hidden;
  }
  .cc-cell:hover { border-color: #94a3b8; background: #f1f5f9; }
  .cc-cell.selected {
    border-color: #6366f1; background: #eef2ff;
    box-shadow: 0 0 0 2px rgba(99,102,241,0.2);
  }
  .cc-cell.selected::after {
    content: '✓'; position: absolute; top: 4px; right: 6px;
    font-size: 14px; font-weight: 700; color: #6366f1;
  }
  .cc-cell.correct {
    border-color: #16a34a !important; background: #f0fdf4 !important;
    box-shadow: 0 0 0 2px rgba(22,163,74,0.2) !important;
  }
  .cc-cell.correct::after { content: ''; display: none; }
  .cc-cell.wrong {
    border-color: #dc2626 !important; background: #fef2f2 !important;
    box-shadow: 0 0 0 2px rgba(220,38,38,0.2) !important;
    animation: ccShake 0.4s ease;
  }
  .cc-cell.wrong::after { content: '✕'; color: #dc2626; }

  @keyframes ccShake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
  }

  .cc-cell img {
    max-width: 100%; max-height: 100%; object-fit: contain;
  }

  .chemcaptcha-footer {
    display: flex; align-items: center; justify-content: space-between;
    padding: 12px 16px; border-top: 1px solid #e2e8f0;
    background: #fafbfc;
  }
  .chemcaptcha-status {
    display: flex; align-items: center; gap: 6px;
    font-size: 12px; color: #94a3b8;
  }
  .chemcaptcha-verify {
    padding: 8px 20px; background: #e2e8f0; color: #94a3b8;
    border: none; border-radius: 10px; font-size: 13px; font-weight: 700;
    cursor: not-allowed; transition: all 0.25s; font-family: inherit;
  }
  .chemcaptcha-verify.enabled {
    background: linear-gradient(135deg, #6366f1, #8b5cf6); color: white;
    cursor: pointer; box-shadow: 0 4px 12px rgba(99,102,241,0.3);
  }
  .chemcaptcha-verify.enabled:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(99,102,241,0.4);
  }

  @media (max-width: 400px) {
    .chemcaptcha-modal { width: 300px; }
    .cc-cell { padding: 6px; }
  }

   
  .cc-confetti-container {
    position: absolute; inset: 0; pointer-events: none; overflow: hidden; z-index: 10;
  }
  .cc-confetti {
    position: absolute; width: 8px; height: 8px; border-radius: 2px;
    animation: ccConfettiFall 1.2s ease-out forwards;
    opacity: 0;
  }
  @keyframes ccConfettiFall {
    0% { opacity: 1; transform: translateY(0) rotate(0deg) scale(1); }
    100% { opacity: 0; transform: translateY(200px) rotate(720deg) scale(0.3); }
  }
</style>

<script>
(function() {
  const ccPool = <?= $ccPoolJson ?>;
  const ccTarget = <?= $ccTargetJson ?>;
  let ccSelected = null;
  let ccAttempts = 0;
  let ccMaxAttempts = 2;
  let ccCallback = null;

   
  const grid = document.getElementById('ccGrid');
  const targetLabel = document.getElementById('ccTargetName');
  const verifyBtn = document.getElementById('ccVerifyBtn');
  const statusEl = document.getElementById('ccStatus');

  function buildGrid() {
    grid.innerHTML = '';
    ccSelected = null;
    verifyBtn.disabled = true;
    verifyBtn.classList.remove('enabled');
    statusEl.innerHTML = '<span class="material-symbols-rounded" style="font-size:14px;">shield</span><span>Ověření identity</span>';

    targetLabel.textContent = ccTarget.name;
    
     
    const shuffled = [...ccPool].sort(() => Math.random() - 0.5);
    
    shuffled.forEach(comp => {
      const cell = document.createElement('div');
      cell.className = 'cc-cell';
      cell.dataset.id = comp.id;

      const img = document.createElement('img');
      img.src = comp.svg;
      img.alt = comp.id;
      img.draggable = false;
      img.onerror = function() {
        this.parentElement.innerHTML = '<span class="material-symbols-rounded" style="font-size:28px;color:#d1d5db;">science</span>';
      };

      cell.appendChild(img);
      cell.addEventListener('click', () => selectCell(cell, comp.id));
      grid.appendChild(cell);
    });
  }

  function selectCell(cell, compId) {
     
    grid.querySelectorAll('.cc-cell').forEach(c => c.classList.remove('selected'));
    cell.classList.add('selected');
    ccSelected = compId;
    verifyBtn.disabled = false;
    verifyBtn.classList.add('enabled');
  }

  window.openChemCaptcha = function(callback) {
    ccCallback = callback;
    ccAttempts = 0;
    buildGrid();
    document.querySelector('.chemcaptcha-header').classList.remove('success');
    document.getElementById('chemCaptchaOverlay').classList.add('active');
  };

  window.closeChemCaptcha = function() {
    document.getElementById('chemCaptchaOverlay').classList.remove('active');
  };

  window.verifyChemCaptcha = function() {
    if (!ccSelected) return;

    const cells = grid.querySelectorAll('.cc-cell');
    
    if (ccSelected === ccTarget.id) {
       
      cells.forEach(c => {
        if (c.dataset.id === ccTarget.id) {
          c.classList.remove('selected');
          c.classList.add('correct');
        }
      });
      statusEl.innerHTML = '<span class="material-symbols-rounded" style="font-size:14px;color:#16a34a;">check_circle</span><span style="color:#16a34a;font-weight:600;">Ověřeno!</span>';
      verifyBtn.textContent = '✓ Správně';
      verifyBtn.disabled = true;
      verifyBtn.classList.remove('enabled');
      verifyBtn.style.background = '#16a34a';
      verifyBtn.style.color = 'white';
      verifyBtn.style.cursor = 'default';

       
      document.querySelector('.chemcaptcha-header').classList.add('success');

       
      launchConfetti();

      setTimeout(() => {
        closeChemCaptcha();
        if (ccCallback) ccCallback();
      }, 1200);
    } else {
      ccAttempts++;
       
      cells.forEach(c => {
        if (c.classList.contains('selected')) {
          c.classList.remove('selected');
          c.classList.add('wrong');
        }
      });

      if (ccAttempts >= ccMaxAttempts) {
         
        statusEl.innerHTML = '<span class="material-symbols-rounded" style="font-size:14px;color:#dc2626;">error</span><span style="color:#dc2626;font-weight:600;">Ověření selhalo</span>';
        verifyBtn.textContent = 'Načítání...';
        verifyBtn.disabled = true;
        verifyBtn.classList.remove('enabled');
        setTimeout(() => {
          window.location.href = window.location.pathname;
        }, 1200);
      } else {
        statusEl.innerHTML = '<span class="material-symbols-rounded" style="font-size:14px;color:#f59e0b;">warning</span><span style="color:#f59e0b;font-weight:600;">Špatně – ještě 1 pokus</span>';
         
        setTimeout(() => {
          cells.forEach(c => c.classList.remove('wrong', 'selected'));
          ccSelected = null;
          verifyBtn.disabled = true;
          verifyBtn.classList.remove('enabled');
        }, 800);
      }
    }
  };

   
  document.getElementById('chemCaptchaOverlay').addEventListener('click', function(e) {
    if (e.target === this) closeChemCaptcha();
  });

  function launchConfetti() {
    const modal = document.querySelector('.chemcaptcha-modal');
    const container = document.createElement('div');
    container.className = 'cc-confetti-container';
    modal.appendChild(container);

    const colors = ['#6366f1', '#22c55e', '#f59e0b', '#ec4899', '#3b82f6', '#8b5cf6', '#ef4444', '#14b8a6'];
    for (let i = 0; i < 40; i++) {
      const confetti = document.createElement('div');
      confetti.className = 'cc-confetti';
      confetti.style.left = Math.random() * 100 + '%';
      confetti.style.top = Math.random() * 30 + '%';
      confetti.style.background = colors[Math.floor(Math.random() * colors.length)];
      confetti.style.animationDelay = (Math.random() * 0.4) + 's';
      confetti.style.animationDuration = (0.8 + Math.random() * 0.8) + 's';
      confetti.style.width = (5 + Math.random() * 6) + 'px';
      confetti.style.height = (5 + Math.random() * 6) + 'px';
      confetti.style.borderRadius = Math.random() > 0.5 ? '50%' : '2px';
      container.appendChild(confetti);
    }
    setTimeout(() => container.remove(), 2000);
  }
})();
</script>
