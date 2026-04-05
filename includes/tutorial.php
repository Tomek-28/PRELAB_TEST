<?php
















function loadTutorialSteps(string $pageId): array {
    static $cache = null;
    if ($cache === null) {
        $yamlFile = __DIR__ . '/../data/tutorials.yaml';
        if (!file_exists($yamlFile)) return [];
        $raw = file_get_contents($yamlFile);
        $raw = str_replace("\r\n", "\n", $raw); 
        
        $tutorials = [];
        $currentPage = null;
        $currentSteps = [];
        $currentStep = null;
        foreach (explode("\n", $raw) as $line) {
            if (preg_match('/^\s{2}- page:\s*"(.+)"/', $line, $m)) {
                if ($currentPage !== null) {
                    if ($currentStep !== null) $currentSteps[] = $currentStep;
                    $tutorials[$currentPage] = $currentSteps;
                }
                $currentPage = $m[1];
                $currentSteps = [];
                $currentStep = null;
            } elseif (preg_match('/^\s{6}- title:\s*"(.+)"/', $line, $m)) {
                if ($currentStep !== null) $currentSteps[] = $currentStep;
                $currentStep = ['title' => $m[1], 'text' => '', 'icon' => '', 'btnPreview' => '', 'showTutorialToggle' => false];
            } elseif ($currentStep !== null) {
                if (preg_match('/^\s{8}text:\s*["\'](.+)["\']$/', $line, $m)) {
                    $currentStep['text'] = $m[1];
                } elseif (preg_match('/^\s{8}text:\s*"(.+)"$/', $line, $m)) {
                    $currentStep['text'] = $m[1];
                } elseif (preg_match('/^\s{8}icon:\s*"(.+)"/', $line, $m)) {
                    $currentStep['icon'] = $m[1];
                } elseif (preg_match("/^\\s{8}btnPreview:\\s*'(.+)'$/", $line, $m)) {
                    $currentStep['btnPreview'] = $m[1];
                } elseif (preg_match('/^\s{8}showTutorialToggle:\s*(true|false)/', $line, $m)) {
                    $currentStep['showTutorialToggle'] = ($m[1] === 'true');
                }
            }
        }
        if ($currentPage !== null) {
            if ($currentStep !== null) $currentSteps[] = $currentStep;
            $tutorials[$currentPage] = $currentSteps;
        }
        $cache = $tutorials;
    }
    return $cache[$pageId] ?? [];
}




function renderTutorialFromYaml(string $pageId): void {
    $steps = loadTutorialSteps($pageId);
    if (empty($steps)) return;
    renderTutorial($pageId, $steps);
}

