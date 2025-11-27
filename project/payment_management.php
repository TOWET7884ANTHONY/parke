<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'operator') {
    header("Location: index.php");
    exit();
}

$operator_id = $_SESSION['user_id'];
$success_message = $error_message = '';

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');
$status_filter = $_GET['status'] ?? 'all';

$stats_stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_payments,
        SUM(CASE WHEN p.status = 'completed' THEN p.amount ELSE 0 END) as total_revenue,
        SUM(CASE WHEN p.status = 'pending' THEN p.amount ELSE 0 END) as pending_amount,
        SUM(CASE WHEN p.status = 'failed' THEN p.amount ELSE 0 END) as failed_amount,
        COUNT(CASE WHEN p.status = 'completed' THEN 1 END) as completed_payments,
        COUNT(CASE WHEN p.status = 'pending' THEN 1 END) as pending_payments,
        COUNT(CASE WHEN p.status = 'failed' THEN 1 END) as failed_payments
    FROM payments p
    JOIN reservations r ON p.reservation_id = r.id
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    WHERE pl.operator_id = ?
    AND DATE(p.created_at) BETWEEN ? AND ?
");
$stats_stmt->execute([$operator_id, $start_date, $end_date]);
$payment_stats = $stats_stmt->fetch();

$payment_query = "
    SELECT 
        p.*,
        r.id as reservation_id,
        r.start_time,
        r.end_time,
        r.total_price,
        r.status as reservation_status,
        pl.name as parking_lot_name,
        ps.slot_number,
        u.username as customer_name,
        u.phone as customer_phone
    FROM payments p
    JOIN reservations r ON p.reservation_id = r.id
    JOIN parking_slots ps ON r.parking_slot_id = ps.id
    JOIN parking_lots pl ON ps.parking_lot_id = pl.id
    JOIN drivers u ON p.user_id = u.id
    WHERE pl.operator_id = ?
    AND DATE(p.created_at) BETWEEN ? AND ?
";

if ($status_filter !== 'all') {
    $payment_query .= " AND p.status = ?";
    $params = [$operator_id, $start_date, $end_date, $status_filter];
} else {
    $params = [$operator_id, $start_date, $end_date];
}

$payment_query .= " ORDER BY p.created_at DESC";

