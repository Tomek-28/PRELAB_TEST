<?php
require_once __DIR__ . '/../dashboard/includes/auth.php';
requireLogin();

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'], ENT_QUOTES, 'UTF-8');
$userId = $_SESSION['user_id'];

$componentId = $_GET['id'] ?? '';
if (!$componentId) {
    header('Location: workspace.php');
    exit;
}


function parseSimpleYaml($content) {
    $lines = explode("\n", $content);
    $result = ['components' => []];
    $currentComponent = null;
    $currentConnectors = [];
    $inConnectors = false;
    $inCompatibility = false;
    $currentMultilineKey = null;
    $multilineContent = '';
    
    foreach ($lines as $line) {
        $originalLine = $line;
        $line = rtrim($line);
        if (empty($line) && !$currentMultilineKey) continue;
        if (!empty($line) && $line[0] === '#') continue;
        
        
        if (preg_match('/^  - id:\s*(.+)$/', $line, $matches)) {
            if ($currentMultilineKey && $currentComponent) {
                $currentComponent[$currentMultilineKey] = trim($multilineContent);
                $currentMultilineKey = null;
                $multilineContent = '';
            }
            
            if ($currentComponent) {
                if ($currentConnectors) {
                    $currentComponent['connectors'] = $currentConnectors;
                }
                $result['components'][] = $currentComponent;
            }
            $currentComponent = ['id' => trim($matches[1])];
            $currentConnectors = [];
            $inConnectors = false;
            $inCompatibility = false;
        }
        
        elseif ($currentComponent && preg_match('/^    (\w+):\s*(.*)$/', $line, $matches)) {
            if ($currentMultilineKey) {
                $currentComponent[$currentMultilineKey] = trim($multilineContent);
                $currentMultilineKey = null;
                $multilineContent = '';
            }
            
            $key = $matches[1];
            $value = trim($matches[2]);
            
            if ($key === 'connectors') {
                $inConnectors = true;
                $inCompatibility = false;
            } elseif (empty($value) || $value === '|' || $value === '>') {
                $currentMultilineKey = $key;
                $multilineContent = '';
            } else {
                $currentComponent[$key] = $value;
            }
        }
        
        elseif ($currentMultilineKey && preg_match('/^      (.*)$/', $originalLine, $matches)) {
            if (!empty($multilineContent)) $multilineContent .= "\n";
            $multilineContent .= $matches[1];
        }
        
        elseif ($inConnectors && preg_match('/^      - id:\s*(.+)$/', $line, $matches)) {
            $currentConnectors[] = ['id' => trim($matches[1]), 'compatibility' => []];
            $inCompatibility = false;
        }
        
        elseif ($inConnectors && !empty($currentConnectors) && preg_match('/^        (\w+):\s*(.*)$/', $line, $matches)) {
            $lastConnector = &$currentConnectors[count($currentConnectors) - 1];
            $key = $matches[1];
            $value = trim($matches[2]);
            
            if ($key === 'compatibility') {
                $inCompatibility = true;
                $lastConnector['compatibility'] = [];
            } else {
                $lastConnector[$key] = $value;
                $inCompatibility = false;
            }
        }
        
        elseif ($inCompatibility && !empty($currentConnectors) && preg_match('/^          - (.+)$/', $line, $matches)) {
            $lastConnector = &$currentConnectors[count($currentConnectors) - 1];
            $lastConnector['compatibility'][] = trim($matches[1]);
        }
    }
    
    if ($currentMultilineKey && $currentComponent) {
        $currentComponent[$currentMultilineKey] = trim($multilineContent);
    }
    
    if ($currentComponent) {
        if ($currentConnectors) {
            $currentComponent['connectors'] = $currentConnectors;
        }
        $result['components'][] = $currentComponent;
    }
    
    return $result;
}


$catalogPath = '../data/components.yaml';
if (!file_exists($catalogPath)) {
    die('Katalog komponent nenalezen');
}

$yamlContent = file_get_contents($catalogPath);
$catalog = parseSimpleYaml($yamlContent);
$components = $catalog['components'] ?? [];

$component = null;
foreach ($components as $comp) {
    if ($comp['id'] === $componentId) {
        $component = $comp;
        break;
    }
}

