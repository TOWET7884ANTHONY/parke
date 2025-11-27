<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];

if (isset($_GET['mark_read'])) {
    $update_stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $update_stmt->execute([$user_id]);
    header("Location: notifications.php");
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$notifications = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Notifications - Parke</title>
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
        font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
        margin: 0;
        padding: 0;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        min-height: 100vh;
        color: var(--dark);
        line-height: 1.6;
    }

    .container {
        max-width: 900px;
        margin: 2rem auto;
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
        content: '🔔';
        font-size: 2.5rem;
    }

    .header-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .mark-all-read {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
        padding: 12px 24px;
        border-radius: 12px;
        text-decoration: none;
        font-weight: 600;
        transition: var(--transition);
        box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .mark-all-read:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4);
        background: linear-gradient(135deg, var(--primary-dark), #4338ca);
    }

    .notifications-list {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .notification {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        border-left: 6px solid var(--primary);
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }

    .notification::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 4px;
        height: 100%;
        background: var(--primary);
        transition: var(--transition);
    }

    .notification.unread {
        background: linear-gradient(135deg, #f0f4ff, #ffffff);
        border-left-color: var(--primary);
        box-shadow: 0 4px 15px rgba(99, 102, 241, 0.1);
    }

    .notification.unread::before {
        background: var(--primary);
        width: 6px;
    }

    .notification:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }

    .notification h3 {
        margin: 0 0 0.75rem 0;
        color: var(--dark);
        font-size: 1.3rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .notification.unread h3::before {
        content: '●';
        color: var(--primary);
        font-size: 1.5rem;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.5; }
    }

    .notification p {
        margin: 0 0 1rem 0;
        color: var(--gray);
        font-size: 1.05rem;
        line-height: 1.6;
        padding-left: 1.75rem;
    }

    .notification-time {
        color: var(--gray);
        font-size: 0.9rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding-left: 1.75rem;
        font-weight: 500;
    }

    .notification-time::before {
        content: '🕒';
        font-size: 1rem;
    }

    .empty-state {
        text-align: center;
        padding: 4rem 2rem;
        background: white;
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        border: 2px dashed #e2e8f0;
    }

    .empty-state h2 {
        font-size: 1.8rem;
        color: var(--gray);
        margin-bottom: 1rem;
        font-weight: 600;
    }

    .empty-state p {
        color: var(--gray);
        font-size: 1.1rem;
        margin-bottom: 2rem;
    }

    .empty-state-icon {
        font-size: 4rem;
        margin-bottom: 1.5rem;
        opacity: 0.5;
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 0.75rem;
        margin-top: 2rem;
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

    .notification-type-reservation {
        border-left-color: var(--secondary);
    }

    .notification-type-reservation::before {
        background: var(--secondary);
    }

    .notification-type-payment {
        border-left-color: var(--accent);
    }

    .notification-type-payment::before {
        background: var(--accent);
    }

    .notification-type-alert {
        border-left-color: var(--danger);
    }

    .notification-type-alert::before {
        background: var(--danger);
    }

    .notification-type-system {
        border-left-color: var(--gray);
    }

    .notification-type-system::before {
        background: var(--gray);
    }

    .notification-actions {
        display: flex;
        gap: 1rem;
        margin-top: 1rem;
        padding-top: 1rem;
        border-top: 1px solid #f1f5f9;
    }

    .action-btn {
        padding: 8px 16px;
        background: rgba(99, 102, 241, 0.1);
        color: var(--primary);
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        transition: var(--transition);
        border: 1px solid rgba(99, 102, 241, 0.2);
    }

    .action-btn:hover {
        background: var(--primary);
        color: white;
        transform: translateY(-1px);
    }

    @media (max-width: 768px) {
        .container {
            margin: 1rem;
            padding: 1.5rem;
        }
        
        h1 {
            font-size: 2rem;
            flex-direction: column;
            text-align: center;
            gap: 0.5rem;
        }
        
        .header-actions {
            flex-direction: column;
            align-items: stretch;
        }
        
        .mark-all-read {
            justify-content: center;
        }
        
        .notification {
            padding: 1.5rem;
        }
        
        .notification h3 {
            font-size: 1.1rem;
        }
        
        .notification p,
        .notification-time {
            padding-left: 0;
        }
        
        .empty-state {
            padding: 2rem 1rem;
        }
        
        .empty-state h2 {
            font-size: 1.5rem;
        }
    }

    @media (max-width: 480px) {
        .container {
            margin: 0.5rem;
            padding: 1rem;
            border-radius: 12px;
        }
        
        .notification {
            padding: 1.25rem;
        }
        
        .notification h3 {
            font-size: 1rem;
        }
        
        .notification p {
            font-size: 0.95rem;
        }
        
        .back-link {
            width: 100%;
            justify-content: center;
        }
    }

    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateX(-20px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    .notification {
        animation: slideIn 0.5s ease;
    }

    .loading {
        opacity: 0.7;
        pointer-events: none;
    }

    .notification-count {
        background: var(--danger);
        color: white;
        border-radius: 50%;
        padding: 4px 8px;
        font-size: 0.8rem;
        font-weight: 700;
        margin-left: 0.5rem;
        min-width: 20px;
        text-align: center;
        display: inline-block;
    }
</style>
</head>
<body>
    <div class="container">
        <h1>🔔 Notifications</h1>
        <a href="notifications.php?mark_read=1" style="float: right;">Mark All as Read</a>
        
        <?php if (empty($notifications)): ?>
            <p>No notifications found.</p>
        <?php else: ?>
            <?php foreach ($notifications as $notification): ?>
                <div class="notification <?php echo $notification['is_read'] ? '' : 'unread'; ?>">
                    <h3><?php echo htmlspecialchars($notification['title']); ?></h3>
                    <p><?php echo htmlspecialchars($notification['message']); ?></p>
                    <span class="notification-time">
                        <?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <a href="<?php echo $user_type === 'driver' ? 'driver_dashboard.php' : 'operator_dashboard.php'; ?>" style="display: inline-block; margin-top: 20px;">
            ← Back to Dashboard
        </a>
    </div>
</body>
</html>