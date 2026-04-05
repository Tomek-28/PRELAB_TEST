console.log('Apparatus Manager loaded');

class ApparatusManager {
  constructor() {
    this.currentApparatusId = null;
    this.hasUnsavedChanges = false;
    this.cachedLayouts = [];
    
     
    const loc = window.location;
    const pathname = loc.pathname;
    
    if (pathname.includes('/lab/')) {
      const labPath = pathname.substring(0, pathname.indexOf('/lab/') + 5);
      this.localApiUrl = loc.origin + labPath + 'api/save-layout.php';
    } else {
      this.localApiUrl = loc.origin + '/lab/api/save-layout.php';
    }
    
    console.log('Apparatus Manager - API URL:', this.localApiUrl);
    
     
    this.loadLayoutsListEarly();
    
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', () => this.init());
    } else {
      this.init();
    }
  }

  async loadLayoutsListEarly() {
    try {
      console.log('Loading layouts from:', this.localApiUrl);
      const response = await fetch(this.localApiUrl);
      
      if (response.ok) {
        const data = await response.json();
        console.log('Layouts API response:', data);
        
        if (data.success && data.layouts) {
          this.cachedLayouts = data.layouts;
          console.log('Loaded', this.cachedLayouts.length, 'layouts');
          this.populatePresetSelect(this.cachedLayouts);
        }
      } else {
        console.error('Failed to load layouts:', response.status);
      }
    } catch (e) {
      console.error('Layouts load error:', e);
    }
  }

  init() {
    console.log('Apparatus Manager init');
    this.initEventListeners();
     
    this.checkUrlForLayout();
  }

  startSelectWatcher() {
     
    console.log('ApparatusManager: Select watcher delegated to saved-layouts.js');
  }

  checkUrlForLayout() {
    const urlParams = new URLSearchParams(window.location.search);
    const layoutId = urlParams.get('load_layout');
    
    if (layoutId) {
      console.log('URL contains layout to load:', layoutId);
      this.waitForCatalogAndLoad(layoutId);
    }
  }

  waitForCatalogAndLoad(layoutId) {
    let attempts = 0;
    
    const check = setInterval(() => {
      attempts++;
      
      if (window.catalog && window.catalog.components && window.catalog.components.length > 0) {
        clearInterval(check);
        this.loadLayoutFromId(layoutId);
        
        const url = new URL(window.location);
        url.searchParams.delete('load_layout');
        window.history.replaceState({}, '', url);
      } else if (attempts > 100) {
        clearInterval(check);
        this.showNotification('Katalog se nenačetl', 'error');
      }
    }, 100);
  }

  async loadLayoutFromId(layoutId) {
    try {
      const response = await fetch(`${this.localApiUrl}?id=${layoutId}`);
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      
      const data = await response.json();
      
      if (data.success && data.layout) {
        this.currentApparatusId = layoutId;
        this.loadLayoutData(data.layout.layout_data);
        this.showNotification(`Layout "${data.layout.name}" načten`, 'success');
        
        setTimeout(() => {
          const select = document.getElementById('presetSelect');
          if (select) select.value = 'saved_' + layoutId;
        }, 300);
      }
    } catch (error) {
      console.error('Load layout error:', error);
      this.showNotification('Chyba načítání', 'error');
    }
  }

  initEventListeners() {
     
     
     
    console.log('ApparatusManager: Event listeners delegated to saved-layouts.js');
  }

  populatePresetSelect(layouts) {
     
    console.log('ApparatusManager: Preset population delegated to saved-layouts.js');
  }

  async handleSave() {
    const data = this.getCurrentLayoutData();
    if (!data) {
      this.showNotification('Chyba získání dat', 'error');
      return;
    }
    
    const hasContent = (data.components && Object.keys(data.components).length > 0) ||
                       (data.texts && Object.keys(data.texts).length > 0);
    
    if (!hasContent) {
      this.showNotification('Prázdný layout nelze uložit', 'warning');
      return;
    }
    
    if (this.currentApparatusId) {
      await this.updateLayout(this.currentApparatusId, data);
    } else {
      this.showSaveDialog(data);
    }
  }

  async handleSaveAs() {
    const data = this.getCurrentLayoutData();
    if (!data) {
      this.showNotification('Chyba získání dat', 'error');
      return;
    }
    
    const hasContent = (data.components && Object.keys(data.components).length > 0) ||
                       (data.texts && Object.keys(data.texts).length > 0);
    
    if (!hasContent) {
      this.showNotification('Prázdný layout nelze uložit', 'warning');
      return;
    }
    
    this.showSaveDialog(data);
  }

  getCurrentLayoutData() {
    const components = {};
    const texts = {};
    
    const viewport = document.querySelector('#viewport');
    if (!viewport) {
      console.error('Viewport not found');
      return null;
    }
    
    const allGroups = Array.from(viewport.querySelectorAll('g[data-ref]'));
    console.log('Found', allGroups.length, 'elements in viewport');
    
    if (allGroups.length === 0) {
      return { components, texts };
    }

     
    let refX = 0, refY = 0;
    const firstTf = allGroups[0].getAttribute('transform') || 'translate(0,0)';
    const firstMatch = /translate\(([-0-9.]+),\s*([-0-9.]+)\)/.exec(firstTf);
    if (firstMatch) {
      refX = parseFloat(firstMatch[1]);
      refY = parseFloat(firstMatch[2]);
    }
    
    allGroups.forEach(group => {
      const instanceId = group.getAttribute('data-ref');
      if (!instanceId) return;
      
      const transform = group.getAttribute('transform') || 'translate(0,0)';
      const matches = /translate\(([-0-9.]+),\s*([-0-9.]+)\)\s*(?:rotate\(([-0-9.]+)\))?/.exec(transform);
      
      let rawX = 0, rawY = 0, rotation = 0;
      if (matches) {
        rawX = parseFloat(matches[1]);
        rawY = parseFloat(matches[2]);
        rotation = matches[3] ? parseFloat(matches[3]) : 0;
      }
      
       
      if (rotation === 0 && window.instanceRotations?.has(instanceId)) {
        rotation = window.instanceRotations.get(instanceId) || 0;
      }

      const position = { x: rawX - refX, y: rawY - refY, rotation };
      
      if (instanceId.startsWith('text_')) {
        if (window.textInstances && window.textInstances.has(instanceId)) {
          const td = window.textInstances.get(instanceId);
          texts[instanceId] = {
            text: td.text,
            fontSize: td.fontSize,
            bold: td.bold,
            italic: td.italic,
            underline: td.underline,
            color: td.color,
            position
          };
        }
      } else {
        const compId = group.getAttribute('data-comp-id');
        let params = {};
        if (window.instanceParams && window.instanceParams.has(instanceId)) {
          params = Object.assign({}, window.instanceParams.get(instanceId));
        }
        
        components[instanceId] = {
          ref: compId,
          position,
          params
        };
      }
    });
    
    console.log('Collected:', Object.keys(components).length, 'components,', Object.keys(texts).length, 'texts');
    return { components, texts };
  }

  showSaveDialog(layoutData) {
     
    const existing = document.querySelector('.save-dialog-overlay');
    if (existing) existing.remove();
    
    const dialog = document.createElement('div');
    dialog.className = 'save-dialog-overlay';
    dialog.innerHTML = `
      <div class="save-dialog">
        <button type="button" class="modal-close" id="closeDialog">×</button>
        <h3>💾 Uložit layout</h3>
        <div class="form-group">
          <label>Název *</label>
          <input type="text" id="layoutName" placeholder="např. Destilace" maxlength="255">
        </div>
        <div class="form-group">
          <label>Popis</label>
          <textarea id="layoutDescription" placeholder="Popis..." rows="3"></textarea>
        </div>
        <div class="dialog-actions">
          <button class="btn-cancel" id="cancelSave">Zrušit</button>
          <button class="btn-save" id="confirmSave">Uložit</button>
        </div>
      </div>
    `;
    
    document.body.appendChild(dialog);
    
    const nameInput = document.getElementById('layoutName');
    const closeBtn = document.getElementById('closeDialog');
    const cancelBtn = document.getElementById('cancelSave');
    const confirmBtn = document.getElementById('confirmSave');
    
    nameInput.focus();
    
    const closeDialog = () => dialog.remove();
    
    closeBtn.addEventListener('click', closeDialog);
    cancelBtn.addEventListener('click', closeDialog);
    
    confirmBtn.addEventListener('click', async () => {
      const name = nameInput.value.trim();
      const description = document.getElementById('layoutDescription').value.trim();
      
      if (!name) {
        this.showNotification('Název je povinný', 'error');
        nameInput.focus();
        return;
      }
      
      confirmBtn.disabled = true;
      confirmBtn.textContent = 'Ukládám...';
      
      await this.saveNewLayout(name, description, layoutData);
      closeDialog();
    });
    
    nameInput.addEventListener('keypress', (e) => {
      if (e.key === 'Enter') confirmBtn.click();
    });
  }

  async saveNewLayout(name, description, layoutData) {
    try {
      const userName = document.querySelector('.user-btn span')?.textContent || 'anonymous';
      
      console.log('Saving layout:', name, layoutData);
      
      const response = await fetch(this.localApiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          name,
          description: description || '',
          layout_data: layoutData,
          user_name: userName
        })
      });
      
      const data = await response.json();
      console.log('Save response:', data);
      
      if (data.success) {
        this.currentApparatusId = data.id;
        this.showNotification(`"${name}" uloženo ✓`, 'success');
        
         
        this.cachedLayouts.unshift({
          id: data.id,
          name,
          created_at: new Date().toISOString()
        });
        this.populatePresetSelect(this.cachedLayouts);
      } else {
        this.showNotification('Chyba: ' + (data.error || 'neznámá'), 'error');
      }
    } catch (error) {
      console.error('Save error:', error);
      this.showNotification('Chyba ukládání', 'error');
    }
  }

  async updateLayout(id, layoutData) {
    try {
      const response = await fetch(this.localApiUrl, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, layout_data: layoutData })
      });
      
      const data = await response.json();
      
      if (data.success) {
        this.showNotification('Aktualizováno ✓', 'success');
      } else {
        this.showNotification('Chyba: ' + (data.error || 'neznámá'), 'error');
      }
    } catch (error) {
      console.error('Update error:', error);
      this.showNotification('Chyba aktualizace', 'error');
    }
  }

  handleLoadLayout(layoutId) {
     
    const url = new URL(window.location);
    url.searchParams.set('load_layout', layoutId);
    window.location.href = url.toString();
  }

  loadLayoutData(data) {
    console.log('Loading layout data:', data);
    
    if (!window.catalog || !window.catalog.components) {
      this.showNotification('Katalog není načten', 'error');
      return;
    }
    
     
    const viewport = document.querySelector('#viewport');
    if (viewport) {
      viewport.querySelectorAll('g[data-ref]').forEach(g => g.remove());
    }
    
    window.currentGroups = {};
    if (window.textInstances) window.textInstances.clear();
    if (window.instanceParams) window.instanceParams.clear();
    
    const baseX = 400, baseY = 300;
    
    if (data.components) {
      for (const [id, compData] of Object.entries(data.components)) {
        const catalogComp = window.catalog.components.find(c => c.id === compData.ref);
        if (!catalogComp) {
          console.warn('Component not found:', compData.ref);
          continue;
        }
        
        const x = baseX + (compData.position?.x || 0);
        const y = baseY + (compData.position?.y || 0);
        const rotation = compData.position?.rotation || 0;
        
        if (typeof window.addComponentInstance === 'function') {
          window._nextComponentPosition = { x, y, rotation };
          window._nextComponentParams = compData.params || {};
          window.addComponentInstance(catalogComp);
          delete window._nextComponentPosition;
          delete window._nextComponentParams;
        }
      }
    }
    
    console.log('Layout loaded');
  }

  showNotification(message, type = 'info') {
    const existing = document.querySelector('.apparatus-notification');
    if (existing) existing.remove();
    
    const el = document.createElement('div');
    el.className = `apparatus-notification apparatus-notification-${type}`;
    el.textContent = message;
    
    document.body.appendChild(el);
    
    setTimeout(() => el.classList.add('show'), 10);
    setTimeout(() => {
      el.classList.remove('show');
      setTimeout(() => el.remove(), 300);
    }, 3000);
  }
}

 
window.apparatusManager = new ApparatusManager();
