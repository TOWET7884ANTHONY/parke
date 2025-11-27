<?php
include 'config.php';

if ($_POST['username'] && $_POST['password']) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $user_type = $_POST['user_type'] ?? 'driver';
    
    if ($user_type === 'driver') {
        $stmt = $pdo->prepare("SELECT * FROM drivers WHERE username = ? OR email = ?");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user) {
            if (password_verify($password, $user['password'])) {
            } else if ($password === $user['password']) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $update_stmt = $pdo->prepare("UPDATE drivers SET password = ? WHERE id = ?");
                $update_stmt->execute([$hashed_password, $user['id']]);
            } else {
                $error = "Invalid username or password for driver account";
                header("Location: index.php?error=" . urlencode($error));
                exit();
            }
            
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['user_type'] = 'driver';
            $_SESSION['email'] = $user['email'];
            $_SESSION['phone'] = $user['phone'] ?? ''; 
            $_SESSION['car_plate'] = $user['car_plate'] ?? ''; 
            
            header("Location: driver_dashboard.php");
            exit();
            
        } else {
            $error = "Invalid username or password for driver account";
            header("Location: index.php?error=" . urlencode($error));
            exit();
        }
        
    } else {
        $stmt = $pdo->prepare("SELECT * FROM operators WHERE username = ? OR email = ?");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user) {
            if (password_verify($password, $user['password'])) {
            } else if ($password === $user['password']) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $update_stmt = $pdo->prepare("UPDATE operators SET password = ? WHERE id = ?");
                $update_stmt->execute([$hashed_password, $user['id']]);
            } else {
                $error = "Invalid username or password for operator account";
                header("Location: index.php?error=" . urlencode($error));
                exit();
            }
            
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['user_type'] = 'operator';
            $_SESSION['email'] = $user['email'];
            $_SESSION['company_name'] = $user['company_name'];
            $_SESSION['phone'] = $user['phone'] ?? '';
            
            header("Location: operator_dashboard.php");
            exit();
            
        } else {
            $error = "Invalid username or password for operator account";
            header("Location: index.php?error=" . urlencode($error));
            exit();
        }
    }
} else {
    header("Location: index.php");
    exit();
}
?>