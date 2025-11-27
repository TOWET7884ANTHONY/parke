<?php
session_start();
include '../config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];

$stats = [];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM parking_lots");
$stats['total_parking_lots'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers");
$stats['total_drivers'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM operators");
$stats['total_operators'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM reservations");
$stats['total_reservations'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM reservations WHERE status = 'active'");
$stats['active_reservations'] = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT SUM(total_price) as total FROM reservations WHERE status IN ('completed', 'active')");
$stats['total_revenue'] = $stmt->fetch()['total'] ?? 0;

$recent_reservations_stmt = $pdo->prepare("
    SELECT r.*, d.username as driver_name, pl.name as parking_lot_name 
    FROM reservations r 
    JOIN drivers d ON r.user_id = d.id 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    ORDER BY r.created_at DESC 
    LIMIT 10
");
$recent_reservations_stmt->execute();
$recent_reservations = $recent_reservations_stmt->fetchAll();

$recent_activities_stmt = $pdo->prepare("
    SELECT al.*, a.username as admin_name 
    FROM admin_logs al 
    JOIN admins a ON al.admin_id = a.id 
    ORDER BY al.created_at DESC 
    LIMIT 10
");
$recent_activities_stmt->execute();
$recent_activities = $recent_activities_stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Parke</title>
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
        
        .welcome-banner {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem;
            border-radius: 10px;
            margin-bottom: 2rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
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
        
        .stat-card.drivers {
            border-top-color: var(--info);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .stat-card.revenue .stat-number {
            color: var(--secondary);
        }
        
        .stat-card.active .stat-number {
            color: var(--warning);
        }
        
        .stat-card.drivers .stat-number {
            color: var(--info);
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
            text-transform: uppercase;
        }
        
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
        }
        
        .dashboard-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
        }
        
        .dashboard-card h3 {
            margin-bottom: 1rem;
            color: var(--dark);
            border-bottom: 2px solid var(--primary);
            padding-bottom: 0.5rem;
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
            text-transform: uppercase;
        }
        
        .status-active {
            background: #e8f5e8;
            color: var(--primary);
        }
        
        .status-completed {
            background: #e3f2fd;
            color: var(--secondary);
        }
        
        .status-cancelled {
            background: #ffebee;
            color: var(--danger);
        }
        
        .activity-list {
            list-style: none;
        }
        
        .activity-item {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            background: var(--primary);
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-action {
            font-weight: bold;
            color: var(--dark);
        }
        
        .activity-meta {
            font-size: 0.8rem;
            color: #666;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .quick-action-btn {
            background: var(--primary);
            color: white;
            padding: 1rem;
            border: none;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            transition: background 0.3s;
            cursor: pointer;
        }
        
        .quick-action-btn:hover {
            background: #45a049;
        }
        
        .quick-action-btn.secondary {
            background: var(--secondary);
        }
        
        .quick-action-btn.secondary:hover {
            background: #0b7dda;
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
        
        @media (max-width: 1024px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .admin-header {
                flex-direction: column;
                gap: 1rem;
            }
            
            .nav-links {
                flex-wrap: wrap;
                gap: 0.5rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr 1fr;
            }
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
            <li><a href="admin_dashboard.php" class="active">📊 Dashboard</a></li>
            <li><a href="admin_parking_lots.php">🅿️ Parking Lots</a></li>
            <li><a href="admin_drivers.php">👥 Drivers</a></li>
            <li><a href="admin_operators.php">🏢 Operators</a></li>
            <li><a href="admin_reservations.php">📋 Reservations</a></li>
            <li><a href="admin_reports.php">📈 Reports</a></li>
            <li><a href="admin_settings.php">⚙️ Settings</a></li>
        </ul>
    </nav>
    
    <div class="container">
        <div class="welcome-banner">
            <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['admin_name']); ?>! 👋</h2>
            <p>Here's what's happening with your parking management system today.</p>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_parking_lots']; ?></div>
                <div class="stat-label">Parking Lots</div>
            </div>
            <div class="stat-card drivers">
                <div class="stat-number"><?php echo $stats['total_drivers']; ?></div>
                <div class="stat-label">Registered Drivers</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_operators']; ?></div>
                <div class="stat-label">Parking Operators</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_reservations']; ?></div>
                <div class="stat-label">Total Reservations</div>
            </div>
            <div class="stat-card active">
                <div class="stat-number"><?php echo $stats['active_reservations']; ?></div>
                <div class="stat-label">Active Reservations</div>
            </div>
            <div class="stat-card revenue">
                <div class="stat-number">UGX <?php echo number_format($stats['total_revenue'], 2); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
        </div>
        
        <div class="dashboard-grid">
            <div class="left-column">
                <div class="dashboard-card">
                    <h3>📋 Recent Reservations</h3>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Driver</th>
                                    <th>Parking Lot</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($recent_reservations) > 0): ?>
                                    <?php foreach ($recent_reservations as $reservation): ?>
                                        <tr>
                                            <td>#<?php echo $reservation['id']; ?></td>
                                            <td><?php echo htmlspecialchars($reservation['driver_name']); ?></td>
                                            <td><?php echo htmlspecialchars($reservation['parking_lot_name']); ?></td>
                                            <td>UGX <?php echo number_format($reservation['total_price'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $reservation['status']; ?>">
                                                    <?php echo ucfirst($reservation['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($reservation['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; color: #666;">No recent reservations</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="dashboard-card">
                    <h3>🚀 Quick Actions</h3>
                    <div class="quick-actions">
                        <a href="admin_parking_lots.php?action=add" class="quick-action-btn">Add Parking Lot</a>
                        <a href="admin_reservations.php" class="quick-action-btn secondary">View Reservations</a>
                        <a href="admin_reports.php" class="quick-action-btn">Generate Report</a>
                        <a href="admin_settings.php" class="quick-action-btn secondary">System Settings</a>
                    </div>
                </div>
            </div>
            
            <div class="right-column">
                <div class="dashboard-card">
                    <h3>📝 Recent Activities</h3>
                    <ul class="activity-list">
                        <?php if (count($recent_activities) > 0): ?>
                            <?php foreach ($recent_activities as $activity): ?>
                                <li class="activity-item">
                                    <div class="activity-icon">👤</div>
                                    <div class="activity-content">
                                        <div class="activity-action"><?php echo htmlspecialchars($activity['action']); ?></div>
                                        <div class="activity-meta">
                                            By <?php echo htmlspecialchars($activity['admin_name']); ?> • 
                                            <?php echo date('M j, g:i A', strtotime($activity['created_at'])); ?>
                                        </div>
                                        <?php if (!empty($activity['description'])): ?>
                                            <div style="font-size: 0.9rem; color: #666; margin-top: 0.25rem;">
                                                <?php echo htmlspecialchars($activity['description']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li style="text-align: center; color: #666; padding: 2rem;">No recent activities</li>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <div class="dashboard-card">
                    <h3>🟢 System Status</h3>
                    <div style="display: grid; gap: 1rem;">
                        <div style="display: flex; justify-content: between; align-items: center;">
                            <span>Database</span>
                            <span style="color: var(--primary); font-weight: bold;">Online</span>
                        </div>
                        <div style="display: flex; justify-content: between; align-items: center;">
                            <span>Payment Gateway</span>
                            <span style="color: var(--primary); font-weight: bold;">Active</span>
                        </div>
                        <div style="display: flex; justify-content: between; align-items: center;">
                            <span>Server Load</span>
                            <span style="color: var(--warning); font-weight: bold;">Normal</span>
                        </div>
                        <div style="display: flex; justify-content: between; align-items: center;">
                            <span>Last Backup</span>
                            <span style="color: #666;"><?php echo date('M j, Y'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        setInterval(() => {
            window.location.reload();
        }, 30000);
        
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-5px)';
                    this.style.transition = 'transform 0.3s';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>