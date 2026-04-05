<?php

ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Strict');


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


if (!isset($_SESSION['initiated'])) {
    session_regenerate_id(true);
    $_SESSION['initiated'] = true;
}


$timeout_duration = 3600;
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY']) > $timeout_duration) {
    session_unset();
    session_destroy();
    header('Location: ' . getLoginUrl());
    exit;
}
$_SESSION['LAST_ACTIVITY'] = time();


function requireLogin() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_email'])) {
        header('Location: ' . getLoginUrl());
        exit;
    }
}


function getLoginUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    return $protocol . '://' . $host . '/dashboard/pages/sign-in.php';
}



function logActivity($action, $details = '') {
    global $pdo;
    
    
    if (!isset($pdo)) {
        $dbConfigPath = dirname(__DIR__, 3) . '/configDB_prelab.php';
        if (!file_exists($dbConfigPath)) {
            error_log("DB config not found for activity log");
            return;
        }
        require_once $dbConfigPath;
    }
    
    $user_id = $_SESSION['user_id'] ?? null;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    
    try {
        
        if ($user_id) {
            $deleteStmt = $pdo->prepare("
                DELETE FROM activity_logs 
                WHERE user_id = ? AND action = ?
            ");
            $deleteStmt->execute([$user_id, $action]);
        }
        
        
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$user_id, $action, $details, $ip_address, $user_agent]);
    } catch (PDOException $e) {
        error_log("Activity log error: " . $e->getMessage());
    }
}


function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}


function generateCsrfToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}


function checkRateLimit($identifier) {
    if (!isset($_SESSION['rate_limit'])) {
        $_SESSION['rate_limit'] = [];
    }
    
    $current_time = time();
    $time_window = 900; 
    $max_attempts = 5;
    
    
    $_SESSION['rate_limit'] = array_filter($_SESSION['rate_limit'], function($timestamp) use ($current_time, $time_window) {
        return ($current_time - $timestamp) < $time_window;
    });
    
    if (count($_SESSION['rate_limit']) >= $max_attempts) {
        return false;
    }
    
    $_SESSION['rate_limit'][] = $current_time;
    return true;
}
?>
