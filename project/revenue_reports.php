<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'operator') {
    header("Location: index.php");
    exit();
}

$operator_id = $_SESSION['user_id'];

$start_date = $_GET['start_date'] ?? date('Y-m-01'); 
$end_date = $_GET['end_date'] ?? date('Y-m-t'); 

$revenue_stmt = $pdo->prepare("
    SELECT 
        pl.name as parking_lot_name,
        COUNT(r.id) as total_reservations,
        SUM(CASE WHEN r.status = 'completed' THEN r.total_price ELSE 0 END) as total_revenue,
        AVG(CASE WHEN r.status = 'completed' THEN r.total_price ELSE 0 END) as avg_revenue_per_booking,
        MAX(r.total_price) as highest_booking,
        COUNT(DISTINCT r.user_id) as unique_customers
    FROM parking_lots pl
    LEFT JOIN parking_slots ps ON pl.id = ps.parking_lot_id
    LEFT JOIN reservations r ON ps.id = r.parking_slot_id 
        AND r.created_at BETWEEN ? AND ?
    WHERE pl.operator_id = ?
    GROUP BY pl.id
    ORDER BY total_revenue DESC
");
$revenue_stmt->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59', $operator_id]);
$revenue_data = $revenue_stmt->fetchAll();

$trend_stmt = $pdo->prepare("
    SELECT 
        DATE(r.created_at) as date,
        COUNT(r.id) as daily_reservations,
        SUM(r.total_price) as daily_revenue
    FROM reservations r
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    WHERE pl.operator_id = ? 
        AND r.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        AND r.status = 'completed'
    GROUP BY DATE(r.created_at)
    ORDER BY date DESC
");
$trend_stmt->execute([$operator_id]);
$revenue_trend = $trend_stmt->fetchAll();

$total_revenue = array_sum(array_column($revenue_data, 'total_revenue'));
$total_reservations = array_sum(array_column($revenue_data, 'total_reservations'));
$unique_customers = array_sum(array_column($revenue_data, 'unique_customers'));
?>
<!DOCTYPE html>
<html>
<head>
    <title>Revenue Reports - Parke</title>
    <style>
    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --secondary: #10b981;
        --accent: #f59e0b;
        --danger: #ef4444;
        --warning: #f59e0b;
        --dark: #1e293b;
        --light: #f8fafc;
        --gray: #64748b;
        --glass: rgba(255, 255, 255, 0.1);
        --shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        --transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
    }

    body {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        min-height: 100vh;
        color: var(--dark);
        padding: 2rem;
        font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
    }

    .container {
        max-width: 1400px;
        margin: 0 auto;
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        padding: 2.5rem;
        border-radius: 20px;
        box-shadow: var(--shadow);
        border: 1px solid rgba(255, 255, 255, 0.2);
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
        gap: 1rem;
    }

    h1::before {
        content: '💰';
        font-size: 2.5rem;
    }

    h2 {
        font-size: 1.8rem;
        font-weight: 700;
        margin: 2rem 0 1.5rem 0;
        color: var(--dark);
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    h2::before {
        font-size: 1.5rem;
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 2rem;
        padding: 12px 24px;
        background: var(--gray);
        color: white;
        text-decoration: none;
        border-radius: 12px;
        font-weight: 600;
        transition: var(--transition);
        box-shadow: 0 4px 15px rgba(100, 116, 139, 0.3);
    }

    .back-link:hover {
        background: #475569;
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(100, 116, 139, 0.4);
    }

    .filter-form {
        background: rgba(248, 250, 252, 0.8);
        padding: 2rem;
        border-radius: 16px;
        margin: 2rem 0;
        border: 1px solid rgba(255, 255, 255, 0.2);
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    }

    .filter-form form {
        display: grid;
        grid-template-columns: 1fr 1fr auto;
        gap: 1.5rem;
        align-items: end;
    }

    .filter-form label {
        font-weight: 600;
        color: var(--dark);
        margin-bottom: 0.5rem;
        display: block;
    }

    .filter-form input {
        width: 100%;
        padding: 12px 16px;
        border: 2px solid #e2e8f0;
        border-radius: 8px;
        font-size: 1rem;
        transition: var(--transition);
        background: white;
    }

    .filter-form input:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
        margin: 2rem 0;
    }

    .stat-card {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
        padding: 2rem;
        border-radius: 16px;
        text-align: center;
        box-shadow: 0 8px 25px rgba(99, 102, 241, 0.3);
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }

    .stat-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: linear-gradient(135deg, transparent, rgba(255,255,255,0.1));
        opacity: 0;
        transition: var(--transition);
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 12px 35px rgba(99, 102, 241, 0.4);
    }

    .stat-card:hover::before {
        opacity: 1;
    }

    .stat-card h2 {
        font-size: 2.5rem;
        font-weight: 800;
        margin: 0 0 0.5rem 0;
        color: white;
    }

    .stat-card p {
        font-size: 1rem;
        opacity: 0.9;
        font-weight: 600;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        margin: 2rem 0;
        background: white;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    }

    .data-table th {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
        padding: 1.25rem 1rem;
        text-align: left;
        font-weight: 700;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .data-table td {
        padding: 1.25rem 1rem;
        border-bottom: 1px solid #f1f5f9;
        transition: var(--transition);
    }

    .data-table tr:hover td {
        background: rgba(99, 102, 241, 0.03);
    }

    .data-table tr:last-child td {
        border-bottom: none;
    }

    .currency {
        font-weight: 700;
        color: var(--secondary);
        font-size: 1.1rem;
    }

    .trend-chart {
        background: rgba(248, 250, 252, 0.8);
        padding: 2rem;
        border-radius: 16px;
        margin: 2rem 0;
        border: 1px solid rgba(255, 255, 255, 0.2);
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    }

    .trend-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 1rem;
        margin-top: 1.5rem;
    }

    .trend-day {
        background: white;
        padding: 1.5rem;
        border-radius: 12px;
        text-align: center;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: var(--transition);
        border: 1px solid #f1f5f9;
    }

    .trend-day:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(0,0,0,0.1);
    }

    .trend-date {
        font-size: 0.85rem;
        color: var(--gray);
        margin-bottom: 0.5rem;
        font-weight: 600;
    }

    .trend-revenue {
        font-weight: 800;
        color: var(--secondary);
        font-size: 1.2rem;
        margin-bottom: 0.25rem;
    }

    .trend-bookings {
        font-size: 0.8rem;
        color: var(--gray);
        font-weight: 600;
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
        font-size: 1rem;
        box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
    }

    .btn:hover {
        background: var(--primary-dark);
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4);
    }

    .export-options {
        text-align: center;
        margin-top: 3rem;
        padding-top: 2rem;
        border-top: 2px solid #f1f5f9;
    }

    .export-options .btn {
        margin: 0 0.5rem;
    }

    .export-options .btn:nth-child(2) {
        background: var(--gray);
        box-shadow: 0 4px 15px rgba(100, 116, 139, 0.3);
    }

    .export-options .btn:nth-child(2):hover {
        background: #475569;
        box-shadow: 0 6px 20px rgba(100, 116, 139, 0.4);
    }

    @media (max-width: 1024px) {
        .filter-form form {
            grid-template-columns: 1fr;
        }
        
        .trend-grid {
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        }
    }

    @media (max-width: 768px) {
        body {
            padding: 1rem;
        }
        
        .container {
            padding: 1.5rem;
        }
        
        h1 {
            font-size: 2rem;
            flex-direction: column;
            text-align: center;
        }
        
        .stats-grid {
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        }
        
        .stat-card {
            padding: 1.5rem;
        }
        
        .stat-card h2 {
            font-size: 2rem;
        }
        
        .data-table {
            font-size: 0.9rem;
        }
        
        .data-table th,
        .data-table td {
            padding: 1rem 0.5rem;
        }
        
        .trend-chart {
            padding: 1.5rem;
        }
    }

    @media (max-width: 480px) {
        .stats-grid {
            grid-template-columns: 1fr;
        }
        
        .trend-grid {
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
        }
        
        .trend-day {
            padding: 1rem;
        }
        
        .export-options {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .export-options .btn {
            margin: 0;
            width: 100%;
        }
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .stat-card, .trend-day {
        animation: fadeInUp 0.5s ease;
    }
</style>
</head>
<body>
    <div class="container">
        <a href="operator_dashboard.php" class="back-link">← Back to Dashboard</a>
        <h1>💰 Revenue Reports & Analytics</h1>

        <div class="filter-form">
            <form method="GET">
                <div style="display: grid; grid-template-columns: 1fr 1fr auto; gap: 15px; align-items: end;">
                    <div>
                        <label><strong>Start Date:</strong></label>
                        <input type="date" name="start_date" value="<?php echo $start_date; ?>" style="width: 100%; padding: 8px;">
                    </div>
                    <div>
                        <label><strong>End Date:</strong></label>
                        <input type="date" name="end_date" value="<?php echo $end_date; ?>" style="width: 100%; padding: 8px;">
                    </div>
                    <div>
                        <button type="submit" class="btn">Apply Filter</button>
                    </div>
                </div>
            </form>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <h2>UGX <?php echo number_format($total_revenue, 0); ?></h2>
                <p>Total Revenue</p>
            </div>
            <div class="stat-card">
                <h2><?php echo $total_reservations; ?></h2>
                <p>Total Reservations</p>
            </div>
            <div class="stat-card">
                <h2><?php echo $unique_customers; ?></h2>
                <p>Unique Customers</p>
            </div>
            <div class="stat-card">
                <h2>UGX <?php echo $total_reservations > 0 ? number_format($total_revenue / $total_reservations, 0) : '0'; ?></h2>
                <p>Average per Booking</p>
            </div>
        </div>

        <h2>Revenue by Parking Lot</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Parking Lot</th>
                    <th>Reservations</th>
                    <th>Unique Customers</th>
                    <th>Total Revenue</th>
                    <th>Average/Booking</th>
                    <th>Highest Booking</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($revenue_data as $lot): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($lot['parking_lot_name']); ?></strong></td>
                    <td><?php echo $lot['total_reservations']; ?></td>
                    <td><?php echo $lot['unique_customers']; ?></td>
                    <td><strong><span class="currency">UGX <?php echo number_format($lot['total_revenue'], 0); ?></span></strong></td>
                    <td><span class="currency">UGX <?php echo number_format($lot['avg_revenue_per_booking'] ?? 0, 0); ?></span></td>
                    <td><span class="currency">UGX <?php echo number_format($lot['highest_booking'] ?? 0, 0); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="trend-chart">
            <h2>📈 Revenue Trend (Last 30 Days)</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-top: 20px;">
                <?php foreach (array_slice($revenue_trend, 0, 14) as $day): ?>
                <div style="text-align: center; background: white; padding: 15px; border-radius: 5px; border: 1px solid #e0e0e0;">
                    <div style="font-size: 12px; color: #666;"><?php echo date('M j', strtotime($day['date'])); ?></div>
                    <div style="font-weight: bold; color: #4CAF50;"><span class="currency">UGX <?php echo number_format($day['daily_revenue'], 0); ?></span></div>
                    <div style="font-size: 11px; color: #999;"><?php echo $day['daily_reservations']; ?> bookings</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div style="text-align: center; margin-top: 30px;">
            <button class="btn" onclick="alert('Export feature would generate CSV/PDF reports')">📊 Export Report</button>
            <button class="btn" onclick="window.print()" style="background: #6c757d;">🖨️ Print Report</button>
        </div>
    </div>
</body>
</html>