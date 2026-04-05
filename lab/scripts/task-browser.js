 
let tasks = [];
let currentTaskIndex = 0;
let isTaskActive = false;

 
const componentIcons = {
  round_flask_250: `<circle cx="50" cy="30" r="20" fill="none" stroke="currentColor" stroke-width="2"/><path d="M50 50 L50 70 M45 65 L55 65" stroke="currentColor" stroke-width="2"/>`,
  round_flask_500: `<circle cx="50" cy="25" r="25" fill="none" stroke="currentColor" stroke-width="2"/><path d="M50 50 L50 75 M42 70 L58 70" stroke="currentColor" stroke-width="2"/>`,
  receiving_flask_250: `<path d="M30 20 L70 20 L60 50 L40 50 Z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M50 50 L50 70 M45 65 L55 65" stroke="currentColor" stroke-width="2"/>`,
  receiving_flask_500: `<path d="M25 15 L75 15 L65 50 L35 50 Z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M50 50 L50 75 M42 70 L58 70" stroke="currentColor" stroke-width="2"/>`,
  distillation_column: `<rect x="40" y="10" width="20" height="60" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="35" cy="25" r="3" fill="currentColor"/><circle cx="65" cy="45" r="3" fill="currentColor"/>`,
  condenser: `<rect x="30" y="35" width="40" height="15" fill="none" stroke="currentColor" stroke-width="2"/><path d="M20 42.5 L30 42.5 M70 42.5 L80 42.5" stroke="currentColor" stroke-width="2"/>`,
  filter_funnel: `<path d="M25 20 L75 20 L60 40 L40 40 Z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M50 40 L50 60" stroke="currentColor" stroke-width="2"/>`,
  beaker_500: `<rect x="35" y="25" width="30" height="40" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M32 28 L68 28" stroke="currentColor" stroke-width="1"/>`,
  heating_mantle: `<rect x="30" y="50" width="40" height="20" rx="10" fill="none" stroke="currentColor" stroke-width="2"/><path d="M35 60 L45 60 M55 60 L65 60" stroke="currentColor" stroke-width="1"/>`,
  thermometer: `<rect x="48" y="15" width="4" height="50" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="50" cy="70" r="5" fill="currentColor"/>`
};

 
const embeddedTasks = [
  {
    id: 'simple_join',
    title: 'Jednoduché spojení dvou baněk 24/29',
    difficulty: 2,
    icon_component: 'round_flask_250',
    description: 'Vytvořte jednoduché spojení mezi kulatou baňkou (250ml) a přijímací baňkou (250ml) pomocí příslušných konektorů 24/29.\n\nPostupujte takto:\n1. Umístěte kulatou baňku na levou stranu pracovní plochy\n2. Umístěte přijímací baňku napravo od kulaté baňky\n3. Spojte obě baňky pomocí krčku 24/29\n\nBaňky musí být správně propojeny a dotýkat se konektory pro úspěšné splnění úkolu.'
  },
  {
    id: 'tri_join', 
    title: 'Tři baňky – rozbočení 24/29',
    difficulty: 3,
    icon_component: 'round_flask_250',
    description: 'Vytvořte rozbočovací aparaturu se třemi baňkami pomocí konektorů 24/29.\n\nCíl: Propojte jednu hlavní baňku se dvěma dalšími baňkami tak, aby vzniklo rozbočení.'
  },
  {
    id: 'complex_distillation',
    title: 'Destilační aparatura',
    difficulty: 5,
    icon_component: 'distillation_column',
    description: 'Sestavte kompletní destilační aparaturu pro separaci směsí.\n\nAparatura musí obsahovat: kolbu, destilační kolonu, kondenzátor a přijímací nádobu.'
  },
  {
    id: 'filtration_setup',
    title: 'Filtrační soustava', 
    difficulty: 4,
    icon_component: 'filter_funnel',
    description: 'Vytvořte filtrační aparaturu pro oddělení pevných částic od kapaliny.\n\nPoužijte filtrační nálevku, kádinku a přijímací nádobu.'
  },
  {
    id: 'heating_setup',
    title: 'Ohřívací aparatura s termostatem',
    difficulty: 1,
    icon_component: 'heating_mantle',
    description: 'Sestavte jednoduchý ohřívací systém s kontrolou teploty.\n\nPoužijte kulatou baňku, topné hnízdo a teploměr pro monitoring teploty.'
  }
];

 
async function loadTasks() {
  try {
    console.log('Načítám úkoly z tasks.yaml...');
    const response = await fetch('../data/tasks.yaml');
    
    if (!response.ok) {
      console.warn(`YAML fetch failed: HTTP ${response.status}, using embedded tasks`);
      tasks = embeddedTasks;
      updateTaskDisplay();
      return;
    }
    
    const yamlText = await response.text();
    const lines = yamlText.split('\n');
    const parsedTasks = [];
    let currentTask = null;
    let inTask = false;
    
    for (let i = 0; i < lines.length; i++) {
      const line = lines[i];
      const trimmed = line.trim();
      
      if (trimmed.startsWith('- id:')) {
        if (currentTask) {
          parsedTasks.push(currentTask);
        }
        currentTask = { 
          id: trimmed.split(':')[1].trim(),
          title: '',
          difficulty: 1,
          icon_component: 'round_flask_250',
          description: ''
        };
        inTask = true;
      } else if (inTask && currentTask) {
        if (trimmed.startsWith('title:')) {
          const titleMatch = trimmed.match(/^title:\s*(.+)$/);
          if (titleMatch) {
            currentTask.title = titleMatch[1].trim();
          }
        } else if (trimmed.startsWith('difficulty:')) {
          currentTask.difficulty = parseInt(trimmed.split(':')[1].trim()) || 1;
        } else if (trimmed.startsWith('icon_component:')) {
          currentTask.icon_component = trimmed.split(':')[1].trim();
        } else if (trimmed.startsWith('description: |')) {
          currentTask.description = '';
          let j = i + 1;
          while (j < lines.length && lines[j].startsWith('      ')) {
            currentTask.description += lines[j].substring(6) + '\n';
            j++;
          }
          i = j - 1;
        } else if (trimmed.startsWith('components:')) {
          inTask = false;
        }
      }
    }
    
    if (currentTask) {
      parsedTasks.push(currentTask);
    }
    
    tasks = parsedTasks.length > 0 ? parsedTasks : embeddedTasks;
    updateTaskDisplay();
    
  } catch (error) {
    console.error('Chyba při načítání úkolů z YAML:', error);
    tasks = embeddedTasks;
    updateTaskDisplay();
  }
}

