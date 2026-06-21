<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Ensure landlord_accounts table has all required columns
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS created_by INT DEFAULT NULL");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS fee_paid TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS fee_amount DECIMAL(10,2) DEFAULT 500.00");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS paid_date DATETIME DEFAULT NULL");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS transaction_id VARCHAR(100) DEFAULT NULL");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS hostel_id INT DEFAULT NULL");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS username VARCHAR(50) UNIQUE");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS password VARCHAR(255)");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS full_name VARCHAR(100)");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS email VARCHAR(100)");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS phone VARCHAR(20)");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS profile_image VARCHAR(500) DEFAULT NULL");
$conn->query("ALTER TABLE landlord_accounts ADD COLUMN IF NOT EXISTS status ENUM('active', 'inactive', 'suspended') DEFAULT 'active'");

$message = '';
$error = '';

// Get all hostels for dropdown
$hostels = $conn->query("SELECT id, name FROM hostels ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// Get all landlords with LEFT JOIN to avoid missing data
$landlords = $conn->query("
    SELECT la.*, h.name as hostel_name, u.full_name as created_by_name
    FROM landlord_accounts la
    LEFT JOIN hostels h ON la.hostel_id = h.id
    LEFT JOIN users u ON la.created_by = u.id
    ORDER BY la.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// Handle create landlord
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_landlord'])) {
    $username = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $hostel_id = (int)$_POST['hostel_id'];
    $fee_paid = isset($_POST['fee_paid']) ? 1 : 0;
    $fee_amount = 500.00;
    
    $errors = [];
    if (empty($username)) $errors[] = "Username is required";
    if (empty($full_name)) $errors[] = "Full name is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required";
    if (empty($phone)) $errors[] = "Phone number is required";
    if ($hostel_id <= 0) $errors[] = "Please select a hostel";
    
    $check = $conn->query("SELECT id FROM landlord_accounts WHERE username = '$username'");
    if ($check->num_rows > 0) {
        $errors[] = "Username already exists!";
    }
    
    $check = $conn->query("SELECT id FROM landlord_accounts WHERE email = '$email'");
    if ($check->num_rows > 0) {
        $errors[] = "Email already exists!";
    }
    
    if (empty($errors)) {
        $password = password_hash('landlord123', PASSWORD_DEFAULT);
        $transaction_id = $fee_paid ? 'LAND_' . time() . '_' . bin2hex(random_bytes(4)) : null;
        $paid_date = $fee_paid ? date('Y-m-d H:i:s') : null;
        
        $stmt = $conn->prepare("INSERT INTO landlord_accounts (username, password, full_name, email, phone, hostel_id, fee_paid, fee_amount, paid_date, transaction_id, created_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param("sssssiidssi", $username, $password, $full_name, $email, $phone, $hostel_id, $fee_paid, $fee_amount, $paid_date, $transaction_id, $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Landlord account created successfully! Password: landlord123";
            header("Location: admin_landlords.php");
            exit();
        } else {
            $error = "Error creating landlord: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error = implode("<br>", $errors);
    }
}

// Handle delete landlord
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    $landlord = $conn->query("SELECT * FROM landlord_accounts WHERE id = $id")->fetch_assoc();
    if ($landlord) {
        if (!empty($landlord['profile_image']) && file_exists($landlord['profile_image'])) {
            unlink($landlord['profile_image']);
        }
        $conn->query("DELETE FROM landlord_accounts WHERE id = $id");
        $_SESSION['success'] = "Landlord deleted successfully!";
    }
    header("Location: admin_landlords.php");
    exit();
}

if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}

$stats['total_landlords'] = count($landlords);
$stats['fee_paid'] = 0;
$stats['fee_unpaid'] = 0;
$stats['total_revenue'] = 0;