function renderTutorial(string $pageId, array $steps): void {
    $stepsJson = json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    $storageKey = 'prelab_tutorial_' . $pageId;
    
    
    $tutorialsDisabledDB = 0;
    if (!empty($_SESSION['user_id'])) {
        try {
            global $pdo;
            if (!isset($pdo)) {
                require_once dirname(__DIR__, 2) . '/configDB_prelab.php';
            }
            $tdStmt = $pdo->prepare("SELECT tutorials_disabled FROM users WHERE id = ? LIMIT 1");
            $tdStmt->execute([$_SESSION['user_id']]);
            $tdRow = $tdStmt->fetch();
            if ($tdRow) {
                $tutorialsDisabledDB = intval($tdRow['tutorials_disabled']);
            }
        } catch (PDOException $e) {
            
            $tutorialsDisabledDB = 0;
        }
    }
?>
 
<div id="prelabTutorial" class="prelab-tutorial" style="display:none;">
    <div class="prelab-tutorial__backdrop" onclick="PrelabTutorial.close()"></div>
    <div class="prelab-tutorial__card">
        <button class="prelab-tutorial__close" onclick="PrelabTutorial.close()" title="Zavřít">&times;</button>
        
         
        <div class="prelab-tutorial__dots" id="tutDots"></div>
        
         
        <div class="prelab-tutorial__icon" id="tutIcon"></div>
        
         
        <div class="prelab-tutorial__btn-preview" id="tutBtnPreview"></div>
        
         
        <h2 class="prelab-tutorial__title" id="tutTitle"></h2>
        <div class="prelab-tutorial__text" id="tutText"></div>
        
         
        <div class="prelab-tutorial__counter" id="tutCounter"></div>
        
         
        <div class="prelab-tutorial__nav" id="tutNav">
            <button class="prelab-tutorial__nav-btn prelab-tutorial__nav-btn--prev" id="tutPrev" onclick="PrelabTutorial.prev()">
                <span class="material-symbols-rounded" style="font-size:16px;">arrow_back</span> Zpět
            </button>
            <div class="prelab-tutorial__nav-right">
                 
                <div id="tutToggleArea" style="display:none;">
                    <button class="prelab-tutorial__nav-btn prelab-tutorial__nav-btn--skip" id="tutDisableLink" onclick="PrelabTutorial.disableAndClose()">
                        Příště nezobrazovat
                    </button>
                </div>
                <button class="prelab-tutorial__nav-btn prelab-tutorial__nav-btn--next" id="tutNext" onclick="PrelabTutorial.next()">
                    Další <span class="material-symbols-rounded" style="font-size:16px;">arrow_forward</span>
                </button>
            </div>
        </div>
    </div>
</div>

 
<script>
(function(){
  function inject(){
    var h = document.querySelector('h1, h2, h4, .card-title');
    if(!h || h.dataset.noInfopoint !== undefined || document.querySelector('.prelab-infopoint-inline')) return;
    var btn = document.createElement('span');
    btn.className = 'prelab-infopoint-inline';
    btn.title = 'Zobrazit průvodce stránkou';
    btn.innerHTML = '<span class="material-symbols-rounded" style="font-size:16px;">info</span>';
    btn.onclick = function(){ PrelabTutorial.forceShow(); };
    h.style.display = 'inline-flex';
    h.style.alignItems = 'center';
    h.style.gap = '8px';
    h.appendChild(btn);
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',inject);
  else inject();
})();
</script>

<style>



.prelab-tutorial {
    position: fixed;
    inset: 0;
    z-index: 70000;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

 
.prelab-tutorial__backdrop {
    position: absolute;
    inset: 0;
    background: rgba(5, 5, 20, 0.65);
    backdrop-filter: blur(12px) saturate(0.7);
    -webkit-backdrop-filter: blur(12px) saturate(0.7);
    animation: tutFadeIn 0.4s ease-out;
}

@keyframes tutFadeIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}

 
.prelab-tutorial__card {
    position: relative;
    z-index: 1;
    background: #ffffff;
    border-radius: 28px;
    max-width: 500px;
    width: 92vw;
    padding: 40px 36px 32px;
    box-shadow: 0 32px 80px rgba(0, 0, 0, 0.45), 0 0 0 1px rgba(99, 102, 241, 0.1);
    color: #1e293b;
    animation: tutCardIn 0.5s cubic-bezier(0.34, 1.56, 0.64, 1);
    overflow: hidden;
}

@keyframes tutCardIn {
    from { opacity: 0; transform: translateY(40px) scale(0.92); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

 
.prelab-tutorial__card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 4px;
    background: linear-gradient(90deg, #6366f1, #8b5cf6, #3b82f6, #6366f1);
    background-size: 200% 100%;
    animation: tutGradientBar 3s ease-in-out infinite;
}
@keyframes tutGradientBar {
    0%, 100% { background-position: 0% 50%; }
    50%      { background-position: 100% 50%; }
}

 
.prelab-tutorial__close {
    position: absolute;
    top: 16px; right: 16px;
    background: #f1f5f9;
    border: none;
    border-radius: 10px;
    width: 34px; height: 34px;
    cursor: pointer;
    color: #64748b;
    font-size: 20px;
    line-height: 34px;
    text-align: center;
    transition: all 0.2s;
}
.prelab-tutorial__close:hover {
    background: #e2e8f0;
    color: #1e293b;
    transform: rotate(90deg);
}

 
.prelab-tutorial__dots {
    display: flex;
    gap: 6px;
    margin-bottom: 24px;
}
.prelab-tutorial__dot {
    display: block;
    height: 6px;
    border-radius: 3px;
    background: #e2e8f0;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    width: 8px;
}
.prelab-tutorial__dot.active {
    background: #6366f1;
    width: 28px;
}

 
.prelab-tutorial__icon {
    width: 64px; height: 64px;
    border-radius: 18px;
    background: linear-gradient(135deg, #ede9fe, #e0e7ff);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
    transition: all 0.4s ease;
}
.prelab-tutorial__icon .material-symbols-rounded {
    font-size: 32px;
    color: #6366f1;
}
.prelab-tutorial__icon:empty {
    display: none;
}

 
.prelab-tutorial__btn-preview {
    margin-bottom: 16px;
    padding: 14px 18px;
    background: linear-gradient(135deg, #f8fafc, #f1f5f9);
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.4s ease;
    min-height: 0;
    position: relative;
    box-shadow: inset 0 1px 2px rgba(0,0,0,0.04);
}
.prelab-tutorial__btn-preview:empty {
    display: none;
}
.prelab-tutorial__btn-preview .preview-label {
    font-size: 10px;
    color: #6366f1;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-right: 10px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    gap: 4px;
}
.prelab-tutorial__btn-preview .preview-label::before {
    content: '';
    display: inline-block;
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #6366f1;
    animation: previewPulse 1.5s ease-in-out infinite;
}
@keyframes previewPulse {
    0%, 100% { opacity: 0.4; transform: scale(0.8); }
    50% { opacity: 1; transform: scale(1.2); }
}

 
.prelab-tutorial__title {
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -0.5px;
    margin-bottom: 12px;
    color: #0f172a;
    animation: tutTextIn 0.5s 0.1s ease-out both;
}

 
.prelab-tutorial__text {
    font-size: 14px;
    color: #475569;
    line-height: 1.75;
    margin-bottom: 24px;
}
.prelab-tutorial__text strong {
    color: #1e293b;
    font-weight: 700;
}
.prelab-tutorial__text code {
    background: #f1f5f9;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 13px;
    font-family: 'JetBrains Mono', monospace;
    color: #6366f1;
}

 
.prelab-tutorial__counter {
    font-size: 12px;
    color: #94a3b8;
    font-weight: 600;
    margin-bottom: 20px;
}

 
.prelab-tutorial__nav {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.prelab-tutorial__nav-right {
    display: flex;
    align-items: center;
    gap: 8px;
}
.prelab-tutorial__nav-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 12px;
    padding: 11px 22px;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.25s;
}
.prelab-tutorial__nav-btn--prev {
    background: none;
    border: 1px solid #e2e8f0;
    color: #64748b;
}
.prelab-tutorial__nav-btn--prev:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
    color: #1e293b;
}
.prelab-tutorial__nav-btn--disable {
    background: none;
    border: 1px solid #fca5a5;
    color: #ef4444;
    font-size: 12px;
    padding: 8px 14px;
}
.prelab-tutorial__nav-btn--disable:hover {
    background: #fef2f2;
    border-color: #ef4444;
}
.prelab-tutorial__nav-btn--skip {
    background: none;
    border: 1px solid #e2e8f0;
    color: #94a3b8;
    font-size: 12px;
    padding: 9px 14px;
}
.prelab-tutorial__nav-btn--skip:hover {
    background: #f8fafc;
    border-color: #cbd5e1;
    color: #64748b;
}
.prelab-tutorial__nav-btn--next {
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: #fff;
    border: none;
    box-shadow: 0 4px 16px rgba(99, 102, 241, 0.35);
}
.prelab-tutorial__nav-btn--next:hover {
    box-shadow: 0 6px 24px rgba(99, 102, 241, 0.5);
    transform: translateY(-1px);
}

 
.prelab-tutorial__card.transitioning .prelab-tutorial__icon,
.prelab-tutorial__card.transitioning .prelab-tutorial__btn-preview,
.prelab-tutorial__card.transitioning .prelab-tutorial__title,
.prelab-tutorial__card.transitioning .prelab-tutorial__text {
    animation: tu– subtle inline icon after heading ═══ */
.prelab-infopoint-inline {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: transparent;
    border: none;
    cursor: pointer;
    color: #94a3b8;
    transition: all 0.2s ease;
    vertical-align: middle;
    flex-shrink: 0;
}
.prelab-infopoint-inline:hover {
    color: #6366f1;
    background: rgba(99, 102, 241, 0.08);
    transform: scale(1.1
 
.prelab-sidebar ~ .main-content .prelab-infopoint,
.prelab-infopoint.has-sidebar {
    left: 270px;
}
.prelab-infopoint .material-symbols-rounded {
    font-size: 22px;
    color: #fff;
}
.prelab-infopoint:hover {
    opacity: 1;
    transform: scale(1.12);
    box-shadow: 0 6px 24px rgba(99, 102, 241, 0.5);
}
.prelab-infopoint:active {
    transform: scale(0.95);
}

 
@media (max-width: 600px) {
    .prelab-tutorial__card {
        padding: 32px 24px 24px;
        border-radius: 20px;
        max-width: 100%;
        width: calc(100vw - 32px);
        max-height: 85vh;
        overflow-y: auto;
    }
    .prelab-tutorial__title {
        font-size: 19px;
    }
    .prelab-tutorial__text {
        font-size: 13px;
    }
    .prelab-tutorial__icon {
        width: 52px; height: 52px;
        border-radius: 14px;
    }
    .prelab-tutorial__icon .material-symbols-rounded {
        font-size: 26px;
    }
    .prelab-tutorial__nav-btn {
        padding: 10px 16px;
        font-size: 13px;
    }
    .prelab-tutorial__btn-preview {
        padding: 10px 12px;
    }
}

@media (max-width: 380px) {
    .prelab-tutorial__card {
        padding: 24px 18px 20px;
    }
    .prelab-tutorial__title {
        font-size: 17px;
    }
}


</style>

<script>
window.PrelabTutorial = (function() {
    'use strict';

    var GLOBAL_DISABLE_KEY = 'prelab_tutorials_all_disabled';
    var STORAGE_KEY = <?php echo json_encode($storageKey); ?>;
    var steps = <?php echo $stepsJson; ?>;
    var tutorialsDisabledDB = <?php echo $tutorialsDisabledDB; ?>;
    var currentStep = 0;
    var overlay = null;

    function render() {
        var s = steps[currentStep];
        
         
        var dotsEl = document.getElementById('tutDots');
        dotsEl.innerHTML = '';
        for (var i = 0; i < steps.length; i++) {
            var dot = document.createElement('span');
            dot.className = 'prelab-tutorial__dot' + (i === currentStep ? ' active' : '');
            dotsEl.appendChild(dot);
        }

         
        var iconEl = document.getElementById('tutIcon');
        if (s.icon) {
            iconEl.innerHTML = '<span class="material-symbols-rounded">' + s.icon + '</span>';
        } else {
            iconEl.innerHTML = '';
        }

         
        var previewEl = document.getElementById('tutBtnPreview');
        if (s.btnPreview) {
            previewEl.innerHTML = '<span class="preview-label">Hledejte:</span>' + s.btnPreview;
        } else {
            previewEl.innerHTML = '';
        }

         
        document.getElementById('tutTitle').textContent = s.title;
        document.getElementById('tutText').innerHTML = s.text;

         
        var toggleArea = document.getElementById('tutToggleArea');
        if (toggleArea) {
            toggleArea.style.display = s.showTutorialToggle ? 'flex' : 'none';
        }

         
        document.getElementById('tutCounter').textContent = (currentStep + 1) + ' / ' + steps.length;

         
        document.getElementById('tutPrev').style.visibility = currentStep === 0 ? 'hidden' : 'visible';

         
        var nextBtn = document.getElementById('tutNext');
        if (currentStep === steps.length - 1) {
            nextBtn.innerHTML = 'Rozumím <span class="material-symbols-rounded" style="font-size:16px;">check</span>';
        } else {
            nextBtn.innerHTML = 'Další <span class="material-symbols-rounded" style="font-size:16px;">arrow_forward</span>';
        }
    }

    function animateTransition(callback) {
        var card = document.querySelector('.prelab-tutorial__card');
        card.classList.remove('entering');
        card.classList.add('transitioning');
        setTimeout(function() {
            callback();
            card.classList.remove('transitioning');
            card.classList.add('entering');
            setTimeout(function() {
                card.classList.remove('entering');
            }, 350);
        }, 200);
    }

    function next() {
        if (currentStep < steps.length - 1) {
            animateTransition(function() {
                currentStep++;
                render();
            });
        } else {
            close();
        }
    }

    function prev() {
        if (currentStep > 0) {
            animateTransition(function() {
                currentStep--;
                render();
            });
        }
    }

    function close() {
        try { localStorage.setItem(STORAGE_KEY, '1'); } catch (e) {}
        overlay = document.getElementById('prelabTutorial');
        if (overlay) {
            overlay.style.opacity = '0';
            overlay.style.transition = 'opacity 0.3s ease';
            setTimeout(function() {
                overlay.style.display = 'none';
                overlay.style.opacity = '';
                overlay.style.transition = '';
            }, 300);
        }
    }

    function disableAndClose() {
        var btn = document.getElementById('tutDisableLink');
        if (btn) { btn.textContent = '\u2713 Zapamatováno'; btn.style.color = '#6366f1'; }
        try { localStorage.setItem(GLOBAL_DISABLE_KEY, '1'); } catch (e) {}
        fetch(window.location.origin + '/dashboard/pages/profile.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            credentials: 'include',
            body: 'save_tutorials_setting=1&tutorials_disabled=1&csrf_token='
        }).catch(function(){});
        setTimeout(close, 500);
    }

    function disableAll() {
        try { localStorage.setItem(GLOBAL_DISABLE_KEY, '1'); } catch (e) {}
        close();
    }

    function show() {
         
        if (tutorialsDisabledDB) return;
        try {
            if (localStorage.getItem(GLOBAL_DISABLE_KEY) === '1') return;
            if (localStorage.getItem(STORAGE_KEY) === '1') return;
        } catch (e) {}
        overlay = document.getElementById('prelabTutorial');
        if (!overlay || steps.length === 0) return;
        currentStep = 0;
        render();
        overlay.style.display = 'flex';
    }

    function forceShow() {
        try { localStorage.removeItem(STORAGE_KEY); } catch (e) {}
        overlay = document.getElementById('prelabTutorial');
        if (!overlay || steps.length === 0) return;
        currentStep = 0;
        render();
        overlay.style.display = 'flex';
    }

     
    if (document.readyState === 'complete') {
        setTimeout(show, 800);
    } else {
        window.addEventListener('load', function() {
            setTimeout(show, 800);
        });
    }

     
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') close();
    });

    return { show: show, forceShow: forceShow, close: close, next: next, prev: prev, disableAll: disableAll, disableAndClose: disableAndClose };
})();
</script>
<?php
}
?>
