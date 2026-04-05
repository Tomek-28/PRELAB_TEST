(() => {
  'use strict';
  
  if (window.savedLayouts) {
    console.log('[SavedLayouts] Already loaded');
    return;
  }

  console.log('[SavedLayouts] Initializing...');

  const API_URL = (() => {
    const { origin, pathname } = window.location;
    return pathname.includes('/lab/')
      ? origin + pathname.replace(/\/lab\/.*/, '/lab/api/save-layout.php')
      : './api/save-layout.php';
  })();

  const state = {
    list: [],
    currentId: null,
    currentName: '',
    currentDescription: '',
    loadToken: 0,
    pendingFitTimer: null,
    cancelAutoFit: null
  };
  const GRID = window.GRID || 40;

  function clearPendingAutoFit() {
    if (state.pendingFitTimer) {
      clearTimeout(state.pendingFitTimer);
      state.pendingFitTimer = null;
    }
    if (typeof state.cancelAutoFit === 'function') {
      state.cancelAutoFit();
      state.cancelAutoFit = null;
    }
  }

  function installAutoFitInterruption(loadToken) {
    const wrap = document.getElementById('canvasWrap') || document.getElementById('canvas');

    const stop = () => {
      if (state.loadToken !== loadToken) return;
      clearPendingAutoFit();
    };

     
    document.addEventListener('pointerdown', stop, { once: true, passive: true, capture: true });
    document.addEventListener('wheel', stop, { once: true, passive: true, capture: true });

    if (wrap) {
      wrap.addEventListener('pointerdown', stop, { once: true, passive: true });
      wrap.addEventListener('wheel', stop, { once: true, passive: true });
    }

    return () => {
      document.removeEventListener('pointerdown', stop, true);
      document.removeEventListener('wheel', stop, true);
      if (wrap) {
        wrap.removeEventListener('pointerdown', stop);
        wrap.removeEventListener('wheel', stop);
      }
    };
  }

  function hasRenderableBounds() {
    for (const item of Object.values(window.currentGroups || {})) {
      const g = item?.groupEl;
      const at = item?.meta?.at;
      if (!g || !at) continue;
      try {
        const b = g.getBBox();
        if (b && (b.width > 0 || b.height > 0)) return true;
      } catch (e) {
         
      }
    }
    return false;
  }

  function scheduleStableAutoFit(fitFn, loadToken) {
    let attempts = 0;
    const maxAttempts = 6;

    const run = () => {
      if (state.loadToken !== loadToken) return;

      attempts += 1;
      if (!hasRenderableBounds() && attempts < maxAttempts) {
        state.pendingFitTimer = setTimeout(run, 120);
        return;
      }

      state.pendingFitTimer = null;
      fitFn();
    };

    state.pendingFitTimer = setTimeout(run, 100);
  }

  const apiGet = async (id) => {
    const url = id ? `${API_URL}?id=${encodeURIComponent(id)}` : API_URL;
    const r = await fetch(url, {
      credentials: 'include'   
    });
    const bodyText = await r.text();
    if (!r.ok) {
      const textPreview = (bodyText || '').trim().slice(0, 120);
      throw new Error(`HTTP ${r.status}${textPreview ? `: ${textPreview}` : ''}`);
    }
    try {
      return JSON.parse(bodyText);
    } catch (e) {
      throw new Error('Neplatná odpověď serveru při načítání layoutu');
    }
  };

  const apiSend = async (method, body) => {
    const r = await fetch(API_URL, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {}),
      credentials: 'include'   
    });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    return r.json();
  };

   
  function collectLayoutData() {
    const components = {};
    const texts = {};
    
    const groups = window.currentGroups || {};
    console.log('[SavedLayouts] Collecting layout from currentGroups:', Object.keys(groups).length, 'items');
    
    for (const [instanceId, data] of Object.entries(groups)) {
      if (!data || !data.meta) continue;
      
      const meta = data.meta;
      
       
      let at = { x: 0, y: 0, rotation: 0 };
      if (data.groupEl) {
        const transform = data.groupEl.getAttribute('transform') || '';
        const translateMatch = /translate\(([-\d.]+),\s*([-\d.]+)\)/.exec(transform);
        const rotateMatch = /rotate\(([-\d.]+)/.exec(transform);
        if (translateMatch) {
          at.x = parseFloat(translateMatch[1]) || 0;
          at.y = parseFloat(translateMatch[2]) || 0;
        }
        if (rotateMatch) {
          at.rotation = parseFloat(rotateMatch[1]) || 0;
        }
      }
       
      if (at.x === 0 && at.y === 0 && meta.at) {
        at = { ...meta.at };
      }
      
       
      if (at.rotation === 0 && window.instanceRotations?.has(instanceId)) {
        at.rotation = window.instanceRotations.get(instanceId) || 0;
      }
      
       
      let rotationCenter = null;
      if (at.rotation !== 0 && window.instanceRotationCenters?.has(instanceId)) {
        rotationCenter = window.instanceRotationCenters.get(instanceId);
      }
      
       
      const params = window.instanceParams?.get(instanceId) || meta.params || {};
      
       
      const flip = window.instanceFlips?.get(instanceId) || null;
      
       
      if (instanceId.startsWith('text_') && meta.textData) {
        texts[instanceId] = {
          text: meta.textData.text || '',
          fontSize: meta.textData.fontSize || 16,
          bold: meta.textData.bold || false,
          italic: meta.textData.italic || false,
          underline: meta.textData.underline || false,
          color: meta.textData.color || '#000000',
          position: at
        };
      } 
       
      else if (meta.ref) {
        components[instanceId] = {
          ref: meta.ref,
          position: at,
          params: params,
          rotationCenter: rotationCenter,
          flip: flip
        };
      }
    }
    
    console.log('[SavedLayouts] Collected:', Object.keys(components).length, 'components,', Object.keys(texts).length, 'texts');
    
    return { components, texts };
  }
  
   
  window.collectLayoutData = collectLayoutData;

   
  function remapConnectionGraph(connectionGraph, idMapping) {
    if (!connectionGraph || !idMapping) return connectionGraph;
    
    const remapped = {
      nodes: [],
      edges: []
    };
    
     
    (connectionGraph.nodes || []).forEach(node => {
      const newId = idMapping.get(node.instance);
      if (newId) {
        remapped.nodes.push({
          ...node,
          instance: newId
        });
      }
    });
    
     
    (connectionGraph.edges || []).forEach(edge => {
      const newFromInstance = idMapping.get(edge.from.instance);
      const newToInstance = idMapping.get(edge.to.instance);
      
       
      const newKey = edge.key.replace(
        edge.from.instance,
        newFromInstance || edge.from.instance
      ).replace(
        edge.to.instance,
        newToInstance || edge.to.instance
      );
      
      if (newFromInstance && newToInstance) {
        remapped.edges.push({
          ...edge,
          key: newKey,
          from: {
            ...edge.from,
            instance: newFromInstance
          },
          to: {
            ...edge.to,
            instance: newToInstance
          }
        });
      }
    });
    
    console.log('[SavedLayouts] Remapped:', remapped.nodes.length, 'nodes,', remapped.edges.length, 'edges');
    return remapped;
  }

   
  function waitForCatalog(maxAttempts = 100) {
    return new Promise((resolve, reject) => {
      let attempts = 0;
      const check = () => {
        attempts++;
        console.log(`[SavedLayouts] Checking catalog... attempt ${attempts}, catalog:`, !!window.catalog?.components);
        if (window.catalog?.components?.length > 0) {
          console.log('[SavedLayouts] Catalog found with', window.catalog.components.length, 'components');
          resolve(window.catalog);
        } else if (attempts >= maxAttempts) {
          reject(new Error('Katalog se nenačetl po ' + maxAttempts + ' pokusech'));
        } else {
          setTimeout(check, 150);   
        }
      };
      check();
    });
  }

   
  async function renderSavedLayout(layout) {
    console.log('[SavedLayouts] Rendering layout:', layout.name);
    clearPendingAutoFit();
    state.loadToken += 1;
    const loadToken = state.loadToken;
    
     
    if (!window.catalog?.components) {
      console.log('[SavedLayouts] Waiting for catalog...');
      try {
        await waitForCatalog();
        console.log('[SavedLayouts] Catalog loaded!');
      } catch (e) {
        console.error('[SavedLayouts] Catalog not loaded!', e);
        showNotification('Katalog není načten ✖', 'error');
        return;
      }
    }

     
    if (typeof window.clearSVG === 'function') {
      window.clearSVG();
    }
    
     
    if (typeof window.clearSelection === 'function') {
      window.clearSelection();
    }
    
     
    if (window.groupingModule?.unjoinAllComponents) {
      window.groupingModule.unjoinAllComponents();
       
      const joinBtn = document.getElementById('btnJoin');
      if (joinBtn) {
        joinBtn.dataset.state = 'disconnected';
        const btnText = joinBtn.querySelector('#btnJoinText');
        if (btnText) btnText.textContent = 'Spojit';
      }
    }

     
     
    for (const key of Object.keys(window.currentGroups)) {
      delete window.currentGroups[key];
    }
    if (window.textInstances) window.textInstances.clear();
    if (window.instanceParams) window.instanceParams.clear();
    if (window.instanceFlips) window.instanceFlips.clear();

     
    const compIndex = {};
    window.catalog.components.forEach(c => compIndex[c.id] = c);

    const layoutData = layout.layout_data || {};
    const components = layoutData.components || {};

    console.log('[SavedLayouts] Components to render:', Object.keys(components).length);

     
    const idMapping = new Map();
    let renderedCount = 0;
    let skippedCount = 0;
    let firstRenderedComponentId = null;

     
    for (const [savedInstanceId, item] of Object.entries(components)) {
      const comp = compIndex[item.ref];
      if (!comp) {
        console.warn('[SavedLayouts] Component not found in catalog:', item.ref, '- skipping (catalog has', Object.keys(compIndex).length, 'components)');
        skippedCount++;
        continue;
      }

      const pos = item.position || {};
      const at = {
        x: pos.x || 0,
        y: pos.y || 0,
        rotation: pos.rotation || 0
      };

      console.log('[SavedLayouts] Drawing component:', comp.id, 'at', at);

       
      const newInstanceId = `${comp.id}_${Date.now()}_${Math.floor(Math.random() * 1000)}`;
      idMapping.set(savedInstanceId, newInstanceId);
      
       
      if (window.instanceParams && item.params && Object.keys(item.params).length > 0) {
        window.instanceParams.set(newInstanceId, { ...item.params });
        console.log('[SavedLayouts] Stored params for', newInstanceId, item.params);
      }
      
       
      if (window.instanceRotations && at.rotation !== 0) {
        window.instanceRotations.set(newInstanceId, at.rotation);
        console.log('[SavedLayouts] Stored rotation for', newInstanceId, at.rotation);
      }
      
       
      if (item.rotationCenter && at.rotation !== 0) {
        if (!window.instanceRotationCenters) window.instanceRotationCenters = new Map();
        window.instanceRotationCenters.set(newInstanceId, { ...item.rotationCenter });
        console.log('[SavedLayouts] Restored rotation center for', newInstanceId, item.rotationCenter);
      }
      
       
      if (item.flip && (item.flip.flipH || item.flip.flipV)) {
        if (!window.instanceFlips) window.instanceFlips = new Map();
        window.instanceFlips.set(newInstanceId, { ...item.flip });
        console.log('[SavedLayouts] Restored flip for', newInstanceId, item.flip);
      }

       
      if (typeof window.drawComponentAsync === 'function') {
        const g = await window.drawComponentAsync(comp, at, newInstanceId);
        
        if (g) {
           
          window.currentGroups[newInstanceId] = {
            groupEl: g,
            meta: { ref: comp.id, at: at }
          };
          
           
          if (item.flip && (item.flip.flipH || item.flip.flipV) && typeof window.applyComponentTransform === 'function') {
            window.applyComponentTransform(newInstanceId);
          }
          
          if (!firstRenderedComponentId) {
            firstRenderedComponentId = newInstanceId;
          }
          renderedCount++;
          console.log('[SavedLayouts] Registered in currentGroups:', newInstanceId, '(was:', savedInstanceId, ')');
        }
      } else {
        console.error('[SavedLayouts] drawComponentAsync not found!');
        skippedCount++;
      }
      
       
      await new Promise(r => setTimeout(r, 20));
    }

    console.log(`[SavedLayouts] ✅ Render complete: ${renderedCount} components rendered, ${skippedCount} skipped, ${Object.keys(window.currentGroups).length} in currentGroups`);
    if (renderedCount > 0) {
      showNotification(`Layout „${layout.name}" načten (${renderedCount} komponent)`, 'success');
    } else if (Object.keys(components).length > 0) {
      showNotification('Layout načten, ale žádné komponenty nebyly vykresleny — zkontrolujte konzoli', 'error');
    }

     
    window._layoutIdMapping = idMapping;
    if (typeof window.setFirstPlacedInstance === 'function') {
      window.setFirstPlacedInstance(firstRenderedComponentId);
    }

     
    const texts = layoutData.texts || {};
    console.log('[SavedLayouts] Texts to render:', Object.keys(texts).length);
    
    for (const [savedTextId, textData] of Object.entries(texts)) {
      const pos = textData.position || { x: 0, y: 0, rotation: 0 };
      
       
      const newTextId = `text_${Date.now()}_${Math.floor(Math.random() * 1000)}`;
      
       
      const viewport = document.getElementById('canvas')?.querySelector('#viewport');
      if (!viewport) continue;
      
      const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
      g.setAttribute('transform', `translate(${pos.x},${pos.y}) rotate(${pos.rotation || 0})`);
      g.setAttribute('data-ref', newTextId);
      g.setAttribute('data-comp-id', 'text_object');
      g.setAttribute('data-comp-type', 'text');
      
      const t = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      t.setAttribute('x', 0);
      t.setAttribute('y', 0);
      t.setAttribute('text-anchor', 'middle');
      t.setAttribute('dominant-baseline', 'middle');
      t.setAttribute('font-family', 'Inter, sans-serif');
      t.setAttribute('font-size', String(textData.fontSize || 16));
      t.setAttribute('fill', textData.color || '#1e293b');
      if (textData.bold) t.style.fontWeight = 'bold';
      if (textData.italic) t.style.fontStyle = 'italic';
      if (textData.underline) t.style.textDecoration = 'underline';
      t.classList.add('text-object');
      t.textContent = textData.text || '';
      g.appendChild(t);
      
      viewport.appendChild(g);
      
       
      if (window.textInstances) {
        window.textInstances.set(newTextId, {
          text: textData.text || '',
          fontSize: textData.fontSize || 16,
          bold: textData.bold || false,
          italic: textData.italic || false,
          underline: textData.underline || false,
          color: textData.color || '#1e293b',
          group: g,
          textEl: t
        });
      }
      
      if (window.currentGroups) {
        window.currentGroups[newTextId] = {
          groupEl: g,
          meta: {
            ref: 'text_object',
            at: pos,
            textData: { ...textData }
          }
        };
      }
      
       
      if (window.textModule && window.textModule.addDrag) {
        window.textModule.addDrag(g);
      }
      g.addEventListener('click', ev => {
        ev.stopPropagation();
        if (window.textModule && window.textModule.selectText) {
          window.textModule.selectText(newTextId);
        }
      });
      
      console.log('[SavedLayouts] Created text:', newTextId, textData.text);
    }

     
    updatePresetSelect(layout.id, layout.name);

    showNotification(`Načteno: ${layout.name} ✔`, 'success');
    console.log('[SavedLayouts] Layout rendered successfully');

     
    if (renderedCount > 0) {
      const fitFn = typeof window.fitLayoutToViewport === 'function'
        ? window.fitLayoutToViewport
        : (typeof window.fitAllComponents === 'function' ? window.fitAllComponents : null);

      if (fitFn) {
        state.cancelAutoFit = installAutoFitInterruption(loadToken);
        scheduleStableAutoFit(fitFn, loadToken);
      }
    }
  }

   
  function updatePresetSelect(layoutId, layoutName) {
    const sel = document.getElementById('presetSelect');
    if (!sel) return;
    
    const savedValue = `saved_${layoutId}`;
    
     
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === savedValue) {
        sel.selectedIndex = i;
        console.log('[SavedLayouts] Selected preset:', savedValue);
        return;
      }
    }
    
    console.log('[SavedLayouts] Preset not found in select, keeping current');
  }

  async function loadLayout(id) {
    try {
      console.log('[SavedLayouts] Loading layout:', id);
      showNotification('Načítám layout...', 'info');
      
      const res = await apiGet(id);
      if (!res.success) throw new Error(res.error || 'Chyba načtení');
      
      state.currentId = id;
      state.currentName = res.layout.name;
      state.currentDescription = res.layout.description || '';   
      
       
      window.prelabLayoutName = res.layout.name || 'export';
      window.prelabLayoutDescription = res.layout.description || '';
      
      await renderSavedLayout(res.layout);
      
       
      if (window.DockingEngine && res.layout.connection_graph) {
        console.log('[SavedLayouts] Importing connection graph...');
        
         
        const idMapping = window._layoutIdMapping;
        if (idMapping && idMapping.size > 0) {
          const remappedGraph = remapConnectionGraph(res.layout.connection_graph, idMapping);
          console.log('[SavedLayouts] Connection graph remapped with', idMapping.size, 'ID mappings');
          window.DockingEngine.importConnectionGraph(remappedGraph);
        } else {
           
          window.DockingEngine.importConnectionGraph(res.layout.connection_graph);
        }
        
         
        setTimeout(() => {
          if (window.DockingEngine?.updateConnectorVisuals) {
            window.DockingEngine.updateConnectorVisuals();
          }
        }, 500);
      }
    } catch (e) {
      console.error('[SavedLayouts] Load error:', e);

       
       
      const isReadonly = !!window.PRELAB_READONLY;
      const activeLayoutId = String(window.PRELAB_LAYOUT_ID || '');
      if (isReadonly && activeLayoutId && String(id) === activeLayoutId && !state._readonlyRetryDone) {
        state._readonlyRetryDone = true;
        console.warn('[SavedLayouts] Readonly load retry scheduled for layout', id);
        setTimeout(() => loadLayout(id), 700);
        return;
      }

      showNotification('Načtení selhalo: ' + e.message, 'error');
    }
  }

  function populateSelect(list) {
    let sel = document.getElementById('presetSelect');
    if (!sel) {
      console.warn('[SavedLayouts] presetSelect not found');
      return;
    }

    console.log('[SavedLayouts] Populating select with', list.length, 'layouts');

     
    const toRemove = [];
    for (const opt of sel.options) {
      if (opt.value.startsWith('saved_') || opt.value === 'new_layout' || opt.dataset.savedSep || opt.dataset.presetSep) {
        toRemove.push(opt);
      }
    }
    toRemove.forEach(o => o.remove());

     
    let firstPresetIndex = -1;
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value && !sel.options[i].value.startsWith('saved_') && sel.options[i].value !== 'new_layout') {
        firstPresetIndex = i;
        break;
      }
    }

     
    const newOpt = document.createElement('option');
    newOpt.value = 'new_layout';
    newOpt.textContent = '+ Založit nový layout';
    newOpt.style.cssText = 'background: #0EA5E9; color: white; font-weight: bold;';
    
    if (firstPresetIndex >= 0) {
      sel.insertBefore(newOpt, sel.options[firstPresetIndex]);
    } else {
      sel.appendChild(newOpt);
    }

     
    sel.value = 'new_layout';

    if (!list.length) return;

     
    const sep = document.createElement('option');
    sep.disabled = true;
    sep.dataset.savedSep = '1';
    sep.textContent = '─────── Poslední otevřené ───────';
    sel.appendChild(sep);

     
    list.slice(0, 5).forEach(l => {
      const opt = document.createElement('option');
      opt.value = `saved_${l.id}`;
      opt.textContent = l.name;
      sel.appendChild(opt);
    });

     
    sel.addEventListener('change', handleSelectChange, true);

    console.log('[SavedLayouts] Select populated successfully');
  }

   
  async function handleSelectChange(e) {
    const val = e.target.value || '';
    console.log('[SavedLayouts] Select changed:', val);
    
     
    if (val === 'new_layout') {
      e.preventDefault();
      e.stopPropagation();
      
       
      state.currentId = null;
      state.currentName = '';
      state.currentDescription = '';
      
       
      if (typeof window.clearSVG === 'function') {
        window.clearSVG();
      }
      if (typeof window.clearSelection === 'function') {
        window.clearSelection();
      }
      
       
      for (const key of Object.keys(window.currentGroups)) {
        delete window.currentGroups[key];
      }
      if (window.instanceFlips) window.instanceFlips.clear();
      if (window.instanceParams) window.instanceParams.clear();
      if (window.instanceRotations) window.instanceRotations.clear();
      if (window.instanceRotationCenters) window.instanceRotationCenters.clear();
      
       
      ensureDefaultTableOnEmptyCanvas();
      
      showNotification('Nová aparatura - začněte přetahováním komponent', 'info');
      return;
    }
    
    if (!val.startsWith('saved_')) {
       
      return;
    }
    
     
    e.preventDefault();
    e.stopPropagation();
    e.stopImmediatePropagation();
    
    const layoutId = val.slice(6);
    console.log('[SavedLayouts] Loading saved layout:', layoutId);
    
    await loadLayout(layoutId);
     
  }

  async function loadList() {
    try {
      console.log('[SavedLayouts] Fetching list from API...');
      const res = await apiGet();
      if (res.success) {
        state.list = res.layouts || [];
        console.log('[SavedLayouts] Loaded', state.list.length, 'layouts');
        populateSelect(state.list);
      }
    } catch (e) {
      console.error('[SavedLayouts] List load error:', e);
    }
  }

  async function saveLayout(forceNew) {
     
    if (window.PRELAB_READONLY) {
      showNotification('V režimu pouze pro čtení nelze ukládat', 'error');
      return;
    }
    
    const layout_data = window.collectLayoutData ? window.collectLayoutData() : null;
    if (!layout_data) {
      showNotification('Chyba získání dat ✖', 'error');
      return;
    }
    
    const hasContent = Object.keys(layout_data.components).length || Object.keys(layout_data.texts).length;
    if (!hasContent) {
      showNotification('Nelze uložit prázdný layout ✖', 'error');
      return;
    }

     
    if (state.currentId && state.currentName) {
      showOverwriteConfirmModal();
    } else {
       
      showSaveLayoutModal();
    }
  }

   
  function showOverwriteConfirmModal() {
     
    showSaveLayoutModal();
  }

   
  async function doOverwriteSave() {
    const layout_data = window.collectLayoutData ? window.collectLayoutData() : null;
    if (!layout_data) {
      showNotification('Chyba získání dat ✖', 'error');
      return;
    }
    
     
    const connection_graph = window.DockingEngine?.exportConnectionGraph() || null;

    const body = {
      id: state.currentId,
      name: state.currentName,
      layout_data,
      connection_graph,
      user_name: document.querySelector('.user-btn span')?.textContent || 'anonymous'
    };

    try {
      const res = await apiSend('PUT', body);
      if (res.success) {
        await loadList();
        showNotification(`Uloženo: ${state.currentName} ✔`, 'success');
      } else {
        throw new Error(res.error || 'Neznámá chyba');
      }
    } catch (e) {
      console.error('[SavedLayouts] Overwrite error:', e);
      showNotification('Uložení selhalo: ' + e.message, 'error');
    }
  }

   
  function showNotification(message, type = 'info') {
    console.log(`[SavedLayouts] Notification: ${message} (${type})`);
    
    const old = document.querySelector('.save-notification');
    if (old) old.remove();
    
    const notification = document.createElement('div');
    notification.className = 'save-notification';
    notification.textContent = message;
    notification.style.cssText = `
      position: fixed;
      bottom: 20px;
      left: 50%;
      transform: translateX(-50%);
      padding: 12px 24px;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      z-index: 10000;
      animation: slideUp 0.3s ease;
      ${type === 'success' ? 'background: #10b981; color: white;' : ''}
      ${type === 'info' ? 'background: #3b82f6; color: white;' : ''}
      ${type === 'error' ? 'background: #ef4444; color: white;' : ''}
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
      notification.style.opacity = '0';
      notification.style.transition = 'opacity 0.3s';
      setTimeout(() => notification.remove(), 300);
    }, 2500);
  }

   
  function showSaveLayoutModal() {
    const modal = document.getElementById('saveLayoutModal');
    const nameInput = document.getElementById('layoutName');
    const descInput = document.getElementById('layoutDescription');
    
    if (!modal) {
      console.error('[SavedLayouts] Modal not found');
      return;
    }
    
     
    nameInput.value = state.currentName || '';
    descInput.value = state.currentDescription || '';
    
    modal.classList.add('active');
    nameInput.focus();
  }

   
  function hideSaveLayoutModal() {
    const modal = document.getElementById('saveLayoutModal');
    if (modal) {
      modal.classList.remove('active');
    }
  }
  window.hideSaveLayoutModal = hideSaveLayoutModal;

   
  async function saveLayoutFromModal(forceNew) {
    const modal = document.getElementById('saveLayoutModal');
    const nameInput = document.getElementById('layoutName');
    const descInput = document.getElementById('layoutDescription');
    
    const name = nameInput.value.trim();
    console.log('[SavedLayouts] Saving with name:', name, 'forceNew:', forceNew);
    
    if (!name) {
      showNotification('Název je povinný!', 'error');
      nameInput.focus();
      return;
    }
    
    const description = descInput.value.trim();
    
     
    const layout_data = window.collectLayoutData ? window.collectLayoutData() : null;
    if (!layout_data) {
      showNotification('Chyba získání dat ✖', 'error');
      return;
    }
    
     
    const connection_graph = window.DockingEngine?.exportConnectionGraph() || null;

    const body = {
      name,
      description,
      layout_data,
      connection_graph,
      user_name: document.querySelector('.user-btn span')?.textContent || 'anonymous'
    };
    
    let method = 'POST';
    
     
    if (!forceNew && state.currentId) {
      const confirmed = await showConfirmDialog(
        'Přepsat aparaturu?',
        `Opravdu chcete přepsat existující aparaturu "${state.currentName}"?`,
        'Přepsat',
        'Zrušit'
      );
      
      if (!confirmed) {
        return;
      }
      
      method = 'PUT';
      body.id = state.currentId;
      console.log('[SavedLayouts] Updating layout ID:', state.currentId);
    }

    try {
      const res = await apiSend(method, body);
      if (res.success) {
         
        state.currentId = method === 'POST' ? res.id : state.currentId;
        state.currentName = name;
        state.currentDescription = description;
        
        await loadList();
        
         
        const sel = document.getElementById('presetSelect');
        if (sel && state.currentId) {
          const savedValue = `saved_${state.currentId}`;
          for (let i = 0; i < sel.options.length; i++) {
            if (sel.options[i].value === savedValue) {
              sel.selectedIndex = i;
              break;
            }
          }
        }
        
        showNotification('Uloženo ✔', 'success');
        hideSaveLayoutModal();
      } else {
        throw new Error(res.error || 'Neznámá chyba');
      }
    } catch (e) {
      console.error('[SavedLayouts] Save error:', e);
      showNotification('Uložení selhalo: ' + e.message, 'error');
    }
  }
  window.saveLayoutFromModal = saveLayoutFromModal;

   
  function showConfirmDialog(title, message, confirmText, cancelText) {
    return new Promise((resolve) => {
       
      const existing = document.getElementById('confirmDialog');
      if (existing) existing.remove();
      
      const dialog = document.createElement('div');
      dialog.id = 'confirmDialog';
      dialog.className = 'save-layout-modal active';
      dialog.innerHTML = `
        <div class="save-layout-content" style="max-width: 400px;">
          <h3 style="margin: 0 0 16px 0; display: flex; align-items: center; gap: 10px;">
            <span class="material-symbols-rounded" style="color: #f59e0b; font-size: 22px;">warning</span>
            ${title}
          </h3>
          <p style="margin: 0 0 24px 0; color: #64748b; line-height: 1.6;">${message}</p>
          <div class="save-layout-actions">
            <button class="save-layout-btn cancel" id="confirmCancel">${cancelText}</button>
            <button class="save-layout-btn save" id="confirmOk" style="background: #f59e0b;">${confirmText}</button>
          </div>
        </div>
      `;
      
      document.body.appendChild(dialog);
      
      document.getElementById('confirmCancel').addEventListener('click', () => {
        dialog.remove();
        resolve(false);
      });
      
      document.getElementById('confirmOk').addEventListener('click', () => {
        dialog.remove();
        resolve(true);
      });
      
       
      dialog.addEventListener('click', (e) => {
        if (e.target === dialog) {
          dialog.remove();
          resolve(false);
        }
      });
    });
  }

  function bindSaveButtons() {
    const btnSave = document.getElementById('btnSave');
    
    if (btnSave) {
      btnSave.addEventListener('click', (e) => {
        e.preventDefault();
        console.log('[SavedLayouts] Save clicked');
        saveLayout(false);
      });
    }
  }

  function setStatus(msg, ok = true) {
    const el = document.getElementById('status');
    if (el) {
      el.textContent = msg;
      el.style.color = ok ? 'green' : 'crimson';
    }
    console.log('[SavedLayouts]', msg);
  }

  function getPlacedComponentCount() {
    return Object.values(window.currentGroups || {}).filter(item => {
      const ref = item?.meta?.ref;
      return ref && ref !== 'text_object';
    }).length;
  }

  function hasComponentOnCanvas(componentId) {
    return Object.values(window.currentGroups || {}).some(item => item?.meta?.ref === componentId);
  }

  function ensureDefaultTableOnEmptyCanvas(attempt = 0) {
    if (getPlacedComponentCount() > 0 || hasComponentOnCanvas('laboratorni_stul')) {
      return false;
    }
    if (!window.catalog?.components || typeof window.addComponentInstance !== 'function') {
      if (attempt < 20) {
        setTimeout(() => ensureDefaultTableOnEmptyCanvas(attempt + 1), 150);
      } else {
        console.warn('[SavedLayouts] Could not ensure default table: dependencies not ready');
      }
      return false;
    }
    return autoInsertTable(true);
  }

   
  function autoInsertTable(forceEmptyCanvas = false) {
    if (!forceEmptyCanvas && getPlacedComponentCount() > 0) {
      console.log('[SavedLayouts] autoInsertTable: canvas already contains components');
      return false;
    }
    if (hasComponentOnCanvas('laboratorni_stul')) {
      console.log('[SavedLayouts] autoInsertTable: laboratorni_stul already present');
      return false;
    }
    if (!window.catalog?.components) {
      console.warn('[SavedLayouts] autoInsertTable: catalog not ready');
      return false;
    }
    const tableComp = window.catalog.components.find(c => c.id === 'laboratorni_stul');
    if (!tableComp) {
      console.warn('[SavedLayouts] autoInsertTable: laboratorni_stul not found in catalog');
      return false;
    }
    if (typeof window.addComponentInstance !== 'function') return false;

     
    const svgEl = document.getElementById('canvas');
    if (svgEl) {
      const vb = svgEl.viewBox.baseVal;
      if (!vb || (vb.width === 0 && vb.height === 0)) {
         
        const w = svgEl.clientWidth || 800;
        const h = svgEl.clientHeight || 600;
        svgEl.setAttribute('viewBox', `0 0 ${w} ${h}`);
      }
    }

    window.addComponentInstance(tableComp);
    console.log('[SavedLayouts] Auto-inserted laboratorni_stul');

     
    if (typeof window.fitAllComponents === 'function') {
      setTimeout(() => window.fitAllComponents(), 100);
    }

    return true;
  }
  window.autoInsertTable = autoInsertTable;
  window.ensureDefaultTableOnEmptyCanvas = ensureDefaultTableOnEmptyCanvas;

  let _initialized = false;  

  function init() {
    if (_initialized) {
      console.log('[SavedLayouts] Already initialized, skipping');
      return;
    }
    _initialized = true;
    console.log('[SavedLayouts] Init');
    bindSaveButtons();
    
     
    const urlParams = new URLSearchParams(window.location.search);
    const layoutIdFromUrl =
      urlParams.get('layout') ||
      urlParams.get('id') ||
      (window.PRELAB_LAYOUT_ID ? String(window.PRELAB_LAYOUT_ID) : null);

    const preloadedLayout = (window.PRELAB_INITIAL_LAYOUT && layoutIdFromUrl &&
      String(window.PRELAB_INITIAL_LAYOUT.id) === String(layoutIdFromUrl))
      ? window.PRELAB_INITIAL_LAYOUT
      : null;
    
     
     
     
    loadList().catch(e => console.warn('[SavedLayouts] loadList error (non-critical):', e));
    
    if (layoutIdFromUrl) {
      console.log('[SavedLayouts] Will load layout from URL param:', layoutIdFromUrl);
       
       
      (async () => {
        try {
           
          await waitForCatalog(200);  
          if (preloadedLayout) {
            console.log('[SavedLayouts] Catalog ready, rendering preloaded layout:', layoutIdFromUrl);
            state.currentId = Number(preloadedLayout.id);
            state.currentName = preloadedLayout.name || '';
            state.currentDescription = preloadedLayout.description || '';

            window.prelabLayoutName = preloadedLayout.name || 'export';
            window.prelabLayoutDescription = preloadedLayout.description || '';

            await renderSavedLayout(preloadedLayout);

            if (window.DockingEngine && preloadedLayout.connection_graph) {
              const idMapping = window._layoutIdMapping;
              if (idMapping && idMapping.size > 0) {
                const remappedGraph = remapConnectionGraph(preloadedLayout.connection_graph, idMapping);
                window.DockingEngine.importConnectionGraph(remappedGraph);
              } else {
                window.DockingEngine.importConnectionGraph(preloadedLayout.connection_graph);
              }
              setTimeout(() => {
                if (window.DockingEngine?.updateConnectorVisuals) {
                  window.DockingEngine.updateConnectorVisuals();
                }
              }, 500);
            }
          } else {
            console.log('[SavedLayouts] Catalog ready, loading layout via API:', layoutIdFromUrl);
            await loadLayout(layoutIdFromUrl);
          }

           
          const sel = document.getElementById('presetSelect');
          if (sel) {
            sel.value = `saved_${layoutIdFromUrl}`;
          }
        } catch (e) {
          console.error('[SavedLayouts] Failed to load URL layout:', e);
          showNotification('Nepodařilo se načíst layout: ' + e.message, 'error');
        }
      })();
    } else {
       
      (async () => {
        try {
          await waitForCatalog(100);
          ensureDefaultTableOnEmptyCanvas();
        } catch (e) {
          console.warn('[SavedLayouts] Could not auto-insert table:', e);
        }
      })();
    }
    
     
    if (!document.getElementById('saved-layouts-styles')) {
      const style = document.createElement('style');
      style.id = 'saved-layouts-styles';
      style.textContent = `
        @keyframes slideUp {
          from { opacity: 0; transform: translateX(-50%) translateY(20px); }
          to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }
        
        #presetSelect option[value="new_layout"] {
          background: linear-gradient(135deg, #10b981, #059669);
          color: white;
          font-weight: 700;
          padding: 8px;
        }
        
        #presetSelect option[data-saved-sep] {
          background: #f1f5f9;
          color: #94a3b8;
          font-size: 11px;
        }
      `;
      document.head.appendChild(style);
    }
  }

  window.savedLayouts = { init, renderSavedLayout, loadList, loadLayout };
  
   
   
  
  console.log('[SavedLayouts] Module ready (waiting for explicit init)');
})();
