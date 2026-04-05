const $ = (sel) => document.querySelector(sel);
const apiInput = $("#apiBase");
const statusEl = $("#status");
const componentsList = $("#componentsList");
const presetSelect = $("#presetSelect");
const svg = $("#canvas");
const canvasWrap = $("#canvasWrap");

let catalog = null;
let presets = null;

 
const externalSvgCache = new Map();
 
const COMPONENTS_BASE = (() => {
  const { origin, pathname } = window.location;
  const m = pathname.match(/^(.*\/PRELAB)\/lab\//i);
  return m ? `${origin}${m[1]}/components/` : `${origin}/components/`;
})();
 
const COMPONENT_BASE_CANDIDATES = [
  COMPONENTS_BASE,
  '../components/',
  './components/',
  '/components/'
];

 
function buildCandidatePaths(filename, ext) {
  const raw = filename?.replace(/\.(svg|png)$/i, '') || '';
  const encoded = encodeURIComponent(raw);
  const variants = [raw, encoded];
  const uniq = [...new Set(variants)];
  const paths = [];
  COMPONENT_BASE_CANDIDATES.forEach(base => {
    uniq.forEach(v => paths.push(`${base}${v}.${ext}`));
  });
  return paths;
}

 
function sanitizeExternalSvg(svgContent) {
  try {
    const parser = new DOMParser();
    const doc = parser.parseFromString(svgContent, 'image/svg+xml');
    const svgEl = doc.documentElement;
     
    doc.querySelectorAll('[transform]').forEach(el => el.removeAttribute('transform'));
     
    const w = parseFloat(svgEl.getAttribute('width')) || 100;
    const h = parseFloat(svgEl.getAttribute('height')) || 100;
    if (!svgEl.getAttribute('viewBox')) {
      svgEl.setAttribute('viewBox', `0 0 ${w} ${h}`);
    }
     
    svgEl.setAttribute('overflow', 'visible');
    svgEl.style.overflow = 'visible';
     
    svgEl.removeAttribute('width');
    svgEl.removeAttribute('height');
    return new XMLSerializer().serializeToString(svgEl);
  } catch (e) {
    console.warn('Sanitize SVG failed:', e);
    return svgContent;
  }
}

async function loadExternalSvg(filename) {
  if (externalSvgCache.has(filename)) return externalSvgCache.get(filename);
  const tryUrls = buildCandidatePaths(filename, 'svg');
  for (const url of tryUrls) {
    try {
      const response = await fetch(url, { mode: 'cors' });
      if (!response.ok) { console.warn(`SVG fetch failed ${url}: ${response.status}`); continue; }
      const raw = await response.text();
      const cleaned = sanitizeExternalSvg(raw);
      externalSvgCache.set(filename, cleaned);
      return cleaned;
    } catch (error) {
      console.warn(`SVG fetch error ${url}:`, error);
    }
  }
  console.error(`Nenalezeno SVG pro "${filename}" v cestách:`, tryUrls);
  return null;
}

 
function toggleLightMode() {
  const root = document.documentElement;
  const isCurrentlyLight = root.classList.contains('light-mode');
  
  if (isCurrentlyLight) {
    root.classList.remove('light-mode');
  } else {
    root.classList.add('light-mode');
  }
  
   
  if (typeof updateAllTextColors === 'function') {
    updateAllTextColors();
  }
  
   
  updateModeToggleSwitch();
  
   
  localStorage.setItem('darkMode', isCurrentlyLight ? 'true' : 'false');
}

 
function updateModeToggleSwitch() {
  const toggle = document.getElementById('modeToggle');
  const isLightMode = document.documentElement.classList.contains('light-mode');
  
  if (toggle) {
    if (isLightMode) {
      toggle.classList.add('active');
      toggle.title = 'Přepnout na tmavý režim';
    } else {
      toggle.classList.remove('active');
      toggle.title = 'Přepnout na světlý režim';
    }
  }
}

 
const flaskTile = $("#flaskTile");
const knowledgeEl = $("#knowledgeContent");

 
let compIconMap = new Map();

 
function normalizeSvgSize(svg, size = 36) {
  if (!svg || typeof svg !== "string") return null;
  const s = svg.trim();
  if (!s.startsWith("<svg")) return null;
  if (s.includes("width=") || s.includes("height=")) return s;
  return s.replace("<svg", `<svg width="${size}" height="${size}"`);
}

function iconFromComponent(c, size = 36) {
   
  if (c.component_source === 'external') {
    const baseName = (c.thumbnail_file || c.component_file || c.id || '').replace(/\.png$/i, '');
    const candidates = buildCandidatePaths(baseName, 'png');
    const srcAttr = candidates.map(u => `this.src='${u}'`).join(';') + ';this.onerror=null';
    return `<img src="${candidates[0]}" alt="${c.name}" style="max-width:${size}px;max-height:${size}px;object-fit:contain;" onerror="${srcAttr}"/>`;
  }
  
   
  if (c.component_svg_template && c.type === 'modular') {
    let previewSVG = '';
    
    if (c.id === 'random_test') {
      previewSVG = generateBeakerSVG(60, 80, {liquid_color: '#53a3d5', liquid_opacity: 0.6, liquid_level: 50});
      return `<svg viewBox="0 0 60 80" width="${size}" height="${size}" preserveAspectRatio="xMidYMid meet">${previewSVG}</svg>`;
    } else if (c.id === 'graduated_cylinder') {
      previewSVG = generateGraduatedCylinderSVG(30, 90, {liquid_color: '#53a3d5', liquid_opacity: 0.6, liquid_level: 60});
      return `<svg viewBox="0 0 30 90" width="${size}" height="${size}" preserveAspectRatio="xMidYMid meet">${previewSVG}</svg>`;
    } else if (c.id === 'chemical_bath') {
      previewSVG = generateChemicalBathSVG(80, 40, {liquid_color: '#53a3d5', liquid_opacity: 0.6, liquid_level: 40});
      return `<svg viewBox="0 0 80 40" width="${size}" height="${size}" preserveAspectRatio="xMidYMid meet">${previewSVG}</svg>`;
    }
  }
  
   
  if (c.component_svg && !c.component_svg_template) {
    return `<svg viewBox="-45 -35 90 70" width="${size}" height="${size}">${c.component_svg}</svg>`;
  }
  
   
  const raw =
    c.icon || c.iconSvg || c.svg ||
    (c.meta && (c.meta.icon || c.meta.iconSvg)) ||
    null;
  const norm = normalizeSvgSize(raw, size);
   
  return norm || getIconSVG(c.type, size);
}

 
function getIconSVG(type, size = 42) {
  const color = "currentColor";
  if ((type || "").toLowerCase() === "flask") {
    return `<svg viewBox="0 0 24 24" width="${size}" height="${size}" fill="none" stroke="${color}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 2h6v2h-1v5.3l4.8 7.7c.6 1-.1 2.3-1.3 2.3H6.5c-1.2 0-1.9-1.3-1.3-2.3L10 9.3V4H9z"/><path d="M7.5 15.8h9" /><path d="M7.5 16.2c.9 1.8 2.2 2.8 4.5 2.8s3.6-1 4.5-2.8" fill="${color}" opacity=".18" stroke="none"/></svg>`;
  }
  if ((type || "").toLowerCase() === "modular") {
    return `<svg viewBox="0 0 24 24" width="${size}" height="${size}" fill="#fbbf24" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13,2 3,14 12,14 11,22 21,10 12,10"/></svg>`;
  }
  return `<svg viewBox="0 0 24 24" width="${size}" height="${size}" fill="none" stroke="${color}" stroke-width="1.7"><circle cx="12" cy="12" r="8"/></svg>`;
}

function updateKnowledgeBox(type, label, svgMarkup, comp) {
  if (!knowledgeEl) return;
  const compName = comp?.name || label || (type||"Komponenta");
  const compType = comp?.type || type || "";
  const noteShort = comp?.note_short || comp?.noteShort || "";
  const compId = comp?.id || "";
  
  knowledgeEl.innerHTML = `
    <div style="line-height:1.6; padding: 4px;">
      <div style="font-weight:700; font-size:16px; color:#1e293b; margin-bottom:8px;">${compName}</div>
      <div style="color:#64748b; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:12px;">
        ${compType}
      </div>
      ${noteShort ? `<div style="color:#475569; font-size:12px; line-height:1.5; margin-bottom:16px;">${noteShort}</div>` : ''}
      ${compId ? `<div style="text-align:center;">
        <button onclick="window.location.href='./information.php?id=${encodeURIComponent(compId)}'" 
          style="width:100%; padding:10px 16px; border-radius:8px; border:none; background:#1a1a1a; color:#fff; cursor:pointer; font-size:13px; font-weight:600; transition:all 0.2s; display:flex; align-items:center; justify-content:center; gap:8px;">
          <i class="fas fa-info-circle"></i>
          Více informací
        </button>
      </div>` : ''}
    </div>
  `;
}

 
function renderFlaskGrid() {
  if (!catalog) return;
  const flasks = (catalog.components || []).filter(c => ["flask", "beaker"].includes((c.type || "").toLowerCase()));
  componentsList.innerHTML = "";
  flasks.forEach(c => {
    const li = document.createElement("li");
    const icon = iconFromComponent(c, 64);
    li.className = "comp-card";
     
    li.innerHTML = icon;
    li.addEventListener("click", () => addComponentInstance(c));
    li.addEventListener("mouseenter", () => updateKnowledgeBox(c.type, c.name, icon, c));
    componentsList.appendChild(li);
  });
}

 
function renderModularGrid() {
  if (!catalog) return;
  const modularComponents = (catalog.components || []).filter(c => (c.type || "").toLowerCase() === "modular");
  const modularComponentsList = $("#modularComponentsList");
  if (!modularComponentsList) return;
  
  modularComponentsList.innerHTML = "";
  modularComponents.forEach(c => {
    const li = document.createElement("li");
    const icon = iconFromComponent(c, 64);
    li.className = "comp-card";
     
    li.innerHTML = icon;
    li.addEventListener("click", () => addComponentInstance(c));
    li.addEventListener("mouseenter", () => updateKnowledgeBox(c.type, c.name, icon, c));
    modularComponentsList.appendChild(li);
  });
}

 
function renderInstrumentsGrid() {
  if (!catalog) return;
  const instruments = (catalog.components || []).filter(c => (c.type || "").toLowerCase() === "instrument");
  const instrumentsList = $("#instrumentsList");
  if (!instrumentsList) return;
  
  instrumentsList.innerHTML = "";
  instruments.forEach(c => {
    const li = document.createElement("li");
    li.className = "comp-card";
    li.setAttribute("data-comp-type", c.type || "");
    li.setAttribute("data-comp-id", c.id || "");
    const icon = compIconMap.get(c.id) || iconFromComponent(c, 64);
     
    li.innerHTML = icon;
    li.addEventListener("mouseenter", () => updateKnowledgeBox(c.type || "", c.name || c.id, compIconMap.get(c.id) || iconFromComponent(c, 64), c));
    li.addEventListener("click", () => addComponentInstance(c));
    instrumentsList.appendChild(li);
  });
}

 
function renderConnectorsGrid() {
  if (!catalog) return;
  const connectors = (catalog.components || []).filter(c => (c.type || "").toLowerCase() === "connector");
  const connectorsList = $("#connectorsList");
  if (!connectorsList) return;
  
  connectorsList.innerHTML = "";
  connectors.forEach(c => {
    const li = document.createElement("li");
    li.className = "comp-card";
    li.setAttribute("data-comp-type", c.type || "");
    li.setAttribute("data-comp-id", c.id || "");
    const icon = compIconMap.get(c.id) || iconFromComponent(c, 64);
     
    li.innerHTML = icon;
    li.addEventListener("mouseenter", () => updateKnowledgeBox(c.type || "", c.name || c.id, compIconMap.get(c.id) || iconFromComponent(c, 64), c));
    li.addEventListener("click", () => addComponentInstance(c));
    connectorsList.appendChild(li);
  });
}

 
function renderUncategorizedGrid() {
  if (!catalog) return;
  const uncategorizedComponents = (catalog.components || []).filter(c => 
    (c.type || "").toLowerCase() === "uncategorized" || 
    c.component_source === "external"
  );
  const uncategorizedList = $("#uncategorizedList");
  if (!uncategorizedList) return;
  
  uncategorizedList.innerHTML = "";
  uncategorizedComponents.forEach(c => {
    const li = document.createElement("li");
    const icon = iconFromComponent(c, 64);
    li.className = "comp-card";
    li.innerHTML = icon;
    li.addEventListener("click", () => addComponentInstance(c));
    li.addEventListener("mouseenter", () => updateKnowledgeBox(c.type, c.name, icon, c));
    uncategorizedList.appendChild(li);
  });
}

 
function tileFlaskMarkup() {
  return `
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M9 2h6v2h-1v5.3l4.8 7.7c.6 1-.1 2.3-1.3 2.3H6.5c-1.2 0-1.9-1.3-1.3-2.3L10 9.3V4H9z"/>
      <path d="M7.5 15.8h9m-8 2.2c.9.8 1.9 1.2 3.5 1.2s2.6-.4 3.5-1.2" opacity=".25" fill="currentColor" stroke="none"/>
    </svg>
    <strong>Baňky</strong>
  `;
}
function tileBackMarkup() {
  return `
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
    </svg>
    <strong>Zpět</strong>
  `;
}

function tileBackMarkupYellow() {
  return `
    <svg viewBox="0 0 24 24" fill="none" stroke="#fbbf24" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
    </svg>
    <strong>Zpět</strong>
  `;
}

function tileBackMarkupPurple() {
  return `
    <svg viewBox="0 0 24 24" fill="none" stroke="#a855f7" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
    </svg>
    <strong>Zpět</strong>
  `;
}

function tileBackMarkupOrange() {
  return `
    <svg viewBox="0 0 24 24" fill="none" stroke="#f97316" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
    </svg>
    <strong>Zpět</strong>
  `;
}

 
if (flaskTile) {
  const setTileMode = (open) => {
    componentsList.hidden = !open;
    componentsList.style.display = open ? "grid" : "none";
    flaskTile.setAttribute("aria-expanded", String(open));
    flaskTile.setAttribute("title", open ? "Zpět" : "Zobrazit baňky");
    flaskTile.innerHTML = open ? tileBackMarkup() : tileFlaskMarkup();
    
     
    const modularTile = $("#modularTile");
    const instrumentsTile = $("#instrumentsTile");
    const connectorsTile = $("#connectorsTile");
    const uncategorizedTile = $("#uncategorizedTile");
    if (modularTile) modularTile.style.display = open ? "none" : "flex";
    if (instrumentsTile) instrumentsTile.style.display = open ? "none" : "flex";
    if (connectorsTile) connectorsTile.style.display = open ? "none" : "flex";
    if (uncategorizedTile) uncategorizedTile.style.display = open ? "none" : "flex";
    
    if (open && componentsList.childElementCount === 0) renderFlaskGrid();
  };
   
  setTileMode(false);

  const toggle = () => {
    const isHidden = componentsList.hasAttribute("hidden") || componentsList.style.display === "none";
     
    setTileMode(isHidden);
  };

  flaskTile.addEventListener("click", toggle);
  flaskTile.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); toggle(); }
  });
}

 
const modularTile = $("#modularTile");
const modularComponentsList = $("#modularComponentsList");
if (modularTile && modularComponentsList) {
  const setModularTileMode = (open) => {
    modularComponentsList.hidden = !open;
    modularComponentsList.style.display = open ? "grid" : "none";
    modularTile.setAttribute("aria-expanded", String(open));
    modularTile.setAttribute("title", open ? "Zpět" : "Zobrazit modulární objekty");
    modularTile.innerHTML = open ? tileBackMarkupYellow() : `
      <svg viewBox="0 0 24 24" fill="#fbbf24" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polygon points="13,2 3,14 12,14 11,22 21,10 12,10"/>
      </svg>
      <strong>Modulární objekty</strong>
    `;
    
     
    if (flaskTile) {
      flaskTile.style.display = open ? "none" : "flex";
    }
    const instrumentsTile = $("#instrumentsTile");
    const connectorsTile = $("#connectorsTile");
    const uncategorizedTile = $("#uncategorizedTile");
    if (instrumentsTile) {
      instrumentsTile.style.display = open ? "none" : "flex";
    }
    if (connectorsTile) {
      connectorsTile.style.display = open ? "none" : "flex";
    }
    if (uncategorizedTile) {
      uncategorizedTile.style.display = open ? "none" : "flex";
    }
    
    if (open && modularComponentsList.childElementCount === 0) renderModularGrid();
  };
   
  setModularTileMode(false);

  const toggleModular = () => {
    const isHidden = modularComponentsList.hasAttribute("hidden") || modularComponentsList.style.display === "none";
    setModularTileMode(isHidden);
  };

  modularTile.addEventListener("click", toggleModular);
  modularTile.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); toggleModular(); }
  });
}

 
const instrumentsTile = $("#instrumentsTile");
const instrumentsList = $("#instrumentsList");
if (instrumentsTile && instrumentsList) {
  const setInstrumentsTileMode = (open) => {
    instrumentsList.hidden = !open;
    instrumentsList.style.display = open ? "grid" : "none";
    instrumentsTile.setAttribute("aria-expanded", String(open));
    instrumentsTile.setAttribute("title", open ? "Zpět" : "Zobrazit přístroje");
    instrumentsTile.innerHTML = open ? tileBackMarkupPurple() : `
      <svg viewBox="0 0 24 24" fill="#a855f7" stroke="#9333ea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="2" y="4" width="20" height="16" rx="2"/>
        <path d="M7 8h10"/>
        <path d="M7 12h10"/>
        <path d="M7 16h6"/>
      </svg>
      <strong>Přístroje</strong>
    `;
    
     
    if (flaskTile) {
      flaskTile.style.display = open ? "none" : "flex";
    }
    const modularTile = $("#modularTile");
    const connectorsTile = $("#connectorsTile");
    const uncategorizedTile = $("#uncategorizedTile");
    if (modularTile) {
      modularTile.style.display = open ? "none" : "flex";
    }
    if (connectorsTile) {
      connectorsTile.style.display = open ? "none" : "flex";
    }
    if (uncategorizedTile) {
      uncategorizedTile.style.display = open ? "none" : "flex";
    }
    
    if (open && instrumentsList.childElementCount === 0) renderInstrumentsGrid();
  };
  setInstrumentsTileMode(false);

  const toggleInstruments = () => {
    const isHidden = instrumentsList.hasAttribute("hidden") || instrumentsList.style.display === "none";
    setInstrumentsTileMode(isHidden);
  };

  instrumentsTile.addEventListener("click", toggleInstruments);
  instrumentsTile.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); toggleInstruments(); }
  });
}

 
const connectorsTile = $("#connectorsTile");
const connectorsList = $("#connectorsList");
if (connectorsTile && connectorsList) {
  const setConnectorsTileMode = (open) => {
    connectorsList.hidden = !open;
    connectorsList.style.display = open ? "grid" : "none";
    connectorsTile.setAttribute("aria-expanded", String(open));
    connectorsTile.setAttribute("title", open ? "Zpět" : "Zobrazit konektory");
    connectorsTile.innerHTML = open ? tileBackMarkupOrange() : `
      <svg viewBox="0 0 24 24" fill="#f97316" stroke="#ea580c" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M9 12l2 2 4-4"/>
        <path d="M21 12c-1 0-3-1-3-3s2-3 3-3 3 1 3 3-2 3-3 3"/>
        <path d="M3 12c1 0 3-1 3-3s-2-3-3-3-3 1-3 3 2 3 3 3"/>
        <path d="M11 12h2"/>
      </svg>
      <strong>Konektory</strong>
    `;
    
     
    if (flaskTile) {
      flaskTile.style.display = open ? "none" : "flex";
    }
    const modularTile = $("#modularTile");
    const instrumentsTile = $("#instrumentsTile");
    const uncategorizedTile = $("#uncategorizedTile");
    if (modularTile) {
      modularTile.style.display = open ? "none" : "flex";
    }
    if (instrumentsTile) {
      instrumentsTile.style.display = open ? "none" : "flex";
    }
    if (uncategorizedTile) {
      uncategorizedTile.style.display = open ? "none" : "flex";
    }
    
    if (open && connectorsList.childElementCount === 0) renderConnectorsGrid();
  };
  setConnectorsTileMode(false);

  const toggleConnectors = () => {
    const isHidden = connectorsList.hasAttribute("hidden") || connectorsList.style.display === "none";
    setConnectorsTileMode(isHidden);
  };

  connectorsTile.addEventListener("click", toggleConnectors);
  connectorsTile.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); toggleConnectors(); }
  });
}

 
const uncategorizedTile = $("#uncategorizedTile");
const uncategorizedList = $("#uncategorizedList");
if (uncategorizedTile && uncategorizedList) {
  const tileBackMarkupGray = () => `
    <svg viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
    </svg>
    <strong>Zpět</strong>
  `;
  
  const setUncategorizedTileMode = (open) => {
    uncategorizedList.hidden = !open;
    uncategorizedList.style.display = open ? "grid" : "none";
    uncategorizedTile.setAttribute("aria-expanded", String(open));
    uncategorizedTile.setAttribute("title", open ? "Zpět" : "Zobrazit nezařazené");
    uncategorizedTile.innerHTML = open ? tileBackMarkupGray() : `
      <svg viewBox="0 0 24 24" fill="#64748b" stroke="#475569" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
        <line x1="12" y1="11" x2="12" y2="17"/>
        <line x1="9" y1="14" x2="15" y2="14"/>
      </svg>
      <strong>Nezařazeno</strong>
    `;
    
     
    if (flaskTile) flaskTile.style.display = open ? "none" : "flex";
    const modularTile = $("#modularTile");
    const instrumentsTile = $("#instrumentsTile");
    const connectorsTile = $("#connectorsTile");
    if (modularTile) modularTile.style.display = open ? "none" : "flex";
    if (instrumentsTile) instrumentsTile.style.display = open ? "none" : "flex";
    if (connectorsTile) connectorsTile.style.display = open ? "none" : "flex";
    
    if (open && uncategorizedList.childElementCount === 0) renderUncategorizedGrid();
  };
  setUncategorizedTileMode(false);

  const toggleUncategorized = () => {
    const isHidden = uncategorizedList.hasAttribute("hidden") || uncategorizedList.style.display === "none";
    setUncategorizedTileMode(isHidden);
  };

  uncategorizedTile.addEventListener("click", toggleUncategorized);
  uncategorizedTile.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); toggleUncategorized(); }
  });
}

