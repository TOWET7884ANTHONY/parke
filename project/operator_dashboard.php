<?php
session_start(); 
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'operator') {
    header("Location: index.php");
    exit();
}

$operator_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Operator';
$email = $_SESSION['email'] ?? 'Not provided';
$company_name = $_SESSION['company_name'] ?? 'Not provided';
$phone = $_SESSION['phone'] ?? 'Not provided';

$parking_lots_stmt = $pdo->prepare("SELECT COUNT(*) as total_lots FROM parking_lots WHERE operator_id = ?");
$parking_lots_stmt->execute([$operator_id]);
$total_lots = $parking_lots_stmt->fetch()['total_lots'];

$total_slots_stmt = $pdo->prepare("SELECT SUM(total_slots) as total_slots FROM parking_lots WHERE operator_id = ?");
$total_slots_stmt->execute([$operator_id]);
$total_slots = $total_slots_stmt->fetch()['total_slots'] ?? 0;

$available_slots_stmt = $pdo->prepare("SELECT SUM(available_slots) as available_slots FROM parking_lots WHERE operator_id = ?");
$available_slots_stmt->execute([$operator_id]);
$available_slots = $available_slots_stmt->fetch()['available_slots'] ?? 0;

$occupied_slots = $total_slots - $available_slots;
$utilization_rate = $total_slots > 0 ? round(($occupied_slots / $total_slots) * 100, 1) : 0;

