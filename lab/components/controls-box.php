 
<section aria-labelledby="ctrlTitle">
  <h2 id="ctrlTitle">Ovládání</h2>

  <style>
    .help-carousel { position: relative; overflow: hidden; }
    .help-slides { display: flex; transition: transform 0.3s ease; }
    .help-slide {
      min-width: 100%;
      box-sizing: border-box;
      padding: 4px 2px;
    }
    .help-slide-inner {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 12px 14px;
      display: flex;
      gap: 12px;
      align-items: flex-start;
    }
    .help-slide-icon {
      display: none;
    }
    .help-slide-body {}
    .help-slide-title {
      font-size: 12px;
      font-weight: 700;
      color: #1e293b;
      margin-bottom: 4px;
    }
    .help-slide-desc {
      font-size: 12px;
      color: #64748b;
      line-height: 1.5;
    }
    .help-carousel-nav {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      margin-top: 8px;
    }
    .help-nav-btn {
      background: none;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      width: 26px;
      height: 26px;
      cursor: pointer;
      color: #64748b;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.15s;
      font-size: 14px;
      padding: 0;
      flex-shrink: 0;
    }
    .help-nav-btn:hover { background: #f1f5f9; color: #1e293b; border-color: #cbd5e1; }
    .help-dots { display: flex; gap: 5px; align-items: center; }
    .help-dot {
      width: 6px; height: 6px;
      border-radius: 50%;
      background: #cbd5e1;
      cursor: pointer;
      transition: all 0.2s;
      border: none;
      padding: 0;
    }
    .help-dot.active { background: #6366f1; width: 16px; border-radius: 3px; }
  </style>

  <div class="help-carousel" id="helpCarousel">
    <div class="help-slides" id="helpSlides">
      <div class="help-slide">
        <div class="help-slide-inner">

          <div class="help-slide-body">
            <div class="help-slide-title">Pohyb plochy</div>
            <div class="help-slide-desc">Levé tlačítko myši + tažení pro posun pohledu</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Zoom</div>
            <div class="help-slide-desc">Kolečko myši nebo tlačítka <strong>+</strong> / <strong>−</strong> v panelu nástrojů</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Přidání komponent</div>
            <div class="help-slide-desc">Klikněte na komponentu v levém panelu – přetáhněte ji na plochu</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Spojení konektorů</div>
            <div class="help-slide-desc">Klikněte na konektor jednoho komponentu, poté na konektor druhého</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Textové pole</div>
            <div class="help-slide-desc">Pravé kliknutí na prázdné místo plochy vloží textové pole</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Smazání</div>
            <div class="help-slide-desc">Vyberte komponentu a stiskněte <strong>Delete</strong> pro smazání</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Uložení</div>
            <div class="help-slide-desc"><strong>Ctrl+S</strong> nebo tlačítko „Uložit" v panelu nástrojů</div>
          </div>
        </div>
      </div>
      <div class="help-slide">
        <div class="help-slide-inner">
          <div class="help-slide-body">
            <div class="help-slide-title">Export</div>
            <div class="help-slide-desc">Tlačítko „Export" uloží schéma jako PNG obrázek</div>
          </div>
        </div>
      </div>
    </div>

    <div class="help-carousel-nav">
      <button class="help-nav-btn" id="helpPrev" title="Předchozí">
        <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M15 6l-6 6 6 6"/></svg>
      </button>
      <div class="help-dots" id="helpDots"></div>
      <button class="help-nav-btn" id="helpNext" title="Další">
        <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>
      </button>
    </div>
  </div>

  <script>
  (function() {
    const slides = document.querySelectorAll('#helpSlides .help-slide');
    const track = document.getElementById('helpSlides');
    const dotsContainer = document.getElementById('helpDots');
    let current = 0;
    let autoTimer = null;

     
    slides.forEach((_, i) => {
      const dot = document.createElement('button');
      dot.className = 'help-dot' + (i === 0 ? ' active' : '');
      dot.title = 'Přejít na tip ' + (i + 1);
      dot.addEventListener('click', () => goTo(i));
      dotsContainer.appendChild(dot);
    });

    function goTo(idx) {
      current = (idx + slides.length) % slides.length;
      track.style.transform = `translateX(-${current * 100}%)`;
      document.querySelectorAll('#helpDots .help-dot').forEach((d, i) => {
        d.classList.toggle('active', i === current);
      });
    }

    function startAuto() {
      autoTimer = setInterval(() => goTo(current + 1), 5000);
    }
    function stopAuto() { clearInterval(autoTimer); }

    document.getElementById('helpPrev').addEventListener('click', () => { stopAuto(); goTo(current - 1); startAuto(); });
    document.getElementById('helpNext').addEventListener('click', () => { stopAuto(); goTo(current + 1); startAuto(); });

    startAuto();
  })();
  </script>
</section>
