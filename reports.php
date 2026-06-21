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

// Get hostel_id for landlord, or all hostels for admin
if ($role == 'landlord') {
    $landlord_stmt = $conn->prepare("SELECT hostel_id FROM landlord_accounts WHERE id = ?");
    $landlord_stmt->bind_param("i", $user_id);
    $landlord_stmt->execute();
    $landlord = $landlord_stmt->get_result()->fetch_assoc();
    $landlord_stmt->close();
    $hostel_id = $landlord['hostel_id'] ?? 0;
    $hostel_filter = $hostel_id;
} else {
    $hostel_filter = isset($_GET['hostel_id']) ? (int)$_GET['hostel_id'] : 0;
}

// Get date range filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// Get all hostels for admin filter
$hostels = [];
if ($role == 'admin') {
    $hostels_result = $conn->query("SELECT id, name FROM hostels ORDER BY name");
    while ($row = $hostels_result->fetch_assoc()) {
        $hostels[] = $row;
    }
}

// Build the WHERE clause
$where_clause = "WHERE 1=1";
$params = [];
$types = "";

if ($hostel_filter > 0) {
    $where_clause .= " AND o.hostel_id = ?";
    $params[] = $hostel_filter;
    $types .= "i";
}
if (!empty($start_date)) {
    $where_clause .= " AND DATE(o.check_in_date) >= ?";
    $params[] = $start_date;
    $types .= "s";
}
if (!empty($end_date)) {
    $where_clause .= " AND DATE(o.check_in_date) <= ?";
    $params[] = $end_date;
    $types .= "s";
}

// Helper function for prepared statements
function executeQuery($conn, $sql, $params = [], $types = "") {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result();
}

// Helper function for room type display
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

// ========== 1. Revenue Report ==========
$revenue_sql = "
    SELECT 
        COALESCE(SUM(r.amount), 0) as total_revenue,
        COUNT(DISTINCT r.id) as total_transactions,
        COALESCE(AVG(r.amount), 0) as average_payment
    FROM receipt_uploads r
    JOIN occupants o ON r.occupant_id = o.id
    $where_clause AND r.status = 'approved'
";

$revenue_stmt = executeQuery($conn, $revenue_sql, $params, $types);
$revenue_data = $revenue_stmt->fetch_assoc();

// ========== 2. Booking Statistics ==========
$booking_sql = "
    SELECT 
        COUNT(*) as total_bookings,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_bookings,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_bookings,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_bookings,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_bookings
    FROM occupants o
    $where_clause
";

$booking_stmt = executeQuery($conn, $booking_sql, $params, $types);
$booking_stats = $booking_stmt->fetch_assoc();

