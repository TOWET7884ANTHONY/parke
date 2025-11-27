<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'operator') {
    header("Location: index.php");
    exit();
}

$operator_id = $_SESSION['user_id'];

$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

$performance_stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT pl.id) as total_lots,
        SUM(pl.total_slots) as total_slots,
        SUM(pl.available_slots) as available_slots,
        COUNT(DISTINCT ps.id) as managed_slots,
        (SELECT COUNT(*) FROM reservations r 
         JOIN parking_slots ps ON r.parking_slot_id = ps.id 
         JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
         WHERE pl.operator_id = ? AND r.created_at BETWEEN ? AND ?) as total_reservations,
        (SELECT SUM(total_price) FROM reservations r 
         JOIN parking_slots ps ON r.parking_slot_id = ps.id 
         JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
         WHERE pl.operator_id = ? AND r.status = 'completed' AND r.created_at BETWEEN ? AND ?) as total_revenue,
        (SELECT AVG(total_price) FROM reservations r 
         JOIN parking_slots ps ON r.parking_slot_id = ps.id 
         JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
         WHERE pl.operator_id = ? AND r.status = 'completed' AND r.created_at BETWEEN ? AND ?) as avg_booking_value
    FROM parking_lots pl
    LEFT JOIN parking_slots ps ON pl.id = ps.parking_lot_id
    WHERE pl.operator_id = ?
");
$performance_stmt->execute([$operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59', 
                           $operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59',
                           $operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59',
                           $operator_id]);
$performance = $performance_stmt->fetch();

$utilization_rate = $performance['total_slots'] > 0 ? 
    (($performance['total_slots'] - $performance['available_slots']) / $performance['total_slots']) * 100 : 0;