function setStatus(msg, ok=true) {
  statusEl.textContent = msg;
  statusEl.style.color = ok ? "green" : "crimson";
}

async function getJSON(url) {
  const r = await fetch(url);
  if (!r.ok) throw new Error(`${r.status} ${r.statusText}`);
  return r.json();
}

async function postJSON(url, body) {
  const r = await fetch(url, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(body || {})
  });
  if (!r.ok) throw new Error(await r.text());
  return r.json();
}

async function validateNow() {
  try {
    const url = apiInput.value.replace(/\/$/, "") + "/validate";
     
    const res = await postJSON(url, {mode:"local"});
    setStatus("Validace OK ✔");
    console.log("VALIDATE:", res);
  } catch (e) {
    setStatus("Validace selhala ✖", false);
    showApiWarning();  
    console.error(e);
    return;  
  }
}

async function loadData() {
  try {
    const base = apiInput.value.replace(/\/$/, "");
    catalog = await getJSON(base + "/catalog");
    presets = await getJSON(base + "/presets");
    
     
    window.catalog = catalog;
    window.presets = presets;
    
    setStatus("Načteno ✔");
    hideApiWarning();  

     
    compIconMap = new Map();
    (catalog.components || []).forEach(c => {
       
      const svgMarkup = iconFromComponent(c, 36);
      if (svgMarkup) compIconMap.set(c.id, svgMarkup);
    });

    if (componentsList) { componentsList.innerHTML = ""; }
     
    const modularComponentsList = $("#modularComponentsList");
    if (modularComponentsList) { modularComponentsList.innerHTML = ""; }

     
    presetSelect.innerHTML = "";
    const list = (presets.presets || []);
    list.forEach(p => {
      const opt = document.createElement("option");
      opt.value = p.id;
      opt.textContent = p.title || p.name || p.id;
      presetSelect.appendChild(opt);
    });
     
    if (list.length > 0) {
      presetSelect.value = list[0].id;
    }
  } catch (e) {
    setStatus("Načítání selhalo ✖", false);
    showApiWarning();  
    console.error(e);
  }
}

 
const paramsContent = $("#paramsContent");
let selectedId = null;
let instanceParams = new Map();  
window.instanceParams = instanceParams;  

 
function getInstanceParams(instanceId, comp) {
  if (!instanceId || !comp) return {};
  
  const stored = instanceParams.get(instanceId) || {};
  const result = {};
  
   
  if (comp.params) {
    Object.keys(comp.params).forEach(paramName => {
      const paramDef = comp.params[paramName];
      if (typeof paramDef === 'object') {
        if (paramDef.type === 'slider') {
          result[paramName] = stored[paramName] || paramDef.default || paramDef.min || 0;
        } else if (paramDef.type === 'color') {
          result[paramName] = stored[paramName] || paramDef.default || '#53a3d5';
        } else {
          result[paramName] = stored[paramName] || paramDef.default || paramDef;
        }
      } else {
        result[paramName] = stored[paramName] || paramDef;
      }
    });
  }
  
  return result;
}

 
function updateInstanceParam(instanceId, paramName, value) {
  if (!instanceParams.has(instanceId)) {
    instanceParams.set(instanceId, {});
  }
  instanceParams.get(instanceId)[paramName] = value;
  
   
  refreshComponentInstance(instanceId);
}

 
function getCurrentRotation(instanceId) {
  const groupData = currentGroups[instanceId];
  if (!groupData || !groupData.meta || !groupData.meta.at) return 0;  
  return groupData.meta.at.rotation || 0;
}