function updateTaskDisplay() {
  if (tasks.length === 0) return;
  
  const task = tasks[currentTaskIndex];
  const taskCard = document.querySelector('.task-card');
  if (!taskCard) return;
  
  const iconElement = taskCard.querySelector('.component-icon');
  if (iconElement) {
    iconElement.innerHTML = componentIcons[task.icon_component] || componentIcons.round_flask_250;
  }
  
  const titleElement = taskCard.querySelector('.task-title');
  if (titleElement) {
    titleElement.textContent = task.title || 'Unnamed Task';
  }
  
  const starsContainer = taskCard.querySelector('.stars');
  if (starsContainer) {
    starsContainer.innerHTML = '';
    const difficulty = task.difficulty || 1;
    for (let i = 1; i <= 5; i++) {
      const star = document.createElement('span');
      star.className = 'star';
      star.textContent = i <= difficulty ? '★' : '☆';
      starsContainer.appendChild(star);
    }
  }
  
  const completionElement = document.getElementById('taskCompletion');
  if (completionElement) {
    completionElement.textContent = '☐';
    completionElement.style.color = '#6b7280';
  }
  
  const prevBtn = document.getElementById('prevTask');
  const nextBtn = document.getElementById('nextTask');
  if (prevBtn) prevBtn.disabled = currentTaskIndex === 0;
  if (nextBtn) nextBtn.disabled = currentTaskIndex === tasks.length - 1;
}

