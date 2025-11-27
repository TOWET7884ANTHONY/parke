<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'driver') {
    header("Location: index.php");
    exit();
}

$driver_id = $_SESSION['user_id'];

$create_payment_methods_table = "
CREATE TABLE IF NOT EXISTS payment_methods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    card_type VARCHAR(50),
    last_four VARCHAR(4),
    expiry_date VARCHAR(7),
    is_default BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES drivers(id) ON DELETE CASCADE
)";
$pdo->exec($create_payment_methods_table);

$create_payments_table = "
CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    reservation_id INT,
    amount DECIMAL(8, 2) NOT NULL,
    payment_method VARCHAR(50),
    status ENUM('pending', 'completed', 'failed', 'refunded') DEFAULT 'pending',
    transaction_id VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES drivers(id) ON DELETE CASCADE,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL
)";
$pdo->exec($create_payments_table);

$payment_stmt = $pdo->prepare("SELECT * FROM payment_methods WHERE user_id = ? ORDER BY is_default DESC, created_at DESC");
$payment_stmt->execute([$driver_id]);
$payment_methods = $payment_stmt->fetchAll();

$history_stmt = $pdo->prepare("
    (SELECT 
        'reservation' as type,
        r.id as source_id,
        pl.name as description,
        r.total_price as amount,
        'completed' as status,
        r.created_at
     FROM reservations r 
     JOIN parking_slots ps ON r.parking_slot_id = ps.id 
     JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
     WHERE r.user_id = ? AND r.status IN ('completed', 'active'))
     
     UNION ALL
     
     (SELECT 
        'payment' as type,
        p.id as source_id,
        CONCAT('Payment - ', p.payment_method) as description,
        p.amount,
        p.status,
        p.created_at
      FROM payments p 
      WHERE p.user_id = ?)
     
     ORDER BY created_at DESC 
     LIMIT 10
");
$history_stmt->execute([$driver_id, $driver_id]);
$payment_history = $history_stmt->fetchAll();

if (isset($_POST['add_payment'])) {
    $card_number = str_replace(' ', '', $_POST['card_number']);
    $expiry_date = $_POST['expiry_date'];
    $cvv = $_POST['cvv'];
    $card_holder = $_POST['card_holder'];
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    
    if (strlen($card_number) != 16 || !is_numeric($card_number)) {
        $error = "Invalid card number. Must be 16 digits.";
    } elseif (!preg_match('/^(0[1-9]|1[0-2])\/[0-9]{2}$/', $expiry_date)) {
        $error = "Invalid expiry date format. Use MM/YY.";
    } elseif (!preg_match('/^[0-9]{3,4}$/', $cvv)) {
        $error = "Invalid CVV. Must be 3 or 4 digits.";
    } else {
        $first_digit = substr($card_number, 0, 1);
        if ($first_digit == '4') {
            $card_type = 'Visa';
        } elseif ($first_digit == '5') {
            $card_type = 'Mastercard';
        } elseif ($first_digit == '3') {
            $card_type = 'American Express';
        } else {
            $card_type = 'Other';
        }
        
        $last_four = substr($card_number, -4);
        
        if ($is_default) {
            $pdo->prepare("UPDATE payment_methods SET is_default = 0 WHERE user_id = ?")->execute([$driver_id]);
        }
        
        $insert_stmt = $pdo->prepare("INSERT INTO payment_methods (user_id, card_type, last_four, expiry_date, is_default) VALUES (?, ?, ?, ?, ?)");
        $insert_stmt->execute([$driver_id, $card_type, $last_four, $expiry_date, $is_default]);
        
        header("Location: payment_integration.php?success=added");
        exit();
    }
}

if (isset($_POST['set_default'])) {
    $payment_id = $_POST['payment_id'];
    
    $pdo->prepare("UPDATE payment_methods SET is_default = 0 WHERE user_id = ?")->execute([$driver_id]);
    
    $pdo->prepare("UPDATE payment_methods SET is_default = 1 WHERE id = ? AND user_id = ?")->execute([$payment_id, $driver_id]);
    
    header("Location: payment_integration.php?success=default_set");
    exit();
}

if (isset($_POST['delete_payment'])) {
    $payment_id = $_POST['payment_id'];
    
    $delete_stmt = $pdo->prepare("DELETE FROM payment_methods WHERE id = ? AND user_id = ?");
    $delete_stmt->execute([$payment_id, $driver_id]);
    
    header("Location: payment_integration.php?success=deleted");
    exit();
}

$page_title = "Payment Methods - Parke";
include 'header.php';
?>

<!DOCTYPE html>
<html lang="en">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title ?? 'Parke'; ?></title>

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

    .container {
        max-width: 1200px;
        margin: 2rem auto;
        padding: 0 2rem;
    }

    h1 {
        font-size: 2.5rem;
        font-weight: 800;
        margin-bottom: 2rem;
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        text-align: center;
    }

    h2 {
        font-size: 1.8rem;
        font-weight: 700;
        margin-bottom: 1.5rem;
        color: var(--dark);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .alert-success {
        background: linear-gradient(135deg, var(--secondary), #0da271);
        color: white;
        padding: 1.5rem;
        border-radius: 12px;
        margin-bottom: 2rem;
        box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
        border-left: 4px solid white;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .alert-error {
        background: linear-gradient(135deg, var(--danger), #dc2626);
        color: white;
        padding: 1.5rem;
        border-radius: 12px;
        margin-bottom: 2rem;
        box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
        border-left: 4px solid white;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .payment-layout {
        display: grid;
        gap: 2rem;
    }

    .payment-section {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        padding: 2.5rem;
        border-radius: 20px;
        box-shadow: var(--shadow);
        border: 1px solid rgba(255, 255, 255, 0.2);
        transition: var(--transition);
    }

    .payment-section:hover {
        box-shadow: 0 12px 30px rgba(0,0,0,0.15);
    }

    .payment-card {
        max-width: 600px;
    }

    .payment-form {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    .form-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .form-group label {
        font-weight: 600;
        color: var(--dark);
        font-size: 0.95rem;
    }

    .form-group input {
        padding: 14px 16px;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        font-size: 1rem;
        transition: var(--transition);
        background: white;
    }

    .form-group input:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
        transform: translateY(-2px);
    }

    .form-group small {
        color: var(--gray);
        font-size: 0.85rem;
        margin-top: 0.25rem;
    }

    .form-check {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin: 1rem 0;
        padding: 1rem;
        background: rgba(99, 102, 241, 0.05);
        border-radius: 12px;
        border: 1px solid rgba(99, 102, 241, 0.1);
    }

    .form-check input[type="checkbox"] {
        width: 18px;
        height: 18px;
        border-radius: 4px;
        border: 2px solid var(--gray);
        cursor: pointer;
    }

    .form-check label {
        font-weight: 600;
        color: var(--dark);
        cursor: pointer;
    }

    .btn {
        padding: 14px 28px;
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

    .btn-large {
        padding: 16px 32px;
        font-size: 1.1rem;
    }

    .btn-small {
        padding: 10px 20px;
        font-size: 0.9rem;
    }

    .btn-secondary {
        background: var(--gray);
        box-shadow: 0 4px 15px rgba(100, 116, 139, 0.3);
    }

    .btn-secondary:hover {
        background: #475569;
        box-shadow: 0 6px 20px rgba(100, 116, 139, 0.4);
    }

    .btn-danger {
        background: var(--danger);
        box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
    }

    .btn-danger:hover {
        background: #dc2626;
        box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
    }

    .payment-method-card {
        background: white;
        border: 2px solid #e2e8f0;
        border-radius: 16px;
        padding: 2rem;
        margin-bottom: 1.5rem;
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }

    .payment-method-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 6px;
        height: 100%;
        background: var(--primary);
        transition: var(--transition);
    }

    .payment-method-card.default {
        border-color: var(--secondary);
        background: linear-gradient(135deg, #f0fff4, #ffffff);
        box-shadow: 0 4px 15px rgba(16, 185, 129, 0.1);
    }

    .payment-method-card.default::before {
        background: var(--secondary);
    }

    .payment-method-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }

    .method-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .method-type {
        font-weight: 700;
        font-size: 1.2rem;
        color: var(--dark);
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .default-badge {
        background: linear-gradient(135deg, var(--secondary), #0da271);
        color: white;
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 700;
        box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
    }

    .method-details {
        margin-bottom: 1.5rem;
    }

    .card-number {
        font-family: 'Courier New', monospace;
        font-size: 1.3rem;
        font-weight: 700;
        margin-bottom: 0.75rem;
        color: var(--dark);
        letter-spacing: 1px;
    }

    .expiry, .added-date {
        color: var(--gray);
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .method-actions {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .payment-history {
        overflow-x: auto;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .payment-history table {
        width: 100%;
        border-collapse: collapse;
        background: white;
        border-radius: 12px;
        overflow: hidden;
    }

    .payment-history th {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
        padding: 1.25rem 1rem;
        text-align: left;
        font-weight: 600;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .payment-history td {
        padding: 1.25rem 1rem;
        border-bottom: 1px solid #f1f5f9;
        transition: var(--transition);
    }

    .payment-history tr:hover td {
        background: rgba(99, 102, 241, 0.03);
    }

    .payment-history tr:last-child td {
        border-bottom: none;
    }

    .amount {
        font-weight: 700;
        font-size: 1.1rem;
    }

    .amount:contains("-") {
        color: var(--danger);
    }

    .status-completed {
        color: var(--secondary);
        font-weight: 700;
        background: rgba(16, 185, 129, 0.1);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.85rem;
    }

    .status-pending {
        color: var(--warning);
        font-weight: 700;
        background: rgba(245, 158, 11, 0.1);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.85rem;
    }

    .status-failed {
        color: var(--danger);
        font-weight: 700;
        background: rgba(239, 68, 68, 0.1);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.85rem;
    }

    .transaction-summary {
        text-align: center;
        margin-top: 2rem;
        padding-top: 2rem;
        border-top: 2px solid #f1f5f9;
    }

    .no-methods, .no-history {
        text-align: center;
        padding: 3rem 2rem;
    }

    .empty-state {
        text-align: center;
    }

    .empty-state h3 {
        margin-bottom: 1rem;
        color: var(--gray);
        font-size: 1.5rem;
        font-weight: 600;
    }

    .empty-state p {
        color: var(--gray);
        margin-bottom: 2rem;
        font-size: 1.1rem;
    }

    .security-note {
        background: linear-gradient(135deg, #f0fff4, #ffffff);
        padding: 1.5rem;
        border-radius: 12px;
        border-left: 4px solid var(--secondary);
        font-size: 0.9rem;
        color: var(--dark);
        margin-top: 1rem;
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .security-note::before {
        content: '🔒';
        font-size: 1.5rem;
    }

    @media (max-width: 768px) {
        .container {
            padding: 0 1rem;
            margin: 1rem auto;
        }
        
        h1 {
            font-size: 2rem;
        }
        
        .payment-section {
            padding: 1.5rem;
        }
        
        .form-row {
            grid-template-columns: 1fr;
        }
        
        .method-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .method-actions {
            flex-direction: column;
            width: 100%;
        }
        
        .method-actions form {
            width: 100%;
        }
        
        .method-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .payment-history {
            font-size: 0.9rem;
        }
        
        .payment-history th,
        .payment-history td {
            padding: 1rem 0.5rem;
        }
    }

    @media (max-width: 480px) {
        .payment-method-card {
            padding: 1.5rem;
        }
        
        .card-number {
            font-size: 1.1rem;
        }
        
        .empty-state {
            padding: 1rem;
        }
        
        .empty-state h3 {
            font-size: 1.3rem;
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

    .payment-method-card {
        animation: fadeInUp 0.5s ease;
    }

    .form-group input:invalid {
        border-color: var(--danger);
    }

    .form-group input:valid {
        border-color: var(--secondary);
    }
</style>

<div class="container">
    <h1>Payment Methods</h1>
    
    <?php if (isset($_GET['success'])): ?>
        <div class="alert-success">
            <?php 
            switch($_GET['success']) {
                case 'added': echo "Payment method added successfully!"; break;
                case 'default_set': echo "Default payment method updated!"; break;
                case 'deleted': echo "Payment method deleted!"; break;
            }
            ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($error)): ?>
        <div class="alert-error"><?php echo $error; ?></div>
    <?php endif; ?>
    
    <div class="payment-layout">
        <div class="payment-section">
            <h2>Add Payment Method</h2>
            <div class="payment-card">
                <form method="POST" class="payment-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Card Number *</label>
                            <input type="text" name="card_number" placeholder="1234 5678 9012 3456" required 
                                   pattern="[0-9\s]{13,19}" maxlength="19"
                                   value="<?php echo isset($_POST['card_number']) ? htmlspecialchars($_POST['card_number']) : ''; ?>">
                            <small>Enter 16-digit card number</small>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Card Holder Name *</label>
                            <input type="text" name="card_holder" placeholder="John Doe" required
                                   value="<?php echo isset($_POST['card_holder']) ? htmlspecialchars($_POST['card_holder']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Expiry Date *</label>
                            <input type="text" name="expiry_date" placeholder="MM/YY" required 
                                   pattern="(0[1-9]|1[0-2])\/[0-9]{2}"
                                   value="<?php echo isset($_POST['expiry_date']) ? htmlspecialchars($_POST['expiry_date']) : ''; ?>">
                            <small>Format: MM/YY</small>
                        </div>
                        
                        <div class="form-group">
                            <label>CVV *</label>
                            <input type="text" name="cvv" placeholder="123" required 
                                   pattern="[0-9]{3,4}" maxlength="4"
                                   value="<?php echo isset($_POST['cvv']) ? htmlspecialchars($_POST['cvv']) : ''; ?>">
                            <small>3 or 4 digits on back of card</small>
                        </div>
                    </div>
                    
                    <button type="submit" name="add_payment" class="btn btn-large">Add Payment Method</button>
                </form>
            </div>
        </div>
        
        <div class="payment-section">
            <h2>Saved Payment Methods</h2>
            
            <?php if (count($payment_methods) > 0): ?>
                <div class="saved-methods">
                    <?php foreach ($payment_methods as $method): ?>
                        <div class="payment-method-card <?php echo $method['is_default'] ? 'default' : ''; ?>">
                            <div class="method-header">
                                <div class="method-type">
                                    <?php 
                                    $icon = '';
                                    switch($method['card_type']) {
                                        case 'Visa': $icon = '💳'; break;
                                        case 'Mastercard': $icon = '💳'; break;
                                        case 'American Express': $icon = '💳'; break;
                                        default: $icon = '💳';
                                    }
                                    echo $icon . ' ' . $method['card_type'];
                                    ?>
                                </div>
                                <?php if ($method['is_default']): ?>
                                    <span class="default-badge">Default</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="method-details">
                                <div class="card-number">**** **** **** <?php echo $method['last_four']; ?></div>
                                <div class="expiry">Expires: <?php echo $method['expiry_date']; ?></div>
                                <div class="added-date">Added: <?php echo date('M j, Y', strtotime($method['created_at'])); ?></div>
                            </div>
                            
                            <div class="method-actions">
                                <?php if (!$method['is_default']): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="payment_id" value="<?php echo $method['id']; ?>">
                                        <button type="submit" name="set_default" class="btn btn-small">Set as Default</button>
                                    </form>
                                <?php endif; ?>
                                
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="payment_id" value="<?php echo $method['id']; ?>">
                                    <button type="submit" name="delete_payment" class="btn btn-small btn-danger"
                                            onclick="return confirm('Are you sure you want to delete this payment method?')">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="no-methods">
                    <div class="empty-state">
                        <h3>No payment methods saved</h3>
                        <p>Add your first payment method to make reservations faster!</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="payment-section">
            <h2>Recent Transactions</h2>
            
            <?php if (count($payment_history) > 0): ?>
                <div class="payment-history">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Description</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payment_history as $transaction): ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($transaction['created_at'])); ?></td>
                                    <td>
                                        <?php if ($transaction['type'] == 'reservation'): ?>
                                            🅿️ Parking: <?php echo htmlspecialchars($transaction['description']); ?>
                                        <?php else: ?>
                                            💳 <?php echo htmlspecialchars($transaction['description']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="amount">
                                        <?php if ($transaction['type'] == 'reservation'): ?>
                                            -$<?php echo number_format($transaction['amount'], 2); ?>
                                        <?php else: ?>
                                            $<?php echo number_format($transaction['amount'], 2); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-<?php echo $transaction['status']; ?>">
                                            <?php echo ucfirst($transaction['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="transaction-summary">
                    <a href="transaction_history.php" class="btn btn-secondary">View Full Transaction History</a>
                </div>
            <?php else: ?>
                <div class="no-history">
                    <div class="empty-state">
                        <h3>No transactions yet</h3>
                        <p>Your transaction history will appear here after you make reservations.</p>
                        <a href="find_parking.php" class="btn">Find Parking</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const cardNumberInput = document.querySelector('input[name="card_number"]');
    if (cardNumberInput) {
        cardNumberInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\s/g, '').replace(/\D/g, '');
            let formattedValue = '';
            
            for (let i = 0; i < value.length; i++) {
                if (i > 0 && i % 4 === 0) {
                    formattedValue += ' ';
                }
                formattedValue += value[i];
            }
            
            e.target.value = formattedValue.trim();
        });
    }
    
    const expiryInput = document.querySelector('input[name="expiry_date"]');
    if (expiryInput) {
        expiryInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 2) {
                value = value.slice(0, 2) + '/' + value.slice(2, 4);
            }
            e.target.value = value;
        });
    }
});
</script>

</body>
</html>