function updateRotation(instanceId, rotation) {
  const groupData = currentGroups[instanceId];
  if (!groupData) return;
  
   
  if (!groupData.meta) groupData.meta = {};
  if (!groupData.meta.at) groupData.meta.at = { x: 0, y: 0, rotation: 0 };
  groupData.meta.at.rotation = rotation;
  
   
  const comp = catalog.components.find(c => c.id === groupData.meta.ref);
  const instanceParams = getInstanceParams(instanceId, comp);
  let centerX = 0, centerY = 0;
  
   
  const group = groupData.groupEl;
  if (group) {
    const x = groupData.meta.at.x || 0;
    const y = groupData.meta.at.y || 0;
    
     
    const snappedX = Math.round(x / GRID) * GRID;
    const snappedY = Math.round(y / GRID) * GRID;
    
     
    groupData.meta.at.x = snappedX;
    groupData.meta.at.y = snappedY;
    
     
    try {
      group.setAttribute('transform', `translate(${snappedX},${snappedY})`);
      const svgContent = group.querySelector('.comp.svg-content, .comp');
      const bboxTarget = svgContent || group;
      const bbox = bboxTarget.getBBox();
      const scale = parseFloat(group.getAttribute('data-scale') || '1');
      if (svgContent && svgContent.tagName.toLowerCase() !== 'svg') {
        centerX = (bbox.x + bbox.width / 2) * scale;
        centerY = (bbox.y + bbox.height / 2) * scale;
      } else if (bbox.width === 0 && bbox.height === 0 && svgContent) {
        const w = parseFloat(svgContent.getAttribute('width')) || 0;
        const h = parseFloat(svgContent.getAttribute('height')) || 0;
        centerX = w / 2;
        centerY = h / 2;
      } else {
        centerX = bbox.x + bbox.width / 2;
        centerY = bbox.y + bbox.height / 2;
      }
    } catch(e) {
       
      if (comp && comp.component_svg_template && comp.type === 'modular') {
        centerX = (instanceParams.width || 200) / 2;
        centerY = (instanceParams.height || 250) / 2;
      }
    }
    
    group.setAttribute('transform', `translate(${snappedX},${snappedY}) rotate(${rotation} ${centerX} ${centerY})`);
  }
}

 
function refreshComponentInstance(instanceId) {
  const groupData = currentGroups[instanceId];
  if (!groupData) return;
  
  const comp = catalog.components.find(c => c.id === groupData.meta.ref);
  if (!comp) return;
  
   
  if (comp.component_source === 'external') {
    const params = getInstanceParams(instanceId, comp);
    updateExternalComponentScale(instanceId, params.scale_factor || 1.0);
    return;
  }
  
  const oldGroup = groupData.groupEl;
  const transform = oldGroup.getAttribute('transform');
  const parent = oldGroup.parentNode;
  
   
  parent.removeChild(oldGroup);
  
   
  const position = groupData.meta.at;
  const newGroup = drawComponent(comp, position, instanceId);
   
  
   
  currentGroups[instanceId].groupEl = newGroup;
  
  updateConnections();
}

 
function updateExternalComponentScale(instanceId, newScale) {
  const groupData = currentGroups[instanceId];
  if (!groupData) return;
  
  const scaleWrapper = groupData.groupEl.querySelector('.scale-wrapper');
  if (scaleWrapper) {
    scaleWrapper.setAttribute('transform', `scale(${newScale})`);
    scaleWrapper.setAttribute('data-scale', newScale);
  }
}

