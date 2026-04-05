<?php






if (!isset($currentPage)) $currentPage = '';
if (!isset($userRole)) $userRole = $_SESSION['user_role'] ?? 'student';
if (!isset($userName)) $userName = $_SESSION['user_name'] ?? 'Uživatel';

if (!function_exists('isActive')) {
    function isActive($page, $currentPage) {
        return $page === $currentPage ? 'active' : '';
    }
}
?>
<style>
     
    html {
        overflow-y: scroll !important;
        scrollbar-gutter: stable !important;
    }
    .prelab-sidebar {
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        width: 250px !important;
        min-width: 250px !important;
        max-width: 250px !important;
        height: 100vh !important;
        background: #ffffff !important;
        border-right: 1px solid #e5e7eb !important;
        display: flex !important;
        flex-direction: column !important;
        z-index: 1000 !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        box-sizing: border-box !important;
        transform: none !important;
    }
    
    .prelab-sidebar .sidebar-header {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px 18px;
        border-bottom: 1px solid #e5e7eb;
        height: 104px;
        min-height: 104px;
        max-height: 104px;
        box-sizing: border-box;
        flex-shrink: 0;
    }
    
    .prelab-sidebar .sidebar-header img {
        width: 56px;
        height: 56px;
    }
    
    .prelab-sidebar .sidebar-nav {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 0;
        padding: 16px 12px;
        overflow-y: auto;
    }
    
    .prelab-sidebar .sidebar-section {
        margin-bottom: 2px;
        flex-shrink: 0;
    }
    
    .prelab-sidebar .sidebar-section-title {
        font-size: 10px;
        font-weight: 700;
        color: #9ca3af;
        text-transform: uppercase;
        letter-spacing: 0.8px;
        padding: 12px 12px 8px;
        margin: 0;
    }
    
    .prelab-sidebar .sidebar-link {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 10px;
        text-decoration: none;
        color: #4b5563;
        font-size: 13px;
        font-weight: 500;
        transition: all 0.15s ease;
        height: 32px;
        box-sizing: border-box;
    }
    
    .prelab-sidebar .sidebar-link:hover {
        background: #f3f4f6;
        color: #111827;
    }
    
    .prelab-sidebar .sidebar-link.active {
        background: #111827;
        color: #ffffff;
    }
    
    .prelab-sidebar .sidebar-link.active:hover {
        background: #1f2937;
        color: #ffffff;
    }
    
    .prelab-sidebar .sidebar-link .material-symbols-rounded {
        font-size: 20px;
        opacity: 0.85;
    }
    
    .prelab-sidebar .sidebar-link.active .material-symbols-rounded {
        opacity: 1;
    }
    
    .prelab-sidebar .sidebar-link.sub-item {
        padding-left: 48px;
        font-size: 12px;
        color: #6b7280;
    }
    
    .prelab-sidebar .sidebar-link.sub-item:hover {
        background: #f3f4f6;
        color: #111827;
    }
    
    .prelab-sidebar .sidebar-link.sub-item.active {
        background: #111827;
        color: #ffffff;
    }
    
    .prelab-sidebar .sidebar-link.sub-item.active:hover {
        background: #1f2937;
        color: #ffffff;
    }
    
    .prelab-sidebar .sidebar-link.sub-item .material-symbols-rounded {
        font-size: 16px;
    }
    
    .prelab-sidebar .sidebar-footer {
        padding: 16px;
        border-top: 1px solid #e5e7eb;
        margin-top: auto;
        background: #fafafa;
    }
    
    .prelab-sidebar .sidebar-footer-logo {
        display: block;
        max-width: 170px;
        margin: 0 auto 14px;
        opacity: 0.9;
    }
    
    .prelab-sidebar .sidebar-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        padding: 11px 14px;
        border-radius: 10px;
        text-decoration: none;
        font-size: 13px;
        font-weight: 600;
        transition: all 0.15s ease;
        margin-bottom: 8px;
        box-sizing: border-box;
    }
    
    .prelab-sidebar .sidebar-btn.outline {
        background: transparent;
        border: 1px solid #e5e7eb;
        color: #4b5563;
    }
    
    .prelab-sidebar .sidebar-btn.outline:hover {
        background: #ffffff;
        border-color: #d1d5db;
    }
    
    .prelab-sidebar .sidebar-btn.primary {
        background: #111827;
        color: #fff;
        border: none;
    }
    
    .prelab-sidebar .sidebar-btn.primary:hover {
        background: #1f2937;
        color: #fff;
    }
    
    .prelab-sidebar .sidebar-badge {
        font-size: 9px;
        padding: 2px 7px;
        border-radius: 10px;
        background: #fef2f2;
        color: #dc2626;
        margin-left: auto;
        font-weight: 600;
    }
    
    .prelab-sidebar .sidebar-counter {
        font-size: 10px;
        padding: 2px 7px;
        border-radius: 10px;
        background: #111827;
        color: #fff;
        margin-left: auto;
        font-weight: 600;
    }
    
     
    .main-content,
    .main-with-sidebar,
    .page-wrap,
    main.main-content {
        margin-left: 250px !important;
        padding: 32px 48px !important;
        width: calc(100% - 250px) !important;
        min-height: 100vh !important;
        box-sizing: border-box !important;
         
        position: relative !important;
        max-height: none !important;
        height: auto !important;
        border-radius: 0 !important;
        background: #f3f4f6 !important;
    }
    
     
    .main-content > .navbar-main,
    .main-content > nav.navbar,
    main.main-content > .navbar-main,
    main.main-content > nav.navbar,
    .navbar-main,
    nav.navbar.navbar-main {
        display: none !important;
    }
    
     
    .main-content .container-fluid,
    main.main-content .container-fluid {
        padding-left: 0 !important;
        padding-right: 0 !important;
        max-width: 100% !important;
    }
    
    @media (max-width: 768px) {
        .prelab-sidebar {
            transform: translateX(-100%);
            transition: transform 0.3s ease;
        }
        .prelab-sidebar.open {
            transform: translateX(0);
        }
        .main-content,
        .main-with-sidebar,
        .page-wrap,
        main.main-content {
            margin-left: 0 !important;
            width: 100% !important;
            padding: 20px !important;
        }
    }

    .prelab-resolution-guard {
        position: fixed;
        inset: 0;
        z-index: 20000;
        display: none;
        align-items: center;
        justify-content: center;
        background: radial-gradient(circle at 20% 10%, #1e293b 0%, #0f172a 55%, #020617 100%);
        color: #e2e8f0;
        text-align: center;
        padding: 24px;
    }

    .prelab-resolution-guard__box {
        max-width: 560px;
        width: min(100%, 560px);
        border: 1px solid rgba(148, 163, 184, 0.28);
        background: rgba(15, 23, 42, 0.88);
        border-radius: 16px;
        box-shadow: 0 24px 60px rgba(2, 6, 23, 0.55);
        padding: 24px;
    }

    .prelab-resolution-guard__title {
        margin: 0 0 10px;
        font-size: 24px;
        font-weight: 800;
        color: #f8fafc;
    }

    .prelab-resolution-guard__text {
        margin: 0;
        color: #cbd5e1;
        line-height: 1.55;
        font-size: 15px;
    }

    .prelab-resolution-guard__hint {
        margin-top: 14px;
        font-size: 13px;
        color: #93c5fd;
        font-weight: 600;
    }

    body.prelab-resolution-blocked {
        overflow: hidden !important;
    }

    body.prelab-resolution-blocked .prelab-resolution-guard {
        display: flex;
    }
</style>

<aside class="prelab-sidebar" id="sidebar">
    <div class="sidebar-header">
        <img src="../../logo.png" alt="PRELAB">
    </div>
    
    <nav class="sidebar-nav">
        <div class="sidebar-section">
            <div class="sidebar-section-title">Hlavní</div>
            <a class="sidebar-link <?= isActive('dashboard', $currentPage) ?>" href="./dashboard.php">
                <span class="material-symbols-rounded">dashboard</span>
                Přehled
            </a>
            <a class="sidebar-link <?= isActive('layouts', $currentPage) ?>" href="./projects.php">
                <span class="material-symbols-rounded">folder</span>
                Aparatury
            </a>
            <a class="sidebar-link sub-item <?= isActive('favorites', $currentPage) ?>" href="./projects.php?view=favorites">
                <span class="material-symbols-rounded">star</span>
                S hvězdičkou
            </a>
            <a class="sidebar-link sub-item <?= isActive('shared', $currentPage) ?>" href="./projects.php?view=shared">
                <span class="material-symbols-rounded">share</span>
                Sdíleno se mnou
            </a>
        </div>
        
        <div class="sidebar-section">
            <div class="sidebar-section-title">Komunita</div>
            <a class="sidebar-link <?= isActive('classes', $currentPage) ?>" href="./classes.php">
                <span class="material-symbols-rounded">school</span>
                Třídy
            </a>
            <a class="sidebar-link <?= isActive('groups', $currentPage) ?>" href="./groups.php">
                <span class="material-symbols-rounded">groups</span>
                Skupiny
            </a>
            <a class="sidebar-link <?= isActive('league', $currentPage) ?>" href="./league.php">
                <span class="material-symbols-rounded">emoji_events</span>
                Liga
            </a>
        </div>
        
        <div class="sidebar-section">
            <div class="sidebar-section-title">Zdroje</div>
            <a class="sidebar-link <?= isActive('library', $currentPage) ?>" href="./library.php">
                <span class="material-symbols-rounded">library_books</span>
                Knihovna
            </a>
            <?php if ($userRole === 'teacher' || $userRole === 'admin' || $userRole === 'Učitel'): ?>
            <a class="sidebar-link <?= isActive('db-edit', $currentPage) ?>" href="./db-edit.php">
                <span class="material-symbols-rounded">database</span>
                Správa úloh
                <span class="sidebar-badge">Admin</span>
            </a>
            <?php endif; ?>
        </div>
        
        <?php if ($userRole === 'teacher' || $userRole === 'admin' || $userRole === 'Učitel'): ?>
        <div class="sidebar-section">
            <div class="sidebar-section-title">Administrace</div>
            <a class="sidebar-link <?= isActive('tables', $currentPage) ?>" href="./tables.php">
                <span class="material-symbols-rounded">table_view</span>
                Uživatelé
            </a>
            <a class="sidebar-link <?= isActive('admin', $currentPage) ?>" href="./admin.php">
                <span class="material-symbols-rounded">admin_panel_settings</span>
                Admin Panel
                <span class="sidebar-badge">Super</span>
            </a>
        </div>
        <?php endif; ?>
        
        <div class="sidebar-section">
            <div class="sidebar-section-title">Účet</div>
            <a class="sidebar-link <?= isActive('profile', $currentPage) ?>" href="./profile.php">
                <span class="material-symbols-rounded">person</span>
                Profil
            </a>
            <a class="sidebar-link sub-item" href="./logout.php">
                <span class="material-symbols-rounded">logout</span>
                Odhlásit se
            </a>
        </div>
    </nav>
    
    <div class="sidebar-footer">
        <a class="sidebar-btn outline" href="./edulab.php">
            <span class="material-symbols-rounded" style="font-size: 16px;">school</span>
            EduLAB (beta)
        </a>
        <a class="sidebar-btn primary" href="../../lab/workspace.php">
            <span class="material-symbols-rounded" style="font-size: 16px;">science</span>
            Laboratoř
        </a>
    </div>
</aside>

<div id="prelabResolutionGuard" class="prelab-resolution-guard" aria-live="polite" role="dialog" aria-modal="true" aria-label="Nedostatečné rozlišení">
    <div class="prelab-resolution-guard__box">
        <h2 class="prelab-resolution-guard__title">PRELAB potřebuje větší plochu</h2>
        <p class="prelab-resolution-guard__text">
            Tato část platformy je dostupná od rozlišení 1024 × 700 px. Zvětšete okno, otočte tablet na šířku nebo nastavte menší přiblížení stránky.
        </p>
        <div class="prelab-resolution-guard__hint">Aktuální minimum: šířka 1024 px a výška 700 px</div>
    </div>
</div>

<script>
(function() {
    function prelabCheckResolution() {
        var tooSmall = window.innerWidth < 1024 || window.innerHeight < 700;
        document.body.classList.toggle('prelab-resolution-blocked', tooSmall);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', prelabCheckResolution);
    } else {
        prelabCheckResolution();
    }

    window.addEventListener('resize', prelabCheckResolution, { passive: true });
    window.addEventListener('orientationchange', prelabCheckResolution, { passive: true });
})();
</script>
