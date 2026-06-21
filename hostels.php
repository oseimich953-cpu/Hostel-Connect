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

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get user data for student role
$user = null;
if ($user_role === 'student') {
    $user_result = $conn->query("SELECT * FROM users WHERE id = $user_id");
    $user = $user_result->fetch_assoc();
}

$search = $_GET['search'] ?? '';
$location_filter = $_GET['location'] ?? '';
$room_type_filter = $_GET['room_type'] ?? '';
$min_price = $_GET['min_price'] ?? '';
$max_price = $_GET['max_price'] ?? '';
$sort_by = $_GET['sort'] ?? 'name_asc';

// ===== FETCH DATA FOR AUTOCOMPLETE =====
$suggestions = [];
$names_result = $conn->query("SELECT name FROM hostels WHERE is_active = 1 OR status = 'active' LIMIT 20");
while ($row = $names_result->fetch_assoc()) {
    $suggestions[] = $row['name'];
}
$locations_result = $conn->query("SELECT DISTINCT location, city FROM hostels WHERE is_active = 1 OR status = 'active' LIMIT 20");
while ($row = $locations_result->fetch_assoc()) {
    if (!empty($row['location'])) $suggestions[] = $row['location'];
    if (!empty($row['city'])) $suggestions[] = $row['city'];
}
$suggestions = array_unique($suggestions);

// ===== FIXED: CORRECT OCCUPANCY CALCULATION =====
// Calculate occupancy based on rooms that are FULLY occupied (no spots left)
$query = "SELECT h.*,
          (SELECT COUNT(*) FROM rooms WHERE hostel_id = h.id AND is_active = 1) as total_rooms,
          (SELECT COUNT(*) 
           FROM rooms rm 
           WHERE rm.hostel_id = h.id 
             AND rm.is_active = 1
             AND (
                 SELECT COUNT(*) 
                 FROM occupants o 
                 WHERE o.room_id = rm.id 
                 AND o.status IN ('active', 'approved', 'confirmed')
             ) >= rm.capacity
          ) as fully_occupied_rooms,
          (SELECT MIN(price_per_year) FROM rooms WHERE hostel_id = h.id AND is_available = 1) as min_room_price,
          (SELECT COUNT(*) FROM rooms WHERE hostel_id = h.id AND is_available = 1) as available_rooms_count
          FROM hostels h 
          WHERE (h.is_active = 1 OR h.status = 'active')";

$params = [];
$types = "";

if (!empty($search)) {
    $query .= " AND (h.name LIKE ? OR h.location LIKE ? OR h.city LIKE ? OR h.description LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= "ssss";
}

if (!empty($location_filter)) {
    $query .= " AND (h.location LIKE ? OR h.city LIKE ?)";
    $location_term = "%$location_filter%";
    $params[] = $location_term;
    $params[] = $location_term;
    $types .= "ss";
}

if (!empty($min_price)) {
    $query .= " AND EXISTS (SELECT 1 FROM rooms WHERE hostel_id = h.id AND price_per_year >= ? AND is_available = 1)";
    $params[] = (float)$min_price;
    $types .= "d";
}

if (!empty($max_price)) {
    $query .= " AND EXISTS (SELECT 1 FROM rooms WHERE hostel_id = h.id AND price_per_year <= ? AND is_available = 1)";
    $params[] = (float)$max_price;
    $types .= "d";
}

if (!empty($room_type_filter)) {
    $query .= " AND EXISTS (SELECT 1 FROM rooms WHERE hostel_id = h.id AND room_type = ? AND is_available = 1)";
    $params[] = $room_type_filter;
    $types .= "s";
}

switch ($sort_by) {
    case 'price_asc':
        $query .= " ORDER BY min_room_price ASC";
        break;
    case 'price_desc':
        $query .= " ORDER BY min_room_price DESC";
        break;
    case 'name_desc':
        $query .= " ORDER BY h.name DESC";
        break;
    default:
        $query .= " ORDER BY h.name ASC";
}

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$hostels = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get unique locations for dropdown
$locations_result = $conn->query("SELECT DISTINCT location, city FROM hostels WHERE is_active = 1 OR status = 'active' ORDER BY location");
$locations = $locations_result ? $locations_result->fetch_all(MYSQLI_ASSOC) : [];