function renderParamsForSelection() {
  if (!selectedId || !paramsContent) {
    if (paramsContent) paramsContent.innerHTML = '<p style="color:#94a3b8;text-align:center;padding:40px 20px;">Vyberte komponentu pro zobrazení parametrů</p>';
    return;
  }

  const groupData = currentGroups[selectedId];
  if (!groupData) {
    paramsContent.innerHTML = '<p style="color:#ef4444;text-align:center;padding:20px;">Komponenta nenalezena</p>';
    return;
  }

   
  if (selectedId.startsWith('text_') && window.textInstances) {
    const textData = window.textInstances.get(selectedId);
    if (textData) {
      paramsContent.innerHTML = `
        <div style="padding: 8px;">
          <h6 style="margin: 0 0 16px 0; font-weight: 700; color: #1e293b;">Editace textu</h6>
          
          <div style="margin-bottom: 16px;">
            <label style="display: block; font-weight: 600; font-size: 13px; color: #475569; margin-bottom: 6px;">
              Text:
            </label>
            <textarea 
              id="text_content"
              style="width: 100%; min-height: 60px; padding: 10px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 14px; font-family: Inter, sans-serif; resize: vertical;"
              placeholder="Zadejte text..."
            >${textData.text}</textarea>
          </div>
          
          <div style="margin-bottom: 16px;">
            <label style="display: block; font-weight: 600; font-size: 13px; color: #475569; margin-bottom: 6px;">
              Velikost: <span id="fontSize_label">${textData.fontSize}px</span>
            </label>
            <input 
              type="range" 
              id="text_fontSize"
              min="8" 
              max="72" 
              step="2" 
              value="${textData.fontSize}"
              style="width: 100%; accent-color: #1a73e8;"
            />
          </div>
          
          <div style="margin-bottom: 16px;">
            <label style="display: block; font-weight: 600; font-size: 13px; color: #475569; margin-bottom: 6px;">
              Barva:
            </label>
            <input 
              type="color" 
              id="text_color"
              value="${textData.color || '#1e293b'}"
              style="width: 100%; height: 40px; border: 1px solid #e2e8f0; border-radius: 8px; cursor: pointer;"
            />
          </div>
          
          <div style="display: flex; gap: 8px; margin-bottom: 16px;">
            <button id="text_bold" style="flex: 1; padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; background: ${textData.bold ? '#1a73e8' : 'white'}; color: ${textData.bold ? 'white' : '#1e293b'}; cursor: pointer; font-weight: bold; transition: all 0.2s;">
              <i class="fas fa-bold"></i> B
            </button>
            <button id="text_italic" style="flex: 1; padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; background: ${textData.italic ? '#1a73e8' : 'white'}; color: ${textData.italic ? 'white' : '#1e293b'}; cursor: pointer; font-style: italic; transition: all 0.2s;">
              <i class="fas fa-italic"></i> I
            </button>
            <button id="text_underline" style="flex: 1; padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; background: ${textData.underline ? '#1a73e8' : 'white'}; color: ${textData.underline ? 'white' : '#1e293b'}; cursor: pointer; text-decoration: underline; transition: all 0.2s;">
              <i class="fas fa-underline"></i> U
            </button>
          </div>
        </div>
      `;
      
       
      const textInput = document.getElementById('text_content');
      const fontSizeSlider = document.getElementById('text_fontSize');
      const fontSizeLabel = document.getElementById('fontSize_label');
      const colorInput = document.getElementById('text_color');
      const boldBtn = document.getElementById('text_bold');
      const italicBtn = document.getElementById('text_italic');
      const underlineBtn = document.getElementById('text_underline');
      
      if (textInput) {
        textInput.addEventListener('input', (e) => {
          if (window.updateTextObject) {
            window.updateTextObject(selectedId, { text: e.target.value });
          }
        });
      }
      
      if (fontSizeSlider && fontSizeLabel) {
        fontSizeSlider.addEventListener('input', (e) => {
          const newSize = parseInt(e.target.value);
          fontSizeLabel.textContent = `${newSize}px`;
          if (window.updateTextObject) {
            window.updateTextObject(selectedId, { fontSize: newSize });
          }
        });
      }
      
      if (colorInput) {
        colorInput.addEventListener('input', (e) => {
          if (window.updateTextObject) {
            window.updateTextObject(selectedId, { color: e.target.value });
          }
        });
      }
      
      if (boldBtn) {
        boldBtn.addEventListener('click', () => {
          const newBold = !textData.bold;
          if (window.updateTextObject) {
            window.updateTextObject(selectedId, { bold: newBold });
          }
          boldBtn.style.background = newBold ? '#1a73e8' : 'white';
          boldBtn.style.color = newBold ? 'white' : '#1e293b';
        });
      }
      
      if (italicBtn) {
        italicBtn.addEventListener('click', () => {
          const newItalic = !textData.italic;
          if (window.updateTextObject) {
            window.updateTextObject(selectedId, { italic: newItalic });
          }
          italicBtn.style.background = newItalic ? '#1a73e8' : 'white';
          italicBtn.style.color = newItalic ? 'white' : '#1e293b';
        });
      }
      
      if (underlineBtn) {
        underlineBtn.addEventListener('click', () => {
          const newUnderline = !textData.underline;
          if (window.updateTextObject) {
            window.updateTextObject(selectedId, { underline: newUnderline });
          }
          underlineBtn.style.background = newUnderline ? '#1a73e8' : 'white';
          underlineBtn.style.color = newUnderline ? 'white' : '#1e293b';
        });
      }
      
      return;
    }
  }

   
  const comp = groupData ? catalog.components.find(c => c.id === groupData.meta.ref) : null;
  const currentParams = getInstanceParams(selectedId, comp);

  let parametersHTML = '';
  
   
  if (comp && comp.params) {
    Object.keys(comp.params).forEach(paramName => {
      const paramDef = comp.params[paramName];
      if (typeof paramDef === 'object') {
        if (paramDef.type === 'slider') {
          const currentValue = currentParams[paramName] || paramDef.default || paramDef.min || 0;
          parametersHTML += `
            <div style="margin-bottom: 15px;">
              <label style="display: block; font-weight: bold; margin-bottom: 5px; color: var(--text);">
                ${paramDef.label || paramName}: ${currentValue}${paramDef.unit || ''}
              </label>
              <input 
                type="range" 
                id="slider_${paramName}"
                min="${paramDef.min || 0}" 
                max="${paramDef.max || 100}" 
                step="${paramDef.step || 1}" 
                value="${currentValue}"
                style="width: 100%; accent-color: var(--accent); background: var(--background);"
              />
            </div>`;
        } else if (paramDef.type === 'color') {
          const currentValue = currentParams[paramName] || paramDef.default || '#3B82F6';
          parametersHTML += `
            <div style="margin-bottom: 15px;">
              <label style="display: block; font-weight: bold; margin-bottom: 5px; color: var(--text);">
                ${paramDef.label || paramName}
              </label>
              <div style="display: flex; align-items: center; gap: 8px;">
                <input 
                  type="color" 
                  id="color_${paramName}"
                  value="${currentValue}"
                  style="width: 50px; height: 30px; border: 1px solid var(--muted); border-radius: 6px; cursor: pointer;"
                />
                <span id="color_value_${paramName}" style="color: var(--text); font-family: monospace; font-size: 12px;">${currentValue}</span>
              </div>
            </div>`;
        }
      }
    });
  }

   
  const currentRotation = getCurrentRotation(selectedId);
  const rotationHTML = `
    <div style="margin-bottom: 15px;">
      <label style="display: block; font-weight: bold; margin-bottom: 5px; color: var(--text);">
        Rotace: ${currentRotation}°
      </label>
      <div style="display: flex; align-items: center; gap: 8px;">
        <button id="rotateLeft" style="padding: 6px 10px; border-radius: 6px; border: 1px solid var(--muted); background: var(--panel); color: var(--text); cursor: pointer; font-size: 12px; font-weight: bold;">
          -15°
        </button>
        <input 
          type="range" 
          id="slider_rotation"
          min="0" 
          max="360" 
          step="15" 
          value="${currentRotation}"
          style="flex: 1; accent-color: var(--accent);"
        />
        <button id="rotateRight" style="padding: 6px 10px; border-radius: 6px; border: 1px solid var(--muted); background: var(--panel); color: var(--text); cursor: pointer; font-size: 12px; font-weight: bold;">
          +15°
        </button>
      </div>
    </div>`;

  paramsContent.innerHTML = `
    ${parametersHTML}
    ${rotationHTML}
    <button id="btnDeleteSel" style="width:100%;padding:10px;border-radius:8px;border:1px solid #0ea5e9;background:#0ea5e9;color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;margin-top:15px">
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M3 6h18"/>
        <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
        <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2H8z"/>
        <line x1="10" y1="11" x2="10" y2="17"/>
        <line x1="14" y1="11" x2="14" y2="17"/>
      </svg>
      Smazat
    </button>`;

   
  if (comp && comp.params) {
    Object.keys(comp.params).forEach(paramName => {
      const paramDef = comp.params[paramName];
      if (typeof paramDef === 'object') {
        if (paramDef.type === 'slider') {
          const slider = document.getElementById(`slider_${paramName}`);
          const label = slider?.previousElementSibling;
          
          if (slider && label) {
            slider.addEventListener('input', (e) => {
              const newValue = parseFloat(e.target.value);
              updateInstanceParam(selectedId, paramName, newValue);
               
              label.textContent = `${paramDef.label || paramName}: ${newValue}${paramDef.unit || ''}`;
            });
          }
        } else if (paramDef.type === 'color') {
          const colorPicker = document.getElementById(`color_${paramName}`);
          const colorValue = document.getElementById(`color_value_${paramName}`);
          
          if (colorPicker && colorValue) {
            colorPicker.addEventListener('input', (e) => {
              const newColor = e.target.value;
              updateInstanceParam(selectedId, paramName, newColor);
              colorValue.textContent = newColor;
            });
          }
        }
      }
    });
  }

   
  const rotationSlider = document.getElementById('slider_rotation');
  const rotateLeftBtn = document.getElementById('rotateLeft');
  const rotateRightBtn = document.getElementById('rotateRight');
  const rotationLabel = rotationSlider?.previousElementSibling?.previousElementSibling;
  
  if (rotationSlider && rotationLabel) {
     
    rotationSlider.addEventListener('input', (e) => {
      const newRotation = parseInt(e.target.value);
      updateRotation(selectedId, newRotation);
      rotationLabel.textContent = `Rotace: ${newRotation}°`;
    });
    
     
    rotationSlider.addEventListener('change', (e) => {
      const newRotation = parseInt(e.target.value);
      updateRotation(selectedId, newRotation);
      rotationLabel.textContent = `Rotace: ${newRotation}°`;
    });
  }
  
  if (rotateLeftBtn) {
    let rotateInterval = null;
    
    const rotateLeftOnce = () => {
      const currentRot = getCurrentRotation(selectedId);
      const newRot = (currentRot - 15 + 360) % 360;
      updateRotation(selectedId, newRot);
      if (rotationSlider) rotationSlider.value = newRot;
      if (rotationLabel) rotationLabel.textContent = `Rotace: ${newRot}°`;
    };
    
    rotateLeftBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      rotateLeftOnce();
    });
    
     
    rotateLeftBtn.addEventListener('mousedown', (e) => {
      e.stopPropagation();
      rotateInterval = setInterval(rotateLeftOnce, 100);
    });
    
    rotateLeftBtn.addEventListener('mouseup', () => {
      if (rotateInterval) {
        clearInterval(rotateInterval);
        rotateInterval = null;
      }
    });
    
    rotateLeftBtn.addEventListener('mouseleave', () => {
      if (rotateInterval) {
        clearInterval(rotateInterval);
        rotateInterval = null;
      }
    });
  }
  
  if (rotateRightBtn) {
    let rotateInterval = null;
    
    const rotateRightOnce = () => {
      const currentRot = getCurrentRotation(selectedId);
      const newRot = (currentRot + 15) % 360;
      updateRotation(selectedId, newRot);
      if (rotationSlider) rotationSlider.value = newRot;
      if (rotationLabel) rotationLabel.textContent = `Rotace: ${newRot}°`;
    };
    
    rotateRightBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      rotateRightOnce();
    });
    
     
    rotateRightBtn.addEventListener('mousedown', (e) => {
      e.stopPropagation();
      rotateInterval = setInterval(rotateRightOnce, 100);
    });
    
    rotateRightBtn.addEventListener('mouseup', () => {
      if (rotateInterval) {
        clearInterval(rotateInterval);
        rotateInterval = null;
      }
    });
    
    rotateRightBtn.addEventListener('mouseleave', () => {
      if (rotateInterval) {
        clearInterval(rotateInterval);
        rotateInterval = null;
      }
    });
  }

  const btn = $("#btnDeleteSel");
  if (btn) {
    btn.addEventListener("click", (e) => {
      e.stopPropagation();
      deleteSelected();
    });
  }
}

function selectComponent(instanceId) {
  if (selectedId === instanceId) return;
   
  if (selectedId && currentGroups[selectedId]?.groupEl) {
    currentGroups[selectedId].groupEl.classList.remove("selected");
  }
  selectedId = instanceId || null;
  if (selectedId && currentGroups[selectedId]?.groupEl) {
    currentGroups[selectedId].groupEl.classList.add("selected");
  }
  renderParamsForSelection();
}

function clearSelection() {
  if (selectedId && currentGroups[selectedId]?.groupEl) {
    currentGroups[selectedId].groupEl.classList.remove("selected");
  }
  selectedId = null;
  renderParamsForSelection();
}
 
window.clearSelection = clearSelection;

function deleteSelected() {
  if (!selectedId) return;
  
   
  if (window.groupingModule?.isInGroup(selectedId)) {
    const deletedIds = window.groupingModule.deleteGroupMembers(selectedId);
    console.log(`[Delete] Smazána skupina s ${deletedIds.length} komponentami:`, deletedIds);
  } else {
     
    const groupData = currentGroups[selectedId];
    if (groupData && groupData.groupEl.getAttribute('data-comp-type') === 'text') {
      textInstances.delete(selectedId);
    }
    
    const g = currentGroups[selectedId]?.groupEl;
    if (g && g.parentNode) g.parentNode.removeChild(g);
    delete currentGroups[selectedId];
  }
  
   
  window.currentGroups = currentGroups;
  
  selectedId = null;
  renderParamsForSelection();
  updateConnections();
}

 

 
let currentPreset = null;
let currentGroups = {};  

 
window.currentGroups = currentGroups;

const GRID = 40;  
const GRID_EXTENT = 20000;  

 
const MIN_VB_WIDTH = 150;    
const MAX_VB_WIDTH = 8000;   

 
function clientToSvgPoint(clientX, clientY) {
  const pt = svg.createSVGPoint();
  pt.x = clientX; pt.y = clientY;
  return pt.matrixTransform(svg.getScreenCTM().inverse());
}

 
function drawGrid() {
   
  if (!svg) return;
  const existingPattern = svg.querySelector("#gridPattern");
  const ns = "http://www.w3.org/2000/svg";

   
  let defs = svg.querySelector("defs");
  if (!defs) {
    defs = document.createElementNS(ns, "defs");
    svg.appendChild(defs);
  }

  if (!existingPattern) {
    const pattern = document.createElementNS(ns, "pattern");
    pattern.setAttribute("id", "gridPattern");
    pattern.setAttribute("width", GRID);
    pattern.setAttribute("height", GRID);
    pattern.setAttribute("patternUnits", "userSpaceOnUse");

     
    const bg = document.createElementNS(ns, "rect");
    bg.setAttribute("width", GRID);
    bg.setAttribute("height", GRID);
    bg.setAttribute("fill", "transparent");
    pattern.appendChild(bg);

     
    const v = document.createElementNS(ns, "line");
    v.setAttribute("x1", 0.5); v.setAttribute("y1", 0.5);
    v.setAttribute("x2", 0.5); v.setAttribute("y2", GRID - 0.5);
    v.setAttribute("stroke", "rgba(0,0,0,0.08)");
    v.setAttribute("stroke-width", "1");
    pattern.appendChild(v);

     
    const h = document.createElementNS(ns, "line");
    h.setAttribute("x1", 0.5); h.setAttribute("y1", 0.5);
    h.setAttribute("x2", GRID - 0.5); h.setAttribute("y2", 0.5);
    h.setAttribute("stroke", "rgba(0,0,0,0.08)");
    h.setAttribute("stroke-width", "1");
    pattern.appendChild(h);

    defs.appendChild(pattern);
  }

   
  let bgRect = svg.querySelector("#bgRect");
  if (!bgRect) {
    bgRect = document.createElementNS(ns, "rect");
    bgRect.setAttribute("id", "bgRect");
    bgRect.setAttribute("x", -GRID_EXTENT/2);
    bgRect.setAttribute("y", -GRID_EXTENT/2);
    bgRect.setAttribute("width", GRID_EXTENT);
    bgRect.setAttribute("height", GRID_EXTENT);
    bgRect.setAttribute("fill", "url(#gridPattern)");
     
    const vp = svg.querySelector("#viewport");
    if (vp) svg.insertBefore(bgRect, vp);
    else svg.appendChild(bgRect);
  }
}

 
function clearSVG() {
   
  while (svg.firstChild) svg.removeChild(svg.firstChild);

  const vp = document.createElementNS("http://www.w3.org/2000/svg","g");
  vp.setAttribute("id","viewport");
  svg.appendChild(vp);

  drawGrid();  
}
 
