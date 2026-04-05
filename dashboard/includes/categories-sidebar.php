<?php














$currentCategory = $currentCategory ?? 'all';
$searchPlaceholder = $searchPlaceholder ?? 'Hledat komponenty...';
?>

 
<style>
.categories-sidebar {
    background: white;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
    height: fit-content;
    position: sticky;
    top: 24px;
}

.categories-sidebar .sidebar-header {
    margin-bottom: 12px;
}

.categories-sidebar .sidebar-title {
    font-size: 20px;
    font-weight: 700;
    color: #1a1a1a;
    margin: 0;
    padding: 0;
}

.categories-sidebar .search-box {
    position: relative;
    margin-bottom: 16px;
}

.categories-sidebar .search-input {
    width: 100%;
    padding: 12px 12px 12px 40px;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    font-size: 14px;
    outline: none;
    transition: border-color 0.15s;
    background: #fafafa;
    box-sizing: border-box;
}

.categories-sidebar .search-input:focus {
    border-color: #1a1a1a;
    background: white;
}

.categories-sidebar .search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
    font-size: 20px;
}

.categories-sidebar .category-list {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-top: 16px;
}

.categories-sidebar .category-item {
    display: flex;
    align-items: center;
    padding: 12px 14px;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.15s;
    text-decoration: none;
    color: #333;
}

.categories-sidebar .category-item:hover {
    background: #f5f5f5;
}

.categories-sidebar .category-item.active {
    background: #1a1a1a;
    color: white;
}

.categories-sidebar .category-item.active .category-count {
    background: rgba(255,255,255,0.2);
    color: white;
}

.categories-sidebar .category-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 12px;
    flex-shrink: 0;
}

.categories-sidebar .category-icon .material-symbols-rounded {
    font-size: 18px;
    color: white;
}

.categories-sidebar .category-name {
    flex: 1;
    font-size: 14px;
    font-weight: 500;
}

.categories-sidebar .category-count {
    background: #f0f0f0;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    color: #666;
}

.categories-sidebar .category-divider {
    height: 1px;
    background: #f0f0f0;
    margin: 12px 0;
}

@media (max-width: 1200px) {
    .categories-sidebar {
        position: static;
    }
}
</style>

 
<aside class="categories-sidebar">
    <div class="sidebar-header">
        <h2 class="sidebar-title">Kategorie</h2>
    </div>
    
    <div class="search-box">
        <span class="material-symbols-rounded search-icon">search</span>
        <input type="text" class="search-input" id="searchInput" placeholder="<?php echo htmlspecialchars($searchPlaceholder); ?>">
    </div>
    
    <div class="category-list">
        <a href="?cat=all" class="category-item <?php echo $currentCategory === 'all' ? 'active' : ''; ?>">
            <div class="category-icon" style="background: #6b7280;">
                <span class="material-symbols-rounded">apps</span>
            </div>
            <span class="category-name">Všechny komponenty</span>
            <span class="category-count"><?php echo count($components ?? []); ?></span>
        </a>
        
        <div class="category-divider"></div>
        
        <?php if (isset($CATEGORY_ORDER) && isset($grouped) && isset($CATEGORY_CONFIG)): ?>
            <?php foreach ($CATEGORY_ORDER as $catKey): 
                if (!isset($grouped[$catKey]) || empty($grouped[$catKey])) continue;
                $config = $CATEGORY_CONFIG[$catKey];
            ?>
            <a href="?cat=<?php echo urlencode($catKey); ?>" class="category-item <?php echo $currentCategory === $catKey ? 'active' : ''; ?>">
                <div class="category-icon" style="background: <?php echo $config['color']; ?>;">
                    <span class="material-symbols-rounded"><?php echo $config['icon']; ?></span>
                </div>
                <span class="category-name"><?php echo htmlspecialchars($config['name']); ?></span>
                <span class="category-count"><?php echo count($grouped[$catKey]); ?></span>
            </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</aside>
