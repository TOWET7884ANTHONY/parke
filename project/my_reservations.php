<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'driver') {
    header("Location: index.php");
    exit();
}

$driver_id = $_SESSION['user_id'];

$status_filter = $_GET['status'] ?? 'all';

$sql = "SELECT r.*, pl.name as parking_lot_name, pl.address, ps.slot_number,
               TIMESTAMPDIFF(MINUTE, NOW(), r.start_time) as minutes_until_start
        FROM reservations r 
        JOIN parking_slots ps ON r.parking_slot_id = ps.id 
        JOIN parking_lots pl ON ps.parking_lot_id = pl.id 
        WHERE r.user_id = ?";
        
$params = [$driver_id];

if ($status_filter !== 'all') {
    $sql .= " AND r.status = ?";
    $params[] = $status_filter;
}

$sql .= " ORDER BY r.start_time DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

if (isset($_POST['cancel_reservation'])) {
    $reservation_id = $_POST['reservation_id'];
    
    $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND user_id = ?");
    $stmt->execute([$reservation_id, $driver_id]);
    
    $notification_stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Reservation Cancelled', 'Your reservation has been cancelled successfully.')");
    $notification_stmt->execute([$driver_id]);
    
    header("Location: my_reservations.php?success=cancelled");
    exit();
}

