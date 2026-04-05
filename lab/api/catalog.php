<?php






header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$yamlPath = __DIR__ . '/../../data/components.yaml';
$groupsPath = __DIR__ . '/../../data/groups.yaml';

if (!file_exists($yamlPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'Components file not found']);
    exit;
}




$compatibilityGroups = [];
if (file_exists($groupsPath)) {
    $groupsContent = file_get_contents($groupsPath);
    $groupLines = explode("\n", $groupsContent);
    $currentGroup = null;
    $inComponents = false;
    
    foreach ($groupLines as $line) {
        $line = rtrim($line);
        if (empty($line) || $line[0] === '#') continue;
        
        
        if (preg_match('/^  ([a-zA-Z0-9_]+):\s*$/', $line, $matches)) {
            $currentGroup = $matches[1];
            $compatibilityGroups[$currentGroup] = [];
            $inComponents = false;
        }
        
        elseif ($currentGroup && preg_match('/^    components:\s*$/', $line)) {
            $inComponents = true;
        }
        elseif ($currentGroup && preg_match('/^    \w+:\s*/', $line) && !preg_match('/^    components:/', $line)) {
            $inComponents = false;
        }
        
        elseif ($currentGroup && $inComponents && preg_match('/^      - (.+)$/', $line, $matches)) {
            $compatibilityGroups[$currentGroup][] = trim($matches[1]);
        }
    }
}




$components = [];
$content = file_get_contents($yamlPath);
$lines = explode("\n", $content);
$currentComponent = null;
$currentConnectors = [];
$inConnectors = false;
$inCompatibility = false;

foreach ($lines as $line) {
    
    if (preg_match('/^  - id:\s*(\S+)/', $line, $m)) {
        if ($currentComponent) {
            $currentComponent['connectors'] = $currentConnectors;
            $components[] = $currentComponent;
        }
        $currentComponent = [
            'id' => $m[1],
            'name' => $m[1],
            'type' => 'other',
            'component_source' => 'internal',
            'note_short' => '',
            'note_long' => '',
            'scale' => 1.0,
            'z_index' => 100,  
            'params' => [],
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
        elseif (preg_match('/^    component_source:\s*(\S+)/', $line, $m)) {
            $currentComponent['component_source'] = trim($m[1]);
        }
        elseif (preg_match('/^    scale:\s*([\d.]+)/', $line, $m)) {
            $currentComponent['scale'] = (float)$m[1];
        }
        elseif (preg_match('/^    z_index:\s*(\d+)/', $line, $m)) {
            $currentComponent['z_index'] = (int)$m[1];
        }
        elseif (preg_match('/^    note_short:\s*(.+)/', $line, $m)) {
            $currentComponent['note_short'] = trim($m[1]);
        }
        elseif (preg_match('/^    link_wiki:\s*(.+)/', $line, $m)) {
            $currentComponent['link_wiki'] = trim($m[1]);
        }
        elseif (preg_match('/^    connectors:/', $line)) {
            $inConnectors = true;
            $inCompatibility = false;
        }
        elseif ($inConnectors && preg_match('/^      - id:\s*(\w+)/', $line, $m)) {
            $currentConnectors[] = [
                'id' => $m[1],
                'x' => 0,
                'y' => 0,
                'angle' => 0,
                'number' => 1,  
                'compatibility' => []  
            ];
            $inCompatibility = false;
        }
        elseif ($inConnectors && count($currentConnectors) > 0) {
            $lastIdx = count($currentConnectors) - 1;
            if (preg_match('/^        x:\s*(-?\d+)/', $line, $m)) {
                $currentConnectors[$lastIdx]['x'] = (int)$m[1];
                $inCompatibility = false;
            }
            elseif (preg_match('/^        y:\s*(-?\d+)/', $line, $m)) {
                $currentConnectors[$lastIdx]['y'] = (int)$m[1];
                $inCompatibility = false;
            }
            elseif (preg_match('/^        angle:\s*(-?\d+)/', $line, $m)) {
                $currentConnectors[$lastIdx]['angle'] = (int)$m[1];
                $inCompatibility = false;
            }
            elseif (preg_match('/^        number:\s*(\d+)/', $line, $m)) {
                $currentConnectors[$lastIdx]['number'] = (int)$m[1];
                $inCompatibility = false;
            }
            elseif (preg_match('/^        compatibility:\s*$/', $line)) {
                $inCompatibility = true;
            }
            elseif ($inCompatibility && preg_match('/^          - (.+)$/', $line, $m)) {
                $currentConnectors[$lastIdx]['compatibility'][] = trim($m[1]);
            }
            elseif (preg_match('/^        \w+:/', $line)) {
                $inCompatibility = false;
            }
        }
        elseif (preg_match('/^    \w+:/', $line) && !preg_match('/^      /', $line)) {
            $inConnectors = false;
            $inCompatibility = false;
        }
    }
}


if ($currentComponent) {
    $currentComponent['connectors'] = $currentConnectors;
    $components[] = $currentComponent;
}





function resolveCompatibilityRules($compatibilityList, $allComponents, $groups) {
    $resolved = [];
    
    foreach ($compatibilityList as $entry) {
        $entry = trim($entry);
        
        
        if (strpos($entry, 'group:') === 0) {
            $groupName = trim(substr($entry, 6));
            if (isset($groups[$groupName])) {
                foreach ($groups[$groupName] as $compId) {
                    if (!in_array($compId, $resolved)) {
                        $resolved[] = $compId;
                    }
                }
            }
        }
        
        elseif (strpos($entry, 'type:') === 0) {
            $targetType = trim(substr($entry, 5));
            foreach ($allComponents as $comp) {
                if (($comp['type'] ?? '') === $targetType) {
                    if (!in_array($comp['id'], $resolved)) {
                        $resolved[] = $comp['id'];
                    }
                }
            }
        } else {
            
            if (!in_array($entry, $resolved)) {
                $resolved[] = $entry;
            }
        }
    }
    
    return $resolved;
}


foreach ($components as &$comp) {
    if (!empty($comp['connectors'])) {
        foreach ($comp['connectors'] as &$conn) {
            if (!empty($conn['compatibility'])) {
                $conn['compatibility'] = resolveCompatibilityRules(
                    $conn['compatibility'], 
                    $components, 
                    $compatibilityGroups
                );
            }
        }
        unset($conn);
    }
}
unset($comp);


$componentsDir = __DIR__ . '/../../components/';
foreach ($components as &$comp) {
    $svgPath = $componentsDir . $comp['id'] . '.svg';
    $webpPath = $componentsDir . $comp['id'] . '.webp';
    if (file_exists($svgPath)) {
        $svgContent = file_get_contents($svgPath);
        
        $svgContent = preg_replace('/<\?xml[^>]*\?>/', '', $svgContent);
        $svgContent = preg_replace('/<!DOCTYPE[^>]*>/', '', $svgContent);
        $comp['component_svg'] = trim($svgContent);
        $comp['component_type'] = 'svg';
    } elseif (file_exists($webpPath)) {
        $comp['component_webp'] = '../../components/' . $comp['id'] . '.webp';
        $comp['component_type'] = 'webp';
    }
}
unset($comp);

echo json_encode([
    'components' => $components,
    'source' => 'local'
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
