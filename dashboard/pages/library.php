<?php
require_once __DIR__ . '/../includes/auth.php';

$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userRole = $_SESSION['user_role'];
$currentPage = 'library';


$yamlPath = __DIR__ . '/../../data/components.yaml';
$components = [];


$TYPE_TO_CATEGORY = [
    'containers' => 'nadoby',      
    'devices' => 'pristroje',      
    'measurement' => 'mereni',     
    'assembly' => 'montaz',        
    'connections' => 'spoje',      
    'tools' => 'nastroje',         
    'other' => 'ostatni'           
];

$CATEGORY_CONFIG = [
    'nadoby' => ['name' => 'Nádoby', 'color' => '#1a73e8', 'icon' => 'science'],
    'pristroje' => ['name' => 'Přístroje', 'color' => '#8b5cf6', 'icon' => 'biotech'],
    'mereni' => ['name' => 'Měření', 'color' => '#06b6d4', 'icon' => 'straighten'],
    'montaz' => ['name' => 'Montáž', 'color' => '#78716c', 'icon' => 'build'],
    'spoje' => ['name' => 'Spoje', 'color' => '#f97316', 'icon' => 'cable'],
    'nastroje' => ['name' => 'Nástroje', 'color' => '#10b981', 'icon' => 'handyman'],
    'ostatni' => ['name' => 'Ostatní', 'color' => '#f59e0b', 'icon' => 'star']
];

$CATEGORY_ORDER = ['nadoby', 'pristroje', 'mereni', 'montaz', 'spoje', 'nastroje', 'ostatni'];


if (file_exists($yamlPath)) {
    $content = file_get_contents($yamlPath);
    $lines = explode("\n", $content);
    $currentComponent = null;
    $currentConnectors = [];
    $inConnectors = false;
    
    foreach ($lines as $line) {
        if (preg_match('/^  - id:\s*(\S+)/', $line, $m)) {
            if ($currentComponent && !str_starts_with($currentComponent['id'], 'neck_')) {
                $currentComponent['connectors'] = $currentConnectors;
                $components[] = $currentComponent;
            }
            $currentComponent = [
                'id' => $m[1],
                'name' => $m[1],
                'type' => 'other',
                'source' => 'internal',
                'note_short' => '',
                'scale' => 1.0,
                'connectors' => []
            ];
            $currentConnectors = [];
            $inConnectors = false;
        }
        elseif ($currentComponent) {
            if (preg_match('/^    name:\s*(.+)/', $line, $m)) {
                $currentComponent['name'] = trim($m[1]);
            }
            elseif (preg_match('/^    type:\s*(\S+)/', $line, $m)) {
                $currentComponent['type'] = trim($m[1]);
            }
            elseif (preg_match('/^    component_source:\s*external/', $line)) {
                $currentComponent['source'] = 'external';
            }
            elseif (preg_match('/^    scale:\s*([\d.]+)/', $line, $m)) {
                $currentComponent['scale'] = (float)$m[1];
            }
            elseif (preg_match('/^    note_short:\s*(.+)/', $line, $m)) {
                $currentComponent['note_short'] = trim($m[1]);
            }
            elseif (preg_match('/^    connectors:/', $line)) {
                $inConnectors = true;
            }
            elseif ($inConnectors && preg_match('/^      - id:\s*(\w+)/', $line, $m)) {
                $currentConnectors[] = $m[1];
            }
            elseif (preg_match('/^    \w+:/', $line) && !preg_match('/^      /', $line)) {
                $inConnectors = false;
            }
        }
    }
    if ($currentComponent && !str_starts_with($currentComponent['id'], 'neck_')) {
        $currentComponent['connectors'] = $currentConnectors;
        $components[] = $currentComponent;
    }
}


$grouped = [];
foreach ($CATEGORY_ORDER as $cat) {
    $grouped[$cat] = [];
}

foreach ($components as $c) {
    $type = strtolower($c['type']);
    $category = $TYPE_TO_CATEGORY[$type] ?? 'ostatni';
    $grouped[$category][] = $c;
}


$grouped = array_filter($grouped, fn($items) => count($items) > 0);


