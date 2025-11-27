<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'operator') {
    header("Location: index.php");
    exit();
}

$operator_id = $_SESSION['user_id'];
$success = '';
$error = '';

$operator_stmt = $pdo->prepare("SELECT * FROM operators WHERE id = ?");
$operator_stmt->execute([$operator_id]);
$operator = $operator_stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $company_name = trim($_POST['company_name']);
        $phone = trim($_POST['phone']);
        $notification_preferences = implode(',', $_POST['notifications'] ?? []);

        try {
            $update_stmt = $pdo->prepare("
                UPDATE operators 
                SET company_name = ?, phone = ?, notification_preferences = ? 
                WHERE id = ?
            ");
            $update_stmt->execute([$company_name, $phone, $notification_preferences, $operator_id]);
            
            
            $_SESSION['company_name'] = $company_name;
            $_SESSION['phone'] = $phone;
            
            $success = "Profile updated successfully!";
        } catch (PDOException $e) {
            $error = "Error updating profile: " . $e->getMessage();
        }
    }

    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        if ($new_password !== $confirm_password) {
            $error = "New passwords do not match!";
        } elseif (!password_verify($current_password, $operator['password'])) {
            $error = "Current password is incorrect!";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $password_stmt = $pdo->prepare("UPDATE operators SET password = ? WHERE id = ?");
            $password_stmt->execute([$hashed_password, $operator_id]);
            $success = "Password changed successfully!";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Operator Settings - Parke</title>
   <style>:root {
    --primary: #6366f1;
    --primary-dark: #4f46e5;
    --secondary: #10b981;
    --accent: #f59e0b;
    --danger: #ef4444;
    --dark: #1e293b;
    --light: #f8fafc;
    --gray: #64748b;
    --glass: rgba(255, 255, 255, 0.1);
    --shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    --transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Inter', 'Segoe UI', 'Arial', sans-serif;
}

body {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    color: var(--dark);
    line-height: 1.6;
}

.container {
    max-width: 800px;
    margin: 2rem auto;
    padding: 0 2rem;
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--dark);
    text-decoration: none;
    padding: 12px 20px;
    background: rgba(255, 255, 255, 0.9);
    border-radius: 12px;
    font-weight: 600;
    margin-bottom: 1.5rem;
    transition: var(--transition);
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.back-link:hover {
    background: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.15);
}

h1 {
    font-size: 2.5rem;
    font-weight: 800;
    margin-bottom: 2rem;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.settings-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    padding: 2.5rem;
    border-radius: 20px;
    box-shadow: var(--shadow);
    margin-bottom: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.2);
    position: relative;
    overflow: hidden;
}

.settings-section::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
}

.settings-section h2 {
    font-size: 1.5rem;
    font-weight: 700;
    margin-bottom: 1.5rem;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-group {
    margin-bottom: 1.5rem;
}

.form-group label {
    display: block;
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 0.5rem;
    font-size: 0.95rem;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 1rem 1.2rem;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 1rem;
    transition: var(--transition);
    background: white;
}

.form-group input:focus,
.form-group select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
    transform: translateY(-2px);
}

.form-group input:disabled {
    background: #f8fafc;
    color: var(--gray);
    cursor: not-allowed;
}

.checkbox-group {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    margin-top: 1rem;
}

.checkbox-group label {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem;
    background: white;
    border-radius: 12px;
    cursor: pointer;
    transition: var(--transition);
    border: 2px solid transparent;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.checkbox-group label:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    border-color: var(--primary);
}

.checkbox-group input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: var(--primary);
}

.btn {
    padding: 12px 24px;
    background: var(--primary);
    color: white;
    text-decoration: none;
    border-radius: 12px;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    font-weight: 600;
    transition: var(--transition);
    font-size: 0.95rem;
    box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
}

.btn:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4);
}

.success-message,
.error-message {
    padding: 1.5rem;
    border-radius: 12px;
    margin-bottom: 2rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    animation: slideIn 0.5s ease-out;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.success-message {
    background: rgba(16, 185, 129, 0.1);
    color: #065f46;
    border-left: 4px solid var(--secondary);
}

.error-message {
    background: rgba(239, 68, 68, 0.1);
    color: #7f1d1d;
    border-left: 4px solid var(--danger);
}

small {
    color: var(--gray);
    font-size: 0.8rem;
    margin-top: 0.25rem;
    display: block;
}

@media (max-width: 768px) {
    .container {
        padding: 0 1rem;
        margin: 1rem auto;
    }
    
    .settings-section {
        padding: 1.5rem;
    }
    
    h1 {
        font-size: 2rem;
    }
}</style>
</head>
<body>
    <div class="container">
        <a href="operator_dashboard.php" class="back-link">← Back to Dashboard</a>
        <h1>⚙️ Operator Settings</h1>

        <?php if ($success): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="settings-section">
            <h2>👤 Profile Information</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" value="<?php echo htmlspecialchars($operator['username']); ?>" disabled>
                    <small style="color: #666;">Username cannot be changed</small>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" value="<?php echo htmlspecialchars($operator['email']); ?>" disabled>
                    <small style="color: #666;">Email cannot be changed</small>
                </div>

                <div class="form-group">
                    <label>Company Name *</label>
                    <input type="text" name="company_name" value="<?php echo htmlspecialchars($operator['company_name'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone" value="<?php echo htmlspecialchars($operator['phone'] ?? ''); ?>">
                </div>

                <button type="submit" name="update_profile" value="1" class="btn">Update Profile</button>
            </form>
        </div>

        <div class="settings-section">
            <h2>🔔 Notification Preferences</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Receive notifications for:</label>
                    <div class="checkbox-group">
                        <?php
                        $current_notifications = explode(',', $operator['notification_preferences'] ?? '');
                        $notification_options = [
                            'new_reservations' => 'New Reservations',
                            'cancellations' => 'Reservation Cancellations',
                            'reviews' => 'New Customer Reviews',
                            'payments' => 'Payment Issues',
                            'system' => 'System Updates'
                        ];
                        ?>
                        <?php foreach ($notification_options as $key => $label): ?>
                        <label>
                            <input type="checkbox" name="notifications[]" value="<?php echo $key; ?>"
                                <?php echo in_array($key, $current_notifications) ? 'checked' : ''; ?>>
                            <?php echo $label; ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button type="submit" name="update_profile" value="1" class="btn">Save Preferences</button>
            </form>
        </div>

        <div class="settings-section">
            <h2>🔒 Change Password</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>
                </div>

                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" required minlength="6">
                </div>

                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" required minlength="6">
                </div>

                <button type="submit" name="change_password" value="1" class="btn">Change Password</button>
            </form>
        </div>
    </div>
</body>
</html>


