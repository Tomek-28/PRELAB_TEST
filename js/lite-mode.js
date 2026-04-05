




(function () {
    'use strict';

    var STORAGE_KEY = 'prelab_lite_mode';

    





    function isLiteModeActive() {
        var params = new URLSearchParams(window.location.search);
        if (params.has('lite')) {
            var val = params.get('lite') === '1';
            try { localStorage.setItem(STORAGE_KEY, val ? '1' : '0'); } catch (e) {}
            return val;
        }
        try {
            return localStorage.getItem(STORAGE_KEY) === '1';
        } catch (e) {
            return false;
        }
    }

    


    function applyLiteMode(active) {
        if (active) {
            document.body.classList.add('lite-mode');
        } else {
            document.body.classList.remove('lite-mode');
        }
         
        var labelEl = document.querySelector('.fab-lite__label');
        var iconEl = document.querySelector('.fab-lite__icon .material-symbols-rounded');
        if (labelEl) {
            labelEl.textContent = active ? 'Lite mód' : 'Fancy mód ✓';
        }
        if (iconEl) {
            iconEl.textContent = active ? 'visibility_off' : 'auto_fix_high';
        }
    }

    


    function toggleLiteMode() {
        var current = document.body.classList.contains('lite-mode');
        var next = !current;
        try { localStorage.setItem(STORAGE_KEY, next ? '1' : '0'); } catch (e) {}

         
        var url = new URL(window.location);
        if (next) {
            url.searchParams.set('lite', '1');
        } else {
            url.searchParams.delete('lite');
        }
        window.history.replaceState({}, '', url);

        applyLiteMode(next);
    }

    


    function injectButton() {
        var btn = document.createElement('button');
        btn.className = 'fab-lite';
        btn.type = 'button';
        btn.title = 'Přepnout režim zobrazení';
        btn.innerHTML =
            '<span class="fab-lite__icon"><span class="material-symbols-rounded" style="font-size:24px;">auto_fix_high</span></span>' +
            '<span class="fab-lite__label">Fancy mód ✓</span>';
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            toggleLiteMode();
             
             
            var self = this;
            self.blur();
            self.style.transition = 'transform 0.4s cubic-bezier(0.4,0,0.2,1)';
            self.style.transform = 'translateX(calc(100% - 52px))';
            self.style.pointerEvents = 'none';
            setTimeout(function () {
                self.style.transform = '';
                self.style.transition = '';
                self.style.pointerEvents = '';
            }, 1600);
        });
        document.body.appendChild(btn);

         
        if (document.querySelector('.fab-help')) {
            btn.classList.add('has-help-btn');
        }
    }

     

     
    var active = isLiteModeActive();

     
    if (document.body) {
        applyLiteMode(active);
        injectButton();
    } else {
        document.addEventListener('DOMContentLoaded', function () {
            applyLiteMode(active);
            injectButton();
        });
    }
})();