$currentCategory = isset($_GET['cat']) ? $_GET['cat'] : 'all';
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="icon" type="image/png" href="../../logo.png">
    <title>Knihovna komponent | PRELAB</title>
    <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900">
    <link href="../assets/css/nucleo-icons.css" rel="stylesheet">
    <link href="../assets/css/nucleo-svg.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
    <link id="pagestyle" href="../assets/css/material-dashboard.css?v=3.2.0" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; }
        
        body {
            background: #f5f7fa;
            margin: 0;
            padding: 0;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 24px;
            min-height: 100vh;
        }
        
        .library-container {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 24px;
            min-height: calc(100vh - 48px);
        }
        
         
        .components-content {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .content-title-section h2 {
            font-size: 24px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 4px;
        }
        
        .content-title-section p {
            font-size: 14px;
            color: #666;
            margin: 0;
        }
        
        .btn-workspace {
            background: #1a1a1a;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-workspace:hover {
            background: #000;
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
            color: white;
        }
        
         
        .components-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 16px;
        }
        
        .component-card {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            transition: all 0.2s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        
        .component-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.12);
        }
        
        .card-preview {
            height: 130px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .card-preview img {
            max-height: 100px;
            max-width: 85%;
            object-fit: contain;
        }
        
        .card-preview .fallback-icon {
            font-size: 48px;
            color: #d1d5db;
        }
        
        .card-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 9px;
            padding: 4px 8px;
            border-radius: 6px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        
        .card-badge.external {
            background: #fef3c7;
            color: #92400e;
        }
        
        .card-badge.internal {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .card-body {
            padding: 14px 16px;
        }
        
        .card-title {
            font-size: 14px;
            font-weight: 600;
            color: #1a1a1a;
            margin-bottom: 6px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .card-type {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #666;
            margin-bottom: 8px;
        }
        
        .card-type-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
        }
        
        .card-desc {
            font-size: 12px;
            color: #888;
            line-height: 1.4;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            min-height: 34px;
        }
        
        .card-footer {
            padding: 10px 16px;
            border-top: 1px solid #f5f5f5;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fafafa;
        }
        
        .card-connectors {
            font-size: 11px;
            color: #888;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .card-link {
            font-size: 12px;
            color: #1a73e8;
            font-weight: 600;
        }
        
         
        .category-section {
            margin-bottom: 32px;
        }
        
        .category-section-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .category-section-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .category-section-title {
            font-size: 18px;
            font-weight: 600;
            color: #1a1a1a;
        }
        
        .category-section-count {
            font-size: 14px;
            color: #888;
        }
        
         
        .empty-state {
            text-align: center;
            padding: 80px 40px;
            background: white;
            border-radius: 16px;
        }
        
        .empty-state .material-symbols-rounded {
            font-size: 64px;
            color: #e0e0e0;
            margin-bottom: 20px;
        }
        
        .empty-state h4 {
            font-size: 20px;
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }
        
        .empty-state p {
            font-size: 14px;
            color: #999;
        }
        
        .hidden { display: none !important; }
        
        @media (max-width: 1200px) {
            .library-container {
                grid-template-columns: 1fr;
            }
            .categories-sidebar {
                position: static;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 16px;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
    
    <main class="main-content">
        <div class="library-container">
             
            <?php include __DIR__ . '/../includes/categories-sidebar.php'; ?>
            
             
            <section class="components-content">
                <div class="content-header">
                    <div class="content-title-section">
                        <h2 id="contentTitle">
                            <?php 
                            if ($currentCategory === 'all') {
                                echo 'Všechny komponenty';
                            } else {
                                echo htmlspecialchars($CATEGORY_CONFIG[$currentCategory]['name'] ?? 'Komponenty');
                            }
                            ?>
                        </h2>
                        <p id="contentCount">
                            <?php 
                            if ($currentCategory === 'all') {
                                echo count($components) . ' komponent celkem';
                            } else {
                                echo count($grouped[$currentCategory] ?? []) . ' komponent v kategorii';
                            }
                            ?>
                        </p>
                    </div>
                    <a href="../../lab/workspace.php" class="btn-workspace">
                        <span class="material-symbols-rounded" style="font-size:18px">science</span>
                        Otevřít laboratoř
                    </a>
                </div>
                
                <div id="componentsContainer">
                    <?php 
                    $displayGroups = $currentCategory === 'all' ? $grouped : [$currentCategory => ($grouped[$currentCategory] ?? [])];
                    
                    foreach ($displayGroups as $catKey => $items): 
                        if (empty($items)) continue;
                        $config = $CATEGORY_CONFIG[$catKey] ?? ['name' => 'Ostatní', 'icon' => 'category', 'color' => '#6b7280'];
                    ?>
                    <div class="category-section" data-category="<?php echo htmlspecialchars($catKey); ?>">
                        <?php if ($currentCategory === 'all'): ?>
                        <div class="category-section-header">
                            <div class="category-section-icon" style="background: <?php echo $config['color']; ?>;">
                                <span class="material-symbols-rounded"><?php echo $config['icon']; ?></span>
                            </div>
                            <span class="category-section-title"><?php echo htmlspecialchars($config['name']); ?></span>
                            <span class="category-section-count">(<?php echo count($items); ?>)</span>
                        </div>
                        <?php endif; ?>
                        
                        <div class="components-grid">
                            <?php foreach ($items as $comp): 
                                $type = strtolower($comp['type']);
                                $compCat = $TYPE_TO_CATEGORY[$type] ?? 'ostatni';
                                $compConfig = $CATEGORY_CONFIG[$compCat] ?? $config;
                            ?>
                            <a href="../../lab/information.php?id=<?php echo urlencode($comp['id']); ?>" 
                               class="component-card" 
                               data-name="<?php echo htmlspecialchars(strtolower($comp['name'])); ?>"
                               data-category="<?php echo htmlspecialchars($compCat); ?>">
                                <div class="card-preview">
                                    <?php 
                                    $pngPath = __DIR__ . '/../../components/' . $comp['id'] . '.png';
                                    $svgPath = __DIR__ . '/../../components/' . $comp['id'] . '.svg';
                                    if (file_exists($pngPath)): ?>
                                        <img src="../../components/<?php echo $comp['id']; ?>.png" alt="<?php echo htmlspecialchars($comp['name']); ?>">
                                    <?php elseif (file_exists($svgPath)): ?>
                                        <img src="../../components/<?php echo $comp['id']; ?>.svg" alt="<?php echo htmlspecialchars($comp['name']); ?>">
                                    <?php else: ?>
                                        <span class="material-symbols-rounded fallback-icon"><?php echo $compConfig['icon']; ?></span>
                                    <?php endif; ?>
                                    <span class="card-badge <?php echo $comp['source']; ?>">
                                        <?php echo $comp['source'] === 'external' ? 'Nedostupné na PedF' : 'K dispozici na PedF'; ?>
                                    </span>
                                </div>
                                <div class="card-body">
                                    <div class="card-title"><?php echo htmlspecialchars($comp['name']); ?></div>
                                    <div class="card-type">
                                        <span class="card-type-dot" style="background: <?php echo $compConfig['color']; ?>;"></span>
                                        <?php echo htmlspecialchars($compConfig['name']); ?>
                                    </div>
                                    <div class="card-desc">
                                        <?php echo !empty($comp['note_short']) ? htmlspecialchars($comp['note_short']) : 'Bez popisu'; ?>
                                    </div>
                                </div>
                                <div class="card-footer">
                                    <span class="card-connectors">
                                        <span class="material-symbols-rounded" style="font-size:14px">link</span>
                                        <?php echo count($comp['connectors']); ?> konektor<?php 
                                        $cnt = count($comp['connectors']);
                                        echo $cnt == 1 ? '' : ($cnt >= 2 && $cnt <= 4 ? 'y' : 'ů'); 
                                        ?>
                                    </span>
                                    <span class="card-link">Zobrazit detail →</span>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="empty-state hidden" id="emptyState">
                    <span class="material-symbols-rounded">search_off</span>
                    <h4>Žádné komponenty nenalezeny</h4>
                    <p>Zkuste upravit vyhledávací dotaz</p>
                </div>
            </section>
        </div>
    </main>
    
    <script>
        const searchInput = document.getElementById('searchInput');
        const categorySections = document.querySelectorAll('.category-section');
        const emptyState = document.getElementById('emptyState');
        const container = document.getElementById('componentsContainer');
        const contentCount = document.getElementById('contentCount');
        
        searchInput.addEventListener('input', function() {
            const query = this.value.toLowerCase().trim();
            let visibleCount = 0;
            
            categorySections.forEach(section => {
                const cards = section.querySelectorAll('.component-card');
                let sectionVisible = 0;
                
                cards.forEach(card => {
                    const name = card.dataset.name;
                    const matches = !query || name.includes(query);
                    
                    if (matches) {
                        card.classList.remove('hidden');
                        sectionVisible++;
                        visibleCount++;
                    } else {
                        card.classList.add('hidden');
                    }
                });
                
                section.classList.toggle('hidden', sectionVisible === 0);
            });
            
            contentCount.textContent = visibleCount + ' komponent nalezeno';
            emptyState.classList.toggle('hidden', visibleCount > 0);
            container.classList.toggle('hidden', visibleCount === 0);
        });
    </script>
<?php
require_once __DIR__ . '/../../includes/tutorial.php';
renderTutorialFromYaml('library');
?>
</body>
</html>
