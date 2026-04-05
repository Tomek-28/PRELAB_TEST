<?php
require_once __DIR__ . '/../includes/auth.php';

if (isset($_SESSION['user_id'])) {
    logActivity('logout', 'User logged out');
}

session_unset();
session_destroy();

header('Location: ./sign-in.php?logout=1');
exit;
?>