if (!$component) {
    header('Location: workspace.php');
    exit;
}


$similarComponents = [];
foreach ($components as $comp) {
    if ($comp['id'] !== $componentId && 
        ($comp['type'] ?? '') === ($component['type'] ?? '')) {
        $similarComponents[] = $comp;
    }
}


function loadCompatibilityGroups() {
    static $groups = null;
    if ($groups !== null) return $groups;
    
    $groupsPath = __DIR__ . '/../data/groups.yaml';
    if (!file_exists($groupsPath)) {
        $groups = [];
        return $groups;
    }
    
    $content = file_get_contents($groupsPath);
    $groups = [];
    $currentGroup = null;
    $inComponents = false;
    
    foreach (explode("\n", $content) as $line) {
        $line = rtrim($line);
        if (empty($line) || $line[0] === '#') continue;
        
        
        if (preg_match('/^  ([a-zA-Z0-9_]+):\s*$/', $line, $matches)) {
            $currentGroup = $matches[1];
            $groups[$currentGroup] = ['name' => '', 'description' => '', 'components' => []];
            $inComponents = false;
        }
        
        elseif ($currentGroup && preg_match('/^    (\w+):\s*(.*)$/', $line, $matches)) {
            $key = $matches[1];
            $value = trim($matches[2]);
            if ($key === 'components') {
                $inComponents = true;
            } else {
                $groups[$currentGroup][$key] = $value;
                $inComponents = false;
            }
        }
        
        elseif ($currentGroup && $inComponents && preg_match('/^      - (.+)$/', $line, $matches)) {
            $groups[$currentGroup]['components'][] = trim($matches[1]);
        }
    }
    
    return $groups;
}



