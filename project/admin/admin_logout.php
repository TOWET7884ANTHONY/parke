<?php
session_start();

if (isset($_SESSION['admin_id'])) {
    include '../config.php';
    
    $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'logout', 'Admin logged out', ?, ?)");
    $log_stmt->execute([$_SESSION['admin_id'], $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
}

session_destroy();

header("Location: admin_login.php");
exit();
?>