window.clearSVG = clearSVG;

 
function getViewport() {
  return svg.querySelector("#viewport");
}

 
function generateBeakerSVG(width, height) {
  const strokeWidth = 3; 
  const padding = 10; 
  const cornerRadius = 15;
  const liquidLevelRatio = 0.5;
  const fixedLineSpacing = 8; 

  const innerWidth = width - 2 * padding;
  const innerHeight = height - 2 * padding;
  const leftX = padding;
  const rightX = width - padding;
  const topY = padding;
  const bottomY = height - padding;
  const liquidY = topY + innerHeight * (1 - liquidLevelRatio);

  const scaleTopMargin = innerHeight * 0.15;
  const scaleBottomMargin = cornerRadius * 1.5;
  const scaleEndY = bottomY - scaleBottomMargin;
  const scaleAreaHeight = innerHeight - scaleTopMargin - scaleBottomMargin;

  let linesSVG = '';
  if (scaleAreaHeight > 0) {
    const numLines = Math.floor(scaleAreaHeight / fixedLineSpacing);
    for (let i = 0; i <= numLines; i++) {
      const y = topY + scaleTopMargin + i * fixedLineSpacing;
      if (y > scaleEndY) break;
      const lineLength = (i % 5 === 0) ? 8 : 4;
      linesSVG += `<line x1="${rightX - strokeWidth}" y1="${y}" x2="${rightX - strokeWidth - lineLength}" y2="${y}" />`;
    }
  }

  const liquidPath = `M ${leftX + strokeWidth}, ${liquidY} L ${leftX + strokeWidth}, ${bottomY - cornerRadius} Q ${leftX + strokeWidth}, ${bottomY}, ${leftX + cornerRadius}, ${bottomY} L ${rightX - cornerRadius}, ${bottomY} Q ${rightX - strokeWidth}, ${bottomY}, ${rightX - strokeWidth}, ${bottomY - cornerRadius} L ${rightX - strokeWidth}, ${liquidY} Z`;
  
  const outlinePath = `M ${leftX}, ${topY} L ${leftX}, ${bottomY - cornerRadius} Q ${leftX}, ${bottomY}, ${leftX + cornerRadius}, ${bottomY} L ${rightX - cornerRadius}, ${bottomY} Q ${rightX}, ${bottomY}, ${rightX}, ${bottomY - cornerRadius} L ${rightX}, ${topY}`;

   
  const scaleIndicator = `<text x="${rightX + 5}" y="${topY + 15}" fill="#64748b" font-size="10" font-weight="600">mL</text>`;
  
  return `<path d="${liquidPath}" fill="#D4EFFF" /><path d="${outlinePath}" fill="none" stroke="#4D4D4D" stroke-width="${strokeWidth}" stroke-linecap="round" stroke-linejoin="round" /><g stroke="#8C8C8C" stroke-width="1.5" stroke-linecap="round">${linesSVG}</g>${scaleIndicator}`;
}

 
function generateGraduatedCylinderSVG(width, height, liquidParams = {}) {
  const strokeWidth = 3;
  const padding = 10;
  const liquidLevelRatio = (liquidParams.liquid_level || 60) / 100;
  const liquidColor = liquidParams.liquid_color || '#53a3d5';
  const liquidOpacity = liquidParams.liquid_opacity || 0.6;
  const fixedLineSpacing = 6;

  const cylinderWidth = width * 0.6;  
  const leftX = (width - cylinderWidth) / 2;
  const rightX = leftX + cylinderWidth;
  const topY = padding;
  const bottomY = height - padding;
  const liquidY = topY + (height - 2 * padding) * (1 - liquidLevelRatio);

   
  const spoutWidth = cylinderWidth * 0.3;
  const spoutHeight = 8;
  const spoutY = topY + height * 0.15;

   
  let linesSVG = '';
  const scaleAreaHeight = height - 2 * padding - 20;
  const maxLines = Math.floor(scaleAreaHeight / fixedLineSpacing);
  
  for (let i = 1; i <= maxLines; i++) {
    const isLongLine = i % 5 === 0;
    const lineLength = isLongLine ? cylinderWidth * 0.4 : cylinderWidth * 0.25;
    const lineXStart = leftX + 2;
    const lineXEnd = lineXStart + lineLength;
    const lineY = bottomY - 10 - (i * fixedLineSpacing);
    
    if (lineY > topY + 20) {
      linesSVG += `<line x1="${lineXStart}" y1="${lineY}" x2="${lineXEnd}" y2="${lineY}" />`;
    }
  }

  const liquidPath = `M ${leftX + strokeWidth/2}, ${liquidY} L ${leftX + strokeWidth/2}, ${bottomY - 5} L ${rightX - strokeWidth/2}, ${bottomY - 5} L ${rightX - strokeWidth/2}, ${liquidY} Z`;
  
  const outlinePath = `M ${leftX}, ${topY} L ${leftX}, ${bottomY} L ${rightX}, ${bottomY} L ${rightX}, ${topY}`;
  
   
  const spoutPath = `M ${rightX}, ${spoutY} L ${rightX + spoutWidth}, ${spoutY} L ${rightX + spoutWidth - 3}, ${spoutY + spoutHeight} L ${rightX}, ${spoutY + spoutHeight}`;

  return `<path d="${liquidPath}" fill="${liquidColor}" fill-opacity="${liquidOpacity}" /><path d="${outlinePath}" fill="none" stroke="#4D4D4D" stroke-width="${strokeWidth}" stroke-linecap="round" stroke-linejoin="round" /><path d="${spoutPath}" fill="none" stroke="#4D4D4D" stroke-width="${strokeWidth}" stroke-linecap="round" stroke-linejoin="round" /><g stroke="#8C8C8C" stroke-width="1.5" stroke-linecap="round">${linesSVG}</g>`;
}

 
function generateChemicalBathSVG(width, height, liquidParams = {}) {
  const strokeWidth = 3;
  const padding = 8;
  const cornerRadius = 12;
  const liquidLevelRatio = (liquidParams.liquid_level || 40) / 100;
  const liquidColor = liquidParams.liquid_color || '#53a3d5';
  const liquidOpacity = liquidParams.liquid_opacity || 0.6;
  const rimThickness = 6;

  const innerWidth = width - 2 * padding;
  const innerHeight = height - 2 * padding - rimThickness;
  const leftX = padding;
  const rightX = width - padding;
  const topY = padding + rimThickness;
  const bottomY = height - padding;
  const liquidY = topY + innerHeight * (1 - liquidLevelRatio);

   
  const rimPath = `M ${leftX - 3}, ${topY - rimThickness} L ${rightX + 3}, ${topY - rimThickness} L ${rightX}, ${topY} L ${leftX}, ${topY} Z`;
  
  const liquidPath = `M ${leftX + strokeWidth}, ${liquidY} L ${leftX + strokeWidth}, ${bottomY - cornerRadius} Q ${leftX + strokeWidth}, ${bottomY - strokeWidth}, ${leftX + cornerRadius}, ${bottomY - strokeWidth} L ${rightX - cornerRadius}, ${bottomY - strokeWidth} Q ${rightX - strokeWidth}, ${bottomY - strokeWidth}, ${rightX - strokeWidth}, ${bottomY - cornerRadius} L ${rightX - strokeWidth}, ${liquidY} Z`;
  
  const outlinePath = `M ${leftX}, ${topY} L ${leftX}, ${bottomY - cornerRadius} Q ${leftX}, ${bottomY}, ${leftX + cornerRadius}, ${bottomY} L ${rightX - cornerRadius}, ${bottomY} Q ${rightX}, ${bottomY}, ${rightX}, ${bottomY - cornerRadius} L ${rightX}, ${topY}`;

  return `<path d="${rimPath}" fill="#6B7280" stroke="#4B5563" stroke-width="2" /><path d="${liquidPath}" fill="${liquidColor}" fill-opacity="${liquidOpacity}" /><path d="${outlinePath}" fill="none" stroke="#4D4D4D" stroke-width="${strokeWidth}" stroke-linecap="round" stroke-linejoin="round" />`;
}

 
function setupComponentEventListeners(g, comp, instanceId, centerX = 0, centerY = 0) {
  g.addEventListener("click", (ev) => {
    ev.stopPropagation();
    selectComponent(g.getAttribute("data-ref"));
  });

  let dragging = false;
  let startPt = null;
  let startPos = null;
  let lastPos = null;  
  let useDockingEngine = !!window.DockingEngine;  

   
  if (useDockingEngine && comp) {
    window.DockingEngine.registerComponent(instanceId, comp);
  }

  g.addEventListener("pointerdown", (ev) => {
    ev.preventDefault();
    ev.stopPropagation();
    dragging = true;
    g.classList.add("dragging");
    g.setPointerCapture(ev.pointerId);
    startPt = clientToSvgPoint(ev.clientX, ev.clientY);
    const tf = g.getAttribute("transform") || "translate(0,0) rotate(0)";
    const m = /translate\(([-0-9.]+),\s*([-0-9.]+)\)/.exec(tf);
    startPos = m ? { x: parseFloat(m[1]), y: parseFloat(m[2]) } : { x: 0, y: 0 };
    lastPos = { ...startPos };
    
     
    if (useDockingEngine) {
      window.DockingEngine.onDragStart(instanceId);
    }
  });

  g.addEventListener("pointermove", (ev) => {
    if (!dragging) return;
    ev.preventDefault();
    const p = clientToSvgPoint(ev.clientX, ev.clientY);
    let nx = startPos.x + (p.x - startPt.x);
    let ny = startPos.y + (p.y - startPt.y);
    
     
    const dockingActive = useDockingEngine && window.DockingEngine.dragState?.nearbyConnectors?.length > 0;
    if (!dockingActive) {
      nx = Math.round(nx / GRID) * GRID;
      ny = Math.round(ny / GRID) * GRID;
    }
    
    const id = g.getAttribute("data-ref");
    let rot = 0;
    let cX = centerX, cY = centerY;
    if (id && currentGroups[id]) {
      rot = currentGroups[id].meta.at?.rotation || 0;
      const c = catalog.components.find(cc => cc.id === currentGroups[id].meta.ref);
      const params = getInstanceParams(id, c);
      if (c && c.component_svg_template && c.type === 'modular') {
        cX = (params.width || 200) / 2;
        cY = (params.height || 250) / 2;
      }
      
       
      const deltaX = nx - lastPos.x;
      const deltaY = ny - lastPos.y;
      
       
      if (window.groupingModule?.isInGroup(id) && (deltaX !== 0 || deltaY !== 0)) {
        window.groupingModule.moveGroup(id, deltaX, deltaY);
      }
      
      currentGroups[id].meta.at = { x: nx, y: ny, rotation: rot };
      lastPos = { x: nx, y: ny };
      
       
      if (useDockingEngine) {
        window.DockingEngine.onDragMove(id, { x: nx, y: ny });
      }
    }
    g.setAttribute('transform', `translate(${nx},${ny}) rotate(${rot} ${cX} ${cY})`);
    updateConnections();
  });

  g.addEventListener("pointerup", (ev) => {
    const id = g.getAttribute("data-ref");
    const finalPos = lastPos || startPos || { x: 0, y: 0 };
    
     
    if (useDockingEngine && id) {
      window.DockingEngine.onDragEnd(id, finalPos);
    }
    
    dragging = false;
    g.classList.remove("dragging");
    try { g.releasePointerCapture(ev.pointerId); } catch (e) {}
  });

  g.addEventListener("mouseenter", () => updateKnowledgeBox(comp.type || "", comp.name || comp.id, compIconMap.get(comp.id) || iconFromComponent(comp, 36), comp));
}

 
async function drawComponentAsync(comp, at, instanceId) {
  const vp = getViewport();
  if (!vp) return null;

  const g = document.createElementNS("http://www.w3.org/2000/svg","g");
  
   g.setAttribute("data-ref", instanceId || comp.id);
  g.setAttribute("data-comp-id", comp.id || "");
   g.setAttribute("data-comp-type", comp.type || "");

   
  const params = getInstanceParams(instanceId, comp);
  const scale = params.scale_factor || 1.0;
  
   
  let centerX = 0, centerY = 0;
  
   
  if (comp.component_source === 'external') {
    const externalName = comp.component_file || comp.id;
    const svgContent = await loadExternalSvg(externalName);
    if (svgContent) {
       
      const parser = new DOMParser();
      const svgDoc = parser.parseFromString(svgContent, 'image/svg+xml');
      const svgEl = svgDoc.documentElement;
      
       
      let origWidth = 100, origHeight = 100;
      const viewBox = svgEl.getAttribute('viewBox');
      if (viewBox) {
        const parts = viewBox.split(/[\s,]+/);
        if (parts.length >= 4) {
          origWidth = parseFloat(parts[2]) || 100;
          origHeight = parseFloat(parts[3]) || 100;
        }
      } else {
        origWidth = parseFloat(svgEl.getAttribute('width')) || 100;
        origHeight = parseFloat(svgEl.getAttribute('height')) || 100;
      }
      
       
      
       
      const scaleGroup = document.createElementNS("http://www.w3.org/2000/svg", "g");
      scaleGroup.setAttribute("class", "scale-wrapper");
      scaleGroup.setAttribute("data-scale", scale);
      scaleGroup.setAttribute("transform", `scale(${scale})`);
      
       
      const innerGroup = document.createElementNS("http://www.w3.org/2000/svg", "g");
      while (svgEl.firstChild) {
        innerGroup.appendChild(svgEl.firstChild);
      }
      scaleGroup.appendChild(innerGroup);
      
      g.appendChild(scaleGroup);
      vp.appendChild(g);
      
       
      const GRID = 40;
      let rawAnchorX = (origWidth / 2) * scale;
      let rawAnchorY = (origHeight / 2) * scale;
      
      try {
        const bbox = scaleGroup.getBBox();
         
        rawAnchorX = bbox.x + bbox.width / 2;
        rawAnchorY = bbox.y + bbox.height / 2;
      } catch (e) {
        console.warn('getBBox failed, using viewBox center', e);
      }
      
      const anchorX = Math.round(rawAnchorX / GRID) * GRID;
      const anchorY = Math.round(rawAnchorY / GRID) * GRID;
      
       
      centerX = rawAnchorX;
      centerY = rawAnchorY;
      const anchor = document.createElementNS("http://www.w3.org/2000/svg", "circle");
      anchor.setAttribute("cx", anchorX);
      anchor.setAttribute("cy", anchorY);
      anchor.setAttribute("r", 5);
      anchor.setAttribute("fill", "#000");
      anchor.setAttribute("stroke", "#fff");
      anchor.setAttribute("stroke-width", "1");
      anchor.setAttribute("class", "anchor-point");
      
      g.appendChild(anchor);
      
       
      const mainEl = scaleGroup.querySelector("svg") || innerGroup;
      if (mainEl) {
        mainEl.setAttribute("class", "comp");
      }
      
       
    } else {
       
      const rect = document.createElementNS("http://www.w3.org/2000/svg","rect");
      rect.setAttribute("x", 0);
      rect.setAttribute("y", 0);
      rect.setAttribute("width", 80);
      rect.setAttribute("height", 60);
      rect.setAttribute("rx", 8);
      rect.setAttribute("fill", "#ef4444");
      rect.setAttribute("stroke", "#dc2626");
      rect.setAttribute("stroke-width", "2");
      rect.setAttribute("class", "comp");
      g.appendChild(rect);
      
      const text = document.createElementNS("http://www.w3.org/2000/svg","text");
      text.setAttribute("x", 40);
      text.setAttribute("y", 35);
      text.setAttribute("text-anchor", "middle");
      text.setAttribute("fill", "#fff");
      text.setAttribute("font-size", "10");
      text.textContent = "Chyba načtení";
      g.appendChild(text);
    }
  } else if (comp.component_svg_template && comp.type === 'modular') {
     
    const width = params.width ||  200;
    const height = params.height || 250;
    centerX = width / 2;
    centerY = height / 2;
    
    let generatedSVG = '';
    let label = '';
    if (comp.id === 'random_test') {
      generatedSVG = generateBeakerSVG(width, height, params);
      label = "Modulární kádinka";
    } else if (comp.id === 'graduated_cylinder') {
      generatedSVG = generateGraduatedCylinderSVG(width, height, params);
      label = "Modulární odměrný válec";
    } else if (comp.id === 'chemical_bath') {
      generatedSVG = generateChemicalBathSVG(width, height, params);
      label = "Modulární chemická vana";
    }
    
    const svgContent = `<svg width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" xmlns="http://www.w3.org/2000/svg" aria-label="${label}">${generatedSVG}</svg>`;
    g.innerHTML = svgContent;
    
    const mainEl = g.querySelector("svg") || g.firstElementChild;
    if (mainEl) mainEl.setAttribute("class", "comp");
  } else if (comp.component_svg) {
    g.innerHTML = comp.component_svg;
    const mainEl = g.querySelector("rect") || g.querySelector("path") || g.firstElementChild;
    if (mainEl) mainEl.setAttribute("class", "comp");
  } else {
     
    const rect = document.createElementNS("http://www.w3.org/2000/svg","rect");
    rect.setAttribute("x", -40);
    rect.setAttribute("y", -30);
    rect.setAttribute("width", 80);
    rect.setAttribute("height", 60);
    rect.setAttribute("rx", 12);
    rect.setAttribute("class", "comp");
    g.appendChild(rect);
  }

   
  g.setAttribute("transform", `translate(${at.x},${at.y}) rotate(${at.rotation || 0} ${centerX} ${centerY})`);

   
  (comp.connectors || []).forEach((c, idx) => {
    const dot = document.createElementNS("http://www.w3.org/2000/svg","circle");
    let dx=0, dy=0;
    if ((c.role||"").includes("out")) dx = 40;
    else if ((c.role||"").includes("in")) dx = -40;
    else dy = idx%2===0 ? -30 : 30;
    dot.setAttribute("cx", dx);
    dot.setAttribute("cy", dy);
    dot.setAttribute("r", 4);
    dot.setAttribute("class", "conn");
    dot.setAttribute("data-conn-id", c.id);
    g.appendChild(dot);
  });

  setupComponentEventListeners(g, comp, instanceId, centerX, centerY);

  vp.appendChild(g);
  return g;
}

 
function drawComponent(comp, at, instanceId) {
   
  if (comp.component_source === 'external') {
    const vp = getViewport();
    if (!vp) return null;

    const placeholder = document.createElementNS("http://www.w3.org/2000/svg","g");
    placeholder.setAttribute("data-ref", instanceId || comp.id);
    placeholder.setAttribute("data-comp-id", comp.id || "");
    placeholder.setAttribute("data-comp-type", comp.type || "");
    placeholder.setAttribute("transform", `translate(${at.x},${at.y})`);
    placeholder.style.overflow = 'visible';
    
     
    const loadingRect = document.createElementNS("http://www.w3.org/2000/svg","rect");
    loadingRect.setAttribute("x", 0);
    loadingRect.setAttribute("y", 0);
    loadingRect.setAttribute("width", 80);
    loadingRect.setAttribute("height", 80);
    loadingRect.setAttribute("fill", "#e2e8f0");
    loadingRect.setAttribute("stroke", "#94a3b8");
    loadingRect.setAttribute("stroke-width", "2");
    loadingRect.setAttribute("stroke-dasharray", "5,5");
    loadingRect.setAttribute("rx", "8");
    placeholder.appendChild(loadingRect);
    
    const loadingText = document.createElementNS("http://www.w3.org/2000/svg","text");
    loadingText.setAttribute("x", 40);
    loadingText.setAttribute("y", 45);
    loadingText.setAttribute("text-anchor", "middle");
    loadingText.setAttribute("fill", "#64748b");
    loadingText.setAttribute("font-size", "10");
    loadingText.textContent = "Načítám...";
    placeholder.appendChild(loadingText);
    
    vp.appendChild(placeholder);
    
     
    loadExternalSvg(comp.component_file || comp.id).then(svgContent => {
      if (svgContent) {
        const params = getInstanceParams(instanceId, comp);
        const scale = params.scale_factor || 1.0;
        
         
        const parser = new DOMParser();
        const doc = parser.parseFromString(svgContent, 'image/svg+xml');
        const svgEl = doc.documentElement;
        
         
        let origWidth = 100, origHeight = 100;
        const viewBox = svgEl.getAttribute('viewBox');
        if (viewBox) {
          const parts = viewBox.split(/[\s,]+/);
          if (parts.length >= 4) {
            origWidth = parseFloat(parts[2]) || 100;
            origHeight = parseFloat(parts[3]) || 100;
          }
        } else {
          origWidth = parseFloat(svgEl.getAttribute('width')) || 100;
          origHeight = parseFloat(svgEl.getAttribute('height')) || 100;
        }
        
         
        
         
        const g = document.createElementNS("http://www.w3.org/2000/svg","g");
        g.setAttribute("data-ref", instanceId || comp.id);
        g.setAttribute("data-comp-id", comp.id || "");
        g.setAttribute("data-comp-type", comp.type || "");
        g.setAttribute("transform", `translate(${at.x},${at.y})`);
        g.style.overflow = 'visible';
        
         
        const scaleGroup = document.createElementNS("http://www.w3.org/2000/svg", "g");
        scaleGroup.setAttribute("class", "scale-wrapper");
        scaleGroup.setAttribute("data-scale", scale);
        scaleGroup.setAttribute("transform", `scale(${scale})`);
        scaleGroup.style.overflow = 'visible';
        
         
        const innerGroup = document.createElementNS("http://www.w3.org/2000/svg", "g");
        innerGroup.style.overflow = 'visible';
        while (svgEl.firstChild) {
          innerGroup.appendChild(svgEl.firstChild);
        }
        scaleGroup.appendChild(innerGroup);
        
        g.appendChild(scaleGroup);
        
         
        const GRID = 40;
        let rawAnchorX = (origWidth / 2) * scale;
        let rawAnchorY = (origHeight / 2) * scale;
        
        try {
           
          const vp = getViewport();
          if (vp) {
            vp.appendChild(g);
            const bbox = scaleGroup.getBBox();
             
            rawAnchorX = bbox.x + bbox.width / 2;
            rawAnchorY = bbox.y + bbox.height / 2;
            vp.removeChild(g);
          }
        } catch (e) {
          console.warn('getBBox failed, using viewBox center', e);
        }
        
        const anchorX = Math.round(rawAnchorX / GRID) * GRID;
        const anchorY = Math.round(rawAnchorY / GRID) * GRID;
        
         
        const centerX = rawAnchorX;
        const centerY = rawAnchorY;
        
         
        const anchor = document.createElementNS("http://www.w3.org/2000/svg", "circle");
        anchor.setAttribute("cx", anchorX);
        anchor.setAttribute("cy", anchorY);
        anchor.setAttribute("r", 5);
        anchor.setAttribute("fill", "#000");
        anchor.setAttribute("stroke", "#fff");
        anchor.setAttribute("stroke-width", "1");
        anchor.setAttribute("class", "anchor-point");
        
        g.appendChild(anchor);
        
         
        setupComponentEventListeners(g, comp, instanceId, centerX, centerY);
        
         
        if (placeholder.parentNode) {
          placeholder.parentNode.replaceChild(g, placeholder);
          if (currentGroups[instanceId]) {
            currentGroups[instanceId].groupEl = g;
          }
          updateConnections();
        }
      } else {
         
        loadingRect.setAttribute("fill", "#fecaca");
        loadingRect.setAttribute("stroke", "#ef4444");
        loadingRect.removeAttribute("stroke-dasharray");
        loadingText.setAttribute("fill", "#dc2626");
        loadingText.textContent = "Chyba SVG";
        placeholder.style.cursor = "pointer";
        placeholder.addEventListener("click", (ev) => {
          ev.stopPropagation();
          selectComponent(instanceId);
        });
      }
    });
    
    return placeholder;
  }

   
  const vp = getViewport();
  if (!vp) return null;

  const g = document.createElementNS("http://www.w3.org/2000/svg","g");
  g.setAttribute("data-ref", instanceId || comp.id);
  g.setAttribute("data-comp-id", comp.id || "");
  g.setAttribute("data-comp-type", comp.type || "");

  const params = getInstanceParams(instanceId, comp);
  let centerX = 0, centerY = 0;
  
  if (comp.component_svg_template && comp.type === 'modular') {
    const width = params.width || 200;
    const height = params.height || 250;
    centerX = width / 2;
    centerY = height / 2;
    
    let generatedSVG = '';
    let label = '';
    if (comp.id === 'random_test') {
      generatedSVG = generateBeakerSVG(width, height, params);
      label = "Modulární kádinka";
    } else if (comp.id === 'graduated_cylinder') {
      generatedSVG = generateGraduatedCylinderSVG(width, height, params);
      label = "Modulární odměrný válec";
    } else if (comp.id === 'chemical_bath') {
      generatedSVG = generateChemicalBathSVG(width, height, params);
      label = "Modulární chemická vana";
    }
    
    const svgContent = `<svg width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" xmlns="http://www.w3.org/2000/svg" aria-label="${label}">${generatedSVG}</svg>`;
    g.innerHTML = svgContent;
    
    const mainEl = g.querySelector("svg") || g.firstElementChild;
    if (mainEl) mainEl.setAttribute("class", "comp");
  } else if (comp.component_svg) {
    g.innerHTML = comp.component_svg;
    const mainEl = g.querySelector("rect") || g.querySelector("path") || g.firstElementChild;
    if (mainEl) mainEl.setAttribute("class", "comp");
  } else {
    const rect = document.createElementNS("http://www.w3.org/2000/svg","rect");
    rect.setAttribute("x", -40);
    rect.setAttribute("y", -30);
    rect.setAttribute("width", 80);
    rect.setAttribute("height", 60);
    rect.setAttribute("rx", 12);
    rect.setAttribute("class", "comp");
    g.appendChild(rect);
  }

  g.setAttribute("transform", `translate(${at.x},${at.y}) rotate(${at.rotation || 0} ${centerX} ${centerY})`);

  (comp.connectors || []).forEach((c, idx) => {
    const dot = document.createElementNS("http://www.w3.org/2000/svg","circle");
    let dx=0, dy=0;
    if ((c.role||"").includes("out")) dx = 40;
    else if ((c.role||"").includes("in")) dx = -40;
    else dy = idx%2===0 ? -30 : 30;
    dot.setAttribute("cx", dx);
    dot.setAttribute("cy", dy);
    dot.setAttribute("r", 4);
    dot.setAttribute("class", "conn");
    dot.setAttribute("data-conn-id", c.id);
    g.appendChild(dot);
  });

  setupComponentEventListeners(g, comp, instanceId, centerX, centerY);

  vp.appendChild(g);
  return g;
}

 
svg.addEventListener("click", (ev) => {
  if (ev.target && ev.target.closest && ev.target.closest("g[data-ref]")) return;
 
  clearSelection();
});

 
window.drawComponent = drawComponent;
window.drawComponentAsync = drawComponentAsync;

 
function drawConnection(fromPos, toPos) {
  const vp = getViewport();
  if (!vp) return;
  const line = document.createElementNS("http://www.w3.org/2000/svg","path");
  const d = `M ${fromPos.x} ${fromPos.y} C ${fromPos.x+40} ${fromPos.y}, ${toPos.x-40} ${toPos.y}, ${toPos.x} ${toPos.y}`;
  line.setAttribute("d", d);
  line.setAttribute("stroke", "#999");
  line.setAttribute("fill", "none");
  line.setAttribute("stroke-width", "2");
  line.setAttribute("class", "connpath");
  vp.appendChild(line);
}

 
function getConnectorScreenPos(group, connId) {
  const dot = [...group.querySelectorAll(".conn")].find(n => n.getAttribute("data-conn-id")===connId);
  if (!dot) return null;
  const pt = svg.createSVGPoint();
  pt.x = parseFloat(dot.getAttribute("cx"));
  pt.y = parseFloat(dot.getAttribute("cy"));
  const ctm = dot.getCTM();
  const p2 = pt.matrixTransform(ctm);
  return {x: p2.x, y: p2.y};
}

 
function updateConnections() {
  if (!currentPreset) return;
   
  const vp = getViewport();
  [...vp.querySelectorAll(".connpath")].forEach(n => n.remove());
  (currentPreset.connections || []).forEach(conn => {
    const [fromComp, fromConn] = conn.from.split(":");
    const [toComp, toConn] = conn.to.split(":");
    const gFrom = currentGroups[fromComp];
    const gTo   = currentGroups[toComp];
    if (!gFrom || !gTo) return;
    const p1 = getConnectorScreenPos(gFrom.groupEl, fromConn);
    const p2 = getConnectorScreenPos(gTo.groupEl, toConn);
    if (p1 && p2) drawConnection(p1, p2);
  });
}

 
function renderPreset() {
  if (!catalog || !presets) { setStatus("Načti data nejdřív", false); return; }
  const id = presetSelect.value;
  
   
  if (id.startsWith('saved_')) {
    console.log('[App] Skipping saved layout, handled by saved-layouts.js');
    return;
  }
  
  const preset = (presets.presets||[]).find(p => p.id===id);
  if (!preset) { setStatus("Preset nenalezen", false); return; }

  clearSVG();

   
  const compIndex = {};
  (catalog.components||[]).forEach(c => compIndex[c.id]=c);

   
  currentGroups = {};
  window.currentGroups = currentGroups;  
  (preset.components||[]).forEach(item => {
    const comp = compIndex[item.ref];
    if (!comp) return;

     
    const instanceId = (comp.id || "comp") + "_" + (__instanceSeq++);
    const g = drawComponent(comp, item.at, instanceId);
    currentGroups[instanceId] = { groupEl: g, meta: { ref: comp.id, at: item.at } };
  });

   
  currentPreset = preset;
  updateConnections();

   
  const vb = svg.viewBox.baseVal;
  const bounds = svg.getBBox();
  vb.x = bounds.x + bounds.width / 2 - vb.width / 2;
  vb.y = bounds.y + bounds.height / 2 - vb.height / 2;

  setStatus("Preset vykreslen ✔");
}

 
function isPositionFree(x, y, componentWidth = 80, componentHeight = 60, excludeId = null) {
  const minDistance = GRID;  
  
  for (const [id, data] of Object.entries(currentGroups)) {
    if (id === excludeId) continue;
    
    const otherPos = data.meta.at;
    const dx = Math.abs(x - otherPos.x);
    const dy = Math.abs(y - otherPos.y);
    
     
    if (dx < (componentWidth + minDistance) / 2 && dy < (componentHeight + minDistance) / 2) {
      return false;
    }
  }
  return true;
}

 
function findFreePosition(componentWidth = 80, componentHeight = 60) {
  const vb = svg.viewBox.baseVal;
  const halfW = componentWidth / 2, halfH = componentHeight / 2;
  const EDGE_PAD = GRID * 2;
  
  const minX = vb.x + halfW + EDGE_PAD;
  const maxX = vb.x + vb.width - halfW - EDGE_PAD;
  const minY = vb.y + halfH + EDGE_PAD;
  const maxY = vb.y + vb.height - halfH - EDGE_PAD;
  
   
  for (let attempts = 0; attempts < 50; attempts++) {
    let x = minX + Math.random() * (maxX - minX);
    let y = minY + Math.random() * (maxY - minY);
    
     
    x = Math.round(x / GRID) * GRID;
    y = Math.round(y / GRID) * GRID;
    
    if (isPositionFree(x, y, componentWidth, componentHeight)) {
      return { x, y };
    }
  }
  
   
  return {
    x: Math.round((vb.x + vb.width / 2) / GRID) * GRID,
    y: Math.round((vb.y + vb.height / 2) / GRID) * GRID
  };
}

 
let __instanceSeq = 1;
function addComponentInstance(comp) {
  if (!svg) return;
  if (!getViewport()) clearSVG();

   
  const position = findFreePosition(80, 60);

   
  const instanceId = (comp.id || "comp") + "_" + (__instanceSeq++);

   
  const g = drawComponent(comp, { x: position.x, y: position.y, rotation: 0 }, instanceId);
  currentGroups[instanceId] = { groupEl: g, meta: { ref: comp.id, at: { x: position.x, y: position.y, rotation: 0 } } };
  window.currentGroups = currentGroups;  

   
  updateConnections();
}

 
 