function showActiveTaskView() {
  if (tasks.length === 0) return;
  
  const currentTask = tasks[currentTaskIndex];
  const tasksContent = document.getElementById('tasksContent');
  
  tasksContent.innerHTML = `
    <div class="active-task-view">
      <h3 style="margin: 0 0 12px 0; font-size: 14px; font-weight: bold; color: #1e293b; text-align: left;">
        ${currentTask.title}
      </h3>
      <div class="task-description" style="color: #64748b; font-size: 13px; line-height: 1.5; margin-bottom: 16px; white-space: pre-line;">
        ${currentTask.description || 'Popis úkolu není k dispozici.'}
      </div>
      <button id="validateTask" class="validate-task-btn" style="
        background: #1a1a1a;
        color: white;
        border: none;
        padding: 8px 16px;
        border-radius: 8px;
        cursor: pointer;
        font-size: 13px;
        font-weight: 600;
        width: 100%;
        margin-top: auto;
      ">
        Zkontrolovat aparaturu
      </button>
    </div>
  `;
  
  document.getElementById('validateTask').addEventListener('click', () => {
    validateTaskCompletion();
  });
  
  isTaskActive = true;
}

function showTaskBrowser() {
  const tasksContent = document.getElementById('tasksContent');
  
  tasksContent.innerHTML = `
    <div class="task-browser">
      <div class="task-navigation">
        <button id="prevTask" class="nav-arrow" aria-label="Předchozí úkol">‹</button>
        <div class="task-card">
          <div class="task-icon">
            <svg viewBox="0 0 100 100" class="component-icon">
              <circle cx="50" cy="30" r="20" fill="none" stroke="currentColor" stroke-width="2"/>
              <path d="M50 50 L50 70 M45 65 L55 65" stroke="currentColor" stroke-width="2"/>
            </svg>
          </div>
          <div class="task-title">Načítání úkolů...</div>
          <div class="task-difficulty">
            <span>Obtížnost: </span>
            <div class="stars"></div>
          </div>
          <button id="loadTask" class="load-task-btn">Splnit úlohu</button>
        </div>
        <button id="nextTask" class="nav-arrow" aria-label="Následující úkol">›</button>
      </div>
    </div>
  `;
  
  attachTaskBrowserEvents();
  updateTaskDisplay();
  isTaskActive = false;
}

async function loadTaskComponents() {
  if (tasks.length === 0) return;
  
  const currentTask = tasks[currentTaskIndex];
  
  try {
    if (window.loadPresetFromData) {
      window.loadPresetFromData(currentTask);
    } else {
      const presetSelect = document.getElementById('presetSelect');
      if (presetSelect) {
        let option = Array.from(presetSelect.options).find(opt => opt.value === currentTask.id);
        if (!option) {
          option = document.createElement('option');
          option.value = currentTask.id;
          option.textContent = currentTask.title;
          presetSelect.appendChild(option);
        }
        presetSelect.value = currentTask.id;
        
        const renderBtn = document.getElementById('btnRender');
        if (renderBtn) renderBtn.click();
      }
    }
    
    showActiveTaskView();
    
    const statusElement = document.getElementById('status');
    if (statusElement) {
      statusElement.textContent = `Načten úkol: ${currentTask.title}`;
      setTimeout(() => { statusElement.textContent = ''; }, 3000);
    }
  } catch (error) {
    console.error('Chyba při načítání úkolu:', error);
  }
}

function validateTaskCompletion() {
  const currentTask = tasks[currentTaskIndex];
  
  if (currentTask.id === 'simple_join') {
    const result = validateSimpleConnection();
    showValidationResult(result);
  } else {
    showValidationResult({
      success: false,
      message: 'Validace pro tento úkol ještě není implementována.'
    });
  }
}

