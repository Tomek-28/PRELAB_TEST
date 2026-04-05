<?php












session_start();


$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
header("Access-Control-Allow-Origin: $origin");
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once dirname(__DIR__, 3) . '/configDB_prelab.php';

$method = $_SERVER['REQUEST_METHOD'];
$currentUserId = $_SESSION['user_id'] ?? null;

try {
    switch ($method) {
        case 'GET':
            handleGet($pdo, $currentUserId);
            break;
            
        case 'POST':
            handlePost($pdo, $currentUserId);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Metoda není podporována']);
    }
} catch (PDOException $e) {
    error_log("Database error in validate.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Chyba databáze']);
} catch (Exception $e) {
    error_log("Error in validate.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}







function handleGet($pdo, $currentUserId) {
    
    if (isset($_GET['templates'])) {
        $stmt = $pdo->query("
            SELECT id, name, description, task_type, difficulty_level, 
                   required_components, created_at 
            FROM lab_templates 
            WHERE is_active = 1 
            ORDER BY difficulty_level, name
        ");
        $templates = $stmt->fetchAll();
        
        
        foreach ($templates as &$template) {
            $template['required_components'] = json_decode($template['required_components'], true);
        }
        
        echo json_encode(['success' => true, 'templates' => $templates]);
        return;
    }
    
    
    if (!empty($_GET['template_id']) && empty($_GET['layout_id'])) {
        $templateId = (int)$_GET['template_id'];
        
        $stmt = $pdo->prepare("
            SELECT id, name, description, task_type, difficulty_level,
                   template_graph, required_components, hints
            FROM lab_templates 
            WHERE id = ? AND is_active = 1
        ");
        $stmt->execute([$templateId]);
        $template = $stmt->fetch();
        
        if ($template) {
            $template['template_graph'] = json_decode($template['template_graph'], true);
            $template['required_components'] = json_decode($template['required_components'], true);
            $template['hints'] = json_decode($template['hints'], true);
            echo json_encode(['success' => true, 'template' => $template]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Šablona nenalezena']);
        }
        return;
    }
    
    
    if (!empty($_GET['layout_id']) && !empty($_GET['template_id'])) {
        $layoutId = (int)$_GET['layout_id'];
        $templateId = (int)$_GET['template_id'];
        
        
        $stmt = $pdo->prepare("
            SELECT connection_graph FROM saved_layouts 
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$layoutId, $currentUserId]);
        $layout = $stmt->fetch();
        
        if (!$layout) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Layout nenalezen']);
            return;
        }
        
        $connectionGraph = json_decode($layout['connection_graph'], true);
        
        
        $stmt = $pdo->prepare("
            SELECT template_graph, required_components FROM lab_templates 
            WHERE id = ? AND is_active = 1
        ");
        $stmt->execute([$templateId]);
        $template = $stmt->fetch();
        
        if (!$template) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Šablona nenalezena']);
            return;
        }
        
        $templateGraph = json_decode($template['template_graph'], true);
        $requiredComponents = json_decode($template['required_components'], true);
        
        
        $result = validateGraph($connectionGraph, $templateGraph, $requiredComponents);
        
        
        storeValidationResult($pdo, $currentUserId, $templateId, $layoutId, $result);
        
        echo json_encode([
            'success' => true, 
            'validation' => $result
        ]);
        return;
    }
    
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Neplatné parametry']);
}




function handlePost($pdo, $currentUserId) {
    $payload = json_decode(file_get_contents('php://input'), true);
    
    if (empty($payload['template_id']) || empty($payload['connection_graph'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Vyžadováno: template_id a connection_graph']);
        return;
    }
    
    $templateId = (int)$payload['template_id'];
    $connectionGraph = $payload['connection_graph'];
    
    
    $stmt = $pdo->prepare("
        SELECT template_graph, required_components FROM lab_templates 
        WHERE id = ? AND is_active = 1
    ");
    $stmt->execute([$templateId]);
    $template = $stmt->fetch();
    
    if (!$template) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Šablona nenalezena']);
        return;
    }
    
    $templateGraph = json_decode($template['template_graph'], true);
    $requiredComponents = json_decode($template['required_components'], true);
    
    
    $result = validateGraph($connectionGraph, $templateGraph, $requiredComponents);
    
    
    if ($currentUserId) {
        storeValidationResult($pdo, $currentUserId, $templateId, null, $result);
    }
    
    echo json_encode([
        'success' => true, 
        'validation' => $result
    ]);
}









function validateGraph($studentGraph, $templateGraph, $requiredComponents) {
    $result = [
        'is_valid' => true,
        'score' => 0,
        'max_score' => 100,
        'matched_components' => [],
        'matched_connections' => [],
        'missing_components' => [],
        'missing_connections' => [],
        'extra_components' => [],
        'incorrect_connections' => [],
        'errors' => [],
        'warnings' => [],
        'feedback' => []
    ];
    
    if (!$studentGraph || !$templateGraph) {
        $result['is_valid'] = false;
        $result['errors'][] = 'Chybí data pro validaci';
        return $result;
    }
    
    $studentNodes = $studentGraph['nodes'] ?? [];
    $studentEdges = $studentGraph['edges'] ?? [];
    $templateNodes = $templateGraph['nodes'] ?? [];
    $templateEdges = $templateGraph['edges'] ?? [];
    
    
    $studentByType = [];
    foreach ($studentNodes as $node) {
        $type = $node['type'] ?? $node['componentId'] ?? 'unknown';
        if (!isset($studentByType[$type])) {
            $studentByType[$type] = [];
        }
        $studentByType[$type][] = $node;
    }
    
    
    $usedStudentNodes = [];
    $templateToStudent = []; 
    
    foreach ($templateNodes as $tNode) {
        $tType = $tNode['type'] ?? 'unknown';
        $tId = $tNode['id'] ?? null;
        $tRequired = $tNode['required'] ?? true;
        $tLabel = $tNode['label'] ?? $tType;
        
        
        $matched = false;
        if (isset($studentByType[$tType])) {
            foreach ($studentByType[$tType] as $sNode) {
                $sInstanceId = $sNode['instanceId'] ?? null;
                if ($sInstanceId && !in_array($sInstanceId, $usedStudentNodes)) {
                    $matched = true;
                    $usedStudentNodes[] = $sInstanceId;
                    $templateToStudent[$tId] = $sInstanceId;
                    $result['matched_components'][] = [
                        'template_node' => $tId,
                        'student_instance' => $sInstanceId,
                        'type' => $tType,
                        'label' => $tLabel
                    ];
                    break;
                }
            }
        }
        
        if (!$matched && $tRequired) {
            $result['missing_components'][] = [
                'id' => $tId,
                'type' => $tType,
                'label' => $tLabel
            ];
            $result['errors'][] = "Chybí komponenta: $tLabel ($tType)";
            $result['is_valid'] = false;
        }
    }
    
    
    foreach ($studentNodes as $sNode) {
        $sInstanceId = $sNode['instanceId'] ?? null;
        if ($sInstanceId && !in_array($sInstanceId, $usedStudentNodes)) {
            $sType = $sNode['type'] ?? $sNode['componentId'] ?? 'unknown';
            $result['extra_components'][] = [
                'instance_id' => $sInstanceId,
                'type' => $sType
            ];
            $result['warnings'][] = "Nadbytečná komponenta typu: $sType";
        }
    }
    
    
    $usedStudentEdges = [];
    
    foreach ($templateEdges as $tEdge) {
        $tFromNode = $tEdge['from']['node'] ?? null;
        $tToNode = $tEdge['to']['node'] ?? null;
        $tFromPort = $tEdge['from']['port_type'] ?? $tEdge['from']['port'] ?? null;
        $tToPort = $tEdge['to']['port_type'] ?? $tEdge['to']['port'] ?? null;
        $tRequired = $tEdge['required'] ?? true;
        
        
        $sFromNode = $templateToStudent[$tFromNode] ?? null;
        $sToNode = $templateToStudent[$tToNode] ?? null;
        
        if (!$sFromNode || !$sToNode) {
            if ($tRequired) {
                $result['missing_connections'][] = [
                    'from' => ['node' => $tFromNode, 'port' => $tFromPort],
                    'to' => ['node' => $tToNode, 'port' => $tToPort]
                ];
            }
            continue;
        }
        
        
        $matched = false;
        foreach ($studentEdges as $idx => $sEdge) {
            if (in_array($idx, $usedStudentEdges)) continue;
            
            $sFromNodeId = $sEdge['from']['node'] ?? null;
            $sToNodeId = $sEdge['to']['node'] ?? null;
            
            
            $directMatch = ($sFromNodeId === $sFromNode && $sToNodeId === $sToNode);
            $reverseMatch = ($sFromNodeId === $sToNode && $sToNodeId === $sFromNode);
            
            if ($directMatch || $reverseMatch) {
                
                $portMatch = true;
                if ($tFromPort && $tToPort) {
                    $sFromPort = $sEdge['from']['port'] ?? null;
                    $sToPort = $sEdge['to']['port'] ?? null;
                    
                    if ($directMatch) {
                        $portMatch = matchesPortType($sFromPort, $tFromPort) && 
                                     matchesPortType($sToPort, $tToPort);
                    } else {
                        $portMatch = matchesPortType($sFromPort, $tToPort) && 
                                     matchesPortType($sToPort, $tFromPort);
                    }
                }
                
                if ($portMatch) {
                    $matched = true;
                    $usedStudentEdges[] = $idx;
                    $result['matched_connections'][] = [
                        'template_edge' => "$tFromNode -> $tToNode",
                        'student_edge' => "$sFromNodeId -> $sToNodeId"
                    ];
                    break;
                }
            }
        }
        
        if (!$matched && $tRequired) {
            $result['missing_connections'][] = [
                'from' => ['node' => $tFromNode, 'port' => $tFromPort],
                'to' => ['node' => $tToNode, 'port' => $tToPort]
            ];
            $result['errors'][] = "Chybí spojení mezi: $tFromNode a $tToNode";
            $result['is_valid'] = false;
        }
    }
    
    
    foreach ($studentEdges as $idx => $sEdge) {
        if (!in_array($idx, $usedStudentEdges)) {
            $result['incorrect_connections'][] = $sEdge;
            $result['warnings'][] = "Nadbytečné spojení: " . 
                ($sEdge['from']['node'] ?? '?') . " -> " . ($sEdge['to']['node'] ?? '?');
        }
    }
    
    
    $totalComponents = count($templateNodes);
    $totalConnections = count($templateEdges);
    $totalPoints = $totalComponents + $totalConnections;
    
    $earnedComponents = count($result['matched_components']);
    $earnedConnections = count($result['matched_connections']);
    $earnedPoints = $earnedComponents + $earnedConnections;
    
    
    $extraPenalty = (count($result['extra_components']) + count($result['incorrect_connections'])) * 0.5;
    $earnedPoints = max(0, $earnedPoints - $extraPenalty);
    
    if ($totalPoints > 0) {
        $result['score'] = round(($earnedPoints / $totalPoints) * 100);
    } else {
        $result['score'] = 100;
    }
    
    
    if ($result['is_valid'] && $result['score'] >= 90) {
        $result['feedback'][] = [
            'type' => 'success',
            'message' => '🎉 Výborně! Aparatura je sestavena správně!'
        ];
    } elseif ($result['score'] >= 70) {
        $result['feedback'][] = [
            'type' => 'warning',
            'message' => '👍 Dobrá práce! Zbývá pár drobností k opravě.'
        ];
    } elseif ($result['score'] >= 50) {
        $result['feedback'][] = [
            'type' => 'info',
            'message' => '🔧 Máte základ, ale je třeba doplnit některé komponenty a spojení.'
        ];
    } else {
        $result['feedback'][] = [
            'type' => 'error',
            'message' => '❌ Aparatura potřebuje značné úpravy. Zkontrolujte návod.'
        ];
    }
    
    return $result;
}




function matchesPortType($actualPort, $expectedPortType) {
    if (!$actualPort || !$expectedPortType) return true;
    
    
    return stripos($actualPort, $expectedPortType) !== false ||
           stripos($expectedPortType, $actualPort) !== false;
}




function storeValidationResult($pdo, $userId, $templateId, $layoutId, $result) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO validation_results 
            (user_id, template_id, layout_id, is_valid, score, validation_details)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $userId,
            $templateId,
            $layoutId,
            $result['is_valid'] ? 1 : 0,
            $result['score'],
            json_encode($result, JSON_UNESCAPED_UNICODE)
        ]);
    } catch (PDOException $e) {
        
        error_log("Failed to store validation result: " . $e->getMessage());
    }
}
?>