$revenue_trend_stmt = $pdo->prepare("
    SELECT 
        DATE(r.created_at) as date,
        COUNT(r.id) as daily_reservations,
        SUM(r.total_price) as daily_revenue,
        AVG(r.total_price) as avg_daily_value
    FROM reservations r
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    WHERE pl.operator_id = ? 
        AND r.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        AND r.status = 'completed'
    GROUP BY DATE(r.created_at)
    ORDER BY date ASC
");
$revenue_trend_stmt->execute([$operator_id]);
$revenue_trend = $revenue_trend_stmt->fetchAll();

$peak_hours_stmt = $pdo->prepare("
    SELECT 
        HOUR(r.created_at) as hour,
        COUNT(*) as reservation_count,
        AVG(r.total_price) as avg_price
    FROM reservations r
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    WHERE pl.operator_id = ? 
        AND r.created_at BETWEEN ? AND ?
        AND r.status = 'completed'
    GROUP BY HOUR(r.created_at)
    ORDER BY reservation_count DESC
    LIMIT 8
");
$peak_hours_stmt->execute([$operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59']);
$peak_hours = $peak_hours_stmt->fetchAll();

$popular_days_stmt = $pdo->prepare("
    SELECT 
        DAYNAME(r.created_at) as day_name,
        COUNT(*) as reservation_count,
        SUM(r.total_price) as total_revenue
    FROM reservations r
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    WHERE pl.operator_id = ? 
        AND r.created_at BETWEEN ? AND ?
        AND r.status = 'completed'
    GROUP BY DAYOFWEEK(r.created_at), day_name
    ORDER BY DAYOFWEEK(r.created_at)
");
$popular_days_stmt->execute([$operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59']);
$popular_days = $popular_days_stmt->fetchAll();

$customer_insights_stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT r.user_id) as unique_customers,
        COUNT(*) as total_bookings,
        COUNT(*) / COUNT(DISTINCT r.user_id) as avg_bookings_per_customer
    FROM reservations r
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    WHERE pl.operator_id = ? 
        AND r.created_at BETWEEN ? AND ?
        AND r.status = 'completed'
");
$customer_insights_stmt->execute([$operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59']);
$customer_insights = $customer_insights_stmt->fetch();

$repeat_customers_stmt = $pdo->prepare("
    SELECT COUNT(*) as repeat_customer_count
    FROM (
        SELECT r.user_id
        FROM reservations r
        JOIN parking_slots ps ON r.parking_slot_id = ps.id
        JOIN parking_lots pl ON ps.parking_lot_id = pl.id
        WHERE pl.operator_id = ? 
            AND r.created_at BETWEEN ? AND ?
            AND r.status = 'completed'
        GROUP BY r.user_id
        HAVING COUNT(*) > 1
    ) as repeat_customers
");
$repeat_customers_stmt->execute([$operator_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59']);
$repeat_customers = $repeat_customers_stmt->fetch();

$lot_performance_stmt = $pdo->prepare("
    SELECT 
        pl.name,
        pl.total_slots,
        pl.available_slots,
        COUNT(r.id) as reservation_count,
        SUM(CASE WHEN r.status = 'completed' THEN r.total_price ELSE 0 END) as total_revenue,
        AVG(CASE WHEN r.status = 'completed' THEN r.total_price ELSE 0 END) as avg_revenue_per_booking,
        (pl.total_slots - pl.available_slots) / pl.total_slots * 100 as utilization_rate
    FROM parking_lots pl
    LEFT JOIN parking_slots ps ON pl.id = ps.parking_lot_id
    LEFT JOIN reservations r ON ps.id = r.parking_slot_id 
        AND r.created_at BETWEEN ? AND ?
    WHERE pl.operator_id = ?
    GROUP BY pl.id, pl.name, pl.total_slots, pl.available_slots
    ORDER BY total_revenue DESC
");
$lot_performance_stmt->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59', $operator_id]);
$lot_performance = $lot_performance_stmt->fetchAll();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Business Analytics - Parke</title>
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
}

.card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    padding: 2.5rem;
    border-radius: 20px;
    box-shadow: var(--shadow);
    margin-bottom: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.card h2 {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 1.5rem;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.filter-form {
    background: white;
    padding: 2rem;
    border-radius: 16px;
    margin-bottom: 1.5rem;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    border-left: 4px solid var(--primary);
}

.filter-form h3 {
    color: var(--dark);
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    align-items: end;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.form-group label {
    font-weight: 600;
    color: var(--dark);
    font-size: 0.9rem;
}

.form-group input {
    padding: 1rem 1.2rem;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 1rem;
    transition: var(--transition);
    background: white;
}

.form-group input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 1.5rem;
    margin: 1.5rem 0;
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
.stat-card:nth-child(2)::before { background: var(--accent); }
.stat-card:nth-child(3)::before { background: #2196F3; }
.stat-card:nth-child(4)::before { background: #9C27B0; }

.stat-number {
    font-size: 2.5rem;
    font-weight: 800;
    margin-bottom: 0.5rem;
}

.stat-card:nth-child(1) .stat-number { 
    background: linear-gradient(135deg, var(--secondary), #0da271);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.stat-card:nth-child(2) .stat-number { 
    background: linear-gradient(135deg, var(--accent), #e68900);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.stat-card:nth-child(3) .stat-number { 
    background: linear-gradient(135deg, #2196F3, #0b79d0);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.stat-card:nth-child(4) .stat-number { 
    background: linear-gradient(135deg, #9C27B0, #7b1fa2);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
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

.trend-chart {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 1rem;
    margin-top: 1.5rem;
}

.trend-day {
    background: white;
    padding: 1.5rem 1rem;
    border-radius: 12px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    transition: var(--transition);
    border: 2px solid transparent;
    position: relative;
    overflow: hidden;
}

.trend-day::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
}

.trend-day:hover {
    transform: translateY(-5px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    border-color: var(--primary);
}

.trend-revenue {
    font-weight: 800;
    font-size: 1.3rem;
    background: linear-gradient(135deg, var(--secondary), #0da271);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    margin-bottom: 0.25rem;
}

.trend-bookings {
    font-size: 0.8rem;
    color: var(--gray);
}

.chart-container {
    background: white;
    padding: 2rem;
    border-radius: 16px;
    margin: 1.5rem 0;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1.5rem;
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

.currency {
    font-weight: 800;
    background: linear-gradient(135deg, var(--secondary), #0da271);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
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
    
    .card {
        padding: 1.5rem;
    }
    
    .stats-grid {
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 1rem;
    }
    
    .stat-number {
        font-size: 2rem;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .trend-chart {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .data-table {
        font-size: 0.8rem;
    }
    
    .data-table th,
    .data-table td {
        padding: 1rem 0.5rem;
    }
}
    </style>
</head>
<body>
    <div class="header">
        <h1>Business Analytics</h1>
        <div class="nav-links">
            <a href="operator_dashboard.php">← Dashboard</a>
            <a href="revenue_reports.php">Revenue Reports</a>
            <a href="payment_management.php">Payments</a>
            <a href="logout.php">Logout</a>
        </div>
    </div>
    
    <div class="container">
        <div class="card">
            <div class="filter-form">
                <h3>📅 Analytics Period</h3>
                <form method="GET">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="start_date">Start Date</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo $start_date; ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="end_date">End Date</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo $end_date; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn">Update Analytics</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <h2>📊 Performance Overview</h2>
            <div class="stats-grid">
                <div class="stat-card stat-revenue">
                    <div class="stat-number">UGX <?php echo number_format($performance['total_revenue'] ?? 0, 0); ?></div>
                    <div>Total Revenue</div>
                </div>
                <div class="stat-card stat-bookings">
                    <div class="stat-number"><?php echo $performance['total_reservations'] ?? 0; ?></div>
                    <div>Total Bookings</div>
                </div>
                <div class="stat-card stat-utilization">
                    <div class="stat-number"><?php echo number_format($utilization_rate, 1); ?>%</div>
                    <div>Utilization Rate</div>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo $utilization_rate; ?>%"></div>
                    </div>
                </div>
                <div class="stat-card stat-customers">
                    <div class="stat-number">UGX <?php echo number_format($performance['avg_booking_value'] ?? 0, 0); ?></div>
                    <div>Avg. Booking Value</div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>📈 Revenue Trend (Last 7 Days)</h2>
            <div class="trend-chart">
                <?php foreach ($revenue_trend as $day): ?>
                <div class="trend-day">
                    <div style="font-size: 0.9rem; color: #666;"><?php echo date('D', strtotime($day['date'])); ?></div>
                    <div class="trend-revenue">UGX <?php echo number_format($day['daily_revenue'], 0); ?></div>
                    <div class="trend-bookings"><?php echo $day['daily_reservations']; ?> bookings</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <h2>⏰ Peak Hours</h2>
            <div class="chart-container">
                <?php if ($peak_hours): ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem;">
                        <?php foreach ($peak_hours as $hour): ?>
                        <div style="text-align: center; background: white; padding: 1rem; border-radius: 5px; border: 1px solid #e0e0e0;">
                            <div style="font-weight: bold; font-size: 1.2rem;"><?php echo sprintf('%02d:00', $hour['hour']); ?></div>
                            <div style="color: #4CAF50; font-weight: bold;"><?php echo $hour['reservation_count']; ?> bookings</div>
                            <div style="font-size: 0.8rem; color: #666;">Avg: UGX <?php echo number_format($hour['avg_price'], 0); ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: #666; padding: 2rem;">No peak hour data available for the selected period.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <h2>📅 Popular Days of Week</h2>
            <div class="chart-container">
                <?php if ($popular_days): ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <?php foreach ($popular_days as $day): ?>
                        <div style="background: white; padding: 1rem; border-radius: 5px; border: 1px solid #e0e0e0;">
                            <div style="font-weight: bold; margin-bottom: 0.5rem;"><?php echo $day['day_name']; ?></div>
                            <div style="color: #4CAF50; font-weight: bold;"><?php echo $day['reservation_count']; ?> bookings</div>
                            <div style="color: #666; font-size: 0.9rem;">UGX <?php echo number_format($day['total_revenue'], 0); ?> revenue</div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: #666; padding: 2rem;">No day-wise data available for the selected period.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <h2>🏢 Parking Lot Performance</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Parking Lot</th>
                        <th>Utilization</th>
                        <th>Bookings</th>
                        <th>Revenue</th>
                        <th>Avg. Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lot_performance as $lot): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($lot['name']); ?></strong></td>
                        <td>
                            <?php echo number_format($lot['utilization_rate'], 1); ?>%
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $lot['utilization_rate']; ?>%"></div>
                            </div>
                        </td>
                        <td><?php echo $lot['reservation_count']; ?></td>
                        <td><strong class="currency">UGX <?php echo number_format($lot['total_revenue'], 0); ?></strong></td>
                        <td class="currency">UGX <?php echo number_format($lot['avg_revenue_per_booking'] ?? 0, 0); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>