<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}
include 'config.php';
require_once 'room_availability_check.php';

// Ensure hostels table has allow_half_payment column
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS allow_half_payment TINYINT(1) NOT NULL DEFAULT 0");

// Ensure occupants table has all required columns
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_amount DECIMAL(10,2) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_balance DECIMAL(10,2) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid', 'partial', 'paid') DEFAULT 'unpaid'");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS check_in_date DATE NULL");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS check_out_date DATE NULL");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS status ENUM('pending', 'active', 'completed', 'cancelled') DEFAULT 'pending'");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS booking_reference VARCHAR(50) NULL");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS booking_expires_at DATETIME NULL");

$user_id = $_SESSION['user_id'];
$room_id = (int)$_GET['room_id'];
$hostel_id = (int)$_GET['hostel_id'];

$availability = new RoomAvailability($conn);

// Room types mapping for display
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

// Get room details
$room_stmt = $conn->prepare("
    SELECT r.*, h.name as hostel_name, h.location, h.city, h.allow_half_payment
    FROM rooms r 
    JOIN hostels h ON r.hostel_id = h.id 
    WHERE r.id = ? AND r.is_active = 1
");
$room_stmt->bind_param("i", $room_id);
$room_stmt->execute();
$room = $room_stmt->get_result()->fetch_assoc();
$room_stmt->close();

if (!$room) {
    header("Location: hostels.php");
    exit();
}

$allow_half_payment = (bool)($room['allow_half_payment'] ?? 0);
$error = '';
$room_check = $availability->checkAvailability($room_id, 1);

// Check if user already has a pending or active booking
$existing_stmt = $conn->prepare("
    SELECT id, status, receipt_uploaded 
    FROM occupants 
    WHERE user_id = ? AND room_id = ? AND status IN ('pending', 'active')
    LIMIT 1
");
$existing_stmt->bind_param("ii", $user_id, $room_id);
$existing_stmt->execute();
$existing_booking = $existing_stmt->get_result()->fetch_assoc();
$existing_stmt->close();

if ($existing_booking) {
    if ($existing_booking['status'] == 'pending') {
        $error = "You already have a PENDING booking for this room. Please upload your receipt or wait for verification.";
    } elseif ($existing_booking['status'] == 'active') {
        $error = "You already have an ACTIVE booking for this room.";
    }
}

// Check if user has any active booking in ANY hostel
$active_stmt = $conn->prepare("
    SELECT id, status, hostel_id, room_id 
    FROM occupants 
    WHERE user_id = ? AND status IN ('active', 'pending')
    LIMIT 1
");
$active_stmt->bind_param("i", $user_id);
$active_stmt->execute();
$has_active_booking = $active_stmt->get_result()->fetch_assoc();
$active_stmt->close();

if ($has_active_booking && empty($error)) {
    $error = "You already have an " . $has_active_booking['status'] . " booking. Please complete your current booking before booking another room.";
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_room']) && empty($error)) {
    $submitted_token = isset($_POST['lock_token']) ? $_POST['lock_token'] : '';
    
    if (empty($submitted_token) || !$availability->verifyLock($room_id, $user_id, $submitted_token)) {
        $error = "Your booking session has expired. Please start over.";
    } else {
        $check_in_date = isset($_POST['check_in_date']) ? $_POST['check_in_date'] : '';
        $payment_plan = isset($_POST['payment_plan']) ? $_POST['payment_plan'] : 'full';
        
        if (!$allow_half_payment && $payment_plan == 'half') {
            $payment_plan = 'full';
        }
        
        if (empty($check_in_date)) {
            $error = "Please select a check-in date.";
        } elseif ($check_in_date < date('Y-m-d')) {
            $error = "Check-in date cannot be in the past.";
        } else {
            // FINAL DUPLICATE CHECK - Prevents overbooking
            $final_check_stmt = $conn->prepare("
                SELECT id FROM occupants 
                WHERE user_id = ? AND status IN ('pending', 'active')
                LIMIT 1
            ");
            $final_check_stmt->bind_param("i", $user_id);
            $final_check_stmt->execute();
            $final_check = $final_check_stmt->get_result()->fetch_assoc();
            $final_check_stmt->close();
            
            if ($final_check) {
                $error = "A booking already exists. Please check your bookings.";
            } else {
                // FINAL AVAILABILITY CHECK - Prevents overbooking
                $final_availability = $availability->checkAvailability($room_id, 1);
                
                if (!$final_availability['available']) {
                    $error = "Sorry, the room became fully booked. Please try another room.";
                } else {
                    // START TRANSACTION - Ensures atomic operation
                    $conn->begin_transaction();
                    
                    try {
                        $room_price = $room['price_per_year'];
                        $balance = ($payment_plan == 'half') ? $room_price / 2 : $room_price;
                        $payment_status = ($payment_plan == 'half') ? 'partial' : 'unpaid';
                        $booking_reference = 'BK' . strtoupper(uniqid());
                        $expires_at = date('Y-m-d H:i:s', strtotime('+72 hours'));
                        
                        // Insert booking with pessimistic locking
                        $insert_stmt = $conn->prepare("
                            INSERT INTO occupants (
                                user_id, hostel_id, room_id, room_fee_amount, room_fee_balance, 
                                check_in_date, status, payment_status, booking_reference, 
                                booking_expires_at, created_at
                            ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, NOW())
                        ");
                        $insert_stmt->bind_param("iiiddssss", 
                            $user_id, $hostel_id, $room_id, $room_price, $balance, 
                            $check_in_date, $payment_status, $booking_reference, $expires_at
                        );
                        
                        if (!$insert_stmt->execute()) {
                            throw new Exception("Failed to create booking: " . $insert_stmt->error);
                        }
                        
                        $occupant_id = $insert_stmt->insert_id;
                        $insert_stmt->close();
                        
                        // Update room pending bookings count
                        $update_room_stmt = $conn->prepare("
                            UPDATE rooms 
                            SET pending_bookings = pending_bookings + 1,
                                is_available = CASE 
                                    WHEN (SELECT COUNT(*) FROM occupants 
                                          WHERE room_id = ? 
                                          AND status IN ('active', 'approved', 'confirmed')) >= capacity 
                                    THEN 0 
                                    ELSE 1 
                                END
                            WHERE id = ?
                        ");
                        $update_room_stmt->bind_param("ii", $room_id, $room_id);
                        if (!$update_room_stmt->execute()) {
                            throw new Exception("Failed to update room status: " . $update_room_stmt->error);
                        }
                        $update_room_stmt->close();
                        
                        // Commit transaction
                        $conn->commit();
                        
                        // Release the lock
                        $availability->releaseLock($room_id, $user_id);
                        
                        $_SESSION['success'] = "Booking created successfully! You have 72 hours to complete payment.";
                        header("Location: upload_receipt.php?id=" . $occupant_id);
                        exit();
                        
                    } catch (Exception $e) {
                        // Rollback on error
                        $conn->rollback();
                        $error = "Booking failed: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

// Create booking lock (30 minutes)
$lock = $availability->createBookingLock($room_id, $user_id, 30);
if (!$lock['success']) {
    $_SESSION['error'] = "Unable to process booking. Please try again.";
    header("Location: hostel_details.php?id=$hostel_id");
    exit();
}

$token_value = isset($lock['token']) ? $lock['token'] : '';
if (empty($token_value)) {
    $_SESSION['error'] = "Unable to create booking session. Please try again.";
    header("Location: hostel_details.php?id=$hostel_id");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Book Room - <?php echo htmlspecialchars($room['hostel_name']); ?></title>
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
            min-height: 100vh;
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

        .nav-link-custom:hover, .nav-link-custom.active {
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

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-orange);
            text-decoration: none;
            transition: all 0.3s;
            font-weight: 500;
        }

        .back-link:hover {
            color: var(--primary-blue);
            transform: translateX(-5px);
        }

        .main-container {
            padding: 1.5rem 1rem;
        }

        .booking-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            border: 1px solid var(--border-color);
            transition: all 0.3s;
            height: 100%;
        }

        .booking-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1rem 1.25rem;
            color: white;
        }

        .card-header-custom h2 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-body-custom {
            padding: 1.25rem;
        }

        .room-image {
            width: 100%;
            height: 200px;
            background: linear-gradient(135deg, rgba(30,58,138,0.1), rgba(59,130,246,0.1));
            border-radius: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin-bottom: 1rem;
        }

        .room-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .room-image i {
            font-size: 3rem;
            color: var(--text-secondary);
            opacity: 0.5;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 0.6rem 0;
            border-bottom: 1px solid var(--border-color);
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .detail-label {
            font-weight: 600;
            color: var(--text-secondary);
            font-size: 0.8rem;
        }

        .detail-value {
            color: var(--text-primary);
            font-weight: 500;
            font-size: 0.85rem;
        }

        .availability-badge {
            background: rgba(16,185,129,0.15);
            color: #10b981;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-label .required {
            color: var(--danger);
            margin-left: 0.25rem;
        }

        .form-control, .form-select {
            padding: 0.6rem 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 0.85rem;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
            outline: none;
        }

        .payment-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.75rem;
            margin-top: 0.5rem;
        }

        .payment-option {
            position: relative;
            cursor: pointer;
        }

        .payment-option input {
            position: absolute;
            opacity: 0;
            cursor: pointer;
        }

        .payment-option .option-card {
            padding: 1rem;
            border: 2px solid var(--border-color);
            border-radius: 1rem;
            text-align: center;
            transition: all 0.3s;
            background: var(--bg-primary);
        }

        .payment-option input:checked + .option-card {
            border-color: var(--primary-orange);
            background: rgba(249,115,22,0.05);
        }

        .payment-option .option-card i {
            font-size: 1.5rem;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
        }

        .payment-option .option-card .amount {
            font-weight: 700;
            color: var(--success);
            margin-top: 0.25rem;
            font-size: 1rem;
        }

        .btn-submit {
            width: 100%;
            padding: 0.75rem;
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,185,129,0.3);
        }

        .info-box {
            background: rgba(59,130,246,0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 1rem;
            font-size: 0.75rem;
            color: var(--info);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid var(--info);
        }

        .error-box {
            background: rgba(239,68,68,0.1);
            padding: 1rem;
            border-radius: 1rem;
            margin-bottom: 1rem;
            border-left: 3px solid var(--danger);
            color: var(--danger);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
        }

        .toast-container {
            position: fixed;
            top: 70px;
            right: 20px;
            z-index: 1100;
            max-width: 350px;
        }

        .toast-custom {
            background: var(--card-bg);
            border-left: 4px solid var(--success);
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            margin-bottom: 0.5rem;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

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
            padding: 1.5rem;
            max-width: 400px;
            width: 90%;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .booking-card { margin-bottom: 1rem; }
            .payment-options { grid-template-columns: 1fr; }
            .room-image { height: 160px; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }
    </style>
</head>
<body>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
        <i class="fas fa-sign-out-alt" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem; display: block;"></i>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn btn-danger" onclick="confirmLogout()">Logout</button>
            <button class="btn btn-secondary" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Navbar -->
<nav class="navbar-custom navbar navbar-expand-lg">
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
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-danger-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <a href="hostel_details.php?id=<?php echo $hostel_id; ?>" class="back-link mb-3 d-inline-flex">
            <i class="fas fa-arrow-left"></i> Back to Hostel Details
        </a>

        <?php if (!empty($error)): ?>
            <div class="error-box">
                <i class="fas fa-exclamation-circle fa-lg"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
            <div class="booking-card">
                <div class="card-body-custom text-center">
                    <a href="my_rentals.php" class="btn-submit" style="background: linear-gradient(135deg, #3b82f6, #1e3a8a); text-decoration: none;">
                        <i class="fas fa-eye"></i> View My Bookings
                    </a>
                </div>
            </div>
        <?php else: ?>
        
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="booking-card">
                    <div class="card-header-custom">
                        <h2><i class="fas fa-info-circle"></i> Room Details</h2>
                    </div>
                    <div class="card-body-custom">
                        <div class="room-image">
                            <?php if (!empty($room['image_url']) && file_exists($room['image_url'])): ?>
                                <img src="<?php echo htmlspecialchars($room['image_url']); ?>" alt="Room Image">
                            <?php else: ?>
                                <i class="fas fa-bed"></i>
                            <?php endif; ?>
                        </div>
                        
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-building"></i> Hostel</span>
                            <span class="detail-value"><?php echo htmlspecialchars($room['hostel_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-door-open"></i> Room Number</span>
                            <span class="detail-value"><?php echo htmlspecialchars($room['room_number']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-tag"></i> Room Type</span>
                            <span class="detail-value"><?php echo displayRoomType($room['room_type']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-users"></i> Capacity</span>
                            <span class="detail-value"><?php echo $room['capacity'] ?? 1; ?> person(s)</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-map-marker-alt"></i> Location</span>
                            <span class="detail-value"><?php echo htmlspecialchars($room['location']); ?>, <?php echo htmlspecialchars($room['city']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-money-bill-wave"></i> Price per Year</span>
                            <span class="detail-value"><strong class="text-success">₵<?php echo number_format($room['price_per_year'], 2); ?></strong></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-check-circle"></i> Availability</span>
                            <span class="detail-value">
                                <span class="availability-badge">
                                    <i class="fas fa-check"></i> <?php echo $room_check['available_spots']; ?> spot(s) available
                                </span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="booking-card">
                    <div class="card-header-custom">
                        <h2><i class="fas fa-key"></i> Complete Booking</h2>
                    </div>
                    <div class="card-body-custom">
                        <form method="POST" id="bookingForm">
                            <input type="hidden" name="lock_token" value="<?php echo htmlspecialchars($token_value); ?>">
                            
                            <div class="mb-3">
                                <label class="form-label">Check-in Date <span class="required">*</span></label>
                                <input type="date" name="check_in_date" id="checkInDate" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
                                <small class="text-muted">Select your preferred move-in date</small>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Payment Plan</label>
                                <div class="payment-options">
                                    <label class="payment-option">
                                        <input type="radio" name="payment_plan" value="full" checked>
                                        <div class="option-card">
                                            <i class="fas fa-credit-card"></i>
                                            <div>Full Payment</div>
                                            <div class="amount">₵<?php echo number_format($room['price_per_year'], 2); ?></div>
                                            <small>One-time payment</small>
                                        </div>
                                    </label>
                                    <?php if ($allow_half_payment): ?>
                                    <label class="payment-option">
                                        <input type="radio" name="payment_plan" value="half">
                                        <div class="option-card">
                                            <i class="fas fa-chart-line"></i>
                                            <div>Half Payment</div>
                                            <div class="amount">₵<?php echo number_format($room['price_per_year'] / 2, 2); ?></div>
                                            <small>Pay half now, balance later</small>
                                        </div>
                                    </label>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <button type="submit" name="book_room" class="btn-submit">
                                <i class="fas fa-check-circle"></i> Proceed to Payment
                            </button>
                        </form>
                        
                        <div class="info-box">
                            <i class="fas fa-hourglass-half"></i>
                            <div>
                                <strong>Booking Valid for 72 Hours</strong><br>
                                You have 72 hours (3 days) to complete your payment and upload the receipt. 
                                After that, the room will be released for others to book.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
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
        });
    }

    // Set min date for check-in
    const today = new Date().toISOString().split('T')[0];
    const checkInDate = document.getElementById('checkInDate');
    if (checkInDate) checkInDate.min = today;

    // Modal Functions
    function showLogoutModal(event) {
        if (event) event.preventDefault();
        document.getElementById('logoutModal').classList.add('active');
    }
    
    function closeLogoutModal() {
        document.getElementById('logoutModal').classList.remove('active');
    }
    
    function confirmLogout() {
        window.location.href = 'logout.php';
    }
    
    // Toast notification
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = 'toast-custom';
        const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
        toast.innerHTML = `<i class="fas ${icon}" style="color: var(--${type});"></i><div>${message}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.style.opacity = '1', 10);
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }
    
    <?php if (isset($_SESSION['success'])): ?>
    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
    <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
    showToast('<?php echo addslashes($_SESSION['error']); ?>', 'error');
    <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
    
    // Close modal on outside click
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>