<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$period = isset($_GET['period']) ? $_GET['period'] : 'month';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

// Set date range based on period
switch ($period) {
    case 'today':
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d');
        break;
    case 'week':
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d');
        break;
    case 'month':
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-d');
        break;
    case 'year':
        $start_date = date('Y-01-01');
        $end_date = date('Y-m-d');
        break;
    case 'custom':
        if (isset($_GET['start_date']) && isset($_GET['end_date'])) {
            $start_date = $_GET['start_date'];
            $end_date = $_GET['end_date'];
        }
        break;
}

// Get statistics
$stats = [];

// Total revenue from approved receipts
$revenue_stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount), 0) as total 
    FROM receipt_uploads 
    WHERE status = 'approved' 
    AND DATE(uploaded_at) BETWEEN ? AND ?
");
$revenue_stmt->bind_param("ss", $start_date, $end_date);
$revenue_stmt->execute();
$stats['total_revenue'] = $revenue_stmt->get_result()->fetch_assoc()['total'];
$revenue_stmt->close();

// Total hostels
$hostels_stmt = $conn->prepare("SELECT COUNT(*) as count FROM hostels");
$hostels_stmt->execute();
$stats['total_hostels'] = $hostels_stmt->get_result()->fetch_assoc()['count'];
$hostels_stmt->close();

// Total students
$students_stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'student'");
$students_stmt->execute();
$stats['total_students'] = $students_stmt->get_result()->fetch_assoc()['count'];
$students_stmt->close();

// Total landlords
$landlords_stmt = $conn->prepare("SELECT COUNT(*) as count FROM landlord_accounts");
$landlords_stmt->execute();
$stats['total_landlords'] = $landlords_stmt->get_result()->fetch_assoc()['count'];
$landlords_stmt->close();

// Total rooms
$rooms_stmt = $conn->prepare("SELECT COUNT(*) as count FROM rooms");
$rooms_stmt->execute();
$stats['total_rooms'] = $rooms_stmt->get_result()->fetch_assoc()['count'];
$rooms_stmt->close();

// Total bookings (approved occupants)
$bookings_stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM occupants 
    WHERE status = 'active'
");
$bookings_stmt->execute();
$stats['total_bookings'] = $bookings_stmt->get_result()->fetch_assoc()['count'];
$bookings_stmt->close();

// New registrations in period
$new_students_stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM users 
    WHERE role = 'student' 
    AND DATE(created_at) BETWEEN ? AND ?
");
$new_students_stmt->bind_param("ss", $start_date, $end_date);
$new_students_stmt->execute();
$stats['new_students'] = $new_students_stmt->get_result()->fetch_assoc()['count'];
$new_students_stmt->close();

$new_landlords_stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM landlord_accounts 
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$new_landlords_stmt->bind_param("ss", $start_date, $end_date);
$new_landlords_stmt->execute();
$stats['new_landlords'] = $new_landlords_stmt->get_result()->fetch_assoc()['count'];
$new_landlords_stmt->close();

$new_hostels_stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM hostels 
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$new_hostels_stmt->bind_param("ss", $start_date, $end_date);
$new_hostels_stmt->execute();
$stats['new_hostels'] = $new_hostels_stmt->get_result()->fetch_assoc()['count'];
$new_hostels_stmt->close();