// Price range
$price_range_result = $conn->query("SELECT MIN(price_per_year) as min_price, MAX(price_per_year) as max_price FROM rooms WHERE is_available = 1");
$price_range = $price_range_result ? $price_range_result->fetch_assoc() : ['min_price' => 0, 'max_price' => 0];

// Room types mapping
$room_types = [
    '1_in_room' => '1 in a room',
    '2_in_room' => '2 in a room',
    '3_in_room' => '3 in a room',
    '4_in_room' => '4 in a room',
    '5_in_room' => '5 in a room',
    '6_in_room' => '6 in a room',
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Browse Hostels - Hostel Connect</title>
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

        /* Filter Card */
        .filter-card {
            background: var(--card-bg);
            border-radius: 1.25rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
        }

        .search-input-group {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }

        .search-input-group input {
            flex: 1;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .search-input-group input:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .search-input-group button {
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-weight: 600;
            transition: all 0.3s;
        }

        .search-input-group button:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
        }

        .form-label-custom {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 0.25rem;
            display: block;
        }

        .form-control-custom, .form-select-custom {
            width: 100%;
            padding: 0.6rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Poppins', sans-serif;
        }

        .form-control-custom:focus, .form-select-custom:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .price-range {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .price-range input {
            width: 100%;
        }

        .filter-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1rem;
        }

        .btn-apply {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            padding: 0.5rem 1.5rem;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-apply:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,185,129,0.3);
        }

        .clear-filters {
            color: var(--danger);
            text-decoration: none;
            font-size: 0.85rem;
        }

        .clear-filters:hover {
            text-decoration: underline;
        }

        /* Sort Bar */
        .sort-bar {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 1rem;
        }

        .sort-select {
            padding: 0.5rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--card-bg);
            color: var(--text-primary);
            font-family: 'Poppins', sans-serif;
        }

        .result-count {
            padding: 0.75rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            margin-top: 1rem;
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        /* Hostels Grid */
        .hostels-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 1.5rem;
        }

        .hostel-card {
            background: var(--card-bg);
            border-radius: 1.25rem;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        .hostel-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .hostel-image {
            height: 200px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .hostel-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .hostel-image i {
            font-size: 3rem;
            color: rgba(255,255,255,0.5);
        }

        .hostel-badge {
            position: absolute;
            top: 0.75rem;
            right: 0.75rem;
            background: var(--success);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .hostel-info {
            padding: 1.25rem;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .hostel-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 0.25rem;
        }

        .hostel-location {
            color: var(--text-secondary);
            font-size: 0.8rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .hostel-price {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--primary-orange);
            margin-bottom: 0.75rem;
        }

        /* Progress Bar */
        .occupancy-container {
            margin: 0.75rem 0;
        }

        .progress-label {
            display: flex;
            justify-content: space-between;
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-bottom: 0.25rem;
        }

        .progress-bar-bg {
            background: var(--border-color);
            border-radius: 10px;
            overflow: hidden;
            height: 8px;
        }

        .progress-bar-fill {
            background: var(--primary-orange);
            width: 0%;
            height: 100%;
            border-radius: 10px;
            transition: width 0.5s ease;
        }

        .progress-bar-fill.high { background: var(--danger); }
        .progress-bar-fill.medium { background: var(--warning); }
        .progress-bar-fill.low { background: var(--success); }

        .hostel-rooms {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
        }

        .amenities {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 0.5rem 0;
        }

        .amenity-tag {
            background: var(--bg-primary);
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            color: var(--text-secondary);
        }

        .btn-view {
            display: inline-block;
            width: 100%;
            padding: 0.7rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            text-align: center;
            text-decoration: none;
            border-radius: 0.75rem;
            font-weight: 600;
            transition: all 0.3s;
            margin-top: auto;
        }

        .btn-view:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .no-results {
            text-align: center;
            padding: 3rem;
            background: var(--card-bg);
            border-radius: 1.25rem;
            border: 1px solid var(--border-color);
        }

        .no-results i {
            font-size: 3rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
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

        /* Responsive */
        @media (max-width: 768px) {
            .hostels-grid { grid-template-columns: 1fr; }
            .filter-grid { grid-template-columns: 1fr; }
            .search-input-group { flex-direction: column; }
            .search-input-group button { width: 100%; }
            .price-range { flex-direction: column; }
            .filter-actions { flex-direction: column; align-items: stretch; }
            .btn-apply, .clear-filters { text-align: center; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-icon"><i class="fas fa-sign-out-alt" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem; display: block;"></i></div>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn btn-danger" onclick="confirmLogout()">Logout</button>
            <button class="btn btn-secondary" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="<?php echo $user_role === 'student' ? 'student_dashboard.php' : 'landlord_dashboard.php'; ?>">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="<?php echo $user_role === 'student' ? 'student_dashboard.php' : 'landlord_dashboard.php'; ?>">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2 active" href="hostels.php">
                        <i class="fas fa-building me-1"></i> Browse
                    </a>
                </li>
                <?php if ($user_role === 'student'): ?>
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
                <?php endif; ?>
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

<main class="container py-4">
    <!-- Filter Section -->
    <div class="filter-card">
        <form method="GET" action="hostels.php" id="filterForm">
            <div class="search-input-group">
                <input type="text" name="search" list="searchSuggestions" placeholder="🔍 Search by hostel name, location, or description..." value="<?php echo htmlspecialchars($search); ?>" autocomplete="off">
                <datalist id="searchSuggestions">
                    <?php foreach ($suggestions as $suggestion): ?>
                        <option value="<?php echo htmlspecialchars($suggestion); ?>">
                    <?php endforeach; ?>
                </datalist>
                <button type="submit"><i class="fas fa-search me-2"></i> Search</button>
            </div>
            
            <div class="filter-grid">
                <div>
                    <label class="form-label-custom"><i class="fas fa-map-marker-alt me-1"></i> Location</label>
                    <select name="location" class="form-select-custom">
                        <option value="">All Locations</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo htmlspecialchars($loc['location'] ?? $loc['city']); ?>" <?php echo $location_filter == ($loc['location'] ?? $loc['city']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($loc['location'] ?? $loc['city']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="form-label-custom"><i class="fas fa-bed me-1"></i> Room Type</label>
                    <select name="room_type" class="form-select-custom">
                        <option value="">All Types</option>
                        <?php foreach ($room_types as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo $room_type_filter == $value ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="form-label-custom"><i class="fas fa-dollar-sign me-1"></i> Price (₵/year)</label>
                    <div class="price-range">
                        <input type="number" name="min_price" class="form-control-custom" placeholder="Min" value="<?php echo $min_price; ?>">
                        <span>-</span>
                        <input type="number" name="max_price" class="form-control-custom" placeholder="Max" value="<?php echo $max_price; ?>">
                    </div>
                </div>
            </div>
            
            <div class="filter-actions">
                <button type="submit" class="btn-apply"><i class="fas fa-filter me-2"></i> Apply Filters</button>
                <a href="hostels.php" class="clear-filters"><i class="fas fa-times me-1"></i> Clear All</a>
            </div>
        </form>
        
        <div class="sort-bar">
            <select class="sort-select" onchange="window.location.href=this.value">
                <option value="?sort=name_asc<?php echo $search ? '&search='.urlencode($search) : ''; ?><?php echo $location_filter ? '&location='.urlencode($location_filter) : ''; ?><?php echo $room_type_filter ? '&room_type='.urlencode($room_type_filter) : ''; ?><?php echo $min_price ? '&min_price='.$min_price : ''; ?><?php echo $max_price ? '&max_price='.$max_price : ''; ?>" <?php echo $sort_by == 'name_asc' ? 'selected' : ''; ?>>Sort: Name A-Z</option>
                <option value="?sort=name_desc<?php echo $search ? '&search='.urlencode($search) : ''; ?><?php echo $location_filter ? '&location='.urlencode($location_filter) : ''; ?><?php echo $room_type_filter ? '&room_type='.urlencode($room_type_filter) : ''; ?><?php echo $min_price ? '&min_price='.$min_price : ''; ?><?php echo $max_price ? '&max_price='.$max_price : ''; ?>" <?php echo $sort_by == 'name_desc' ? 'selected' : ''; ?>>Sort: Name Z-A</option>
                <option value="?sort=price_asc<?php echo $search ? '&search='.urlencode($search) : ''; ?><?php echo $location_filter ? '&location='.urlencode($location_filter) : ''; ?><?php echo $room_type_filter ? '&room_type='.urlencode($room_type_filter) : ''; ?><?php echo $min_price ? '&min_price='.$min_price : ''; ?><?php echo $max_price ? '&max_price='.$max_price : ''; ?>" <?php echo $sort_by == 'price_asc' ? 'selected' : ''; ?>>Sort: Price Low to High</option>
                <option value="?sort=price_desc<?php echo $search ? '&search='.urlencode($search) : ''; ?><?php echo $location_filter ? '&location='.urlencode($location_filter) : ''; ?><?php echo $room_type_filter ? '&room_type='.urlencode($room_type_filter) : ''; ?><?php echo $min_price ? '&min_price='.$min_price : ''; ?><?php echo $max_price ? '&max_price='.$max_price : ''; ?>" <?php echo $sort_by == 'price_desc' ? 'selected' : ''; ?>>Sort: Price High to Low</option>
            </select>
        </div>
        
        <div class="result-count">
            <i class="fas fa-building me-2"></i> Found <strong><?php echo count($hostels); ?></strong> hostel(s) matching your criteria
        </div>
    </div>
    
    <!-- Hostels Grid -->
    <?php if (count($hostels) > 0): ?>
    <div class="hostels-grid">
        <?php foreach ($hostels as $hostel): 
            $amenities = [];
            if (!empty($hostel['amenities'])) {
                if (is_string($hostel['amenities']) && strpos($hostel['amenities'], '[') === 0) {
                    $amenities = json_decode($hostel['amenities'], true);
                    if (!is_array($amenities)) $amenities = [];
                } elseif (is_string($hostel['amenities'])) {
                    $amenities = explode(',', $hostel['amenities']);
                }
            }
            $display_amenities = is_array($amenities) ? array_slice($amenities, 0, 3) : [];
            
            $image_path = '';
            if (isset($hostel['image_url']) && !empty($hostel['image_url'])) {
                if (file_exists($hostel['image_url'])) $image_path = $hostel['image_url'];
            }
            if (empty($image_path) && isset($hostel['images']) && !empty($hostel['images'])) {
                $images_array = json_decode($hostel['images'], true);
                if (is_array($images_array) && !empty($images_array)) {
                    foreach ($images_array as $img) {
                        if (!empty($img) && file_exists($img)) {
                            $image_path = $img;
                            break;
                        }
                    }
                }
            }
            $has_image = !empty($image_path);
            
            $total_rooms = isset($hostel['total_rooms']) ? (int)$hostel['total_rooms'] : 0;
            
            // FIXED: Calculate occupancy based on FULLY OCCUPIED rooms only
            $fully_occupied_rooms = isset($hostel['fully_occupied_rooms']) ? (int)$hostel['fully_occupied_rooms'] : 0;
            
            // A room is fully occupied when the number of active occupants equals or exceeds capacity
            $occupancy_percent = ($total_rooms > 0) ? round(($fully_occupied_rooms / $total_rooms) * 100) : 0;
            $available_percent = 100 - $occupancy_percent;
            
            $progress_class = '';
            if ($occupancy_percent >= 80) $progress_class = 'high';
            elseif ($occupancy_percent >= 50) $progress_class = 'medium';
            else $progress_class = 'low';
            
            $display_price = $hostel['min_room_price'] ?? 0;
            $price_display = ($display_price > 0) ? 'From ₵' . number_format($display_price, 2) . '/year' : 'Price on Request';
            $rooms_available = $hostel['available_rooms_count'] ?? 0;
            $rooms_text = ($rooms_available > 0) ? $rooms_available . ' room(s) available' : 'Currently no rooms available';
        ?>
        <div class="hostel-card" onclick="window.location.href='hostel_details.php?id=<?php echo $hostel['id']; ?>'">
            <div class="hostel-image">
                <?php if ($has_image): ?>
                    <img src="<?php echo htmlspecialchars($image_path); ?>" alt="<?php echo htmlspecialchars($hostel['name']); ?>" loading="lazy">
                <?php else: ?>
                    <i class="fas fa-building"></i>
                <?php endif; ?>
                <?php if ($rooms_available > 0): ?>
                    <div class="hostel-badge"><i class="fas fa-check me-1"></i> <?php echo $rooms_available; ?> room(s)</div>
                <?php else: ?>
                    <div class="hostel-badge" style="background: var(--warning); color: #333;"><i class="fas fa-clock me-1"></i> Coming Soon</div>
                <?php endif; ?>
            </div>
            <div class="hostel-info">
                <h3 class="hostel-name"><?php echo htmlspecialchars($hostel['name']); ?></h3>
                <div class="hostel-location">
                    <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($hostel['location'] ?? $hostel['city'] ?? 'Location not specified'); ?>
                </div>
                <div class="hostel-price">
                    <?php echo $price_display; ?>
                </div>
                
                <?php if ($total_rooms > 0): ?>
                <div class="occupancy-container">
                    <div class="progress-label">
                        <span><i class="fas fa-users"></i> Occupancy: <?php echo $occupancy_percent; ?>%</span>
                        <span><?php echo $available_percent; ?>% Available</span>
                    </div>
                    <div class="progress-bar-bg">
                        <div class="progress-bar-fill <?php echo $progress_class; ?>" style="width: <?php echo $occupancy_percent; ?>%;"></div>
                    </div>
                    <div style="font-size: 0.65rem; color: var(--text-secondary); margin-top: 4px;">
                        <?php echo $fully_occupied_rooms; ?> of <?php echo $total_rooms; ?> rooms fully occupied
                        <?php if ($rooms_available > 0): ?>
                            <span style="color: var(--success);">(<?php echo $rooms_available; ?> room(s) available)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <div class="occupancy-container" style="margin: 0.5rem 0;">
                    <div style="font-size: 0.7rem; color: var(--text-secondary);">No rooms added yet</div>
                </div>
                <?php endif; ?>
                
                <div class="hostel-rooms">
                    <i class="fas fa-door-open me-1"></i> <?php echo $rooms_text; ?>
                </div>
                
                <?php if (!empty($display_amenities)): ?>
                <div class="amenities">
                    <?php foreach ($display_amenities as $amenity): ?>
                        <?php if (!empty(trim($amenity))): ?>
                        <span class="amenity-tag"><i class="fas fa-check-circle me-1"></i> <?php echo htmlspecialchars(trim($amenity)); ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if (is_array($amenities) && count($amenities) > 3): ?>
                        <span class="amenity-tag">+<?php echo count($amenities) - 3; ?> more</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <a href="hostel_details.php?id=<?php echo $hostel['id']; ?>" class="btn-view" onclick="event.stopPropagation()">
                    <i class="fas fa-eye me-2"></i> View Details
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="no-results">
        <i class="fas fa-search"></i>
        <h3>No hostels found</h3>
        <p class="text-muted">Try adjusting your search or filter criteria</p>
        <a href="hostels.php" class="btn-view" style="display: inline-block; width: auto; margin-top: 1rem;">Clear Filters</a>
    </div>
    <?php endif; ?>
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
    
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }
    
    <?php if (isset($_SESSION['success'])): ?>
    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
    <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>