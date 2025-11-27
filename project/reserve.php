<?php
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: user_login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$parking_lot_id = $_GET['lot_id'];

if ($_POST['reserve']) {
    $slot_id = $_POST['slot_id'];
    $hours = $_POST['hours'];
    
    $stmt = $pdo->prepare("SELECT ps.*, pl.price_per_hour FROM parking_slots ps JOIN parking_lots pl ON ps.parking_lot_id = pl.id WHERE ps.id = ?");
    $stmt->execute([$slot_id]);
    $slot_info = $stmt->fetch();
    
    $total_price = $slot_info['price_per_hour'] * $hours;
    $start_time = date('Y-m-d H:i:s');
    $end_time = date('Y-m-d H:i:s', strtotime("+$hours hours"));
    
    $stmt = $pdo->prepare("INSERT INTO reservations (user_id, parking_slot_id, start_time, end_time, total_price, status) VALUES (?, ?, ?, ?, ?, 'active')");
    $stmt->execute([$user_id, $slot_id, $start_time, $end_time, $total_price]);
    
    $stmt = $pdo->prepare("UPDATE parking_slots SET is_available = 0 WHERE id = ?");
    $stmt->execute([$slot_id]);
    
    header("Location: my_reservations.php");
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM parking_slots WHERE parking_lot_id = ? AND is_available = 1");
$stmt->execute([$parking_lot_id]);
$available_slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Reserve Parking - Parke</title>
</head>
<style>
.reserve-container {
    max-width: 500px;
    margin: 2rem auto;
    padding: 2rem;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    border-radius: 20px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.reserve-title {
    text-align: center;
    color: #2d3748;
    font-size: 2.2rem;
    font-weight: 700;
    margin-bottom: 2rem;
    background: linear-gradient(135deg, #4361ee, #7209b7);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.reserve-form {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.form-label {
    font-weight: 600;
    color: #4a5568;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.form-select, .form-input {
    padding: 1rem 1.2rem;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: white;
}

.form-select:focus, .form-input:focus {
    outline: none;
    border-color: #4361ee;
    box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
    transform: translateY(-2px);
}

.slot-option {
    padding: 0.8rem;
    border-radius: 8px;
    font-weight: 500;
}

.reserve-btn {
    background: linear-gradient(135deg, #4361ee, #7209b7);
    color: white;
    border: none;
    padding: 1.2rem 2rem;
    border-radius: 12px;
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.reserve-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 30px rgba(67, 97, 238, 0.3);
}

@media (max-width: 768px) {
    .reserve-container {
        margin: 1rem;
        padding: 1.5rem;
    }
    
    .reserve-title {
        font-size: 1.8rem;
    }
}
</style>
<body>
    <h2>Reserve Your Parking Spot</h2>
    <form method="post">
        <select name="slot_id" required>
            <option value="">Select a slot</option>
            <?php foreach ($available_slots as $slot): ?>
            <option value="<?php echo $slot['id']; ?>">
                Slot <?php echo htmlspecialchars($slot['slot_number']); ?> (<?php echo $slot['slot_type']; ?>)
            </option>
            <?php endforeach; ?>
        </select>
        
        <input type="number" name="hours" min="1" max="24" placeholder="Hours" required>
        
        <button type="submit" name="reserve">Reserve Now</button>
    </form>
</body>
</html>