<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Get payment settings from config.php
$payment_settings = getPaymentSettings();
$service_fee_amount = $payment_settings['service_fee_amount'];
$service_fee_enabled = $payment_settings['service_fee_enabled'];

$hostel_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get hostel details
$hostel_stmt = $conn->prepare("SELECT * FROM hostels WHERE id = ? AND is_active = 1");
$hostel_stmt->bind_param("i", $hostel_id);
$hostel_stmt->execute();
$hostel = $hostel_stmt->get_result()->fetch_assoc();
$hostel_stmt->close();

if (!$hostel) {
    header("Location: hostels.php");
    exit();
}

// ===== FIXED: Get available rooms for this hostel - respect is_available flag =====
$rooms_stmt = $conn->prepare("
    SELECT 
        r.*,
        COALESCE(r.capacity, 1) as max_capacity,
        COALESCE(
            (SELECT COUNT(*) FROM occupants o 
             WHERE o.room_id = r.id 
             AND o.status IN ('active', 'approved', 'confirmed')), 
            0
        ) as current_occupants,
        (COALESCE(r.capacity, 1) - COALESCE(
            (SELECT COUNT(*) FROM occupants o 
             WHERE o.room_id = r.id 
             AND o.status IN ('active', 'approved', 'confirmed')), 
            0
        )) as available_spots
    FROM rooms r
    WHERE r.hostel_id = ? 
        AND r.is_active = 1 
        AND r.is_available = 1    -- <-- THIS LINE HIDES UNAVAILABLE ROOMS
    ORDER BY 
        CASE 
            WHEN r.room_number REGEXP '^[0-9]+$' THEN CAST(r.room_number AS UNSIGNED)
            ELSE 999999
        END, r.room_number
");
$rooms_stmt->bind_param("i", $hostel_id);
$rooms_stmt->execute();
$rooms_result = $rooms_stmt->get_result();
$rooms = [];
while ($row = $rooms_result->fetch_assoc()) {
    $rooms[] = $row;
}
$rooms_stmt->close();

// ... rest of the code remains exactly the same ...
// (all other PHP code, functions, and HTML below is unchanged)

// Check if user has already paid service fee
$user_stmt = $conn->prepare("SELECT id, service_fee_paid, service_fee_code FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

$service_fee_paid = $user['service_fee_paid'] ?? 0;
$service_fee_code = $user['service_fee_code'] ?? '';

// Check if user already has an active OR pending booking
$existing_booking_stmt = $conn->prepare("
    SELECT id, status FROM occupants 
    WHERE user_id = ? AND status IN ('pending', 'active')
    LIMIT 1
");
$existing_booking_stmt->bind_param("i", $user_id);
$existing_booking_stmt->execute();
$existing_booking = $existing_booking_stmt->get_result()->fetch_assoc();
$existing_booking_stmt->close();

$has_existing_booking = ($existing_booking !== null);
$existing_booking_status = $has_existing_booking ? $existing_booking['status'] : '';

// Decode amenities
$amenities = [];
if (!empty($hostel['amenities'])) {
    if (is_string($hostel['amenities']) && strpos($hostel['amenities'], '[') === 0) {
        $amenities = json_decode($hostel['amenities'], true);
        if (!is_array($amenities)) {
            $amenities = [];
        }
    } elseif (is_string($hostel['amenities'])) {
        $amenities = explode(',', $hostel['amenities']);
    }
}

if (is_array($amenities) && !empty($amenities)) {
    $amenities = array_map(function($item) {
        return trim($item, '"\' ');
    }, $amenities);
} else {
    $amenities = [];
}

// Collect all hostel images for gallery
$hostel_images = [];

if (!empty($hostel['image_url']) && file_exists($hostel['image_url'])) {
    $hostel_images[] = [
        'url' => $hostel['image_url'],
        'caption' => $hostel['name'] . ' - Main Image'
    ];
}

if (!empty($hostel['images'])) {
    $images_array = json_decode($hostel['images'], true);
    if (is_array($images_array)) {
        foreach ($images_array as $img) {
            if (!empty($img) && file_exists($img)) {
                $is_duplicate = false;
                foreach ($hostel_images as $existing) {
                    if ($existing['url'] === $img) {
                        $is_duplicate = true;
                        break;
                    }
                }
                if (!$is_duplicate) {
                    $hostel_images[] = [
                        'url' => $img,
                        'caption' => $hostel['name'] . ' - Additional Image'
                    ];
                }
            }
        }
    }
}

if (empty($hostel_images) && !empty($hostel['featured_image']) && file_exists($hostel['featured_image'])) {
    $hostel_images[] = [
        'url' => $hostel['featured_image'],
        'caption' => $hostel['name'] . ' - Featured Image'
    ];
}

// Room types mapping
$room_type_display = [
    '1_in_room' => '1 in a room',
    '2_in_room' => '2 in a room',
    '3_in_room' => '3 in a room',
    '4_in_room' => '4 in a room',
    '5_in_room' => '5 in a room',
    '6_in_room' => '6 in a room',
    '8_in_room' => '8 in a room',
    '10_in_room' => '10 in a room',
    'single' => '1 in a room',
    'double' => '2 in a room',
    'triple' => '3 in a room',
    'quad' => '4 in a room'
];

function displayRoomType($type) {
    $display = [
        '1_in_room' => '1 in a room',
        '2_in_room' => '2 in a room',
        '3_in_room' => '3 in a room',
        '4_in_room' => '4 in a room',
        '5_in_room' => '5 in a room',
        '6_in_room' => '6 in a room',
        '8_in_room' => '8 in a room',
        '10_in_room' => '10 in a room',
        'single' => '1 in a room',
        'double' => '2 in a room',
        'triple' => '3 in a room',
        'quad' => '4 in a room'
    ];
    return $display[$type] ?? ucfirst(str_replace('_', ' ', $type));
}

$bed_sizes = [
    'single' => 'Single Bed (90x190cm)',
    'double' => 'Double Bed (140x190cm)',
    'queen' => 'Queen Bed (160x200cm)',
    'king' => 'King Bed (180x200cm)',
    'bunk' => 'Bunk Bed'
];

$floor_levels = [
    'ground' => 'Ground Floor',
    'first' => 'First Floor',
    'second' => 'Second Floor',
    'third' => 'Third Floor',
    'fourth' => 'Fourth Floor',
    'fifth' => 'Fifth Floor',
    'basement' => 'Basement'
];

$view_types = [
    'city' => 'City View',
    'garden' => 'Garden View',
    'pool' => 'Pool View',
    'mountain' => 'Mountain View',
    'courtyard' => 'Courtyard View',
    'street' => 'Street View'
];

// Rules PDF check
$rules_pdf = !empty($hostel['rules_regulations']) ? $hostel['rules_regulations'] : null;
$rules_text = !empty($hostel['rules_regulations_text']) ? $hostel['rules_regulations_text'] : null;
$pdf_exists = false;

if ($rules_pdf) {
    $paths_to_check = [
        $rules_pdf,
        __DIR__ . '/' . $rules_pdf,
        $_SERVER['DOCUMENT_ROOT'] . '/' . $rules_pdf,
        $_SERVER['DOCUMENT_ROOT'] . '/HostelConnect/' . $rules_pdf,
        'uploads/rules/' . basename($rules_pdf)
    ];
    
    foreach ($paths_to_check as $path) {
        if (file_exists($path)) {
            $pdf_exists = true;
            $rules_pdf = $path;
            break;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title><?php echo htmlspecialchars($hostel['name']); ?> - Hostel Connect</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --primary-blue-light: #3b82f6;
            --primary-orange: #f97316;
            --primary-orange-light: #fb923c;
            --white: #ffffff;
            --bg-primary: #f8fafc;
            --bg-secondary: #ffffff;
            --text-primary: #1e293b;
            --text-secondary: #475569;
            --border-color: #e2e8f0;
            --card-bg: #ffffff;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --info: #3b82f6;
        }

        [data-theme="dark"] {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --border-color: #334155;
            --card-bg: #1e293b;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.3);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.3);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.3);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            transition: background 0.3s ease, color 0.3s ease;
        }

        /* Navbar */
        .navbar-custom {
            background: var(--bg-secondary);
            box-shadow: var(--shadow-sm);
            padding: 0.75rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
            border-bottom: 1px solid var(--border-color);
        }

        .navbar-brand {
            font-weight: 800;
            font-size: 1.5rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .navbar-brand i {
            background: none;
            -webkit-background-clip: unset;
            color: #3b82f6;
        }

        .nav-link-custom {
            color: var(--text-secondary);
            font-weight: 500;
            border-radius: 50px;
            transition: all 0.3s;
        }

        .nav-link-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .theme-toggle {
            background: none;
            border: none;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.3s;
            color: var(--text-secondary);
        }

        .theme-toggle:hover {
            background: var(--bg-primary);
            color: var(--primary-orange);
        }

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Back Link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-orange);
            text-decoration: none;
            margin-bottom: 1.5rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .back-link:hover {
            color: var(--primary-blue);
            transform: translateX(-5px);
        }

        /* Hostel Card */
        .hostel-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
            margin-bottom: 2rem;
        }

        /* Image Gallery */
        .main-image {
            height: 450px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            cursor: pointer;
            overflow: hidden;
        }

        .main-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }

        .main-image:hover img {
            transform: scale(1.05);
        }

        .zoom-icon {
            position: absolute;
            bottom: 20px;
            right: 20px;
            background: rgba(0,0,0,0.6);
            color: white;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
            opacity: 0;
        }

        .main-image:hover .zoom-icon {
            opacity: 1;
        }

        .thumbnail-gallery {
            display: flex;
            gap: 10px;
            padding: 1rem;
            background: var(--bg-primary);
            overflow-x: auto;
        }

        .thumbnail {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 0.75rem;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s;
        }

        .thumbnail:hover {
            transform: scale(1.05);
            border-color: var(--primary-orange);
        }

        /* Hostel Info */
        .hostel-info {
            padding: 1.5rem;
        }

        .hostel-name {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .hostel-location {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }

        .hostel-description {
            color: var(--text-secondary);
            line-height: 1.7;
            margin-bottom: 1.5rem;
        }

        /* Amenities */
        .amenities-section {
            background: var(--bg-primary);
            padding: 1rem;
            border-radius: 1rem;
            margin-bottom: 1.5rem;
        }

        .amenities-title {
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--text-primary);
        }

        .amenities-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .amenity-tag {
            background: var(--card-bg);
            padding: 0.3rem 0.8rem;
            border-radius: 50px;
            font-size: 0.8rem;
            color: var(--primary-orange);
            border: 1px solid var(--primary-orange);
        }

        /* Rules Section */
        .rules-section {
            background: linear-gradient(135deg, rgba(249,115,22,0.1), rgba(251,146,60,0.05));
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--primary-orange);
        }

        .rules-title {
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--primary-orange);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .rules-content {
            font-size: 0.9rem;
            line-height: 1.6;
            color: var(--text-secondary);
        }

        .rules-text-collapsible {
            max-height: 200px;
            overflow: hidden;
            transition: max-height 0.4s ease;
        }

        .rules-text-collapsible.expanded {
            max-height: 2000px;
        }

        .read-more-btn {
            background: var(--primary-orange);
            color: white;
            border: none;
            padding: 0.4rem 1rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 500;
            cursor: pointer;
            margin-top: 0.75rem;
            transition: all 0.3s;
        }

        .read-more-btn:hover {
            background: var(--primary-blue);
            transform: translateY(-2px);
        }

        /* Rooms Section */
        .rooms-section {
            margin-top: 1rem;
        }

        .section-title {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            color: var(--text-primary);
        }

        .service-fee-badge {
            background: var(--success);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 50px;
            font-size: 0.8rem;
        }

        /* Room Cards */
        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 1.5rem;
        }

        .room-card {
            background: var(--card-bg);
            border-radius: 1.25rem;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }

        .room-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .room-image {
            height: 200px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            cursor: pointer;
            overflow: hidden;
        }

        .room-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .room-image i {
            font-size: 3rem;
            color: rgba(255,255,255,0.5);
        }

        .room-info {
            padding: 1.25rem;
        }

        .room-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 0.5rem;
        }

        .room-number {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary-blue);
        }

        .room-type {
            background: var(--bg-primary);
            padding: 0.2rem 0.7rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 500;
        }

        .availability-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.2rem 0.7rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .availability-available {
            background: rgba(16,185,129,0.15);
            color: var(--success);
        }

        .availability-limited {
            background: rgba(245,158,11,0.15);
            color: var(--warning);
        }

        .availability-full {
            background: rgba(239,68,68,0.15);
            color: var(--danger);
        }

        .room-details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.5rem;
            margin: 0.75rem 0;
            padding: 0.75rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
        }

        .room-detail-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.75rem;
            color: var(--text-secondary);
        }

        .room-detail-item i {
            width: 20px;
            color: var(--primary-orange);
        }

        .room-features-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 0.75rem 0;
        }

        .feature-badge {
            background: rgba(249,115,22,0.1);
            padding: 0.2rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            color: var(--primary-orange);
        }

        .room-price {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--success);
            margin: 0.75rem 0;
        }

        .room-description {
            font-size: 0.8rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        /* Buttons */
        .btn-custom {
            display: block;
            width: 100%;
            padding: 0.7rem;
            text-align: center;
            text-decoration: none;
            border-radius: 0.75rem;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .btn-disabled {
            background: var(--text-secondary);
            color: white;
            cursor: not-allowed;
            opacity: 0.6;
        }

        .btn-outline-custom {
            background: transparent;
            border: 2px solid var(--border-color);
            color: var(--text-secondary);
        }

        .btn-outline-custom:hover {
            border-color: var(--primary-orange);
            color: var(--primary-orange);
        }

        /* Notices */
        .notice {
            padding: 1rem;
            border-radius: 1rem;
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .notice-danger {
            background: rgba(239,68,68,0.1);
            border-left: 4px solid var(--danger);
            color: var(--danger);
        }

        .notice-warning {
            background: rgba(245,158,11,0.1);
            border-left: 4px solid var(--warning);
            color: var(--warning);
        }

        .notice-info {
            background: rgba(59,130,246,0.1);
            border-left: 4px solid var(--info);
            color: var(--info);
        }

        /* Modal */
        .modal-custom {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(5px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal-custom.active { display: flex; }

        .modal-content-custom {
            background: var(--card-bg);
            border-radius: 1.5rem;
            padding: 2rem;
            max-width: 450px;
            width: 90%;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        .modal-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--warning);
        }

        /* Lightbox */
        .lightbox {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.95);
            z-index: 3000;
            cursor: pointer;
            align-items: center;
            justify-content: center;
        }

        .lightbox.active { display: flex; }

        .lightbox img {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
        }

        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 30px;
            font-size: 40px;
            color: white;
            cursor: pointer;
            transition: all 0.3s;
        }

        .lightbox-close:hover {
            color: var(--danger);
            transform: scale(1.2);
        }

        .lightbox-prev, .lightbox-next {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(0,0,0,0.6);
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 1.5rem;
        }

        .lightbox-prev { left: 20px; }
        .lightbox-next { right: 20px; }

        .lightbox-prev:hover, .lightbox-next:hover {
            background: var(--primary-orange);
            transform: translateY(-50%) scale(1.1);
        }

        .lightbox-caption {
            position: absolute;
            bottom: 20px;
            left: 0;
            right: 0;
            text-align: center;
            color: white;
            font-size: 0.9rem;
            background: rgba(0,0,0,0.7);
            padding: 10px;
            margin: 0 auto;
            width: fit-content;
            border-radius: 8px;
        }

        /* Toast */
        .toast-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1100;
        }

        .toast-custom {
            background: var(--card-bg);
            padding: 1rem 1.5rem;
            border-radius: 1rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
            transform: translateX(400px);
            transition: transform 0.3s ease;
            border: 1px solid var(--border-color);
            color: var(--text-primary);
        }

        .toast-custom.show { transform: translateX(0); }
        .toast-custom.success { border-left: 4px solid var(--success); }
        .toast-custom.error { border-left: 4px solid var(--danger); }

        /* Responsive */
        @media (max-width: 768px) {
            .main-image { height: 250px; }
            .rooms-grid { grid-template-columns: 1fr; }
            .hostel-name { font-size: 1.4rem; }
            .room-details-grid { grid-template-columns: 1fr; }
            .thumbnail { width: 60px; height: 60px; }
            .lightbox-prev, .lightbox-next {
                width: 40px;
                height: 40px;
                font-size: 1rem;
            }
            .lightbox-prev { left: 10px; }
            .lightbox-next { right: 10px; }
        }

        @media (max-width: 480px) {
            .main-container { padding: 1rem; }
            .hostel-info { padding: 1rem; }
        }
    </style>
</head>
<body>

<!-- Lightbox -->
<div id="lightbox" class="lightbox" onclick="closeLightbox()">
    <span class="lightbox-close" onclick="closeLightbox()">&times;</span>
    <div class="lightbox-prev" onclick="previousImage(event)">&#10094;</div>
    <div class="lightbox-next" onclick="nextImage(event)">&#10095;</div>
    <img id="lightboxImg" src="" alt="Full size image">
    <div class="lightbox-caption" id="lightboxCaption"></div>
</div>

<!-- Booking Modal -->
<div id="bookingModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-icon"><i class="fas fa-hand-holding-usd"></i></div>
        <h3 class="mb-2">Service Fee Required</h3>
        <p>You need to pay the one-time service fee of <strong>₵<?php echo number_format($service_fee_amount, 2); ?></strong> before you can book this room.</p>
        <p class="text-muted small">This fee gives you access to book any room on our platform.</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <a href="pay_service_fee.php" class="btn-custom btn-primary-custom" style="width: auto; padding: 0.5rem 1.5rem;">
                <i class="fas fa-credit-card me-2"></i> Pay Now
            </a>
            <button class="btn-custom btn-outline-custom" onclick="closeBookingModal()" style="width: auto; padding: 0.5rem 1.5rem;">Cancel</button>
        </div>
    </div>
</div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-icon"><i class="fas fa-sign-out-alt"></i></div>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn-custom btn-primary-custom" style="background: var(--danger);" onclick="confirmLogout()">Logout</button>
            <button class="btn-custom btn-outline-custom" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="student_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="student_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="hostels.php">
                        <i class="fas fa-building me-1"></i> Browse
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="my_rentals.php">
                        <i class="fas fa-file-contract me-1"></i> Bookings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="profile.php">
                        <i class="fas fa-user me-1"></i> Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="help.php">
                        <i class="fas fa-question-circle me-1"></i> Help
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-primary-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main class="main-container">
    <div class="container">
        <!-- Back Link -->
        <a href="hostels.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Hostels
        </a>

        <!-- Hostel Details Card -->
        <div class="hostel-card">
            <!-- Main Image -->
            <div class="main-image" onclick="openLightboxWithIndex(0)">
                <?php if (!empty($hostel_images[0]['url'])): ?>
                    <img src="<?php echo htmlspecialchars($hostel_images[0]['url']); ?>" alt="<?php echo htmlspecialchars($hostel['name']); ?>">
                <?php else: ?>
                    <i class="fas fa-building"></i>
                <?php endif; ?>
                <div class="zoom-icon"><i class="fas fa-search-plus"></i></div>
            </div>
            
            <!-- Thumbnail Gallery -->
            <?php if (count($hostel_images) > 1): ?>
            <div class="thumbnail-gallery">
                <?php foreach ($hostel_images as $index => $img): ?>
                    <img src="<?php echo htmlspecialchars($img['url']); ?>" 
                         class="thumbnail" 
                         onclick="event.stopPropagation(); openLightboxWithIndex(<?php echo $index; ?>)" 
                         alt="Thumbnail <?php echo $index + 1; ?>">
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <!-- Hostel Info -->
            <div class="hostel-info">
                <h1 class="hostel-name"><?php echo htmlspecialchars($hostel['name']); ?></h1>
                <div class="hostel-location">
                    <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($hostel['location']); ?>, <?php echo htmlspecialchars($hostel['city']); ?>
                </div>
                <div class="hostel-description">
                    <?php echo nl2br(htmlspecialchars($hostel['description'])); ?>
                </div>
                
                <!-- Amenities -->
                <?php if (!empty($amenities) && is_array($amenities)): ?>
                <div class="amenities-section">
                    <div class="amenities-title"><i class="fas fa-star me-2"></i> Amenities</div>
                    <div class="amenities-list">
                        <?php foreach ($amenities as $amenity): ?>
                            <?php if (!empty($amenity) && $amenity != '[]'): ?>
                                <span class="amenity-tag"><i class="fas fa-check me-1"></i> <?php echo htmlspecialchars($amenity); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Rules & Regulations -->
                <?php if ($pdf_exists): ?>
                <div class="rules-section">
                    <div class="rules-title">
                        <i class="fas fa-file-pdf"></i> Rules & Regulations
                    </div>
                    <div class="rules-content">
                        <a href="<?php echo htmlspecialchars($hostel['rules_regulations']); ?>" target="_blank" class="btn-custom btn-primary-custom" style="display: inline-block; width: auto; padding: 0.5rem 1rem;">
                            <i class="fas fa-download me-2"></i> Download PDF
                        </a>
                    </div>
                </div>
                <?php elseif ($rules_text): ?>
                <div class="rules-section">
                    <div class="rules-title">
                        <i class="fas fa-gavel"></i> Rules & Regulations
                    </div>
                    <div class="rules-content">
                        <div id="rulesCollapsible" class="rules-text-collapsible">
                            <?php echo nl2br(htmlspecialchars($rules_text)); ?>
                        </div>
                        <button id="readMoreBtn" class="read-more-btn">
                            <i class="fas fa-chevron-down me-1"></i> Read More
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Rooms Section -->
        <div class="rooms-section">
            <div class="section-title">
                <span><i class="fas fa-bed me-2"></i> Available Rooms (<?php echo count($rooms); ?>)</span>
                <?php if ($service_fee_paid): ?>
                    <span class="service-fee-badge"><i class="fas fa-check-circle me-1"></i> Service Fee Paid</span>
                <?php endif; ?>
            </div>
            
            <!-- Existing Booking Warning -->
            <?php if ($has_existing_booking): ?>
            <div class="notice notice-danger">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>You already have a <?php echo strtoupper($existing_booking_status); ?> booking!</strong>
                <?php if ($existing_booking_status == 'pending'): ?>
                    Please complete your payment and upload receipt before booking another room.
                <?php else: ?>
                    Please complete your current stay before booking another room.
                <?php endif; ?>
                <div class="mt-2">
                    <a href="my_rentals.php" class="btn-custom btn-primary-custom" style="display: inline-block; width: auto; padding: 0.4rem 1rem;">
                        <i class="fas fa-eye me-1"></i> View My Bookings
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if (count($rooms) > 0): ?>
            <div class="rooms-grid">
                <?php foreach ($rooms as $room): 
                    $room_features_list = [];
                    if (!empty($room['features'])) {
                        $room_features_list = explode(',', $room['features']);
                    }
                    
                    $available_spots = $room['available_spots'];
                    $max_capacity = $room['max_capacity'];
                    $current_occupants = $room['current_occupants'];
                    
                    if ($available_spots <= 0) {
                        $availability_class = 'availability-full';
                        $availability_text = 'Fully Booked';
                        $availability_icon = 'fa-times-circle';
                        $booking_disabled = true;
                    } elseif ($available_spots <= 2) {
                        $availability_class = 'availability-limited';
                        $availability_text = $available_spots . ' spot(s) left';
                        $availability_icon = 'fa-exclamation-triangle';
                        $booking_disabled = false;
                    } else {
                        $availability_class = 'availability-available';
                        $availability_text = $available_spots . ' spot(s) available';
                        $availability_icon = 'fa-check-circle';
                        $booking_disabled = false;
                    }
                ?>
                <div class="room-card">
                    <div class="room-image" onclick="openLightbox('<?php echo !empty($room['image_url']) && file_exists($room['image_url']) ? htmlspecialchars($room['image_url']) : ''; ?>', 'Room <?php echo htmlspecialchars($room['room_number']); ?> - <?php echo htmlspecialchars($hostel['name']); ?>')">
                        <?php if (!empty($room['image_url']) && file_exists($room['image_url'])): ?>
                            <img src="<?php echo htmlspecialchars($room['image_url']); ?>" alt="Room <?php echo htmlspecialchars($room['room_number']); ?>">
                        <?php else: ?>
                            <i class="fas fa-door-open"></i>
                        <?php endif; ?>
                    </div>
                    <div class="room-info">
                        <div class="room-header">
                            <div class="room-number">Room <?php echo htmlspecialchars($room['room_number']); ?></div>
                            <div class="room-type"><?php echo displayRoomType($room['room_type']); ?></div>
                        </div>
                        
                        <div class="mb-2">
                            <span class="availability-badge <?php echo $availability_class; ?>">
                                <i class="fas <?php echo $availability_icon; ?> me-1"></i> <?php echo $availability_text; ?>
                            </span>
                            <span class="small text-muted ms-2">
                                (<?php echo $current_occupants; ?>/<?php echo $max_capacity; ?> occupied)
                            </span>
                        </div>
                        
                        <div class="room-details-grid">
                            <div class="room-detail-item">
                                <i class="fas fa-users"></i>
                                <span>Max: <?php echo $max_capacity; ?> person(s)</span>
                            </div>
                            <?php if (!empty($room['bed_size']) && $room['bed_size'] != 'single'): ?>
                            <div class="room-detail-item">
                                <i class="fas fa-bed"></i>
                                <span><?php echo $bed_sizes[$room['bed_size']] ?? ucfirst($room['bed_size']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($room['floor_level'])): ?>
                            <div class="room-detail-item">
                                <i class="fas fa-layer-group"></i>
                                <span><?php echo $floor_levels[$room['floor_level']] ?? ucfirst($room['floor_level']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($room['room_size'])): ?>
                            <div class="room-detail-item">
                                <i class="fas fa-arrows-alt"></i>
                                <span><?php echo htmlspecialchars($room['room_size']); ?> sq ft</span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($room['view_type'])): ?>
                            <div class="room-detail-item">
                                <i class="fas fa-eye"></i>
                                <span><?php echo $view_types[$room['view_type']] ?? ucfirst($room['view_type']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="room-features-list">
                            <?php if ($room['has_window'] ?? false): ?>
                                <span class="feature-badge"><i class="fas fa-window-maximize me-1"></i> Window</span>
                            <?php endif; ?>
                            <?php if ($room['has_ac'] ?? false): ?>
                                <span class="feature-badge"><i class="fas fa-wind me-1"></i> AC</span>
                            <?php endif; ?>
                            <?php if ($room['has_heater'] ?? false): ?>
                                <span class="feature-badge"><i class="fas fa-fire me-1"></i> Heater</span>
                            <?php endif; ?>
                            <?php if ($room['has_attached_bath'] ?? false): ?>
                                <span class="feature-badge"><i class="fas fa-bath me-1"></i> Attached Bath</span>
                            <?php endif; ?>
                            <?php if ($room['has_balcony'] ?? false): ?>
                                <span class="feature-badge"><i class="fas fa-building me-1"></i> Balcony</span>
                            <?php endif; ?>
                            <?php foreach ($room_features_list as $feature): ?>
                                <?php if (!empty(trim($feature))): ?>
                                    <span class="feature-badge"><i class="fas fa-check-circle me-1"></i> <?php echo htmlspecialchars(trim($feature)); ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="room-price">
                            ₵<?php echo number_format($room['price_per_year'] ?? $hostel['price_per_year'], 2); ?>
                            <span class="small">/ year</span>
                        </div>
                        
                        <?php if (!empty($room['description'])): ?>
                            <div class="room-description">
                                <?php echo nl2br(htmlspecialchars($room['description'])); ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($has_existing_booking): ?>
                            <button class="btn-custom btn-disabled" onclick="alert('You already have a <?php echo $existing_booking_status; ?> booking. Complete it before booking another.')">
                                <i class="fas fa-ban me-2"></i> Already Have <?php echo ucfirst($existing_booking_status); ?> Booking
                            </button>
                        <?php elseif ($booking_disabled): ?>
                            <button class="btn-custom btn-disabled" onclick="alert('This room is fully booked. Please choose another room.')">
                                <i class="fas fa-times-circle me-2"></i> Fully Booked
                            </button>
                        <?php elseif (!$service_fee_paid && $service_fee_enabled): ?>
                            <button class="btn-custom btn-primary-custom" onclick="openBookingModal(<?php echo $room['id']; ?>, <?php echo $hostel_id; ?>)">
                                <i class="fas fa-key me-2"></i> Book This Room
                            </button>
                        <?php else: ?>
                            <a href="book_room.php?room_id=<?php echo $room['id']; ?>&hostel_id=<?php echo $hostel_id; ?>" class="btn-custom btn-primary-custom">
                                <i class="fas fa-key me-2"></i> Book This Room
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="notice notice-warning text-center">
                <i class="fas fa-bed fa-2x mb-2 d-block"></i>
                <h5>No Rooms Available</h5>
                <p>There are currently no available rooms in this hostel.</p>
                <a href="hostels.php" class="btn-custom btn-primary-custom" style="display: inline-block; width: auto; margin-top: 0.5rem;">
                    <i class="fas fa-search me-2"></i> Browse Other Hostels
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<script>
    let selectedRoomId = null;
    let selectedHostelId = null;
    let galleryImages = [];
    let currentImageIndex = 0;
    
    <?php
    $all_gallery_images = [];
    foreach ($hostel_images as $img) {
        $all_gallery_images[] = ['url' => $img['url'], 'caption' => $img['caption']];
    }
    foreach ($rooms as $room) {
        if (!empty($room['image_url']) && file_exists($room['image_url'])) {
            $is_dup = false;
            foreach ($all_gallery_images as $existing) {
                if ($existing['url'] === $room['image_url']) {
                    $is_dup = true;
                    break;
                }
            }
            if (!$is_dup) {
                $all_gallery_images[] = [
                    'url' => $room['image_url'],
                    'caption' => 'Room ' . $room['room_number'] . ' - ' . htmlspecialchars($hostel['name'])
                ];
            }
        }
    }
    ?>
    
    galleryImages = <?php echo json_encode($all_gallery_images); ?>;
    
    // Theme Management
    function setTheme(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('theme', 'dark');
            const icon = document.getElementById('themeIcon');
            if (icon) icon.className = 'fas fa-sun';
        } else {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('theme', 'light');
            const icon = document.getElementById('themeIcon');
            if (icon) icon.className = 'fas fa-moon';
        }
    }
    
    const savedTheme = localStorage.getItem('theme') || 'light';
    setTheme(savedTheme);
    
    const themeToggle = document.getElementById('themeToggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const currentTheme = localStorage.getItem('theme') || 'light';
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            setTheme(newTheme);
            showToast(newTheme === 'dark' ? 'Dark mode enabled' : 'Light mode enabled', 'success');
        });
    }
    
    // Lightbox Functions
    function openLightbox(imageUrl, caption) {
        if (!imageUrl) {
            showToast('No image available', 'error');
            return;
        }
        
        for (let i = 0; i < galleryImages.length; i++) {
            if (galleryImages[i].url === imageUrl) {
                currentImageIndex = i;
                break;
            }
        }
        
        const lightbox = document.getElementById('lightbox');
        const lightboxImg = document.getElementById('lightboxImg');
        const lightboxCaption = document.getElementById('lightboxCaption');
        
        lightboxImg.src = imageUrl;
        lightboxCaption.textContent = caption || 'Image';
        lightbox.classList.add('active');
        document.body.style.overflow = 'hidden';
        
        updateNavigationButtons();
    }
    
    function openLightboxWithIndex(index) {
        if (galleryImages.length === 0 || index >= galleryImages.length) {
            showToast('No image available', 'error');
            return;
        }
        
        currentImageIndex = index;
        const img = galleryImages[currentImageIndex];
        
        const lightbox = document.getElementById('lightbox');
        const lightboxImg = document.getElementById('lightboxImg');
        const lightboxCaption = document.getElementById('lightboxCaption');
        
        lightboxImg.src = img.url;
        lightboxCaption.textContent = img.caption || 'Hostel Image';
        lightbox.classList.add('active');
        document.body.style.overflow = 'hidden';
        
        updateNavigationButtons();
    }
    
    function updateNavigationButtons() {
        const prevBtn = document.querySelector('.lightbox-prev');
        const nextBtn = document.querySelector('.lightbox-next');
        if (prevBtn) prevBtn.style.display = galleryImages.length <= 1 ? 'none' : 'flex';
        if (nextBtn) nextBtn.style.display = galleryImages.length <= 1 ? 'none' : 'flex';
    }
    
    function closeLightbox() {
        const lightbox = document.getElementById('lightbox');
        lightbox.classList.remove('active');
        document.body.style.overflow = '';
    }
    
    function previousImage(event) {
        event.stopPropagation();
        if (galleryImages.length === 0) return;
        currentImageIndex--;
        if (currentImageIndex < 0) currentImageIndex = galleryImages.length - 1;
        const img = galleryImages[currentImageIndex];
        document.getElementById('lightboxImg').src = img.url;
        document.getElementById('lightboxCaption').textContent = img.caption;
    }
    
    function nextImage(event) {
        event.stopPropagation();
        if (galleryImages.length === 0) return;
        currentImageIndex++;
        if (currentImageIndex >= galleryImages.length) currentImageIndex = 0;
        const img = galleryImages[currentImageIndex];
        document.getElementById('lightboxImg').src = img.url;
        document.getElementById('lightboxCaption').textContent = img.caption;
    }
    
    // Booking Modal
    function openBookingModal(roomId, hostelId) {
        selectedRoomId = roomId;
        selectedHostelId = hostelId;
        document.getElementById('bookingModal').classList.add('active');
    }
    
    function closeBookingModal() {
        document.getElementById('bookingModal').classList.remove('active');
        selectedRoomId = null;
        selectedHostelId = null;
    }
    
    // Toast Notification
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast-custom ${type}`;
        toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i><div>${message}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }
    
    // Logout Functions
    function showLogoutModal(event) {
        event.preventDefault();
        document.getElementById('logoutModal').classList.add('active');
    }
    
    function closeLogoutModal() {
        document.getElementById('logoutModal').classList.remove('active');
    }
    
    function confirmLogout() {
        window.location.href = 'logout.php';
    }
    
    // Keyboard Navigation
    document.addEventListener('keydown', function(e) {
        const lightbox = document.getElementById('lightbox');
        if (lightbox.classList.contains('active')) {
            if (e.key === 'Escape') closeLightbox();
            else if (e.key === 'ArrowLeft') previousImage(e);
            else if (e.key === 'ArrowRight') nextImage(e);
        }
        if (e.key === 'Escape') {
            closeBookingModal();
            closeLogoutModal();
        }
    });
    
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        const bookingModal = document.getElementById('bookingModal');
        const lightbox = document.getElementById('lightbox');
        if (event.target == modal) closeLogoutModal();
        if (event.target == bookingModal) closeBookingModal();
        if (event.target == lightbox) closeLightbox();
    }
    
    // Read More Toggle
    document.addEventListener('DOMContentLoaded', function() {
        const rulesDiv = document.getElementById('rulesCollapsible');
        const readMoreBtn = document.getElementById('readMoreBtn');
        
        if (rulesDiv && readMoreBtn) {
            rulesDiv.classList.remove('expanded');
            readMoreBtn.innerHTML = '<i class="fas fa-chevron-down me-1"></i> Read More';
            
            readMoreBtn.addEventListener('click', function() {
                if (rulesDiv.classList.contains('expanded')) {
                    rulesDiv.classList.remove('expanded');
                    readMoreBtn.innerHTML = '<i class="fas fa-chevron-down me-1"></i> Read More';
                } else {
                    rulesDiv.classList.add('expanded');
                    readMoreBtn.innerHTML = '<i class="fas fa-chevron-up me-1"></i> Read Less';
                }
            });
        }
    });
    
    <?php if (isset($_SESSION['success'])): ?>
    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
    <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
    showToast('<?php echo addslashes($_SESSION['error']); ?>', 'error');
    <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>