let panning = false;
let panStartClient = null;  
let panStartView = null;    
let panTarget = null;
let panRaf = null;

function clientPixelToUserDelta(pxDx, pxDy, viewWidthAtStart, viewHeightAtStart) {
   
  const userPerPixelX = viewWidthAtStart / Math.max(1, svg.clientWidth);
  const userPerPixelY = viewHeightAtStart / Math.max(1, svg.clientHeight);
   return { ux: pxDx * userPerPixelX, uy: pxDy * userPerPixelY };
}

svg.addEventListener("pointerdown", (ev) => {

  if (ev.button !== 0) return;
  if (ev.target && ev.target.closest && ev.target.closest("g[data-ref]")) return;
  ev.preventDefault();
  panning = true;
  svg.setPointerCapture(ev.pointerId);
  if (canvasWrap) canvasWrap.classList.add("panning");
  panStartClient = { x: ev.clientX, y: ev.clientY };
  const vb = svg.viewBox.baseVal;
  panStartView = { x: vb.x, y: vb.y, width: vb.width, height: vb.height };
  panTarget = { x: panStartView.x, y: panStartView.y };
});

svg.addEventListener("pointermove", (ev) => {
  if (!panning) return;
  ev.preventDefault();

  const dxPixels = ev.clientX - panStartClient.x;
  const dyPixels = ev.clientY - panStartClient.y;
  const deltaUser = clientPixelToUserDelta(dxPixels, dyPixels, panStartView.width, panStartView.height);

   
  const vb = svg.viewBox.baseVal;
  vb.x = panStartView.x - deltaUser.ux;
  vb.y = panStartView.y - deltaUser.uy;
});

