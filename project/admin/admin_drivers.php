<?php
session_start();
include '../config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';

if ($action === 'toggle_status' && !empty($id)) {
    $stmt = $pdo->prepare("UPDATE drivers SET is_active = NOT is_active WHERE id = ?");
    $stmt->execute([$id]);
    
    $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'driver_status', ?, ?, ?)");
    $log_stmt->execute([$_SESSION['admin_id'], "Driver ID {$id} status toggled", $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
    
    header("Location: admin_drivers.php?success=" . urlencode("Driver status updated successfully!"));
    exit();
}

$stmt = $pdo->query("
    SELECT d.*, 
           COUNT(r.id) as total_reservations,
           COALESCE(SUM(r.total_price), 0) as total_spent
    FROM drivers d 
    LEFT JOIN reservations r ON d.id = r.user_id 
    GROUP BY d.id 
    ORDER BY d.created_at DESC
");
$drivers = $stmt->fetchAll();

$total_drivers = count($drivers);
$active_drivers = count(array_filter($drivers, function($driver) { 
    return isset($driver['is_active']) && $driver['is_active']; 
}));
$total_revenue = array_sum(array_column($drivers, 'total_spent'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Drivers Management - Parke</title>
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
        
        .btn-warning {
            background: var(--warning);
            color: white;
        }
        
        .btn-warning:hover {
            background: #e68900;
        }
        
        .card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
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
        
        .stat-card.revenue {
            border-top-color: var(--secondary);
        }
        
        .stat-card.active {
            border-top-color: var(--warning);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .stat-card.revenue .stat-number {
            color: var(--secondary);
        }
        
        .stat-card.active .stat-number {
            color: var(--warning);
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .driver-avatar {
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
            <li><a href="admin_drivers.php" class="active">👥 Drivers</a></li>
            <li><a href="admin_operators.php">🏢 Operators</a></li>
            <li><a href="admin_reservations.php">📋 Reservations</a></li>
            <li><a href="admin_reports.php">📈 Reports</a></li>
            <li><a href="admin_settings.php">⚙️ Settings</a></li>
        </ul>
    </nav>
    
    <div class="container">
        <div class="page-header">
            <h1>👥 Drivers Management</h1>
        </div>
        
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
        <?php endif; ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $total_drivers; ?></div>
                <div class="stat-label">Total Drivers</div>
            </div>
            <div class="stat-card active">
                <div class="stat-number"><?php echo $active_drivers; ?></div>
                <div class="stat-label">Active Drivers</div>
            </div>
            <div class="stat-card revenue">
                <div class="stat-number">UGX <?php echo number_format($total_revenue, 2); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
        </div>
        
        <div class="card">
            <h2>All Drivers</h2>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Driver</th>
                            <th>Contact</th>
                            <th>Reservations</th>
                            <th>Total Spent</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($drivers) > 0): ?>
                            <?php foreach ($drivers as $driver): ?>
                                <tr>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 1rem;">
                                            <div class="driver-avatar">
                                                <?php echo strtoupper(substr($driver['username'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($driver['username']); ?></strong>
                                                <div style="font-size: 0.8rem; color: #666;"><?php echo htmlspecialchars($driver['full_name'] ?? 'N/A'); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-size: 0.9rem;">
                                            <div><?php echo htmlspecialchars($driver['email']); ?></div>
                                            <div style="color: #666;"><?php echo htmlspecialchars($driver['phone'] ?? 'N/A'); ?></div>
                                        </div>
                                    </td>
                                    <td><?php echo $driver['total_reservations']; ?></td>
                                    <td>UGX <?php echo number_format($driver['total_spent'], 2); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo (isset($driver['is_active']) && $driver['is_active']) ? 'active' : 'inactive'; ?>">
                                            <?php echo (isset($driver['is_active']) && $driver['is_active']) ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($driver['created_at'])); ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="admin_drivers.php?action=toggle_status&id=<?php echo $driver['id']; ?>" 
                                               class="btn btn-<?php echo (isset($driver['is_active']) && $driver['is_active']) ? 'warning' : 'primary'; ?> btn-sm">
                                                <?php echo (isset($driver['is_active']) && $driver['is_active']) ? 'Deactivate' : 'Activate'; ?>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; color: #666; padding: 2rem;">
                                    No drivers found.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const toggleButtons = document.querySelectorAll('.btn-warning, .btn-primary');
            toggleButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    const action = this.textContent.toLowerCase();
                    if (!confirm(`Are you sure you want to ${action} this driver?`)) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>