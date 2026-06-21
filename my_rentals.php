<?php
session_start();

// MAINTENANCE MODE CHECK
include 'config.php';

$maintenance = isMaintenanceMode();
if ($maintenance['enabled']) {
    $is_admin = (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
    if (!$is_admin) {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Maintenance Mode</title>
            <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body {
                    font-family: 'Poppins', sans-serif;
                    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .maintenance-container {
                    text-align: center;
                    padding: 2rem;
                    background: white;
                    border-radius: 20px;
                    max-width: 500px;
                    margin: 1rem;
                    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
                }
                .maintenance-icon { font-size: 4rem; color: #f97316; margin-bottom: 1rem; }
                h1 { color: #1e3a8a; margin-bottom: 1rem; }
                p { color: #475569; margin-bottom: 2rem; line-height: 1.6; }
                .btn {
                    display: inline-block;
                    padding: 0.75rem 1.5rem;
                    background: linear-gradient(135deg, #f97316, #fb923c);
                    color: white;
                    text-decoration: none;
                    border-radius: 50px;
                    transition: all 0.3s;
                }
                .btn:hover { background: linear-gradient(135deg, #1e3a8a, #3b82f6); transform: translateY(-2px); }
            </style>
        </head>
        <body>
            <div class="maintenance-container">
                <div class="maintenance-icon"><i class="fas fa-tools"></i></div>
                <h1>Under Maintenance</h1>
                <p><?php echo htmlspecialchars($maintenance['message'] ?? 'The system is currently under maintenance. Please check back later.'); ?></p>
                <a href="login.php" class="btn">Go to Login</a>
            </div>
            <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
        </body>
        </html>
        <?php
        exit();
    }
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get user's bookings with TOTAL PAID from room_payments (dynamic calculation)
$stmt = $conn->prepare("
    SELECT 
        o.*, 
        h.name as hostel_name, 
        h.location, 
        h.city,
        r.room_number, 
        r.room_type,
        r.price_per_year as room_fee_amount,
        h.image_url as hostel_image,
        ru.id as receipt_id,
        ru.status as receipt_status,
        ru.rejection_reason,
        ru.receipt_image,
        ru.uploaded_at as receipt_uploaded_at,
        ru.reviewed_at as receipt_reviewed_at,
        ru.amount as receipt_amount,
        COALESCE(SUM(rp.amount), 0) as total_paid
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    LEFT JOIN receipt_uploads ru ON ru.occupant_id = o.id AND ru.id = (
        SELECT id FROM receipt_uploads WHERE occupant_id = o.id ORDER BY id DESC LIMIT 1
    )
    LEFT JOIN room_payments rp ON o.id = rp.occupant_id AND rp.status = 'approved'
    WHERE o.user_id = ?
    GROUP BY o.id
    ORDER BY 
        CASE 
            WHEN o.status = 'active' THEN 1
            WHEN o.status = 'pending' THEN 2
            WHEN o.status = 'completed' THEN 3
            WHEN o.status = 'cancelled' OR o.status IS NULL THEN 4
            ELSE 5
        END,
        o.created_at DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Calculate statistics
$stats = [
    'total' => count($bookings),
    'active' => 0,
    'pending' => 0,
    'completed' => 0,
    'cancelled' => 0,
    'total_spent' => 0
];

foreach ($bookings as $booking) {
    $status = $booking['status'];
    
    if ($status == 'active') {
        $stats['active']++;
    } elseif ($status == 'pending') {
        $stats['pending']++;
    } elseif ($status == 'completed') {
        $stats['completed']++;
    } elseif ($status == 'cancelled' || $status == 'rejected' || $status === null) {
        $stats['cancelled']++;
    }
    
    if (($status == 'active' || $status == 'completed') && $booking['total_paid'] > 0) {
        $stats['total_spent'] += floatval($booking['total_paid']);
    }
}

// Check for session messages
$session_success = isset($_SESSION['success']) ? $_SESSION['success'] : '';
$session_error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
$session_info = isset($_SESSION['info']) ? $_SESSION['info'] : '';
unset($_SESSION['success'], $_SESSION['error'], $_SESSION['info']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>My Bookings - Hostel Connect</title>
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

        /* Page Title */
        .page-title {
            margin-bottom: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .page-title h1 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .page-title h1 i {
            color: var(--primary-orange);
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: 1rem;
            text-align: center;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .stat-card .number {
            font-size: 2rem;
            font-weight: 800;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .stat-card .label {
            font-size: 0.8rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        /* Filter Buttons */
        .filter-buttons {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 0.5rem 1.25rem;
            border: 2px solid var(--border-color);
            background: var(--card-bg);
            color: var(--text-secondary);
            border-radius: 50px;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .filter-btn:hover,
        .filter-btn.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
            transform: translateY(-2px);
        }

        /* Bookings Grid */
        .bookings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 1.5rem;
        }

        /* Booking Card */
        .booking-card {
            background: var(--card-bg);
            border-radius: 1.25rem;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }

        .booking-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .booking-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1rem;
            color: white;
            position: relative;
        }

        .booking-header h3 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .booking-header p {
            font-size: 0.75rem;
            opacity: 0.9;
        }

        .status-ribbon {
            position: absolute;
            top: 1rem;
            right: 1rem;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .booking-body {
            padding: 1rem;
        }

        .booking-detail {
            display: flex;
            justify-content: space-between;
            padding: 0.6rem 0;
            border-bottom: 1px solid var(--border-color);
        }

        .booking-detail:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-weight: 600;
            color: var(--text-secondary);
            font-size: 0.8rem;
        }

        .detail-value {
            color: var(--text-primary);
            font-weight: 500;
            font-size: 0.8rem;
        }

        /* Payment Status */
        .payment-status {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .payment-paid { background: rgba(16, 185, 129, 0.15); color: #10b981; }
        .payment-partial { background: rgba(245, 158, 11, 0.15); color: #f59e0b; }
        .payment-unpaid { background: rgba(239, 68, 68, 0.15); color: #ef4444; }

        /* Receipt Info */
        .receipt-info {
            background: var(--bg-primary);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 0.75rem;
            font-size: 0.75rem;
        }

        .receipt-pending {
            color: #f59e0b;
            background: rgba(245, 158, 11, 0.1);
            padding: 0.5rem;
            border-radius: 0.5rem;
        }

        .receipt-approved {
            color: #10b981;
            background: rgba(16, 185, 129, 0.1);
            padding: 0.5rem;
            border-radius: 0.5rem;
        }

        .receipt-rejected {
            color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
            padding: 0.5rem;
            border-radius: 0.5rem;
        }

        /* Booking Footer */
        .booking-footer {
            padding: 1rem;
            background: var(--bg-primary);
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            border-top: 1px solid var(--border-color);
        }

        /* Buttons */
        .btn-custom {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.8rem;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            color: white;
        }

        .btn-outline-custom {
            background: transparent;
            border: 2px solid var(--border-color);
            color: var(--text-secondary);
        }

        .btn-outline-custom:hover {
            border-color: var(--primary-orange);
            color: var(--primary-orange);
            transform: translateY(-2px);
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .btn-danger-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239,68,68,0.3);
        }

        .btn-warning-custom {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .btn-warning-custom:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* No Bookings */
        .no-bookings {
            text-align: center;
            padding: 3rem;
            background: var(--card-bg);
            border-radius: 1.25rem;
            border: 1px solid var(--border-color);
        }

        .no-bookings i {
            font-size: 4rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }

        .no-bookings h3 {
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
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
            max-width: 400px;
            width: 90%;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        .modal-icon { font-size: 4rem; margin-bottom: 1rem; color: var(--warning); }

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
        .toast-custom.info { border-left: 4px solid var(--info); }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .page-title h1 { font-size: 1.3rem; }
            .page-title { flex-direction: column; text-align: center; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .bookings-grid { grid-template-columns: 1fr; }
            .booking-footer { flex-direction: column; }
            .btn-custom { width: 100%; justify-content: center; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
            .filter-buttons { justify-content: center; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-icon"><i class="fas fa-sign-out-alt"></i></div>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn-custom btn-danger-custom" onclick="confirmLogout()">Logout</button>
            <button class="btn-custom btn-outline-custom" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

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
                    <a class="nav-link btn-custom btn-danger-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main class="main-container">
    <div class="container">
        <!-- Page Title -->
        <div class="page-title">
            <h1><i class="fas fa-file-contract"></i> My Bookings</h1>
            <a href="hostels.php" class="btn-custom btn-primary-custom">
                <i class="fas fa-plus me-2"></i> Book New Room
            </a>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card" onclick="filterBookings('all')">
                <div class="number"><?php echo $stats['total']; ?></div>
                <div class="label">Total Bookings</div>
            </div>
            <div class="stat-card" onclick="filterBookings('active')">
                <div class="number"><?php echo $stats['active']; ?></div>
                <div class="label">Active</div>
            </div>
            <div class="stat-card" onclick="filterBookings('pending')">
                <div class="number"><?php echo $stats['pending']; ?></div>
                <div class="label">Pending</div>
            </div>
            <div class="stat-card" onclick="filterBookings('completed')">
                <div class="number"><?php echo $stats['completed']; ?></div>
                <div class="label">Completed</div>
            </div>
            <div class="stat-card" onclick="filterBookings('cancelled')">
                <div class="number"><?php echo $stats['cancelled']; ?></div>
                <div class="label">Cancelled</div>
            </div>
            <div class="stat-card">
                <div class="number">₵<?php echo number_format($stats['total_spent'], 2); ?></div>
                <div class="label">Total Spent</div>
            </div>
        </div>

        <!-- Filter Buttons -->
        <div class="filter-buttons">
            <button class="filter-btn active" data-filter="all">All Bookings</button>
            <button class="filter-btn" data-filter="active">Active</button>
            <button class="filter-btn" data-filter="pending">Pending</button>
            <button class="filter-btn" data-filter="completed">Completed</button>
            <button class="filter-btn" data-filter="cancelled">Cancelled</button>
        </div>

        <!-- Bookings Grid -->
        <?php if (count($bookings) > 0): ?>
        <div class="bookings-grid" id="bookingsGrid">
            <?php foreach ($bookings as $booking): 
                $display_status = $booking['status'];
                $status_color = '';
                $status_class = '';
                
                if ($display_status == 'active') {
                    $status_color = '#10b981';
                    $status_class = 'active';
                } elseif ($display_status == 'pending') {
                    $status_color = '#f59e0b';
                    $status_class = 'pending';
                } elseif ($display_status == 'completed') {
                    $status_color = '#3b82f6';
                    $status_class = 'completed';
                } else {
                    $status_color = '#ef4444';
                    $status_class = 'cancelled';
                }
                
                $receipt_status = $booking['receipt_status'] ?? null;
                $has_receipt = !empty($booking['receipt_id']);
                $is_approved = $receipt_status == 'approved';
                $is_pending_receipt = $receipt_status == 'pending';
                $is_rejected_receipt = $receipt_status == 'rejected';
                
                $total_paid = floatval($booking['total_paid']);
                $total_amount = floatval($booking['room_fee_amount']);
                
                if ($total_paid >= $total_amount) {
                    $payment_display = 'Fully Paid';
                    $payment_class = 'payment-paid';
                    $payment_icon = 'fa-check-circle';
                } elseif ($total_paid > 0) {
                    $payment_display = 'Partial Payment';
                    $payment_class = 'payment-partial';
                    $payment_icon = 'fa-chart-line';
                } else {
                    $payment_display = 'Pending';
                    $payment_class = 'payment-unpaid';
                    $payment_icon = 'fa-clock';
                }
            ?>
            <div class="booking-card" data-status="<?php echo $status_class; ?>">
                <div class="booking-header">
                    <h3><?php echo htmlspecialchars($booking['hostel_name']); ?></h3>
                    <p><i class="fas fa-map-marker-alt me-1"></i> <?php echo htmlspecialchars($booking['location']); ?>, <?php echo htmlspecialchars($booking['city']); ?></p>
                    <div class="status-ribbon" style="background: <?php echo $status_color; ?>">
                        <?php echo ucfirst($display_status); ?>
                    </div>
                </div>
                
                <div class="booking-body">
                    <div class="booking-detail">
                        <span class="detail-label"><i class="fas fa-door-open me-2"></i> Room Number</span>
                        <span class="detail-value"><?php echo htmlspecialchars($booking['room_number']); ?> (<?php echo ucfirst(str_replace('_', ' ', $booking['room_type'])); ?>)</span>
                    </div>
                    <div class="booking-detail">
                        <span class="detail-label"><i class="fas fa-calendar-check me-2"></i> Check-in Date</span>
                        <span class="detail-value"><?php echo date('F d, Y', strtotime($booking['check_in_date'])); ?></span>
                    </div>
                    <div class="booking-detail">
                        <span class="detail-label"><i class="fas fa-money-bill-wave me-2"></i> Room Fee</span>
                        <span class="detail-value">₵<?php echo number_format($total_amount, 2); ?></span>
                    </div>
                    <div class="booking-detail">
                        <span class="detail-label"><i class="fas fa-tag me-2"></i> Payment Status</span>
                        <span class="detail-value">
                            <span class="payment-status <?php echo $payment_class; ?>">
                                <i class="fas <?php echo $payment_icon; ?> me-1"></i> <?php echo $payment_display; ?>
                            </span>
                        </span>
                    </div>
                    <?php if ($booking['booking_reference']): ?>
                    <div class="booking-detail">
                        <span class="detail-label"><i class="fas fa-barcode me-2"></i> Reference</span>
                        <span class="detail-value"><?php echo $booking['booking_reference']; ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($has_receipt): ?>
                    <div class="receipt-info">
                        <?php if ($is_pending_receipt): ?>
                            <div class="receipt-pending">
                                <i class="fas fa-clock me-1"></i> 
                                <strong>Receipt Uploaded!</strong> Your receipt is pending verification.
                                <br><small>Uploaded: <?php echo date('F d, Y', strtotime($booking['receipt_uploaded_at'])); ?></small>
                            </div>
                        <?php elseif ($is_approved): ?>
                            <div class="receipt-approved">
                                <i class="fas fa-check-circle me-1"></i> 
                                <strong>Receipt Approved!</strong> Your payment has been confirmed.
                            </div>
                        <?php elseif ($is_rejected_receipt): ?>
                            <div class="receipt-rejected">
                                <i class="fas fa-times-circle me-1"></i> 
                                <strong>Receipt Rejected!</strong> Please upload a valid receipt.
                                <?php if (!empty($booking['rejection_reason'])): ?>
                                    <br><small>Reason: <?php echo htmlspecialchars($booking['rejection_reason']); ?></small>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="booking-footer">
                    <?php if (($booking['status'] == 'pending' || $booking['status'] == 'cancelled') && (!$has_receipt || $is_rejected_receipt)): ?>
                        <a href="upload_receipt.php?id=<?php echo $booking['id']; ?>" class="btn-custom btn-primary-custom">
                            <i class="fas fa-upload me-1"></i> Upload Receipt
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($booking['status'] == 'pending' && $has_receipt && $is_pending_receipt): ?>
                        <button class="btn-custom btn-warning-custom" disabled>
                            <i class="fas fa-clock me-1"></i> Waiting for Verification
                        </button>
                    <?php endif; ?>
                    
                    <?php if ($booking['status'] == 'active' && $total_paid < $total_amount): ?>
                        <a href="make_payment.php?id=<?php echo $booking['id']; ?>" class="btn-custom btn-primary-custom">
                            <i class="fas fa-credit-card me-1"></i> Make Payment
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($booking['status'] == 'pending' && !$has_receipt): ?>
                        <button onclick="cancelBooking(<?php echo $booking['id']; ?>, <?php echo $booking['room_id']; ?>)" 
                                class="btn-custom btn-danger-custom">
                            <i class="fas fa-times-circle me-1"></i> Cancel Booking
                        </button>
                    <?php endif; ?>
                    
                    <a href="hostel_details.php?id=<?php echo $booking['hostel_id']; ?>" class="btn-custom btn-outline-custom">
                        <i class="fas fa-eye me-1"></i> View Hostel
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="no-bookings">
            <i class="fas fa-calendar-times"></i>
            <h3>No Bookings Yet</h3>
            <p class="text-muted">You haven't made any bookings yet. Start by browsing available hostels.</p>
            <a href="hostels.php" class="btn-custom btn-primary-custom mt-3">
                <i class="fas fa-search me-2"></i> Browse Hostels
            </a>
        </div>
        <?php endif; ?>
    </div>
</main>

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
            showToast(newTheme === 'dark' ? 'Dark mode enabled' : 'Light mode enabled', 'success');
        });
    }
    
    // Filter Bookings
    function filterBookings(status) {
        const cards = document.querySelectorAll('.booking-card');
        const filterBtns = document.querySelectorAll('.filter-btn');
        
        filterBtns.forEach(btn => {
            if (btn.dataset.filter === status) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
        
        cards.forEach(card => {
            if (status === 'all') {
                card.style.display = 'block';
            } else {
                if (card.dataset.status === status) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            }
        });
    }
    
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            filterBookings(this.dataset.filter);
        });
    });
    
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
    
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }
    
    // Toast Notification
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast-custom ${type}`;
        toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i><div>${message}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }
    
    // Cancel Booking
    function cancelBooking(occupantId, roomId) {
        if (confirm('Are you sure you want to cancel this booking? The room will become available for others.')) {
            fetch('cancel_booking.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'occupant_id=' + occupantId + '&room_id=' + roomId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('An error occurred. Please try again.', 'error');
            });
        }
    }
    
    // Session Messages
    <?php if ($session_success): ?>
    showToast('<?php echo addslashes($session_success); ?>', 'success');
    <?php endif; ?>
    
    <?php if ($session_error): ?>
    showToast('<?php echo addslashes($session_error); ?>', 'error');
    <?php endif; ?>
    
    <?php if ($session_info): ?>
    showToast('<?php echo addslashes($session_info); ?>', 'info');
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>