svg.addEventListener("pointerup", (ev) => {
  if (!panning) return;
  panning = false;
  try { svg.releasePointerCapture(ev.pointerId); } catch(e){}
  if (canvasWrap) canvasWrap.classList.remove("panning");
  if (panRaf) { cancelAnimationFrame(panRaf); panRaf = null; }
});

svg.addEventListener("pointercancel", () => {
  panning = false;
  if (canvasWrap) canvasWrap.classList.remove("panning");
  if (panRaf) { cancelAnimationFrame(panRaf); panRaf = null; }
});

 
 
function zoomAt(factor, clientX, clientY) {
  const vb = svg.viewBox.baseVal;
  let cx, cy;
  if (typeof clientX === "number" && typeof clientY === "number") {
    const loc = clientToSvgPoint(clientX, clientY);
    cx = loc.x; cy = loc.y;
  } else {
    cx = vb.x + vb.width/2;
    cy = vb.y + vb.height/2;
  }

   
  const newW = vb.width / factor;
  const newH = vb.height / factor;

   
  const clampedW = Math.max(MIN_VB_WIDTH, Math.min(MAX_VB_WIDTH, newW));
  const actualFactor = vb.width / clampedW;
  const clampedH = vb.height / actualFactor;  

   
  const nx = cx - (cx - vb.x) / actualFactor;
  const ny = cy - (cy - vb.y) / actualFactor;

   
  vb.width = clampedW;
  vb.height = clampedH;

   
   
  const userPerPixel = vb.width / Math.max(1, svg.clientWidth);
  vb.x = Math.round(nx / userPerPixel) * userPerPixel;
  vb.y = Math.round(ny / userPerPixel) * userPerPixel;

  updateConnections();
}