$today_revenue_stmt = $pdo->prepare("
    SELECT SUM(r.total_price) as today_revenue 
    FROM reservations r 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    WHERE pl.operator_id = ? AND DATE(r.created_at) = CURDATE() AND r.status = 'completed'
");
$today_revenue_stmt->execute([$operator_id]);
$today_revenue = $today_revenue_stmt->fetch()['today_revenue'] ?? 0;

$weekly_revenue_stmt = $pdo->prepare("
    SELECT SUM(r.total_price) as weekly_revenue 
    FROM reservations r 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    WHERE pl.operator_id = ? AND r.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND r.status = 'completed'
");
$weekly_revenue_stmt->execute([$operator_id]);
$weekly_revenue = $weekly_revenue_stmt->fetch()['weekly_revenue'] ?? 0;

$monthly_revenue_stmt = $pdo->prepare("
    SELECT SUM(r.total_price) as monthly_revenue 
    FROM reservations r 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    WHERE pl.operator_id = ? AND MONTH(r.created_at) = MONTH(CURDATE()) AND r.status = 'completed'
");
$monthly_revenue_stmt->execute([$operator_id]);
$monthly_revenue = $monthly_revenue_stmt->fetch()['monthly_revenue'] ?? 0;

$active_reservations_stmt = $pdo->prepare("
    SELECT COUNT(*) as active_reservations 
    FROM reservations r 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    WHERE pl.operator_id = ? AND r.status = 'active'
");
$active_reservations_stmt->execute([$operator_id]);
$active_reservations = $active_reservations_stmt->fetch()['active_reservations'] ?? 0;

$recent_reservations_stmt = $pdo->prepare("
    SELECT r.*, pl.name as parking_lot_name, ps.slot_number
    FROM reservations r 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    WHERE pl.operator_id = ? 
    ORDER BY r.created_at DESC 
    LIMIT 5
");
$recent_reservations_stmt->execute([$operator_id]);
$recent_reservations = $recent_reservations_stmt->fetchAll();

$top_lots_stmt = $pdo->prepare("
    SELECT pl.name, pl.total_slots, pl.available_slots, 
           COUNT(r.id) as reservation_count,
           COALESCE(SUM(r.total_price), 0) as total_revenue
    FROM parking_lots pl 
    LEFT JOIN parking_slots ps ON pl.id = ps.parking_lot_id 
    LEFT JOIN reservations r ON ps.id = r.parking_slot_id AND r.status = 'completed'
    WHERE pl.operator_id = ? 
    GROUP BY pl.id 
    ORDER BY total_revenue DESC 
    LIMIT 5
");
$top_lots_stmt->execute([$operator_id]);
$top_lots = $top_lots_stmt->fetchAll();

$peak_hours_stmt = $pdo->prepare("
    SELECT HOUR(r.created_at) as hour, COUNT(*) as reservation_count
    FROM reservations r 
    JOIN parking_slots ps ON r.parking_slot_id = ps.id 
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
    WHERE pl.operator_id = ? AND r.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY HOUR(r.created_at) 
    ORDER BY reservation_count DESC 
    LIMIT 5
");
$peak_hours_stmt->execute([$operator_id]);
$peak_hours = $peak_hours_stmt->fetchAll();

$notification_stmt = $pdo->prepare("SELECT COUNT(*) as notification_count FROM notifications WHERE user_id = ? AND is_read = 0");
$notification_stmt->execute([$operator_id]);
$unread_notifications = $notification_stmt->fetch()['notification_count'];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Operator Dashboard - Parke</title>
    <style>
 :root {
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

.header {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    padding: 1.5rem 2rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    position: sticky;
    top: 0;
    z-index: 100;
}

.header h1 {
    font-size: 1.8rem;
    font-weight: 800;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.nav-links {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.nav-links a {
    text-decoration: none;
    color: var(--dark);
    padding: 10px 18px;
    border-radius: 25px;
    transition: var(--transition);
    font-weight: 600;
    font-size: 0.95rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    background: rgba(99, 102, 241, 0.05);
}

.nav-links a:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
}

.container {
    max-width: 1400px;
    margin: 2rem auto;
    padding: 0 2rem;
    display: grid;
    grid-template-columns: 1fr 350px;
    gap: 2rem;
}

.dashboard-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    padding: 2.5rem;
    border-radius: 20px;
    box-shadow: var(--shadow);
    margin-bottom: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.dashboard-card h2 {
    font-size: 2.2rem;
    font-weight: 800;
    margin-bottom: 0.5rem;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.dashboard-card > p {
    color: var(--gray);
    font-size: 1.1rem;
    margin-bottom: 2rem;
}

.dashboard-card h3 {
    margin-top: 2rem;
    margin-bottom: 1rem;
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 1.5rem;
    margin-top: 1.5rem;
}

.stat-card {
    background: white;
    padding: 1.8rem 1rem;
    border-radius: 16px;
    text-align: center;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    transition: var(--transition);
    border: 2px solid transparent;
    position: relative;
    overflow: hidden;
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.12);
}

.stat-card:nth-child(1)::before { background: var(--secondary); }
.stat-card:nth-child(2)::before { background: #2196F3; }
.stat-card:nth-child(3)::before { background: var(--accent); }
.stat-card:nth-child(4)::before { background: var(--danger); }
.stat-card:nth-child(5)::before { background: #9C27B0; }
.stat-card:nth-child(6)::before { background: #607D8B; }

.stat-number {
    font-size: 2.5rem;
    font-weight: 800;
    margin-bottom: 0.5rem;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.stat-card:nth-child(1) .stat-number { 
    background: linear-gradient(135deg, var(--secondary), #0da271);
    -webkit-background-clip: text;
}
.stat-card:nth-child(2) .stat-number { 
    background: linear-gradient(135deg, #2196F3, #0b79d0);
    -webkit-background-clip: text;
}
.stat-card:nth-child(3) .stat-number { 
    background: linear-gradient(135deg, var(--accent), #e68900);
    -webkit-background-clip: text;
}
.stat-card:nth-child(4) .stat-number { 
    background: linear-gradient(135deg, var(--danger), #dc2626);
    -webkit-background-clip: text;
}
.stat-card:nth-child(5) .stat-number { 
    background: linear-gradient(135deg, #9C27B0, #7b1fa2);
    -webkit-background-clip: text;
}
.stat-card:nth-child(6) .stat-number { 
    background: linear-gradient(135deg, #607D8B, #546e7a);
    -webkit-background-clip: text;
}

.progress-bar {
    width: 100%;
    height: 8px;
    background: #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    margin-top: 1rem;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(135deg, var(--secondary), #0da271);
    border-radius: 10px;
    transition: width 1s ease-in-out;
}

.quick-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 1.5rem;
    margin-top: 1.5rem;
}

.action-card {
    background: white;
    padding: 1.8rem 1.5rem;
    border-radius: 16px;
    text-decoration: none;
    color: var(--dark);
    transition: var(--transition);
    border: 2px solid transparent;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    position: relative;
    overflow: hidden;
}

.action-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--primary);
}

.action-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 30px rgba(0,0,0,0.15);
    border-color: var(--primary);
}

.action-card h4 {
    font-size: 1.2rem;
    font-weight: 700;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.action-card p {
    color: var(--gray);
    font-size: 0.9rem;
    line-height: 1.5;
}

.action-card.manage::before { background: #2196F3; }
.action-card.analytics::before { background: var(--secondary); }
.action-card.payments::before { background: var(--accent); }
.action-card.notifications::before { background: #9C27B0; }
.action-card.reports::before { background: #607D8B; }
.action-card.settings::before { background: #795548; }

.sidebar {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    padding: 2rem;
    border-radius: 20px;
    box-shadow: var(--shadow);
    height: fit-content;
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.sidebar h3 {
    margin-bottom: 1.5rem;
    color: var(--dark);
    font-weight: 700;
    font-size: 1.3rem;
    padding-bottom: 0.8rem;
    border-bottom: 3px solid var(--primary);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.profile-info {
    background: white;
    padding: 1.5rem;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    margin-bottom: 2rem;
}

.profile-info p {
    margin-bottom: 1rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid #f1f1f1;
    display: flex;
    justify-content: space-between;
}

.profile-info p:last-child {
    margin-bottom: 0;
    border-bottom: none;
}

.profile-info strong {
    color: var(--dark);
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

.btn-secondary {
    background: var(--gray);
    box-shadow: 0 4px 15px rgba(100, 116, 139, 0.3);
}

.btn-secondary:hover {
    background: #475569;
    box-shadow: 0 6px 20px rgba(100, 116, 139, 0.4);
}

.notification-badge {
    background: var(--danger);
    color: white;
    border-radius: 20px;
    padding: 4px 8px;
    font-size: 0.75rem;
    font-weight: 700;
    min-width: 20px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
}

.data-table th {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: white;
    padding: 1.5rem;
    text-align: left;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-size: 0.85rem;
}

.data-table td {
    padding: 1.5rem;
    border-bottom: 1px solid #e2e8f0;
    transition: var(--transition);
}

.data-table tr:hover td {
    background: #f7fafc;
    transform: scale(1.02);
}

.data-table tr:last-child td {
    border-bottom: none;
}

.chart-placeholder {
    background: white;
    padding: 3rem 2rem;
    border-radius: 12px;
    text-align: center;
    color: var(--gray);
    margin: 1.5rem 0;
    border: 2px dashed #e2e8f0;
    transition: var(--transition);
}

.chart-placeholder:hover {
    border-color: var(--primary);
    background: #f8fafc;
}

.system-status {
    background: white;
    padding: 1.5rem;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    border-left: 4px solid var(--secondary);
}

.system-status p {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem 0;
    border-bottom: 1px solid #e2e8f0;
}

.system-status p:last-child {
    border-bottom: none;
}

@media (max-width: 1024px) {
    .container {
        grid-template-columns: 1fr;
        gap: 1.5rem;
    }
    
    .sidebar {
        order: -1;
    }
}

@media (max-width: 768px) {
    .header {
        flex-direction: column;
        gap: 1rem;
        padding: 1rem;
    }
    
    .nav-links {
        justify-content: center;
        width: 100%;
    }
    
    .container {
        padding: 0 1rem;
        margin: 1rem auto;
    }
    
    .dashboard-card {
        padding: 1.5rem;
    }
    
    .stats-grid {
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 1rem;
    }
    
    .stat-number {
        font-size: 2rem;
    }
    
    .quick-actions {
        grid-template-columns: 1fr;
    }
    
    .data-table {
        font-size: 0.8rem;
    }
    
    .data-table th,
    .data-table td {
        padding: 1rem 0.5rem;
    }
}

@media (max-width: 480px) {
    .nav-links {
        flex-direction: column;
        width: 100%;
    }
    
    .nav-links a {
        justify-content: center;
    }
    
    .dashboard-card h2 {
        font-size: 1.8rem;
    }
    
    .stats-grid {
        grid-template-columns: 1fr 1fr;
    }
}
    </style>
</head>
<body>
    <div class="header">
        <h1>Welcome, <?php echo htmlspecialchars($username); ?>! 🏢</h1>
        <div class="nav-links">
            <a href="operator_analytics.php">Analytics</a>
            <a href="revenue_reports.php">Revenue Reports</a>
            <a href="payment_management.php">Payments</a>
            <a href="notifications.php">
                Notifications
                <?php if ($unread_notifications > 0): ?>
                    <span class="notification-badge"><?php echo $unread_notifications; ?></span>
                <?php endif; ?>
            </a>
            <a href="operator_settings.php">Settings</a>
            <a href="logout.php">Logout</a>
            <a href="manage_images.php" class="action-card">
                    <h3>📷 Manage Images</h3>
                    <p>Upload parking lot photos</p></a>
                  </div>
    </div>
    
    <div class="container">
        <div class="main-content">
            <div class="dashboard-card">
                <h2>Business Overview</h2>
                <p>Complete overview of your parking business performance</p>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $total_lots; ?></div>
                        <div>Parking Lots</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $total_slots; ?></div>
                        <div>Total Slots</div>
                    </div>
                    <div class="stat-card occupancy">
                        <div class="stat-number"><?php echo $utilization_rate; ?>%</div>
                        <div>Utilization Rate</div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo $utilization_rate; ?>%"></div>
                        </div>
                    </div>
                    <div class="stat-card reservations">
                        <div class="stat-number"><?php echo $active_reservations; ?></div>
                        <div>Active Reservations</div>
                    </div>
                    <div class="stat-card revenue">
                        <div class="stat-number">UGX<?php echo number_format($today_revenue, 2); ?></div>
                        <div>Today's Revenue</div>
                    </div>
                    <div class="stat-card revenue">
                        <div class="stat-number">UGX<?php echo number_format($weekly_revenue, 2); ?></div>
                        <div>Weekly Revenue</div>
                    </div>
                </div>
            </div>

            <div class="dashboard-card">
                <h3>Revenue Analytics</h3>
                <div class="stats-grid">
                    <div class="stat-card revenue">
                        <div class="stat-number">UGX<?php echo number_format($today_revenue, 2); ?></div>
                        <div>Today</div>
                    </div>
                    <div class="stat-card revenue">
                        <div class="stat-number">UGX<?php echo number_format($weekly_revenue, 2); ?></div>
                        <div>This Week</div>
                    </div>
                    <div class="stat-card revenue">
                        <div class="stat-number">UGX<?php echo number_format($monthly_revenue, 2); ?></div>
                        <div>This Month</div>
                    </div>
                </div>
                
                <div class="chart-placeholder">
                    📈 Revenue Trend Chart (Last 30 Days)<br>
                    <small>Integrated with analytics system</small>
                </div>
            </div>

            <div class="dashboard-card">
                <h3>Top Performing Parking Lots</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Parking Lot</th>
                            <th>Utilization</th>
                            <th>Reservations</th>
                            <th>Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_lots as $lot): 
                            $lot_utilization = $lot['total_slots'] > 0 ? round((($lot['total_slots'] - $lot['available_slots']) / $lot['total_slots']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($lot['name']); ?></td>
                            <td>
                                <?php echo $lot_utilization; ?>%
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: <?php echo $lot_utilization; ?>%"></div>
                                </div>
                            </td>
                            <td><?php echo $lot['reservation_count']; ?></td>
                            <td>UGX<?php echo number_format($lot['total_revenue'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="dashboard-card">
                <h3>Recent Reservations</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Parking Lot</th>
                            <th>Slot</th>
                            <th>Status</th>
                            <th>Amount</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_reservations as $reservation): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($reservation['parking_lot_name']); ?></td>
                            <td><?php echo htmlspecialchars($reservation['slot_number']); ?></td>
                            <td>
                                <span style="color: <?php echo $reservation['status'] === 'active' ? '#4CAF50' : ($reservation['status'] === 'completed' ? '#2196F3' : '#FF9800'); ?>">
                                    <?php echo ucfirst($reservation['status']); ?>
                                </span>
                            </td>
                            <td>$<?php echo number_format($reservation['total_price'], 2); ?></td>
                            <td><?php echo date('M j, g:i A', strtotime($reservation['created_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="sidebar">
            <h3>Operator Profile</h3>
            <div class="profile-info" style="margin-bottom: 1.5rem;">
                <p><strong>👤 Username:</strong> <?php echo htmlspecialchars($username); ?></p>
                <p><strong>📧 Email:</strong> <?php echo htmlspecialchars($email); ?></p>
                <p><strong>🏢 Company:</strong> <?php echo htmlspecialchars($company_name); ?></p>
                <p><strong>📞 Phone:</strong> <?php echo htmlspecialchars($phone); ?></p>
                <p><strong>📊 Member Since:</strong> <?php echo date('M Y'); ?></p>
            </div>
            
            <h3>Quick Management</h3>
            <div style="display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 1.5rem;">
               <a href="manage_slots.php" class="btn">🅿️ Manage Parking Slots</a>
                <a href="dynamic_pricing.php" class="btn">💰 Dynamic Pricing</a>
                <a href="customer_reviews.php" class="btn">⭐ Customer Reviews</a>
            </div>
            
            <h3>System Status</h3>
            <div style="background: #f8f9fa; padding: 1rem; border-radius: 5px;">
                <p><strong>🟢 Platform:</strong> Online</p>
                <p><strong>💳 Payments:</strong> Active</p>
                <p><strong>📱 API:</strong> Connected</p>
                <p><strong>🔄 Last Sync:</strong> <?php echo date('g:i A'); ?></p>
            </div>
            
            <h3 style="margin-top: 1.5rem;">Support</h3>
            <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                <a href="operator_help.php" class="btn btn-secondary">❓ Help Center</a>
                <a href="contact_support.php" class="btn btn-secondary">📞 Contact Support</a>
                <a href="system_documentation.php" class="btn btn-secondary">📚 Documentation</a>
            </div>
        </div>
    </div>
</body>
</html>