$page_title = "My Reservations - Parke";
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

    .filter-tabs {
        display: flex;
        gap: 0;
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-radius: 16px;
        box-shadow: var(--shadow);
        margin-bottom: 2rem;
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .tab {
        flex: 1;
        padding: 1.25rem 1rem;
        text-align: center;
        text-decoration: none;
        color: var(--gray);
        background: transparent;
        border-right: 1px solid #f1f5f9;
        transition: var(--transition);
        font-weight: 600;
        position: relative;
        overflow: hidden;
    }

    .tab:last-child {
        border-right: none;
    }

    .tab:hover {
        background: rgba(99, 102, 241, 0.05);
        color: var(--primary);
    }

    .tab.active {
        background: var(--primary);
        color: white;
        box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
    }

    .tab.active::before {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: white;
    }

    .reservation-card {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        padding: 2rem;
        border-radius: 20px;
        box-shadow: var(--shadow);
        margin-bottom: 1.5rem;
        border-left: 6px solid var(--primary);
        border: 1px solid rgba(255, 255, 255, 0.2);
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }

    .reservation-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
    }

    .reservation-card.status-active {
        border-left-color: var(--primary);
    }

    .reservation-card.status-active::before {
        background: var(--primary);
    }

    .reservation-card.status-completed {
        border-left-color: var(--secondary);
    }

    .reservation-card.status-completed::before {
        background: var(--secondary);
    }

    .reservation-card.status-cancelled {
        border-left-color: var(--danger);
    }

    .reservation-card.status-cancelled::before {
        background: var(--danger);
    }

    .reservation-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 12px 30px rgba(0,0,0,0.15);
    }

    .reservation-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .reservation-header h3 {
        margin: 0;
        color: var(--dark);
        font-size: 1.4rem;
        font-weight: 700;
        flex: 1;
        min-width: 250px;
    }

    .status-badge {
        padding: 0.75rem 1.5rem;
        border-radius: 25px;
        font-size: 0.85rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .status-badge.active {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
    }

    .status-badge.completed {
        background: linear-gradient(135deg, var(--secondary), #0da271);
        color: white;
    }

    .status-badge.cancelled {
        background: linear-gradient(135deg, var(--danger), #dc2626);
        color: white;
    }

    .reservation-details {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .detail-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.75rem 1rem;
        background: rgba(248, 250, 252, 0.8);
        border-radius: 10px;
        transition: var(--transition);
    }

    .detail-row:hover {
        background: rgba(99, 102, 241, 0.05);
        transform: translateX(5px);
    }

    .detail-row .label {
        font-weight: 600;
        color: var(--dark);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .price {
        font-weight: 700;
        color: var(--secondary);
        font-size: 1.1rem;
    }

    .countdown {
        font-weight: 700;
        color: var(--warning);
        background: rgba(245, 158, 11, 0.1);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.9rem;
    }

    .reservation-actions {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 2px solid #f1f5f9;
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

    .btn-danger {
        background: var(--danger);
        box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
    }

    .btn-danger:hover {
        background: #dc2626;
        box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
    }

    .reviewed-badge {
        background: linear-gradient(135deg, var(--secondary), #0da271);
        color: white;
        padding: 0.75rem 1.5rem;
        border-radius: 25px;
        font-size: 0.85rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
    }

    .no-reservations {
        text-align: center;
        padding: 4rem 2rem;
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-radius: 20px;
        box-shadow: var(--shadow);
        border: 2px dashed #e2e8f0;
    }

    .no-reservations h3 {
        font-size: 1.8rem;
        color: var(--dark);
        margin-bottom: 1rem;
        font-weight: 700;
    }

    .no-reservations p {
        color: var(--gray);
        font-size: 1.1rem;
        margin-bottom: 2rem;
        line-height: 1.6;
    }

    .no-reservations .btn {
        margin-top: 1rem;
    }

    @media (max-width: 768px) {
        .container {
            padding: 0 1rem;
            margin: 1rem auto;
        }
        
        h1 {
            font-size: 2rem;
        }
        
        .filter-tabs {
            flex-direction: column;
            border-radius: 12px;
        }
        
        .tab {
            border-right: none;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .tab:last-child {
            border-bottom: none;
        }
        
        .reservation-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .reservation-header h3 {
            min-width: auto;
        }
        
        .reservation-details {
            grid-template-columns: 1fr;
        }
        
        .reservation-actions {
            flex-direction: column;
        }
        
        .reservation-actions .btn {
            width: 100%;
            justify-content: center;
        }
    }

    @media (max-width: 480px) {
        .reservation-card {
            padding: 1.5rem;
        }
        
        .detail-row {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.25rem;
        }
        
        .status-badge {
            padding: 0.6rem 1.2rem;
            font-size: 0.8rem;
        }
        
        .no-reservations {
            padding: 2rem 1rem;
        }
        
        .no-reservations h3 {
            font-size: 1.5rem;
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

    .reservation-card {
        animation: fadeInUp 0.5s ease;
    }

    .loading {
        opacity: 0.7;
        pointer-events: none;
    }

    .confirm-dialog {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        text-align: center;
        max-width: 400px;
        margin: 2rem auto;
    }
</style>


<div class="container">
    <h1>My Reservations</h1>
    
    <?php if (isset($_GET['success'])): ?>
        <div class="alert-success">
            <?php 
            if ($_GET['success'] == 'cancelled') {
                echo "Reservation cancelled successfully!";
            }
            ?>
        </div>
    <?php endif; ?>
    
    <div class="filter-tabs">
        <a href="my_reservations.php?status=all" class="tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>">All</a>
        <a href="my_reservations.php?status=active" class="tab <?php echo $status_filter == 'active' ? 'active' : ''; ?>">Active</a>
        <a href="my_reservations.php?status=completed" class="tab <?php echo $status_filter == 'completed' ? 'active' : ''; ?>">Completed</a>
        <a href="my_reservations.php?status=cancelled" class="tab <?php echo $status_filter == 'cancelled' ? 'active' : ''; ?>">Cancelled</a>
    </div>
    
    <div class="reservations-list">
        <?php if (count($reservations) > 0): ?>
            <?php foreach ($reservations as $reservation): ?>
                <div class="reservation-card status-<?php echo $reservation['status']; ?>">
                    <div class="reservation-header">
                        <h3><?php echo htmlspecialchars($reservation['parking_lot_name']); ?></h3>
                        <span class="status-badge <?php echo $reservation['status']; ?>">
                            <?php echo ucfirst($reservation['status']); ?>
                        </span>
                    </div>
                    
                    <div class="reservation-details">
                        <div class="detail-row">
                            <span class="label">📍 Address:</span>
                            <span><?php echo htmlspecialchars($reservation['address']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="label">🅿️ Slot:</span>
                            <span><?php echo htmlspecialchars($reservation['slot_number']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="label">📅 Start Time:</span>
                            <span><?php echo date('M j, Y g:i A', strtotime($reservation['start_time'])); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="label">⏰ End Time:</span>
                            <span><?php echo date('M j, Y g:i A', strtotime($reservation['end_time'])); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="label">💰 Total Price:</span>
                            <span class="price">$<?php echo number_format($reservation['total_price'], 2); ?></span>
                        </div>
                        
                        <?php if ($reservation['status'] == 'active' && $reservation['minutes_until_start'] > 0): ?>
                            <div class="detail-row">
                                <span class="label">⏳ Starts in:</span>
                                <span class="countdown">
                                    <?php 
                                    $hours = floor($reservation['minutes_until_start'] / 60);
                                    $minutes = $reservation['minutes_until_start'] % 60;
                                    echo $hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m";
                                    ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="reservation-actions">
                        <?php if ($reservation['status'] == 'active'): ?>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                                <button type="submit" name="cancel_reservation" class="btn btn-danger" 
                                        onclick="return confirm('Are you sure you want to cancel this reservation?')">
                                    Cancel Reservation
                                </button>
                            </form>
                            
                            <?php if ($reservation['minutes_until_start'] <= 30): ?>
                                <a href="extend_reservation.php?id=<?php echo $reservation['id']; ?>" class="btn btn-secondary">
                                    Extend Time
                                </a>
                            <?php endif; ?>
                            
                        <?php elseif ($reservation['status'] == 'completed'): ?>
                            <?php 
                            $review_check = $pdo->prepare("SELECT id FROM reviews WHERE user_id = ? AND parking_lot_id = (SELECT parking_lot_id FROM parking_slots WHERE id = ?)");
                            $review_check->execute([$driver_id, $reservation['parking_slot_id']]);
                            $has_reviewed = $review_check->fetch();
                            
                            if (!$has_reviewed): ?>
                                <a href="review.php?reservation_id=<?php echo $reservation['id']; ?>" class="btn">
                                    Write Review
                                </a>
                            <?php else: ?>
                                <span class="reviewed-badge">✅ Reviewed</span>
                            <?php endif; ?>
                        <?php endif; ?>
                        
                        <a href="reservation_details.php?id=<?php echo $reservation['id']; ?>" class="btn btn-secondary">
                            View Details
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="no-reservations">
                <h3>No reservations found</h3>
                <p>
                    <?php if ($status_filter !== 'all'): ?>
                        You don't have any <?php echo $status_filter; ?> reservations.
                    <?php else: ?>
                        You haven't made any reservations yet.
                    <?php endif; ?>
                    <a href="find_parking.php" class="btn" style="margin-top: 1rem;">Find Parking</a>
                </p>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>