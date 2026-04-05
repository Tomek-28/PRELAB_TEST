console.log('workspace-init.js loaded');

 
const LOCAL_API_URL = 'api';  
const EXTERNAL_API_URL = 'https://tomekst123.synology.me:444/api';

 
const savedApiUrl = localStorage.getItem('apiBaseUrl');
if (savedApiUrl && savedApiUrl.includes('tomekst123.synology.me')) {
  console.log('🔄 Resetting external API to local API');
  localStorage.setItem('apiBaseUrl', LOCAL_API_URL);
}

 
const currentApiUrl = localStorage.getItem('apiBaseUrl') || LOCAL_API_URL;
const apiBaseInput = document.getElementById('apiBase');
if (apiBaseInput) {
  apiBaseInput.value = currentApiUrl;
  console.log('✅ API Base URL set to:', currentApiUrl);
}

 
const originalFetch = window.fetch;
const STATIC_RE = /\.(svg|png|jpg|jpeg|gif|webp|json|yaml|yml|js|css)$/i;

window.fetch = function(url, options) {
  let finalUrl = url;

  if (typeof url === 'string') {
     
    if (url.startsWith('http://') || url.startsWith('https://') || STATIC_RE.test(url)) {
      return originalFetch.call(this, url, options);
    }

     
    if (url.includes('.php')) {
      return originalFetch.call(this, url, options);
    }

    const apiBase = document.getElementById('apiBase')?.value || currentApiUrl;

     
    const isApiCall =
      url.includes('/catalog') ||
      url.includes('/presets') ||
      url.includes('/validate');

    if (isApiCall) {
       
      if (apiBase === 'api' || apiBase === LOCAL_API_URL || !apiBase.startsWith('http')) {
         
        if (url.includes('/catalog')) {
          finalUrl = 'api/catalog.php';
        } else if (url.includes('/presets')) {
          finalUrl = 'api/presets.php';
        } else if (url.includes('/validate')) {
          finalUrl = 'api/validate.php';
        } else {
          finalUrl = 'api' + (url.startsWith('/') ? '' : '/') + url;
        }
      } else {
         
        const separator = (apiBase.endsWith('/') || url.startsWith('/')) ? '' : '/';
        finalUrl = apiBase + separator + (url.startsWith('/') ? url.slice(1) : url);
      }
    }
  }

  return originalFetch.call(this, finalUrl, options)
    .then(response => {
      console.log(`Fetch response: ${response.status} - ${finalUrl}`);
      return response;
    })
    .catch(error => {
      console.error(`Fetch error for ${finalUrl}:`, error);
      throw error;
    });
};
 
function toggleUserMenu() {
  const dropdown = document.getElementById('userDropdown');
  if (dropdown) dropdown.classList.toggle('active');
}

function showApiConfig() {
  console.log('Opening API config modal');
  const modal = document.getElementById('apiConfigModal');
  if (modal) {
    modal.classList.add('active');
    const apiBase = document.getElementById('apiBase');
    const apiBaseModal = document.getElementById('apiBaseForModal');
    if (apiBase && apiBaseModal) {
      apiBaseModal.value = apiBase.value;
    }
  }
  const statusDiv = document.getElementById('apiValidationStatus');
  if (statusDiv) statusDiv.style.display = 'none';
}

function hideApiConfig() {
  const modal = document.getElementById('apiConfigModal');
  if (modal) modal.classList.remove('active');
}

