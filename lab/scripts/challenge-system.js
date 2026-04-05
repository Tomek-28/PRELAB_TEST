





 
const ChallengeSystem = {
  currentChallenge: null,
  activeAttempt: null,
  timerInterval: null,
  elapsedSeconds: 0,
  isLoading: false,
  onlyIncomplete: false,  
  allChallenges: [],  
  completedIds: [],  
  completedScores: {},  
  currentUsername: null,  
  
   
  maxPoints: 100,  
  currentScore: 100,  
  hintsUsed: 0,  
  specialHintUsed: false,  
  wrongValidations: 0,  
  timePenaltyInterval: 30,  
  lastTimePenalty: 0,  
  disabled: false,  
  
   
  isClassroomMode: false,
  classroomId: null,
  classroomInfo: null,
  
   
  async init() {
     
    if (window.CLASSROOM_MODE && window.CLASSROOM_CHALLENGE_DATA) {
      this.isClassroomMode = true;
      this.classroomId = window.CLASSROOM_CHALLENGE_DATA.classroom_id;
      this.classroomInfo = window.CLASSROOM_CHALLENGE_DATA.classroom_info;
      
      console.log('[ChallengeSystem] Initializing in CLASSROOM MODE...');
      console.log('[ChallengeSystem] Classroom:', this.classroomInfo?.class_name);
      console.log('[ChallengeSystem] Task:', window.CLASSROOM_CHALLENGE_DATA.name);
      
       
      this.currentChallenge = {
        id: window.CLASSROOM_CHALLENGE_DATA.id,
        name: window.CLASSROOM_CHALLENGE_DATA.name,
        short_description: window.CLASSROOM_CHALLENGE_DATA.short_description,
        description: window.CLASSROOM_CHALLENGE_DATA.description,
        task_content: window.CLASSROOM_CHALLENGE_DATA.task_content,
        default_difficulty: window.CLASSROOM_CHALLENGE_DATA.default_difficulty,
        icon_emoji: window.CLASSROOM_CHALLENGE_DATA.icon_emoji,
        category: window.CLASSROOM_CHALLENGE_DATA.category,
        tags: window.CLASSROOM_CHALLENGE_DATA.tags,
        hint1: window.CLASSROOM_CHALLENGE_DATA.hint1,
        hint2: window.CLASSROOM_CHALLENGE_DATA.hint2,
        hint3: window.CLASSROOM_CHALLENGE_DATA.hint3,
        special_hint: window.CLASSROOM_CHALLENGE_DATA.special_hint,
        time_penalty_interval: window.CLASSROOM_CHALLENGE_DATA.time_penalty_interval || 30,
        reference_apparatus: window.CLASSROOM_CHALLENGE_DATA.reference_apparatus,
        max_points: window.CLASSROOM_CHALLENGE_DATA.max_points || 100,
        due_date: window.CLASSROOM_CHALLENGE_DATA.due_date,
        is_required: window.CLASSROOM_CHALLENGE_DATA.is_required,
        points_multiplier: window.CLASSROOM_CHALLENGE_DATA.points_multiplier || 1
      };
      
      this.timePenaltyInterval = this.currentChallenge.time_penalty_interval;
      this.maxPoints = parseInt(this.currentChallenge.max_points) || 100;
      this.currentScore = this.maxPoints;
      
       
      this.renderClassroomChallengeCard();
      this.attachEventListeners();
      return;
    }
    
     
    console.log('[ChallengeSystem] Initializing v2.0...');
    
    try {
       
      await this.checkActiveAttempt();
    } catch (e) {
      console.log('[ChallengeSystem] No active attempt or not logged in');
    }
    
     
    await this.loadCompletedChallenges();
    
     
    await this.loadChallengeCount();
    
     
    if (!this.activeAttempt) {
      await this.loadRandomChallenge();
    }
    
     
    this.attachEventListeners();
  },
  
   
  async loadChallengeCount() {
    try {
      const response = await fetch('api/challenges.php?action=count');
      if (response.ok) {
        const data = await response.json();
        if (data.success && data.count !== undefined) {
          this.totalChallenges = data.count;
          const countEl = document.getElementById('challengeCount');
          if (countEl) {
            countEl.textContent = '';
          }
        }
      }
    } catch (e) {
      console.log('[ChallengeSystem] Could not load challenge count:', e);
    }
  },
  
   
  async loadCompletedChallenges() {
    try {
      const response = await fetch('api/challenges.php?action=completed');
      console.log('[ChallengeSystem] Loading completed challenges...');
      
      if (response.ok) {
        const data = await response.json();
        console.log('[ChallengeSystem] Completed response:', data);
        
        if (data.success) {
          this.completedIds = data.completed_ids || [];
          this.completedScores = data.scores || {};  
          console.log('[ChallengeSystem] Loaded completed IDs from server:', this.completedIds);
          console.log('[ChallengeSystem] Loaded scores:', this.completedScores);
          
           
          localStorage.setItem('prelab_completed_challenges', JSON.stringify(this.completedIds));
          localStorage.setItem('prelab_completed_scores', JSON.stringify(this.completedScores));
          
           
          if (data.username) {
            this.currentUsername = data.username;
            console.log('[ChallengeSystem] Current username:', this.currentUsername);
          }
        }
      }
    } catch (e) {
      console.log('[ChallengeSystem] Could not load completed challenges from server:', e);
       
      try {
        const stored = localStorage.getItem('prelab_completed_challenges');
        if (stored) {
          this.completedIds = JSON.parse(stored);
          console.log('[ChallengeSystem] Loaded completed IDs from localStorage:', this.completedIds);
        }
        const storedScores = localStorage.getItem('prelab_completed_scores');
        if (storedScores) {
          this.completedScores = JSON.parse(storedScores);
        }
      } catch (e2) {
        console.log('[ChallengeSystem] Could not load from localStorage');
      }
    }
  },
  
   
  markChallengeCompleted(challengeId, score = 0) {
    if (!this.completedIds.includes(challengeId)) {
      this.completedIds.push(challengeId);
    }
     
    const currentScore = this.completedScores[challengeId] || 0;
    if (score > currentScore) {
      this.completedScores[challengeId] = score;
    }
    localStorage.setItem('prelab_completed_challenges', JSON.stringify(this.completedIds));
    localStorage.setItem('prelab_completed_scores', JSON.stringify(this.completedScores));
  },
  
   
  clearWorkspace() {
    console.log('[ChallengeSystem] Clearing workspace...');
    
     
    if (typeof window.clearSVG === 'function') {
      window.clearSVG();
      console.log('[ChallengeSystem] Cleared SVG canvas');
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
    
     
    if (window.currentGroups) {
      for (const key of Object.keys(window.currentGroups)) {
        delete window.currentGroups[key];
      }
    }
    
     
    if (window.textInstances) window.textInstances.clear();
    if (window.instanceParams) window.instanceParams.clear();
    if (window.instanceFlips) window.instanceFlips.clear();
    if (window.instanceRotations) window.instanceRotations.clear();
    if (window.instanceRotationCenters) window.instanceRotationCenters.clear();
    
     
    if (typeof DockingEngine !== 'undefined') {
      if (DockingEngine.components) DockingEngine.components.clear();
      if (DockingEngine.connections) DockingEngine.connections.clear();
      console.log('[ChallengeSystem] Cleared DockingEngine');
    }
    
     
    const canvas = document.getElementById('labCanvas');
    if (canvas) {
      const components = canvas.querySelectorAll('.component, .lab-component, [data-component-id]');
      components.forEach(el => el.remove());
      console.log('[ChallengeSystem] Removed', components.length, 'DOM elements');
    }
    
     
    const viewport = document.getElementById('viewport');
    if (viewport) {
       
      const connections = viewport.querySelectorAll('line, path.connection, .connection-line');
      connections.forEach(el => el.remove());
    }
    
    console.log('[ChallengeSystem] Workspace cleared successfully');
  },
  
   
  async checkActiveAttempt() {
    try {
      const response = await fetch('api/challenges.php?action=active_attempt');
      
      if (!response.ok) {
        console.log('[ChallengeSystem] Active attempt check failed (user may not be logged in)');
        return;
      }
      
      const data = await response.json();
      if (data.success && data.has_active_attempt) {
        this.activeAttempt = data.attempt;
        this.currentChallenge = {
          id: data.attempt.challenge_id,
          name: data.attempt.challenge_name,
          task_content: data.attempt.task_content
        };
        this.elapsedSeconds = data.attempt.current_duration_seconds || 0;
        this.showActiveTaskView();
        this.startTimer();
      }
    } catch (error) {
      console.error('[ChallengeSystem] Error checking active attempt:', error);
    }
  },
  
   
  async loadRandomChallenge(excludeCurrentId = null) {
    if (this.isLoading) return;
    this.isLoading = true;
    
    try {
      this.showLoading();
      
       
      let url = 'api/challenges.php?action=random';
      
       
      let excludeIds = [...this.completedIds];
      
       
      if (excludeCurrentId) {
        excludeIds.push(excludeCurrentId);
      }
      
      if (this.onlyIncomplete && excludeIds.length > 0) {
        url += '&exclude=' + excludeIds.join(',');
      } else if (excludeCurrentId) {
         
        url += '&exclude=' + excludeCurrentId;
      }
      
      const response = await fetch(url);
      
       
      if (!response.ok) {
        const errorText = await response.text();
        console.error('[ChallengeSystem] HTTP Error:', response.status, errorText);
        throw new Error(`HTTP ${response.status}: ${errorText.substring(0, 100)}`);
      }
      
      const data = await response.json();
      console.log('[ChallengeSystem] Received data:', data);
      
      if (data.success && data.challenge) {
        this.currentChallenge = data.challenge;
         
        this.timePenaltyInterval = data.challenge.time_penalty_interval || 30;
         
        this.maxPoints = parseInt(data.challenge.max_points) || 100;
        this.currentScore = this.maxPoints;
        console.log('[ChallengeSystem] Challenge loaded:', data.challenge.name, 'source:', data.source, 'penalty interval:', this.timePenaltyInterval, 'max_points:', this.maxPoints);
        this.renderChallengeCard();
      } else {
        console.error('[ChallengeSystem] API Error:', data.error);
        this.showError(data.error || 'Žádná úloha není k dispozici');
      }
    } catch (error) {
      console.error('[ChallengeSystem] Error loading challenge:', error);
      this.showError('Chyba při načítání úlohy: ' + error.message);
    } finally {
      this.isLoading = false;
    }
  },
  
   
  showLoading() {
    const content = document.getElementById('tasksContent');
    if (!content) return;
    
    content.innerHTML = `
      <div class="challenge-loading">
        <div class="loading-spinner"></div>
        <span>Načítám náhodnou úlohu...</span>
      </div>
    `;
  },
  
   
  showError(message) {
    const content = document.getElementById('tasksContent');
    if (!content) return;
    
    content.innerHTML = `
      <div class="challenge-error">
        <span class="material-symbols-rounded" style="font-size:32px;">warning</span>
        <span>${message}</span>
        <button onclick="ChallengeSystem.loadRandomChallenge()" class="retry-btn">
          Zkusit znovu
        </button>
      </div>
    `;
  },
  
   
  renderChallengeCard() {
    const content = document.getElementById('tasksContent');
    if (!content || !this.currentChallenge) return;
    this.restoreTasksTitle();
    const challenge = this.currentChallenge;
    const isCompleted = this.completedIds.includes(challenge.id);
    const difficulty = Math.round(challenge.default_difficulty || 2);
    const emoji = challenge.icon_emoji || '⚗️';
    const shortDesc = challenge.short_description || challenge.description || '';
    let tags = [];
    try { tags = typeof challenge.tags === 'string' ? JSON.parse(challenge.tags) : (challenge.tags || []); } catch(e) { tags = []; }
    let tagsHtml = tags.map(tag => `<span class="challenge-tag">${this.formatTagLabel(tag)}</span>`).join('');
    let starsHtml = '';
    for (let i = 1; i <= 5; i++) { starsHtml += `<span class="difficulty-dot ${i <= difficulty ? 'filled' : 'empty'}"></span>`; }
    content.innerHTML = `
      <div class="challenge-card-v2 ${isCompleted ? 'completed' : ''}">
        <div class="challenge-card-header">
          <span class="challenge-type-pill">NÁHODNÁ ÚLOHA</span>
          <div class="challenge-toolbar">
            <label class="filter-checkbox" title="Zobrazit pouze nesplněné úlohy">
               <input type="checkbox" id="onlyIncompleteFilter" ${this.onlyIncomplete ? 'checked' : ''}>
               <div class="checkmark"></div>
               <span>Pouze nové</span>
            </label>
            <button id="shuffleBtn" class="shuffle-btn" title="Načíst jinou úlohu">
               <span class="material-symbols-rounded" style="font-size:18px;">shuffle</span>
            </button>
          </div>
        </div>
        <div class="challenge-card-body">
          <div class="challenge-main-row">
            <div class="challenge-orb"><div class="challenge-emoji">${emoji}</div></div>
            <div>
              <h3 class="challenge-name">
                ${challenge.name || 'Neznámá úloha'}
                ${isCompleted ? `<span class="completed-badge" title="Tuto úlohu už máte splněnou"><span class="material-symbols-rounded" style="font-size:13px;line-height:1;">history</span> Opakování</span>` : ''}
              </h3>
              ${shortDesc ? `<p class="challenge-description">${shortDesc}</p>` : ''}
            </div>
          </div>
          ${tags.length > 0 ? `<div class="challenge-tags">${tagsHtml}</div>` : ''}
          <div class="challenge-meta">
            <div class="meta-item difficulty">
               <span class="meta-label">Obtížnost</span>
               <div class="difficulty-dots">${starsHtml}</div>
            </div>
            ${challenge.estimated_duration ? `
            <div class="meta-item duration">
               <span class="meta-label">Čas</span>
               <span class="meta-value">~${challenge.estimated_duration} min</span>
            </div>` : ''}
          </div>
        </div>
        <div class="challenge-card-footer">
          <button id="startChallenge" class="start-challenge-btn">
            <span class="material-symbols-rounded" style="font-size:22px;line-height:1;">play_arrow</span>
            ${isCompleted ? 'Opakovat úlohu' : 'Splnit úlohu'}
          </button>
        </div>
      </div>    `;
    document.getElementById('shuffleBtn')?.addEventListener('click', () => this.shuffleChallenge());
    document.getElementById('onlyIncompleteFilter')?.addEventListener('change', (e) => { this.onlyIncomplete = e.target.checked; this.loadRandomChallenge(); });
    document.getElementById('startChallenge')?.addEventListener('click', () => this.showChallengeModal());
  },

   
  renderClassroomChallengeCard() {
    const content = document.getElementById('tasksContent');
    if (!content || !this.currentChallenge) return;
    this.restoreTasksTitle();
    const challenge = this.currentChallenge;
    const difficulty = Math.round(challenge.default_difficulty || 2);
    const emoji = challenge.icon_emoji || '⚗️';
    const shortDesc = challenge.short_description || challenge.description || '';
    const accentColor = this.classroomInfo?.color || '#6366f1';
    const className = this.classroomInfo?.class_name || 'Učebna';
    let tags = []; try { tags = typeof challenge.tags === 'string' ? JSON.parse(challenge.tags) : (challenge.tags || []); } catch(e) { tags = []; }
    let tagsHtml = tags.map(t => `<span class="challenge-tag">${this.formatTagLabel(t)}</span>`).join('');
    let starsHtml = ''; for (let i = 1; i <= 5; i++) { starsHtml += `<span class="difficulty-dot ${i <= difficulty ? 'filled' : 'empty'}"></span>`; }
    let badgesHtml = '';
    if (challenge.is_required) badgesHtml += '<span class="classroom-badge required"><span class="material-symbols-rounded" style="font-size:12px;line-height:1;">check_circle</span> Povinná</span>';
    let dueMetaHtml = '';
    if (challenge.due_date) {
      const dueDate = new Date(challenge.due_date);
      const isOverdue = dueDate < new Date();
      badgesHtml += `<span class="classroom-badge due${isOverdue ? ' overdue' : ''}"><span class="material-symbols-rounded" style="font-size:12px;line-height:1;">event</span> ${dueDate.toLocaleDateString('cs-CZ')}</span>`;
      dueMetaHtml = `<span class="meta-value">${isOverdue ? 'Po termínu' : dueDate.toLocaleDateString('cs-CZ')}</span>`;
    }
    content.innerHTML = `
      <div class="challenge-card-v2 classroom-card-v2" style="--class-accent:${accentColor};">
        <div class="challenge-card-header">
          <div class="challenge-toolbar classroom-toolbar">
            <span class="challenge-type-pill classroom-pill">
              <span class="material-symbols-rounded" style="font-size:13px;line-height:1">school</span>
              Úloha z učebny
            </span>
            <span class="classroom-name" title="${className}">${className}</span>
          </div>
        </div>
        <div class="challenge-card-body">
          <div class="challenge-main-row">
            <div class="challenge-orb classroom-orb"><div class="challenge-emoji">${emoji}</div></div>
            <div>
              <h3 class="challenge-name">${challenge.name || 'Neznámá úloha'}</h3>
              ${badgesHtml ? `<div class="classroom-badges">${badgesHtml}</div>` : ''}
              ${shortDesc ? `<p class="challenge-description">${shortDesc}</p>` : ''}
            </div>
          </div>
          ${tags.length > 0 ? `<div class="challenge-tags">${tagsHtml}</div>` : ''}
          <div class="challenge-meta">
            <div class="meta-item difficulty">
              <span class="meta-label">Obtížnost</span>
              <div class="difficulty-dots">${starsHtml}</div>
            </div>
            ${challenge.estimated_duration ? `
            <div class="meta-item duration">
              <span class="meta-label">Čas</span>
              <span class="meta-value">~${challenge.estimated_duration} min</span>
            </div>` : ''}
            ${dueMetaHtml ? `
            <div class="meta-item duration">
              <span class="meta-label">Termín</span>
              ${dueMetaHtml}
            </div>` : ''}
          </div>
        </div>
        <div class="challenge-card-footer">
          <button id="startChallengeClassroom" class="start-challenge-btn">
            <span class="material-symbols-rounded" style="font-size:20px;line-height:1;">play_arrow</span>
            Začít plnit úlohu
          </button>
        </div>
      </div>
    `;
    document.getElementById('startChallengeClassroom')?.addEventListener('click', () => this.showChallengeModal());
  },
   
  async shuffleChallenge() {
     
    const currentId = this.currentChallenge?.id;
    
     
    if (this.activeAttempt) {
      try {
        const formData = new FormData();
        formData.append('action', 'abandon');
        formData.append('attempt_id', this.activeAttempt.id);
        await fetch('api/challenges.php', { method: 'POST', body: formData });
      } catch (e) {
        console.log('[ChallengeSystem] Could not abandon previous attempt');
      }
      
      this.stopTimer();
      this.activeAttempt = null;
      this.elapsedSeconds = 0;
    }
    
     
    this.hintsUsed = 0;
    this.maxPoints = parseInt(this.currentChallenge?.max_points) || 100;
    this.currentScore = this.maxPoints;
    this.wrongValidations = 0;
    this.specialHintUsed = false;
    
    const card = document.querySelector('.challenge-card-v2');
    if (card) {
      card.classList.add('shuffling');
      setTimeout(async () => {
        await this.loadRandomChallenge(currentId);
        card.classList.remove('shuffling');
      }, 200);
    } else {
      await this.loadRandomChallenge(currentId);
    }
  },
  
   
  showChallengeModal() {
    if (!this.currentChallenge) return;
    
    const challenge = this.currentChallenge;
     
    const ratingCount = parseInt(challenge.rating_count || 0);
    const userRating = ratingCount > 0 ? Math.round(parseFloat(challenge.avg_rating) || 5) : 5;
    const taskContent = this.removeFirstHeadingFromTaskContent(challenge.task_content);
    
     
    const avgTime = challenge.avg_completion_time ? this.formatTime(parseInt(challenge.avg_completion_time)) : null;
    
     
    let starsHtml = '';
    for (let i = 1; i <= 5; i++) {
      starsHtml += `<span class="star ${i <= userRating ? '' : 'empty'}">${i <= userRating ? '★' : '☆'}</span>`;
    }
    
     
    let modal = document.getElementById('challengeModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'challengeModal';
      modal.className = 'challenge-modal';
      document.body.appendChild(modal);
    }
    
    modal.innerHTML = `
      <div class="challenge-modal-content">
        <div class="challenge-modal-header">
          <h3>${challenge.name}</h3>
          <button class="close-modal-btn" onclick="ChallengeSystem.hideChallengeModal()">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>
        
        <div class="challenge-modal-body">
          <div class="challenge-meta">
            <div class="meta-item rating-meta">
              <span class="meta-label">Hodnocení:</span>
              <div class="rating-stack">
                <div class="stars">${starsHtml}</div>
              </div>
            </div>
            ${avgTime ? `
              <div class="meta-item">
                <span class="meta-label">Průměrný čas:</span>
                <span class="meta-value avg-time"><span class="material-symbols-rounded" style="font-size:14px;vertical-align:-2px;">schedule</span> ${avgTime}</span>
              </div>
            ` : (challenge.estimated_duration ? `
              <div class="meta-item">
                <span class="meta-label">Odhadovaný čas:</span>
                <span class="meta-value"><span class="material-symbols-rounded" style="font-size:14px;vertical-align:-2px;">schedule</span> ~${challenge.estimated_duration} min</span>
              </div>
            ` : '')}
            ${challenge.category ? `
              <div class="meta-item">
                <span class="meta-label">Kategorie:</span>
                <span class="meta-value">${challenge.category}</span>
              </div>
            ` : ''}
          </div>

          ${challenge.description ? `<div class="challenge-long-desc">${challenge.description}</div>` : ''}
          
          <div class="challenge-task-content">
            ${taskContent || '<p>Zadání úlohy není k dispozici.</p>'}
          </div>
        </div>
        
        <div class="challenge-modal-footer">
          <button class="challenge-btn cancel" onclick="ChallengeSystem.hideChallengeModal()">
            Zrušit
          </button>
          <button class="challenge-btn start" onclick="ChallengeSystem.startChallenge()">
            <span class="material-symbols-rounded" style="font-size:16px;">play_arrow</span>
            Začít plnit
          </button>
        </div>
      </div>
    `;
    
    modal.classList.add('active');
  },
  
   
  hideChallengeModal() {
    const modal = document.getElementById('challengeModal');
    if (modal) {
      modal.classList.remove('active');
    }
  },
  
   
  showTaskDescriptionModal() {
    if (!this.currentChallenge) return;
    
    const challenge = this.currentChallenge;
    const taskContent = this.removeFirstHeadingFromTaskContent(challenge.task_content);
    
     
    let modal = document.getElementById('challengeModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'challengeModal';
      modal.className = 'challenge-modal';
      document.body.appendChild(modal);
    }
    
    modal.innerHTML = `
      <div class="challenge-modal-content">
        <div class="challenge-modal-header">
          <h3>${challenge.name}</h3>
          <button class="close-modal-btn" onclick="ChallengeSystem.hideChallengeModal()">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>
        
        <div class="challenge-modal-body">
          <div class="challenge-meta">
            ${challenge.category ? `
              <div class="meta-item">
                <span class="meta-label">Kategorie:</span>
                <span class="meta-value">${challenge.category}</span>
              </div>
            ` : ''}
            <div class="meta-item">
              <span class="meta-label">Aktuální čas:</span>
              <span class="meta-value"><span class="material-symbols-rounded" style="font-size:15px;vertical-align:-3px">schedule</span> ${this.formatTime(this.elapsedSeconds)}</span>
            </div>
            <div class="meta-item">
              <span class="meta-label">Body:</span>
              <span class="meta-value">${this.currentScore} bodů</span>
            </div>
          </div>

          ${challenge.description ? `<div class="challenge-long-desc">${challenge.description}</div>` : ''}
          
          <div class="challenge-task-content">
            ${taskContent || '<p>Zadání úlohy není k dispozici.</p>'}
          </div>
        </div>
        
        <div class="challenge-modal-footer">
          <button class="challenge-btn start" onclick="ChallengeSystem.hideChallengeModal()">
            <span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px">arrow_back</span>
            Zpět k plnění
          </button>
        </div>
      </div>
    `;
    
    modal.classList.add('active');
  },

  removeFirstHeadingFromTaskContent(taskContent) {
    if (!taskContent || typeof taskContent !== 'string') return taskContent;

    const wrapper = document.createElement('div');
    wrapper.innerHTML = taskContent;

    const firstHeading = wrapper.querySelector('h1, h2, h3, h4, h5, h6');
    if (firstHeading) {
      firstHeading.remove();
    }

    return wrapper.innerHTML.trim();
  },
  
   
  async startChallenge() {
    if (!this.currentChallenge) return;
    
    try {
       
       
      this.clearWorkspace();
      
       
      if (typeof window.ensureDefaultTableOnEmptyCanvas === 'function') {
        window.ensureDefaultTableOnEmptyCanvas();
      } else if (typeof window.autoInsertTable === 'function') {
        window.autoInsertTable();
      }
      
       
      if (this.isClassroomMode) {
         
        this.activeAttempt = {
          id: 'classroom_' + Date.now(),
          challenge_id: this.currentChallenge.id,
          classroom_id: this.classroomId,
          started_at: new Date().toISOString()
        };
        this.elapsedSeconds = 0;
        
         
        this.hideChallengeModal();
        this.showActiveTaskView();
        this.startTimer();
        
        console.log('[ChallengeSystem] Classroom challenge started:', this.currentChallenge.name);
        return;
      }
      
       
      const formData = new FormData();
      formData.append('action', 'start');
      formData.append('challenge_id', this.currentChallenge.id);
      
      const response = await fetch('api/challenges.php', {
        method: 'POST',
        body: formData
      });
      
      const data = await response.json();
      
      if (data.success) {
        this.activeAttempt = {
          id: data.attempt_id,
          challenge_id: this.currentChallenge.id,
          started_at: data.started_at
        };
        this.elapsedSeconds = 0;
        
         
        this.hideChallengeModal();
        this.showActiveTaskView();
        this.startTimer();
        
         
        window.dispatchEvent(new CustomEvent('challengeStarted', {
          detail: {
            challengeId: this.currentChallenge.id,
            challengeName: this.currentChallenge.name,
            attemptId: data.attempt_id
          }
        }));
      } else {
        alert('Chyba: ' + (data.error || 'Nepodařilo se zahájit úlohu'));
      }
    } catch (error) {
      console.error('[ChallengeSystem] Error starting challenge:', error);
      alert('Chyba při zahajování úlohy');
    }
  },
  
   
  showActiveTaskView() {
    this.hideTasksTitle();
    
    const content = document.getElementById('tasksContent');
    if (!content) return;
    
    content.innerHTML = `
      <div class="active-challenge-view">
        <div class="active-task-strip" role="status" aria-live="polite">
          <span class="active-task-strip-label">Čas plnění</span>
          <span id="challengeTimer" class="active-task-strip-timer">00:00</span>
        </div>

        <div class="score-display">
          <div class="score-value">
            <span id="scoreCounter">${this.currentScore}</span>
            <span class="score-label">bodů</span>
          </div>
          <div class="score-progress">
            <div class="score-bar" id="scoreBar" style="width: ${Math.round((this.currentScore / (this.maxPoints || 100)) * 100)}%"></div>
          </div>
        </div>
        
        <div class="challenge-actions">
          <button id="checkChallengeBtn" class="challenge-action-btn primary">
            <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">check_circle</span>
            Zkontrolovat úlohu
          </button>
          <button id="showTaskDescBtn" class="challenge-action-btn secondary">
            <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">description</span>
            Zobrazit zadání
          </button>
        </div>
        
        <div class="hints-section">
          <div class="hints-header">
            <span class="hints-title"><span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px">lightbulb</span> Nápovědy</span>
            <span class="hints-cost">-15 bodů / nápověda</span>
          </div>
          <div class="hints-buttons">
            <button class="hint-btn ${this.hintsUsed >= 1 ? 'used' : ''}" data-hint="1" ${this.hintsUsed >= 1 ? 'disabled' : ''}>
              <span class="hint-icon">💡</span>
              <span class="hint-label">${this.hintsUsed >= 1 ? 'Použito' : 'Nápověda 1'}</span>
            </button>
            <button class="hint-btn ${this.hintsUsed >= 2 ? 'used' : ''}" data-hint="2" ${this.hintsUsed >= 2 ? 'disabled' : ''}>
              <span class="hint-icon">💡</span>
              <span class="hint-label">${this.hintsUsed >= 2 ? 'Použito' : 'Nápověda 2'}</span>
            </button>
            <button class="hint-btn ${this.hintsUsed >= 3 ? 'used' : ''}" data-hint="3" ${this.hintsUsed >= 3 ? 'disabled' : ''}>
              <span class="hint-icon">💡</span>
              <span class="hint-label">${this.hintsUsed >= 3 ? 'Použito' : 'Nápověda 3'}</span>
            </button>
          </div>
          <div class="special-hint-section">
            <button id="specialHintBtn" class="special-hint-btn ${this.specialHintUsed ? 'used' : ''}" ${this.specialHintUsed ? 'disabled' : ''}>
              <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">extension</span>
              <span class="special-hint-text">
                ${this.specialHintUsed ? 'Komponenty vloženy' : 'Vložit komponenty (-25 bodů)'}
              </span>
            </button>
            <p class="special-hint-desc">Přidá potřebné komponenty na plochu</p>
          </div>
        </div>
        
        <div class="leaderboard-section" id="leaderboardSection">
          <div class="leaderboard-header">
            <span><span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px">emoji_events</span> Nejvíce bodů</span>
          </div>
          <div class="leaderboard-content" id="leaderboardContent">
            <div class="leaderboard-loading">
              <span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px;animation:spin 1s linear infinite">progress_activity</span> Načítám...
            </div>
          </div>
        </div>
        
        <div class="challenge-abandon">
          <button id="abandonChallengeBtn" class="challenge-abandon-btn">
            <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px;">close</span>
            Ukončit úlohu
          </button>
        </div>
      </div>
    `;
    
     
    document.getElementById('checkChallengeBtn')?.addEventListener('click', () => this.validateChallenge());
    document.getElementById('abandonChallengeBtn')?.addEventListener('click', () => this.abandonChallenge());
    document.getElementById('specialHintBtn')?.addEventListener('click', () => this.useSpecialHint());
    document.getElementById('showTaskDescBtn')?.addEventListener('click', () => this.showTaskDescriptionModal());
    
     
    document.querySelectorAll('.hint-btn:not(.used)').forEach(btn => {
      btn.addEventListener('click', (e) => {
        const hintNum = parseInt(e.currentTarget.dataset.hint);
        this.useHint(hintNum);
      });
    });
    
     
    this.loadLeaderboard();
  },

  hideTasksTitle() {
    const titleEl = document.getElementById('tasksTitle');
    if (!titleEl) return;
    titleEl.classList.add('task-title-hidden');
    titleEl.setAttribute('aria-hidden', 'true');

    if (this.isClassroomMode) {
      const panel = document.querySelector('.classroom-challenge-panel');
      panel?.classList.add('challenge-active');
    }
  },

  restoreTasksTitle() {
    const titleEl = document.getElementById('tasksTitle');
    if (!titleEl) return;
    titleEl.classList.remove('task-title-hidden');
    titleEl.removeAttribute('aria-hidden');

    if (this.isClassroomMode) {
      const panel = document.querySelector('.classroom-challenge-panel');
      panel?.classList.remove('challenge-active');
    }

    titleEl.textContent = this.isClassroomMode
      ? (this.currentChallenge?.name || 'Aktivní úloha')
      : 'Náhodná úloha';
  },

  formatTagLabel(tag) {
    return String(tag || '').replace(/[_-]+/g, ' ').trim();
  },
  
   
  startTimer() {
    if (this.timerInterval) {
      clearInterval(this.timerInterval);
    }
    
     
    this.maxPoints = parseInt(this.currentChallenge?.max_points) || 100;
    this.currentScore = this.maxPoints;
    this.hintsUsed = 0;
    this.specialHintUsed = false;
    this.wrongValidations = 0;
    this.lastTimePenalty = 0;
    
     
    if (this.currentChallenge?.time_penalty_interval) {
      this.timePenaltyInterval = parseInt(this.currentChallenge.time_penalty_interval);
    }
    
    this.updateTimerDisplay();
    this.updateScoreDisplay();
    
    this.timerInterval = setInterval(() => {
      this.elapsedSeconds++;
      this.updateTimerDisplay();
      
       
      if (this.timePenaltyInterval > 0 && this.elapsedSeconds > 0) {
        const penaltyCount = Math.floor(this.elapsedSeconds / this.timePenaltyInterval);
        if (penaltyCount > this.lastTimePenalty) {
          const newPenalties = penaltyCount - this.lastTimePenalty;
          this.applyPenalty(newPenalties, 'time');
          this.lastTimePenalty = penaltyCount;
        }
      }
    }, 1000);
  },
  
   
  stopTimer() {
    if (this.timerInterval) {
      clearInterval(this.timerInterval);
      this.timerInterval = null;
    }
  },
  
   
  updateTimerDisplay() {
    const minutes = Math.floor(this.elapsedSeconds / 60);
    const seconds = this.elapsedSeconds % 60;
    const timeStr = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    
    const timerEl = document.getElementById('challengeTimer');
    if (timerEl) {
      timerEl.textContent = timeStr;
    }
  },
  
   
  updateScoreDisplay() {
    const scoreEl = document.getElementById('scoreCounter');
    const scoreBar = document.getElementById('scoreBar');
    const maxPts = this.maxPoints || 100;
    
    if (scoreEl) {
      scoreEl.textContent = Math.max(0, this.currentScore);
      
       
      const parent = scoreEl.closest('.score-display');
      if (parent) {
        const pct = (this.currentScore / maxPts) * 100;
        parent.classList.remove('score-high', 'score-medium', 'score-low');
        if (pct >= 70) {
          parent.classList.add('score-high');
        } else if (pct >= 40) {
          parent.classList.add('score-medium');
        } else {
          parent.classList.add('score-low');
        }
      }
    }
    
    if (scoreBar) {
       
      const barPct = Math.max(0, (this.currentScore / maxPts) * 100);
      scoreBar.style.width = barPct + '%';
    }
  },
  
   
  applyPenalty(amount, reason) {
    this.currentScore = Math.max(0, this.currentScore - amount);
    this.updateScoreDisplay();
    
     
    const scoreEl = document.getElementById('scoreCounter');
    if (scoreEl) {
      scoreEl.classList.add('penalty-flash');
      setTimeout(() => scoreEl.classList.remove('penalty-flash'), 300);
    }
    
    console.log(`[ChallengeSystem] Penalty: -${amount} (${reason}), new score: ${this.currentScore}`);
  },
  
   
  async validateChallenge() {
    if (!this.activeAttempt) {
      alert('Žádná aktivní úloha');
      return;
    }
    
     
    const userApparatus = this.getCurrentApparatus();
    
     
    console.log('[ChallengeSystem] === VALIDATION DEBUG ===');
    console.log('[ChallengeSystem] Classroom mode:', this.isClassroomMode);
    console.log('[ChallengeSystem] Components count:', userApparatus?.components?.length || 0);
    console.log('[ChallengeSystem] Components:', userApparatus?.components);
    console.log('[ChallengeSystem] Connections count:', userApparatus?.connections?.length || 0);
    console.log('[ChallengeSystem] Connections:', userApparatus?.connections);
    console.log('[ChallengeSystem] ========================');
    
    if (!userApparatus || userApparatus.components.length === 0) {
      this.showValidationErrorModal('Vaše aparatura je prázdná', 'Přidejte komponenty na pracovní plochu a propojte je podle zadání.');
      return;
    }
    
    try {
       
      if (this.isClassroomMode) {
        const formData = new FormData();
        formData.append('action', 'validate_classroom');
        formData.append('classroom_id', this.classroomId);
        formData.append('task_id', this.currentChallenge.id);
        formData.append('user_apparatus', JSON.stringify(userApparatus));
        formData.append('current_score', this.currentScore);
        formData.append('time_seconds', this.elapsedSeconds);
        
        const { response, data, rawBody } = await this.requestValidationResponse(formData, 'classroom');
        console.log('[ChallengeSystem] Classroom validation response:', data);
        
        if (data.success) {
          if (data.is_valid) {
             
            this.stopTimer();
            this.showClassroomCompletionModal(data);
          } else {
             
            this.wrongValidations++;
            this.applyPenalty(10, 'wrong_validation');
            this.showValidationErrorModal(
              data.message || 'Aparatura není správná',
              this.buildValidationHints(data)
            );
          }
        } else {
          this.showValidationServiceIssue(data, {
            mode: 'classroom',
            status: response.status,
            statusText: response.statusText,
            rawBody
          });
        }
        return;
      }
      
       
      const formData = new FormData();
      formData.append('action', 'validate');
      formData.append('attempt_id', this.activeAttempt.id);
      formData.append('user_apparatus', JSON.stringify(userApparatus));
      formData.append('current_score', this.currentScore);
      
      const { response, data, rawBody } = await this.requestValidationResponse(formData, 'challenge');
      
       
      console.log('[ChallengeSystem] === SERVER RESPONSE ===');
      console.log('[ChallengeSystem] Response:', data);
      if (data.debug) {
        console.log('[ChallengeSystem] Debug info:', data.debug);
      }
      if (data.save_debug) {
        console.log('[ChallengeSystem] SAVE DEBUG:', data.save_debug);
        console.log('[ChallengeSystem] user_id:', data.user_id, 'challenge_id:', data.challenge_id);
      }
      console.log('[ChallengeSystem] =======================');
      
      if (data.success) {
        if (data.is_valid) {
           
          this.stopTimer();
          this.showCompletionModal(data);
        } else {
           
          this.wrongValidations++;
          this.applyPenalty(10, 'wrong_validation');
          this.showValidationErrorModal(
            data.message || 'Aparatura není správná',
            this.buildValidationHints(data)
          );
        }
      } else {
        this.showValidationServiceIssue(data, {
          mode: 'challenge',
          status: response.status,
          statusText: response.statusText,
          rawBody
        });
      }
    } catch (error) {
      this.showValidationServiceIssue(null, {
        mode: this.isClassroomMode ? 'classroom' : 'challenge',
        error,
        status: error?.validationResponse?.status,
        statusText: error?.validationResponse?.statusText,
        rawBody: error?.validationResponse?.rawBody
      });
    }
  },

  async requestValidationResponse(formData, mode = 'challenge') {
    const response = await fetch('api/challenges.php', {
      method: 'POST',
      body: formData
    });

    const rawBody = await response.text();
    const data = this.parseValidationResponsePayload(rawBody, response, mode);

    if (!response.ok) {
      console.error(`[ChallengeSystem] ${mode} validation HTTP error`, {
        status: response.status,
        statusText: response.statusText,
        data,
        rawBody
      });
    }

    return { response, data, rawBody };
  },

  parseValidationResponsePayload(rawBody, response, mode = 'challenge') {
    if (!rawBody || !rawBody.trim()) {
      return null;
    }

    try {
      return JSON.parse(rawBody);
    } catch (parseError) {
      const jsonStart = rawBody.indexOf('{');
      const jsonEnd = rawBody.lastIndexOf('}');

      if (jsonStart !== -1 && jsonEnd > jsonStart) {
        const candidateJson = rawBody.slice(jsonStart, jsonEnd + 1);

        try {
          const recoveredData = JSON.parse(candidateJson);
          console.warn(`[ChallengeSystem] ${mode} validation response contained extra output around JSON`, {
            status: response.status,
            statusText: response.statusText,
            rawBody,
            recoveredData
          });
          return recoveredData;
        } catch (recoveryError) {
          console.error(`[ChallengeSystem] ${mode} validation JSON recovery failed`, {
            status: response.status,
            statusText: response.statusText,
            rawBody,
            recoveryError
          });
        }
      }

      console.error(`[ChallengeSystem] ${mode} validation returned invalid JSON`, {
        status: response.status,
        statusText: response.statusText,
        rawBody,
        parseError
      });

      parseError.validationResponse = {
        mode,
        status: response.status,
        statusText: response.statusText,
        rawBody
      };

      throw parseError;
    }
  },

  showValidationServiceIssue(data = null, context = {}) {
    const relevantMessage = this.getRelevantValidationServiceMessage(data);
    const logPayload = {
      mode: context.mode || 'challenge',
      status: context.status || null,
      statusText: context.statusText || null,
      data,
      rawBody: context.rawBody || null,
      error: context.error || null
    };

    if (relevantMessage) {
      console.error('[ChallengeSystem] Validation service issue:', logPayload);
      this.showValidationErrorModal(
        relevantMessage,
        this.buildValidationServiceMessage(data)
      );
      return;
    }

    console.error('[ChallengeSystem] Validation fallback issue:', logPayload);
    this.showValidationErrorModal(
      'Hmm, tady to nesedí',
      this.buildValidationFallbackMessage()
    );
  },

  getRelevantValidationServiceMessage(data) {
    const candidates = [data?.error, data?.message, data?.details];

    for (const candidate of candidates) {
      if (typeof candidate !== 'string') continue;
      const trimmedCandidate = candidate.trim();

      if (!trimmedCandidate || this.isGenericValidationServiceMessage(trimmedCandidate)) {
        continue;
      }

      return trimmedCandidate;
    }

    return '';
  },

  isGenericValidationServiceMessage(message) {
    const normalizedMessage = String(message || '')
      .toLowerCase()
      .replace(/\s+/g, ' ')
      .trim();

    return [
      'chyba při validaci',
      'chyba pri validaci',
      'chyba při komunikaci se serverem',
      'chyba pri komunikaci se serverem',
      'chyba komunikace se serverem',
      'zkuste to znovu',
      'zkuste to znovu.',
      'nepodařilo se ověřit úlohu',
      'nepodarilo se overit ulohu'
    ].includes(normalizedMessage);
  },

  hasStructuredValidationHints(data) {
    return Boolean(
      (Array.isArray(data?.feedback_items) && data.feedback_items.length > 0) ||
      (Array.isArray(data?.hints) && data.hints.length > 0) ||
      (Array.isArray(data?.missing_components) && data.missing_components.length > 0) ||
      (Array.isArray(data?.affected_components) && data.affected_components.length > 0)
    );
  },

  buildValidationServiceMessage(data) {
    if (this.hasStructuredValidationHints(data)) {
      return this.buildValidationHints(data);
    }

    return `
      <div class="validation-hints-text">
        Technický detail je vypsaný v konzoli pro vývojáře.<br><br>
        Pokud to nebyl problém serveru, zkuste aparaturu sestavit trochu jinak a ověřit ji znovu.
      </div>
    `;
  },

  buildValidationFallbackMessage() {
    return `
      <div class="validation-hints-text">
        Podrobnější slovní popis validační chyby ještě ladíme. Něco v aparatuře není správně,
        ale systém to zatím neumí přesně pojmenovat.<br><br>
        Konkrétní technický detail je vypsaný v konzoli pro vývojáře.<br><br>
        Zkuste aparaturu sestavit trochu jinak a ověřte ji znovu.
      </div>
    `;
  },
  
   
  buildValidationHints(data) {
    let html = '';
    
     
    if (data.feedback_items && data.feedback_items.length > 0) {
      html += '<div class="validation-feedback-list">';
      data.feedback_items.forEach(item => {
        const icon = item.icon || 'info';
         
        let compIconsInline = '';
        if (item.component_id) {
          compIconsInline = `<img class="feedback-comp-icon" src="../components/${item.component_id}.svg" alt="" onerror="this.style.display='none'">`;
        }
        if (item.component_ids && item.component_ids.length > 0) {
          compIconsInline = item.component_ids.map(id =>
            `<img class="feedback-comp-icon" src="../components/${id}.svg" alt="" onerror="this.style.display='none'">`
          ).join('');
        }
        html += `<div class="validation-feedback-item">
          <span class="material-symbols-rounded feedback-icon">${icon}</span>
          ${compIconsInline}
          <span class="feedback-text">${item.text}</span>
        </div>`;
      });
      html += '</div>';
    }
    
     
    if (data.hints && data.hints.length > 0 && !data.feedback_items?.length) {
      html += '<div class="validation-hints-text">' + data.hints.join('<br>') + '</div>';
    }
    
     
    let componentIcons = [];
    if (data.missing_components && data.missing_components.length > 0) {
      componentIcons = componentIcons.concat(data.missing_components);
    }
    if (data.affected_components && data.affected_components.length > 0) {
      componentIcons = componentIcons.concat(data.affected_components);
    }
    if (componentIcons.length > 0 && !data.feedback_items?.length) {
      const uniqueComponents = [...new Set(componentIcons)];
      html = '<div class="validation-component-icons">' +
        uniqueComponents.slice(0, 4).map(compId =>
          `<img src="../components/${compId}.svg" alt="${compId}" title="${compId}" onerror="this.style.display='none'">`
        ).join('') +
        '</div>' + html;
    }
    
    return html || 'Zkontrolujte sestavení aparatury podle zadání.';
  },
  
   
  getCurrentApparatus() {
     
    const apparatus = {
      components: [],
      connections: []
    };
    
     
    if (window.currentGroups && typeof window.currentGroups === 'object') {
      const groups = window.currentGroups;
      
      for (const instanceId in groups) {
        if (groups.hasOwnProperty(instanceId)) {
          const groupData = groups[instanceId];
          const componentRef = groupData?.meta?.ref || instanceId.split('_')[0];
          const position = groupData?.meta?.at || { x: 0, y: 0 };
          
          apparatus.components.push({
            id: instanceId,
            type: componentRef,
            componentType: componentRef,
            position: position
          });
        }
      }
    }
    
     
     
    if (window.DockingEngine && window.DockingEngine.connections) {
      const connectionsMap = window.DockingEngine.connections;
      
      connectionsMap.forEach((conn, key) => {
        if (conn.from && conn.to) {
          apparatus.connections.push({
            from: { component: conn.from.instance, connector: conn.from.port },
            to: { component: conn.to.instance, connector: conn.to.port }
          });
        }
      });
    }
    
     
    if (apparatus.connections.length === 0 && window.currentPreset?.connections) {
      window.currentPreset.connections.forEach(conn => {
        if (conn.from && conn.to) {
          const [fromComp, fromConn] = conn.from.split(':');
          const [toComp, toConn] = conn.to.split(':');
          
          apparatus.connections.push({
            from: { component: fromComp, connector: fromConn || 'A' },
            to: { component: toComp, connector: toConn || 'A' }
          });
        }
      });
    }
    
    console.log('[ChallengeSystem] Current apparatus:', apparatus);
    console.log('[ChallengeSystem] Components found:', apparatus.components.length);
    console.log('[ChallengeSystem] Connections found:', apparatus.connections.length);
    
    return apparatus;
  },
  
   
  showValidationErrorModal(title, message) {
     
    let modal = document.getElementById('validationErrorModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'validationErrorModal';
      modal.className = 'validation-error-modal';
      document.body.appendChild(modal);
    }

    const safeTitle = this.escapeValidationHtml(title);
    
    modal.innerHTML = `
      <div class="validation-error-modal-content">
        <div class="validation-error-icon">
          <span class="material-symbols-rounded" style="font-size:36px">warning</span>
        </div>
        
        <h3 class="validation-error-title">${safeTitle}</h3>
        <div class="validation-error-message">${message}</div>
        
        <div class="validation-error-penalty">
          <span class="penalty-badge">-10 bodů</span>
          <span class="penalty-info">Aktuální skóre: ${this.currentScore} bodů</span>
        </div>
        
        <button class="validation-error-btn" onclick="ChallengeSystem.hideValidationErrorModal()">
          <span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px">refresh</span>
          Zkusit znovu
        </button>
      </div>
    `;
    
     
    if (!document.getElementById('validationComponentIconsStyle')) {
      const style = document.createElement('style');
      style.id = 'validationComponentIconsStyle';
      style.textContent = `
        .validation-component-icons {
          display: flex;
          justify-content: center;
          gap: 8px;
          margin-bottom: 12px;
          padding: 12px;
          background: #fef2f2;
          border-radius: 12px;
        }
        .validation-component-icons img {
          width: 40px;
          height: 40px;
          object-fit: contain;
          filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1));
        }
        .validation-feedback-list {
          display: flex;
          flex-direction: column;
          gap: 10px;
          margin: 12px 0;
          text-align: left;
        }
        .validation-feedback-item {
          display: flex;
          align-items: center;
          gap: 10px;
          padding: 10px 14px;
          background: #fff7ed;
          border: 1px solid #fed7aa;
          border-radius: 10px;
          font-size: 13px;
          line-height: 1.4;
          color: #1e293b;
        }
        .validation-feedback-item .feedback-icon {
          font-size: 20px;
          color: #f97316;
          flex-shrink: 0;
        }
        .validation-feedback-item .feedback-text {
          flex: 1;
          font-weight: 500;
        }
        .validation-feedback-item .feedback-comp-icon {
          width: 36px;
          height: 36px;
          object-fit: contain;
          flex-shrink: 0;
          filter: drop-shadow(0 1px 3px rgba(0,0,0,0.1));
        }
        .validation-hints-text {
          margin: 8px 0;
          font-size: 13px;
          color: #475569;
          line-height: 1.5;
        }
      `;
      document.head.appendChild(style);
    }
    
    modal.classList.add('active');
    
     
    const content = modal.querySelector('.validation-error-modal-content');
    if (content) {
      content.classList.add('shake');
      setTimeout(() => content.classList.remove('shake'), 500);
    }
  },

  escapeValidationHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  },
  
   
  hideValidationErrorModal() {
    const modal = document.getElementById('validationErrorModal');
    if (modal) {
      modal.classList.remove('active');
    }
  },
  
   
  showValidationError(message, hints = []) {
    let hintsText = '';
    if (hints && hints.length > 0) {
      hintsText = hints.join('<br>');
    }
    this.showValidationErrorModal(message, hintsText || 'Zkontrolujte sestavení aparatury.');
  },
  
   
  showClassroomCompletionModal(data) {
    const finalScore = data.final_score || Math.max(0, this.currentScore);
    const multiplier = this.currentChallenge.points_multiplier || 1;
    const adjustedScore = Math.round(finalScore * multiplier);
    
     
    const minutes = Math.floor(this.elapsedSeconds / 60);
    const seconds = this.elapsedSeconds % 60;
    const timeStr = `${minutes}:${seconds.toString().padStart(2, '0')}`;
    
     
    let modal = document.getElementById('completionModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'completionModal';
      modal.className = 'completion-modal';
      document.body.appendChild(modal);
    }
    
    const classColor = this.classroomInfo?.color || '#111827';
    
    modal.innerHTML = `
      <div class="completion-modal-content classroom-completion">
        <div class="confetti-container">
          ${this.generateConfetti(50)}
        </div>
        
        <div class="completion-body">
          <div class="completion-icon">
            <div class="trophy">🎉</div>
            <div class="sparkles">✨</div>
          </div>
          
          <h2 class="completion-title">Úloha splněna!</h2>
          <p class="completion-subtitle">${this.currentChallenge?.name || 'Úloha'}</p>
          
          <div class="classroom-completion-badge" style="background: ${classColor};">
            ${this.classroomInfo?.class_name || 'Učebna'}
          </div>
          
          <div class="completion-stats">
            <div class="stat-item">
              <div class="stat-icon">⏱️</div>
              <div class="stat-value">${timeStr}</div>
              <div class="stat-label">Váš čas</div>
            </div>
            <div class="stat-item score-stat">
              <div class="stat-icon">⭐</div>
              <div class="stat-value">${adjustedScore}</div>
              <div class="stat-label">Bodů${multiplier !== 1 ? ` (×${multiplier})` : ''}</div>
            </div>
          </div>
          
          ${this.getScoreBreakdown()}
          
          <div class="completion-message">
            ${data.message || 'Tvé body byly přidány do třídního žebříčku!'}
          </div>
        </div>
        
        <div class="completion-footer">
          <button class="completion-btn primary" onclick="window.location.href='../dashboard/pages/classes.php?classroom=${this.classroomId}'" style="background: ${classColor};">
            <span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px">arrow_back</span>
            Zpět do učebny
          </button>
        </div>
        
        <style>
          .classroom-completion .completion-title { color: ${classColor}; }
          .classroom-completion-badge {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 20px;
            color: white;
            font-size: 13px;
            font-weight: 600;
            margin: 8px 0 16px 0;
          }
        </style>
      </div>
    `;
    
    modal.classList.add('active');
    
     
    this.animateConfetti();
  },
  
   
  showCompletionModal(data) {
     
    const finalScore = data.final_score || Math.max(0, this.currentScore);
    
     
    if (this.currentChallenge?.id) {
      this.markChallengeCompleted(this.currentChallenge.id, finalScore);
    }
    
     
    const minutes = Math.floor(data.duration_seconds / 60);
    const seconds = data.duration_seconds % 60;
    const timeStr = `${minutes}:${seconds.toString().padStart(2, '0')}`;
    
     
    let modal = document.getElementById('completionModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'completionModal';
      modal.className = 'completion-modal';
      document.body.appendChild(modal);
    }
    
    modal.innerHTML = `
      <div class="completion-modal-content">
        <div class="confetti-container">
          ${this.generateConfetti(50)}
        </div>
        
        <div class="completion-body">
          <div class="completion-icon">
            <div class="trophy">🏆</div>
            <div class="sparkles">✨</div>
          </div>
          
          <h2 class="completion-title">Výborně!</h2>
          <p class="completion-subtitle">${data.challenge_name || 'Úloha'} dokončena</p>
          
          <div class="completion-stats">
            <div class="stat-item">
              <div class="stat-icon">⏱️</div>
              <div class="stat-value">${timeStr}</div>
              <div class="stat-label">Váš čas</div>
            </div>
            <div class="stat-item score-stat">
              <div class="stat-icon">⭐</div>
              <div class="stat-value">${finalScore}</div>
              <div class="stat-label">Skóre</div>
            </div>
          </div>
          
          ${this.getScoreBreakdown()}
          
          <div class="completion-message">
            ${data.message || 'Gratulujeme k úspěšnému dokončení úlohy!'}
          </div>
          
          <div class="completion-rating">
            <p class="rating-label">Jak byste ohodnotili tuto úlohu?</p>
            <div class="star-rating" id="completionRating">
              <span class="rating-star" data-value="1">★</span>
              <span class="rating-star" data-value="2">★</span>
              <span class="rating-star" data-value="3">★</span>
              <span class="rating-star" data-value="4">★</span>
              <span class="rating-star" data-value="5">★</span>
            </div>
            <input type="hidden" id="selectedRating" value="0">
          </div>
          
          <div class="completion-comment">
            <label for="completionComment">Komentář (volitelné):</label>
            <textarea id="completionComment" placeholder="Sdílejte svůj názor na úlohu... (uvidí pouze autor úlohy)"></textarea>
          </div>
        </div>
        
        <div class="completion-footer">
          <button class="completion-btn secondary" id="skipFeedbackBtn">
            Přeskočit
          </button>
          <button class="completion-btn primary" id="submitFeedbackBtn">
            <span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px">check</span>
            Odeslat a pokračovat
          </button>
        </div>
      </div>
    `;
    
    modal.classList.add('active');
    
     
    this.setupCompletionModalEvents(data);
    
     
    this.animateConfetti();
  },
  
   
  getScoreBreakdown() {
    const penalties = [];
    const timePenalties = this.lastTimePenalty;
    
    if (timePenalties > 0) {
      penalties.push(`Čas: -${timePenalties} b`);
    }
    if (this.hintsUsed > 0) {
      penalties.push(`Nápovědy: -${this.hintsUsed * 15} b`);
    }
    if (this.specialHintUsed) {
      penalties.push(`Auto-sestavení: -25 b`);
    }
    if (this.wrongValidations > 0) {
      penalties.push(`Špatné pokusy: -${this.wrongValidations * 10} b`);
    }
    
    if (penalties.length === 0) {
      return '<div class="score-breakdown perfect">Perfektní skóre! 🎉</div>';
    }
    
    return `<div class="score-breakdown">${penalties.join(' • ')}</div>`;
  },
  
   
  generateConfetti(count) {
    const colors = ['#ff6b6b', '#ffd93d', '#6bcb77', '#4d96ff', '#9b59b6', '#ff85a2'];
    let html = '';
    for (let i = 0; i < count; i++) {
      const color = colors[Math.floor(Math.random() * colors.length)];
      const left = Math.random() * 100;
      const delay = Math.random() * 2;
      const size = Math.random() * 10 + 5;
      html += `<div class="confetti" style="left: ${left}%; animation-delay: ${delay}s; background: ${color}; width: ${size}px; height: ${size}px;"></div>`;
    }
    return html;
  },
  
   
  animateConfetti() {
    const confetti = document.querySelectorAll('.confetti');
    confetti.forEach(c => {
      c.style.animationPlayState = 'running';
    });
  },
  
   
  setupCompletionModalEvents(data) {
     
    const stars = document.querySelectorAll('#completionRating .rating-star');
    const ratingInput = document.getElementById('selectedRating');
    
    stars.forEach(star => {
      star.addEventListener('click', () => {
        const value = parseInt(star.dataset.value);
        ratingInput.value = value;
        
        stars.forEach(s => {
          const sValue = parseInt(s.dataset.value);
          s.classList.toggle('active', sValue <= value);
        });
      });
      
      star.addEventListener('mouseenter', () => {
        const value = parseInt(star.dataset.value);
        stars.forEach(s => {
          const sValue = parseInt(s.dataset.value);
          s.classList.toggle('hover', sValue <= value);
        });
      });
      
      star.addEventListener('mouseleave', () => {
        stars.forEach(s => s.classList.remove('hover'));
      });
    });
    
     
    document.getElementById('submitFeedbackBtn')?.addEventListener('click', async () => {
      await this.submitFeedback(data.duration_seconds);
    });
    
     
    document.getElementById('skipFeedbackBtn')?.addEventListener('click', () => {
      this.closeCompletionModal();
    });
  },
  
   
  async submitFeedback(durationSeconds) {
    const rating = parseInt(document.getElementById('selectedRating')?.value || 0);
    const comment = document.getElementById('completionComment')?.value || '';
    
    try {
      const formData = new FormData();
      formData.append('action', 'save_feedback');
      formData.append('attempt_id', this.activeAttempt.id);
      formData.append('rating', rating);
      formData.append('comment', comment);
      formData.append('final_score', this.currentScore);
      
      await fetch('api/challenges.php', {
        method: 'POST',
        body: formData
      });
    } catch (e) {
      console.error('[ChallengeSystem] Error saving feedback:', e);
    }
    
    this.closeCompletionModal();
  },
  
   
  closeCompletionModal() {
    const modal = document.getElementById('completionModal');
    if (modal) {
      modal.classList.remove('active');
      setTimeout(() => modal.remove(), 300);
    }
    
     
    this.activeAttempt = null;
    this.elapsedSeconds = 0;
    this.maxPoints = parseInt(this.currentChallenge?.max_points) || 100;
    this.currentScore = this.maxPoints;
    this.hintsUsed = 0;
    this.specialHintUsed = false;
    this.wrongValidations = 0;
    this.lastTimePenalty = 0;
    
     
    this.restoreTasksTitle();
    
     
    this.loadRandomChallenge();
    
     
    window.dispatchEvent(new CustomEvent('challengeCompleted', {
      detail: { challengeId: this.currentChallenge?.id }
    }));
  },
  
   
  async useHint(hintNumber) {
    if (this.hintsUsed >= hintNumber) {
      return;  
    }
    
     
    this.applyPenalty(15, `hint_${hintNumber}`);
    this.hintsUsed = hintNumber;
    
     
    const hintBtn = document.querySelector(`.hint-btn[data-hint="${hintNumber}"]`);
    if (hintBtn) {
      hintBtn.classList.add('used');
      hintBtn.disabled = true;
      hintBtn.querySelector('.hint-label').textContent = 'Použito';
    }
    
     
    try {
      const response = await fetch(`api/challenges.php?action=get_hint&challenge_id=${this.currentChallenge.id}&hint_number=${hintNumber}`);
      const data = await response.json();
      
      if (data.success && data.hint) {
        this.showHintModal(hintNumber, data.hint);
      } else {
         
        const fallbackHints = [
          'Zkontrolujte, zda máte všechny potřebné komponenty.',
          'Ujistěte se, že jsou všechny konektory správně propojeny.',
          'Zkontrolujte pořadí komponent v sestavě.'
        ];
        this.showHintModal(hintNumber, fallbackHints[hintNumber - 1] || 'Zkontrolujte zadání úlohy.');
      }
    } catch (e) {
      this.showHintModal(hintNumber, 'Zkontrolujte zadání úlohy a ujistěte se, že aparatura odpovídá.');
    }
  },
  
   
  showHintModal(hintNumber, hintText) {
    let modal = document.getElementById('hintModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'hintModal';
      modal.className = 'hint-modal';
      document.body.appendChild(modal);
    }
    
    modal.innerHTML = `
      <div class="hint-modal-content">
        <div class="hint-modal-header">
          <span class="hint-modal-icon">💡</span>
          <span class="hint-modal-title">Nápověda ${hintNumber}</span>
        </div>
        <div class="hint-modal-body">
          ${hintText}
        </div>
        <div class="hint-modal-footer">
          <button class="hint-modal-btn" onclick="document.getElementById('hintModal').classList.remove('active')">
            Rozumím
          </button>
        </div>
      </div>
    `;
    
    modal.classList.add('active');
  },
  
   
  async useSpecialHint() {
    if (this.specialHintUsed) return;
    
     
    this.applyPenalty(25, 'special_hint');
    this.specialHintUsed = true;
    
     
    const btn = document.getElementById('specialHintBtn');
    if (btn) {
      btn.classList.add('used');
      btn.disabled = true;
      btn.querySelector('.special-hint-text').textContent = 'Komponenty vloženy';
    }
    
     
    try {
      const response = await fetch(`api/challenges.php?action=get_required_components&challenge_id=${this.currentChallenge.id}`);
      const data = await response.json();
      
      if (data.success && data.components) {
         
        const existingCounts = {};
        for (const key of Object.keys(window.currentGroups || {})) {
          const ref = window.currentGroups[key]?.meta?.ref;
          if (ref) existingCounts[ref] = (existingCounts[ref] || 0) + 1;
        }

         
        const requiredCounts = {};
        for (const comp of data.components) {
          const id = comp.type || comp.id;
          requiredCounts[id] = (requiredCounts[id] || 0) + 1;
        }

         
        let addedCount = 0;
        for (const [id, needed] of Object.entries(requiredCounts)) {
          const have = existingCounts[id] || 0;
          const missing = Math.max(0, needed - have);
          for (let i = 0; i < missing; i++) {
            if (window.addComponentById) {
              window.addComponentById(id);
              addedCount++;
            } else if (window.catalog) {
              const catalogComp = window.catalog.components?.find(c => c.id === id);
              if (catalogComp && window.addComponentInstance) {
                window.addComponentInstance(catalogComp);
                addedCount++;
              }
            }
          }
        }
        console.log(`[ChallengeSystem] Added ${addedCount} missing components (had: ${JSON.stringify(existingCounts)}, needed: ${JSON.stringify(requiredCounts)})`);
      } else {
        console.warn('[ChallengeSystem] No components defined for this challenge');
      }
    } catch (e) {
      console.error('[ChallengeSystem] Error loading required components:', e);
    }
  },
  
   
  showHint() {
    if (this.hintsUsed < 3) {
      this.useHint(this.hintsUsed + 1);
    }
  },
  
   
  async loadLeaderboard() {
    if (!this.currentChallenge) return;
    
    const container = document.getElementById('leaderboardContent');
    if (!container) return;
    
    try {
       
      let url = `api/challenges.php?action=leaderboard&challenge_id=${this.currentChallenge.id}`;
      if (this.isClassroomMode && this.classroomId) {
        url += `&classroom_id=${this.classroomId}`;
      }
      
      const response = await fetch(url);
      const data = await response.json();
      
      if (data.success && data.leaderboard && data.leaderboard.length > 0) {
        container.innerHTML = data.leaderboard.map((entry, index) => {
          const isCurrentUser = this.currentUsername && entry.username === this.currentUsername;
          return `
            <div class="leaderboard-entry ${index < 3 ? 'top-' + (index + 1) : ''} ${isCurrentUser ? 'current-user' : ''}">
              <span class="leaderboard-rank">${index + 1}.</span>
              <span class="leaderboard-name">${entry.username || 'Anonym'}${isCurrentUser ? ' (Vy)' : ''}</span>
              <span class="leaderboard-score">${entry.score || '?'} bodů</span>
            </div>
          `;
        }).join('');
      } else {
        container.innerHTML = '<div class="leaderboard-empty">Zatím žádné záznamy</div>';
      }
    } catch (e) {
      container.innerHTML = '<div class="leaderboard-empty">Nepodařilo se načíst</div>';
    }
  },
  
   
  formatTime(seconds) {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${mins}:${secs.toString().padStart(2, '0')}`;
  },
  
   
  async abandonChallenge() {
    if (!this.activeAttempt) return;
    
     
    if (this.isClassroomMode) {
      if (!confirm('Opravdu chcete ukončit tuto úlohu? Váš postup nebude uložen.')) {
        return;
      }
      this.stopTimer();
      this.activeAttempt = null;
      window.location.href = '../dashboard/pages/classes.php?classroom=' + this.classroomId;
      return;
    }
    
    if (!confirm('Opravdu chcete ukončit tuto úlohu? Váš postup nebude uložen jako dokončený.')) {
      return;
    }
    
    try {
      const formData = new FormData();
      formData.append('action', 'abandon');
      formData.append('attempt_id', this.activeAttempt.id);
      
      const response = await fetch('api/challenges.php', {
        method: 'POST',
        body: formData
      });
      
      const data = await response.json();
      
      if (data.success) {
        this.stopTimer();
        this.activeAttempt = null;
        this.elapsedSeconds = 0;
        
         
        this.hintsUsed = 0;
        this.maxPoints = parseInt(this.currentChallenge?.max_points) || 100;
        this.currentScore = this.maxPoints;
        this.wrongValidations = 0;
        this.specialHintUsed = false;
        
         
        this.restoreTasksTitle();
        
         
        await this.loadRandomChallenge();
        
         
        window.dispatchEvent(new CustomEvent('challengeAbandoned'));
      }
    } catch (error) {
      console.error('[ChallengeSystem] Error abandoning challenge:', error);
      alert('Chyba při ukončování úlohy');
    }
  },
  
   
  attachEventListeners() {
     
    window.addEventListener('workspaceChanged', () => {
       
    });
  },
  
   
  async rateDifficulty(rating) {
    if (!this.currentChallenge) return;
    
    try {
      const formData = new FormData();
      formData.append('action', 'rate');
      formData.append('challenge_id', this.currentChallenge.id);
      formData.append('difficulty_rating', rating);
      
      const response = await fetch('api/challenges.php', {
        method: 'POST',
        body: formData
      });
      
      const data = await response.json();
      
      if (data.success) {
        console.log('[ChallengeSystem] Rating saved, new avg:', data.avg_difficulty);
      }
    } catch (error) {
      console.error('[ChallengeSystem] Error rating challenge:', error);
    }
  }
};

 
document.addEventListener('DOMContentLoaded', () => {
  console.log('[ChallengeSystem] DOM loaded, initializing...');
  ChallengeSystem.init();
});

 
window.ChallengeSystem = ChallengeSystem;
