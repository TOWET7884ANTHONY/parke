<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'driver') {
    header("Location: index.php");
    exit();
}

$driver_id = $_SESSION['user_id'];

$search = $_GET['search'] ?? '';
$rating_min = $_GET['rating_min'] ?? '';

$sql = "SELECT pl.*, 
               (SELECT COUNT(*) FROM parking_slots ps WHERE ps.parking_lot_id = pl.id AND ps.is_available = 1) as available_slots_count,
               (SELECT image_path FROM parking_lot_images WHERE parking_lot_id = pl.id AND is_primary = 1 LIMIT 1) as primary_image
        FROM parking_lots pl 
        WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (pl.name LIKE ? OR pl.address LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($rating_min)) {
    $sql .= " AND pl.rating >= ?";
    $params[] = $rating_min;
}

$sql .= " ORDER BY pl.rating DESC, pl.price_per_hour ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$parking_lots = $stmt->fetchAll();

$notification_stmt = $pdo->prepare("SELECT COUNT(*) as notification_count FROM notifications WHERE user_id = ? AND is_read = 0");
$notification_stmt->execute([$driver_id]);
$unread_notifications = $notification_stmt->fetch()['notification_count'];

$page_title = "Find Parking - Parke";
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
        --dark: #1e293b;
        --light: #f8fafc;
        --gray: #64748b;
        --glass: rgba(255, 255, 255, 0.1);
        --shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        --transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
    }

    .container {
        max-width: 1400px;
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

    .search-filters {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        padding: 2.5rem;
        border-radius: 20px;
        box-shadow: var(--shadow);
        margin-bottom: 2rem;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .filter-form {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .filter-group label {
        font-weight: 600;
        color: var(--dark);
        font-size: 0.95rem;
    }

    .filter-group input,
    .filter-group select {
        padding: 14px 16px;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        font-size: 1rem;
        transition: var(--transition);
        background: white;
    }

    .filter-group input:focus,
    .filter-group select:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
    }

    .filter-actions {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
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

    .btn-secondary {
        background: var(--gray);
        box-shadow: 0 4px 15px rgba(100, 116, 139, 0.3);
    }

    .btn-secondary:hover {
        background: #475569;
        box-shadow: 0 6px 20px rgba(100, 116, 139, 0.4);
    }

    .results-info {
        background: white;
        padding: 1.5rem;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        margin-bottom: 2rem;
        border-left: 4px solid var(--primary);
    }

    .results-info p {
        font-weight: 600;
        color: var(--dark);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .parking-card {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-radius: 20px;
        box-shadow: var(--shadow);
        margin-bottom: 2rem;
        overflow: hidden;
        display: flex;
        border: 1px solid rgba(255, 255, 255, 0.2);
        transition: var(--transition);
        position: relative;
    }

    .parking-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 20px 40px rgba(0,0,0,0.15);
    }

    .parking-image {
        position: relative;
        width: 350px;
        min-width: 350px;
        overflow: hidden;
    }

    .parking-img {
        width: 100%;
        height: 250px;
        object-fit: cover;
        transition: transform 0.5s ease;
    }

    .parking-card:hover .parking-img {
        transform: scale(1.1);
    }

    .no-image {
        width: 100%;
        height: 250px;
        background: linear-gradient(135deg, #f8fafc, #e2e8f0);
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        color: var(--gray);
        font-size: 3.5rem;
    }

    .no-image span {
        font-size: 1rem;
        margin-top: 0.5rem;
        font-weight: 500;
    }

    .image-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: linear-gradient(to bottom, transparent 60%, rgba(0,0,0,0.8));
        display: flex;
        justify-content: center;
        align-items: flex-end;
        padding: 1.5rem;
        opacity: 0;
        transition: opacity 0.3s;
    }

    .parking-image:hover .image-overlay {
        opacity: 1;
    }

    .view-images-btn {
        background: var(--primary);
        color: white;
        border: none;
        padding: 12px 24px;
        border-radius: 25px;
        cursor: pointer;
        font-size: 1rem;
        font-weight: 600;
        transition: var(--transition);
        display: flex;
        align-items: center;
        gap: 0.5rem;
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
    }

    .view-images-btn:hover {
        background: var(--primary-dark);
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(0,0,0,0.3);
    }

    .parking-content {
        flex: 1;
        padding: 2rem;
        display: flex;
        flex-direction: column;
    }

    .parking-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 1.5rem;
    }

    .parking-header h3 {
        margin: 0;
        color: var(--dark);
        flex: 1;
        margin-right: 1.5rem;
        font-size: 1.5rem;
        font-weight: 700;
        line-height: 1.3;
    }

    .parking-rating {
        background: linear-gradient(135deg, #ffd700, #ffed4e);
        color: #333;
        padding: 0.75rem 1.25rem;
        border-radius: 25px;
        font-weight: 700;
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        box-shadow: 0 2px 10px rgba(255, 215, 0, 0.3);
    }

    .parking-details {
        flex: 1;
        margin-bottom: 2rem;
    }

    .parking-details p {
        margin-bottom: 1rem;
        color: var(--gray);
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        font-size: 1.05rem;
    }

    .parking-details strong {
        color: var(--dark);
        min-width: 140px;
        font-weight: 600;
    }

    .parking-actions {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .parking-actions .btn {
        padding: 12px 24px;
        font-size: 0.95rem;
    }

    .image-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.95);
        backdrop-filter: blur(5px);
        z-index: 1000;
        justify-content: center;
        align-items: center;
        animation: fadeIn 0.3s ease;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    .modal-content {
        background: white;
        border-radius: 20px;
        max-width: 90%;
        max-height: 90%;
        width: 900px;
        overflow: hidden;
        box-shadow: 0 25px 50px rgba(0,0,0,0.3);
        animation: slideUp 0.4s ease;
    }

    @keyframes slideUp {
        from { 
            opacity: 0;
            transform: translateY(50px);
        }
        to { 
            opacity: 1;
            transform: translateY(0);
        }
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1.5rem 2rem;
        border-bottom: 1px solid #f1f5f9;
        background: white;
    }

    .modal-header h3 {
        margin: 0;
        color: var(--dark);
        font-size: 1.4rem;
        font-weight: 700;
    }

    .close-modal {
        background: none;
        border: none;
        font-size: 2rem;
        cursor: pointer;
        color: var(--gray);
        padding: 0;
        width: 45px;
        height: 45px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        transition: var(--transition);
    }

    .close-modal:hover {
        color: var(--dark);
        background: #f1f5f9;
    }

    .modal-body {
        padding: 0;
    }

    .image-gallery {
        display: flex;
        flex-direction: column;
        height: 550px;
    }

    .main-image {
        flex: 1;
        display: flex;
        justify-content: center;
        align-items: center;
        background: #f8fafc;
        overflow: hidden;
        padding: 1rem;
    }

    .main-image img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }

    .image-thumbnails {
        display: flex;
        gap: 0.75rem;
        padding: 1.5rem;
        background: white;
        border-top: 1px solid #f1f5f9;
        overflow-x: auto;
    }

    .thumbnail {
        width: 90px;
        height: 70px;
        object-fit: cover;
        border: 3px solid transparent;
        border-radius: 8px;
        cursor: pointer;
        transition: var(--transition);
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    .thumbnail:hover,
    .thumbnail.active {
        border-color: var(--primary);
        transform: scale(1.05);
    }

    .no-results {
        text-align: center;
        padding: 4rem 2rem;
        background: white;
        border-radius: 20px;
        box-shadow: var(--shadow);
        border: 2px dashed #e2e8f0;
    }

    .no-results h3 {
        font-size: 1.8rem;
        color: var(--dark);
        margin-bottom: 1rem;
        font-weight: 700;
    }

    .no-results p {
        color: var(--gray);
        font-size: 1.1rem;
        margin-bottom: 2rem;
    }

    .no-results a {
        color: var(--primary);
        text-decoration: none;
        font-weight: 600;
        transition: var(--transition);
    }

    .no-results a:hover {
        color: var(--primary-dark);
        text-decoration: underline;
    }

    @media (max-width: 1024px) {
        .parking-image {
            width: 300px;
            min-width: 300px;
        }
        
        .parking-img,
        .no-image {
            height: 220px;
        }
    }

    @media (max-width: 768px) {
        .container {
            padding: 0 1rem;
            margin: 1rem auto;
        }
        
        h1 {
            font-size: 2rem;
        }
        
        .search-filters {
            padding: 1.5rem;
        }
        
        .filter-grid {
            grid-template-columns: 1fr;
        }
        
        .filter-actions {
            flex-direction: column;
        }
        
        .parking-card {
            flex-direction: column;
        }
        
        .parking-image {
            width: 100%;
            min-width: auto;
        }
        
        .parking-img,
        .no-image {
            height: 200px;
        }
        
        .parking-content {
            padding: 1.5rem;
        }
        
        .parking-header {
            flex-direction: column;
            gap: 1rem;
        }
        
        .parking-header h3 {
            margin-right: 0;
        }
        
        .modal-content {
            max-width: 95%;
            max-height: 95%;
        }
        
        .image-gallery {
            height: 450px;
        }
        
        .thumbnail {
            width: 70px;
            height: 55px;
        }
    }

    @media (max-width: 480px) {
        .parking-actions {
            flex-direction: column;
        }
        
        .parking-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .parking-details p {
            flex-direction: column;
            gap: 0.25rem;
        }
        
        .parking-details strong {
            min-width: auto;
        }
        
        .image-thumbnails {
            padding: 1rem;
        }
        
        .thumbnail {
            width: 60px;
            height: 45px;
        }
    }
</style>

<div class="container">
    <h1>Find Parking</h1>
    
    <div class="search-filters">
        <form method="GET" class="filter-form">
            <div class="filter-grid">
                <div class="filter-group">
                    <label>Search</label>
                    <input type="text" name="search" placeholder="Name or address..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                
                <div class="filter-group">
                    <label>Min Rating</label>
                    <select name="rating_min">
                        <option value="">Any Rating</option>
                        <option value="4" <?php echo $rating_min == '4' ? 'selected' : ''; ?>>4+ ⭐</option>
                        <option value="3" <?php echo $rating_min == '3' ? 'selected' : ''; ?>>3+ ⭐</option>
                        <option value="2" <?php echo $rating_min == '2' ? 'selected' : ''; ?>>2+ ⭐</option>
                    </select>
                </div>
            </div>
            
            <div class="filter-actions">
                <button type="submit" class="btn">Apply Filters</button>
                <a href="find_parking.php" class="btn btn-secondary">Clear All</a>
            </div>
        </form>
    </div>

    <div class="results-info">
        <p>Found <?php echo count($parking_lots); ?> parking lot(s)</p>
    </div>

    <div class="parking-list">
        <?php if (count($parking_lots) > 0): ?>
            <?php foreach ($parking_lots as $lot): ?>
                <div class="parking-card">
                    <div class="parking-image">
                        <?php if (!empty($lot['primary_image'])): ?>
                            <img src="<?php echo htmlspecialchars($lot['primary_image']); ?>" 
                                 alt="<?php echo htmlspecialchars($lot['name']); ?>" 
                                 class="parking-img"
                                 onerror="this.src='default_parking.jpg'">
                        <?php else: ?>
                            <div class="no-image">
                                🅿️
                                <span>No Image Available</span>
                            </div>
                        <?php endif; ?>
                        <div class="image-overlay">
                            <button class="view-images-btn" onclick="viewParkingImages(<?php echo $lot['id']; ?>)">
                                📷 View Images
                            </button>
                        </div>
                    </div>
                    
                    <div class="parking-content">
                        <div class="parking-header">
                            <h3><?php echo htmlspecialchars($lot['name']); ?></h3>
                            <div class="parking-rating">
                                ⭐ <?php echo number_format($lot['rating'], 1); ?>
                            </div>
                        </div>
                        
                        <div class="parking-details">
                            <p><strong>📍 Address:</strong> <?php echo htmlspecialchars($lot['address']); ?></p>
                            <p><strong>🅿️ Available Slots:</strong> <?php echo $lot['available_slots_count']; ?> slots</p>
                            <p><strong>💰 Price:</strong> UGX <?php echo number_format($lot['price_per_hour'], 2); ?>/hour</p>
                            
                            <?php if ($lot['amenities']): ?>
                                <p><strong>🎯 Amenities:</strong> <?php echo htmlspecialchars($lot['amenities']); ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="parking-actions">
                            <a href="parking_details.php?lot_id=<?php echo $lot['id']; ?>" class="btn btn-secondary">View Details</a>
                            <a href="reserve_parking.php?lot_id=<?php echo $lot['id']; ?>" class="btn">Reserve Now</a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="no-results">
                <h3>No parking lots found</h3>
                <p>Try adjusting your search filters or <a href="find_parking.php">browse all parking lots</a>.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<div id="imageModal" class="image-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Parking Lot Images</h3>
            <button class="close-modal">&times;</button>
        </div>
        <div class="modal-body">
            <div class="image-gallery">
                <div class="main-image">
                    <img id="mainGalleryImage" src="" alt="Parking lot image">
                </div>
                <div class="image-thumbnails" id="imageThumbnails">
                </div>
            </div>
        </div>
    </div>
</div>


<script>
function viewParkingImages(parkingLotId) {
    
    const modal = document.getElementById('imageModal');
    const mainImage = document.getElementById('mainGalleryImage');
    const thumbnailsContainer = document.getElementById('imageThumbnails');
    

    mainImage.src = images[0];
    
    thumbnailsContainer.innerHTML = '';
    images.forEach((image, index) => {
        const thumbnail = document.createElement('img');
        thumbnail.src = image;
        thumbnail.alt = `Parking image ${index + 1}`;
        thumbnail.className = 'thumbnail' + (index === 0 ? ' active' : '');
        thumbnail.onclick = () => {
            mainImage.src = image;
            document.querySelectorAll('.thumbnail').forEach(thumb => thumb.classList.remove('active'));
            thumbnail.classList.add('active');
        };
        thumbnailsContainer.appendChild(thumbnail);
    });
    
    modal.style.display = 'flex';
}

document.querySelector('.close-modal').addEventListener('click', function() {
    document.getElementById('imageModal').style.display = 'none';
});

document.getElementById('imageModal').addEventListener('click', function(e) {
    if (e.target === this) {
        this.style.display = 'none';
    }
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('imageModal').style.display = 'none';
    }
});
</script>

</body>
</html>