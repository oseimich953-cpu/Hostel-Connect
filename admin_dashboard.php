<?php
session_start();
require_once 'session_check.php'; // Auto-logout check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Get payment settings from config
$payment_settings = getPaymentSettings();
$service_fee_amount = $payment_settings['service_fee_amount'] ?? 20.00;

// Get all statistics with proper error handling
$stats = [];

// User statistics
$user_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'student'");
$stats['total_users'] = $user_result ? $user_result->fetch_assoc()['count'] : 0;

// Landlord statistics
$landlord_result = $conn->query("SELECT COUNT(*) as count FROM landlord_accounts");
$stats['total_landlords'] = $landlord_result ? $landlord_result->fetch_assoc()['count'] : 0;

// Hostel statistics
$hostel_result = $conn->query("SELECT COUNT(*) as count FROM hostels");
$stats['total_hostels'] = $hostel_result ? $hostel_result->fetch_assoc()['count'] : 0;

// Room statistics
$room_result = $conn->query("SELECT COUNT(*) as count FROM rooms");
$stats['total_rooms'] = $room_result ? $room_result->fetch_assoc()['count'] : 0;

// Service fee statistics
$check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'service_fee_paid'");
$has_service_fee_column = ($check_column && $check_column->num_rows > 0);

$check_status_column = $conn->query("SHOW COLUMNS FROM users LIKE 'service_fee_payment_status'");
$has_status_column = ($check_status_column && $check_status_column->num_rows > 0);

if ($has_service_fee_column) {
    if ($has_status_column) {
        $paid_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'approved' AND role = 'student'");
        $stats['service_fee_paid'] = $paid_result ? $paid_result->fetch_assoc()['count'] : 0;
        
        $pending_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'pending' AND role = 'student'");
        $stats['service_fee_pending_review'] = $pending_result ? $pending_result->fetch_assoc()['count'] : 0;
        
        $rejected_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'rejected' AND role = 'student'");
        $stats['service_fee_rejected'] = $rejected_result ? $rejected_result->fetch_assoc()['count'] : 0;
        
        $none_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE (service_fee_payment_status = 'none' OR service_fee_payment_status IS NULL) AND role = 'student'");
        $stats['service_fee_unpaid'] = $none_result ? $none_result->fetch_assoc()['count'] : 0;
    } else {
        $fee_paid_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_paid = 1 AND role = 'student'");
        $stats['service_fee_paid'] = $fee_paid_result ? $fee_paid_result->fetch_assoc()['count'] : 0;
        $stats['service_fee_unpaid'] = $stats['total_users'] - $stats['service_fee_paid'];
        $stats['service_fee_pending_review'] = 0;
        $stats['service_fee_rejected'] = 0;
    }
} else {
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_paid TINYINT(1) DEFAULT 0");
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_payment_status ENUM('pending','approved','rejected','none') DEFAULT 'none'");
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_receipt VARCHAR(255) NULL");
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_receipt_uploaded_at DATETIME NULL");
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_admin_notes TEXT NULL");
    $stats['service_fee_paid'] = 0;
    $stats['service_fee_unpaid'] = $stats['total_users'];
    $stats['service_fee_pending_review'] = 0;
    $stats['service_fee_rejected'] = 0;
}

$stats['service_fee_total'] = $stats['service_fee_paid'] * $service_fee_amount;

// Occupancy statistics
$occupant_result = $conn->query("SELECT COUNT(*) as count FROM occupants WHERE status = 'active'");
$stats['total_occupants'] = $occupant_result ? $occupant_result->fetch_assoc()['count'] : 0;

$check_room_fee = $conn->query("SHOW COLUMNS FROM occupants LIKE 'room_fee_paid'");
$has_room_fee_column = ($check_room_fee && $check_room_fee->num_rows > 0);

if ($has_room_fee_column) {
    $room_paid_result = $conn->query("SELECT COUNT(*) as count FROM occupants WHERE room_fee_paid = 1 AND status = 'active'");
    $stats['room_fee_paid'] = $room_paid_result ? $room_paid_result->fetch_assoc()['count'] : 0;
    
    $room_owing_result = $conn->query("SELECT COUNT(*) as count FROM occupants WHERE room_fee_paid = 0 AND status = 'active'");
    $stats['room_fee_owing'] = $room_owing_result ? $room_owing_result->fetch_assoc()['count'] : 0;
} else {
    $stats['room_fee_paid'] = 0;
    $stats['room_fee_owing'] = 0;
}

