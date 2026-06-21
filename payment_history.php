<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'landlord' && $_SESSION['role'] !== 'admin')) {
    header("Location: login.php");
    exit();
}
include 'config.php';

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$message = '';
$error = '';

// Get hostel_id for landlord
if ($role == 'landlord') {
    $landlord_stmt = $conn->prepare("SELECT hostel_id FROM landlord_accounts WHERE id = ?");
    $landlord_stmt->bind_param("i", $user_id);
    $landlord_stmt->execute();
    $landlord = $landlord_stmt->get_result()->fetch_assoc();
    $landlord_stmt->close();
    $hostel_id = $landlord['hostel_id'] ?? 0;
} else {
    $hostel_id = isset($_GET['hostel_id']) ? (int)$_GET['hostel_id'] : 0;
}

// Get all hostels for admin filter
$hostels = [];
if ($role == 'admin') {
    $hostels_result = $conn->query("SELECT id, name FROM hostels ORDER BY name");
    while ($row = $hostels_result->fetch_assoc()) {
        $hostels[] = $row;
    }
}

// Get filter parameters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$payment_status = isset($_GET['payment_status']) ? $_GET['payment_status'] : 'all';

// Build query for payment history
$query = "
    SELECT 
        rp.*,
        u.full_name as student_name,
        u.email as student_email,
        u.phone as student_phone,
        h.name as hostel_name,
        ro.room_number,
        o.booking_reference
    FROM room_payments rp
    JOIN occupants o ON rp.occupant_id = o.id
    JOIN users u ON o.user_id = u.id
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms ro ON o.room_id = ro.id
    WHERE 1=1
";

$params = [];
$types = "";

if ($hostel_id > 0) {
    $query .= " AND o.hostel_id = ?";
    $params[] = $hostel_id;
    $types .= "i";
}

if (!empty($start_date)) {
    $query .= " AND DATE(rp.payment_date) >= ?";
    $params[] = $start_date;
    $types .= "s";
}

if (!empty($end_date)) {
    $query .= " AND DATE(rp.payment_date) <= ?";
    $params[] = $end_date;
    $types .= "s";
}

if ($payment_status != 'all') {
    $query .= " AND rp.status = ?";
    $params[] = $payment_status;
    $types .= "s";
}

$query .= " ORDER BY rp.payment_date DESC LIMIT 500";

// Execute query
$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$payments = $stmt->get_result();
$stmt->close();

// Calculate totals
$total_amount = 0;
$total_transactions = 0;
$payments_list = [];
while ($row = $payments->fetch_assoc()) {
    $total_amount += $row['amount'];
    $total_transactions++;
    $payments_list[] = $row;
}

// Get summary statistics
$summary_query = "
    SELECT 
        COUNT(*) as total_transactions,
        COALESCE(SUM(amount), 0) as total_amount,
        COALESCE(AVG(amount), 0) as average_amount,
        COUNT(DISTINCT occupant_id) as unique_students
    FROM room_payments rp
    JOIN occupants o ON rp.occupant_id = o.id
    WHERE 1=1
";

$summary_params = [];
$summary_types = "";

if ($hostel_id > 0) {
    $summary_query .= " AND o.hostel_id = ?";
    $summary_params[] = $hostel_id;
    $summary_types .= "i";
}

if (!empty($start_date)) {
    $summary_query .= " AND DATE(rp.payment_date) >= ?";
    $summary_params[] = $start_date;
    $summary_types .= "s";
}

if (!empty($end_date)) {
    $summary_query .= " AND DATE(rp.payment_date) <= ?";
    $summary_params[] = $end_date;
    $summary_types .= "s";
}

$summary_stmt = $conn->prepare($summary_query);
if (!empty($summary_params)) {
    $summary_stmt->bind_param($summary_types, ...$summary_params);
}
$summary_stmt->execute();
$summary = $summary_stmt->get_result()->fetch_assoc();
$summary_stmt->close();

// Get payment method breakdown
$method_query = "
    SELECT 
        rp.status,
        COUNT(*) as count,
        COALESCE(SUM(rp.amount), 0) as total
    FROM room_payments rp
    JOIN occupants o ON rp.occupant_id = o.id
    WHERE 1=1
";

$method_params = [];
$method_types = "";

if ($hostel_id > 0) {
    $method_query .= " AND o.hostel_id = ?";
    $method_params[] = $hostel_id;
    $method_types .= "i";
}

if (!empty($start_date)) {
    $method_query .= " AND DATE(rp.payment_date) >= ?";
    $method_params[] = $start_date;
    $method_types .= "s";
}

if (!empty($end_date)) {
    $method_query .= " AND DATE(rp.payment_date) <= ?";
    $method_params[] = $end_date;
    $method_types .= "s";
}

$method_query .= " GROUP BY rp.status";

$method_stmt = $conn->prepare($method_query);
if (!empty($method_params)) {
    $method_stmt->bind_param($method_types, ...$method_params);
}
$method_stmt->execute();
$method_breakdown = $method_stmt->get_result();
$method_stmt->close();

