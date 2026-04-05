document.getElementById('btnSettings').addEventListener('click', () => {
  const overlay = document.createElement('div');
  overlay.style.position = 'fixed';
  overlay.style.top = '0';
  overlay.style.left = '0';
  overlay.style.width = '100vw';
  overlay.style.height = '100vh';
  overlay.style.background = 'rgba(0, 0, 0, 0.7)';
  overlay.style.backdropFilter = 'blur(5px)';
  overlay.style.zIndex = '999';

  const iframe = document.createElement('iframe');
  iframe.src = 'settingsMenu.html';
  iframe.style.width = '80%';
  iframe.style.height = '80%';
  iframe.style.border = 'none';
  iframe.style.borderRadius = '12px';
  iframe.style.position = 'absolute';
  iframe.style.top = '50%';
  iframe.style.left = '50%';
  iframe.style.transform = 'translate(-50%, -50%)';
  iframe.style.zIndex = '1000';

  overlay.appendChild(iframe);
  document.body.appendChild(overlay);

  window.addEventListener('message', (event) => {
    if (event.data === 'closeSettings') {
      document.body.removeChild(overlay);
    }
  });
});
