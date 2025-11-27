<?php
session_start();
include '../config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

$revenue_stmt = $pdo->prepare("
    SELECT 
        DATE(created_at) as date,
        COUNT(*) as reservation_count,
        SUM(total_price) as daily_revenue
    FROM reservations 
    WHERE created_at BETWEEN ? AND ? + INTERVAL 1 DAY
    GROUP BY DATE(created_at)
    ORDER BY date
");
$revenue_stmt->execute([$start_date, $end_date]);
$revenue_data = $revenue_stmt->fetchAll();

$lot_stats_stmt = $pdo->prepare("
    SELECT 
        pl.name as parking_lot,
        COUNT(r.id) as reservation_count,
        COALESCE(SUM(r.total_price), 0) as total_revenue
    FROM parking_lots pl
    LEFT JOIN parking_slots ps ON pl.id = ps.parking_lot_id
    LEFT JOIN reservations r ON ps.id = r.parking_slot_id AND r.created_at BETWEEN ? AND ? + INTERVAL 1 DAY
    GROUP BY pl.id, pl.name
    ORDER BY total_revenue DESC
");
$lot_stats_stmt->execute([$start_date, $end_date]);
$lot_stats = $lot_stats_stmt->fetchAll();

$overall_stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_reservations,
        COALESCE(SUM(total_price), 0) as total_revenue,
        AVG(total_price) as avg_revenue_per_booking,
        COUNT(DISTINCT user_id) as unique_drivers
    FROM reservations 
    WHERE created_at BETWEEN ? AND ? + INTERVAL 1 DAY
");
$overall_stmt->execute([$start_date, $end_date]);
$overall_stats = $overall_stmt->fetch();

$status_stmt = $pdo->prepare("
    SELECT 
        status,
        COUNT(*) as count
    FROM reservations 
    WHERE created_at BETWEEN ? AND ? + INTERVAL 1 DAY
    GROUP BY status
");
$status_stmt->execute([$start_date, $end_date]);
$status_distribution = $status_stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - Parke</title>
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
            justify-content: between;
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
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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
        
        .stat-card.avg {
            border-top-color: var(--warning);
        }
        
        .stat-card.drivers {
            border-top-color: var(--info);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .stat-card.revenue .stat-number {
            color: var(--secondary);
        }
        
        .stat-card.avg .stat-number {
            color: var(--warning);
        }
        
        .stat-card.drivers .stat-number {
            color: var(--info);
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .filter-form {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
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
            padding: 0.75rem;
            border: 2px solid #e1e5e9;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }
        
        .chart-container {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
            height: 400px;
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
        
        .status-completed {
            background: #e3f2fd;
            color: var(--secondary);
        }
        
        .status-cancelled {
            background: #ffebee;
            color: var(--danger);
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .export-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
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
            <li><a href="admin_operators.php">🏢 Operators</a></li>
            <li><a href="admin_reservations.php">📋 Reservations</a></li>
            <li><a href="admin_reports.php" class="active">📈 Reports</a></li>
            <li><a href="admin_settings.php">⚙️ Settings</a></li>
        </ul>
    </nav>
    
    <div class="container">
        <div class="page-header">
            <h1>📈 Reports & Analytics</h1>
        </div>
        
        <div class="filter-form">
            <h3>Filter Reports</h3>
            <form method="GET" action="">
                <div class="form-row">
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" id="start_date" name="start_date" class="form-control" 
                               value="<?php echo $start_date; ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="end_date">End Date</label>
                        <input type="date" id="end_date" name="end_date" class="form-control" 
                               value="<?php echo $end_date; ?>" required>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Apply Filter</button>
                    </div>
                </div>
            </form>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $overall_stats['total_reservations']; ?></div>
                <div class="stat-label">Total Reservations</div>
            </div>
            <div class="stat-card revenue">
                <div class="stat-number">UGX <?php echo number_format($overall_stats['total_revenue'], 2); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
            <div class="stat-card avg">
                <div class="stat-number">UGX <?php echo number_format($overall_stats['avg_revenue_per_booking'], 2); ?></div>
                <div class="stat-label">Average per Booking</div>
            </div>
            <div class="stat-card drivers">
                <div class="stat-number"><?php echo $overall_stats['unique_drivers']; ?></div>
                <div class="stat-label">Unique Drivers</div>
            </div>
        </div>
        
        <div class="card">
            <h2>Revenue Trend</h2>
            <div class="chart-container">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>
        
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
            <div class="card">
                <h2>Parking Lot Performance</h2>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Parking Lot</th>
                                <th>Reservations</th>
                                <th>Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lot_stats as $lot): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($lot['parking_lot']); ?></td>
                                    <td><?php echo $lot['reservation_count']; ?></td>
                                    <td>UGX <?php echo number_format($lot['total_revenue'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="card">
                <h2>Reservation Status</h2>
                <div class="chart-container">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2>Daily Revenue Report</h2>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Reservations</th>
                            <th>Daily Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revenue_data as $day): ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($day['date'])); ?></td>
                                <td><?php echo $day['reservation_count']; ?></td>
                                <td>UGX <?php echo number_format($day['daily_revenue'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: [<?php echo implode(',', array_map(function($day) { return "'" . date('M j', strtotime($day['date'])) . "'"; }, $revenue_data)); ?>],
                datasets: [{
                    label: 'Daily Revenue (UGX)',
                    data: [<?php echo implode(',', array_column($revenue_data, 'daily_revenue')); ?>],
                    borderColor: '#4CAF50',
                    backgroundColor: 'rgba(76, 175, 80, 0.1)',
                    borderWidth: 2,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'UGX ' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
        
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: [<?php echo implode(',', array_map(function($status) { return "'" . ucfirst($status['status']) . "'"; }, $status_distribution)); ?>],
                datasets: [{
                    data: [<?php echo implode(',', array_column($status_distribution, 'count')); ?>],
                    backgroundColor: [
                        '#ff9800', 
                        '#4CAF50', 
                        '#2196F3',
                        '#f44336'  
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
        
        
        function exportToCSV() {
            alert('CSV export functionality would be implemented here');
        }
        
        function exportToPDF() {
            alert('PDF export functionality would be implemented here');
        }
    </script>
</body>
</html>