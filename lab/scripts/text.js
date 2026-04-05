(function () {
  console.log('Text.js loaded');
 
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  function init() {
    const canvas = document.getElementById('canvas');
    if (!canvas) {
      console.error('Canvas element not found');
      return;
    }

    console.log('Text.js initialized');

    const paramsContent = document.getElementById('paramsContent');
    const textInstances = (window.textInstances = window.textInstances || new Map());
    let textSeq = 1;
    let selectedTextId = null;
    let isTyping = false;

    function getViewport() {
      let vp = canvas.querySelector('#viewport');
      if (!vp) {
        vp = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        vp.setAttribute('id', 'viewport');
        canvas.appendChild(vp);
      }
      return vp;
    }

    function clientToSvgPoint(clientX, clientY) {
      const pt = canvas.createSVGPoint();
      pt.x = clientX;
      pt.y = clientY;
      const ctm = canvas.getScreenCTM();
      if (!ctm) return { x: 0, y: 0 };
      const p = pt.matrixTransform(ctm.inverse());
      return { x: p.x, y: p.y };
    }

    function deselectAny() {
      canvas.querySelectorAll('g.text-selected').forEach(g => g.classList.remove('text-selected'));
      selectedTextId = null;
      isTyping = false;
    }

    function selectText(instanceId) {
      deselectAny();
      const entry = textInstances.get(instanceId);
      if (!entry) return;
      entry.group.classList.add('text-selected');
      selectedTextId = instanceId;
      renderParams(instanceId);
      
       
      if (window.clearSelection) {
        window.clearSelection();
      }
    }

    function addDrag(g) {
      let dragging = false;
      let startPt = null;
      let startPos = { x: 0, y: 0 };

      g.addEventListener('pointerdown', ev => {
        ev.preventDefault();
        ev.stopPropagation();
        dragging = true;
        g.classList.add('dragging');
        g.setPointerCapture(ev.pointerId);

        isTyping = false;
        deselectAny();
        selectText(g.getAttribute('data-ref'));
        
        const p = clientToSvgPoint(ev.clientX, ev.clientY);
        startPt = p;

        const tf = g.getAttribute('transform') || 'translate(0,0) rotate(0)';
        const m = /translate\(([-0-9.]+),\s*([-0-9.]+)\)/.exec(tf);
        startPos = m ? { x: parseFloat(m[1]), y: parseFloat(m[2]) } : { x: 0, y: 0 };
      });

      g.addEventListener('pointermove', ev => {
        if (!dragging) return;
        ev.preventDefault();

        const p = clientToSvgPoint(ev.clientX, ev.clientY);
        let nx = startPos.x + (p.x - startPt.x);
        let ny = startPos.y + (p.y - startPt.y);

        const rotMatch = /rotate\(([-0-9.]+)\)/.exec(g.getAttribute('transform') || '');
        const rot = rotMatch ? rotMatch[1] : '0';
        g.setAttribute('transform', `translate(${nx},${ny}) rotate(${rot})`);

        const id = g.getAttribute('data-ref');
        if (id && window.currentGroups && window.currentGroups[id]) {
          window.currentGroups[id].meta.at = { x: nx, y: ny, rotation: parseFloat(rot) || 0 };
        }
      });

      g.addEventListener('pointerup', ev => {
        dragging = false;
        g.classList.remove('dragging');
        try { g.releasePointerCapture(ev.pointerId); } catch (_) {}
      });
    }

    function createTextAt(x, y) {
      const id = `text_${textSeq++}`;
       
      const color = '#1e293b';
      const data = {
        text: 'Nový text',
        fontSize: 18,
        bold: false,
        italic: false,
        underline: false,
        color
      };

      const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
      g.setAttribute('transform', `translate(${x},${y}) rotate(0)`);
      g.setAttribute('data-ref', id);
      g.setAttribute('data-comp-id', 'text_object');
      g.setAttribute('data-comp-type', 'text');

      const t = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      t.setAttribute('x', 0);
      t.setAttribute('y', 0);
      t.setAttribute('text-anchor', 'middle');
      t.setAttribute('dominant-baseline', 'middle');
      t.setAttribute('font-family', 'Inter, sans-serif');
      t.setAttribute('font-size', String(data.fontSize));
      t.setAttribute('fill', data.color);
      t.classList.add('text-object');
      t.textContent = data.text;
      g.appendChild(t);

      addDrag(g);

      textInstances.set(id, { ...data, group: g, textEl: t });

      if (window.currentGroups) {
        window.currentGroups[id] = {
          groupEl: g,
          meta: { ref: 'text_object', at: { x, y, rotation: 0 }, textData: { ...data } }
        };
      }

      getViewport().appendChild(g);

      g.addEventListener('click', ev => {
        ev.stopPropagation();
        selectText(id);
        beginDirectTyping(id);
      });

      selectText(id);
      beginDirectTyping(id);
      return id;
    }

     
    function renderParams(instanceId) {
      if (!paramsContent) return;
      const d = textInstances.get(instanceId);
      if (!d) return;

      paramsContent.innerHTML = `
        <div class="text-params-panel">
          <div class="param-group">
            <label class="param-label">Obsah textu</label>
            <textarea id="tx_text" class="param-textarea" rows="3" placeholder="Zadejte text...">${d.text}</textarea>
          </div>
          
          <div class="param-group">
            <label class="param-label">Velikost písma</label>
            <div class="size-control">
              <input id="tx_size" type="range" min="10" max="72" step="1" value="${d.fontSize}" class="param-slider">
              <span id="tx_size_lbl" class="size-value">${d.fontSize}px</span>
            </div>
          </div>
          
          <div class="param-group">
            <label class="param-label">Formátování</label>
            <div class="format-buttons">
              <button id="tx_b" class="format-btn ${d.bold ? 'active' : ''}" title="Tučné">
                <strong>B</strong>
              </button>
              <button id="tx_i" class="format-btn ${d.italic ? 'active' : ''}" title="Kurzíva">
                <em>I</em>
              </button>
              <button id="tx_u" class="format-btn ${d.underline ? 'active' : ''}" title="Podtržené">
                <u>U</u>
              </button>
            </div>
          </div>
          
          <div class="param-group">
            <label class="param-label">Barva textu</label>
            <div class="color-picker-row">
              <input id="tx_color" type="color" value="${d.color}" class="color-input">
              <span class="color-hex">${d.color}</span>
            </div>
          </div>
          
          <button id="tx_delete" class="delete-btn">
            <span class="material-symbols-rounded">delete</span>
            Smazat text
          </button>
        </div>
        
        <style>
          .text-params-panel {
            padding: 8px;
          }
          .param-header {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
          }
          .param-header .material-symbols-rounded {
            font-size: 20px;
            color: #3b82f6;
          }
          .param-group {
            margin-bottom: 12px;
          }
          .param-label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
          }
          .param-textarea {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 13px;
            font-family: Inter, sans-serif;
            resize: vertical;
            min-height: 50px;
            box-sizing: border-box;
            transition: border-color 0.2s;
          }
          .param-textarea:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
          }
          .size-control {
            display: flex;
            align-items: center;
            gap: 8px;
          }
          .param-slider {
            flex: 1;
            min-width: 0;
            height: 6px;
            -webkit-appearance: none;
            background: #e2e8f0;
            border-radius: 3px;
            cursor: pointer;
          }
          .param-slider::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 18px;
            height: 18px;
            background: #3b82f6;
            border-radius: 50%;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
          }
          .size-value {
            min-width: 36px;
            flex-shrink: 0;
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            text-align: right;
            white-space: nowrap;
          }
          .format-buttons {
            display: flex;
            gap: 8px;
          }
          .format-btn {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: white;
            font-size: 15px;
            cursor: pointer;
            transition: all 0.15s;
          }
          .format-btn:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
          }
          .format-btn.active {
            background: #3b82f6;
            border-color: #3b82f6;
            color: white;
          }
          .color-picker-row {
            display: flex;
            align-items: center;
            gap: 12px;
          }
          .color-input {
            width: 48px;
            height: 36px;
            padding: 2px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            cursor: pointer;
          }
          .color-hex {
            font-size: 13px;
            font-family: monospace;
            color: #64748b;
          }
          .delete-btn {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px;
            margin-top: 20px;
            border: 1px solid #fecaca;
            border-radius: 8px;
            background: #fef2f2;
            color: #dc2626;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.15s;
          }
          .delete-btn:hover {
            background: #fee2e2;
            border-color: #fca5a5;
          }
          .delete-btn .material-symbols-rounded {
            font-size: 18px;
          }
        </style>
      `;

      const txt = document.getElementById('tx_text');
      const size = document.getElementById('tx_size');
      const sizeLbl = document.getElementById('tx_size_lbl');
      const col = document.getElementById('tx_color');
      const b = document.getElementById('tx_b');
      const i = document.getElementById('tx_i');
      const u = document.getElementById('tx_u');
      const del = document.getElementById('tx_delete');

      if (txt) {
        txt.addEventListener('focus', () => { isTyping = false; });
        txt.addEventListener('input', e => updateText(instanceId, { text: e.target.value }));
        txt.addEventListener('blur', () => {   });
      }
      if (size && sizeLbl) {
        size.addEventListener('input', e => {
          const v = parseInt(e.target.value, 10);
          sizeLbl.textContent = `${v}px`;
          updateText(instanceId, { fontSize: v });
        });
      }
      if (col) {
        col.addEventListener('input', e => {
          updateText(instanceId, { color: e.target.value });
          const hex = document.querySelector('.color-hex');
          if (hex) hex.textContent = e.target.value;
        });
      }
      if (b) {
        b.addEventListener('click', () => {
          const nv = !textInstances.get(instanceId).bold;
          updateText(instanceId, { bold: nv });
          b.classList.toggle('active', nv);
        });
      }
      if (i) {
        i.addEventListener('click', () => {
          const nv = !textInstances.get(instanceId).italic;
          updateText(instanceId, { italic: nv });
          i.classList.toggle('active', nv);
        });
      }
      if (u) {
        u.addEventListener('click', () => {
          const nv = !textInstances.get(instanceId).underline;
          updateText(instanceId, { underline: nv });
          u.classList.toggle('active', nv);
        });
      }
      if (del) {
        del.addEventListener('click', () => deleteText(instanceId));
      }
    }

    function updateText(instanceId, changes) {
      const entry = textInstances.get(instanceId);
      if (!entry) return;

      Object.assign(entry, changes);
      const t = entry.textEl;
      if (!t) return;

      if (changes.text !== undefined) t.textContent = entry.text;
      if (changes.fontSize !== undefined) t.setAttribute('font-size', String(entry.fontSize));
      if (changes.color !== undefined) t.setAttribute('fill', entry.color);

      t.setAttribute('font-weight', entry.bold ? '700' : '400');
      t.setAttribute('font-style', entry.italic ? 'italic' : 'normal');
      t.setAttribute('text-decoration', entry.underline ? 'underline' : 'none');

      if (instanceId === selectedTextId && changes.text !== undefined) {
        const ta = document.getElementById('tx_text');
        if (ta && ta !== document.activeElement) ta.value = entry.text;
      }

      if (window.currentGroups && window.currentGroups[instanceId]) {
        window.currentGroups[instanceId].meta.textData = {
          text: entry.text,
          fontSize: entry.fontSize,
          bold: entry.bold,
          italic: entry.italic,
          underline: entry.underline,
          color: entry.color
        };
      }
    }

    function deleteText(instanceId) {
      const entry = textInstances.get(instanceId);
      if (!entry) return;
      const g = entry.group;
      if (g && g.parentNode) g.parentNode.removeChild(g);
      textInstances.delete(instanceId);
      if (window.currentGroups) delete window.currentGroups[instanceId];
      if (selectedTextId === instanceId) {
        selectedTextId = null;
        isTyping = false;
        if (paramsContent) paramsContent.innerHTML = '<p style="color:#94a3b8;text-align:center;padding:24px 8px;">Vyberte komponentu pro zobrazení parametrů</p>';
      }
    }

    function beginDirectTyping(id) {
      if (!id) return;
      selectedTextId = id;
      isTyping = true;
      renderParams(id);
      
      const ta = document.getElementById('tx_text');
      if (ta) {
        ta.focus();
        ta.setSelectionRange(ta.value.length, ta.value.length);
      }
    }

     
    canvas.addEventListener('contextmenu', ev => {
      ev.preventDefault();
      ev.stopPropagation();

      if (ev.target && ev.target.closest && ev.target.closest('g[data-ref]')) {
        return;
      }
      
      const p = clientToSvgPoint(ev.clientX, ev.clientY);
      const id = createTextAt(p.x, p.y);
      beginDirectTyping(id);
      return false;
    });

    canvas.addEventListener('click', ev => {
      if (ev.target && ev.target.closest && ev.target.closest('g[data-ref]')) return;
      deselectAny();
      if (paramsContent) paramsContent.innerHTML = '<p style="color:#94a3b8;text-align:center;padding:24px 8px;">Vyberte komponentu pro zobrazení parametrů</p>';
    });

    document.addEventListener('keydown', ev => {
      const t = ev.target;
      const tag = t && t.tagName ? t.tagName.toLowerCase() : '';
      if (tag === 'input' || tag === 'textarea' || (t && t.isContentEditable)) return;
      if (!selectedTextId) return;

      const entry = textInstances.get(selectedTextId);
      if (!entry) return;

      if (ev.key === 'Delete' || ev.key === 'Backspace') {
        ev.preventDefault();
        deleteText(selectedTextId);
        return;
      }
      
      if (isTyping) {
        if (ev.key.length === 1 && !ev.ctrlKey && !ev.metaKey && !ev.altKey) {
          ev.preventDefault();
          const newText = entry.text + ev.key;
          updateText(selectedTextId, { text: newText });
        } else if (ev.key === 'Enter') {
          ev.preventDefault();
          const newText = entry.text + '\n';
          updateText(selectedTextId, { text: newText });
        } else if (ev.key === 'Backspace') {
          ev.preventDefault();
          const newText = entry.text.slice(0, -1);
          updateText(selectedTextId, { text: newText });
        }
      }
    });

     
    window.textModule = {
      addDrag: addDrag,
      createTextAt: createTextAt,
      selectText: selectText,
      textInstances: textInstances
    };
    
     
    window.deselectAllTexts = function() {
      deselectAny();
    };
  }
})();