// Top hostels by revenue
$top_hostels_stmt = $conn->prepare("
    SELECT 
        h.name as hostel_name,
        COALESCE(SUM(rp.amount), 0) as revenue,
        COUNT(DISTINCT o.user_id) as students_count
    FROM hostels h
    LEFT JOIN rooms rm ON h.id = rm.hostel_id
    LEFT JOIN occupants o ON rm.id = o.room_id AND o.status = 'active'
    LEFT JOIN room_payments rp ON o.id = rp.occupant_id AND rp.status = 'approved'
    AND DATE(rp.payment_date) BETWEEN ? AND ?
    GROUP BY h.id
    ORDER BY revenue DESC
    LIMIT 10
");
$top_hostels_stmt->bind_param("ss", $start_date, $end_date);
$top_hostels_stmt->execute();
$top_hostels = $top_hostels_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$top_hostels_stmt->close();

// Recent payments
$recent_payments_stmt = $conn->prepare("
    SELECT 
        rp.amount,
        rp.status,
        rp.payment_date,
        u.full_name as student_name,
        h.name as hostel_name,
        ro.room_number
    FROM room_payments rp
    JOIN occupants o ON rp.occupant_id = o.id
    JOIN users u ON o.user_id = u.id
    JOIN rooms ro ON o.room_id = ro.id
    JOIN hostels h ON o.hostel_id = h.id
    WHERE DATE(rp.payment_date) BETWEEN ? AND ?
    ORDER BY rp.payment_date DESC
    LIMIT 50
");
$recent_payments_stmt->bind_param("ss", $start_date, $end_date);
$recent_payments_stmt->execute();
$recent_payments = $recent_payments_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$recent_payments_stmt->close();

// Monthly revenue for chart
$monthly_revenue = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $month_name = date('M Y', strtotime("-$i months"));
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) as total 
        FROM room_payments 
        WHERE status = 'approved' 
        AND DATE_FORMAT(payment_date, '%Y-%m') = ?
    ");
    $stmt->bind_param("s", $month);
    $stmt->execute();
    $monthly_revenue[] = [
        'month' => $month_name,
        'total' => $stmt->get_result()->fetch_assoc()['total']
    ];
    $stmt->close();
}