const zoomInBtn = $("#zoomIn");
const zoomOutBtn = $("#zoomOut");
if (zoomInBtn) zoomInBtn.addEventListener("click", ()=> zoomAt(1.2));
if (zoomOutBtn) zoomOutBtn.addEventListener("click", ()=> zoomAt(1/1.2));

 
svg.addEventListener("wheel", (ev) => {
  ev.preventDefault();
  const delta = ev.deltaY;
  const factor = delta < 0 ? 1.08 : (1/1.08);
  zoomAt(factor, ev.clientX, ev.clientY);
}, { passive: false });

$("#btnValidate").addEventListener("click", validateNow);
$("#btnLoad").addEventListener("click", loadData);
$("#btnRender").addEventListener("click", renderPreset);

 
document.addEventListener("keydown", (ev) => {
  if (ev.target.matches("input, textarea, [contenteditable]")) return;
  
  if (ev.key === "Delete" && selectedId) {
    ev.preventDefault();
    deleteSelected();
  }
  
   
  if (selectedId && (ev.key === "ArrowLeft" || ev.key === "ArrowRight")) {
    ev.preventDefault();
    const currentRot = getCurrentRotation(selectedId);
    const newRot = ev.key === "ArrowLeft" 
      ? (currentRot - 15 + 360) % 360 
      : (currentRot + 15) % 360;
    updateRotation(selectedId, newRot);
    
     
    const rotationSlider = document.getElementById('slider_rotation');
    const rotationLabel = rotationSlider?.previousElementSibling?.previousElementSibling;
    if (rotationSlider) rotationSlider.value = newRot;
    if (rotationLabel) rotationLabel.textContent = `Rotace: ${newRot}°`;
  }
});

 
 
$("#btnExport")?.addEventListener("click", async () => {
  const svgElement = document.getElementById("canvas");
  if (!svgElement) {
    setStatus("Export selhal – SVG nebylo nalezeno", false);
    return;
  }

   
  const userName = window.prelabUserName || 'Uživatel';
  const layoutName = window.prelabLayoutName || 'Pracovní plocha';
  const layoutDescription = window.prelabLayoutDescription || '';
  const now = new Date();
  const dateStr = now.toLocaleDateString('cs-CZ', { day: 'numeric', month: 'long', year: 'numeric' });
  const timeStr = now.toLocaleTimeString('cs-CZ', { hour: '2-digit', minute: '2-digit' });

   
  const loadImage = (src) => new Promise((resolve) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => resolve(img);
    img.onerror = () => resolve(null);
    img.src = src;
  });

  const [prelabLogo] = await Promise.all([
    loadImage('../logo.png')
  ]);

  const canvas = document.createElement("canvas");
  const rect = svgElement.getBoundingClientRect();
  
   
  const headerHeight = 100;
  const footerHeight = 60;
  const sideMargin = 40;
  const topPadding = 24;
  
  canvas.width = rect.width + sideMargin * 2;
  canvas.height = rect.height + headerHeight + footerHeight + topPadding * 2;

  const ctx = canvas.getContext("2d");

   
  const bgGradient = ctx.createLinearGradient(0, 0, 0, canvas.height);
  bgGradient.addColorStop(0, "#f8fafc");
  bgGradient.addColorStop(1, "#f1f5f9");
  ctx.fillStyle = bgGradient;
  ctx.fillRect(0, 0, canvas.width, canvas.height);

   
   
  const headerGradient = ctx.createLinearGradient(0, 0, canvas.width, 0);
  headerGradient.addColorStop(0, "#667eea");
  headerGradient.addColorStop(1, "#764ba2");
  ctx.fillStyle = headerGradient;
  ctx.fillRect(0, 0, canvas.width, 6);

   
  const logoSize = 50;
  if (prelabLogo) {
    const logoY = 20;
    ctx.drawImage(prelabLogo, sideMargin, logoY, logoSize, logoSize);
  }

   
  ctx.fillStyle = "#1e293b";
  ctx.font = "bold 26px 'Segoe UI', Arial, sans-serif";
  ctx.textAlign = "left";
  const titleX = prelabLogo ? sideMargin + logoSize + 16 : sideMargin;
  ctx.fillText(layoutName, titleX, 45);

   
  if (layoutDescription) {
    ctx.fillStyle = "#64748b";
    ctx.font = "14px 'Segoe UI', Arial, sans-serif";
     
    const maxDescLen = 80;
    const shortDesc = layoutDescription.length > maxDescLen 
      ? layoutDescription.substring(0, maxDescLen) + '...' 
      : layoutDescription;
    ctx.fillText(shortDesc, titleX, 68);
  }

   
  ctx.textAlign = "right";
  ctx.fillStyle = "#94a3b8";
  ctx.font = "11px 'Segoe UI', Arial, sans-serif";
  ctx.fillText(`${dateStr} • ${timeStr}`, canvas.width - sideMargin, 32);
  
  ctx.fillStyle = "#64748b";
  ctx.font = "600 12px 'Segoe UI', Arial, sans-serif";
  ctx.fillText(`Autor: ${userName}`, canvas.width - sideMargin, 50);

   
  ctx.strokeStyle = "#e2e8f0";
  ctx.lineWidth = 1;
  ctx.beginPath();
  ctx.moveTo(sideMargin, headerHeight - 8);
  ctx.lineTo(canvas.width - sideMargin, headerHeight - 8);
  ctx.stroke();

   
  const data = new XMLSerializer().serializeToString(svgElement);
  const svgBlob = new Blob([data], { type: "image/svg+xml;charset=utf-8" });
  const url = URL.createObjectURL(svgBlob);

  const img = new Image();
  img.onload = () => {
     
    const svgBoxY = headerHeight;
    const svgBoxHeight = rect.height + topPadding * 2;
    
     
    ctx.shadowColor = 'rgba(0, 0, 0, 0.08)';
    ctx.shadowBlur = 20;
    ctx.shadowOffsetX = 0;
    ctx.shadowOffsetY = 4;
    
    ctx.fillStyle = "#ffffff";
    ctx.beginPath();
    ctx.roundRect(sideMargin - 8, svgBoxY, rect.width + 16, svgBoxHeight, 12);
    ctx.fill();
    
     
    ctx.shadowColor = 'transparent';
    ctx.shadowBlur = 0;
    ctx.shadowOffsetY = 0;

     
    ctx.strokeStyle = "#e2e8f0";
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.roundRect(sideMargin - 8, svgBoxY, rect.width + 16, svgBoxHeight, 12);
    ctx.stroke();

     
    ctx.drawImage(img, sideMargin, svgBoxY + topPadding, rect.width, rect.height);
    URL.revokeObjectURL(url);

     
    const footerY = canvas.height - footerHeight;
    
     
    ctx.strokeStyle = "#e2e8f0";
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(sideMargin, footerY + 8);
    ctx.lineTo(canvas.width - sideMargin, footerY + 8);
    ctx.stroke();

     
    ctx.textAlign = "left";
    ctx.fillStyle = "#94a3b8";
    ctx.font = "bold 11px 'Segoe UI', Arial, sans-serif";
    ctx.fillText("KITTV & KCHDCH", sideMargin, footerY + 32);

     
    ctx.textAlign = "right";
    ctx.fillStyle = "#94a3b8";
    ctx.font = "11px 'Segoe UI', Arial, sans-serif";
    ctx.fillText("KITTV & KCHDCH", canvas.width - sideMargin, footerY + 32);
    ctx.fillText("Katedra chemie a didaktiky chemie", canvas.width - sideMargin, footerY + 48);

     
    ctx.textAlign = "center";
    ctx.fillStyle = "#cbd5e1";
    ctx.font = "bold 10px 'Segoe UI', Arial, sans-serif";
    ctx.fillText("PRELAB", canvas.width / 2, footerY + 40);

    canvas.toBlob((blob) => {
      const link = document.createElement("a");
      const safeName = layoutName.replace(/[^a-z0-9áčďéěíňóřšťúůýž]/gi, '_').replace(/_+/g, '_');
      const dateFile = now.toISOString().split('T')[0];
      link.download = `PRELAB_${safeName}_${dateFile}.png`;
      link.href = URL.createObjectURL(blob);
      link.click();
      URL.revokeObjectURL(link.href);
      setStatus("Export hotov ✔", true);
    }, "image/png");
  };
  img.onerror = () => {
    setStatus("Export selhal – nelze vytvořit obrázek", false);
  };
  img.src = url;
});
$("#btnSettings")?.addEventListener("click", () => {
  setStatus("Nastavení funkce - zatím neimplementována", false);
});

 
const resetBtn = window.__prelab_ui?.resetBtn || document.getElementById('resetBtn');
if (resetBtn) {
  resetBtn.addEventListener('click', () => {
    clearSVG();
    currentPreset = null;
    currentGroups = {};
    setStatus('Reset hotov – zobrazeno pouze pozadí mřížky', true);
  });
}

 
function detectApiBaseUrl() {
  return 'https://tomekst123.synology.me:444/api';
}

 
function showApiWarning() {
   
  if (document.querySelector('.api-warning')) return;
  
  const warning = document.createElement('div');
  warning.className = 'api-warning';
  warning.innerHTML = `
    <h3>⚠️ API server není dostupný</h3>
    <p>Nepodařilo se připojit k API serveru na adrese:<br><code style="background:#0f172a;padding:4px 8px;border-radius:4px">${apiInput.value}</code></p>
    <p>Aplikace nebude fungovat správně bez připojení k API.</p>
    <div class="contact">
      📞 Kontaktujte správce:<br>
      <strong>Štěpán Tomek</strong><br>
      <a href="tel:+420777570417" style="color:white;text-decoration:none">+420 777 570 417</a>
    </div>
    <p>Zkuste obnovit stránku nebo kontaktujte správce pro řešení problému.</p>
    <div class="dev-notice">
      � Web je stále ve vývoji - mohou se vyskytnout dočasné problémy
    </div>
    <button onclick="this.parentElement.remove(); loadData();">Zkusit znovu</button>
  `;
  
   
  const canvasWrap = document.getElementById('canvasWrap');
  if (canvasWrap) {
    canvasWrap.style.position = 'relative';
    canvasWrap.appendChild(warning);
  }
}

 
function hideApiWarning() {
  const warning = document.querySelector('.api-warning');
  if (warning) {
    warning.remove();
  }
}

 
function initializeViewBox() {
  if (!svg) return;
  
  const rect = svg.getBoundingClientRect();
  const width = Math.max(rect.width, 800);
  const height = Math.max(rect.height, 400);
  
   
  svg.setAttribute("viewBox", `0 0 ${width} ${height}`);
  
   
  window.addEventListener("resize", () => {
    const newRect = svg.getBoundingClientRect();
    const newWidth = Math.max(newRect.width, 800);
    const newHeight = Math.max(newRect.height, 400);
    svg.setAttribute("viewBox", `0 0 ${newWidth} ${newHeight}`);
  });
}

 
function initializeApp() {
   
  const savedDarkMode = localStorage.getItem('darkMode');
  if (savedDarkMode === 'false') {
    document.documentElement.classList.add('light-mode');
  }
  
   
  updateModeToggleSwitch();
  
   
  if (!apiInput.value) {
    apiInput.value = detectApiBaseUrl();
  }

  initializeViewBox();
   
  clearSVG();

   
  loadData().then(() => {});
   
  if (presets && presets.presets && presets.presets.length > 0) {
    presetSelect.value = presets.presets[0].id;
  } 
}window.addEventListener("load", initializeApp);