$payments_stmt = $pdo->prepare($payment_query);
$payments_stmt->execute($params);
$payments = $payments_stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payment_status'])) {
    $payment_id = $_POST['payment_id'];
    $new_status = $_POST['payment_status'];
    
    try {
        $update_stmt = $pdo->prepare("UPDATE payments SET status = ? WHERE id = ?");
        $update_stmt->execute([$new_status, $payment_id]);
        $success_message = "Payment status updated successfully!";
        
        header("Location: payment_management.php?start_date=" . $start_date . "&end_date=" . $end_date . "&status=" . $status_filter);
        exit();
    } catch (PDOException $e) {
        $error_message = "Error updating payment status: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Payment Management - Parke</title>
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
.stat-card:nth-child(2)::before { background: #2196F3; }
.stat-card:nth-child(3)::before { background: var(--accent); }
.stat-card:nth-child(4)::before { background: var(--danger); }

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
    background: linear-gradient(135deg, #2196F3, #0b79d0);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.stat-card:nth-child(3) .stat-number { 
    background: linear-gradient(135deg, var(--accent), #e68900);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.stat-card:nth-child(4) .stat-number { 
    background: linear-gradient(135deg, var(--danger), #dc2626);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.filter-form {
    background: white;
    padding: 2rem;
    border-radius: 16px;
    margin: 1.5rem 0;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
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

.form-group input,
.form-group select {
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

.btn-success {
    background: var(--secondary);
}

.btn-warning {
    background: var(--accent);
}

.btn-small {
    padding: 8px 16px;
    font-size: 0.85rem;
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

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-block;
}

.status-completed { 
    background: var(--secondary);
    color: white;
}
.status-pending { 
    background: var(--accent);
    color: white;
}
.status-failed { 
    background: var(--danger);
    color: white;
}
.status-refunded { 
    background: var(--gray);
    color: white;
}

.action-buttons {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.currency {
    font-weight: 800;
    background: linear-gradient(135deg, var(--secondary), #0da271);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.message {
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

.success {
    background: rgba(16, 185, 129, 0.1);
    color: #065f46;
    border-left: 4px solid var(--secondary);
}

.error {
    background: rgba(239, 68, 68, 0.1);
    color: #7f1d1d;
    border-left: 4px solid var(--danger);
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
    
    .data-table {
        font-size: 0.8rem;
    }
    
    .data-table th,
    .data-table td {
        padding: 1rem 0.5rem;
    }
    
    .action-buttons {
        flex-direction: column;
    }
}
    </style>
</head>
<body>
    <div class="header">
        <h1>Payment Management</h1>
        <div class="nav-links">
            <a href="operator_dashboard.php">← Dashboard</a>
            <a href="revenue_reports.php">Revenue Reports</a>
            <a href="logout.php">Logout</a>
        </div>
    </div>
    
    <div class="container">
        <?php if ($success_message): ?>
            <div class="message success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="card">
            <h2>Payment Overview</h2>
            <div class="stats-grid">
                <div class="stat-card stat-revenue">
                    <div class="stat-number">UGX <?php echo number_format($payment_stats['total_revenue'] ?? 0, 0); ?></div>
                    <div>Total Revenue</div>
                </div>
                <div class="stat-card stat-total">
                    <div class="stat-number"><?php echo $payment_stats['total_payments'] ?? 0; ?></div>
                    <div>Total Payments</div>
                </div>
                <div class="stat-card stat-pending">
                    <div class="stat-number">UGX <?php echo number_format($payment_stats['pending_amount'] ?? 0, 0); ?></div>
                    <div>Pending Amount</div>
                </div>
                <div class="stat-card stat-failed">
                    <div class="stat-number">UGX <?php echo number_format($payment_stats['failed_amount'] ?? 0, 0); ?></div>
                    <div>Failed Amount</div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="filter-form">
                <h3>Filter Payments</h3>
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
                            <label for="status">Payment Status</label>
                            <select id="status" name="status">
                                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="failed" <?php echo $status_filter === 'failed' ? 'selected' : ''; ?>>Failed</option>
                                <option value="refunded" <?php echo $status_filter === 'refunded' ? 'selected' : ''; ?>>Refunded</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn">Apply Filters</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <h2>Payment History</h2>
            <?php if ($payments): ?>
                <table class="payments-table">
                    <thead>
                        <tr>
                            <th>Transaction ID</th>
                            <th>Customer</th>
                            <th>Parking Lot</th>
                            <th>Slot</th>
                            <th>Amount</th>
                            <th>Payment Method</th>
                            <th>Payment Status</th>
                            <th>Reservation Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td>
                                <strong><?php echo $payment['transaction_id'] ?: 'N/A'; ?></strong>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($payment['customer_name']); ?><br>
                                <small><?php echo htmlspecialchars($payment['customer_phone']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($payment['parking_lot_name']); ?></td>
                            <td><?php echo htmlspecialchars($payment['slot_number']); ?></td>
                            <td>
                                <strong class="currency">UGX <?php echo number_format($payment['amount'], 0); ?></strong>
                            </td>
                            <td><?php echo ucfirst($payment['payment_method'] ?? 'N/A'); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $payment['status']; ?>">
                                    <?php echo ucfirst($payment['status']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge reservation-<?php echo $payment['reservation_status']; ?>">
                                    <?php echo ucfirst($payment['reservation_status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y H:i', strtotime($payment['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <?php if ($payment['status'] === 'pending'): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                            <input type="hidden" name="payment_status" value="completed">
                                            <button type="submit" name="update_payment_status" class="btn btn-success btn-small" 
                                                    onclick="return confirm('Mark this payment as completed?')">
                                                Approve
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                    <?php if ($payment['status'] === 'completed'): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                            <input type="hidden" name="payment_status" value="refunded">
                                            <button type="submit" name="update_payment_status" class="btn btn-warning btn-small" 
                                                    onclick="return confirm('Issue refund for this payment?')">
                                                Refund
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-small" 
                                            onclick="alert('Payment Details:\\nTransaction: <?php echo $payment['transaction_id']; ?>\\nAmount: UGX <?php echo number_format($payment['amount'], 0); ?>\\nMethod: <?php echo $payment['payment_method']; ?>\\nPayment Status: <?php echo $payment['status']; ?>\\nReservation Status: <?php echo $payment['reservation_status']; ?>')">
                                        Details
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align: center; padding: 3rem; color: #666;">
                    <h3>💳 No Payments Found</h3>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Payment Status Summary</h2>
            <div class="stats-grid">
                <div class="stat-card" style="background: #e8f5e8;">
                    <div class="stat-number" style="color: #4CAF50;"><?php echo $payment_stats['completed_payments'] ?? 0; ?></div>
                    <div>Completed Payments</div>
                </div>
                <div class="stat-card" style="background: #fff3cd;">
                    <div class="stat-number" style="color: #FF9800;"><?php echo $payment_stats['pending_payments'] ?? 0; ?></div>
                    <div>Pending Payments</div>
                </div>
                <div class="stat-card" style="background: #f8d7da;">
                    <div class="stat-number" style="color: #F44336;"><?php echo $payment_stats['failed_payments'] ?? 0; ?></div>
                    <div>Failed Payments</div>
                </div>
                <div class="stat-card" style="background: #e2e3e5;">
                    <div class="stat-number" style="color: #6c757d;">
                        <?php 
                            $refunded_count = array_reduce($payments, function($count, $payment) {
                                return $count + ($payment['status'] === 'refunded' ? 1 : 0);
                            }, 0);
                            echo $refunded_count;
                        ?>
                    </div>
                    <div>Refunded Payments</div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>