// Get monthly summary
$monthly_query = "
    SELECT 
        DATE_FORMAT(rp.payment_date, '%Y-%m') as month,
        DATE_FORMAT(rp.payment_date, '%M %Y') as month_name,
        COALESCE(SUM(rp.amount), 0) as total,
        COUNT(rp.id) as count
    FROM room_payments rp
    JOIN occupants o ON rp.occupant_id = o.id
    WHERE 1=1
";

$monthly_params = [];
$monthly_types = "";

if ($hostel_id > 0) {
    $monthly_query .= " AND o.hostel_id = ?";
    $monthly_params[] = $hostel_id;
    $monthly_types .= "i";
}

if (!empty($start_date)) {
    $monthly_query .= " AND DATE(rp.payment_date) >= ?";
    $monthly_params[] = $start_date;
    $monthly_types .= "s";
}

if (!empty($end_date)) {
    $monthly_query .= " AND DATE(rp.payment_date) <= ?";
    $monthly_params[] = $end_date;
    $monthly_types .= "s";
}

$monthly_query .= " GROUP BY DATE_FORMAT(rp.payment_date, '%Y-%m')
                    ORDER BY month DESC
                    LIMIT 12";

$monthly_stmt = $conn->prepare($monthly_query);
if (!empty($monthly_params)) {
    $monthly_stmt->bind_param($monthly_types, ...$monthly_params);
}
$monthly_stmt->execute();
$monthly_summary = $monthly_stmt->get_result();
$monthly_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Payment History - Hostel Connect</title>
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

        /* Back Link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-orange);
            text-decoration: none;
            margin-bottom: 1.5rem;
            transition: all 0.3s;
            font-weight: 500;
        }

        .back-link:hover {
            color: var(--primary-blue);
            transform: translateX(-5px);
        }

        /* Main Container */
        .main-container {
            padding: 1.5rem 1rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1.25rem;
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

        .stat-card .number {
            font-size: 1.8rem;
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

        /* Filter Card */
        .filter-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .filter-card h2 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-primary);
            border-bottom: 2px solid var(--primary-orange);
            padding-bottom: 0.5rem;
        }

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: flex-end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            flex: 1;
            min-width: 140px;
        }

        .filter-group label {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .filter-group input, .filter-group select {
            padding: 0.5rem 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.5rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 0.85rem;
        }

        .filter-group input:focus, .filter-group select:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .btn-filter {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 0.5rem;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-filter:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .btn-reset {
            background: linear-gradient(135deg, #64748b, #475569);
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 0.5rem;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .btn-reset:hover {
            transform: translateY(-2px);
        }

        /* Export Button */
        .export-btn {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-weight: 500;
        }

        .export-btn:hover {
            transform: translateY(-2px);
            background: linear-gradient(135deg, #059669, #047857);
        }

        /* Data Card */
        .data-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .data-card h2 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-primary);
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
            font-size: 0.8rem;
            color: var(--text-primary);
            position: sticky;
            top: 0;
        }

        .table-custom td {
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        /* Badges */
        .badge-approved {
            background: rgba(16,185,129,0.15);
            color: #10b981;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            display: inline-block;
            font-weight: 600;
        }

        .badge-pending {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            display: inline-block;
            font-weight: 600;
        }

        .badge-rejected {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            display: inline-block;
            font-weight: 600;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
            opacity: 0.5;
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

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .filter-bar { flex-direction: column; align-items: stretch; }
            .filter-group { width: 100%; }
            .btn-filter, .btn-reset { width: 100%; justify-content: center; }
            .table-custom th, .table-custom td { padding: 0.5rem; font-size: 0.7rem; }
        }

        @media (max-width: 480px) {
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

<!-- Navbar -->
<nav class="navbar-custom navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="<?php echo $role == 'landlord' ? 'landlord_dashboard.php' : 'admin_dashboard.php'; ?>">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <?php if ($role == 'landlord'): ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom px-3 py-2" href="landlord_dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom px-3 py-2" href="manage_hostel.php">
                            <i class="fas fa-building me-1"></i> Manage Hostel
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom px-3 py-2" href="landlord_verify_receipts.php">
                            <i class="fas fa-receipt me-1"></i> Receipts
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom px-3 py-2" href="admin_dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                        </a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2 active" href="payment_history.php">
                        <i class="fas fa-history me-1"></i> Payment History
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
        <!-- Back Link -->
        <a href="<?php echo $role == 'landlord' ? 'landlord_dashboard.php' : 'admin_dashboard.php'; ?>" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <!-- Statistics Summary -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="number">₵<?php echo number_format($summary['total_amount'] ?? 0, 2); ?></div>
                <div class="label">Total Revenue</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $summary['total_transactions'] ?? 0; ?></div>
                <div class="label">Transactions</div>
            </div>
            <div class="stat-card">
                <div class="number">₵<?php echo number_format($summary['average_amount'] ?? 0, 2); ?></div>
                <div class="label">Average Payment</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $summary['unique_students'] ?? 0; ?></div>
                <div class="label">Unique Students</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-card">
            <h2><i class="fas fa-filter"></i> Filter Payments</h2>
            <form method="GET" action="" class="filter-bar">
                <?php if ($role == 'admin'): ?>
                <div class="filter-group">
                    <label>Hostel</label>
                    <select name="hostel_id">
                        <option value="0">All Hostels</option>
                        <?php foreach ($hostels as $h): ?>
                            <option value="<?php echo $h['id']; ?>" <?php echo $hostel_id == $h['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($h['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="filter-group">
                    <label>Start Date</label>
                    <input type="date" name="start_date" value="<?php echo $start_date; ?>">
                </div>
                <div class="filter-group">
                    <label>End Date</label>
                    <input type="date" name="end_date" value="<?php echo $end_date; ?>">
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select name="payment_status">
                        <option value="all" <?php echo $payment_status == 'all' ? 'selected' : ''; ?>>All</option>
                        <option value="approved" <?php echo $payment_status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="pending" <?php echo $payment_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="rejected" <?php echo $payment_status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn-filter"><i class="fas fa-search me-2"></i> Apply</button>
                    <a href="?<?php echo $role == 'admin' ? 'hostel_id=' . $hostel_id : ''; ?>" class="btn-reset"><i class="fas fa-times me-2"></i> Reset</a>
                </div>
            </form>
        </div>

        <!-- Export Button -->
        <div class="text-end mb-3">
            <button onclick="exportToCSV()" class="export-btn">
                <i class="fas fa-file-csv me-2"></i> Export to CSV
            </button>
        </div>

        <!-- Payment History Table -->
        <div class="data-card">
            <h2><i class="fas fa-history"></i> Payment History (<?php echo $total_transactions; ?> transactions)</h2>
            <div class="table-responsive">
                <table class="table-custom" id="paymentTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Student</th>
                            <th>Hostel</th>
                            <th>Room</th>
                            <th>Amount</th>
                            <th>Reference</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($payments_list) > 0): ?>
                            <?php foreach ($payments_list as $payment): ?>
                            <tr>
                                <td><?php echo date('M d, Y h:i A', strtotime($payment['payment_date'])); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($payment['student_name']); ?></strong><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($payment['student_email']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($payment['hostel_name']); ?></td>
                                <td>Room <?php echo htmlspecialchars($payment['room_number']); ?></td>
                                <td><strong>₵<?php echo number_format($payment['amount'], 2); ?></strong></td>
                                <td><small><?php echo htmlspecialchars($payment['booking_reference']); ?></small></td>
                                <td>
                                    <span class="badge-<?php echo $payment['status']; ?>">
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    <i class="fas fa-inbox"></i>
                                    <p class="mt-2">No payment records found</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Monthly Summary -->
        <?php if ($monthly_summary && $monthly_summary->num_rows > 0): ?>
        <div class="data-card">
            <h2><i class="fas fa-chart-line"></i> Monthly Summary</h2>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Total Revenue</th>
                            <th>Transactions</th>
                            <th>Average Transaction</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($month = $monthly_summary->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $month['month_name']; ?></td>
                            <td><strong>₵<?php echo number_format($month['total'], 2); ?></strong></td>
                            <td><?php echo $month['count']; ?></td>
                            <td>₵<?php echo number_format($month['count'] > 0 ? $month['total'] / $month['count'] : 0, 2); ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Payment Status Breakdown -->
        <div class="data-card">
            <h2><i class="fas fa-chart-pie"></i> Payment Status Breakdown</h2>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Payments</th>
                            <th>Total Amount</th>
                            <th>Percentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $method_total = 0;
                        $method_counts = [];
                        while ($method = $method_breakdown->fetch_assoc()) {
                            $method_counts[] = $method;
                            $method_total += $method['total'];
                        }
                        foreach ($method_counts as $method): 
                            $percentage = $method_total > 0 ? ($method['total'] / $method_total) * 100 : 0;
                        ?>
                        <tr>
                            <td><span class="badge-<?php echo $method['status']; ?>"><?php echo ucfirst($method['status']); ?></span></td>
                            <td><?php echo $method['count']; ?></td>
                            <td>₵<?php echo number_format($method['total'], 2); ?></td>
                            <td><?php echo number_format($percentage, 1); ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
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
    
    // Export to CSV
    function exportToCSV() {
        const table = document.getElementById('paymentTable');
        if (!table) return;
        
        let csv = [];
        // Get headers
        let headers = [];
        for (let th of table.querySelectorAll('thead th')) {
            headers.push(th.innerText);
        }
        csv.push(headers.join(','));
        
        // Get rows
        for (let row of table.querySelectorAll('tbody tr')) {
            let rowData = [];
            for (let cell of row.querySelectorAll('td')) {
                let text = cell.innerText.trim().replace(/,/g, ';');
                rowData.push('"' + text + '"');
            }
            csv.push(rowData.join(','));
        }
        
        const blob = new Blob(["\uFEFF" + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.href = url;
        link.setAttribute('download', 'payment_history_' + new Date().toISOString().slice(0,19) + '.csv');
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    }
    
    // Close modal when clicking outside
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>