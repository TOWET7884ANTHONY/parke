<?php
include 'config.php';

if (isset($_POST['register'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $user_type = $_POST['user_type'] ?? 'driver';
    
    if (empty($username) || empty($email) || empty($password)) {
        $error = "All fields are required";
        header("Location: index.php?error=" . urlencode($error));
        exit();
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format";
        header("Location: index.php?error=" . urlencode($error));
        exit();
    }
    
    try {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        if ($user_type === 'driver') {
            $phone = $_POST['phone'] ?? '';
            $car_plate = $_POST['car_plate'] ?? '';
            
            $check_stmt = $pdo->prepare("SELECT id FROM drivers WHERE username = ? OR email = ?");
            $check_stmt->execute([$username, $email]);
            if ($check_stmt->fetch()) {
                $error = "Username or email already exists";
                header("Location: index.php?error=" . urlencode($error));
                exit();
            }
            
            $stmt = $pdo->prepare("INSERT INTO drivers (username, email, password, phone, car_plate) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$username, $email, $hashed_password, $phone, $car_plate]);
            
            $user_id = $pdo->lastInsertId();
            
            $_SESSION['user_id'] = $user_id;
            $_SESSION['username'] = $username;
            $_SESSION['user_type'] = 'driver';
            $_SESSION['email'] = $email;
            $_SESSION['phone'] = $phone; 
            $_SESSION['car_plate'] = $car_plate; 
            
            header("Location: driver_dashboard.php");
            
        } else {
            $company_name = $_POST['company_name'] ?? '';
            $business_phone = $_POST['business_phone'] ?? '';
            
            $check_stmt = $pdo->prepare("SELECT id FROM operators WHERE username = ? OR email = ?");
            $check_stmt->execute([$username, $email]);
            if ($check_stmt->fetch()) {
                $error = "Username or email already exists";
                header("Location: index.php?error=" . urlencode($error));
                exit();
            }
            
            $stmt = $pdo->prepare("INSERT INTO operators (username, email, password, company_name, phone) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$username, $email, $hashed_password, $company_name, $business_phone]);
            
            $user_id = $pdo->lastInsertId();
            
            $_SESSION['user_id'] = $user_id;
            $_SESSION['username'] = $username;
            $_SESSION['user_type'] = 'operator';
            $_SESSION['email'] = $email;
            $_SESSION['company_name'] = $company_name;
            $_SESSION['phone'] = $business_phone; 
            
            header("Location: operator_dashboard.php");
        }
        exit();
        
    } catch(PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
            $error = "Username or email already exists";
        } else {
            $error = "Registration failed. Please try again.";
        }
        header("Location: index.php?error=" . urlencode($error));
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>