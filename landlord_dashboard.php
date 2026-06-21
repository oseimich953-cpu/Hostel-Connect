<?php
// Set Ghana timezone
date_default_timezone_set('Africa/Accra');

session_start();
require_once 'session_check.php'; // Auto-logout check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Ensure tables have all required columns
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_paid TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_balance DECIMAL(10,2) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid', 'partial', 'paid') DEFAULT 'unpaid'");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS receipt_uploaded TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS check_in_date DATE NULL");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS status ENUM('pending', 'active', 'completed', 'cancelled') DEFAULT 'pending'");
$conn->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS current_occupants INT DEFAULT 0");
$conn->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS pending_bookings INT DEFAULT 0");

$user_id = $_SESSION['user_id'];
$landlord_id = $user_id;

// Get filter values from GET
$search = isset($_GET['search']) ? $_GET['search'] : '';
$payment_filter = isset($_GET['payment_filter']) ? $_GET['payment_filter'] : 'all';
$room_filter = isset($_GET['room_filter']) ? $_GET['room_filter'] : 'all';

if (isset($_GET['clear'])) {
    header("Location: landlord_dashboard.php");
    exit();
}

// Get landlord's hostel
$landlord_stmt = $conn->prepare("SELECT * FROM landlord_accounts WHERE id = ?");
$landlord_stmt->bind_param("i", $landlord_id);
$landlord_stmt->execute();
$landlord_account = $landlord_stmt->get_result()->fetch_assoc();
$landlord_stmt->close();
$hostel_id = $landlord_account['hostel_id'] ?? 0;
$no_hostel_assigned = ($hostel_id == 0);

$hostel = null;
if (!$no_hostel_assigned) {
    $hostel_stmt = $conn->prepare("SELECT * FROM hostels WHERE id = ?");
    $hostel_stmt->bind_param("i", $hostel_id);
    $hostel_stmt->execute();
    $hostel = $hostel_stmt->get_result()->fetch_assoc();
    $hostel_stmt->close();
    if (!$hostel) $no_hostel_assigned = true;
}

