




(function () {
  'use strict';

  var DATA = window.BALANCE_DATA;
  var atoms = DATA.atoms;
  var reactions = DATA.reactions;
  var MODE = window.GAME_MODE;
  var MAX_MOLECULES = 10;
  var CHALLENGES = 5;

   
  var challengeIndex = 0;
  var score = 0;
  var checked = false;
  var shuffling = false;
  var challenges = [];
  var givenCounts = {};
  var userInputs = {};
  var correctAnswers = {};
  var currentRx = null;
  var fieldLayoutCache = {};

   
  var $main        = document.getElementById('gameMain');
  var $eqText      = document.getElementById('equationText');
  var $shuffleBtn  = document.getElementById('shuffleBtn');
  var $beforeField = document.getElementById('beforeField');
  var $afterField  = document.getElementById('afterField');
  var $reactCtrls  = document.getElementById('reactantCtrls');
  var $prodCtrls   = document.getElementById('productCtrls');
  var $leftCtrls   = document.getElementById('leftoverCtrls');
  var $checkBtn    = document.getElementById('checkBtn');
  var $nextBtn     = document.getElementById('nextBtn');
  var $statChall   = document.getElementById('statChallenge');
  var $statScore   = document.getElementById('statScore');
  var $progress    = document.getElementById('progressFill');
  var $overlay     = document.getElementById('resultsOverlay');
  var $resultIcon  = document.getElementById('resultIcon');
  var $resultTitle = document.getElementById('resultTitle');
  var $resultScore = document.getElementById('resultScore');
  var $leagueScore = document.getElementById('leagueScore');

  


  function init() {
    challengeIndex = 0;
    score = 0;
    checked = false;
    fieldLayoutCache = {};
    $overlay.classList.add('hidden');
    challenges = shuffleArray(reactions.slice()).slice(0, CHALLENGES);
    while (challenges.length < CHALLENGES) {
      challenges.push(reactions[Math.floor(Math.random() * reactions.length)]);
    }
    runShuffle();
  }

  


  function runShuffle() {
    shuffling = true;
    checked = false;
    $main.classList.add('dimmed');
    $shuffleBtn.classList.add('spinning');
    $shuffleBtn.disabled = true;
    $checkBtn.classList.remove('hidden');
    $checkBtn.disabled = true;
    $nextBtn.classList.add('hidden');

    $eqText.classList.remove('settled');
    $eqText.classList.add('shuffling');

    var totalFrames = 12;
    var frame = 0;

    function tick() {
      if (frame >= totalFrames) {
        finishShuffle();
        return;
      }
      var randIdx = Math.floor(Math.random() * reactions.length);
      $eqText.textContent = reactions[randIdx].equation;
      frame++;
      var delay = 25 + frame * 4;
      setTimeout(tick, delay);
    }
    tick();
  }

  function finishShuffle() {
    var rx = challenges[challengeIndex];
    $eqText.textContent = rx.equation;
    $eqText.classList.remove('shuffling');
    $eqText.classList.add('settled');
    $shuffleBtn.classList.remove('spinning');
    $shuffleBtn.disabled = false;
    $main.classList.remove('dimmed');
    $checkBtn.disabled = false;
    shuffling = false;

    setupChallenge();
  }

  


  function setupChallenge() {
    currentRx = challenges[challengeIndex];
    fieldLayoutCache = {};
    var rx = currentRx;

    updateStatus();

    var reactantCounts = rx.reactants.map(function (r) {
      var mult = 1 + Math.floor(Math.random() * 3);
      return r.coeff * mult + Math.floor(Math.random() * 2);
    });

    var cycles = Infinity;
    rx.reactants.forEach(function (r, i) {
      cycles = Math.min(cycles, Math.floor(reactantCounts[i] / r.coeff));
    });
    if (!isFinite(cycles)) cycles = 0;

    var correctProducts  = rx.products.map(function (p) { return cycles * p.coeff; });
    var correctLeftovers = rx.reactants.map(function (r, i) { return reactantCounts[i] - cycles * r.coeff; });

    if (MODE === 'products') {
      givenCounts = { reactants: reactantCounts };
      correctAnswers = { products: correctProducts, leftovers: correctLeftovers };
      userInputs = {
        products: rx.products.map(function () { return 0; }),
        leftovers: rx.reactants.map(function () { return 0; })
      };
    } else {
      givenCounts = { products: correctProducts, leftovers: correctLeftovers };
      correctAnswers = { reactants: reactantCounts };
      userInputs = {
        reactants: rx.reactants.map(function () { return 0; })
      };
    }

    buildControls(rx);
     
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        renderFields();
      });
    });
  }

  function updateStatus() {
    $statChall.textContent = 'Výzva ' + (challengeIndex + 1) + ' z ' + CHALLENGES;
    $statScore.textContent = 'Skóre: ' + score;
    $progress.style.width = ((challengeIndex / CHALLENGES) * 100) + '%';
  }

  


  function buildControls(rx) {
    $reactCtrls.innerHTML = '';
    $prodCtrls.innerHTML = '';
    $leftCtrls.innerHTML = '';

    if (MODE === 'products') {
      rx.reactants.forEach(function (r, i) {
        $reactCtrls.appendChild(createMolCard(r, { interactive: false, initValue: givenCounts.reactants[i] }));
      });
      rx.products.forEach(function (p, i) {
        $prodCtrls.appendChild(createMolCard(p, {
          interactive: true,
          getValue: function () { return userInputs.products[i]; },
          onInc: function () { if (userInputs.products[i] < MAX_MOLECULES * 3) { userInputs.products[i]++; refreshUI(); } },
          onDec: function () { if (userInputs.products[i] > 0) { userInputs.products[i]--; refreshUI(); } }
        }));
      });
      rx.reactants.forEach(function (r, i) {
        $leftCtrls.appendChild(createMolCard(r, {
          interactive: true,
          getValue: function () { return userInputs.leftovers[i]; },
          onInc: function () { if (userInputs.leftovers[i] < MAX_MOLECULES * 3) { userInputs.leftovers[i]++; refreshUI(); } },
          onDec: function () { if (userInputs.leftovers[i] > 0) { userInputs.leftovers[i]--; refreshUI(); } }
        }));
      });
    } else {
      rx.reactants.forEach(function (r, i) {
        $reactCtrls.appendChild(createMolCard(r, {
          interactive: true,
          getValue: function () { return userInputs.reactants[i]; },
          onInc: function () { if (userInputs.reactants[i] < MAX_MOLECULES * 3) { userInputs.reactants[i]++; refreshUI(); } },
          onDec: function () { if (userInputs.reactants[i] > 0) { userInputs.reactants[i]--; refreshUI(); } }
        }));
      });
      rx.products.forEach(function (p, i) {
        $prodCtrls.appendChild(createMolCard(p, { interactive: false, initValue: givenCounts.products[i] }));
      });
      rx.reactants.forEach(function (r, i) {
        $leftCtrls.appendChild(createMolCard(r, { interactive: false, initValue: givenCounts.leftovers[i] }));
      });
    }
  }

  function refreshUI() {
    var rx = currentRx;
    if (MODE === 'products') {
      updateCounts($prodCtrls, userInputs.products);
      updateCounts($leftCtrls, userInputs.leftovers);
    } else {
      updateCounts($reactCtrls, userInputs.reactants);
    }
     
    renderFields();
  }

  function renderFields() {
    var rx = currentRx;
    if (!rx) return;

    if (MODE === 'products') {
      renderFieldRandom($beforeField, rx.reactants, givenCounts.reactants, 'before-given');
       
      var hasAny = userInputs.products.some(function(v){return v>0;}) || userInputs.leftovers.some(function(v){return v>0;});
      if (!checked && !hasAny) {
        $afterField.innerHTML = '<div class="game-question-mark">?</div>';
      } else if (!checked) {
        renderAfterFieldRandom($afterField, rx.products, userInputs.products, rx.reactants, userInputs.leftovers, 'after-live');
      }
    } else {
       
      renderFieldRandom($beforeField, rx.reactants, userInputs.reactants, 'before-live');
       
      var hasAnyR = userInputs.reactants.some(function(v){return v>0;});
      if (!checked && !hasAnyR) {
        $afterField.innerHTML = '<div class="game-question-mark">?</div>';
      } else if (!checked) {
        renderAfterFieldRandom($afterField, rx.products, givenCounts.products, rx.reactants, givenCounts.leftovers, 'after-given');
      }
    }
  }

  


  function checkAnswer() {
    if (checked || shuffling) return;
    checked = true;

    var rx = currentRx;
    var allCorrect = true;

    if (MODE === 'products') {
      var prodCards = $prodCtrls.querySelectorAll('.mol-control');
      userInputs.products.forEach(function (val, i) {
        var correct = val === correctAnswers.products[i];
        if (!correct) allCorrect = false;
        markFeedback(prodCards[i], correct, correctAnswers.products[i]);
      });
      var leftCards = $leftCtrls.querySelectorAll('.mol-control');
      userInputs.leftovers.forEach(function (val, i) {
        var correct = val === correctAnswers.leftovers[i];
        if (!correct) allCorrect = false;
        markFeedback(leftCards[i], correct, correctAnswers.leftovers[i]);
      });
    } else {
      var reactCards = $reactCtrls.querySelectorAll('.mol-control');
      userInputs.reactants.forEach(function (val, i) {
        var correct = val === correctAnswers.reactants[i];
        if (!correct) allCorrect = false;
        markFeedback(reactCards[i], correct, correctAnswers.reactants[i]);
      });
    }

    if (allCorrect) score += 2;
    $statScore.textContent = 'Skóre: ' + score;

     
    if (MODE === 'products') {
      renderAfterFieldRandom($afterField, rx.products, correctAnswers.products, rx.reactants, correctAnswers.leftovers, 'after-answer');
    } else {
      renderFieldRandom($beforeField, rx.reactants, correctAnswers.reactants, 'before-answer');
      var c = Infinity;
      rx.reactants.forEach(function (r, i) {
        c = Math.min(c, Math.floor(correctAnswers.reactants[i] / r.coeff));
      });
      if (!isFinite(c)) c = 0;
      var pC = rx.products.map(function (p) { return c * p.coeff; });
      var lC = rx.reactants.map(function (r, i) { return correctAnswers.reactants[i] - c * r.coeff; });
      renderAfterFieldRandom($afterField, rx.products, pC, rx.reactants, lC, 'after-answer');
    }

    $checkBtn.classList.add('hidden');
    $nextBtn.classList.remove('hidden');
    $shuffleBtn.disabled = true;
  }

  function markFeedback(card, correct, correctValue) {
    var countEl = card._countEl;
    var spinner = countEl.parentElement;
    spinner.classList.add(correct ? 'feedback-correct' : 'feedback-wrong');
    if (!correct) {
      var hint = document.createElement('div');
      hint.style.cssText = 'font-size:11px;color:#dc2626;font-weight:700;margin-top:2px;';
      hint.textContent = '\u2192 ' + correctValue;
      card.appendChild(hint);
    }
  }

  


  function nextChallenge() {
    challengeIndex++;
    if (challengeIndex >= CHALLENGES) {
      finishRound();
    } else {
      runShuffle();
    }
  }

  function finishRound() {
    $progress.style.width = '100%';
    saveScore(score);

    $resultTitle.textContent = 'Kolo dokončeno!';
    if (score >= 8) {
      $resultIcon.textContent = 'emoji_events';
      $resultIcon.style.color = '#f59e0b';
    } else if (score >= 4) {
      $resultIcon.textContent = 'thumb_up';
      $resultIcon.style.color = '#3b82f6';
    } else {
      $resultIcon.textContent = 'sentiment_neutral';
      $resultIcon.style.color = '#94a3b8';
    }
    $resultScore.innerHTML = 'Získáváš <strong>' + score + ' z ' + (CHALLENGES * 2) + ' bodů</strong> do ligy!';
    $overlay.classList.remove('hidden');
  }

  function saveScore(sc) {
    var modeKey = MODE === 'products' ? 'products' : 'reactants';
    fetch('../dashboard/pages/edulab_save_score.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        game: 'balance',
        mode: modeKey,
        score: sc,
        correct: sc > 0 ? 1 : 0,
        total: CHALLENGES
      })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data.success && $leagueScore) {
        $leagueScore.textContent = data.total_score;
      }
    })
    .catch(function () {});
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

   
  function renderFieldRandom(container, mols, counts, cacheKey) {
    container.innerHTML = '';
    var items = [];
    mols.forEach(function (mol, i) {
      for (var n = 0; n < counts[i]; n++) {
        items.push(mol);
      }
    });
    var rect = container.getBoundingClientRect();
    var w = (rect.width > 10 ? rect.width : container.offsetWidth) || 400;
    var h = (rect.height > 10 ? rect.height : container.offsetHeight) || 200;
    var molSize = getResponsiveMoleculeSize(w, h);
    var pad = 8;
    var layout = getStableLayout(cacheKey || 'field', items.length, w, h, molSize, pad);

    items.forEach(function (mol, idx) {
      var el = document.createElement('div');
      el.className = 'field-molecule';
      var rot = layout.rotations[idx] || 0;
      el.style.left = layout.positions[idx].x + 'px';
      el.style.top = layout.positions[idx].y + 'px';
      el.style.transform = 'rotate(' + rot + 'deg)';
      el.appendChild(renderMoleculeSVG(mol.atoms, molSize));
      container.appendChild(el);
    });
  }

  function renderAfterFieldRandom(container, products, productCounts, reactants, leftoverCounts, cacheKey) {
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
      fillSectionRandom(prodSec, products, productCounts, (cacheKey || 'after') + '-products');
      fillSectionRandom(leftSec, reactants, leftoverCounts, (cacheKey || 'after') + '-leftovers');
    });
  }

  function fillSectionRandom(section, mols, counts, cacheKey) {
    var items = [];
    mols.forEach(function (mol, i) {
      for (var n = 0; n < counts[i]; n++) items.push(mol);
    });
    var rect = section.getBoundingClientRect();
    var w = (rect.width > 10 ? rect.width : section.offsetWidth) || 200;
    var h = (rect.height > 10 ? rect.height : section.offsetHeight) || 180;
    var molSize = getResponsiveMoleculeSize(w, h);
    var pad = 6;
    var layout = getStableLayout(cacheKey || 'after-section', items.length, w, h, molSize, pad);

    items.forEach(function (mol, idx) {
      var el = document.createElement('div');
      el.className = 'field-molecule';
      var rot = layout.rotations[idx] || 0;
      el.style.left = layout.positions[idx].x + 'px';
      el.style.top = layout.positions[idx].y + 'px';
      el.style.transform = 'rotate(' + rot + 'deg)';
      el.appendChild(renderMoleculeSVG(mol.atoms, molSize));
      section.appendChild(el);
    });
  }

  function getResponsiveMoleculeSize(width, height) {
    if (width < 220 || height < 160) return 42;
    if (width < 280 || height < 190) return 46;
    if (width < 360 || height < 220) return 50;
    return 54;
  }

  function getStableLayout(cacheKey, count, width, height, size, pad) {
    var widthBucket = Math.max(1, Math.round(width / 24));
    var heightBucket = Math.max(1, Math.round(height / 24));
    var cache = fieldLayoutCache[cacheKey];

    if (!cache || cache.widthBucket !== widthBucket || cache.heightBucket !== heightBucket || cache.size !== size || cache.positions.length < count) {
      var slots = Math.max(count, cache ? cache.positions.length : 0, 24);
      var positions = scatterPositions(slots, width, height, size, pad);
      var rotations = [];
      for (var i = 0; i < slots; i++) {
        rotations.push(Math.floor(Math.random() * 360));
      }
      cache = {
        widthBucket: widthBucket,
        heightBucket: heightBucket,
        size: size,
        positions: positions,
        rotations: rotations
      };
      fieldLayoutCache[cacheKey] = cache;
    }

    return cache;
  }

   
  function scatterPositions(count, w, h, size, pad) {
    var positions = [];
    var halfS = size / 2;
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
          line.setAttribute('stroke', '#aaa'); line.setAttribute('stroke-width', 3);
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

  function shuffleArray(arr) {
    for (var i = arr.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var tmp = arr[i]; arr[i] = arr[j]; arr[j] = tmp;
    }
    return arr;
  }

  


  window.game = {
    shuffle: function () { if (!shuffling && !checked) runShuffle(); },
    check: function () { checkAnswer(); },
    next: function () { nextChallenge(); },
    restart: function () { init(); }
  };

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      fieldLayoutCache = {};
      renderFields();
    }, 120);
  });

  init();
})();