function hideApiWarningManual() {
  const modal = document.getElementById('apiWarning');
  if (modal) modal.classList.remove('active');
}

 
async function validateAndSaveApiFromModal() {
  const apiInput = document.getElementById('apiBaseForModal');
  const statusDiv = document.getElementById('apiValidationStatus');
  const newApiUrl = apiInput.value.trim();
  
  statusDiv.style.display = 'block';
  statusDiv.style.background = '#f1f5f9';
  statusDiv.style.color = '#64748b';
  statusDiv.innerHTML = '<span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px;animation:spin 1s linear infinite;">progress_activity</span> Validuji připojení k API...';
  
  try {
     
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 5000);
    
     
    let catalogUrl;
    if (newApiUrl === 'api' || !newApiUrl.startsWith('http')) {
      catalogUrl = 'api/catalog.php';
    } else {
      catalogUrl = `${newApiUrl}/catalog`;
    }
    
    const response = await originalFetch(catalogUrl, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      signal: controller.signal
    }).finally(() => clearTimeout(timeoutId));
    
    if (response.ok) {
      const data = await response.json();
      console.log('✅ API validation successful');
      
      localStorage.setItem('apiBaseUrl', newApiUrl);
      
      const apiBase = document.getElementById('apiBase');
      if (apiBase) apiBase.value = newApiUrl;
      
      statusDiv.style.background = '#f0fdf4';
      statusDiv.style.color = '#16a34a';
      statusDiv.innerHTML = '<span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px;">check_circle</span> API je funkční! Data načtena. Nastavení uloženo.';
      
      const indicator = document.getElementById('apiStatusIndicator');
      if (indicator) indicator.classList.add('connected');
      
      setTimeout(() => {
        hideApiConfig();
        window.location.reload();
      }, 2000);
    } else {
      throw new Error(`HTTP ${response.status}`);
    }
  } catch (error) {
    console.error('❌ API validation failed:', error);
    statusDiv.style.background = '#fef2f2';
    statusDiv.style.color = '#dc2626';
    statusDiv.innerHTML = `<span class="material-symbols-rounded" style="font-size:16px;vertical-align:-3px;">error</span> Nepodařilo se připojit k API.<br><small>${error.message}</small>`;
    
    const indicator = document.getElementById('apiStatusIndicator');
    if (indicator) indicator.classList.remove('connected');
  }
}

 
async function validateApiConnection() {
  const indicator = document.getElementById('apiStatusIndicator');
  const apiBase = document.getElementById('apiBase');
  
  if (!apiBase) {
    console.error('apiBase element not found');
    return false;
  }
  
  const baseUrl = apiBase.value;
  console.log('Validating API at:', baseUrl);
  
  try {
     
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 5000);

     
    let catalogUrl;
    if (baseUrl === 'api' || !baseUrl.startsWith('http')) {
      catalogUrl = 'api/catalog.php';
    } else {
      catalogUrl = `${baseUrl}/catalog`;
    }

    const response = await originalFetch(catalogUrl, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      signal: controller.signal
    }).finally(() => clearTimeout(timeoutId));
    
    if (response.ok) {
      const data = await response.json();
      console.log('API connected successfully');
      
       
      if (indicator) indicator.classList.add('connected');
      const warning = document.getElementById('apiWarning');
      if (warning) warning.classList.remove('active');
      
      return true;
    } else {
      throw new Error(`HTTP ${response.status}`);
    }
  } catch (error) {
    console.error('API validation failed:', error);
    
     
    if (indicator) indicator.classList.remove('connected');
    const warning = document.getElementById('apiWarning');
     
    
    return false;
  }
}

function showSettings() {
   
  showGlobalNotification('Nastavení se připravuje...', 'info');
  return;
  
   
  


















}

 
function showGlobalNotification(message, type = 'info') {
  console.log(`[Notification] ${message} (${type})`);
  
  const old = document.querySelector('.global-notification');
  if (old) old.remove();
  
  const notification = document.createElement('div');
  notification.className = 'global-notification';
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
    animation: slideUpNotification 0.3s ease;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    ${type === 'success' ? 'background: #10b981; color: white;' : ''}
    ${type === 'info' ? 'background: #3b82f6; color: white;' : ''}
    ${type === 'warning' ? 'background: #f59e0b; color: white;' : ''}
    ${type === 'error' ? 'background: #ef4444; color: white;' : ''}
  `;
  
   
  if (!document.getElementById('notification-animation-style')) {
    const style = document.createElement('style');
    style.id = 'notification-animation-style';
    style.textContent = `
      @keyframes slideUpNotification {
        from { opacity: 0; transform: translateX(-50%) translateY(20px); }
        to { opacity: 1; transform: translateX(-50%) translateY(0); }
      }
    `;
    document.head.appendChild(style);
  }
  
  document.body.appendChild(notification);
  
  setTimeout(() => {
    notification.style.opacity = '0';
    notification.style.transition = 'opacity 0.3s';
    setTimeout(() => notification.remove(), 300);
  }, 3000);
}

 
function disconnectAllConnections() {
  if (window.DockingEngine) {
    const count = window.DockingEngine.disconnectAll();
    showGlobalNotification(`Rozpojeno: ${count} spojení`, count > 0 ? 'success' : 'info');
  } else {
    showGlobalNotification('Docking engine není načten', 'error');
  }
}

 
document.addEventListener('click', (e) => {
  if (!e.target.closest('.user-menu')) {
    const dropdown = document.getElementById('userDropdown');
    if (dropdown) dropdown.classList.remove('active');
  }
});

 
window.showApiConfig = showApiConfig;
window.hideApiConfig = hideApiConfig;
window.hideApiWarningManual = hideApiWarningManual;
window.validateAndSaveApiFromModal = validateAndSaveApiFromModal;
window.validateApiConnection = validateApiConnection;
window.toggleUserMenu = toggleUserMenu;
window.showSettings = showSettings;
window.showGlobalNotification = showGlobalNotification;
window.disconnectAllConnections = disconnectAllConnections;

 
setInterval(validateApiConnection, 60000);

 
(function() {
  console.log('Initializing PRELAB workspace...');
  
  const svg = document.getElementById('canvas');
  if (svg) {
    svg.style['touchAction'] = 'none';
    console.log('Canvas initialized');
  } else {
    console.error('Canvas not found!');
  }
  
   
  window.__prelab_ui = {
    resetBtn: document.getElementById('resetBtn'),
    status: document.getElementById('status'),
    statusPanel: null
  };
  console.log('window.__prelab_ui exposed');
  
   
  document.addEventListener('DOMContentLoaded', () => {
    const disconnectBtn = document.getElementById('btnDisconnect');
    if (disconnectBtn) {
      disconnectBtn.addEventListener('click', disconnectAllConnections);
    }
  });
  
   
  setTimeout(() => {
    console.log('Starting initial API validation...');
    validateApiConnection();
  }, 1000);
})();