$room_partial_result = $conn->query("SELECT COUNT(*) as count FROM occupants WHERE payment_status = 'partial' AND status = 'active'");
$stats['room_fee_partial'] = $room_partial_result ? $room_partial_result->fetch_assoc()['count'] : 0;

$stats['total_revenue'] = $stats['service_fee_paid'] * $service_fee_amount;

$check_issues_table = $conn->query("SHOW TABLES LIKE 'issues'");
if ($check_issues_table && $check_issues_table->num_rows > 0) {
    $pending_issues = $conn->query("SELECT COUNT(*) as count FROM issues WHERE status != 'closed' AND status != 'resolved'");
    $stats['pending_issues'] = $pending_issues ? $pending_issues->fetch_assoc()['count'] : 0;
} else {
    $stats['pending_issues'] = 0;
}

$pending_receipts = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'pending' AND role = 'student'");
$stats['pending_receipts'] = $pending_receipts ? $pending_receipts->fetch_assoc()['count'] : 0;

$recent_receipts = $conn->query("SELECT id, full_name, email, service_fee_receipt, service_fee_receipt_uploaded_at, service_fee_payment_status 
                                  FROM users 
                                  WHERE service_fee_payment_status = 'pending' 
                                  ORDER BY service_fee_receipt_uploaded_at DESC 
                                  LIMIT 5");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Admin Dashboard - Hostel Connect</title>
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

        .nav-link-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .nav-link-custom.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .badge-notification {
            background: var(--danger);
            border-radius: 20px;
            padding: 0.15rem 0.5rem;
            font-size: 0.7rem;
            margin-left: 0.25rem;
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
            padding: 1.5rem 1rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1rem;
            border-radius: 1rem;
            text-align: center;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            transition: all 0.3s;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card i {
            font-size: 1.8rem;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
        }

        .stat-card .number {
            font-size: 1.6rem;
            font-weight: 800;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .stat-card .label {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .stat-card.revenue {
            background: linear-gradient(135deg, #10b981, #059669);
        }
        .stat-card.revenue .number,
        .stat-card.revenue .label,
        .stat-card.revenue i {
            color: white;
            background: none;
            -webkit-background-clip: unset;
        }

        .stat-card.pending {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
        .stat-card.pending .number,
        .stat-card.pending .label,
        .stat-card.pending i {
            color: white;
            background: none;
            -webkit-background-clip: unset;
        }

        /* Alert Boxes */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
        }
        .alert-warning-custom {
            background: rgba(245,158,11,0.1);
            color: #f59e0b;
            border-left: 4px solid #f59e0b;
        }
        .alert-info-custom {
            background: rgba(59,130,246,0.1);
            color: #3b82f6;
            border-left: 4px solid #3b82f6;
        }
        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 4px solid #10b981;
        }
        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 4px solid #ef4444;
        }

        /* Menu Grid */
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .menu-card {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: 1rem;
            text-align: center;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            transition: all 0.3s;
        }

        .menu-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .menu-card i {
            font-size: 2rem;
            color: var(--primary-orange);
            margin-bottom: 0.75rem;
        }

        .menu-card h3 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: var(--text-primary);
        }

        .menu-card p {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
            line-height: 1.4;
        }

        .menu-card a {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 50px;
            text-decoration: none;
            font-size: 0.75rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .menu-card a:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
        }

        /* Receipts Section */
        .receipts-section {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .receipts-section h3 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-bottom: 2px solid var(--primary-orange);
            padding-bottom: 0.5rem;
        }

        /* Table */
        .table-responsive {
            overflow-x: auto;
        }

        .table-custom {
            width: 100%;
            border-collapse: collapse;
        }

        .table-custom th,
        .table-custom td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .table-custom th {
            background: var(--bg-primary);
            font-weight: 600;
            font-size: 0.75rem;
            color: var(--text-primary);
        }

        .table-custom td {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        /* Buttons */
        .btn-sm-custom {
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-size: 0.7rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: all 0.3s;
        }

        .btn-view {
            background: rgba(59,130,246,0.15);
            color: #3b82f6;
        }
        .btn-view:hover {
            background: #3b82f6;
            color: white;
        }
        .btn-approve {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }
        .btn-approve:hover {
            background: #10b981;
            color: white;
        }
        .btn-reject {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        /* Badges */
        .badge-custom {
            padding: 0.25rem 0.5rem;
            border-radius: 50px;
            font-size: 0.65rem;
            font-weight: 600;
        }
        .badge-pending {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
        }
        .badge-approved {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }
        .badge-rejected {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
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
            padding: 1.5rem;
            max-width: 400px;
            width: 90%;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        /* Toast */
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

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .menu-grid { grid-template-columns: 1fr; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }

        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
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
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_control_panel.php">
                        <i class="fas fa-sliders-h me-1"></i> Control Panel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_verify_payments.php">
                        <i class="fas fa-receipt me-1"></i> Verify Receipts
                        <?php if ($stats['pending_receipts'] > 0): ?>
                            <span class="badge-notification"><?php echo $stats['pending_receipts']; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_payment_settings.php">
                        <i class="fas fa-credit-card me-1"></i> Payment Settings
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
        <!-- Alert Notifications -->
        <?php if ($stats['pending_receipts'] > 0): ?>
        <div class="alert-custom alert-info-custom">
            <i class="fas fa-receipt fa-lg"></i>
            <div>
                <strong><?php echo $stats['pending_receipts']; ?> receipt(s) pending verification!</strong> 
                <a href="admin_verify_payments.php" style="color: #3b82f6;">Click here to review them</a>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (isset($stats['service_fee_unpaid']) && $stats['service_fee_unpaid'] > 0): ?>
        <div class="alert-custom alert-warning-custom">
            <i class="fas fa-exclamation-triangle fa-lg"></i>
            <div>
                <strong>Attention:</strong> <?php echo $stats['service_fee_unpaid']; ?> student(s) haven't paid the service fee (₵<?php echo number_format($service_fee_amount, 2); ?> each). Total pending: ₵<?php echo number_format($stats['service_fee_unpaid'] * $service_fee_amount, 2); ?>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (isset($stats['room_fee_owing']) && $stats['room_fee_owing'] > 0): ?>
        <div class="alert-custom alert-warning-custom">
            <i class="fas fa-exclamation-triangle fa-lg"></i>
            <div>
                <strong>Attention:</strong> <?php echo $stats['room_fee_owing']; ?> occupant(s) have outstanding room fees.
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (isset($stats['pending_issues']) && $stats['pending_issues'] > 0): ?>
        <div class="alert-custom alert-info-custom">
            <i class="fas fa-bug fa-lg"></i>
            <div>
                <strong>Attention:</strong> <?php echo $stats['pending_issues']; ?> open issue(s) need attention.
            </div>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card" onclick="location.href='admin_users.php'">
                <i class="fas fa-users"></i>
                <div class="number"><?php echo $stats['total_users']; ?></div>
                <div class="label">Total Students</div>
            </div>
            <div class="stat-card" onclick="location.href='admin_landlords.php'">
                <i class="fas fa-chalkboard-teacher"></i>
                <div class="number"><?php echo $stats['total_landlords']; ?></div>
                <div class="label">Landlords</div>
            </div>
            <div class="stat-card" onclick="location.href='admin_hostels.php'">
                <i class="fas fa-building"></i>
                <div class="number"><?php echo $stats['total_hostels']; ?></div>
                <div class="label">Hostels</div>
            </div>
            <div class="stat-card" onclick="location.href='admin_rooms.php'">
                <i class="fas fa-bed"></i>
                <div class="number"><?php echo $stats['total_rooms']; ?></div>
                <div class="label">Total Rooms</div>
            </div>
            <div class="stat-card" onclick="location.href='admin_service_fees.php'">
                <i class="fas fa-check-circle"></i>
                <div class="number"><?php echo $stats['service_fee_paid']; ?></div>
                <div class="label">Service Fee Paid (₵<?php echo number_format($service_fee_amount, 2); ?>)</div>
            </div>
            <div class="stat-card pending" onclick="location.href='admin_verify_payments.php'">
                <i class="fas fa-clock"></i>
                <div class="number"><?php echo $stats['service_fee_unpaid']; ?></div>
                <div class="label">Service Fee Pending</div>
            </div>
            <div class="stat-card pending" onclick="location.href='admin_verify_payments.php'">
                <i class="fas fa-receipt"></i>
                <div class="number"><?php echo $stats['pending_receipts']; ?></div>
                <div class="label">Receipts to Verify</div>
            </div>
            <div class="stat-card revenue" onclick="location.href='admin_reports.php'">
                <i class="fas fa-dollar-sign"></i>
                <div class="number">₵<?php echo number_format($stats['total_revenue'], 2); ?></div>
                <div class="label">Total Revenue</div>
            </div>
        </div>

        <!-- Recent Receipt Uploads Section -->
        <?php if ($recent_receipts && $recent_receipts->num_rows > 0): ?>
        <div class="receipts-section">
            <h3><i class="fas fa-receipt"></i> Recent Receipt Uploads Waiting for Verification</h3>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Student Name</th>
                            <th>Email</th>
                            <th>Uploaded At</th>
                            <th>Receipt</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($receipt = $recent_receipts->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($receipt['full_name'] ?? 'Unknown'); ?></td>
                            <td><?php echo htmlspecialchars($receipt['email'] ?? ''); ?></td>
                            <td><?php echo $receipt['service_fee_receipt_uploaded_at'] ? date('d M Y, h:i A', strtotime($receipt['service_fee_receipt_uploaded_at'])) : 'Unknown'; ?></td>
                            <td>
                                <?php if($receipt['service_fee_receipt']): ?>
                                    <a href="<?php echo htmlspecialchars($receipt['service_fee_receipt']); ?>" target="_blank" class="btn-sm-custom btn-view">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                <?php else: ?>
                                    No file
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="admin_verify_payments.php" class="btn-sm-custom btn-approve">
                                    <i class="fas fa-check"></i> Verify
                                </a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Menu Cards -->
        <div class="menu-grid">
            <div class="menu-card">
                <i class="fas fa-building"></i>
                <h3>Manage Hostels</h3>
                <p>Add, edit, and manage hostel listings. Add rooms, set prices, and manage availability.</p>
                <a href="admin_hostels.php"><i class="fas fa-arrow-right"></i> Go to Hostels</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-users"></i>
                <h3>Occupants & Payments</h3>
                <p>View all occupants, track room fee payments (paid/owing), and manage room assignments.</p>
                <a href="admin_occupants.php"><i class="fas fa-arrow-right"></i> View Occupants</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-money-bill-wave"></i>
                <h3>Service Fee Tracking</h3>
                <p>Track students who have paid the service fee (₵<?php echo number_format($service_fee_amount, 2); ?>). View payment history and receipts.</p>
                <a href="admin_verify_payments.php"><i class="fas fa-arrow-right"></i> Verify Payments</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-chalkboard-teacher"></i>
                <h3>Landlord Accounts</h3>
                <p>Create landlord accounts for a fee. Manage landlord access to hostels.</p>
                <a href="admin_landlords.php"><i class="fas fa-arrow-right"></i> Manage Landlords</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-user-plus"></i>
                <h3>Manage Users</h3>
                <p>View and manage student accounts, edit profiles, and view activity.</p>
                <a href="admin_users.php"><i class="fas fa-arrow-right"></i> Go to Users</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-chart-bar"></i>
                <h3>Reports & Analytics</h3>
                <p>View detailed reports, revenue analytics, and system statistics.</p>
                <a href="admin_reports.php"><i class="fas fa-arrow-right"></i> View Reports</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-sliders-h"></i>
                <h3>System Control</h3>
                <p>Manage system settings, maintenance mode, and payment configurations.</p>
                <a href="admin_control_panel.php"><i class="fas fa-arrow-right"></i> Control Panel</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-receipt"></i>
                <h3>Receipt Verification</h3>
                <p>Review and verify student payment receipts. Approve or reject submissions.</p>
                <a href="admin_verify_payments.php"><i class="fas fa-arrow-right"></i> Verify Receipts</a>
            </div>
            
            <div class="menu-card">
                <i class="fas fa-credit-card"></i>
                <h3>Payment Settings</h3>
                <p>Configure bank details, mobile money, service fee, and email notifications.</p>
                <a href="admin_payment_settings.php"><i class="fas fa-arrow-right"></i> Payment Settings</a>
            </div>
        </div>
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

    // Toast notification
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = 'toast-custom';
        const icon = type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle');
        toast.innerHTML = `<i class="fas ${icon}" style="color: var(--${type === 'success' ? 'success' : (type === 'error' ? 'danger' : 'info')});"></i><div>${message}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.style.opacity = '1', 10);
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }
    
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
    
    // Close modal on outside click
    window.onclick = function(event) { 
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal(); 
    }
    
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