<?php






header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$yamlPath = __DIR__ . '/../../data/presets.yaml';

if (!file_exists($yamlPath)) {
    
    echo json_encode(['presets' => [], 'source' => 'local']);
    exit;
}

$presets = [];
$content = file_get_contents($yamlPath);
$lines = explode("\n", $content);
$currentPreset = null;
$currentComponents = [];
$currentConnections = [];
$inComponents = false;
$inConnections = false;

foreach ($lines as $line) {
    
    if (preg_match('/^  - id:\s*(\S+)/', $line, $m)) {
        if ($currentPreset) {
            $currentPreset['components'] = $currentComponents;
            $currentPreset['connections'] = $currentConnections;
            $presets[] = $currentPreset;
        }
        $currentPreset = [
            'id' => $m[1],
            'name' => $m[1],
            'title' => $m[1],
            'description' => '',
            'components' => [],
            'connections' => []
        ];
        $currentComponents = [];
        $currentConnections = [];
        $inComponents = false;
        $inConnections = false;
    }
    elseif ($currentPreset) {
        if (preg_match('/^    name:\s*(.+)/', $line, $m)) {
            $currentPreset['name'] = trim($m[1]);
            $currentPreset['title'] = trim($m[1]);
        }
        elseif (preg_match('/^    title:\s*(.+)/', $line, $m)) {
            $currentPreset['title'] = trim($m[1]);
        }
        elseif (preg_match('/^    description:\s*(.+)/', $line, $m)) {
            $currentPreset['description'] = trim($m[1]);
        }
        elseif (preg_match('/^    components:/', $line)) {
            $inComponents = true;
            $inConnections = false;
        }
        elseif (preg_match('/^    connections:/', $line)) {
            $inConnections = true;
            $inComponents = false;
        }
        elseif ($inComponents && preg_match('/^      - component_id:\s*(\S+)/', $line, $m)) {
            $currentComponents[] = [
                'component_id' => $m[1],
                'x' => 0,
                'y' => 0
            ];
        }
        elseif ($inComponents && count($currentComponents) > 0) {
            $lastIdx = count($currentComponents) - 1;
            if (preg_match('/^        x:\s*(-?\d+)/', $line, $m)) {
                $currentComponents[$lastIdx]['x'] = (int)$m[1];
            }
            elseif (preg_match('/^        y:\s*(-?\d+)/', $line, $m)) {
                $currentComponents[$lastIdx]['y'] = (int)$m[1];
            }
        }
    }
}


if ($currentPreset) {
    $currentPreset['components'] = $currentComponents;
    $currentPreset['connections'] = $currentConnections;
    $presets[] = $currentPreset;
}

echo json_encode([
    'presets' => $presets,
    'source' => 'local'
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