function resolveCompatibility($compatibilityList, $allComponents) {
    $resolved = [];
    $addedIds = [];
    $groups = loadCompatibilityGroups();
    
    foreach ($compatibilityList as $entry) {
        $entry = trim($entry);
        
        
        if (strpos($entry, 'group:') === 0) {
            $groupName = trim(substr($entry, 6));
            if (isset($groups[$groupName]) && !empty($groups[$groupName]['components'])) {
                foreach ($groups[$groupName]['components'] as $compId) {
                    foreach ($allComponents as $comp) {
                        if ($comp['id'] === $compId && !in_array($comp['id'], $addedIds)) {
                            $resolved[] = [
                                'id' => $comp['id'],
                                'name' => $comp['name'] ?? $comp['id'],
                                'type' => $comp['type'] ?? 'unknown'
                            ];
                            $addedIds[] = $comp['id'];
                            break;
                        }
                    }
                }
            }
        }
        
        elseif (strpos($entry, 'type:') === 0) {
            $targetType = trim(substr($entry, 5));
            foreach ($allComponents as $comp) {
                if (($comp['type'] ?? '') === $targetType && !in_array($comp['id'], $addedIds)) {
                    $resolved[] = [
                        'id' => $comp['id'],
                        'name' => $comp['name'] ?? $comp['id'],
                        'type' => $comp['type'] ?? 'unknown'
                    ];
                    $addedIds[] = $comp['id'];
                }
            }
        } else {
            
            foreach ($allComponents as $comp) {
                if ($comp['id'] === $entry && !in_array($comp['id'], $addedIds)) {
                    $resolved[] = [
                        'id' => $comp['id'],
                        'name' => $comp['name'] ?? $comp['id'],
                        'type' => $comp['type'] ?? 'unknown'
                    ];
                    $addedIds[] = $comp['id'];
                    break;
                }
            }
        }
    }
    
    
    usort($resolved, function($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
    
    return $resolved;
}


function findComponentPhotos($componentId) {
    $photos = [];
    $basePath = '../components/';
    $extensions = ['jpg', 'jpeg', 'webp'];
    
    
    foreach ($extensions as $ext) {
        $mainPhoto = $basePath . $componentId . '.' . $ext;
        if (file_exists($mainPhoto)) {
            $photos[] = $mainPhoto;
            break;
        }
    }
    
    
    for ($i = 1; $i <= 10; $i++) {
        foreach ($extensions as $ext) {
            $additionalPhoto = $basePath . $componentId . ' (' . $i . ').' . $ext;
            if (file_exists($additionalPhoto)) {
                $photos[] = $additionalPhoto;
                break;
            }
        }
    }
    
    return $photos;
}


function findComponentSvg($componentId) {
    $svgPath = '../components/' . $componentId . '.svg';
    if (file_exists($svgPath)) {
        return $svgPath;
    }
    return null;
}

$photos = findComponentPhotos($componentId);
$svgIcon = findComponentSvg($componentId);

logActivity('component_view', 'User viewed component: ' . $componentId);
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($component['name'] ?? $componentId) ?> - PRELAB</title>
    <link rel="icon" type="image/png" href="../logo.png" />
    <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700,900" />
    <link href="../dashboard/assets/css/nucleo-icons.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet" />
    
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        html, body {
            min-height: 100%;
            font-family: 'Inter', sans-serif;
            background: #f1f5f9;
            color: #1e293b;
        }
        
         
        .workspace-header {
            background: white;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            z-index: 1000;
            position: sticky;
            top: 0;
        }
        
        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        
        .back-btn {
            background: #1a1a1a;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            text-decoration: none;
        }
        
        .back-btn:hover {
            background: #000;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }
        
        .header-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .header-title img {
            width: 32px;
            height: 32px;
        }
        
        .header-title h1 {
            font-size: 18px;
            font-weight: 700;
            color: #1a1a1a;
            margin: 0;
        }
        
        .header-title span {
            font-size: 13px;
            color: #64748b;
            font-weight: 400;
        }
        
        .header-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-btn {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 8px 12px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        
        .user-btn:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
        
        .user-btn i {
            color: #64748b;
        }
        
        .user-btn span {
            font-size: 14px;
            font-weight: 600;
            color: #1e293b;
        }
        
         
        .user-menu {
            position: relative;
        }
        
        .user-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 8px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            min-width: 180px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s ease;
            z-index: 1001;
        }
        
        .user-menu:hover .user-dropdown,
        .user-dropdown:hover {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        
        .user-dropdown a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            color: #475569;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.15s;
        }
        
        .user-dropdown a:first-child {
            border-radius: 12px 12px 0 0;
        }
        
        .user-dropdown a:last-child {
            border-radius: 0 0 12px 12px;
        }
        
        .user-dropdown a:hover {
            background: #f8fafc;
            color: #1e293b;
        }
        
        .user-dropdown a.logout {
            color: #ef4444;
            border-top: 1px solid #f1f5f9;
        }
        
        .user-dropdown a.logout:hover {
            background: #fef2f2;
            color: #dc2626;
        }
        
        .user-dropdown i {
            width: 16px;
            text-align: center;
        }
        
         
        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 32px 24px;
        }
        
         
        .product-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            margin-bottom: 32px;
        }
        
        .product-main {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
        }
        
        @media (max-width: 900px) {
            .product-main {
                grid-template-columns: 1fr;
            }
        }
        
         
        .gallery-section {
            background: #f8fafc;
            padding: 32px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 400px;
        }
        
        .main-image {
            width: 100%;
            max-width: 320px;
            height: 320px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 16px;
            overflow: hidden;
        }
        
        .main-image img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .main-image svg {
            max-width: 80%;
            max-height: 80%;
        }
        
        .main-image.svg-preview {
            padding: 24px;
        }
        
        .gallery-thumbnails {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            justify-content: center;
        }
        
        .thumbnail {
            width: 72px;
            height: 72px;
            border-radius: 8px;
            border: 2px solid #e2e8f0;
            overflow: hidden;
            cursor: pointer;
            transition: all 0.2s;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .thumbnail:hover {
            border-color: #3b82f6;
            transform: scale(1.05);
        }
        
        .thumbnail.active {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
        }
        
        .thumbnail img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .thumbnail.svg-thumb {
            padding: 8px;
        }
        
        .thumbnail.svg-thumb svg {
            width: 100%;
            height: 100%;
        }
        
        .no-photos {
            color: #94a3b8;
            text-align: center;
            padding: 40px;
        }
        
        .no-photos i {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }
        
         
        .info-section {
            padding: 32px;
            display: flex;
            flex-direction: column;
        }
        
        .component-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #e0f2fe;
            color: #0369a1;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            width: fit-content;
        }
        
        .component-badge.external {
            background: #fef3c7;
            color: #92400e;
        }
        
        .component-badge.internal {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .component-badge.modular {
            background: #ddd6fe;
            color: #5b21b6;
        }
        
        .component-badge.instrument {
            background: #d1fae5;
            color: #065f46;
        }
        
        .component-badge.connector {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .component-name {
            font-size: 28px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 8px;
            line-height: 1.2;
        }
        
        .component-id {
            font-size: 13px;
            color: #94a3b8;
            font-family: 'SF Mono', 'Monaco', 'Inconsolata', monospace;
            background: #f1f5f9;
            padding: 4px 8px;
            border-radius: 4px;
            margin-bottom: 20px;
            display: inline-block;
        }
        
        .component-description {
            font-size: 15px;
            color: #475569;
            line-height: 1.7;
            margin-bottom: 24px;
        }
        
        .component-description.short {
            font-weight: 500;
            color: #334155;
        }
        
        .component-description.long {
            font-size: 13px;
            color: #64748b;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
            margin-top: 8px;
        }
        
         
        .specs-section {
            border-top: 1px solid #e2e8f0;
            padding: 24px 32px;
        }
        
        .specs-title {
            font-size: 14px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 16px;
        }
        
        .specs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }
        
        .spec-item {
            background: #f8fafc;
            border-radius: 10px;
            padding: 16px;
        }
        
        .spec-label {
            font-size: 12px;
            color: #64748b;
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        
        .spec-value {
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
        }
        
         
        .connectors-section {
            border-top: 1px solid #e2e8f0;
            padding: 24px 32px;
        }
        
        .connector-card {
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 12px;
        }
        
        .connector-card:last-child {
            margin-bottom: 0;
        }
        
        .connector-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }
        
        .connector-icon {
            width: 32px;
            height: 32px;
            background: #0ea5e9;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .connector-name {
            font-weight: 600;
            color: #0369a1;
        }
        
        .connector-details {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 13px;
            color: #475569;
        }
        
        .connector-detail {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .connector-detail strong {
            color: #1e293b;
        }
        
         
        .compatibility-section {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px dashed #bae6fd;
        }
        
        .compatibility-label {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        
        .compatibility-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            max-height: 120px;
            overflow-y: auto;
        }
        
        .compat-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 4px 10px;
            font-size: 11px;
            color: #475569;
            cursor: pointer;
            transition: all 0.15s;
            text-decoration: none;
        }
        
        .compat-chip:hover {
            background: #f1f5f9;
            border-color: #0ea5e9;
            color: #0369a1;
        }
        
        .compat-chip img {
            width: 16px;
            height: 16px;
            object-fit: contain;
        }
        
        .compat-chip .compat-icon {
            width: 14px;
            height: 14px;
            background: #e0f2fe;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 8px;
            color: #0369a1;
        }
        
        .compat-count {
            font-size: 10px;
            color: #94a3b8;
            margin-left: 4px;
        }
        
        .compat-expand {
            background: #f1f5f9;
            border: 1px dashed #cbd5e1;
            color: #64748b;
            font-weight: 500;
        }
        
        .compat-expand:hover {
            background: #e2e8f0;
            border-color: #94a3b8;
        }

         
        .similar-section {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 24px;
        }
        
        .similar-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        
        .similar-title {
            font-size: 18px;
            font-weight: 700;
            color: #1a1a1a;
        }
        
        .similar-count {
            font-size: 13px;
            color: #64748b;
            background: #f1f5f9;
            padding: 4px 12px;
            border-radius: 20px;
        }
        
        .similar-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 16px;
        }
        
        .similar-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
            text-decoration: none;
            color: inherit;
            transition: all 0.2s;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        
        .similar-card:hover {
            border-color: #3b82f6;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.15);
            transform: translateY(-2px);
        }
        
        .similar-card-icon {
            width: 64px;
            height: 64px;
            background: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            border: 1px solid #e2e8f0;
        }
        
        .similar-card-icon img {
            max-width: 48px;
            max-height: 48px;
            object-fit: contain;
        }
        
        .similar-card-icon svg {
            width: 48px;
            height: 48px;
        }
        
        .similar-card-icon i {
            font-size: 24px;
            color: #94a3b8;
        }
        
        .similar-card-name {
            font-size: 14px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 4px;
            line-height: 1.3;
        }
        
        .similar-card-type {
            font-size: 12px;
            color: #64748b;
        }
        
        .no-similar {
            text-align: center;
            color: #94a3b8;
            padding: 32px;
        }
        
         
        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: auto;
            padding-top: 24px;
        }
        
        .action-links {
            display: flex;
            gap: 12px;
        }
        
        .btn {
            padding: 12px 24px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            border: none;
        }
        
        .btn-link {
            flex: 1;
            background: #f5f5f5;
            color: #333;
            border: 1px solid #e5e5e5;
        }
        
        .btn-link:hover {
            background: #e5e5e5;
            color: #1a1a1a;
        }
        
        .btn-link.disabled {
            opacity: 0.4;
            cursor: not-allowed;
            pointer-events: none;
        }
        
        .btn-primary {
            background: #1a1a1a;
            color: white;
        }
        
        .btn-primary:hover {
            background: #000;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }
        
        .btn-secondary {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }
        
        .btn-secondary:hover {
            background: #e2e8f0;
        }
    </style>
</head>
<body>
     
    <header class="workspace-header">
        <div class="header-left">
            <a href="javascript:void(0)" onclick="history.back(); return false;" class="back-btn">
                <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">arrow_back</span>
                Zpět
            </a>
            <div class="header-title">
                <img src="../logo.png" alt="PRELAB">
                <div>
                    <h1>Virtuální laboratoř</h1>
                </div>
            </div>
        </div>
        <div class="header-right">
            <div class="user-menu">
                <button class="user-btn">
                    <span class="material-symbols-rounded" style="font-size:20px;vertical-align:-4px">account_circle</span>
                    <span><?= $userName ?></span>
                </button>
                <div class="user-dropdown">
                    <a href="../dashboard/pages/profile.php">
                        <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">person</span>
                        Můj profil
                    </a>
                    <a href="../dashboard/pages/logout.php" class="logout">
                        <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">logout</span>
                        Odhlásit se
                    </a>
                </div>
            </div>
        </div>
    </header>

    <div class="main-container">
         
        <div class="product-card">
            <div class="product-main">
                 
                <div class="gallery-section">
                    <div class="main-image <?= $svgIcon ? 'svg-preview' : '' ?>" id="mainImage">
                        <?php if ($svgIcon): ?>
                            <img src="<?= htmlspecialchars($svgIcon) ?>" alt="<?= htmlspecialchars($component['name'] ?? $componentId) ?>" id="mainImageContent">
                        <?php elseif (!empty($photos)): ?>
                            <img src="<?= htmlspecialchars($photos[0]) ?>" alt="<?= htmlspecialchars($component['name'] ?? $componentId) ?>" id="mainImageContent">
                        <?php else: ?>
                            <div class="no-photos">
                                <span class="material-symbols-rounded" style="font-size:48px">science</span>
                                <div>Náhled není k dispozici</div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($svgIcon || !empty($photos)): ?>
                    <div class="gallery-thumbnails">
                        <?php if ($svgIcon): ?>
                        <div class="thumbnail svg-thumb active" data-src="<?= htmlspecialchars($svgIcon) ?>" data-type="svg">
                            <img src="<?= htmlspecialchars($svgIcon) ?>" alt="SVG">
                        </div>
                        <?php endif; ?>
                        
                        <?php foreach ($photos as $index => $photo): ?>
                        <div class="thumbnail <?= (!$svgIcon && $index === 0) ? 'active' : '' ?>" data-src="<?= htmlspecialchars($photo) ?>" data-type="photo">
                            <img src="<?= htmlspecialchars($photo) ?>" alt="Foto <?= $index + 1 ?>">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                 
                <div class="info-section">
                    <?php
                    
                    $availabilityClass = (($component['component_source'] ?? '') === 'external') ? 'external' : 'internal';
                    $availabilityText = (($component['component_source'] ?? '') === 'external') ? 'Nedostupné v laboratoři' : 'K dispozici v laboratoři';
                    ?>
                    <span class="component-badge <?= $availabilityClass ?>"><?= $availabilityText ?></span>
                    
                    <h1 class="component-name"><?= htmlspecialchars($component['name'] ?? $componentId) ?></h1>
                    <code class="component-id">ID: <?= htmlspecialchars($componentId) ?></code>
                    
                    <?php if (!empty($component['note_short'])): ?>
                    <p class="component-description short"><?= nl2br(htmlspecialchars(trim($component['note_short']))) ?></p>
                    <?php endif; ?>
                    
                    <?php if (!empty($component['note_long'])): ?>
                    <p class="component-description long"><?= nl2br(htmlspecialchars(trim($component['note_long']))) ?></p>
                    <?php elseif (!empty($component['note'])): ?>
                    <p class="component-description long"><?= nl2br(htmlspecialchars(trim($component['note']))) ?></p>
                    <?php endif; ?>
                    
                    <div class="action-buttons">
                        <div class="action-links">
                            <?php if (!empty($component['link_wiki'])): ?>
                            <a href="<?= htmlspecialchars($component['link_wiki']) ?>" class="btn btn-link" target="_blank">
                                <span style="font-weight:700;font-size:16px">W</span>
                                Wikipedia
                            </a>
                            <?php else: ?>
                            <span class="btn btn-link disabled">
                                <span style="font-weight:700;font-size:16px">W</span>
                                Wikipedia
                            </span>
                            <?php endif; ?>
                            
                            <?php if (!empty($component['link_ebedox'])): ?>
                            <a href="<?= htmlspecialchars($component['link_ebedox']) ?>" class="btn btn-link" target="_blank">
                                <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">science</span>
                                Ebedox
                            </a>
                            <?php else: ?>
                            <span class="btn btn-link disabled">
                                <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">science</span>
                                Ebedox
                            </span>
                            <?php endif; ?>
                        </div>
                        <a href="workspace.php" class="btn btn-primary">
                            <span class="material-symbols-rounded" style="font-size:18px;vertical-align:-3px">science</span>
                            Přejít do laboratoře
                        </a>
                    </div>
                </div>
            </div>
            
             
            <div class="specs-section">
                <div class="specs-title">Technické parametry</div>
                <div class="specs-grid">
                    <div class="spec-item">
                        <div class="spec-label">ID komponenty</div>
                        <div class="spec-value"><?= htmlspecialchars($componentId) ?></div>
                    </div>
                    <div class="spec-item">
                        <div class="spec-label">Typ</div>
                        <div class="spec-value"><?= htmlspecialchars($component['type'] ?? 'N/A') ?></div>
                    </div>
                    <?php if (($component['component_source'] ?? '') === 'external'): ?>
                    <div class="spec-item">
                        <div class="spec-label">Zdroj</div>
                        <div class="spec-value">Externí SVG</div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
             
            <?php if (!empty($component['connectors'])): ?>
            <div class="connectors-section">
                <div class="specs-title">Konektory (<?= count($component['connectors']) ?>)</div>
                <?php foreach ($component['connectors'] as $conn): 
                    
                    $compatComponents = [];
                    if (!empty($conn['compatibility'])) {
                        $compatComponents = resolveCompatibility($conn['compatibility'], $components);
                    }
                ?>
                <div class="connector-card">
                    <div class="connector-header">
                        <div class="connector-icon">
                            <span class="material-symbols-rounded" style="font-size:20px">cable</span>
                        </div>
                        <span class="connector-name"><?= htmlspecialchars($conn['id'] ?? 'Konektor') ?></span>
                    </div>
                    <div class="connector-details">
                    </div>
                    
                    <?php if (!empty($compatComponents)): ?>
                    <div class="compatibility-section">
                        <div class="compatibility-label">Kompatibilní komponenty (<?= count($compatComponents) ?>)</div>
                        <div class="compatibility-chips">
                            <?php 
                            $maxVisible = 15;
                            $shown = 0;
                            foreach ($compatComponents as $compat): 
                                if ($shown >= $maxVisible) break;
                                $shown++;
                                
                                
                                $iconPath = '';
                                $pngPath = '../components/' . $compat['id'] . '.png';
                                $svgPath = '../components/' . $compat['id'] . '.svg';
                                if (file_exists($pngPath)) {
                                    $iconPath = $pngPath;
                                } elseif (file_exists($svgPath)) {
                                    $iconPath = $svgPath;
                                }
                            ?>
                            <a href="?id=<?= urlencode($compat['id']) ?>" class="compat-chip" title="<?= htmlspecialchars($compat['name']) ?>">
                                <?php if ($iconPath): ?>
                                    <img src="<?= htmlspecialchars($iconPath) ?>" alt="">
                                <?php else: ?>
                                    <span class="compat-icon"><span class="material-symbols-rounded" style="font-size:14px">view_in_ar</span></span>
                                <?php endif; ?>
                                <?= htmlspecialchars($compat['name']) ?>
                            </a>
                            <?php endforeach; ?>
                            
                            <?php if (count($compatComponents) > $maxVisible): ?>
                            <span class="compat-chip compat-expand" onclick="this.parentElement.classList.toggle('expanded'); this.style.display='none';">
                                +<?= count($compatComponents) - $maxVisible ?> dalších
                            </span>
                            <?php 
                            
                            for ($i = $maxVisible; $i < count($compatComponents); $i++): 
                                $compat = $compatComponents[$i];
                                $iconPath = '';
                                $pngPath = '../components/' . $compat['id'] . '.png';
                                $svgPath = '../components/' . $compat['id'] . '.svg';
                                if (file_exists($pngPath)) $iconPath = $pngPath;
                                elseif (file_exists($svgPath)) $iconPath = $svgPath;
                            ?>
                            <a href="?id=<?= urlencode($compat['id']) ?>" class="compat-chip compat-hidden" style="display:none;" title="<?= htmlspecialchars($compat['name']) ?>">
                                <?php if ($iconPath): ?>
                                    <img src="<?= htmlspecialchars($iconPath) ?>" alt="">
                                <?php else: ?>
                                    <span class="compat-icon"><span class="material-symbols-rounded" style="font-size:14px">view_in_ar</span></span>
                                <?php endif; ?>
                                <?= htmlspecialchars($compat['name']) ?>
                            </a>
                            <?php endfor; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        
         
        <div class="similar-section">
            <div class="similar-header">
                <h2 class="similar-title">Podobné komponenty</h2>
                <span class="similar-count"><?= count($similarComponents) ?> položek</span>
            </div>
            
            <?php if (!empty($similarComponents)): ?>
            <div class="similar-grid">
                <?php foreach ($similarComponents as $similar): ?>
                <a href="?id=<?= urlencode($similar['id']) ?>" class="similar-card">
                    <div class="similar-card-icon">
                        <?php
                        $similarSvg = '../components/' . $similar['id'] . '.svg';
                        $similarPng = '../components/' . $similar['id'] . '-small.png';
                        if (file_exists($similarSvg)): ?>
                            <img src="<?= htmlspecialchars($similarSvg) ?>" alt="">
                        <?php elseif (file_exists($similarPng)): ?>
                            <img src="<?= htmlspecialchars($similarPng) ?>" alt="">
                        <?php else: ?>
                            <span class="material-symbols-rounded" style="font-size:18px">science</span>
                        <?php endif; ?>
                    </div>
                    <div class="similar-card-name"><?= htmlspecialchars($similar['name'] ?? $similar['id']) ?></div>
                    <div class="similar-card-type"><?= htmlspecialchars($similar['type'] ?? 'Komponenta') ?></div>
                </a>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="no-similar">
                <span class="material-symbols-rounded" style="font-size:24px">search</span>
                <p>Žádné podobné komponenty nebyly nalezeny.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

     
    <div class="lightbox" id="lightbox">
        <button class="lightbox-close" onclick="closeLightbox()">&times;</button>
        <button class="lightbox-prev" onclick="changeLightboxImage(-1)">&#10094;</button>
        <button class="lightbox-next" onclick="changeLightboxImage(1)">&#10095;</button>
        <img src="" alt="" id="lightboxImage">
    </div>

    <style>
         
        .lightbox {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.95);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .lightbox.active {
            display: flex;
            opacity: 1;
        }
        
        .lightbox img {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
            border-radius: 8px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            transform: scale(0.9);
            transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        }
        
        .lightbox.active img {
            transform: scale(1);
        }
        
        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 30px;
            background: none;
            border: none;
            color: white;
            font-size: 48px;
            cursor: pointer;
            opacity: 0.7;
            transition: all 0.2s;
            line-height: 1;
        }
        
        .lightbox-close:hover {
            opacity: 1;
            transform: rotate(90deg);
        }
        
        .lightbox-prev,
        .lightbox-next {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: white;
            font-size: 32px;
            padding: 20px 16px;
            cursor: pointer;
            transition: all 0.2s;
            border-radius: 8px;
        }
        
        .lightbox-prev { left: 20px; }
        .lightbox-next { right: 20px; }
        
        .lightbox-prev:hover,
        .lightbox-next:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
         
        .thumbnail[data-type="photo"],
        .main-image:not(.svg-preview) {
            cursor: zoom-in;
        }
    </style>

    <script>
         
        const galleryPhotos = <?= json_encode($photos) ?>;
        let currentPhotoIndex = 0;
        
         
        document.querySelectorAll('.thumbnail').forEach(thumb => {
            thumb.addEventListener('click', function() {
                const src = this.dataset.src;
                const type = this.dataset.type;
                const mainImage = document.getElementById('mainImageContent');
                const mainContainer = document.getElementById('mainImage');
                
                 
                document.querySelectorAll('.thumbnail').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                
                 
                if (mainImage) {
                    mainImage.src = src;
                }
                
                 
                if (mainContainer) {
                    if (type === 'svg') {
                        mainContainer.classList.add('svg-preview');
                    } else {
                        mainContainer.classList.remove('svg-preview');
                    }
                }
                
                 
                if (type === 'photo') {
                    const photoIndex = galleryPhotos.indexOf(src);
                    if (photoIndex >= 0) {
                        currentPhotoIndex = photoIndex;
                    }
                }
            });
        });
        
         
        document.getElementById('mainImage')?.addEventListener('click', function() {
            if (!this.classList.contains('svg-preview') && galleryPhotos.length > 0) {
                openLightbox(currentPhotoIndex);
            }
        });
        
        function openLightbox(index) {
            if (galleryPhotos.length === 0) return;
            currentPhotoIndex = index;
            const lightbox = document.getElementById('lightbox');
            const lightboxImg = document.getElementById('lightboxImage');
            
            lightboxImg.src = galleryPhotos[currentPhotoIndex];
            lightbox.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeLightbox() {
            const lightbox = document.getElementById('lightbox');
            lightbox.classList.remove('active');
            document.body.style.overflow = '';
        }
        
        function changeLightboxImage(direction) {
            currentPhotoIndex += direction;
            if (currentPhotoIndex >= galleryPhotos.length) currentPhotoIndex = 0;
            if (currentPhotoIndex < 0) currentPhotoIndex = galleryPhotos.length - 1;
            
            const lightboxImg = document.getElementById('lightboxImage');
            lightboxImg.style.transform = 'scale(0.8)';
            lightboxImg.style.opacity = '0';
            
            setTimeout(() => {
                lightboxImg.src = galleryPhotos[currentPhotoIndex];
                lightboxImg.style.transform = 'scale(1)';
                lightboxImg.style.opacity = '1';
            }, 150);
        }
        
         
        document.addEventListener('keydown', function(e) {
            const lightbox = document.getElementById('lightbox');
            if (!lightbox.classList.contains('active')) return;
            
            if (e.key === 'Escape') closeLightbox();
            if (e.key === 'ArrowLeft') changeLightboxImage(-1);
            if (e.key === 'ArrowRight') changeLightboxImage(1);
        });
        
         
        document.getElementById('lightbox')?.addEventListener('click', function(e) {
            if (e.target === this) closeLightbox();
        });
        
         
        document.querySelectorAll('.compat-expand').forEach(btn => {
            btn.addEventListener('click', function() {
                const container = this.closest('.compatibility-chips');
                container.querySelectorAll('.compat-hidden').forEach(el => {
                    el.style.display = '';
                });
                this.style.display = 'none';
            });
        });
    </script>
</body>
</html>