// ========== 3. Monthly Revenue ==========
$monthly_sql = "
    SELECT 
        DATE_FORMAT(r.payment_date, '%Y-%m') as month,
        DATE_FORMAT(r.payment_date, '%M %Y') as month_name,
        COALESCE(SUM(r.amount), 0) as revenue,
        COUNT(r.id) as transaction_count
    FROM receipt_uploads r
    JOIN occupants o ON r.occupant_id = o.id
    $where_clause AND r.status = 'approved'
    GROUP BY DATE_FORMAT(r.payment_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
";

$monthly_stmt = executeQuery($conn, $monthly_sql, $params, $types);
$monthly_revenue = [];
while ($row = $monthly_stmt->fetch_assoc()) {
    $monthly_revenue[] = $row;
}

// ========== 4. Payment Methods Breakdown ==========
$payment_methods_sql = "
    SELECT 
        payment_method,
        COUNT(*) as count,
        COALESCE(SUM(amount), 0) as total
    FROM receipt_uploads r
    JOIN occupants o ON r.occupant_id = o.id
    $where_clause AND r.status = 'approved'
    GROUP BY payment_method
    ORDER BY total DESC
";

$payment_stmt = executeQuery($conn, $payment_methods_sql, $params, $types);
$payment_methods = [];
while ($row = $payment_stmt->fetch_assoc()) {
    $payment_methods[] = $row;
}

// ========== 5. Top Paying Students ==========
$top_students_sql = "
    SELECT 
        u.full_name,
        u.email,
        u.phone,
        COALESCE(SUM(r.amount), 0) as total_paid,
        COUNT(r.id) as payment_count
    FROM receipt_uploads r
    JOIN occupants o ON r.occupant_id = o.id
    JOIN users u ON o.user_id = u.id
    $where_clause AND r.status = 'approved'
    GROUP BY o.user_id, u.full_name, u.email, u.phone
    ORDER BY total_paid DESC
    LIMIT 10
";

$students_stmt = executeQuery($conn, $top_students_sql, $params, $types);
$top_students = [];
while ($row = $students_stmt->fetch_assoc()) {
    $top_students[] = $row;
}

// ========== 6. Room Occupancy ==========
$occupancy_sql = "
    SELECT 
        r.room_number,
        r.room_type,
        COALESCE(r.max_capacity, r.capacity, 1) as capacity,
        COALESCE(r.current_occupants, 0) as current_occupants,
        (COALESCE(r.max_capacity, r.capacity, 1) - COALESCE(r.current_occupants, 0)) as available_spots,
        CASE 
            WHEN COALESCE(r.max_capacity, r.capacity, 1) = COALESCE(r.current_occupants, 0) THEN 'Full'
            WHEN COALESCE(r.current_occupants, 0) = 0 THEN 'Empty'
            ELSE 'Partial'
        END as occupancy_status
    FROM rooms r
    WHERE r.hostel_id = ? AND r.is_active = 1
    ORDER BY 
        CASE 
            WHEN r.room_number REGEXP '^[0-9]+$' THEN CAST(r.room_number AS UNSIGNED)
            ELSE 999999
        END, r.room_number
";

$occupancy_params = [$hostel_filter > 0 ? $hostel_filter : 0];
$occupancy_stmt = executeQuery($conn, $occupancy_sql, $occupancy_params, "i");
$room_occupancy = [];
while ($row = $occupancy_stmt->fetch_assoc()) {
    $room_occupancy[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Hostel Connect</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            background: #f0f2f5;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .nav-links {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .nav-link {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .nav-link:hover {
            background: rgba(255,255,255,0.2);
            transform: translateY(-2px);
        }
        
        .logout-btn { background: rgba(220,53,69,0.9); }
        .logout-btn:hover { background: #dc3545 !important; }
        
        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .card {
            background: white;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .card h2 {
            margin-bottom: 1rem;
            color: #333;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-bottom: 2px solid #667eea;
            padding-bottom: 0.5rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-card .number {
            font-size: 2rem;
            font-weight: 700;
            color: #667eea;
        }
        
        .stat-card .label {
            color: #666;
            font-size: 0.85rem;
            margin-top: 0.25rem;
        }
        
        .stat-card.revenue .number { color: #28a745; }
        .stat-card.booking .number { color: #17a2b8; }
        .stat-card.pending .number { color: #ffc107; }
        
        .filter-bar {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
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
            font-size: 0.75rem;
            font-weight: 600;
            color: #666;
        }
        
        .filter-group input, .filter-group select {
            padding: 0.5rem 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
        }
        
        .btn-filter {
            background: #667eea;
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .btn-filter:hover {
            background: #5a67d8;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            position: sticky;
            top: 0;
        }
        
        .badge-full { background: #dc3545; color: white; padding: 0.25rem 0.5rem; border-radius: 20px; font-size: 0.7rem; display: inline-block; }
        .badge-partial { background: #ffc107; color: #333; padding: 0.25rem 0.5rem; border-radius: 20px; font-size: 0.7rem; display: inline-block; }
        .badge-empty { background: #28a745; color: white; padding: 0.25rem 0.5rem; border-radius: 20px; font-size: 0.7rem; display: inline-block; }
        
        .btn-export {
            background: #28a745;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-right: 0.5rem;
            border: none;
            cursor: pointer;
        }
        
        .btn-export:hover {
            background: #218838;
        }
        
        .btn-print {
            background: #17a2b8;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: none;
            cursor: pointer;
        }
        
        .btn-print:hover {
            background: #138496;
        }
        
        .export-buttons {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        
        /* Improved Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(5px);
            z-index: 1100;
            align-items: center;
            justify-content: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 24px;
            padding: 2rem;
            max-width: 420px;
            width: 90%;
            text-align: center;
            animation: modalSlideIn 0.3s ease;
        }
        
        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .modal-icon {
            font-size: 4rem;
            color: #dc3545;
            margin-bottom: 1rem;
        }
        
        .modal-content h2 {
            font-size: 1.6rem;
            margin-bottom: 0.75rem;
            color: #333;
            font-weight: 600;
        }
        
        .modal-content p {
            color: #666;
            margin-bottom: 1.8rem;
            font-size: 0.95rem;
            line-height: 1.5;
        }
        
        .modal-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
        }
        
        .modal-btn {
            padding: 0.7rem 1.8rem;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }
        
        .modal-btn-cancel {
            background: #f0f2f5;
            color: #555;
            border: 1px solid #ddd;
        }
        
        .modal-btn-cancel:hover {
            background: #e4e6e9;
            transform: translateY(-2px);
        }
        
        .modal-btn-confirm {
            background: #dc3545;
            color: white;
        }
        
        .modal-btn-confirm:hover {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220,53,69,0.3);
        }
        
        @media (max-width: 768px) {
            .container { padding: 0 1rem; }
            .filter-bar { flex-direction: column; align-items: stretch; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .header { flex-direction: column; gap: 1rem; text-align: center; }
            .nav-links { justify-content: center; }
            .modal-content { padding: 1.5rem; }
            .modal-btn { padding: 0.6rem 1.2rem; }
        }
    </style>
</head>
<body>
    <!-- Improved Logout Modal -->
    <div id="logoutModal" class="modal">
        <div class="modal-content">
            <div class="modal-icon">
                <i class="fas fa-sign-out-alt"></i>
            </div>
            <h2>Confirm Logout</h2>
            <p>Are you sure you want to logout from your account? You will need to log in again to access your dashboard.</p>
            <div class="modal-buttons">
                <button class="modal-btn modal-btn-cancel" id="cancelLogoutBtn">Cancel</button>
                <button class="modal-btn modal-btn-confirm" id="confirmLogoutBtn">Logout</button>
            </div>
        </div>
    </div>

    <header class="header">
        <h1><i class="fas fa-chart-bar"></i> Reports Dashboard</h1>
        <div class="nav-links">
            <?php if ($role == 'landlord'): ?>
                <a href="landlord_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <?php else: ?>
                <a href="admin_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <?php endif; ?>
            <a href="landlord_verify_receipts.php" class="nav-link"><i class="fas fa-receipt"></i> Verify Receipts</a>
            <a href="#" class="nav-link logout-btn" id="logoutBtn"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </header>
    
    <div class="container">
        <!-- Filter Bar -->
        <div class="card">
            <h2><i class="fas fa-filter"></i> Filter Reports</h2>
            <form method="GET" action="" class="filter-bar">
                <?php if ($role == 'admin'): ?>
                <div class="filter-group">
                    <label>Hostel</label>
                    <select name="hostel_id">
                        <option value="0">All Hostels</option>
                        <?php foreach ($hostels as $h): ?>
                            <option value="<?php echo $h['id']; ?>" <?php echo $hostel_filter == $h['id'] ? 'selected' : ''; ?>>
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
                <button type="submit" class="btn-filter"><i class="fas fa-search"></i> Apply Filters</button>
            </form>
        </div>
        
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card revenue">
                <div class="number">₵<?php echo number_format($revenue_data['total_revenue'], 2); ?></div>
                <div class="label">Total Revenue</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $revenue_data['total_transactions']; ?></div>
                <div class="label">Transactions</div>
            </div>
            <div class="stat-card">
                <div class="number">₵<?php echo number_format($revenue_data['average_payment'], 2); ?></div>
                <div class="label">Average Payment</div>
            </div>
            <div class="stat-card booking">
                <div class="number"><?php echo $booking_stats['total_bookings']; ?></div>
                <div class="label">Total Bookings</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $booking_stats['active_bookings']; ?></div>
                <div class="label">Active</div>
            </div>
            <div class="stat-card pending">
                <div class="number"><?php echo $booking_stats['pending_bookings']; ?></div>
                <div class="label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $booking_stats['completed_bookings']; ?></div>
                <div class="label">Completed</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $booking_stats['cancelled_bookings']; ?></div>
                <div class="label">Cancelled</div>
            </div>
        </div>
        
        <!-- Monthly Revenue Chart -->
        <div class="card">
            <div class="export-buttons">
                <button onclick="exportToCSV('monthlyRevenueTable')" class="btn-export"><i class="fas fa-file-csv"></i> Export CSV</button>
                <button onclick="window.print()" class="btn-print"><i class="fas fa-print"></i> Print</button>
            </div>
            <h2><i class="fas fa-chart-line"></i> Monthly Revenue (Last 12 Months)</h2>
            <div class="table-responsive">
                <table id="monthlyRevenueTable">
                    <thead>
                        <tr><th>Month</th><th>Revenue</th><th>Transactions</th><th>Average per Transaction</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthly_revenue as $month): ?>
                        <tr>
                            <td><?php echo $month['month_name']; ?></td>
                            <td>₵<?php echo number_format($month['revenue'], 2); ?></span>
                            <td><?php echo $month['transaction_count']; ?></span>
                            <td>₵<?php echo number_format($month['transaction_count'] > 0 ? $month['revenue'] / $month['transaction_count'] : 0, 2); ?></span>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($monthly_revenue)): ?>
                            <tr><td colspan="4" style="text-align: center;">No data available</span></span>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Payment Methods Breakdown -->
        <div class="card">
            <h2><i class="fas fa-credit-card"></i> Payment Methods Breakdown</h2>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr><th>Payment Method</th><th>Number of Payments</th><th>Total Amount</th><th>Percentage</th></tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_payments = array_sum(array_column($payment_methods, 'total'));
                        foreach ($payment_methods as $method): 
                            $percentage = $total_payments > 0 ? ($method['total'] / $total_payments) * 100 : 0;
                        ?>
                        <tr>
                            <td><?php echo ucfirst(str_replace('_', ' ', $method['payment_method'])); ?></td>
                            <td><?php echo $method['count']; ?></span>
                            <td>₵<?php echo number_format($method['total'], 2); ?></span>
                            <td><?php echo number_format($percentage, 1); ?>%</span>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($payment_methods)): ?>
                            <tr><td colspan="4" style="text-align: center;">No data available</span></span>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Top Paying Students -->
        <div class="card">
            <h2><i class="fas fa-trophy"></i> Top Paying Students</h2>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr><th>Rank</th><th>Student Name</th><th>Email</th><th>Phone</th><th>Total Paid</th><th>Payments</th></tr>
                    </thead>
                    <tbody>
                        <?php $rank = 1; foreach ($top_students as $student): ?>
                        <tr>
                            <td>#<?php echo $rank++; ?></td>
                            <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($student['email']); ?></span>
                            <td><?php echo htmlspecialchars($student['phone']); ?></span>
                            <td><strong>₵<?php echo number_format($student['total_paid'], 2); ?></strong></span>
                            <td><?php echo $student['payment_count']; ?></span>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($top_students)): ?>
                            <tr><td colspan="6" style="text-align: center;">No data available</span></span>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Room Occupancy Report -->
        <div class="card">
            <h2><i class="fas fa-bed"></i> Room Occupancy Report</h2>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr><th>Room Number</th><th>Room Type</th><th>Capacity</th><th>Current Occupants</th><th>Available Spots</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($room_occupancy as $room): ?>
                        <tr>
                            <td>Room <?php echo htmlspecialchars($room['room_number']); ?></td>
                            <td><?php echo displayRoomType($room['room_type']); ?></td>
                            <td><?php echo $room['capacity']; ?></span>
                            <td><?php echo $room['current_occupants']; ?></span>
                            <td><?php echo $room['available_spots']; ?></span>
                            <td>
                                <?php if ($room['occupancy_status'] == 'Full'): ?>
                                    <span class="badge-full">Full</span>
                                <?php elseif ($room['occupancy_status'] == 'Partial'): ?>
                                    <span class="badge-partial">Partial</span>
                                <?php else: ?>
                                    <span class="badge-empty">Empty</span>
                                <?php endif; ?>
                             </span>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($room_occupancy)): ?>
                            <tr><td colspan="6" style="text-align: center;">No rooms found for this hostel</span></span>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Logout Modal Functions
        function showLogoutModal(e) {
            if (e) e.preventDefault();
            const modal = document.getElementById('logoutModal');
            if (modal) {
                modal.classList.add('active');
            }
        }
        
        function closeLogoutModal() {
            const modal = document.getElementById('logoutModal');
            if (modal) {
                modal.classList.remove('active');
            }
        }
        
        function confirmLogout() {
            window.location.href = 'logout.php';
        }
        
        // Event Listeners
        document.addEventListener('DOMContentLoaded', function() {
            const logoutBtn = document.getElementById('logoutBtn');
            if (logoutBtn) {
                logoutBtn.addEventListener('click', showLogoutModal);
            }
            
            const confirmBtn = document.getElementById('confirmLogoutBtn');
            if (confirmBtn) {
                confirmBtn.addEventListener('click', confirmLogout);
            }
            
            const cancelBtn = document.getElementById('cancelLogoutBtn');
            if (cancelBtn) {
                cancelBtn.addEventListener('click', closeLogoutModal);
            }
        });
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('logoutModal');
            if (event.target == modal) {
                closeLogoutModal();
            }
        }
        
        // Close modal on Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeLogoutModal();
            }
        });
        
        function exportToCSV(tableId) {
            const table = document.getElementById(tableId);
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
                    let text = cell.innerText.trim();
                    if (text.includes(',')) text = '"' + text + '"';
                    rowData.push(text);
                }
                csv.push(rowData.join(','));
            }
            
            const blob = new Blob(["\uFEFF" + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.href = url;
            link.setAttribute('download', 'report_' + new Date().toISOString().slice(0,19) + '.csv');
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(url);
        }
    </script>
</body>
</html>