<?php
session_start();
include '../config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $email = trim($_POST['email']);
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (!empty($_POST['id'])) {
        if (!empty($password)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE operators SET username = ?, password = ?, email = ?, full_name = ?, phone = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$username, $hashed_password, $email, $full_name, $phone, $is_active, $_POST['id']]);
        } else {
            $stmt = $pdo->prepare("UPDATE operators SET username = ?, email = ?, full_name = ?, phone = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$username, $email, $full_name, $phone, $is_active, $_POST['id']]);
        }
        $message = "Operator updated successfully!";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO operators (username, password, email, full_name, phone, is_active) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$username, $hashed_password, $email, $full_name, $phone, $is_active]);
        $message = "Operator added successfully!";
    }
    
    $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'operator_update', ?, ?, ?)");
    $log_stmt->execute([$_SESSION['admin_id'], "Operator {$username} " . (!empty($_POST['id']) ? 'updated' : 'added'), $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
    
    header("Location: admin_operators.php?success=" . urlencode($message));
    exit();
}

if ($action === 'delete' && !empty($id)) {
    $stmt = $pdo->prepare("DELETE FROM operators WHERE id = ?");
    $stmt->execute([$id]);
    
    $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'operator_delete', ?, ?, ?)");
    $log_stmt->execute([$_SESSION['admin_id'], "Operator ID {$id} deleted", $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
    
    header("Location: admin_operators.php?success=" . urlencode("Operator deleted successfully!"));
    exit();
}

$stmt = $pdo->query("SELECT * FROM operators ORDER BY created_at DESC");
$operators = $stmt->fetchAll();

$edit_operator = null;
if ($action === 'edit' && !empty($id)) {
    $stmt = $pdo->prepare("SELECT * FROM operators WHERE id = ?");
    $stmt->execute([$id]);
    $edit_operator = $stmt->fetch();
}

$total_operators = count($operators);
$active_operators = count(array_filter($operators, function($op) { 
    return isset($op['is_active']) && $op['is_active']; 
}));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Operators Management - Parke</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Arial', sans-serif;
        }
        
        :root {
            --primary: #4CAF50;
            --secondary: #2196F3;
            --danger: #f44336;
            --warning: #ff9800;
            --info: #17a2b8;
            --dark: #343a40;
            --light: #f8f9fa;
        }
        
        body {
            background: #f5f5f5;
            color: #333;
        }
        
        .admin-header {
            background: white;
            padding: 1rem 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .admin-nav {
            background: var(--dark);
            color: white;
            padding: 1rem 2rem;
        }
        
        .nav-links {
            display: flex;
            gap: 2rem;
            list-style: none;
        }
        
        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: background 0.3s;
        }
        
        .nav-links a:hover,
        .nav-links a.active {
            background: rgba(255,255,255,0.1);
        }
        
        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .page-header h1 {
            color: var(--dark);
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 0.9rem;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: #45a049;
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background: #d32f2f;
        }
        
        .btn-secondary {
            background: var(--secondary);
            color: white;
        }
        
        .btn-secondary:hover {
            background: #0b7dda;
        }
        
        .card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: var(--dark);
            font-weight: bold;
        }
        
        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e1e5e9;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .form-check {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-check-input {
            width: 18px;
            height: 18px;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background: #f8f9fa;
            font-weight: bold;
            color: var(--dark);
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .status-active {
            background: #e8f5e8;
            color: var(--primary);
        }
        
        .status-inactive {
            background: #ffebee;
            color: var(--danger);
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .logout-btn {
            background: var(--danger);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        
        .logout-btn:hover {
            background: #d32f2f;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
            border-top: 4px solid var(--primary);
        }
        
        .stat-card.active {
            border-top-color: var(--warning);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .stat-card.active .stat-number {
            color: var(--warning);
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .operator-avatar {
            width: 40px;
            height: 40px;
            background: var(--info);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="admin-header">
        <div class="brand">
            <h1>Parke Admin Dashboard</h1>
        </div>
        <div class="user-info">
            <div class="user-avatar">
                <?php echo strtoupper(substr($_SESSION['admin_name'], 0, 1)); ?>
            </div>
            <div>
                <strong><?php echo htmlspecialchars($_SESSION['admin_name']); ?></strong>
                <div style="font-size: 0.8rem; color: #666;">Administrator</div>
            </div>
            <a href="admin_logout.php" class="logout-btn">Logout</a>
        </div>
    </div>
    
    <nav class="admin-nav">
        <ul class="nav-links">
            <li><a href="admin_dashboard.php">📊 Dashboard</a></li>
            <li><a href="admin_parking_lots.php">🅿️ Parking Lots</a></li>
            <li><a href="admin_drivers.php">👥 Drivers</a></li>
            <li><a href="admin_operators.php" class="active">🏢 Operators</a></li>
            <li><a href="admin_reservations.php">📋 Reservations</a></li>
            <li><a href="admin_reports.php">📈 Reports</a></li>
            <li><a href="admin_settings.php">⚙️ Settings</a></li>
        </ul>
    </nav>
    
    <div class="container">
        <div class="page-header">
            <h1>🏢 Parking Operators Management</h1>
            <a href="admin_operators.php?action=add" class="btn btn-primary">Add New Operator</a>
        </div>
        
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
        <?php endif; ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $total_operators; ?></div>
                <div class="stat-label">Total Operators</div>
            </div>
            <div class="stat-card active">
                <div class="stat-number"><?php echo $active_operators; ?></div>
                <div class="stat-label">Active Operators</div>
            </div>
        </div>

        <?php if ($action === 'add' || $action === 'edit'): ?>
            <div class="card">
                <h2><?php echo $action === 'add' ? 'Add New Operator' : 'Edit Operator'; ?></h2>
                <form method="POST" action="">
                    <?php if ($edit_operator): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_operator['id']; ?>">
                    <?php endif; ?>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="username">Username</label>
                            <input type="text" id="username" name="username" class="form-control" 
                                   value="<?php echo $edit_operator ? htmlspecialchars($edit_operator['username']) : ''; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" class="form-control" 
                                   value="<?php echo $edit_operator ? htmlspecialchars($edit_operator['email']) : ''; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" 
                               value="<?php echo $edit_operator ? htmlspecialchars($edit_operator['full_name']) : ''; ?>" required>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="phone">Phone Number</label>
                            <input type="tel" id="phone" name="phone" class="form-control" 
                                   value="<?php echo $edit_operator ? htmlspecialchars($edit_operator['phone']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="password"><?php echo $action === 'add' ? 'Password' : 'New Password (leave blank to keep current)'; ?></label>
                            <input type="password" id="password" name="password" class="form-control" 
                                   <?php echo $action === 'add' ? 'required' : ''; ?>>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="is_active" name="is_active" class="form-check-input" value="1" 
                                   <?php echo (isset($edit_operator['is_active']) && $edit_operator['is_active'] == 1) || $action === 'add' ? 'checked' : ''; ?>>
                            <label for="is_active">Active</label>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem;">
                        <button type="submit" class="btn btn-primary">
                            <?php echo $action === 'add' ? 'Add Operator' : 'Update Operator'; ?>
                        </button>
                        <a href="admin_operators.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <?php if ($action !== 'add' && $action !== 'edit'): ?>
            <div class="card">
                <h2>All Operators</h2>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Operator</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($operators) > 0): ?>
                                <?php foreach ($operators as $operator): ?>
                                    <tr>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 1rem;">
                                                <div class="operator-avatar">
                                                    <?php echo strtoupper(substr($operator['username'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($operator['username']); ?></strong>
                                                    <div style="font-size: 0.8rem; color: #666;"><?php echo htmlspecialchars($operator['full_name'] ?? 'N/A'); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-size: 0.9rem;">
                                                <div><?php echo htmlspecialchars($operator['email']); ?></div>
                                                <div style="color: #666;"><?php echo htmlspecialchars($operator['phone'] ?? 'N/A'); ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo (isset($operator['is_active']) && $operator['is_active']) ? 'active' : 'inactive'; ?>">
                                                <?php echo (isset($operator['is_active']) && $operator['is_active']) ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td><?php echo isset($operator['last_login']) && $operator['last_login'] ? date('M j, Y g:i A', strtotime($operator['last_login'])) : 'Never'; ?></td>
                                        <td><?php echo date('M j, Y', strtotime($operator['created_at'])); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="admin_operators.php?action=edit&id=<?php echo $operator['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                                <a href="admin_operators.php?action=delete&id=<?php echo $operator['id']; ?>" class="btn btn-danger btn-sm" 
                                                   onclick="return confirm('Are you sure you want to delete this operator?')">Delete</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #666; padding: 2rem;">
                                        No operators found. <a href="admin_operators.php?action=add">Add the first one</a>.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const deleteButtons = document.querySelectorAll('.btn-danger');
            deleteButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    if (!confirm('Are you sure you want to delete this operator?')) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>