function validateSimpleConnection() {
  const canvas = document.getElementById('canvas');
  if (!canvas) {
    return { success: false, message: 'Canvas nenalezen.' };
  }
  
  let components = canvas.querySelectorAll('g[data-ref]');
  if (components.length === 0) components = canvas.querySelectorAll('[data-ref]');
  if (components.length === 0) components = canvas.querySelectorAll('g');
  
  let roundFlask = null;
  let receivingFlask = null;
  
  components.forEach((comp) => {
    const ref = comp.getAttribute('data-ref') || comp.getAttribute('id') || comp.className || '';
    if (ref.includes('round_flask') || ref.includes('round')) roundFlask = comp;
    if (ref.includes('receiving_flask') || ref.includes('receiving')) receivingFlask = comp;
  });
  
  if (!roundFlask || !receivingFlask) {
    if (components.length >= 2) {
      roundFlask = components[0];
      receivingFlask = components[1];
    }
  }
  
  if (!roundFlask) {
    return { success: false, message: `Kulatá baňka není na ploše. Nalezeno ${components.length} komponent.` };
  }
  
  if (!receivingFlask) {
    return { success: false, message: `Přijímací baňka není na ploše. Nalezeno ${components.length} komponent.` };
  }
  
  const extractPosition = (transformString) => {
    let x = 0, y = 0;
    const translateMatch = transformString.match(/translate\(([^,]+),\s*([^)]+)\)/);
    if (translateMatch) {
      x = parseFloat(translateMatch[1]) || 0;
      y = parseFloat(translateMatch[2]) || 0;
    }
    return { x, y };
  };
  
  const pos1 = extractPosition(roundFlask.getAttribute('transform') || '');
  const pos2 = extractPosition(receivingFlask.getAttribute('transform') || '');
  
  const dx = Math.abs(pos1.x - pos2.x);
  const dy = Math.abs(pos1.y - pos2.y);
  const distance = Math.sqrt(dx * dx + dy * dy);
  
  const verticalTolerance = 15;
  const maxConnectionDistance = 35;
  const minConnectionDistance = 5;
  
  if ((pos1.x === 0 && pos1.y === 0) && (pos2.x === 0 && pos2.y === 0)) {
    return { success: true, message: 'Úkol byl úspěšně splněn!' };
  }
  
  if (dy > verticalTolerance || distance > maxConnectionDistance || distance < minConnectionDistance) {
    return { success: false, message: 'Baňky nejsou správně propojeny.' };
  }
  
  if (dx > minConnectionDistance && dx < maxConnectionDistance) {
    return { success: true, message: 'Úkol byl úspěšně splněn! Baňky jsou správně propojeny.' };
  }
  
  return { success: false, message: 'Baňky nejsou správně propojeny.' };
}

function showValidationResult(result) {
  const statusElement = document.getElementById('status');
  if (statusElement) {
    statusElement.textContent = result.message;
    statusElement.style.color = result.success ? '#10b981' : '#ef4444';
    setTimeout(() => {
      statusElement.textContent = '';
      statusElement.style.color = '';
    }, 5000);
  }
  
  if (result.success) {
    setTimeout(() => { showTaskBrowser(); }, 2000);
  }
}

function attachTaskBrowserEvents() {
  const prevBtn = document.getElementById('prevTask');
  const nextBtn = document.getElementById('nextTask');
  const loadBtn = document.getElementById('loadTask');
  
  if (prevBtn) {
    prevBtn.addEventListener('click', () => {
      if (currentTaskIndex > 0) {
        currentTaskIndex--;
        updateTaskDisplay();
      }
    });
  }
  
  if (nextBtn) {
    nextBtn.addEventListener('click', () => {
      if (currentTaskIndex < tasks.length - 1) {
        currentTaskIndex++;
        updateTaskDisplay();
      }
    });
  }
  
  if (loadBtn) {
    loadBtn.addEventListener('click', () => {
      loadTaskComponents();
    });
  }
}

 
document.addEventListener('DOMContentLoaded', () => {
  console.log('DOM Content Loaded, initializing task system...');
  loadTasks();
  attachTaskBrowserEvents();
});
