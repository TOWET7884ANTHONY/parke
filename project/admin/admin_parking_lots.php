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
    $name = trim($_POST['name']);
    $address = trim($_POST['address']);
    $total_slots = intval($_POST['total_slots']);
    $hourly_rate = floatval($_POST['hourly_rate']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (!empty($_POST['id'])) {
        $stmt = $pdo->prepare("UPDATE parking_lots SET name = ?, address = ?, total_slots = ?, hourly_rate = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$name, $address, $total_slots, $hourly_rate, $is_active, $_POST['id']]);
        $message = "Parking lot updated successfully!";
    } else {
        $stmt = $pdo->prepare("INSERT INTO parking_lots (name, address, total_slots, hourly_rate, is_active) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$name, $address, $total_slots, $hourly_rate, $is_active]);
        $message = "Parking lot added successfully!";
    }
    
    $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'parking_lot_update', ?, ?, ?)");
    $log_stmt->execute([$_SESSION['admin_id'], "Parking lot {$name} " . (!empty($_POST['id']) ? 'updated' : 'added'), $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
    
    header("Location: admin_parking_lots.php?success=" . urlencode($message));
    exit();
}

if ($action === 'delete' && !empty($id)) {
    $stmt = $pdo->prepare("DELETE FROM parking_lots WHERE id = ?");
    $stmt->execute([$id]);
    
    $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'parking_lot_delete', ?, ?, ?)");
    $log_stmt->execute([$_SESSION['admin_id'], "Parking lot ID {$id} deleted", $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
    
    header("Location: admin_parking_lots.php?success=" . urlencode("Parking lot deleted successfully!"));
    exit();
}

$stmt = $pdo->query("SELECT * FROM parking_lots ORDER BY created_at DESC");
$parking_lots = $stmt->fetchAll();

$edit_lot = null;
if ($action === 'edit' && !empty($id)) {
    $stmt = $pdo->prepare("SELECT * FROM parking_lots WHERE id = ?");
    $stmt->execute([$id]);
    $edit_lot = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parking Lots Management - Parke</title>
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
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #666;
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
            <li><a href="admin_parking_lots.php" class="active">🅿️ Parking Lots</a></li>
            <li><a href="admin_drivers.php">👥 Drivers</a></li>
            <li><a href="admin_operators.php">🏢 Operators</a></li>
            <li><a href="admin_reservations.php">📋 Reservations</a></li>
            <li><a href="admin_reports.php">📈 Reports</a></li>
            <li><a href="admin_settings.php">⚙️ Settings</a></li>
        </ul>
    </nav>
    
    <div class="container">
        <div class="page-header">
            <h1>🅿️ Parking Lots Management</h1>
            <a href="admin_parking_lots.php?action=add" class="btn btn-primary">Add New Parking Lot</a>
        </div>
        
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
        <?php endif; ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo count($parking_lots); ?></div>
                <div class="stat-label">Total Parking Lots</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">
                    <?php 
                    $active_count = 0;
                    foreach ($parking_lots as $lot) {
                        if (isset($lot['is_active']) && $lot['is_active']) {
                            $active_count++;
                        }
                    }
                    echo $active_count;
                    ?>
                </div>
                <div class="stat-label">Active Lots</div>
            </div>
        </div>
        
        <?php if ($action === 'add' || $action === 'edit'): ?>
            <div class="card">
                <h2><?php echo $action === 'add' ? 'Add New Parking Lot' : 'Edit Parking Lot'; ?></h2>
                <form method="POST" action="">
                    <?php if ($edit_lot): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_lot['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="name">Parking Lot Name</label>
                        <input type="text" id="name" name="name" class="form-control" 
                               value="<?php echo $edit_lot ? htmlspecialchars($edit_lot['name']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="address">Address</label>
                        <textarea id="address" name="address" class="form-control" rows="3" required><?php echo $edit_lot ? htmlspecialchars($edit_lot['address']) : ''; ?></textarea>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="total_slots">Total Slots</label>
                            <input type="number" id="total_slots" name="total_slots" class="form-control" 
                                   value="<?php echo $edit_lot ? $edit_lot['total_slots'] : ''; ?>" min="1" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="hourly_rate">Hourly Rate (UGX)</label>
                            <input type="number" id="hourly_rate" name="hourly_rate" class="form-control" 
                                   value="<?php echo $edit_lot && isset($edit_lot['hourly_rate']) ? $edit_lot['hourly_rate'] : ''; ?>" step="0.01" min="0" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="is_active" name="is_active" class="form-check-input" value="1" 
                                   <?php echo (isset($edit_lot['is_active']) && $edit_lot['is_active'] == 1) || $action === 'add' ? 'checked' : ''; ?>>
                            <label for="is_active">Active</label>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem;">
                        <button type="submit" class="btn btn-primary">
                            <?php echo $action === 'add' ? 'Add Parking Lot' : 'Update Parking Lot'; ?>
                        </button>
                        <a href="admin_parking_lots.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <?php if ($action !== 'add' && $action !== 'edit'): ?>
            <div class="card">
                <h2>All Parking Lots</h2>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Address</th>
                                <th>Total Slots</th>
                                <th>Hourly Rate</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($parking_lots) > 0): ?>
                                <?php foreach ($parking_lots as $lot): ?>
                                    <tr>
                                        <td>#<?php echo $lot['id']; ?></td>
                                        <td><?php echo htmlspecialchars($lot['name']); ?></td>
                                        <td><?php echo htmlspecialchars($lot['address']); ?></td>
                                        <td><?php echo $lot['total_slots']; ?></td>
                                        <td>UGX <?php echo isset($lot['hourly_rate']) ? number_format($lot['hourly_rate'], 2) : '0.00'; ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo (isset($lot['is_active']) && $lot['is_active']) ? 'active' : 'inactive'; ?>">
                                                <?php echo (isset($lot['is_active']) && $lot['is_active']) ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($lot['created_at'])); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="admin_parking_lots.php?action=edit&id=<?php echo $lot['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                                <a href="admin_parking_lots.php?action=delete&id=<?php echo $lot['id']; ?>" class="btn btn-danger btn-sm" 
                                                   onclick="return confirm('Are you sure you want to delete this parking lot?')">Delete</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; color: #666; padding: 2rem;">
                                        No parking lots found. <a href="admin_parking_lots.php?action=add">Add the first one</a>.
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
                    if (!confirm('Are you sure you want to delete this item?')) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>