foreach ($landlords as $landlord) {
    if ($landlord['fee_paid'] == 1) {
        $stats['fee_paid']++;
        $stats['total_revenue'] += ($landlord['fee_amount'] ?? 500);
    } else {
        $stats['fee_unpaid']++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Manage Landlords - Hostel Connect</title>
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
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card .number {
            font-size: 1.6rem;
            font-weight: 800;
        }

        .stat-card .label {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        /* Cards */
        .card-custom {
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
            margin-bottom: 1.5rem;
            overflow: hidden;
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

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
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

        /* Checkbox */
        .form-check-input:checked {
            background-color: var(--primary-orange);
            border-color: var(--primary-orange);
        }

        /* Buttons */
        .btn-primary-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
        }

        .btn-success-custom {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-success-custom:hover {
            transform: translateY(-2px);
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 0.25rem 0.6rem;
            border-radius: 0.5rem;
            font-weight: 600;
            font-size: 0.7rem;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            text-decoration: none;
        }

        .btn-danger-custom:hover {
            transform: translateY(-2px);
        }

        .btn-secondary-custom {
            background: linear-gradient(135deg, #64748b, #475569);
            color: white;
            border: none;
            padding: 0.25rem 0.6rem;
            border-radius: 0.5rem;
            font-weight: 600;
            font-size: 0.7rem;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            text-decoration: none;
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

        .badge-paid {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-unpaid {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        .badge-active {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-inactive {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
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
            vertical-align: middle;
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

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 0.5rem;
            opacity: 0.5;
        }

        /* Alerts */
        .alert-custom {
            border-radius: 0.75rem;
            border: none;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 3px solid #10b981;
        }

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 3px solid #ef4444;
        }

        .info-text {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
            display: block;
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
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }

        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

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
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_landlords.php">
                        <i class="fas fa-user-tie me-1"></i> Landlords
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
        <div class="d-flex align-items-center gap-3 mb-4">
            <i class="fas fa-user-tie" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Manage Landlord Accounts</h1>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert-custom alert-success-custom" id="successMessage">
                <i class="fas fa-check-circle fa-lg"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-custom alert-danger-custom" id="errorMessage">
                <i class="fas fa-exclamation-circle fa-lg"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="number" style="color: var(--primary-blue-light);"><?php echo $stats['total_landlords']; ?></div>
                <div class="label">Total Landlords</div>
            </div>
            <div class="stat-card">
                <div class="number" style="color: var(--success);"><?php echo $stats['fee_paid']; ?></div>
                <div class="label">Fee Paid (₵500)</div>
            </div>
            <div class="stat-card">
                <div class="number" style="color: var(--danger);"><?php echo $stats['fee_unpaid']; ?></div>
                <div class="label">Fee Pending</div>
            </div>
            <div class="stat-card">
                <div class="number" style="color: var(--primary-orange);">₵<?php echo number_format($stats['total_revenue'], 2); ?></div>
                <div class="label">Total Revenue</div>
            </div>
        </div>

        <!-- Create Landlord Form -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-user-plus"></i> Create Landlord Account</h2>
            </div>
            <div class="card-body-custom">
                <p class="mb-3"><strong>Landlord account creation fee: ₵500.00</strong></p>
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="full_name" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" name="phone" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Assign to Hostel <span class="text-danger">*</span></label>
                            <select class="form-select" name="hostel_id" required>
                                <option value="">-- Select Hostel --</option>
                                <?php foreach ($hostels as $hostel): ?>
                                    <option value="<?php echo $hostel['id']; ?>"><?php echo htmlspecialchars($hostel['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <div class="mt-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="fee_paid" value="1" id="feePaid">
                                    <label class="form-check-label" for="feePaid">
                                        Fee Paid (₵500) - Check if landlord has paid
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <button type="submit" name="create_landlord" class="btn-success-custom mt-3">
                        <i class="fas fa-save me-2"></i> Create Landlord
                    </button>
                    <small class="info-text mt-2"><i class="fas fa-info-circle"></i> Default password: <strong>landlord123</strong> (change on first login)</small>
                </form>
            </div>
        </div>

        <!-- Landlords List -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-list"></i> Existing Landlords (<?php echo count($landlords); ?>)</h2>
            </div>
            <div class="card-body-custom">
                <?php if (count($landlords) > 0): ?>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Hostel</th>
                                    <th>Fee Status</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($landlords as $landlord): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($landlord['username']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($landlord['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($landlord['email']); ?></td>
                                    <td><?php echo htmlspecialchars($landlord['hostel_name'] ?? 'Not Assigned'); ?></td>
                                    <td>
                                        <?php if ($landlord['fee_paid']): ?>
                                            <span class="badge-custom badge-paid">
                                                <i class="fas fa-check"></i> Paid (₵<?php echo number_format($landlord['fee_amount'] ?? 500, 2); ?>)
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-custom badge-unpaid">
                                                <i class="fas fa-times"></i> Pending (₵500)
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (($landlord['status'] ?? 'active') == 'active'): ?>
                                            <span class="badge-custom badge-active">
                                                <i class="fas fa-check-circle"></i> Active
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-custom badge-inactive">
                                                <i class="fas fa-pause-circle"></i> Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($landlord['created_at'])); ?></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <a href="admin_edit_landlord.php?id=<?php echo $landlord['id']; ?>" class="btn-secondary-custom">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                            <a href="?delete=<?php echo $landlord['id']; ?>" class="btn-danger-custom" onclick="return confirm('Delete this landlord? This action cannot be undone.')">
                                                <i class="fas fa-trash"></i> Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-user-tie"></i>
                        <h5>No landlords created yet</h5>
                        <p class="mt-2">Create your first landlord account above.</p>
                    </div>
                <?php endif; ?>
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

    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const toast = document.createElement('div');
        toast.className = 'toast-custom';
        const icon = type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle');
        toast.innerHTML = `<i class="fas ${icon}" style="color: var(--${type === 'success' ? 'success' : (type === 'error' ? 'danger' : 'info')});"></i><div>${escapeHtml(message)}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.style.opacity = '1', 10);
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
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

    // Auto-hide messages after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const successMessage = document.getElementById('successMessage');
        const errorMessage = document.getElementById('errorMessage');
        if (successMessage) {
            setTimeout(function() {
                successMessage.style.transition = 'opacity 0.5s ease';
                successMessage.style.opacity = '0';
                setTimeout(function() {
                    successMessage.style.display = 'none';
                }, 500);
            }, 5000);
        }
        if (errorMessage) {
            setTimeout(function() {
                errorMessage.style.transition = 'opacity 0.5s ease';
                errorMessage.style.opacity = '0';
                setTimeout(function() {
                    errorMessage.style.display = 'none';
                }, 500);
            }, 5000);
        }
    });

    <?php if ($message): ?>
    showToast('<?php echo addslashes($message); ?>', 'success');
    <?php endif; ?>
    <?php if ($error): ?>
    showToast('<?php echo addslashes($error); ?>', 'error');
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>