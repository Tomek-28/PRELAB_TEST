



(function () {
  'use strict';

  const DATA = window.BALANCE_DATA;
  const atoms = DATA.atoms;
  const reactions = DATA.reactions;
  const MAX_MOLECULES = 10;

  let currentReaction = null;
  let sandboxInputs = [];

   
  const $equation      = document.getElementById('equationDisplay');
  const $selector      = document.getElementById('reactionSelector');
  const $beforeField   = document.getElementById('beforeField');
  const $afterField    = document.getElementById('afterField');
  const $reactantCtrls = document.getElementById('reactantControls');
  const $productCtrls  = document.getElementById('productControls');
  const $leftoverCtrls = document.getElementById('leftoverControls');

   
  var $toggle, $dropdown;

  function init() {
    $selector.innerHTML = '';

     
    $toggle = document.createElement('button');
    $toggle.className = 'reaction-toggle';
    $toggle.innerHTML = '<span class="toggle-label">' + reactions[0].title + '</span><span class="material-symbols-rounded">expand_more</span>';
    $toggle.addEventListener('click', function (e) {
      e.stopPropagation();
      $toggle.classList.toggle('open');
      $dropdown.classList.toggle('show');
    });
    $selector.appendChild($toggle);

     
    $dropdown = document.createElement('div');
    $dropdown.className = 'reaction-dropdown';
    reactions.forEach(function (r, i) {
      var btn = document.createElement('button');
      btn.className = 'reaction-option' + (i === 0 ? ' active' : '');
      btn.innerHTML = '<span class="material-symbols-rounded">science</span>' + r.title;
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        $dropdown.querySelectorAll('.reaction-option').forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');
        $toggle.querySelector('.toggle-label').textContent = r.title;
        $toggle.classList.remove('open');
        $dropdown.classList.remove('show');
        selectReaction(i);
      });
      $dropdown.appendChild(btn);
    });
    $selector.appendChild($dropdown);

     
    document.addEventListener('click', function () {
      $toggle.classList.remove('open');
      $dropdown.classList.remove('show');
    });

     
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        selectReaction(0);
      });
    });
  }

  function selectReaction(index) {
    currentReaction = reactions[index];
    sandboxInputs = currentReaction.reactants.map(function () { return 0; });
    $equation.textContent = currentReaction.equation;
    buildControls();
    recalc();
  }

  function buildControls() {
    $reactantCtrls.innerHTML = '';
    currentReaction.reactants.forEach(function (r, i) {
      $reactantCtrls.appendChild(createMolCard(r, {
        interactive: true,
        getValue: function () { return sandboxInputs[i]; },
        onInc: function () { if (sandboxInputs[i] < MAX_MOLECULES) { sandboxInputs[i]++; recalc(); } },
        onDec: function () { if (sandboxInputs[i] > 0) { sandboxInputs[i]--; recalc(); } }
      }));
    });
    $productCtrls.innerHTML = '';
    currentReaction.products.forEach(function (p) {
      $productCtrls.appendChild(createMolCard(p, { interactive: false }));
    });
    $leftoverCtrls.innerHTML = '';
    currentReaction.reactants.forEach(function (r) {
      $leftoverCtrls.appendChild(createMolCard(r, { interactive: false }));
    });
  }

  function recalc() {
    var rx = currentReaction;
    var cycles = Infinity;
    rx.reactants.forEach(function (r, i) {
      cycles = Math.min(cycles, Math.floor(sandboxInputs[i] / r.coeff));
    });
    if (!isFinite(cycles)) cycles = 0;

    var productCounts  = rx.products.map(function (p) { return cycles * p.coeff; });
    var leftoverCounts = rx.reactants.map(function (r, i) { return sandboxInputs[i] - cycles * r.coeff; });

    updateCounts($reactantCtrls, sandboxInputs);
    updateCounts($productCtrls, productCounts);
    updateCounts($leftoverCtrls, leftoverCounts);

    renderField($beforeField, rx.reactants, sandboxInputs);
    renderAfterField($afterField, rx.products, productCounts, rx.reactants, leftoverCounts);
  }

  


  function createMolCard(mol, opts) {
    var card = document.createElement('div');
    card.className = 'mol-control' + (opts.interactive ? '' : ' readonly');

    var preview = document.createElement('div');
    preview.className = 'mol-preview';
    preview.appendChild(renderMoleculeSVG(mol.atoms, 60));
    card.appendChild(preview);

    var formula = document.createElement('div');
    formula.className = 'mol-formula';
    formula.textContent = mol.formula;
    card.appendChild(formula);

    var spinner = document.createElement('div');
    spinner.className = 'mol-spinner';

    var btnMinus = document.createElement('button');
    btnMinus.textContent = '\u2212';
    btnMinus.setAttribute('aria-label', 'Odebrat');

    var countEl = document.createElement('span');
    countEl.className = 'mol-count';
    countEl.textContent = opts.initValue !== undefined ? opts.initValue : (opts.getValue ? opts.getValue() : '0');

    var btnPlus = document.createElement('button');
    btnPlus.textContent = '+';
    btnPlus.setAttribute('aria-label', 'P\u0159idat');

    if (opts.interactive && opts.onInc && opts.onDec) {
      btnMinus.addEventListener('click', function () { opts.onDec(); countEl.textContent = opts.getValue(); });
      btnPlus.addEventListener('click', function () { opts.onInc(); countEl.textContent = opts.getValue(); });
    }

    spinner.appendChild(btnMinus);
    spinner.appendChild(countEl);
    spinner.appendChild(btnPlus);
    card.appendChild(spinner);
    card._countEl = countEl;
    return card;
  }

  function updateCounts(container, values) {
    var cards = container.querySelectorAll('.mol-control');
    cards.forEach(function (card, i) {
      if (card._countEl && values[i] !== undefined) {
        card._countEl.textContent = values[i];
      }
    });
  }

  function renderField(container, mols, counts) {
    container.innerHTML = '';
    var items = [];
    mols.forEach(function (mol, i) {
      for (var n = 0; n < counts[i]; n++) items.push(mol);
    });
    var rect = container.getBoundingClientRect();
    var w = (rect.width > 10 ? rect.width : container.offsetWidth) || 400;
    var h = (rect.height > 10 ? rect.height : container.offsetHeight) || 200;
    var molSize = 54;
    var pad = 8;
    var positions = scatterPositions(items.length, w, h, molSize, pad);
    items.forEach(function (mol, idx) {
      var el = document.createElement('div');
      el.className = 'field-molecule';
      var rot = Math.floor(Math.random() * 360);
      el.style.left = positions[idx].x + 'px';
      el.style.top = positions[idx].y + 'px';
      el.style.transform = 'rotate(' + rot + 'deg)';
      el.appendChild(renderMoleculeSVG(mol.atoms, molSize));
      container.appendChild(el);
    });
  }

  function renderAfterField(container, products, productCounts, reactants, leftoverCounts) {
    container.innerHTML = '';
    var hasProducts  = productCounts.some(function (c) { return c > 0; });
    var hasLeftovers = leftoverCounts.some(function (c) { return c > 0; });

    var split = document.createElement('div');
    split.className = 'after-split';

    var prodSec = document.createElement('div');
    prodSec.className = 'after-section';
    split.appendChild(prodSec);

    if (hasProducts && hasLeftovers) {
      var sep = document.createElement('div');
      sep.className = 'after-separator';
      split.appendChild(sep);
    }

    var leftSec = document.createElement('div');
    leftSec.className = 'after-section';
    split.appendChild(leftSec);
    container.appendChild(split);

     
    requestAnimationFrame(function () {
      fillSectionRandom(prodSec, products, productCounts);
      fillSectionRandom(leftSec, reactants, leftoverCounts);
    });
  }

  function fillSectionRandom(section, mols, counts) {
    var items = [];
    mols.forEach(function (mol, i) {
      for (var n = 0; n < counts[i]; n++) items.push(mol);
    });
    var rect = section.getBoundingClientRect();
    var w = (rect.width > 10 ? rect.width : section.offsetWidth) || 200;
    var h = (rect.height > 10 ? rect.height : section.offsetHeight) || 180;
    var molSize = 54;
    var pad = 6;
    var positions = scatterPositions(items.length, w, h, molSize, pad);
    items.forEach(function (mol, idx) {
      var el = document.createElement('div');
      el.className = 'field-molecule';
      var rot = Math.floor(Math.random() * 360);
      el.style.left = positions[idx].x + 'px';
      el.style.top = positions[idx].y + 'px';
      el.style.transform = 'rotate(' + rot + 'deg)';
      el.appendChild(renderMoleculeSVG(mol.atoms, molSize));
      section.appendChild(el);
    });
  }

   
  function scatterPositions(count, w, h, size, pad) {
    var positions = [];
    for (var i = 0; i < count; i++) {
      var best = null;
      var bestDist = -1;
      for (var attempt = 0; attempt < 30; attempt++) {
        var x = pad + Math.random() * Math.max(0, w - size - pad * 2);
        var y = pad + Math.random() * Math.max(0, h - size - pad * 2);
        var minDist = Infinity;
        for (var j = 0; j < positions.length; j++) {
          var dx = x - positions[j].x;
          var dy = y - positions[j].y;
          var d = Math.sqrt(dx * dx + dy * dy);
          if (d < minDist) minDist = d;
        }
        if (positions.length === 0) minDist = 9999;
        if (minDist > bestDist) {
          bestDist = minDist;
          best = { x: x, y: y };
        }
        if (minDist > size * 0.8) break;
      }
      positions.push(best || { x: pad + i * 10, y: pad + i * 10 });
    }
    return positions;
  }

  


  function renderMoleculeSVG(atomDefs, size) {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');

    var minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity;
    atomDefs.forEach(function (a) {
      var def = atoms[a.element];
      var r = def ? def.radius : 14;
      if (a.dx - r < minX) minX = a.dx - r;
      if (a.dx + r > maxX) maxX = a.dx + r;
      if (a.dy - r < minY) minY = a.dy - r;
      if (a.dy + r > maxY) maxY = a.dy + r;
    });

    var pad = 4;
    var vw = (maxX - minX) + pad * 2;
    var vh = (maxY - minY) + pad * 2;
    var cx = -minX + pad;
    var cy = -minY + pad;

    svg.setAttribute('viewBox', '0 0 ' + vw + ' ' + vh);
    svg.setAttribute('width', size);
    svg.setAttribute('height', size * (vh / vw) || size);
    svg.style.display = 'block';

     
    for (var i = 0; i < atomDefs.length; i++) {
      for (var j = i + 1; j < atomDefs.length; j++) {
        var a = atomDefs[i], b = atomDefs[j];
        if (Math.hypot(a.dx - b.dx, a.dy - b.dy) < 40) {
          var line = document.createElementNS(ns, 'line');
          line.setAttribute('x1', a.dx + cx); line.setAttribute('y1', a.dy + cy);
          line.setAttribute('x2', b.dx + cx); line.setAttribute('y2', b.dy + cy);
          line.setAttribute('stroke', '#888'); line.setAttribute('stroke-width', 3);
          line.setAttribute('stroke-linecap', 'round');
          svg.appendChild(line);
        }
      }
    }

     
    atomDefs.forEach(function (a) {
      var def = atoms[a.element] || { color: '#ccc', stroke: '#999', radius: 14 };
      var circle = document.createElementNS(ns, 'circle');
      circle.setAttribute('cx', a.dx + cx); circle.setAttribute('cy', a.dy + cy);
      circle.setAttribute('r', def.radius);
      circle.setAttribute('fill', def.color);
      circle.setAttribute('stroke', def.stroke);
      circle.setAttribute('stroke-width', 1.5);
      svg.appendChild(circle);

      var text = document.createElementNS(ns, 'text');
      text.setAttribute('x', a.dx + cx); text.setAttribute('y', a.dy + cy);
      text.setAttribute('text-anchor', 'middle');
      text.setAttribute('dominant-baseline', 'central');
      text.setAttribute('font-family', 'Inter, sans-serif');
      text.setAttribute('font-size', Math.max(9, def.radius * 0.75));
      text.setAttribute('font-weight', '700');
      text.setAttribute('fill', isBright(def.color) ? '#222' : '#fff');
      text.textContent = a.element;
      svg.appendChild(text);
    });

    return svg;
  }

  function isBright(hex) {
    var c = hex.replace('#', '');
    var r = parseInt(c.substring(0, 2), 16);
    var g = parseInt(c.substring(2, 4), 16);
    var b = parseInt(c.substring(4, 6), 16);
    return (r * 299 + g * 587 + b * 114) / 1000 > 160;
  }

   
  init();
})();