// Status counts for pie chart
$status_counts_stmt = $conn->prepare("
    SELECT 
        status,
        COUNT(*) as count
    FROM room_payments
    WHERE DATE(payment_date) BETWEEN ? AND ?
    GROUP BY status
");
$status_counts_stmt->bind_param("ss", $start_date, $end_date);
$status_counts_stmt->execute();
$status_counts = $status_counts_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$status_counts_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Admin Reports - Hostel Connect</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            background: linear-gradient(135deg, #1e3a8a, #3b82f6, #f97316);
            box-shadow: var(--shadow-sm);
            padding: 0.75rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-brand {
            font-weight: 800;
            font-size: 1.5rem;
            color: white;
        }

        .navbar-brand i {
            color: white;
        }

        .nav-link-custom {
            color: white;
            font-weight: 500;
            border-radius: 50px;
            transition: all 0.3s;
        }

        .nav-link-custom:hover {
            background: rgba(255,255,255,0.2);
            transform: translateY(-2px);
        }

        .nav-link-custom.active {
            background: rgba(255,255,255,0.2);
        }

        .theme-toggle {
            background: rgba(255,255,255,0.2);
            border: none;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.3s;
            color: white;
        }

        .theme-toggle:hover {
            background: rgba(255,255,255,0.3);
        }

        /* Main Container */
        .main-container {
            padding: 1.5rem 1rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card .icon {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        .stat-card .number {
            font-size: 1.5rem;
            font-weight: 800;
        }

        .stat-card .label {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        /* Filter Bar */
        .filter-bar {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: flex-end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .filter-group label {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
        }

        .filter-group select,
        .filter-group input {
            padding: 0.5rem 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.5rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 0.85rem;
        }

        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .btn-filter {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-filter:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
        }

        .btn-export {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-export:hover {
            transform: translateY(-2px);
        }

        /* Chart Cards */
        .chart-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .chart-card h3 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid var(--primary-orange);
            padding-left: 0.75rem;
        }

        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* New Registrations */
        .new-registrations {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-top: 0.5rem;
        }

        .reg-card {
            text-align: center;
            padding: 1rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            border: 1px solid var(--border-color);
        }

        .reg-card i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .reg-card .number {
            font-size: 1.5rem;
            font-weight: 800;
        }

        .reg-card .label {
            font-size: 0.7rem;
            color: var(--text-secondary);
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

        /* Badges */
        .badge-custom {
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.65rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .badge-approved {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-pending {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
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
            border-radius: 1rem;
            padding: 1.5rem;
            max-width: 400px;
            width: 90%;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .charts-grid { grid-template-columns: 1fr; }
            .new-registrations { grid-template-columns: 1fr; }
            .filter-bar { flex-direction: column; align-items: stretch; }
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_hostels.php">
                        <i class="fas fa-building me-1"></i> Hostels
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_reports.php">
                        <i class="fas fa-chart-bar me-1"></i> Reports
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <!-- Page Title -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <i class="fas fa-chart-bar" style="font-size: 2rem; color: var(--primary-orange);"></i>
                <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Financial & System Reports</h1>
            </div>
            <button class="btn-export" onclick="exportToCSV()">
                <i class="fas fa-download me-2"></i> Export Report
            </button>
        </div>

        <!-- Date Filter -->
        <div class="filter-bar">
            <div class="filter-group">
                <label>Period</label>
                <select id="periodSelect" onchange="changePeriod()">
                    <option value="today" <?php echo $period == 'today' ? 'selected' : ''; ?>>Today</option>
                    <option value="week" <?php echo $period == 'week' ? 'selected' : ''; ?>>This Week</option>
                    <option value="month" <?php echo $period == 'month' ? 'selected' : ''; ?>>This Month</option>
                    <option value="year" <?php echo $period == 'year' ? 'selected' : ''; ?>>This Year</option>
                    <option value="custom" <?php echo $period == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                </select>
            </div>
            <div class="filter-group" id="customDateRange" style="display: <?php echo $period == 'custom' ? 'flex' : 'none'; ?>; flex-direction: row; gap: 1rem;">
                <div>
                    <label>Start Date</label>
                    <input type="date" id="startDate" value="<?php echo $start_date; ?>">
                </div>
                <div>
                    <label>End Date</label>
                    <input type="date" id="endDate" value="<?php echo $end_date; ?>">
                </div>
                <button class="btn-filter" onclick="applyCustomDate()">Apply</button>
            </div>
            <div class="filter-group ms-auto">
                <button class="btn-filter" onclick="window.location.href='admin_reports.php?period=<?php echo $period; ?>'">
                    <i class="fas fa-sync-alt me-2"></i> Refresh
                </button>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="icon"><i class="fas fa-money-bill-wave" style="color: var(--success);"></i></div>
                <div class="number">₵<?php echo number_format($stats['total_revenue'], 2); ?></div>
                <div class="label">Total Revenue</div>
            </div>
            <div class="stat-card">
                <div class="icon"><i class="fas fa-building" style="color: var(--primary-blue-light);"></i></div>
                <div class="number"><?php echo $stats['total_hostels']; ?></div>
                <div class="label">Total Hostels</div>
            </div>
            <div class="stat-card">
                <div class="icon"><i class="fas fa-users" style="color: var(--info);"></i></div>
                <div class="number"><?php echo $stats['total_students']; ?></div>
                <div class="label">Total Students</div>
            </div>
            <div class="stat-card">
                <div class="icon"><i class="fas fa-user-tie" style="color: var(--warning);"></i></div>
                <div class="number"><?php echo $stats['total_landlords']; ?></div>
                <div class="label">Total Landlords</div>
            </div>
            <div class="stat-card">
                <div class="icon"><i class="fas fa-bed" style="color: var(--text-secondary);"></i></div>
                <div class="number"><?php echo $stats['total_rooms']; ?></div>
                <div class="label">Total Rooms</div>
            </div>
            <div class="stat-card">
                <div class="icon"><i class="fas fa-calendar-check" style="color: var(--success);"></i></div>
                <div class="number"><?php echo $stats['total_bookings']; ?></div>
                <div class="label">Active Bookings</div>
            </div>
        </div>

        <!-- New Registrations -->
        <div class="chart-card">
            <h3><i class="fas fa-user-plus"></i> New Registrations (<?php echo date('M d, Y', strtotime($start_date)); ?> - <?php echo date('M d, Y', strtotime($end_date)); ?>)</h3>
            <div class="new-registrations">
                <div class="reg-card">
                    <i class="fas fa-user-graduate" style="color: var(--info);"></i>
                    <div class="number" style="color: var(--info);"><?php echo $stats['new_students']; ?></div>
                    <div class="label">New Students</div>
                </div>
                <div class="reg-card">
                    <i class="fas fa-user-tie" style="color: var(--warning);"></i>
                    <div class="number" style="color: var(--warning);"><?php echo $stats['new_landlords']; ?></div>
                    <div class="label">New Landlords</div>
                </div>
                <div class="reg-card">
                    <i class="fas fa-building" style="color: var(--success);"></i>
                    <div class="number" style="color: var(--success);"><?php echo $stats['new_hostels']; ?></div>
                    <div class="label">New Hostels</div>
                </div>
            </div>
        </div>

        <!-- Charts -->
        <div class="charts-grid">
            <div class="chart-card">
                <h3><i class="fas fa-chart-line"></i> Monthly Revenue Trend</h3>
                <canvas id="revenueChart" height="250"></canvas>
            </div>
            <div class="chart-card">
                <h3><i class="fas fa-chart-pie"></i> Payment Status Distribution</h3>
                <canvas id="statusChart" height="250"></canvas>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <h3><i class="fas fa-trophy"></i> Top Performing Hostels</h3>
                <div class="table-responsive">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Hostel Name</th>
                                <th>Revenue</th>
                                <th>Students</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_hostels as $hostel): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($hostel['hostel_name']); ?></strong></td>
                                <td>₵<?php echo number_format($hostel['revenue'], 2); ?></div>
                                <td><?php echo $hostel['students_count']; ?></div>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($top_hostels)): ?>
                            <tr><td colspan="3" class="text-center">No data available</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Payments -->
            <div class="chart-card">
                <h3><i class="fas fa-receipt"></i> Recent Payments</h3>
                <div class="table-responsive">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Hostel</th>
                                <th>Room</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_payments as $payment): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($payment['student_name']); ?></div>
                                <td><?php echo htmlspecialchars($payment['hostel_name']); ?></div>
                                <td><?php echo htmlspecialchars($payment['room_number']); ?></div>
                                <td>₵<?php echo number_format($payment['amount'], 2); ?></div>
                                <td>
                                    <span class="badge-custom badge-<?php echo $payment['status']; ?>">
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                 </div>
                                <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></div>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($recent_payments)): ?>
                            <tr><td colspan="6" class="text-center">No payments found for this period</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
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

    // Revenue Chart
    const revenueCtx = document.getElementById('revenueChart').getContext('2d');
    new Chart(revenueCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_column($monthly_revenue, 'month')); ?>,
            datasets: [{
                label: 'Revenue (₵)',
                data: <?php echo json_encode(array_column($monthly_revenue, 'total')); ?>,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#f97316',
                pointBorderColor: '#f97316',
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'top' }
            }
        }
    });

    // Status Chart
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    const statuses = <?php echo json_encode(array_column($status_counts, 'status')); ?>;
    const statusCounts = <?php echo json_encode(array_column($status_counts, 'count')); ?>;
    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: statuses.map(s => s.toUpperCase()),
            datasets: [{
                data: statusCounts,
                backgroundColor: ['#f59e0b', '#10b981', '#ef4444']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });

    function changePeriod() {
        const period = document.getElementById('periodSelect').value;
        if (period === 'custom') {
            document.getElementById('customDateRange').style.display = 'flex';
        } else {
            window.location.href = 'admin_reports.php?period=' + period;
        }
    }

    function applyCustomDate() {
        const startDate = document.getElementById('startDate').value;
        const endDate = document.getElementById('endDate').value;
        if (startDate && endDate) {
            window.location.href = 'admin_reports.php?period=custom&start_date=' + startDate + '&end_date=' + endDate;
        } else {
            alert('Please select both start and end dates');
        }
    }

    function exportToCSV() {
        let csv = [];
        csv.push(['Student', 'Hostel', 'Room', 'Amount', 'Status', 'Date']);
        
        <?php foreach ($recent_payments as $payment): ?>
        csv.push([
            '<?php echo addslashes($payment['student_name']); ?>',
            '<?php echo addslashes($payment['hostel_name']); ?>',
            '<?php echo addslashes($payment['room_number']); ?>',
            '<?php echo $payment['amount']; ?>',
            '<?php echo $payment['status']; ?>',
            '<?php echo $payment['payment_date']; ?>'
        ]);
        <?php endforeach; ?>
        
        const blob = new Blob([csv.map(row => row.join(',')).join('\n')], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.href = url;
        link.setAttribute('download', 'reports_' + new Date().toISOString().slice(0,19) + '.csv');
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    }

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

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeLogoutModal();
    });
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>