// Count pending receipts & open issues
$pending_receipts_count = 0;
$open_issues_count = 0;
if (!$no_hostel_assigned) {
    $pending_stmt = $conn->prepare("
        SELECT COUNT(*) as count FROM receipt_uploads ru
        JOIN occupants o ON ru.occupant_id = o.id
        WHERE o.hostel_id = ? AND ru.status = 'pending'
    ");
    $pending_stmt->bind_param("i", $hostel_id);
    $pending_stmt->execute();
    $pending_receipts_count = $pending_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    $pending_stmt->close();

    $issues_stmt = $conn->prepare("
        SELECT COUNT(*) as count FROM issues i
        JOIN occupants o ON i.occupant_id = o.id
        WHERE o.hostel_id = ? AND i.status = 'open'
    ");
    $issues_stmt->bind_param("i", $hostel_id);
    $issues_stmt->execute();
    $open_issues_count = $issues_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    $issues_stmt->close();
}

$occupants = [];
$stats = [
    'total_occupants' => 0,
    'room_fee_paid' => 0,
    'room_fee_owing' => 0,
    'room_fee_partial' => 0,
    'total_rooms' => 0,
    'available_rooms' => 0,
    'total_revenue' => 0,
    'open_issues' => $open_issues_count
];
$rooms_list = [];

if (!$no_hostel_assigned) {
    $conn->query("
        UPDATE occupants o
        SET o.room_fee_balance = GREATEST(0, o.room_fee_amount - (
            SELECT COALESCE(SUM(r.amount), 0) 
            FROM receipt_uploads r 
            WHERE r.occupant_id = o.id AND r.status = 'approved'
        )),
        o.payment_status = CASE
            WHEN GREATEST(0, o.room_fee_amount - (
                SELECT COALESCE(SUM(r.amount), 0) 
                FROM receipt_uploads r 
                WHERE r.occupant_id = o.id AND r.status = 'approved'
            )) <= 0 THEN 'paid'
            WHEN (
                SELECT COALESCE(SUM(r.amount), 0) 
                FROM receipt_uploads r 
                WHERE r.occupant_id = o.id AND r.status = 'approved'
            ) > 0 AND GREATEST(0, o.room_fee_amount - (
                SELECT COALESCE(SUM(r.amount), 0) 
                FROM receipt_uploads r 
                WHERE r.occupant_id = o.id AND r.status = 'approved'
            )) > 0 THEN 'partial'
            ELSE 'unpaid'
        END
        WHERE o.hostel_id = $hostel_id
    ");

    $total_stmt = $conn->prepare("SELECT COUNT(*) as count FROM occupants WHERE hostel_id = ? AND status = 'active'");
    $total_stmt->bind_param("i", $hostel_id);
    $total_stmt->execute();
    $stats['total_occupants'] = $total_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    $total_stmt->close();

    $paid_stmt = $conn->prepare("SELECT COUNT(*) as count FROM occupants WHERE hostel_id = ? AND status = 'active' AND room_fee_balance <= 0");
    $paid_stmt->bind_param("i", $hostel_id);
    $paid_stmt->execute();
    $stats['room_fee_paid'] = $paid_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    $paid_stmt->close();

    $owing_stmt = $conn->prepare("SELECT COUNT(*) as count FROM occupants WHERE hostel_id = ? AND status = 'active' AND room_fee_balance > 0 AND payment_status != 'partial'");
    $owing_stmt->bind_param("i", $hostel_id);
    $owing_stmt->execute();
    $stats['room_fee_owing'] = $owing_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    $owing_stmt->close();

    $partial_stmt = $conn->prepare("SELECT COUNT(*) as count FROM occupants WHERE hostel_id = ? AND status = 'active' AND payment_status = 'partial'");
    $partial_stmt->bind_param("i", $hostel_id);
    $partial_stmt->execute();
    $stats['room_fee_partial'] = $partial_stmt->get_result()->fetch_assoc()['count'] ?? 0;
    $partial_stmt->close();

    $stats['total_rooms'] = $hostel['total_rooms'] ?? 0;
    $stats['available_rooms'] = $hostel['available_rooms'] ?? 0;

    $revenue_stmt = $conn->prepare("
        SELECT SUM(r.amount) as total FROM receipt_uploads r
        JOIN occupants o ON r.occupant_id = o.id
        WHERE o.hostel_id = ? AND r.status = 'approved'
    ");
    $revenue_stmt->bind_param("i", $hostel_id);
    $revenue_stmt->execute();
    $stats['total_revenue'] = $revenue_stmt->get_result()->fetch_assoc()['total'] ?? 0;
    $revenue_stmt->close();

    $query = "
        SELECT 
            o.*, 
            u.full_name, 
            u.email, 
            u.phone, 
            u.profile_image, 
            r.room_number, 
            r.room_type,
            COALESCE((SELECT SUM(amount) FROM receipt_uploads WHERE occupant_id = o.id AND status = 'approved'), 0) as total_paid
        FROM occupants o
        JOIN users u ON o.user_id = u.id
        JOIN rooms r ON o.room_id = r.id
        WHERE o.hostel_id = ? AND o.status = 'active'
    ";
    $params = [$hostel_id];
    $types = "i";

    if (!empty($search)) {
        $query .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR r.room_number LIKE ?)";
        $search_param = "%$search%";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= "ssss";
    }

    if ($payment_filter == 'paid') {
        $query .= " AND o.room_fee_balance <= 0";
    } elseif ($payment_filter == 'owing') {
        $query .= " AND o.room_fee_balance > 0 AND o.payment_status != 'partial'";
    } elseif ($payment_filter == 'partial') {
        $query .= " AND o.payment_status = 'partial'";
    }

    if ($room_filter != 'all') {
        $query .= " AND r.room_number = ?";
        $params[] = $room_filter;
        $types .= "s";
    }

    $query .= " ORDER BY o.created_at DESC";

    $stmt = $conn->prepare($query);
    if ($stmt) {
        if (count($params) > 0) $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) $occupants = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    $rooms_stmt = $conn->prepare("SELECT DISTINCT room_number FROM rooms WHERE hostel_id = ? ORDER BY room_number");
    $rooms_stmt->bind_param("i", $hostel_id);
    $rooms_stmt->execute();
    $rooms_list = $rooms_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $rooms_stmt->close();
}

// Autocomplete student names for search suggestions
$autocomplete_names = [];
if (!$no_hostel_assigned) {
    $name_stmt = $conn->prepare("SELECT DISTINCT u.full_name FROM occupants o JOIN users u ON o.user_id = u.id WHERE o.hostel_id = ? AND o.status = 'active' ORDER BY u.full_name");
    $name_stmt->bind_param("i", $hostel_id);
    $name_stmt->execute();
    $name_res = $name_stmt->get_result();
    while ($row = $name_res->fetch_assoc()) {
        $autocomplete_names[] = $row['full_name'];
    }
    $name_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Landlord Dashboard - <?php echo htmlspecialchars($hostel['name'] ?? 'Hostel Connect'); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- html2pdf -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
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

        .badge-count {
            background: var(--danger);
            color: white;
            border-radius: 50px;
            padding: 0.2rem 0.6rem;
            font-size: 0.7rem;
            font-weight: 600;
            margin-left: 0.5rem;
        }

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border-radius: 1.5rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
            color: white;
        }

        .welcome-banner h2 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .hostel-stats {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 1rem;
        }

        .stat-chip {
            background: rgba(255, 255, 255, 0.2);
            padding: 0.3rem 1rem;
            border-radius: 50px;
            font-size: 0.8rem;
        }

        /* No Hostel Banner */
        .no-hostel-banner {
            background: linear-gradient(135deg, #f97316, #ef4444);
            border-radius: 1.5rem;
            padding: 2rem;
            text-align: center;
            color: white;
        }

        .no-hostel-banner i {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: 1rem;
            text-align: center;
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .stat-card i {
            font-size: 2rem;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
        }

        .stat-card h3 {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 0.25rem;
        }

        .stat-card p {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .stat-card.revenue {
            background: linear-gradient(135deg, #10b981, #059669);
        }

        .stat-card.revenue i,
        .stat-card.revenue h3,
        .stat-card.revenue p {
            color: white;
        }

        /* Pending Alert */
        .pending-alert {
            background: rgba(245, 158, 11, 0.1);
            border-left: 4px solid var(--warning);
            padding: 1rem 1.5rem;
            border-radius: 1rem;
            margin-bottom: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        /* Filter Bar */
        .filter-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .search-box {
            position: relative;
            flex: 2;
        }

        .search-box input {
            width: 100%;
            padding: 0.7rem 1rem 0.7rem 2.5rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .search-box input:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-secondary);
        }

        .filter-group {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-btn {
            padding: 0.5rem 1rem;
            border: 2px solid var(--border-color);
            background: var(--bg-primary);
            color: var(--text-secondary);
            border-radius: 50px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .filter-btn.active,
        .filter-btn:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
        }

        .search-btn {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .search-btn:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .export-btn {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            border: none;
            cursor: pointer;
            font-weight: 500;
        }

        .clear-filters {
            color: var(--danger);
            text-decoration: none;
            font-size: 0.85rem;
            padding: 0.5rem 1rem;
            border: 2px solid var(--danger);
            border-radius: 50px;
            transition: all 0.3s;
        }

        .clear-filters:hover {
            background: var(--danger);
            color: white;
        }

        .result-count {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
        }

        /* Table */
        .table-container {
            overflow-x: auto;
            border-radius: 1rem;
        }

        .table-custom {
            width: 100%;
            border-collapse: collapse;
        }

        .table-custom th,
        .table-custom td {
            padding: 1rem 0.75rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
        }

        .table-custom th {
            background: var(--bg-primary);
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            position: sticky;
            top: 0;
        }

        .table-custom tbody tr {
            cursor: pointer;
            transition: background 0.2s;
        }

        .table-custom tbody tr:hover {
            background: var(--bg-primary);
        }

        .profile-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1rem;
        }

        .badge-paid, .badge-owing, .badge-partial {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .badge-paid { background: rgba(16,185,129,0.15); color: #10b981; }
        .badge-owing { background: rgba(239,68,68,0.15); color: #ef4444; }
        .badge-partial { background: rgba(245,158,11,0.15); color: #f59e0b; }

        .btn-collect {
            background: var(--info);
            color: white;
            padding: 0.25rem 0.7rem;
            border-radius: 6px;
            font-size: 0.7rem;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-collect:hover {
            transform: translateY(-2px);
        }

        /* Quick Actions */
        .quick-actions {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .quick-btn {
            background: var(--bg-primary);
            padding: 0.7rem 1.5rem;
            border-radius: 0.75rem;
            text-decoration: none;
            color: var(--primary-orange);
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: 1px solid var(--border-color);
            transition: all 0.3s;
        }

        .quick-btn:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            transform: translateY(-3px);
        }

        /* Info Rows */
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--border-color);
            flex-wrap: wrap;
        }

        .info-label {
            font-weight: 600;
            color: var(--text-secondary);
            min-width: 150px;
        }

        .info-value {
            color: var(--text-primary);
            flex: 1;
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
            overflow-y: auto;
            padding: 1rem;
        }

        .modal-custom.active { display: flex; }

        .modal-content-custom {
            background: var(--card-bg);
            border-radius: 1.5rem;
            padding: 2rem;
            max-width: 800px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            border: 1px solid var(--border-color);
        }

        .modal-header-custom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid var(--primary-orange);
            padding-bottom: 0.5rem;
        }

        .close-modal {
            font-size: 1.8rem;
            cursor: pointer;
            color: var(--text-secondary);
            transition: color 0.3s;
        }

        .close-modal:hover {
            color: var(--danger);
        }

        .occupant-profile {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .profile-large {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--primary-orange);
            background: var(--bg-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: var(--primary-orange);
        }

        /* Payment History */
        .payment-history {
            background: var(--bg-primary);
            border-radius: 1rem;
            padding: 1rem;
            margin: 1rem 0;
        }

        .payment-history h4 {
            margin-bottom: 1rem;
            font-size: 1rem;
            font-weight: 600;
        }

        .payment-history table {
            width: 100%;
            border-collapse: collapse;
        }

        .payment-history th,
        .payment-history td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .payment-history th {
            background: var(--bg-secondary);
            font-weight: 600;
            font-size: 0.8rem;
        }

        .payment-history .amount {
            font-weight: 600;
            color: var(--success);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-approved {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .payment-history.empty {
            text-align: center;
            padding: 2rem;
        }

        /* Modal Actions */
        .modal-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 1.5rem;
            flex-wrap: wrap;
        }

        .btn-print, .btn-download {
            padding: 0.6rem 1.2rem;
            border-radius: 0.75rem;
            border: none;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-print { background: #64748b; color: white; }
        .btn-download { background: #10b981; color: white; }

        .btn-print:hover, .btn-download:hover {
            transform: translateY(-2px);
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
        .toast-custom.info { border-left: 4px solid var(--info); }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 1rem; }
            .filter-group { flex-wrap: wrap; }
            .occupant-profile { flex-direction: column; text-align: center; }
            .modal-actions { justify-content: center; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
            .filter-card { padding: 1rem; }
        }

        @media print {
            body * { visibility: hidden; }
            .print-occupant, .print-occupant * { visibility: visible; }
            .print-occupant { position: absolute; top: 0; left: 0; width: 100%; padding: 20px; }
            .modal-actions { display: none; }
        }

        .dropdown { position: relative; display: inline-block; }
        .dropdown-content {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            background: var(--card-bg);
            min-width: 180px;
            box-shadow: var(--shadow-lg);
            border-radius: 0.75rem;
            z-index: 100;
            margin-top: 5px;
            overflow: hidden;
            border: 1px solid var(--border-color);
        }
        .dropdown-content a {
            display: block;
            padding: 0.6rem 1rem;
            text-decoration: none;
            color: var(--text-primary);
            transition: background 0.3s;
            font-size: 0.85rem;
        }
        .dropdown-content a:hover { background: var(--bg-primary); }
        .dropdown:hover .dropdown-content { display: block; }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom" style="max-width: 400px; text-align: center;">
        <div class="modal-icon"><i class="fas fa-sign-out-alt" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem; display: block;"></i></div>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout from your landlord dashboard?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn btn-danger" id="confirmLogoutBtn">Logout</button>
            <button class="btn btn-secondary" id="cancelLogoutBtn">Cancel</button>
        </div>
    </div>
</div>

<!-- Occupant Modal -->
<div id="occupantModal" class="modal-custom">
    <div class="modal-content-custom" id="modalContent">
        <div class="modal-header-custom">
            <h3><i class="fas fa-user me-2" style="color: var(--primary-orange);"></i> Occupant Details</h3>
            <span class="close-modal" onclick="closeOccupantModal()">&times;</span>
        </div>
        <div id="modalBody">Loading...</div>
        <div class="modal-actions">
            <button class="btn-print" onclick="printOccupantDetails()"><i class="fas fa-print me-2"></i> Print</button>
            <button class="btn-download" onclick="downloadOccupantPDF()"><i class="fas fa-file-pdf me-2"></i> Download PDF</button>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="landlord_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="#">
                        <i class="fas fa-user me-1"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="change_password.php">
                        <i class="fas fa-key me-1"></i> Change Password
                    </a>
                </li>
                <?php if (!$no_hostel_assigned): ?>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_verify_receipts.php">
                        <i class="fas fa-receipt me-1"></i> Verify Receipts
                        <?php if ($pending_receipts_count > 0): ?>
                            <span class="badge-count"><?php echo $pending_receipts_count; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_issues.php">
                        <i class="fas fa-bug me-1"></i> Student Issues
                        <?php if ($open_issues_count > 0): ?>
                            <span class="badge-count"><?php echo $open_issues_count; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_hostel.php">
                        <i class="fas fa-building me-1"></i> Manage Hostel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_rooms.php">
                        <i class="fas fa-bed me-1"></i> Manage Rooms
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-primary-custom px-3 py-2" href="#" id="logoutBtn">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <?php if ($no_hostel_assigned): ?>
            <div class="no-hostel-banner">
                <i class="fas fa-building"></i>
                <h3>No Hostel Assigned Yet</h3>
                <p>You haven't been assigned to any hostel. Please contact the administrator.</p>
                <a href="contact_admin.php" class="btn btn-light mt-3" style="border-radius: 50px;">
                    <i class="fas fa-envelope me-2"></i> Contact Administrator
                </a>
            </div>
        <?php else: ?>
            <?php if ($pending_receipts_count > 0): ?>
            <div class="pending-alert">
                <div><i class="fas fa-receipt me-2"></i> <strong><?php echo $pending_receipts_count; ?> pending receipt(s)</strong> - Awaiting your verification</div>
                <a href="landlord_verify_receipts.php" class="btn btn-warning btn-sm" style="border-radius: 50px;">Verify Now <i class="fas fa-arrow-right ms-2"></i></a>
            </div>
            <?php endif; ?>
            
            <div class="welcome-banner">
                <h2><i class="fas fa-building me-2"></i> <?php echo htmlspecialchars($hostel['name']); ?></h2>
                <p><i class="fas fa-map-marker-alt me-2"></i> <?php echo htmlspecialchars($hostel['location']); ?>, <?php echo htmlspecialchars($hostel['city']); ?> &nbsp;|&nbsp; <i class="fas fa-phone me-2"></i> <?php echo htmlspecialchars($hostel['contact_phone'] ?? 'N/A'); ?></p>
                <div class="hostel-stats">
                    <span class="stat-chip"><i class="fas fa-bed me-1"></i> Total Rooms: <?php echo $stats['total_rooms']; ?></span>
                    <span class="stat-chip"><i class="fas fa-door-open me-1"></i> Available: <?php echo $stats['available_rooms']; ?></span>
                    <span class="stat-chip"><i class="fas fa-users me-1"></i> Occupied: <?php echo $stats['total_occupants']; ?></span>
                </div>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card" onclick="applyPaymentFilter('all')">
                    <i class="fas fa-users"></i>
                    <h3><?php echo $stats['total_occupants']; ?></h3>
                    <p>Total Occupants</p>
                </div>
                <div class="stat-card" onclick="applyPaymentFilter('all')">
                    <i class="fas fa-bed"></i>
                    <h3><?php echo $stats['available_rooms']; ?>/<?php echo $stats['total_rooms']; ?></h3>
                    <p>Available Rooms</p>
                </div>
                <div class="stat-card" onclick="applyPaymentFilter('paid')">
                    <i class="fas fa-check-circle"></i>
                    <h3 style="color: #10b981;"><?php echo $stats['room_fee_paid']; ?></h3>
                    <p>Fully Paid</p>
                </div>
                <div class="stat-card" onclick="applyPaymentFilter('partial')">
                    <i class="fas fa-chart-line"></i>
                    <h3 style="color: #f59e0b;"><?php echo $stats['room_fee_partial']; ?></h3>
                    <p>Partial Payment</p>
                </div>
                <div class="stat-card" onclick="applyPaymentFilter('owing')">
                    <i class="fas fa-times-circle"></i>
                    <h3 style="color: #ef4444;"><?php echo $stats['room_fee_owing']; ?></h3>
                    <p>Owing</p>
                </div>
                <div class="stat-card revenue">
                    <i class="fas fa-dollar-sign"></i>
                    <h3>₵<?php echo number_format($stats['total_revenue'], 2); ?></h3>
                    <p>Total Revenue</p>
                </div>
            </div>
            
            <!-- Filter Section -->
            <div class="filter-card">
                <div class="row g-3 align-items-center">
                    <div class="col-md-4">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" id="searchInput" list="studentNames" placeholder="Search by name, email, phone, or room..." value="<?php echo htmlspecialchars($search); ?>">
                            <datalist id="studentNames">
                                <?php foreach ($autocomplete_names as $name): ?>
                                    <option value="<?php echo htmlspecialchars($name); ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="filter-group">
                            <button class="filter-btn <?php echo $payment_filter == 'all' ? 'active' : ''; ?>" data-filter="all"><i class="fas fa-list me-1"></i> All</button>
                            <button class="filter-btn <?php echo $payment_filter == 'paid' ? 'active' : ''; ?>" data-filter="paid"><i class="fas fa-check-circle me-1"></i> Paid</button>
                            <button class="filter-btn <?php echo $payment_filter == 'partial' ? 'active' : ''; ?>" data-filter="partial"><i class="fas fa-chart-line me-1"></i> Partial</button>
                            <button class="filter-btn <?php echo $payment_filter == 'owing' ? 'active' : ''; ?>" data-filter="owing"><i class="fas fa-exclamation-triangle me-1"></i> Owing</button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex gap-2">
                            <select id="roomFilter" class="form-select" style="border-radius: 50px;">
                                <option value="all">All Rooms</option>
                                <?php foreach ($rooms_list as $room): ?>
                                    <option value="<?php echo htmlspecialchars($room['room_number']); ?>" <?php echo $room_filter == $room['room_number'] ? 'selected' : ''; ?>>
                                        Room <?php echo htmlspecialchars($room['room_number']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button id="searchBtn" class="search-btn"><i class="fas fa-search me-1"></i> Search</button>
                            <div class="dropdown">
                                <button class="export-btn"><i class="fas fa-download me-1"></i> Export <i class="fas fa-chevron-down ms-1"></i></button>
                                <div class="dropdown-content">
                                    <a href="#" onclick="exportToCSV()"><i class="fas fa-file-csv me-2"></i> CSV</a>
                                    <a href="#" onclick="exportToPDF()"><i class="fas fa-file-pdf me-2"></i> PDF</a>
                                    <a href="#" onclick="exportToExcel()"><i class="fas fa-file-excel me-2"></i> Excel</a>
                                    <a href="#" onclick="printReport()"><i class="fas fa-print me-2"></i> Print</a>
                                </div>
                            </div>
                            <a href="?clear=1" class="clear-filters"><i class="fas fa-times me-1"></i> Clear</a>
                        </div>
                    </div>
                </div>
                <div class="result-count"><i class="fas fa-users me-2"></i> Showing <?php echo count($occupants); ?> of <?php echo $stats['total_occupants']; ?> occupants</div>
            </div>
            
            <!-- Occupants Table -->
            <div class="card-custom" style="background: var(--card-bg); border-radius: 1rem; border: 1px solid var(--border-color); overflow: hidden;" id="reportContent">
                <div class="p-3 border-bottom" style="background: var(--bg-primary);">
                    <h5 class="mb-0"><i class="fas fa-users me-2" style="color: var(--primary-orange);"></i> Current Occupants</h5>
                </div>
                <?php if (count($occupants) > 0): ?>
                <div class="table-container">
                    <table class="table-custom" id="occupantsTable">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Contact</th>
                                <th>Room</th>
                                <th>Fee (₵)</th>
                                <th>Paid (₵)</th>
                                <th>Balance (₵)</th>
                                <th>Status</th>
                                <th>Check-in</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($occupants as $occ): 
                                $balance = floatval($occ['room_fee_balance']);
                                $total_paid = floatval($occ['total_paid']);
                                $status_class = '';
                                $status_text = '';
                                if ($balance <= 0) {
                                    $status_class = 'badge-paid';
                                    $status_text = '<i class="fas fa-check-circle"></i> Fully Paid';
                                } elseif ($occ['payment_status'] == 'partial') {
                                    $status_class = 'badge-partial';
                                    $status_text = '<i class="fas fa-chart-line"></i> Partial';
                                } else {
                                    $status_class = 'badge-owing';
                                    $status_text = '<i class="fas fa-times-circle"></i> Owing';
                                }
                            ?>
                            <tr data-occupant-id="<?php echo $occ['id']; ?>" onclick="showOccupantDetails(<?php echo $occ['id']; ?>)">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if (!empty($occ['profile_image']) && file_exists($occ['profile_image'])): ?>
                                            <img src="<?php echo htmlspecialchars($occ['profile_image']); ?>" class="profile-avatar">
                                        <?php else: ?>
                                            <div class="profile-avatar"><?php echo strtoupper(substr($occ['full_name'], 0, 1)); ?></div>
                                        <?php endif; ?>
                                        <div><strong><?php echo htmlspecialchars($occ['full_name']); ?></strong></div>
                                    </div>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($occ['email']); ?><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($occ['phone']); ?></small>
                                </td>
                                <td>
                                    Room <?php echo htmlspecialchars($occ['room_number']); ?><br>
                                    <small class="text-muted"><?php echo ucfirst(str_replace('_', ' ', $occ['room_type'])); ?></small>
                                </td>
                                <td>₵<?php echo number_format($occ['room_fee_amount'], 2); ?></td>
                                <td>₵<?php echo number_format($total_paid, 2); ?></td>
                                <td>₵<?php echo number_format($balance, 2); ?></td>
                                <td><span class="<?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                                <td><?php echo date('M d, Y', strtotime($occ['check_in_date'])); ?></td>
                                <td>
                                    <?php if ($occ['payment_status'] == 'partial' && $balance > 0): ?>
                                        <form method="POST" action="collect_balance.php" onclick="event.stopPropagation()">
                                            <input type="hidden" name="occupant_id" value="<?php echo $occ['id']; ?>">
                                            <input type="hidden" name="amount" value="<?php echo $balance; ?>">
                                            <button type="submit" class="btn-collect" onclick="return confirm('Collect remaining balance of ₵<?php echo number_format($balance, 2); ?> from <?php echo htmlspecialchars($occ['full_name']); ?>?')">
                                                <i class="fas fa-hand-holding-usd"></i> Collect
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-users fa-3x mb-3" style="color: var(--text-secondary);"></i>
                    <p class="text-muted">No occupants found matching your filters.</p>
                    <a href="?clear=1" class="btn btn-primary btn-sm" style="border-radius: 50px;">Clear Filters</a>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Quick Actions -->
            <div class="card-custom mt-4" style="background: var(--card-bg); border-radius: 1rem; border: 1px solid var(--border-color); padding: 1.5rem;">
                <h5 class="mb-3"><i class="fas fa-tasks me-2" style="color: var(--primary-orange);"></i> Quick Actions</h5>
                <div class="quick-actions">
                    <a href="manage_rooms.php?hostel_id=<?php echo $hostel_id; ?>" class="quick-btn"><i class="fas fa-bed me-2"></i> Manage Rooms</a>
                    <a href="landlord_verify_receipts.php" class="quick-btn"><i class="fas fa-receipt me-2"></i> Verify Receipts<?php if ($pending_receipts_count > 0): ?><span class="badge-count" style="background: var(--danger);"><?php echo $pending_receipts_count; ?></span><?php endif; ?></a>
                    <a href="landlord_issues.php" class="quick-btn"><i class="fas fa-bug me-2"></i> Student Issues<?php if ($open_issues_count > 0): ?><span class="badge-count" style="background: var(--danger);"><?php echo $open_issues_count; ?></span><?php endif; ?></a>
                    <a href="payment_history.php" class="quick-btn"><i class="fas fa-history me-2"></i> Payment History</a>
                    <a href="reports.php" class="quick-btn"><i class="fas fa-chart-bar me-2"></i> Reports</a>
                </div>
            </div>
            
            <!-- Hostel Information -->
            <div class="card-custom mt-4" style="background: var(--card-bg); border-radius: 1rem; border: 1px solid var(--border-color); padding: 1.5rem;">
                <h5 class="mb-3"><i class="fas fa-building me-2" style="color: var(--primary-orange);"></i> Hostel Information</h5>
                <div class="info-row"><span class="info-label">Hostel Name:</span><span class="info-value"><?php echo htmlspecialchars($hostel['name']); ?></span></div>
                <div class="info-row"><span class="info-label">Location:</span><span class="info-value"><?php echo htmlspecialchars($hostel['location']); ?></span></div>
                <div class="info-row"><span class="info-label">City:</span><span class="info-value"><?php echo htmlspecialchars($hostel['city']); ?></span></div>
                <div class="info-row"><span class="info-label">Contact Person:</span><span class="info-value"><?php echo htmlspecialchars($hostel['contact_person'] ?? 'Not specified'); ?></span></div>
                <div class="info-row"><span class="info-label">Contact Phone:</span><span class="info-value"><?php echo htmlspecialchars($hostel['contact_phone'] ?? 'Not specified'); ?></span></div>
                <?php if (!empty($hostel['bank_name'])): ?>
                <div class="info-row"><span class="info-label">Bank Name:</span><span class="info-value"><?php echo htmlspecialchars($hostel['bank_name']); ?></span></div>
                <?php endif; ?>
                <?php if (!empty($hostel['bank_account'])): ?>
                <div class="info-row"><span class="info-label">Bank Account:</span><span class="info-value">****<?php echo htmlspecialchars(substr($hostel['bank_account'], -4)); ?></span></div>
                <?php endif; ?>
                <div class="info-row"><span class="info-label">Registration Date:</span><span class="info-value"><?php echo date('F d, Y', strtotime($hostel['created_at'])); ?></span></div>
            </div>
        <?php endif; ?>
    </div>
</div>

<div id="pdf-export-content" style="display: none;">
    <div class="pdf-header"><h1><?php echo htmlspecialchars($hostel['name'] ?? 'Hostel Connect'); ?></h1><p>Occupants Report - <?php echo date('F d, Y'); ?></p></div>
    <div id="pdf-table-content"></div>
    <div class="pdf-footer"><p>Generated by Hostel Connect</p></div>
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
            showToast(newTheme === 'dark' ? 'Dark mode enabled' : 'Light mode enabled', 'success');
        });
    }

    // Search and Filter Functions
    function performSearch() {
        const search = document.getElementById('searchInput').value;
        const roomFilter = document.getElementById('roomFilter').value;
        let paymentFilter = getActivePaymentFilter();
        let url = '?';
        if (search) url += 'search=' + encodeURIComponent(search) + '&';
        if (paymentFilter && paymentFilter !== 'all') url += 'payment_filter=' + paymentFilter + '&';
        if (roomFilter && roomFilter !== 'all') url += 'room_filter=' + roomFilter;
        window.location.href = url;
    }
    
    function getActivePaymentFilter() {
        let activeFilter = 'all';
        document.querySelectorAll('.filter-btn').forEach(btn => {
            if (btn.classList.contains('active')) {
                activeFilter = btn.getAttribute('data-filter');
            }
        });
        return activeFilter;
    }
    
    function applyPaymentFilter(filter) {
        const search = document.getElementById('searchInput').value;
        const roomFilter = document.getElementById('roomFilter').value;
        let url = '?';
        if (search) url += 'search=' + encodeURIComponent(search) + '&';
        url += 'payment_filter=' + filter + '&';
        if (roomFilter && roomFilter !== 'all') url += 'room_filter=' + roomFilter;
        window.location.href = url;
    }
    
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const filter = this.getAttribute('data-filter');
            applyPaymentFilter(filter);
        });
    });
    
    document.getElementById('searchBtn')?.addEventListener('click', performSearch);
    document.getElementById('searchInput')?.addEventListener('keypress', function(e) { if (e.key === 'Enter') performSearch(); });

    // Export Functions
    function exportToCSV() {
        const table = document.getElementById('occupantsTable');
        if (!table || table.querySelectorAll('tbody tr').length === 0) { showToast('No data to export', 'error'); return; }
        let csv = [];
        let headers = [];
        for (let th of table.querySelectorAll('thead th')) headers.push(th.innerText);
        csv.push(headers.join(','));
        for (let row of table.querySelectorAll('tbody tr')) {
            let rowData = [];
            for (let cell of row.querySelectorAll('td')) {
                let text = cell.innerText.trim().replace(/[^\w\s,.-]/g, '');
                if (text.includes(',')) text = '"' + text + '"';
                rowData.push(text);
            }
            csv.push(rowData.join(','));
        }
        const blob = new Blob(["\uFEFF" + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.href = url;
        link.setAttribute('download', 'occupants_' + new Date().toISOString().slice(0,19) + '.csv');
        document.body.appendChild(link); link.click(); document.body.removeChild(link);
        URL.revokeObjectURL(url);
        showToast('CSV exported successfully!', 'success');
    }
    
    function exportToPDF() {
        const table = document.getElementById('occupantsTable');
        if (!table || table.querySelectorAll('tbody tr').length === 0) { showToast('No data to export', 'error'); return; }
        const pdfContent = document.getElementById('pdf-export-content');
        const pdfTableDiv = document.getElementById('pdf-table-content');
        const tableClone = table.cloneNode(true);
        pdfTableDiv.innerHTML = '<h3>Occupants List</h3>' + tableClone.outerHTML;
        const opt = { margin: [0.5,0.5,0.5,0.5], filename: 'occupants_report.pdf', image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2 }, jsPDF: { unit: 'in', format: 'a4', orientation: 'landscape' } };
        html2pdf().set(opt).from(pdfContent).save().then(() => showToast('PDF exported successfully!', 'success')).catch(() => showToast('Error generating PDF', 'error'));
    }
    
    function exportToExcel() {
        const table = document.getElementById('occupantsTable');
        if (!table || table.querySelectorAll('tbody tr').length === 0) { showToast('No data to export', 'error'); return; }
        let html = `<html><head><meta charset="UTF-8"><title>Occupants Report</title></head><body><h1>Occupants Report</h1>` + table.outerHTML + `</body></html>`;
        const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.href = url;
        link.setAttribute('download', 'occupants_' + new Date().toISOString().slice(0,19) + '.xls');
        document.body.appendChild(link); link.click(); document.body.removeChild(link);
        URL.revokeObjectURL(url);
        showToast('Excel file exported successfully!', 'success');
    }
    
    function printReport() {
        const table = document.getElementById('occupantsTable');
        if (!table || table.querySelectorAll('tbody tr').length === 0) { showToast('No data to print', 'error'); return; }
        const printWindow = window.open('', '_blank');
        printWindow.document.write(`<html><head><title>Occupants Report</title><style>body{font-family:Poppins;padding:20px;}table{border-collapse:collapse;width:100%;}th,td{border:1px solid #ddd;padding:8px;text-align:left;}th{background:#667eea;color:white;}</style></head><body><h1><?php echo addslashes($hostel['name']); ?></h1><p>Generated: <?php echo date('F d, Y'); ?></p>` + table.outerHTML + `<p style="margin-top:20px;font-size:12px;color:#999;">Generated by Hostel Connect</p></body></html>`);
        printWindow.document.close();
        printWindow.print();
    }

    let currentOccupantData = null;
    
    function showOccupantDetails(occupantId) {
        fetch('get_occupant_details.php?id=' + occupantId)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    currentOccupantData = data;
                    
                    let paymentHtml = '';
                    if (data.payment_history && data.payment_history.length > 0) {
                        paymentHtml = `
                            <div class="payment-history">
                                <h4><i class="fas fa-history me-2"></i> Payment History</h4>
                                <div class="table-responsive">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Amount</th>
                                                <th>Reference</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                        `;
                        data.payment_history.forEach(p => {
                            const transactionRef = (p.transaction_reference && p.transaction_reference !== 'N/A' && p.transaction_reference !== '0') 
                                ? p.transaction_reference 
                                : '—';
                            
                            paymentHtml += `
                                <tr>
                                    <td>${p.payment_date}</td>
                                    <td class="amount">₵${parseFloat(p.amount).toFixed(2)}</td>
                                    <td>${transactionRef}</td>
                                    <td><span class="status-badge status-approved"><i class="fas fa-check-circle me-1"></i> ${p.status}</span></td>
                                </tr>
                            `;
                        });
                        paymentHtml += `
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        `;
                    } else {
                        paymentHtml = `
                            <div class="payment-history empty">
                                <i class="fas fa-receipt fa-2x mb-2 d-block" style="color: var(--text-secondary);"></i>
                                <p>No payment records found</p>
                            </div>
                        `;
                    }
                    
                    const profileImg = (data.profile_image && data.profile_image !== 'null' && data.profile_image !== '') 
                        ? `<img src="${data.profile_image}" class="profile-large" onerror="this.onerror=null; this.src='';">` 
                        : `<div class="profile-large"><i class="fas fa-user"></i></div>`;
                    
                    document.getElementById('modalBody').innerHTML = `
                        <div class="occupant-profile">
                            ${profileImg}
                            <div class="occupant-basic">
                                <h4>${escapeHtml(data.full_name)}</h4>
                                <p><i class="fas fa-envelope me-2"></i> ${escapeHtml(data.email)}</p>
                                <p><i class="fas fa-phone me-2"></i> ${escapeHtml(data.phone)}</p>
                                <p><i class="fas fa-calendar-alt me-2"></i> Joined: ${data.registered_date}</p>
                            </div>
                        </div>
                        <div class="info-row"><span class="info-label">Room:</span><span class="info-value">${escapeHtml(data.room_number)} (${escapeHtml(data.room_type)})</span></div>
                        <div class="info-row"><span class="info-label">Check-in Date:</span><span class="info-value">${data.check_in_date}</span></div>
                        <div class="info-row"><span class="info-label">Total Fee:</span><span class="info-value">₵${parseFloat(data.room_fee_amount).toFixed(2)}</span></div>
                        <div class="info-row"><span class="info-label">Amount Paid:</span><span class="info-value">₵${parseFloat(data.total_paid).toFixed(2)}</span></div>
                        <div class="info-row"><span class="info-label">Balance:</span><span class="info-value"><strong>₵${parseFloat(data.room_fee_balance).toFixed(2)}</strong></span></div>
                        <div class="info-row"><span class="info-label">Payment Status:</span><span class="info-value">${data.payment_status_label}</span></div>
                        ${paymentHtml}
                    `;
                    document.getElementById('occupantModal').classList.add('active');
                } else {
                    showToast(data.message || 'Could not load occupant details', 'error');
                }
            }).catch(err => {
                console.error('Error:', err);
                showToast('Error loading occupant details. Please try again.', 'error');
            });
    }
    
    function closeOccupantModal() { document.getElementById('occupantModal').classList.remove('active'); }
    
    function escapeHtml(str) { 
        if (!str) return ''; 
        return str.replace(/[&<>]/g, function(m) { 
            if (m === '&') return '&amp;'; 
            if (m === '<') return '&lt;'; 
            if (m === '>') return '&gt;'; 
            return m; 
        }); 
    }

    function printOccupantDetails() {
        if (!currentOccupantData) { showToast('No data to print', 'error'); return; }
        const modalContent = document.getElementById('modalContent').cloneNode(true);
        const actions = modalContent.querySelector('.modal-actions');
        if (actions) actions.remove();
        const printWindow = window.open('', '_blank');
        printWindow.document.write(`<html><head><title>Occupant Details - ${escapeHtml(currentOccupantData.full_name)}</title><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet"><style>body{font-family:'Poppins',sans-serif;padding:20px;}.info-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #eee;}.info-label{font-weight:600;width:150px;}.info-value{flex:1;}.occupant-profile{display:flex;gap:20px;margin-bottom:20px;align-items:center;}.profile-large{width:100px;height:100px;border-radius:50%;object-fit:cover;}.payment-history table{width:100%;border-collapse:collapse;}.payment-history th,.payment-history td{border:1px solid #ddd;padding:8px;text-align:left;}.payment-history th{background:#667eea;color:white;}</style></head><body>${modalContent.innerHTML}<p style="margin-top:20px;text-align:center;font-size:12px;">Printed from Hostel Connect - <?php echo date('Y-m-d H:i:s'); ?></p></body></html>`);
        printWindow.document.close();
        printWindow.print();
    }

    function downloadOccupantPDF() {
        if (!currentOccupantData) { showToast('No occupant data to download', 'error'); return; }
        const d = currentOccupantData;
        
        let paymentRows = '';
        if (d.payment_history && d.payment_history.length) {
            d.payment_history.forEach(p => {
                const transactionRef = (p.transaction_reference && p.transaction_reference !== 'N/A' && p.transaction_reference !== '0') 
                    ? p.transaction_reference 
                    : '—';
                paymentRows += `<tr>
                    <td>${p.payment_date}</td>
                    <td>₵${parseFloat(p.amount).toFixed(2)}</td>
                    <td>${transactionRef}</td>
                    <td><span style="background:#28a745; color:white; padding:2px 8px; border-radius:20px;">${p.status}</span></td>
                </tr>`;
            });
        } else {
            paymentRows = '<tr><td colspan="4" style="text-align:center;">No payment records found</td></tr>';
        }
        
        const profileImageHtml = (d.profile_image && d.profile_image !== 'null' && d.profile_image !== '') 
            ? `<img src="${d.profile_image}" style="width:100px; height:100px; border-radius:50%; object-fit:cover; border:3px solid #f97316;">` 
            : `<div style="width:100px; height:100px; border-radius:50%; background:#f97316; display:flex; align-items:center; justify-content:center; font-size:3rem; color:white;">${d.full_name.charAt(0)}</div>`;
        
        const html = `<!DOCTYPE html>
        <html>
        <head><meta charset="UTF-8"><title>Occupant Details - ${escapeHtml(d.full_name)}</title>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
        <style>
            body { font-family: 'Poppins', sans-serif; padding: 20px; }
            .container { max-width: 800px; margin: 0 auto; }
            .header { border-bottom: 2px solid #f97316; margin-bottom: 20px; }
            .header h2 { color: #f97316; margin: 0; }
            .profile-section { display: flex; gap: 20px; margin-bottom: 20px; align-items: center; }
            .info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #eee; }
            .info-label { font-weight: 600; width: 150px; }
            .info-value { flex: 1; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
            th { background: #f97316; color: white; }
            .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #999; }
        </style>
        </head>
        <body>
            <div class="container">
                <div class="header"><h2>Occupant Details</h2></div>
                <div class="profile-section">
                    ${profileImageHtml}
                    <div><h3>${escapeHtml(d.full_name)}</h3><p>📧 ${escapeHtml(d.email)}</p><p>📞 ${escapeHtml(d.phone)}</p><p>📅 Joined: ${d.registered_date}</p></div>
                </div>
                <div class="info-row"><div class="info-label">Room:</div><div class="info-value">${escapeHtml(d.room_number)} (${escapeHtml(d.room_type)})</div></div>
                <div class="info-row"><div class="info-label">Check-in Date:</div><div class="info-value">${d.check_in_date}</div></div>
                <div class="info-row"><div class="info-label">Total Fee:</div><div class="info-value">₵${parseFloat(d.room_fee_amount).toFixed(2)}</div></div>
                <div class="info-row"><div class="info-label">Amount Paid:</div><div class="info-value">₵${parseFloat(d.total_paid).toFixed(2)}</div></div>
                <div class="info-row"><div class="info-label">Balance:</div><div class="info-value"><strong>₵${parseFloat(d.room_fee_balance).toFixed(2)}</strong></div></div>
                <div class="info-row"><div class="info-label">Payment Status:</div><div class="info-value">${d.payment_status_label}</div></div>
                <div style="margin-top:20px;"><h4>Payment History</h4></table><thead><tr><th>Date</th><th>Amount</th><th>Reference</th><th>Status</th></tr></thead><tbody>${paymentRows}</tbody></table></div>
                <div class="footer">Generated from Hostel Connect on <?php echo date('F d, Y H:i:s'); ?> (Ghana Time)</div>
            </div>
        </body>
        </html>`;
        
        const pdfWindow = window.open('', '_blank');
        pdfWindow.document.write(html);
        pdfWindow.document.close();
        showToast('PDF window opened. Use "Save as PDF" in print dialog.', 'info');
    }

    function showToast(msg, type) {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast-custom ${type}`;
        toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle')}"></i><div>${msg}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 300); }, 5000);
    }

    // Logout Modal Functions
    function showLogoutModal(e) { e.preventDefault(); document.getElementById('logoutModal').classList.add('active'); }
    function closeLogoutModal() { document.getElementById('logoutModal').classList.remove('active'); }
    function confirmLogout() { window.location.href = 'logout.php'; }
    
    document.getElementById('logoutBtn')?.addEventListener('click', showLogoutModal);
    document.getElementById('confirmLogoutBtn')?.addEventListener('click', confirmLogout);
    document.getElementById('cancelLogoutBtn')?.addEventListener('click', closeLogoutModal);
    
    window.onclick = function(e) { 
        if (e.target == document.getElementById('logoutModal')) closeLogoutModal(); 
        if (e.target == document.getElementById('occupantModal')) closeOccupantModal(); 
    }
    
    <?php if ($hostel && $stats['total_occupants'] > 0 && !$no_hostel_assigned): ?>
    showToast('Welcome to <?php echo addslashes($hostel['name']); ?>!', 'info');
    <?php endif; ?>
    <?php if ($pending_receipts_count > 0 && !$no_hostel_assigned): ?>
    showToast('You have <?php echo $pending_receipts_count; ?> pending receipt(s) to verify!', 'info');
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>