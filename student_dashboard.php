<?php
session_start();
require_once 'session_check.php'; // Auto-logout check

// MAINTENANCE MODE CHECK - Using database method from config.php
include 'config.php';

// Check if maintenance mode is enabled from database
$maintenance = isMaintenanceMode();

if ($maintenance['enabled']) {
    // Check if user is admin (admins can access during maintenance if allowed)
    $is_admin = (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
    
    if (!$is_admin) {
        // Show enhanced maintenance page with schedule
        $message = $maintenance['message'] ?? 'The system is currently under maintenance. Please check back later.';
        $start_time = $maintenance['start_time'] ?? null;
        $end_time = $maintenance['end_time'] ?? null;
        
        $status_message = '';
        $show_schedule = false;
        
        // Determine current status
        if (!empty($start_time) && !empty($end_time)) {
            $start_ts = strtotime($start_time);
            $end_ts = strtotime($end_time);
            $now = time();
            
            if ($now < $start_ts) {
                $status_message = "Maintenance will begin on " . date('F j, Y \a\t g:i A', $start_ts);
                $show_schedule = true;
            } elseif ($now > $end_ts) {
                $status_message = "Maintenance has been completed.";
                $show_schedule = false;
            } else {
                $status_message = "Maintenance is expected to end on " . date('F j, Y \a\t g:i A', $end_ts);
                $show_schedule = true;
            }
        } elseif (!empty($start_time)) {
            $start_ts = strtotime($start_time);
            if (time() < $start_ts) {
                $status_message = "Maintenance will begin on " . date('F j, Y \a\t g:i A', $start_ts);
                $show_schedule = true;
            }
        } elseif (!empty($end_time)) {
            $end_ts = strtotime($end_time);
            $status_message = "Maintenance is expected to end on " . date('F j, Y \a\t g:i A', $end_ts);
            $show_schedule = true;
        }
        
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
                    padding: 1rem;
                }
                .maintenance-container {
                    text-align: center;
                    padding: 2rem;
                    background: white;
                    border-radius: 20px;
                    max-width: 500px;
                    width: 100%;
                    box-shadow: 0 20px 40px rgba(0,0,0,0.2);
                    animation: fadeIn 0.5s ease;
                }
                @keyframes fadeIn {
                    from { opacity: 0; transform: translateY(-20px); }
                    to { opacity: 1; transform: translateY(0); }
                }
                .maintenance-icon {
                    font-size: 4rem;
                    color: #f97316;
                    margin-bottom: 1rem;
                }
                h1 { color: #1e3a8a; margin-bottom: 1rem; font-size: 1.8rem; }
                .message { color: #475569; margin-bottom: 1.5rem; line-height: 1.6; }
                .schedule-info {
                    background: #f8fafc;
                    padding: 1rem;
                    border-radius: 12px;
                    margin: 1rem 0;
                    border-left: 4px solid #f97316;
                    text-align: left;
                }
                .schedule-info p { margin: 0.5rem 0; display: flex; align-items: center; gap: 0.5rem; font-size: 0.9rem; }
                .schedule-info i { width: 24px; color: #3b82f6; }
                .schedule-info .status { color: #f97316; font-weight: 600; }
                .btn {
                    display: inline-block;
                    padding: 0.75rem 1.5rem;
                    background: linear-gradient(135deg, #f97316, #fb923c);
                    color: white;
                    text-decoration: none;
                    border-radius: 50px;
                    transition: all 0.3s;
                    font-weight: 500;
                    margin-top: 0.5rem;
                }
                .btn:hover {
                    background: linear-gradient(135deg, #1e3a8a, #3b82f6);
                    transform: translateY(-2px);
                    box-shadow: 0 5px 15px rgba(30, 58, 138, 0.4);
                }
                .footer { margin-top: 1.5rem; font-size: 0.75rem; color: #94a3b8; }
                @media (max-width: 480px) {
                    .maintenance-container { padding: 1.5rem; }
                    h1 { font-size: 1.4rem; }
                    .maintenance-icon { font-size: 3rem; }
                }
            </style>
        </head>
        <body>
            <div class="maintenance-container">
                <div class="maintenance-icon"><i class="fas fa-tools"></i></div>
                <h1>Under Maintenance</h1>
                <div class="message"><?php echo nl2br(htmlspecialchars($message)); ?></div>
                
                <?php if ($show_schedule && $status_message): ?>
                <div class="schedule-info">
                    <p><i class="fas fa-clock"></i><span class="status">⏰ <?php echo htmlspecialchars($status_message); ?></span></p>
                    <?php if (!empty($start_time)): ?>
                    <p><i class="fas fa-calendar-alt"></i><span>Start: <?php echo date('F j, Y \a\t g:i A', strtotime($start_time)); ?></span></p>
                    <?php endif; ?>
                    <?php if (!empty($end_time)): ?>
                    <p><i class="fas fa-calendar-check"></i><span>Expected end: <?php echo date('F j, Y \a\t g:i A', strtotime($end_time)); ?></span></p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <a href="index.php" class="btn"><i class="fas fa-sign-in-alt"></i> Back To Homepage</a>
                <div class="footer"><i class="fas fa-shield-alt"></i> We'll be back soon!</div>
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

// Get user data
$user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();

// Get active rental with total paid amount ONLY from room_payments
$active_occupant_query = "
    SELECT 
        o.*, 
        h.name as hostel_name, 
        h.location, 
        r.room_number, 
        r.room_type,
        r.price_per_year as room_fee_amount,
        COALESCE((
            SELECT SUM(amount) 
            FROM room_payments 
            WHERE occupant_id = o.id AND status = 'approved'
        ), 0) as total_paid
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    WHERE o.user_id = $user_id AND o.status = 'active'
    LIMIT 1
";
$active_occupant = $conn->query($active_occupant_query)->fetch_assoc();

if ($active_occupant) {
    $total_paid = floatval($active_occupant['total_paid']);
    $total_amount = floatval($active_occupant['room_fee_amount']);
    $remaining_balance = max(0, $total_amount - $total_paid);
    
    if ($total_paid >= $total_amount) {
        $active_occupant['payment_status_display'] = 'Fully Paid';
        $active_occupant['payment_class'] = 'success';
        $active_occupant['payment_icon'] = 'fa-check-circle';
        $active_occupant['payment_badge_class'] = 'status-active';
    } elseif ($total_paid > 0 && $total_paid < $total_amount) {
        $active_occupant['payment_status_display'] = 'Partial Payment';
        $active_occupant['payment_class'] = 'warning';
        $active_occupant['payment_icon'] = 'fa-chart-line';
        $active_occupant['payment_badge_class'] = 'status-warning';
    } else {
        $active_occupant['payment_status_display'] = 'Pending';
        $active_occupant['payment_class'] = 'danger';
        $active_occupant['payment_icon'] = 'fa-times';
        $active_occupant['payment_badge_class'] = 'status-danger';
    }
    
    $active_occupant['remaining_balance'] = $remaining_balance;
    $active_occupant['total_paid'] = $total_paid;
}

// Get recent bookings with payment info
$recent_occupants_query = "
    SELECT 
        o.*, 
        h.name as hostel_name, 
        r.room_number,
        r.price_per_year as room_fee_amount,
        COALESCE((
            SELECT SUM(amount) 
            FROM room_payments 
            WHERE occupant_id = o.id AND status = 'approved'
        ), 0) as total_paid
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    WHERE o.user_id = $user_id
    ORDER BY o.created_at DESC
    LIMIT 5
";
$recent_occupants = $conn->query($recent_occupants_query)->fetch_all(MYSQLI_ASSOC);

$pending_issues_count = $conn->query("SELECT COUNT(*) as count FROM issues WHERE user_id = $user_id AND status != 'closed'")->fetch_assoc()['count'] ?? 0;
$available_hostels = $conn->query("SELECT COUNT(*) as count FROM hostels WHERE is_active = 1")->fetch_assoc()['count'];
$stats['total_bookings'] = $conn->query("SELECT COUNT(*) as count FROM occupants WHERE user_id = $user_id")->fetch_assoc()['count'];
$stats['active_booking'] = $active_occupant ? 1 : 0;
$unread_count = $conn->query("SELECT COUNT(*) as count FROM notifications WHERE user_id = $user_id AND is_read = 0")->fetch_assoc()['count'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Student Dashboard - Hostel Connect</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Light Theme (Default) */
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
            --sidebar-bg: linear-gradient(180deg, #1e3a8a 0%, #1e293b 100%);
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
        }

        /* Dark Theme */
        [data-theme="dark"] {
            --primary-blue: #3b82f6;
            --primary-blue-light: #60a5fa;
            --primary-orange: #fb923c;
            --primary-orange-light: #f97316;
            --white: #1e293b;
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --border-color: #334155;
            --card-bg: #1e293b;
            --sidebar-bg: linear-gradient(180deg, #0f172a 0%, #0f172a 100%);
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.3);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.3);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.3);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            overflow-x: hidden;
            transition: background 0.3s ease, color 0.3s ease;
        }

        /* Sidebar Styles */
        .sidebar {
            background: var(--sidebar-bg);
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            width: 280px;
            z-index: 1000;
            transition: all 0.3s ease;
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            text-align: center;
        }

        .sidebar-header .logo {
            font-size: 1.5rem;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .sidebar-header .logo i { color: #f97316; }

        .sidebar-user {
            padding: 1.5rem;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f97316, #fb923c);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.75rem;
            font-size: 2rem;
            overflow: hidden;
        }

        .sidebar-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .sidebar-user h4 { font-size: 1rem; margin-bottom: 0.25rem; }
        .sidebar-user p { font-size: 0.75rem; opacity: 0.7; }

        .sidebar-nav { padding: 1rem 0; }

        .sidebar-nav-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1.5rem;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
            border-radius: 10px;
            margin: 0.25rem 1rem;
        }

        .sidebar-nav-item:hover {
            background: rgba(249, 115, 22, 0.3);
            color: white;
            transform: translateX(5px);
        }

        .sidebar-nav-item.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .sidebar-nav-item i { width: 24px; font-size: 1.1rem; }

        .badge-count {
            background: #ef4444;
            color: white;
            border-radius: 20px;
            padding: 2px 8px;
            font-size: 0.65rem;
            margin-left: auto;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            transition: all 0.3s ease;
        }

        /* Top Navbar */
        .top-navbar {
            background: var(--bg-secondary);
            padding: 0.75rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow-sm);
            position: sticky;
            top: 0;
            z-index: 99;
        }

        .menu-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--text-primary);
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

        .user-dropdown { position: relative; }

        .user-dropdown-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: none;
            border: none;
            cursor: pointer;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            transition: all 0.3s;
            color: var(--text-primary);
        }

        .user-dropdown-btn:hover { background: var(--bg-primary); }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        .dropdown-menu-custom {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--bg-secondary);
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            min-width: 200px;
            display: none;
            z-index: 100;
            margin-top: 0.5rem;
            border: 1px solid var(--border-color);
        }

        .dropdown-menu-custom.active { display: block; animation: fadeIn 0.2s ease; }

        .dropdown-menu-custom a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: var(--text-primary);
            text-decoration: none;
            transition: background 0.2s;
        }

        .dropdown-menu-custom a:hover { background: var(--bg-primary); }

        /* Container */
        .container-custom {
            padding: 2rem;
        }

        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-light));
            border-radius: 1.5rem;
            padding: 2rem;
            margin-bottom: 2rem;
            color: white;
        }

        .welcome-banner h1 { font-size: 1.8rem; font-weight: 700; margin-bottom: 0.5rem; }

        /* Stats Cards */
        .stat-card {
            background: var(--card-bg);
            padding: 1.5rem;
            border-radius: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .stat-icon {
            width: 55px;
            height: 55px;
            background: rgba(249, 115, 22, 0.1);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: var(--primary-orange);
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1;
        }

        .stat-label { color: var(--text-secondary); font-size: 0.85rem; }

        /* Active Rental */
        .active-rental {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            border-left: 4px solid var(--success);
        }

        .active-rental h3 {
            color: var(--success);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.2rem;
        }

        .detail-label {
            font-size: 0.7rem;
            text-transform: uppercase;
            color: var(--text-secondary);
            letter-spacing: 0.5px;
        }

        .detail-value {
            font-weight: 600;
            color: var(--text-primary);
            margin-top: 0.25rem;
        }

        /* Section Card */
        .section-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .section-header h3 {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .action-card {
            background: var(--bg-primary);
            padding: 1.25rem;
            border-radius: 1rem;
            text-align: center;
            text-decoration: none;
            color: var(--text-primary);
            transition: all 0.3s;
            border: 1px solid var(--border-color);
            display: block;
            height: 100%;
        }

        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
            background: var(--card-bg);
        }

        .action-card i {
            font-size: 2rem;
            color: var(--primary-orange);
            margin-bottom: 0.75rem;
            display: block;
        }

        .action-card h4 { font-size: 0.9rem; font-weight: 600; margin-bottom: 0.25rem; }
        .action-card p { font-size: 0.7rem; color: var(--text-secondary); }

        /* Table */
        .table-custom {
            width: 100%;
            border-collapse: collapse;
        }

        .table-custom th, .table-custom td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .table-custom th {
            background: var(--bg-primary);
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        .table-custom td {
            color: var(--text-secondary);
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .status-active { background: rgba(16, 185, 129, 0.1); color: var(--success); }
        .status-warning { background: rgba(245, 158, 11, 0.1); color: var(--warning); }
        .status-danger { background: rgba(239, 68, 68, 0.1); color: var(--danger); }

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
        .modal-buttons { display: flex; gap: 1rem; justify-content: center; margin-top: 1.5rem; }
        .btn-confirm { background: var(--danger); color: white; border: none; padding: 0.75rem 1.5rem; border-radius: 50px; font-weight: 600; }
        .btn-cancel { background: var(--bg-primary); color: var(--text-primary); border: none; padding: 0.75rem 1.5rem; border-radius: 50px; font-weight: 600; }

        /* Toast */
        .toast-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 2100;
        }
        .toast {
            background: var(--card-bg);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 12px;
            transform: translateX(400px);
            transition: transform 0.3s ease;
            border: 1px solid var(--border-color);
            color: var(--text-primary);
        }
        .toast.show { transform: translateX(0); }
        .toast.success { border-left: 4px solid var(--success); }
        .toast.error { border-left: 4px solid var(--danger); }

        /* Responsive */
        @media (max-width: 991px) {
            .sidebar { transform: translateX(-100%); width: 280px; }
            .sidebar.mobile-open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: block; }
        }

        @media (max-width: 768px) {
            .container-custom { padding: 1rem; }
            .welcome-banner h1 { font-size: 1.3rem; }
            .welcome-banner { padding: 1.25rem; }
            .stat-card { padding: 1rem; }
            .stat-number { font-size: 1.3rem; }
            .stat-icon { width: 45px; height: 45px; font-size: 1.3rem; }
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 999;
        }
        .sidebar-overlay.active { display: block; }
    </style>
</head>
<body>

<div class="dashboard-wrapper">
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
    
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <i class="fas fa-home"></i>
                <span>Hostel Connect</span>
            </div>
        </div>
        
        <div class="sidebar-user">
            <div class="sidebar-avatar">
                <?php if (isset($user['profile_image']) && $user['profile_image'] && file_exists($user['profile_image'])): ?>
                    <img src="<?php echo $user['profile_image']; ?>" alt="Profile">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
            </div>
            <h4><?php echo htmlspecialchars($user['full_name']); ?></h4>
            <p>Student</p>
        </div>
        
        <nav class="sidebar-nav">
            <a href="student_dashboard.php" class="sidebar-nav-item active">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="hostels.php" class="sidebar-nav-item">
                <i class="fas fa-building"></i> Browse Hostels
            </a>
            <a href="my_rentals.php" class="sidebar-nav-item">
                <i class="fas fa-file-contract"></i> My Bookings
            </a>
            <a href="notifications.php" class="sidebar-nav-item">
                <i class="fas fa-bell"></i> Notifications
                <?php if($unread_count > 0): ?>
                    <span class="badge-count"><?php echo $unread_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="my_issues.php" class="sidebar-nav-item">
                <i class="fas fa-bug"></i> My Issues
                <?php if ($pending_issues_count > 0): ?>
                    <span class="badge-count"><?php echo $pending_issues_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="report_issue.php" class="sidebar-nav-item">
                <i class="fas fa-exclamation-triangle"></i> Report Issue
            </a>
            <a href="profile.php" class="sidebar-nav-item">
                <i class="fas fa-user"></i> My Profile
            </a>
            <a href="settings.php" class="sidebar-nav-item">
                <i class="fas fa-cog"></i> Settings
            </a>
            <a href="#" class="sidebar-nav-item" onclick="showLogoutModal(event)">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </nav>
    </aside>
    
    <!-- Main Content -->
    <main class="main-content">
        <div class="top-navbar">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            
            <div class="d-flex align-items-center gap-3">
                <button class="theme-toggle" onclick="toggleTheme()" id="themeToggleBtn">
                    <i id="themeIcon" class="fas fa-moon"></i>
                </button>
                
                <div class="user-dropdown">
                    <button class="user-dropdown-btn" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?php if (isset($user['profile_image']) && $user['profile_image'] && file_exists($user['profile_image'])): ?>
                                <img src="<?php echo $user['profile_image']; ?>" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover;">
                            <?php else: ?>
                                <i class="fas fa-user"></i>
                            <?php endif; ?>
                        </div>
                        <span><?php echo htmlspecialchars(explode(' ', $user['full_name'])[0]); ?></span>
                        <i class="fas fa-chevron-down" style="font-size: 0.8rem;"></i>
                    </button>
                    <div class="dropdown-menu-custom" id="userDropdown">
                        <a href="profile.php"><i class="fas fa-user"></i> My Profile</a>
                        <a href="my_rentals.php"><i class="fas fa-file-contract"></i> My Bookings</a>
                        <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                        <hr class="my-1">
                        <a href="#" onclick="showLogoutModal(event)"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="container-custom">
            <!-- Welcome Banner -->
            <div class="welcome-banner">
                <h1>Welcome back, <?php echo htmlspecialchars(explode(' ', $user['full_name'])[0]); ?>! 👋</h1>
                <p class="mb-0">Manage your hostel accommodation, track bookings, and report issues all in one place.</p>
            </div>
            
            <!-- Stats Grid -->
            <div class="row g-4 mb-4">
                <div class="col-md-3 col-6">
                    <div class="stat-card" onclick="location.href='my_rentals.php'">
                        <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                        <div>
                            <div class="stat-number"><?php echo $stats['total_bookings']; ?></div>
                            <div class="stat-label">Total Bookings</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card" onclick="location.href='hostels.php'">
                        <div class="stat-icon"><i class="fas fa-building"></i></div>
                        <div>
                            <div class="stat-number"><?php echo $available_hostels; ?></div>
                            <div class="stat-label">Available Hostels</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card" onclick="location.href='my_rentals.php'">
                        <div class="stat-icon"><i class="fas fa-home"></i></div>
                        <div>
                            <div class="stat-number"><?php echo $stats['active_booking']; ?></div>
                            <div class="stat-label">Active Booking</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card" onclick="location.href='my_issues.php'">
                        <div class="stat-icon"><i class="fas fa-bug"></i></div>
                        <div>
                            <div class="stat-number"><?php echo $pending_issues_count; ?></div>
                            <div class="stat-label">Open Issues</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Active Rental -->
            <?php if ($active_occupant): ?>
            <div class="active-rental">
                <h3><i class="fas fa-home"></i> Your Current Accommodation</h3>
                <div class="row g-3">
                    <div class="col-md-3 col-6">
                        <div class="detail-label">Hostel</div>
                        <div class="detail-value"><?php echo htmlspecialchars($active_occupant['hostel_name']); ?></div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="detail-label">Room</div>
                        <div class="detail-value">Room <?php echo htmlspecialchars($active_occupant['room_number']); ?></div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="detail-label">Location</div>
                        <div class="detail-value"><?php echo htmlspecialchars($active_occupant['location']); ?></div>
                    </div>
                    <div class="col-md-4 col-6">
                        <div class="detail-label">Payment Status</div>
                        <div class="detail-value">
                            <?php if ($active_occupant['payment_status_display'] == 'Fully Paid'): ?>
                                <span class="status-badge status-active"><i class="fas fa-check-circle"></i> Fully Paid</span>
                            <?php elseif ($active_occupant['payment_status_display'] == 'Partial Payment'): ?>
                                <span class="status-badge status-warning"><i class="fas fa-chart-line"></i> Partial Payment</span>
                                <div class="small text-muted mt-1">
                                    Paid: ₵<?php echo number_format($active_occupant['total_paid'], 2); ?> | 
                                    Balance: ₵<?php echo number_format($active_occupant['remaining_balance'], 2); ?>
                                </div>
                            <?php else: ?>
                                <span class="status-badge status-danger"><i class="fas fa-times"></i> Pending</span>
                                <div class="small text-muted mt-1">Total: ₵<?php echo number_format($active_occupant['room_fee_amount'], 2); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Quick Actions -->
            <div class="section-card">
                <div class="section-header">
                    <h3><i class="fas fa-bolt" style="color: var(--primary-orange);"></i> Quick Actions</h3>
                </div>
                <div class="row g-3">
                    <div class="col-md-4 col-6">
                        <a href="hostels.php" class="action-card">
                            <i class="fas fa-search"></i>
                            <h4>Browse Hostels</h4>
                            <p>Find available hostels</p>
                        </a>
                    </div>
                    <div class="col-md-4 col-6">
                        <a href="my_rentals.php" class="action-card">
                            <i class="fas fa-list-alt"></i>
                            <h4>My Bookings</h4>
                            <p>View booking history</p>
                        </a>
                    </div>
                    <div class="col-md-4 col-6">
                        <a href="report_issue.php" class="action-card">
                            <i class="fas fa-exclamation-triangle"></i>
                            <h4>Report Issue</h4>
                            <p>Submit maintenance</p>
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Recent Bookings -->
            <?php if (count($recent_occupants) > 0): ?>
            <div class="section-card">
                <div class="section-header">
                    <h3><i class="fas fa-history" style="color: var(--primary-orange);"></i> Recent Bookings</h3>
                    <a href="my_rentals.php" class="text-decoration-none" style="color: var(--primary-orange);">View All →</a>
                </div>
                <div class="table-responsive">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Hostel</th>
                                <th>Room</th>
                                <th>Check-in Date</th>
                                <th>Total</th>
                                <th>Paid</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_occupants as $booking): 
                                $booking_total_paid = floatval($booking['total_paid']);
                                $booking_total_amount = floatval($booking['room_fee_amount']);
                                
                                if ($booking_total_paid >= $booking_total_amount) {
                                    $booking_status_text = 'Fully Paid';
                                    $booking_status_class = 'status-active';
                                } elseif ($booking_total_paid > 0) {
                                    $booking_status_text = 'Partial';
                                    $booking_status_class = 'status-warning';
                                } else {
                                    $booking_status_text = 'Pending';
                                    $booking_status_class = 'status-danger';
                                }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($booking['hostel_name']); ?></td>
                                <td>Room <?php echo htmlspecialchars($booking['room_number']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($booking['check_in_date'])); ?></td>
                                <td>₵<?php echo number_format($booking_total_amount, 2); ?></td>
                                <td>₵<?php echo number_format($booking_total_paid, 2); ?></td>
                                <td><span class="status-badge <?php echo $booking_status_class; ?>"><?php echo $booking_status_text; ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-icon"><i class="fas fa-sign-out-alt"></i></div>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="modal-buttons">
            <button class="btn-confirm" onclick="confirmLogout()">Logout</button>
            <button class="btn-cancel" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
    function setTheme(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('theme', 'dark');
            const themeIcon = document.getElementById('themeIcon');
            if (themeIcon) {
                themeIcon.className = 'fas fa-sun';
            }
        } else {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('theme', 'light');
            const themeIcon = document.getElementById('themeIcon');
            if (themeIcon) {
                themeIcon.className = 'fas fa-moon';
            }
        }
    }
    
    function toggleTheme() {
        const currentTheme = localStorage.getItem('theme') || 'light';
        const newTheme = currentTheme === 'light' ? 'dark' : 'light';
        setTheme(newTheme);
        showToast(newTheme === 'dark' ? 'Dark mode enabled' : 'Light mode enabled', 'success');
    }
    
    // Load saved theme on page load
    const savedTheme = localStorage.getItem('theme') || 'light';
    setTheme(savedTheme);
    
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        if (sidebar) sidebar.classList.toggle('mobile-open');
        if (overlay) overlay.classList.toggle('active');
    }
    
    function closeSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        if (sidebar) sidebar.classList.remove('mobile-open');
        if (overlay) overlay.classList.remove('active');
    }
    
    function toggleUserDropdown() {
        const dropdown = document.getElementById('userDropdown');
        if (dropdown) dropdown.classList.toggle('active');
    }
    
    document.addEventListener('click', function(event) {
        const dropdown = document.getElementById('userDropdown');
        const btn = document.querySelector('.user-dropdown-btn');
        if (dropdown && btn && !btn.contains(event.target) && !dropdown.contains(event.target)) {
            dropdown.classList.remove('active');
        }
    });
    
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}" style="color: ${type === 'success' ? '#10b981' : '#ef4444'}"></i><div>${message}</div>`;
        container.appendChild(toast);
        
        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }
    
    function showLogoutModal(event) {
        if (event) event.preventDefault();
        const modal = document.getElementById('logoutModal');
        if (modal) modal.classList.add('active');
    }
    
    function closeLogoutModal() {
        const modal = document.getElementById('logoutModal');
        if (modal) modal.classList.remove('active');
    }
    
    function confirmLogout() {
        window.location.href = 'logout.php';
    }
    
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (modal && event.target == modal) closeLogoutModal();
    }
</script>
</body>
</html>