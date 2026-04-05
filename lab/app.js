const $ = (sel) => document.querySelector(sel);
const apiInput = $("#apiBase");
const statusEl = $("#status");
const componentsList = $("#componentsList");
const presetSelect = $("#presetSelect");
const svg = $("#canvas");
const canvasWrap = $("#canvasWrap");

let catalog = null;
let presets = null;

 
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

function iconFromComponent(c, size = 64) {
   
   
  
   
  if (c.component_svg_template && c.type === 'modular' && c.id === 'random_test') {
    const previewSVG = generateBeakerSVG(size * 2, size * 2.5);
    return `<svg viewBox="0 0 ${size * 2} ${size * 2.5}" width="${size}" height="${size}">${previewSVG}</svg>`;
  }
  
   
  const pngUrl = `../components/${c.id}.png`;
  
   
  return `<img src="${pngUrl}" alt="" style="width:100%;height:100%;object-fit:contain;" onerror="this.style.opacity='0.3'">`;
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
    <div style="line-height:1.4">
      <div style="font-weight:600;color:#1e293b;margin-bottom:6px">${compName}</div>
      <div style="color:#64748b;font-size:12px;margin-bottom:4px">Kategorie: ${compType}</div>
      ${noteShort ? `<div style="color:#475569;font-size:13px;margin-bottom:8px">${noteShort}</div>` : ''}
      ${compId ? `<button onclick="window.location.href='./information.php?id=${encodeURIComponent(compId)}'"
        style="width:100%;padding:10px 20px;border-radius:8px;border:none;background:#1a1a1a;color:#fff;cursor:pointer;font-size:13px;font-weight:600;transition:all 0.2s"
        onmouseover="this.style.background='#000';this.style.transform='translateY(-1px)';this.style.boxShadow='0 4px 12px rgba(0,0,0,0.2)'" onmouseout="this.style.background='#1a1a1a';this.style.transform='none';this.style.boxShadow='none'">
        Více informací
      </button>` : ''}
    </div>
  `;
}

 
 
function renderFlaskGrid() {
  const list = $('#flaskList');
  if (list) renderCategoryComponents('flask', list);
}

 
 
function renderModularGrid() {
  const list = $('#modularList');
  if (list) renderCategoryComponents('modular', list);
}

 
 
function renderInstrumentsGrid() {
  const list = $('#instrumentList');
  if (list) renderCategoryComponents('instrument', list);
}

 
 
function renderConnectorsGrid() {
  const list = $('#connectorList');
  if (list) renderCategoryComponents('connector', list);
}

 
 
function renderUncategorizedGrid() {
   
}

 
 
 

 
 
const TYPE_TO_CATEGORY = {
  containers: 'nadoby',    
  devices: 'pristroje',    
  measurement: 'mereni',   
  assembly: 'montaz',      
  connections: 'spoje',    
  tools: 'nastroje',       
  other: 'ostatni'         
};

 
const CATEGORY_CONFIG = {
  nadoby: { 
    name: 'Nádoby', 
    color: '#1a73e8', 
    icon: '<path d="M9 2h6v2h-1v5.3l4.8 7.7c.6 1-.1 2.3-1.3 2.3H6.5c-1.2 0-1.9-1.3-1.3-2.3L10 9.3V4H9z"/><rect x="16" y="8" width="5" height="8" rx="1" stroke-dasharray="2"/>',
    types: ['containers']
  },
  pristroje: { 
    name: 'Přístroje', 
    color: '#8b5cf6', 
    icon: '<rect x="8" y="2" width="8" height="20" rx="2"/><circle cx="12" cy="7" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>',
    types: ['devices']
  },
  mereni: { 
    name: 'Měření', 
    color: '#06b6d4', 
    icon: '<path d="M12 2v20"/><path d="M8 2c0 4 8 4 8 0"/><path d="M8 22c0-4 8-4 8 0"/><rect x="17" y="4" width="4" height="16" rx="1" stroke-dasharray="2"/>',
    types: ['measurement']
  },
  montaz: { 
    name: 'Montáž', 
    color: '#78716c', 
    icon: '<path d="M8 4h8l2 4v12H6V8l2-4z"/><rect x="9" y="2" width="6" height="3"/>',
    types: ['assembly']
  },
  spoje: { 
    name: 'Spoje', 
    color: '#f97316', 
    icon: '<circle cx="6" cy="12" r="3"/><circle cx="18" cy="12" r="3"/><path d="M9 12h6"/><path d="M4 6c0 2 4 2 8 2s8 0 8-2" stroke-dasharray="2"/>',
    types: ['connections']
  },
  nastroje: { 
    name: 'Nástroje', 
    color: '#10b981', 
    icon: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/>',
    types: ['tools']
  },
  ostatni: { 
    name: 'Ostatní', 
    color: '#f59e0b', 
    icon: '<polygon points="12,2 15,8 22,9 17,14 18,21 12,18 6,21 7,14 2,9 9,8"/>',
    types: ['other']
  }
};

 
const CATEGORY_ORDER = ['nadoby', 'pristroje', 'mereni', 'montaz', 'spoje', 'nastroje', 'ostatni'];

 
function generateDynamicCategories() {
  const container = $('#dynamicCategoriesContainer');
  if (!container || !catalog) return;
  
   
  const categoryData = {};
  (catalog.components || []).forEach(c => {
    if (c.type) {
      const categoryKey = TYPE_TO_CATEGORY[c.type.toLowerCase()] || 'ostatni';
      if (!categoryData[categoryKey]) categoryData[categoryKey] = 0;
      categoryData[categoryKey]++;
    }
  });
  
  console.log('[DynamicCategories] Aktivní sloučené kategorie:', categoryData);
  container.innerHTML = '';
  
   
  CATEGORY_ORDER.forEach(categoryKey => {
    const count = categoryData[categoryKey] || 0;
    if (count === 0) return;  
    
    const config = CATEGORY_CONFIG[categoryKey];
    if (!config) return;
    
    const tileId = `${categoryKey}Tile`;
    const listId = `${categoryKey}List`;
    
    const tile = document.createElement('div');
    tile.id = tileId;
    tile.className = 'comp-tile';
    tile.setAttribute('role', 'button');
    tile.setAttribute('tabindex', '0');
     
    tile.innerHTML = `
      <div class="tile-icon" style="background: ${config.color}">
        <svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${config.icon}</svg>
      </div>
      <strong>${config.name}</strong>
      <span class="tile-count">${count}</span>
    `;
    
    const list = document.createElement('ul');
    list.id = listId;
    list.className = 'comp-grid';
    list.hidden = true;
    
    container.appendChild(tile);
    container.appendChild(list);
    setupDynamicCategoryTile(tile, list, categoryKey, config);
  });
}

function renderCategoryComponents(categoryKey, listEl) {
  if (!catalog || !listEl) return;
  
   
  const config = CATEGORY_CONFIG[categoryKey];
  const allowedTypes = config?.types || [categoryKey];
  
   
  const components = (catalog.components || []).filter(c => {
    const compType = (c.type || '').toLowerCase();
    return allowedTypes.includes(compType);
  });
  
  listEl.innerHTML = '';
  components.forEach(c => {
    const li = document.createElement('li');
    li.className = 'comp-card';
    li.setAttribute('data-comp-type', c.type || '');
    li.setAttribute('data-comp-id', c.id || '');
    li.setAttribute('title', c.name || c.id);
    const icon = compIconMap.get(c.id) || iconFromComponent(c, 64);
    li.innerHTML = `${icon}<span>${c.name || c.id}</span>`;
    li.addEventListener('mouseenter', () => updateKnowledgeBox(c.type || '', c.name || c.id, compIconMap.get(c.id) || iconFromComponent(c, 64), c));
    li.addEventListener('click', () => addComponentInstance(c));
    listEl.appendChild(li);
  });
}

function setupDynamicCategoryTile(tile, list, type, config) {
   
  const count = tile.querySelector('.tile-count')?.textContent || '0';
  
   
  const backMarkup = `
    <div class="tile-icon" style="background: ${config.color}">
      <svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
      </svg>
    </div>
    <strong>Zpět</strong>
  `;
  const defaultMarkup = `
    <div class="tile-icon" style="background: ${config.color}">
      <svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${config.icon}</svg>
    </div>
    <strong>${config.name}</strong>
    <span class="tile-count">${count}</span>
  `;
  
  const setMode = (open) => {
    list.hidden = !open;
    list.style.display = open ? 'grid' : 'none';
    tile.innerHTML = open ? backMarkup : defaultMarkup;
    tile.classList.toggle('active', open);
    const container = $('#dynamicCategoriesContainer');
    if (container) {
      container.querySelectorAll('.comp-tile').forEach(t => {
        if (t !== tile) t.style.display = open ? 'none' : 'flex';
      });
    }
    if (open && list.childElementCount === 0) renderCategoryComponents(type, list);
  };
  
  setMode(false);
  tile.addEventListener('click', () => {
    const isHidden = list.hidden || list.style.display === 'none';
    setMode(isHidden);
  });
}

 
 
 
function initComponentSearch() {
  const searchInput = document.getElementById('componentSearch');
  if (!searchInput || !catalog) return;
  
  let searchResultsList = null;
  
  searchInput.addEventListener('input', function() {
    const query = this.value.trim().toLowerCase();
    const container = document.getElementById('dynamicCategoriesContainer');
    if (!container) return;
    
     
    if (searchResultsList) {
      searchResultsList.remove();
      searchResultsList = null;
    }
    
    if (query.length === 0) {
       
      container.querySelectorAll('.comp-tile, ul.comp-grid').forEach(el => {
        el.style.display = '';
        if (el.tagName === 'UL') el.hidden = true;
      });
      return;
    }
    
     
    container.querySelectorAll('.comp-tile[aria-expanded="true"]').forEach(t => t.click());
    
     
    container.querySelectorAll('.comp-tile, ul.comp-grid').forEach(el => {
      el.style.display = 'none';
    });
    
     
    const matches = (catalog.components || []).filter(c => {
      const name = (c.name || '').toLowerCase();
      const id = (c.id || '').toLowerCase();
      const type = (c.type || '').toLowerCase();
      return name.includes(query) || id.includes(query) || type.includes(query);
    });
    
     
    searchResultsList = document.createElement('ul');
    searchResultsList.className = 'comp-grid';
    searchResultsList.id = 'searchResults';
    searchResultsList.style.display = 'grid';
    searchResultsList.hidden = false;
    
    if (matches.length === 0) {
      const emptyLi = document.createElement('li');
      emptyLi.style.cssText = 'grid-column:1/-1;text-align:center;padding:16px;color:#94a3b8;font-size:13px;';
      emptyLi.textContent = 'Nenalezeno';
      searchResultsList.appendChild(emptyLi);
    } else {
      matches.forEach(c => {
        const li = document.createElement('li');
        li.className = 'comp-card';
        li.setAttribute('data-comp-type', c.type || '');
        li.setAttribute('data-comp-id', c.id || '');
        li.setAttribute('title', c.name || c.id);
        const icon = compIconMap.get(c.id) || iconFromComponent(c, 64);
        li.innerHTML = `${icon}<span>${c.name || c.id}</span>`;
        li.addEventListener('mouseenter', () => updateKnowledgeBox(c.type || '', c.name || c.id, compIconMap.get(c.id) || iconFromComponent(c, 64), c));
        li.addEventListener('click', () => addComponentInstance(c));
        searchResultsList.appendChild(li);
      });
    }
    
    container.appendChild(searchResultsList);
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

 
if (flaskTile) {
  const setTileMode = (open) => {
    componentsList.hidden = !open;
    componentsList.style.display = open ? "grid" : "none";
    flaskTile.setAttribute("aria-expanded", String(open));
    flaskTile.setAttribute("title", open ? "Zpět" : "Zobrazit baňky");
    flaskTile.innerHTML = open ? tileBackMarkup() : tileFlaskMarkup();
    
     
    const otherTiles = ['modularTile', 'instrumentsTile', 'connectorsTile', 'uncategorizedTile'];
    otherTiles.forEach(id => {
      const tile = $(`#${id}`);
      if (tile) tile.style.display = open ? "none" : "flex";
    });
    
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
    
     
    const otherTiles = ['flaskTile', 'instrumentsTile', 'connectorsTile', 'uncategorizedTile'];
    otherTiles.forEach(id => {
      const tile = $(`#${id}`);
      if (tile) tile.style.display = open ? "none" : "flex";
    });
    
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

 
function setupCategoryTile(tileId, listId, renderFn, color, defaultIcon, categoryName) {
  const tile = $(`#${tileId}`);
  const list = $(`#${listId}`);
  if (!tile || !list) {
    console.warn(`setupCategoryTile: Nelze najít ${tileId} nebo ${listId}`);
    return;
  }
  
  console.log(`setupCategoryTile: Nastavuji ${tileId}`);
  
  const backMarkup = `
    <svg viewBox="0 0 24 24" fill="none" stroke="${color}" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M15 6l-6 6 6 6"/><path d="M9 12h10" opacity=".5"/>
    </svg>
    <strong>Zpět</strong>
  `;
  
  const setMode = (open) => {
    list.hidden = !open;
    list.style.display = open ? "grid" : "none";
    tile.setAttribute("aria-expanded", String(open));
    tile.setAttribute("title", open ? "Zpět" : `Zobrazit ${categoryName}`);
    tile.innerHTML = open ? backMarkup : defaultIcon;
    
     
    const allTiles = ['flaskTile', 'modularTile', 'instrumentsTile', 'connectorsTile', 'uncategorizedTile'];
    allTiles.forEach(id => {
      if (id !== tileId) {
        const otherTile = $(`#${id}`);
        if (otherTile) otherTile.style.display = open ? "none" : "flex";
      }
    });
    
    if (open && list.childElementCount === 0) renderFn();
  };
  
  setMode(false);
  
  const toggle = () => {
    const isHidden = list.hasAttribute("hidden") || list.style.display === "none";
    setMode(isHidden);
  };
  
  tile.addEventListener("click", toggle);
  tile.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); toggle(); }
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
    
     
    let catalogUrl, presetsUrl;
    if (base === 'api' || !base.startsWith('http')) {
      catalogUrl = 'api/catalog.php';
      presetsUrl = 'api/presets.php';
    } else {
      catalogUrl = base + "/catalog";
      presetsUrl = base + "/presets";
    }
    
    catalog = await getJSON(catalogUrl);
    presets = await getJSON(presetsUrl);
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

     
     
    const savedOptions = [];
    for (const opt of presetSelect.options) {
      if (opt.value.startsWith('saved_') || opt.value === 'new_layout' || opt.dataset.savedSep) {
        savedOptions.push(opt.cloneNode(true));
      }
    }
    presetSelect.innerHTML = "";
    const list = (presets.presets || []);
    list.forEach(p => {
      const opt = document.createElement("option");
      opt.value = p.id;
      opt.textContent = p.title || p.name || p.id;
      presetSelect.appendChild(opt);
    });
     
    savedOptions.forEach(opt => presetSelect.appendChild(opt));
     
     
    const currentVal = presetSelect.value;
    if (!currentVal || (!currentVal.startsWith('saved_') && currentVal !== 'new_layout')) {
      if (list.length > 0) {
        presetSelect.value = list[0].id;
      }
    }
    
     
    window.catalog = catalog;
    
     
    generateDynamicCategories();
    
     
    initComponentSearch();
  } catch (e) {
    setStatus("Načítání selhalo ✖", false);
    showApiWarning();  
    console.error(e);
  }
}

 
const paramsContent = $("#paramsContent");
let selectedId = null;
let instanceParams = new Map();  

 
function getInstanceParams(instanceId, comp) {
  if (!instanceId || !comp) return {};
  
  const stored = instanceParams.get(instanceId) || {};
  const result = {};
  
   
  if (comp.params) {
    Object.keys(comp.params).forEach(paramName => {
      const paramDef = comp.params[paramName];
      if (typeof paramDef === 'object' && paramDef.type === 'slider') {
        result[paramName] = stored[paramName] || paramDef.default || paramDef.min || 0;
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

 
function refreshComponentInstance(instanceId) {
  const groupData = currentGroups[instanceId];
  if (!groupData) return;
  
  const comp = catalog.components.find(c => c.id === groupData.meta.ref);
  if (!comp) return;
  
  const oldGroup = groupData.groupEl;
  const transform = oldGroup.getAttribute('transform');
  const parent = oldGroup.parentNode;
  
   
  parent.removeChild(oldGroup);
  
   
  const position = groupData.meta.at;
  const newGroup = drawComponent(comp, position, instanceId);
  newGroup.setAttribute('transform', transform);
  
   
  currentGroups[instanceId].groupEl = newGroup;
  
  updateConnections();
}

 
if (!window.instanceRotations) {
  window.instanceRotations = new Map();
}

 
if (!window.instanceFlips) {
  window.instanceFlips = new Map();
}

function getInstanceFlip(instanceId) {
  if (!instanceId) return { flipH: false, flipV: false };
  return window.instanceFlips.get(instanceId) || { flipH: false, flipV: false };
}

function parseSvgViewBox(svgEl) {
  if (!svgEl) return null;
  const rawViewBox = svgEl.getAttribute('viewBox');
  if (rawViewBox) {
    const parts = rawViewBox.trim().split(/[\s,]+/).map(Number);
    if (parts.length === 4 && parts.every(Number.isFinite)) {
      return { x: parts[0], y: parts[1], width: parts[2], height: parts[3] };
    }
  }

  const width = parseFloat(svgEl.getAttribute('width')) || 0;
  const height = parseFloat(svgEl.getAttribute('height')) || 0;
  if (width > 0 || height > 0) {
    return { x: 0, y: 0, width, height };
  }

  return null;
}

function getBBoxCenter(target, multiplier = 1) {
  if (!target) return null;
  try {
    const bbox = target.getBBox();
    if (!bbox || (bbox.width === 0 && bbox.height === 0)) {
      return null;
    }
    return {
      cx: (bbox.x + bbox.width / 2) * multiplier,
      cy: (bbox.y + bbox.height / 2) * multiplier
    };
  } catch (e) {
    return null;
  }
}

function cacheComponentTransformCenter(instanceId, group) {
  if (!group) return { cx: 0, cy: 0 };

  const scale = parseFloat(group.getAttribute('data-scale') || '1');
  let center = null;

  const inlineWrapper = group.querySelector('.svg-content-wrapper');
  if (inlineWrapper) {
    const inlineSvg = inlineWrapper.querySelector('svg');
    const inlineBox = parseSvgViewBox(inlineSvg);
    if (inlineBox) {
      center = {
        cx: (inlineBox.x + inlineBox.width / 2) * scale,
        cy: (inlineBox.y + inlineBox.height / 2) * scale
      };
    }
    if (!center) {
      center = getBBoxCenter(inlineWrapper, scale);
    }
  }

  if (!center) {
    const svgContent = group.querySelector('svg.comp.svg-content, svg.comp');
    if (svgContent) {
      center = getBBoxCenter(svgContent);
      if (!center) {
        const width = parseFloat(svgContent.getAttribute('width')) || 0;
        const height = parseFloat(svgContent.getAttribute('height')) || 0;
        if (width > 0 || height > 0) {
          center = { cx: width / 2, cy: height / 2 };
        }
      }
    }
  }

  if (!center) {
    center = getBBoxCenter(group.querySelector('.svg-placeholder'));
  }

  if (!center) {
    center = getBBoxCenter(group) || { cx: 0, cy: 0 };
  }

  if (!window.instanceRotationCenters) window.instanceRotationCenters = new Map();
  window.instanceRotationCenters.set(instanceId, center);
  return center;
}

function setInstanceFlip(instanceId, flipH, flipV) {
  if (!instanceId) return;
  if (window.pushUndoState) window.pushUndoState();
  window.instanceFlips.set(instanceId, { flipH, flipV });

  const groupData = currentGroups[instanceId];
  if (groupData?.groupEl) {
    applyComponentTransform(instanceId);
    updateConnections();
     
    if (window.DockingEngine?.updateOverlayPositions) {
      window.DockingEngine.updateOverlayPositions();
    }
  }
}

function toggleFlipH(instanceId) {
  const current = getInstanceFlip(instanceId);
  setInstanceFlip(instanceId, !current.flipH, current.flipV);
}

function toggleFlipV(instanceId) {
  const current = getInstanceFlip(instanceId);
  setInstanceFlip(instanceId, current.flipH, !current.flipV);
}

 
function applyComponentTransform(instanceId) {
  const groupData = currentGroups[instanceId];
  if (!groupData?.groupEl) return;

  const group = groupData.groupEl;
  const currentTransform = group.getAttribute('transform') || 'translate(0,0)';

  const translateMatch = /translate\(([-\d.]+),\s*([-\d.]+)\)/.exec(currentTransform);
  const x = translateMatch ? parseFloat(translateMatch[1]) : 0;
  const y = translateMatch ? parseFloat(translateMatch[2]) : 0;

  const rotation = getInstanceRotation(instanceId);
  const flip = getInstanceFlip(instanceId);
  const { cx, cy } = cacheComponentTransformCenter(instanceId, group);

   
  let newTransform = `translate(${x},${y})`;
  if (rotation !== 0) {
    newTransform += ` rotate(${rotation},${cx.toFixed(1)},${cy.toFixed(1)})`;
  }
  if (flip.flipH || flip.flipV) {
    const sx = flip.flipH ? -1 : 1;
    const sy = flip.flipV ? -1 : 1;
     
    newTransform += ` translate(${cx.toFixed(1)},${cy.toFixed(1)}) scale(${sx},${sy}) translate(${(-cx).toFixed(1)},${(-cy).toFixed(1)})`;
  }
  group.setAttribute('transform', newTransform);

   
  if (groupData.meta && groupData.meta.at) {
    groupData.meta.at.rotation = rotation;
  }
}

window.getInstanceFlip = getInstanceFlip;
window.setInstanceFlip = setInstanceFlip;
window.toggleFlipH = toggleFlipH;
window.toggleFlipV = toggleFlipV;
window.applyComponentTransform = applyComponentTransform;

 
function getInstanceRotation(instanceId) {
  if (!instanceId) return 0;
   
  if (window.instanceRotations.has(instanceId)) {
    return window.instanceRotations.get(instanceId);
  }
   
  const groupData = currentGroups[instanceId];
  if (groupData?.groupEl) {
    const transform = groupData.groupEl.getAttribute('transform') || '';
    const rotateMatch = /rotate\(([-\d.]+)/.exec(transform);
    if (rotateMatch) {
      const rotation = parseFloat(rotateMatch[1]) || 0;
      window.instanceRotations.set(instanceId, rotation);
      return rotation;
    }
  }
  return 0;
}

 
function setInstanceRotation(instanceId, rotation) {
  if (!instanceId) return;
  if (window.pushUndoState) window.pushUndoState();
  
   
  rotation = ((rotation % 360) + 360) % 360;
  
   
  window.instanceRotations.set(instanceId, rotation);
  
   
  const groupData = currentGroups[instanceId];
  if (groupData?.groupEl) {
    applyComponentTransform(instanceId);
    
     
    updateConnections();
  }
}

 
function rotateComponent(instanceId, deltaAngle) {
  const currentRotation = getInstanceRotation(instanceId);
  const newRotation = currentRotation + deltaAngle;
  setInstanceRotation(instanceId, newRotation);
  return newRotation;
}

 
window.getInstanceRotation = getInstanceRotation;
window.setInstanceRotation = setInstanceRotation;
window.rotateComponent = rotateComponent;
window.clearSelection = clearSelection;

function renderParamsForSelection() {
  if (!paramsContent) return;
  if (!selectedId) {
    paramsContent.innerHTML = "—";
    return;
  }

   
  const groupData = currentGroups[selectedId];
  const comp = groupData ? catalog.components.find(c => c.id === groupData.meta.ref) : null;
  const currentParams = getInstanceParams(selectedId, comp);
  const currentRotation = getInstanceRotation(selectedId);
  const currentFlip = getInstanceFlip(selectedId);

  let parametersHTML = '';
  
   
   
  const isConnected = window.DockingEngine ? (() => {
    const comp = window.DockingEngine.components.get(selectedId);
    if (!comp) return false;
    return comp.connectors.some(c => c.connections && c.connections.length > 0);
  })() : false;
  
  const rotationDisabled = isConnected;
  const disabledStyle = rotationDisabled ? 'opacity: 0.5; cursor: not-allowed; pointer-events: none;' : '';
  const disabledBtnStyle = rotationDisabled ? 'background: #e5e7eb; cursor: not-allowed;' : 'background: #f9fafb; cursor: pointer;';
  const flipHActive = currentFlip.flipH ? 'background: #dbeafe; border-color: #3b82f6;' : '';
  const flipVActive = currentFlip.flipV ? 'background: #dbeafe; border-color: #3b82f6;' : '';
  
  parametersHTML += `
    <div style="margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px solid #e5e7eb;">
      <label style="display: block; font-weight: 600; margin-bottom: 8px; color: #374151; font-size: 13px;">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: middle; margin-right: 4px;">
          <path d="M23 4v6h-6"/><path d="M1 20v-6h6"/>
          <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
        </svg>
        Rotace: <span id="rotationValue">${currentRotation}°</span>
      </label>
      ${rotationDisabled ? `
        <div style="background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; padding: 8px 12px; margin-bottom: 8px; font-size: 12px; color: #92400e;">
          <strong>⚠️ Nelze otáčet</strong><br>
          Komponenta je součástí aparatury. Nejprve odpojte všechny konektory.
        </div>
      ` : ''}
      <div style="display: flex; gap: 6px; align-items: center; ${disabledStyle}">
        <button id="btnRotateLeft" title="Otočit doleva (-15°)" ${rotationDisabled ? 'disabled' : ''} style="flex: 1; padding: 8px; border-radius: 8px; border: 1px solid #e5e7eb; ${disabledBtnStyle} font-size: 16px; transition: all 0.15s; display: flex; align-items: center; justify-content: center;">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="${rotationDisabled ? '#9ca3af' : '#374151'}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
          </svg>
        </button>
        <button id="btnFlipH" title="Zrcadlit horizontálně" ${rotationDisabled ? 'disabled' : ''} style="flex: 1; padding: 8px; border-radius: 8px; border: 1px solid #e5e7eb; ${disabledBtnStyle} ${flipHActive} font-size: 16px; transition: all 0.15s; display: flex; align-items: center; justify-content: center;">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="${rotationDisabled ? '#9ca3af' : '#374151'}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 2v20"/><path d="M16 6l4 6-4 6"/><path d="M8 6L4 12l4 6"/>
          </svg>
        </button>
        <button id="btnFlipV" title="Zrcadlit vertikálně" ${rotationDisabled ? 'disabled' : ''} style="flex: 1; padding: 8px; border-radius: 8px; border: 1px solid #e5e7eb; ${disabledBtnStyle} ${flipVActive} font-size: 16px; transition: all 0.15s; display: flex; align-items: center; justify-content: center;">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="${rotationDisabled ? '#9ca3af' : '#374151'}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M2 12h20"/><path d="M6 8L12 4l6 4"/><path d="M6 16l6 4 6-4"/>
          </svg>
        </button>
        <button id="btnRotateRight" title="Otočit doprava (+15°)" ${rotationDisabled ? 'disabled' : ''} style="flex: 1; padding: 8px; border-radius: 8px; border: 1px solid #e5e7eb; ${disabledBtnStyle} font-size: 16px; transition: all 0.15s; display: flex; align-items: center; justify-content: center;">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="${rotationDisabled ? '#9ca3af' : '#374151'}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M23 4v6h-6"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
          </svg>
        </button>
      </div>
    </div>`;
  
   
  if (comp && comp.params) {
    Object.keys(comp.params).forEach(paramName => {
      const paramDef = comp.params[paramName];
      if (typeof paramDef === 'object' && paramDef.type === 'slider') {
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
      }
    });
  }

  paramsContent.innerHTML = `
    ${parametersHTML}
    <button id="btnDeleteSel" style="width:100%;padding:10px;border-radius:8px;border:none;background:linear-gradient(135deg, #6366f1, #4f46e5);color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;margin-top:15px;font-weight:500;transition:all 0.2s;box-shadow:0 2px 8px rgba(99,102,241,0.3)" onmouseover="this.style.transform='translateY(-1px)';this.style.boxShadow='0 4px 12px rgba(99,102,241,0.4)'" onmouseout="this.style.transform='translateY(0)';this.style.boxShadow='0 2px 8px rgba(99,102,241,0.3)'">
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M3 6h18"/>
        <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
        <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
        <line x1="10" y1="11" x2="10" y2="17"/>
        <line x1="14" y1="11" x2="14" y2="17"/>
      </svg>
      Smazat
    </button>`;

   
  if (comp && comp.params) {
    Object.keys(comp.params).forEach(paramName => {
      const paramDef = comp.params[paramName];
      if (typeof paramDef === 'object' && paramDef.type === 'slider') {
        const slider = document.getElementById(`slider_${paramName}`);
        const label = slider.previousElementSibling;
        
        if (slider && label) {
          slider.addEventListener('input', (e) => {
            const newValue = parseInt(e.target.value);
            updateInstanceParam(selectedId, paramName, newValue);
             
            label.textContent = `${paramDef.label || paramName}: ${newValue}${paramDef.unit || ''}`;
          });
        }
      }
    });
  }

   
  const btnRotateLeft = document.getElementById('btnRotateLeft');
  const btnRotateRight = document.getElementById('btnRotateRight');
  const btnFlipH = document.getElementById('btnFlipH');
  const btnFlipV = document.getElementById('btnFlipV');
  const rotationValueSpan = document.getElementById('rotationValue');
  
  const updateRotationDisplay = (newRotation) => {
    if (rotationValueSpan) rotationValueSpan.textContent = `${newRotation}°`;
  };
  
   
  const addHoverEffect = (btn) => {
    if (!btn || btn.disabled) return;
    btn.addEventListener('mouseover', () => { btn.style.background = '#e5e7eb'; });
    btn.addEventListener('mouseout', () => { btn.style.background = '#f9fafb'; });
  };
  
  if (btnRotateLeft && !btnRotateLeft.disabled) {
    btnRotateLeft.addEventListener('click', (e) => {
      e.stopPropagation();
      if (window.PRELAB_READONLY) return;
      const newRotation = rotateComponent(selectedId, -15);
      updateRotationDisplay(newRotation);
    });
    addHoverEffect(btnRotateLeft);
  }
  
  if (btnRotateRight && !btnRotateRight.disabled) {
    btnRotateRight.addEventListener('click', (e) => {
      e.stopPropagation();
      if (window.PRELAB_READONLY) return;
      const newRotation = rotateComponent(selectedId, 15);
      updateRotationDisplay(newRotation);
    });
    addHoverEffect(btnRotateRight);
  }
  
  if (btnFlipH && !btnFlipH.disabled) {
    btnFlipH.addEventListener('click', (e) => {
      e.stopPropagation();
      if (window.PRELAB_READONLY) return;
      toggleFlipH(selectedId);
      renderParamsForSelection();  
    });
    addHoverEffect(btnFlipH);
  }
  
  if (btnFlipV && !btnFlipV.disabled) {
    btnFlipV.addEventListener('click', (e) => {
      e.stopPropagation();
      if (window.PRELAB_READONLY) return;
      toggleFlipV(selectedId);
      renderParamsForSelection();  
    });
    addHoverEffect(btnFlipV);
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
  window.selectedId = selectedId;  
  if (selectedId && currentGroups[selectedId]?.groupEl) {
    currentGroups[selectedId].groupEl.classList.add("selected");
  }
  renderParamsForSelection();
  
   
  if (window.deselectAllTexts) {
    window.deselectAllTexts();
  }
  
   
  if (window.DockingEngine) {
    window.DockingEngine.updateSidePanel();
  }
}

function clearSelection() {
  if (selectedId && currentGroups[selectedId]?.groupEl) {
    currentGroups[selectedId].groupEl.classList.remove("selected");
  }
  selectedId = null;
  window.selectedId = null;  
  renderParamsForSelection();
  
   
  if (window.DockingEngine) {
    window.DockingEngine.updateSidePanel();
  }
}

 
 
window.onConnectionChange = function() {
  renderParamsForSelection();
};

function deleteSelected() {
  if (!selectedId) return;
   
  if (window.PRELAB_READONLY) {
    setStatus("Aparatura je pouze ke čtení – mazání komponent je zakázáno", false);
    return;
  }
  if (window.pushUndoState) window.pushUndoState();
  const g = currentGroups[selectedId]?.groupEl;
  if (g && g.parentNode) g.parentNode.removeChild(g);
  
   
  if (window.DockingEngine) {
    window.DockingEngine.unregisterComponent(selectedId);
  }
  
  delete currentGroups[selectedId];
  selectedId = null;
  renderParamsForSelection();
  updateConnections();
}

 

 
let currentPreset = null;
let currentGroups = {};  
let firstPlacedInstanceId = null;

function setFirstPlacedInstance(instanceId) {
  firstPlacedInstanceId = instanceId || null;
}

function rememberFirstPlacedInstance(instanceId) {
  if (!instanceId || !currentGroups[instanceId]) return;
  if (!firstPlacedInstanceId || !currentGroups[firstPlacedInstanceId]) {
    firstPlacedInstanceId = instanceId;
  }
}

 
Object.defineProperty(window, 'currentGroups', {
  get: () => currentGroups,
  set: (val) => { currentGroups = val; }
});
window.setFirstPlacedInstance = setFirstPlacedInstance;
window.getFirstPlacedInstance = () => firstPlacedInstanceId;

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

  setFirstPlacedInstance(null);
  drawGrid();  
}

 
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
    const maxLines = Math.floor(scaleAreaHeight / fixedLineSpacing);
    for (let i = 1; i <= maxLines; i++) {
      const isLongLine = i % 5 === 0;
      const lineLength = isLongLine ? 15 : 8;
      const lineXStart = rightX - strokeWidth - lineLength;
      const lineXEnd = rightX - strokeWidth;
      const lineY = scaleEndY - (i * fixedLineSpacing);
      linesSVG += `<line x1="${lineXStart}" y1="${lineY}" x2="${lineXEnd}" y2="${lineY}" />`;
    }
  }

  const liquidPath = `M ${leftX + strokeWidth}, ${liquidY} L ${leftX + strokeWidth}, ${bottomY - cornerRadius} Q ${leftX + strokeWidth}, ${bottomY}, ${leftX + cornerRadius}, ${bottomY} L ${rightX - cornerRadius}, ${bottomY} Q ${rightX - strokeWidth}, ${bottomY}, ${rightX - strokeWidth}, ${bottomY - cornerRadius} L ${rightX - strokeWidth}, ${liquidY} Z`;
  
  const outlinePath = `M ${leftX}, ${topY} L ${leftX}, ${bottomY - cornerRadius} Q ${leftX}, ${bottomY}, ${leftX + cornerRadius}, ${bottomY} L ${rightX - cornerRadius}, ${bottomY} Q ${rightX}, ${bottomY}, ${rightX}, ${bottomY - cornerRadius} L ${rightX}, ${topY}`;

  return `<path d="${liquidPath}" fill="#D4EFFF" /><path d="${outlinePath}" fill="none" stroke="#4D4D4D" stroke-width="${strokeWidth}" stroke-linecap="round" stroke-linejoin="round" /><g stroke="#8C8C8C" stroke-width="1.5" stroke-linecap="round">${linesSVG}</g>`;
}

 
function drawComponent(comp, at, instanceId) {
  const vp = getViewport();
  if (!vp) return null;

   
  const scale = comp.scale !== undefined ? comp.scale : 1.0;
  
   
  let rotation = at.rotation || 0;
  if (instanceId && window.instanceRotations?.has(instanceId)) {
    rotation = window.instanceRotations.get(instanceId);
  } else if (instanceId && rotation !== 0) {
     
    if (window.instanceRotations) {
      window.instanceRotations.set(instanceId, rotation);
    }
  }

  const g = document.createElementNS("http://www.w3.org/2000/svg","g");
   
  let transformStr = `translate(${at.x},${at.y})`;
   
  g.setAttribute("transform", transformStr);
  g.setAttribute("data-ref", instanceId || comp.id);
  g.setAttribute("data-comp-id", comp.id || "");
  g.setAttribute("data-comp-type", comp.type || "");
  g.setAttribute("data-scale", scale);
   
  if (rotation !== 0) {
    g.setAttribute("data-pending-rotation", rotation);
  }

   
  const instanceParams = getInstanceParams(instanceId, comp);

   
  console.log(`[App] Drawing component: ${comp.id}, scale: ${scale}, connectors:`, comp.connectors);

   
   
  const connectorElements = [];
  (comp.connectors || []).forEach((c, idx) => {
     
    const connGroup = document.createElementNS("http://www.w3.org/2000/svg", "g");
    connGroup.setAttribute("class", "connector-group");
    connGroup.setAttribute("data-conn-id", c.id);
    
     
    const cx = (c.x !== undefined ? c.x : 0) * scale;
    const cy = (c.y !== undefined ? c.y : (idx % 2 === 0 ? -30 : 30)) * scale;
    
    console.log(`[App] Connector ${c.id} at (${cx}, ${cy}) [scaled from ${c.x}, ${c.y}]`);
    
     
    const dot = document.createElementNS("http://www.w3.org/2000/svg","circle");
    dot.setAttribute("cx", cx);
    dot.setAttribute("cy", cy);
    dot.setAttribute("r", "12");   
    dot.setAttribute("class", "conn");
    dot.setAttribute("data-conn-id", c.id);
     
    dot.setAttribute("fill", "#3b82f6");
    dot.setAttribute("stroke", "#2563eb");
    dot.setAttribute("stroke-width", "3");
    connGroup.appendChild(dot);
    
     
    const label = document.createElementNS("http://www.w3.org/2000/svg", "text");
    label.setAttribute("x", cx);
    label.setAttribute("y", cy + 4);
    label.setAttribute("text-anchor", "middle");
    label.setAttribute("font-size", "10");
    label.setAttribute("font-weight", "bold");
    label.setAttribute("fill", "white");
    label.setAttribute("pointer-events", "none");
    label.textContent = c.id;
    connGroup.appendChild(label);
    
    connectorElements.push(connGroup);
  });

   
   
  
   
  const rewriteSvgIds = (svgContent, instanceUniqueId) => {
    const escapeRegex = (str) => str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    let processedSvg = svgContent;
    
     
    const idMatches = svgContent.matchAll(/id="([^"]+)"/g);
    const idsToReplace = new Set();
    for (const match of idMatches) {
      idsToReplace.add(match[1]);
    }
    
     
    idsToReplace.forEach(oldId => {
      const newId = `${oldId}-${instanceUniqueId}`;
      const escapedOldId = escapeRegex(oldId);
      
      processedSvg = processedSvg.replace(new RegExp(`id="${escapedOldId}"`, 'g'), `id="${newId}"`);
      processedSvg = processedSvg.replace(new RegExp(`url\\(#${escapedOldId}\\)`, 'g'), `url(#${newId})`);
      processedSvg = processedSvg.replace(new RegExp(`xlink:href="#${escapedOldId}"`, 'g'), `xlink:href="#${newId}"`);
      processedSvg = processedSvg.replace(new RegExp(`href="#${escapedOldId}"`, 'g'), `href="#${newId}"`);
      processedSvg = processedSvg.replace(new RegExp(`clip-path="url\\(#${escapedOldId}\\)"`, 'g'), `clip-path="url(#${newId})"`);
      processedSvg = processedSvg.replace(new RegExp(`fill="url\\(#${escapedOldId}\\)"`, 'g'), `fill="url(#${newId})"`);
      processedSvg = processedSvg.replace(new RegExp(`stroke="url\\(#${escapedOldId}\\)"`, 'g'), `stroke="url(#${newId})"`);
    });
    
    return processedSvg;
  };
  
   
  if (comp.component_svg) {
    let svgContent = comp.component_svg;
    const inlineUniqueId = instanceId || `${comp.id}-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;
    
     
    if (comp.component_svg_template && comp.id === 'random_test') {
      const width = instanceParams.width || 200;
      const height = instanceParams.height || 250;
      svgContent = `<svg width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" xmlns="http://www.w3.org/2000/svg" aria-label="Modulární kádinka">${generateBeakerSVG(width, height)}</svg>`;
    }
    
     
    svgContent = rewriteSvgIds(svgContent, inlineUniqueId);
    
     
    const svgWrapper = document.createElementNS("http://www.w3.org/2000/svg", "g");
    svgWrapper.setAttribute("class", "svg-content-wrapper");
     
    svgWrapper.setAttribute("transform", `scale(${scale})`);
    svgWrapper.innerHTML = svgContent;
    
     
    const mainEl = svgWrapper.querySelector("rect") || svgWrapper.querySelector("path") || svgWrapper.querySelector("ellipse") || svgWrapper.firstElementChild;
    if (mainEl) {
      mainEl.classList.add("comp");
    }
    
     
    if (g.firstChild) {
      g.insertBefore(svgWrapper, g.firstChild);
    } else {
      g.appendChild(svgWrapper);
    }
    
    console.log(`[App] Inline SVG drawn for ${comp.id} with scale ${scale}`);
    const refId = instanceId || comp.id;
    const { cx: inlineCx, cy: inlineCy } = cacheComponentTransformCenter(refId, g);
    
     
    const pendingRot = parseFloat(g.getAttribute('data-pending-rotation') || '0');
    if (pendingRot !== 0) {
      try {
        const curT = g.getAttribute('transform') || 'translate(0,0)';
        g.setAttribute('transform', curT + ` rotate(${pendingRot},${inlineCx.toFixed(1)},${inlineCy.toFixed(1)})`);
        window.instanceRotations.set(refId, pendingRot);
      } catch(e) { console.warn('[App] Cannot apply pending rotation for inline SVG', e); }
      g.removeAttribute('data-pending-rotation');
    }
  } else {
     
    const uniqueId = instanceId || `${comp.id}-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;
    
    fetch(`../components/${comp.id}.svg`)
      .then(r => r.text())
      .then(svgText => {
         
        const processedSvg = rewriteSvgIds(svgText, uniqueId);
        
         
        const parser = new DOMParser();
        const svgDoc = parser.parseFromString(processedSvg, "image/svg+xml");
        const svgEl = svgDoc.querySelector("svg");
        if (svgEl) {
           
          const origWidth = parseFloat(svgEl.getAttribute("width")) || 100;
          const origHeight = parseFloat(svgEl.getAttribute("height")) || 150;
          const viewBox = svgEl.getAttribute("viewBox") || `0 0 ${origWidth} ${origHeight}`;
          
           
          const scaledWidth = origWidth * scale;
          const scaledHeight = origHeight * scale;
          
           
          const nestedSvg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
          nestedSvg.setAttribute("width", scaledWidth);
          nestedSvg.setAttribute("height", scaledHeight);
          nestedSvg.setAttribute("viewBox", viewBox);
          nestedSvg.setAttribute("class", "comp svg-content");
          nestedSvg.setAttribute("style", "pointer-events: auto; cursor: grab;");
          nestedSvg.innerHTML = svgEl.innerHTML;
          
           
          const placeholder = g.querySelector(".svg-placeholder");
          if (placeholder) {
            placeholder.remove();
          }
          
           
          const firstConnector = g.querySelector(".connector-group");
          if (firstConnector) {
            g.insertBefore(nestedSvg, firstConnector);
          } else {
            g.insertBefore(nestedSvg, g.firstChild);
          }
          
          console.log(`[App] File SVG loaded for ${comp.id}: ${scaledWidth}x${scaledHeight} (scale: ${scale})`);
          const refId = g.getAttribute('data-ref');
          const { cx: fileCx, cy: fileCy } = cacheComponentTransformCenter(refId, g);
          
           
          const pendingRot2 = parseFloat(g.getAttribute('data-pending-rotation') || '0');
          if (pendingRot2 !== 0) {
            try {
              window.instanceRotations.set(refId, pendingRot2);
            } catch(e) { console.warn('[App] Cannot apply pending rotation for file SVG', e); }
            g.removeAttribute('data-pending-rotation');
          }

          const flipState = window.instanceFlips?.get(refId);
          const hasFlipState = !!(flipState && (flipState.flipH || flipState.flipV));
          const hasRotationState = pendingRot2 !== 0 || (window.instanceRotations?.get(refId) || 0) !== 0;

          if (refId && window.currentGroups?.[refId]?.groupEl === g && typeof window.applyComponentTransform === 'function' && (hasFlipState || hasRotationState)) {
            window.applyComponentTransform(refId);
          } else if (pendingRot2 !== 0) {
            const curT2 = g.getAttribute('transform') || 'translate(0,0)';
            g.setAttribute('transform', curT2 + ` rotate(${pendingRot2},${fileCx.toFixed(1)},${fileCy.toFixed(1)})`);
          }
        }
      })
      .catch(err => console.warn(`[App] Failed to load SVG file: ${comp.id}`, err));
    
     
    const placeholder = document.createElementNS("http://www.w3.org/2000/svg", "rect");
    placeholder.setAttribute("x", "0");
    placeholder.setAttribute("y", "0");
    placeholder.setAttribute("width", "100");
    placeholder.setAttribute("height", "150");
    placeholder.setAttribute("fill", "rgba(99, 102, 241, 0.1)");
    placeholder.setAttribute("stroke", "#6366f1");
    placeholder.setAttribute("stroke-width", "1");
    placeholder.setAttribute("stroke-dasharray", "4");
    placeholder.setAttribute("class", "comp svg-placeholder");
    g.appendChild(placeholder);
  }

   
  connectorElements.forEach(connGroup => {
    g.appendChild(connGroup);
  });
  
  console.log(`[App] Component ${comp.id} drawn with ${connectorElements.length} connectors`);

   
  if (window.DockingEngine && comp.connectors && comp.connectors.length > 0) {
    window.DockingEngine.registerComponent(instanceId || comp.id, comp);
  }

   
  g.addEventListener("click", (ev) => {
    ev.stopPropagation();
    selectComponent(g.getAttribute("data-ref"));
  });

   
  let dragging = false;
  let startPt = null;
  let startPos = null;
  let dragRotation = 0;  
  let preDragSnapshot = null;  

  g.addEventListener("pointerdown", (ev) => {
     
    if (window.PRELAB_READONLY) {
      return;
    }
    ev.preventDefault();
    ev.stopPropagation();
    dragging = true;
    g.classList.add("dragging");
    g.setPointerCapture(ev.pointerId);
    startPt = clientToSvgPoint(ev.clientX, ev.clientY);
    const tf = g.getAttribute("transform") || "translate(0,0)";
    const m = /translate\(([-0-9.]+),\s*([-0-9.]+)\)/.exec(tf);
    startPos = m ? {x: parseFloat(m[1]), y: parseFloat(m[2])} : {x:0, y:0};
    
     
    preDragSnapshot = window.captureUndoSnapshot ? window.captureUndoSnapshot() : null;
    
     
    const rotMatch = /rotate\(([-0-9.]+)/.exec(tf);
    const instanceId = g.getAttribute("data-ref");
    dragRotation = rotMatch ? parseFloat(rotMatch[1]) : (window.instanceRotations?.get(instanceId) || 0);
    
     
    if (window.DockingEngine) {
      window.DockingEngine.onDragStart(instanceId);
    }
  });

  g.addEventListener("pointermove", (ev) => {
    if (!dragging) return;
    ev.preventDefault();
    const p = clientToSvgPoint(ev.clientX, ev.clientY);
    const dx = p.x - startPt.x;
    const dy = p.y - startPt.y;
    let nx = startPos.x + dx;
    let ny = startPos.y + dy;

     
     
    let newTransform = `translate(${nx},${ny})`;
    if (dragRotation !== 0) {
      const dragInstId = g.getAttribute('data-ref');
      const rc = window.instanceRotationCenters?.get(dragInstId);
      if (rc) {
        newTransform += ` rotate(${dragRotation},${rc.cx.toFixed(1)},${rc.cy.toFixed(1)})`;
      } else {
        newTransform += ` rotate(${dragRotation})`;
      }
    }
     
    const dragFlipId = g.getAttribute('data-ref');
    const dragFlip = window.instanceFlips?.get(dragFlipId);
    if (dragFlip && (dragFlip.flipH || dragFlip.flipV)) {
      const rc = window.instanceRotationCenters?.get(dragFlipId);
      if (rc) {
        const sx = dragFlip.flipH ? -1 : 1;
        const sy = dragFlip.flipV ? -1 : 1;
        newTransform += ` translate(${rc.cx.toFixed(1)},${rc.cy.toFixed(1)}) scale(${sx},${sy}) translate(${(-rc.cx).toFixed(1)},${(-rc.cy).toFixed(1)})`;
      }
    }
    g.setAttribute("transform", newTransform);

     
    const instanceId = g.getAttribute("data-ref");
    if (instanceId && currentGroups[instanceId]) {
      currentGroups[instanceId].meta.at = { x: nx, y: ny, rotation: dragRotation };
    }

     
    if (window.DockingEngine) {
      window.DockingEngine.onDragMove(instanceId, { x: nx, y: ny });
    }

    updateConnections();
  });

  g.addEventListener("pointerup", (ev) => {
    if (dragging && preDragSnapshot && window.pushUndoState) {
      window.pushUndoState(preDragSnapshot);
      preDragSnapshot = null;
    }
    dragging = false;
    g.classList.remove("dragging");
    try { g.releasePointerCapture(ev.pointerId); } catch(e){}
    
     
    const instanceId = g.getAttribute("data-ref");
    if (window.DockingEngine) {
      const pos = currentGroups[instanceId]?.meta?.at || { x: 0, y: 0 };
      window.DockingEngine.onDragEnd(instanceId, pos);
    }
  });

   
  g.addEventListener("mouseenter", () => updateKnowledgeBox(comp.type || "", comp.name || comp.id, compIconMap.get(comp.id) || iconFromComponent(comp, 36), comp));

  vp.appendChild(g);
  
  return g;
}

 
async function drawComponentAsync(comp, at, instanceId) {
  return new Promise((resolve) => {
    const g = drawComponent(comp, at, instanceId);
     
    if (!comp.component_svg) {
      setTimeout(() => resolve(g), 100);
    } else {
      resolve(g);
    }
  });
}

 
window.reattachDragHandlers = function() {
  const vp = document.getElementById('viewport');
  if (!vp) return;
  
  vp.querySelectorAll('g[data-ref]').forEach(g => {
     
    g.addEventListener("click", (ev) => {
      ev.stopPropagation();
      selectComponent(g.getAttribute("data-ref"));
    });
    
     
    let dragging = false;
    let startPt = null;
    let startPos = null;
    let dragRotation = 0;
    let preDragSnapshot = null;  
    
    g.addEventListener("pointerdown", (ev) => {
      if (window.PRELAB_READONLY) return;
      ev.preventDefault();
      ev.stopPropagation();
      dragging = true;
      g.classList.add("dragging");
      g.setPointerCapture(ev.pointerId);
      startPt = clientToSvgPoint(ev.clientX, ev.clientY);
      const tf = g.getAttribute("transform") || "translate(0,0)";
      const m = /translate\(([-0-9.]+),\s*([-0-9.]+)\)/.exec(tf);
      startPos = m ? {x: parseFloat(m[1]), y: parseFloat(m[2])} : {x:0, y:0};
       
      preDragSnapshot = window.captureUndoSnapshot ? window.captureUndoSnapshot() : null;
      const rotMatch = /rotate\(([-0-9.]+)/.exec(tf);
      const instanceId = g.getAttribute("data-ref");
      dragRotation = rotMatch ? parseFloat(rotMatch[1]) : (window.instanceRotations?.get(instanceId) || 0);
      if (window.DockingEngine) window.DockingEngine.onDragStart(instanceId);
    });
    
    g.addEventListener("pointermove", (ev) => {
      if (!dragging) return;
      ev.preventDefault();
      const p = clientToSvgPoint(ev.clientX, ev.clientY);
      const dx = p.x - startPt.x;
      const dy = p.y - startPt.y;
      let nx = startPos.x + dx;
      let ny = startPos.y + dy;
      let newTransform = `translate(${nx},${ny})`;
      if (dragRotation !== 0) {
        const dragInstId = g.getAttribute('data-ref');
        const rc = window.instanceRotationCenters?.get(dragInstId);
        if (rc) {
          newTransform += ` rotate(${dragRotation},${rc.cx.toFixed(1)},${rc.cy.toFixed(1)})`;
        } else {
          newTransform += ` rotate(${dragRotation})`;
        }
      }
       
      const dragFlipId2 = g.getAttribute('data-ref');
      const dragFlip2 = window.instanceFlips?.get(dragFlipId2);
      if (dragFlip2 && (dragFlip2.flipH || dragFlip2.flipV)) {
        const rc2 = window.instanceRotationCenters?.get(dragFlipId2);
        if (rc2) {
          const sx2 = dragFlip2.flipH ? -1 : 1;
          const sy2 = dragFlip2.flipV ? -1 : 1;
          newTransform += ` translate(${rc2.cx.toFixed(1)},${rc2.cy.toFixed(1)}) scale(${sx2},${sy2}) translate(${(-rc2.cx).toFixed(1)},${(-rc2.cy).toFixed(1)})`;
        }
      }
      g.setAttribute("transform", newTransform);
      const instanceId = g.getAttribute("data-ref");
      if (instanceId && currentGroups[instanceId]) {
        currentGroups[instanceId].meta.at = { x: nx, y: ny, rotation: dragRotation };
      }
      if (window.DockingEngine) window.DockingEngine.onDragMove(instanceId, { x: nx, y: ny });
      updateConnections();
    });
    
    g.addEventListener("pointerup", (ev) => {
      if (dragging && preDragSnapshot && window.pushUndoState) {
        window.pushUndoState(preDragSnapshot);
        preDragSnapshot = null;
      }
      dragging = false;
      g.classList.remove("dragging");
      try { g.releasePointerCapture(ev.pointerId); } catch(e){}
      const instanceId = g.getAttribute("data-ref");
      if (window.DockingEngine) {
        const pos = currentGroups[instanceId]?.meta?.at || { x: 0, y: 0 };
        window.DockingEngine.onDragEnd(instanceId, pos);
      }
    });
  });
};

 
window.drawComponent = drawComponent;
window.drawComponentAsync = drawComponentAsync;
window.clearSVG = clearSVG;
window.currentGroups = currentGroups;
window.addComponentInstance = addComponentInstance;
window.catalog = null;  

 
svg.addEventListener("click", (ev) => {
  if (ev.target && ev.target.closest && ev.target.closest("g[data-ref]")) return;
  clearSelection();
});

 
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
  const preset = (presets.presets||[]).find(p => p.id===id);
  if (!preset) { setStatus("Preset nenalezen", false); return; }

  clearSVG();

   
  const compIndex = {};
  (catalog.components||[]).forEach(c => compIndex[c.id]=c);

   
  currentGroups = {};
  (preset.components||[]).forEach(item => {
    const comp = compIndex[item.ref];
    if (!comp) return;

     
    const instanceId = (comp.id || "comp") + "_" + (__instanceSeq++);
    const g = drawComponent(comp, item.at, instanceId);
    currentGroups[instanceId] = { groupEl: g, meta: { ref: comp.id, at: item.at } };
    rememberFirstPlacedInstance(instanceId);
  });

   
  currentPreset = preset;
  updateConnections();

   
  const vb = svg.viewBox.baseVal;
  const bounds = svg.getBBox();
  vb.x = bounds.x + bounds.width / 2 - vb.width / 2;
  vb.y = bounds.y + bounds.height / 2 - vb.height / 2;

  setStatus("Preset vykreslen ✔");
}

 
 
 
window.fitAllComponents = function() {
  if (!svg) return;
  const groups = Object.values(currentGroups);
  if (groups.length === 0) return;

  const componentIds = Object.keys(currentGroups).filter(id => currentGroups[id]?.meta?.ref !== 'text_object');
  const fallbackFirstId = componentIds[0] || Object.keys(currentGroups)[0] || null;
  if (!firstPlacedInstanceId || !currentGroups[firstPlacedInstanceId]) {
    firstPlacedInstanceId = fallbackFirstId;
  }
  
   
   
   
  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
  
  for (const data of groups) {
    const g = data.groupEl;
    const pos = data.meta && data.meta.at;
    if (!g || !pos) continue;
    
    try {
      const bbox = g.getBBox();
       
      if (bbox.width === 0 && bbox.height === 0) {
        minX = Math.min(minX, pos.x - 60);
        minY = Math.min(minY, pos.y - 60);
        maxX = Math.max(maxX, pos.x + 60);
        maxY = Math.max(maxY, pos.y + 60);
        continue;
      }
      
       
       
       
       
      minX = Math.min(minX, pos.x + bbox.x);
      minY = Math.min(minY, pos.y + bbox.y);
      maxX = Math.max(maxX, pos.x + bbox.x + bbox.width);
      maxY = Math.max(maxY, pos.y + bbox.y + bbox.height);
    } catch(e) {
       
      minX = Math.min(minX, pos.x - 60);
      minY = Math.min(minY, pos.y - 60);
      maxX = Math.max(maxX, pos.x + 60);
      maxY = Math.max(maxY, pos.y + 60);
    }
  }
  
  if (minX === Infinity) {
     
    if ((window._fitRetryCount || 0) < 3) {
      window._fitRetryCount = (window._fitRetryCount || 0) + 1;
      setTimeout(() => window.fitAllComponents(), 400);
    } else {
      window._fitRetryCount = 0;
    }
    return;
  }
  window._fitRetryCount = 0;
  
  const padding = 80;
  const contentW = (maxX - minX) + padding * 2;
  const contentH = (maxY - minY) + padding * 2;
  
   
  const svgRect = svg.getBoundingClientRect();
  if (svgRect.width === 0 || svgRect.height === 0) return;
  const svgAspect = svgRect.width / svgRect.height;
  const contentAspect = contentW / contentH;

   
  let anchorX = (minX + maxX) / 2;
  let anchorY = (minY + maxY) / 2;
  const firstData = firstPlacedInstanceId ? currentGroups[firstPlacedInstanceId] : null;
  if (firstData?.meta?.at) {
    const pos = firstData.meta.at;
    try {
      const fb = firstData.groupEl?.getBBox();
      if (fb && (fb.width > 0 || fb.height > 0)) {
        anchorX = pos.x + fb.x + fb.width / 2;
        anchorY = pos.y + fb.y + fb.height / 2;
      } else {
        anchorX = pos.x;
        anchorY = pos.y;
      }
    } catch (e) {
      anchorX = pos.x;
      anchorY = pos.y;
    }
  }
  
   
  const halfSpanX = Math.max(anchorX - minX, maxX - anchorX) + padding;
  const halfSpanY = Math.max(anchorY - minY, maxY - anchorY) + padding;

  let vbW = halfSpanX * 2;
  let vbH = halfSpanY * 2;

  if (contentAspect > svgAspect) {
    vbH = Math.max(vbH, vbW / svgAspect);
  } else {
    vbW = Math.max(vbW, vbH * svgAspect);
  }
  
  const vb = svg.viewBox.baseVal;
  vb.x = anchorX - vbW / 2;
  vb.y = anchorY - vbH / 2;
  vb.width = vbW;
  vb.height = vbH;
  
  setStatus("Pohled vycentrován ✔");
};

 
window.fitLayoutToViewport = function() {
  if (!svg) return;
  const groups = Object.values(currentGroups);
  if (groups.length === 0) return;

  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;

  for (const data of groups) {
    const g = data.groupEl;
    const pos = data.meta && data.meta.at;
    if (!g || !pos) continue;

    try {
      const bbox = g.getBBox();
      if (bbox.width === 0 && bbox.height === 0) {
        minX = Math.min(minX, pos.x - 60);
        minY = Math.min(minY, pos.y - 60);
        maxX = Math.max(maxX, pos.x + 60);
        maxY = Math.max(maxY, pos.y + 60);
        continue;
      }
      minX = Math.min(minX, pos.x + bbox.x);
      minY = Math.min(minY, pos.y + bbox.y);
      maxX = Math.max(maxX, pos.x + bbox.x + bbox.width);
      maxY = Math.max(maxY, pos.y + bbox.y + bbox.height);
    } catch (e) {
      minX = Math.min(minX, pos.x - 60);
      minY = Math.min(minY, pos.y - 60);
      maxX = Math.max(maxX, pos.x + 60);
      maxY = Math.max(maxY, pos.y + 60);
    }
  }

  if (minX === Infinity) return;

  const padding = 100;
  const contentW = (maxX - minX) + padding * 2;
  const contentH = (maxY - minY) + padding * 2;
  const svgRect = svg.getBoundingClientRect();
  if (svgRect.width === 0 || svgRect.height === 0) return;

  const svgAspect = svgRect.width / svgRect.height;
  const contentAspect = contentW / contentH;

  let vbW, vbH;
  if (contentAspect > svgAspect) {
    vbW = contentW;
    vbH = contentW / svgAspect;
  } else {
    vbH = contentH;
    vbW = contentH * svgAspect;
  }

  const centerX = (minX + maxX) / 2;
  const centerY = (minY + maxY) / 2;

  const vb = svg.viewBox.baseVal;
  vb.x = centerX - vbW / 2;
  vb.y = centerY - vbH / 2;
  vb.width = vbW;
  vb.height = vbH;
};

 
 
 
window._connectorsVisible = true;
window.toggleConnectors = function() {
  window._connectorsVisible = !window._connectorsVisible;
  
   
  const canvas = document.getElementById('canvas');
  if (canvas) {
    canvas.classList.toggle('hide-connectors', !window._connectorsVisible);
  }
  
   
  const btn = document.getElementById('btnToggleConnectors');
  if (btn) {
    const icon = btn.querySelector('.material-symbols-rounded');
    if (icon) {
      icon.textContent = window._connectorsVisible ? 'visibility' : 'visibility_off';
    }
  }
  
  setStatus(window._connectorsVisible ? "Přípojná místa zobrazena ✔" : "Přípojná místa skryta ✔");
};

 
function isPositionFree(x, y, componentWidth = 80, componentHeight = 60, excludeId = null) {
  const minDistance = 20;  
  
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
  const centerX = Math.round(vb.x + vb.width / 2);
  const centerY = Math.round(vb.y + vb.height / 2);
  
   
  if (Object.keys(currentGroups).length === 0) {
    return { x: centerX, y: centerY };
  }
  
   
  const stepX = componentWidth + 30;
  const stepY = componentHeight + 30;
  
   
  for (let ring = 1; ring <= 20; ring++) {
     
    for (let dx = -ring; dx <= ring; dx++) {
      for (let dy = -ring; dy <= ring; dy++) {
         
        if (Math.abs(dx) !== ring && Math.abs(dy) !== ring) continue;
        
        const x = centerX + dx * stepX;
        const y = centerY + dy * stepY;
        
         
        const halfW = componentWidth / 2;
        const halfH = componentHeight / 2;
        if (x - halfW < vb.x || x + halfW > vb.x + vb.width) continue;
        if (y - halfH < vb.y || y + halfH > vb.y + vb.height) continue;
        
        if (isPositionFree(x, y, componentWidth, componentHeight)) {
          return { x, y };
        }
      }
    }
  }
  
   
  return { x: centerX, y: centerY };
}

 
let __instanceSeq = 1;
function addComponentInstance(comp) {
  if (!svg) return;
  
   
  if (window.PRELAB_READONLY) {
    console.log('[App] Read-only mode - adding components disabled');
    return;
  }
  
  if (window.pushUndoState) window.pushUndoState();
  
  if (!getViewport()) clearSVG();

   
  const position = findFreePosition(80, 60);

   
  const instanceId = (comp.id || "comp") + "_" + (__instanceSeq++);

   
  const g = drawComponent(comp, { x: position.x, y: position.y }, instanceId);
  currentGroups[instanceId] = { groupEl: g, meta: { ref: comp.id, at: { x: position.x, y: position.y } } };
  rememberFirstPlacedInstance(instanceId);

   
  updateConnections();
  
   
  selectComponent(instanceId);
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

 
 
 
 

 
document.addEventListener("keydown", (ev) => {
  if (ev.target.matches("input, textarea, [contenteditable]")) return;
  if (ev.key === "Delete" && selectedId) {
    ev.preventDefault();
    deleteSelected();
  }
});

 
document.addEventListener("keypress", (ev) => {
  if (ev.target.matches("input, textarea, [contenteditable]")) return;
  if (ev.key === "+") {
    ev.preventDefault();
    zoomAt(1.2);
  }
  if (ev.key === "-") {
    ev.preventDefault();
    zoomAt(1 / 1.2);
  }
});

 
$("#btnSave")?.addEventListener("click", () => {
  setStatus("Uložit funkce - zatím neimplementována", false);
});
$("#btnExport")?.addEventListener("click", () => {
  const svgElement = document.getElementById("canvas");
  if (!svgElement) {
    setStatus("Export selhal – SVG nebylo nalezeno", false);
    return;
  }

   
  const userName = window.prelabUserName || document.querySelector('[data-user-name]')?.dataset.userName || 'Uživatel';
  const now = new Date();
  const dateStr = now.toLocaleDateString('cs-CZ', { day: '2-digit', month: '2-digit', year: 'numeric' });
  const timeStr = now.toLocaleTimeString('cs-CZ', { hour: '2-digit', minute: '2-digit' });

   
  const scaleFactor = 3;
  
  const canvas = document.createElement("canvas");
  const rect = svgElement.getBoundingClientRect();
  const headerHeight = 80;
  const footerHeight = 50;
  const padding = 20;
  
   
  canvas.width = (rect.width + padding * 2) * scaleFactor;
  canvas.height = (rect.height + headerHeight + footerHeight + padding) * scaleFactor;

  const ctx = canvas.getContext("2d");
  
   
  ctx.scale(scaleFactor, scaleFactor);
  
   
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = 'high';

   
  ctx.fillStyle = "#ffffff";
  ctx.fillRect(0, 0, canvas.width / scaleFactor, canvas.height / scaleFactor);

   
  const headerGradient = ctx.createLinearGradient(0, 0, canvas.width / scaleFactor, 0);
  headerGradient.addColorStop(0, "#f8fafc");
  headerGradient.addColorStop(1, "#f1f5f9");
  ctx.fillStyle = headerGradient;
  ctx.fillRect(0, 0, canvas.width / scaleFactor, headerHeight);

   
  ctx.strokeStyle = "#e2e8f0";
  ctx.lineWidth = 1;
  ctx.beginPath();
  ctx.moveTo(0, headerHeight);
  ctx.lineTo(canvas.width / scaleFactor, headerHeight);
  ctx.stroke();

   
  const logoImg = new Image();
  logoImg.crossOrigin = "anonymous";
  logoImg.src = "../logo.png";
  
   
  let exportExecuted = false;

  const drawExport = () => {
     
    if (exportExecuted) return;
    exportExecuted = true;
    
     
    try {
      if (logoImg.complete && logoImg.naturalWidth > 0) {
        const logoHeight = 50;
        const logoWidth = logoImg.naturalWidth * (logoHeight / logoImg.naturalHeight);
        ctx.drawImage(logoImg, 20, (headerHeight - logoHeight) / 2, logoWidth, logoHeight);
      }
    } catch (e) {
       
    }

     
    ctx.fillStyle = "#1e293b";
    ctx.font = "bold 22px 'Inter', Arial, sans-serif";
    ctx.textAlign = "center";
    ctx.fillText("PRELAB – Virtuální laboratoř", (canvas.width / scaleFactor) / 2, 35);

     
    ctx.fillStyle = "#64748b";
    ctx.font = "13px 'Inter', Arial, sans-serif";
    ctx.fillText(`Export: ${dateStr} v ${timeStr}  •  Autor: ${userName}`, (canvas.width / scaleFactor) / 2, 58);

     
    const connectorGroups = Array.from(svgElement.querySelectorAll('.connector-group'));
    connectorGroups.forEach(g => g.setAttribute('visibility', 'hidden'));
    const connectorCircles = [];
    const connectorTexts = [];

     
    const data = new XMLSerializer().serializeToString(svgElement);
    const svgBlob = new Blob([data], { type: "image/svg+xml;charset=utf-8" });
    const url = URL.createObjectURL(svgBlob);

    const img = new Image();
    img.onload = () => {
       
      ctx.drawImage(img, padding, headerHeight + 10, rect.width, rect.height);
      URL.revokeObjectURL(url);

       
      connectorGroups.forEach(g => g.removeAttribute('visibility'));

       
      ctx.strokeStyle = "#e2e8f0";
      ctx.lineWidth = 1;
      ctx.strokeRect(padding, headerHeight + 10, rect.width, rect.height);

       
      ctx.fillStyle = "#f8fafc";
      ctx.fillRect(0, (canvas.height / scaleFactor) - footerHeight, canvas.width / scaleFactor, footerHeight);
      
       
      ctx.strokeStyle = "#e2e8f0";
      ctx.beginPath();
      ctx.moveTo(0, (canvas.height / scaleFactor) - footerHeight);
      ctx.lineTo(canvas.width / scaleFactor, (canvas.height / scaleFactor) - footerHeight);
      ctx.stroke();

       
      ctx.fillStyle = "#94a3b8";
      ctx.font = "11px 'Inter', Arial, sans-serif";
      ctx.textAlign = "center";
      ctx.fillText("Virtuální laboratoř PRELAB  •  KCHDCH & KITTV, PedF UK  •  bp.tomeklab.cz", (canvas.width / scaleFactor) / 2, (canvas.height / scaleFactor) - 20);

      canvas.toBlob((blob) => {
        const link = document.createElement("a");
        const safeName = (window.prelabLayoutName || 'export').replace(/[^a-z0-9]/gi, '_');
        link.download = `PRELAB_${safeName}_${dateStr.replace(/\./g, '-')}.png`;
        link.href = URL.createObjectURL(blob);
        link.click();
        URL.revokeObjectURL(link.href);
        setStatus("Export hotov ✔", true);
      }, "image/png", 1.0);   
    };
    img.onerror = () => {
       
      connectorGroups.forEach(g => g.removeAttribute('visibility'));
      setStatus("Export selhal – nelze vytvořit obrázek", false);
    };
    img.src = url;
  };

   
  if (logoImg.complete) {
    drawExport();
  } else {
    logoImg.onload = drawExport;
    logoImg.onerror = drawExport;  
    setTimeout(drawExport, 500);  
  }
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
    setFirstPlacedInstance(null);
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
   
  if (!apiInput.value) {
    apiInput.value = detectApiBaseUrl();
  }

  initializeViewBox();
   
  clearSVG();

   
  loadData().then(() => {
     
    const list = (presets.presets || []);
    if (list.length > 0) {
      presetSelect.value = list[0].id;
    }
  }).catch(() => {
     
  });
}

 
initializeApp();

 
document.addEventListener("mouseover", (e) => {
  const el = e.target.closest?.("[data-comp-type]");
  if (!el) return;
  const type = el.getAttribute("data-comp-type") || "";
  const label = el.getAttribute("title") || el.getAttribute("data-comp-id") || "";
  const compId = el.getAttribute("data-comp-id") || "";
   
  const comp = catalog?.components?.find(c => c.id === compId);
  updateKnowledgeBox(type, label, compIconMap.get(compId) || (comp ? iconFromComponent(comp, 36) : null), comp);
});

 
 
 
(function() {
  const undoStack = [];
  const redoStack = [];
  const MAX_HISTORY = 30;
  
  const btnUndo = document.getElementById('btnUndo');
  const btnRedo = document.getElementById('btnRedo');
  
  function updateButtons() {
    if (btnUndo) btnUndo.disabled = undoStack.length === 0;
    if (btnRedo) btnRedo.disabled = redoStack.length === 0;
  }
  
   
  function captureSnapshot() {
    const vp = document.getElementById('viewport');
    if (!vp) return null;
    
    const snapshot = {
      html: vp.innerHTML,
      groups: {},
      rotations: {},
      rotationCenters: {},
      texts: [],
      docking: null
    };
    
     
    if (window.currentGroups) {
      for (const [key, val] of Object.entries(window.currentGroups)) {
        if (val && val.meta) {
          snapshot.groups[key] = JSON.parse(JSON.stringify(val.meta));
        }
      }
    }
    
     
    if (window.instanceRotations) {
      window.instanceRotations.forEach((val, key) => {
        snapshot.rotations[key] = val;
      });
    }
    if (window.instanceRotationCenters) {
      window.instanceRotationCenters.forEach((val, key) => {
        snapshot.rotationCenters[key] = { ...val };
      });
    }
    
     
    if (window._textInstances) {
      window._textInstances.forEach((data, id) => {
        snapshot.texts.push({ id, ...JSON.parse(JSON.stringify(data)) });
      });
    }
    
     
    if (window.DockingEngine && window.DockingEngine.exportConnectionGraph) {
      try {
        snapshot.docking = window.DockingEngine.exportConnectionGraph();
      } catch(e) { console.warn('[Undo] Cannot export docking state', e); }
    }
    
    return snapshot;
  }
  
   
  function restoreSnapshot(snapshot) {
    const vp = document.getElementById('viewport');
    if (!vp || !snapshot) return;
    
     
    vp.innerHTML = snapshot.html;
    
     
    if (window.currentGroups) {
      for (const key of Object.keys(window.currentGroups)) {
        delete window.currentGroups[key];
      }
    }
    
     
    vp.querySelectorAll('g[data-ref]').forEach(g => {
      const ref = g.getAttribute('data-ref');
      const compId = g.getAttribute('data-comp-id');
      if (ref && window.currentGroups) {
        const meta = snapshot.groups[ref] || { at: { x: 0, y: 0, rotation: 0 } };
        window.currentGroups[ref] = {
          groupEl: g,
          meta: JSON.parse(JSON.stringify(meta)),
          compId: compId
        };
      }
    });
    
     
    if (window.instanceRotations) {
      window.instanceRotations.clear();
      for (const [key, val] of Object.entries(snapshot.rotations || {})) {
        window.instanceRotations.set(key, val);
      }
    }
    if (window.instanceRotationCenters) {
      window.instanceRotationCenters.clear();
      for (const [key, val] of Object.entries(snapshot.rotationCenters || {})) {
        window.instanceRotationCenters.set(key, { ...val });
      }
    }
    
     
    if (window._textInstances && snapshot.texts) {
      window._textInstances.clear();
      snapshot.texts.forEach(st => {
        const { id, ...data } = st;
        window._textInstances.set(id, data);
      });
    }
    
     
    if (window.DockingEngine && window.catalog) {
      try {
         
        const regIds = [...window.DockingEngine.components.keys()];
        regIds.forEach(id => window.DockingEngine.unregisterComponent(id));
        
         
        vp.querySelectorAll('g[data-ref]').forEach(g => {
          const instId = g.getAttribute('data-ref');
          const compId = g.getAttribute('data-comp-id');
          if (instId && compId && window.catalog.components) {
            const compDef = window.catalog.components.find(c => c.id === compId);
            if (compDef && compDef.connectors && compDef.connectors.length > 0) {
              window.DockingEngine.registerComponent(instId, compDef);
            }
          }
        });
        
         
        if (snapshot.docking) {
          window.DockingEngine.importConnectionGraph(snapshot.docking);
        }
      } catch(e) { console.warn('[Undo] Cannot restore docking state', e); }
    }
    
     
    if (window.reattachDragHandlers) {
      window.reattachDragHandlers();
    }
    
    if (typeof updateConnections === 'function') updateConnections();
  }
  
   
  window.captureUndoSnapshot = captureSnapshot;
  
   
  window.pushUndoState = function(preSnap) {
    const snap = preSnap || captureSnapshot();
    if (!snap) return;
    undoStack.push(snap);
    if (undoStack.length > MAX_HISTORY) undoStack.shift();
    redoStack.length = 0;  
    updateButtons();
  };
  
  window.undoAction = function() {
    if (undoStack.length === 0) return;
    redoStack.push(captureSnapshot());
    const prev = undoStack.pop();
    restoreSnapshot(prev);
    updateButtons();
  };
  
  window.redoAction = function() {
    if (redoStack.length === 0) return;
    undoStack.push(captureSnapshot());
    const next = redoStack.pop();
    restoreSnapshot(next);
    updateButtons();
  };
  
   
  document.addEventListener('keydown', function(e) {
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.isContentEditable) return;
    if (e.ctrlKey && e.key === 'z') {
      e.preventDefault();
      window.undoAction();
    } else if (e.ctrlKey && (e.key === 'y' || (e.shiftKey && e.key === 'Z'))) {
      e.preventDefault();
      window.redoAction();
    }
  });
  
   
  updateButtons();
  
   
  setTimeout(() => { window.pushUndoState(); }, 500);
})();
