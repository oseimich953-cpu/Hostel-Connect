<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';
require_once 'bank_verification.php';

// Ensure hostels table has allow_half_payment column
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS allow_half_payment TINYINT(1) NOT NULL DEFAULT 0");

$message = '';
$error = '';

$bankVerification = new BankVerification();
$banks = $bankVerification->getBanks();

// Handle delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    $img_result = $conn->query("SELECT image_url, images FROM hostels WHERE id = $id");
    if ($img = $img_result->fetch_assoc()) {
        if (!empty($img['image_url']) && file_exists($img['image_url'])) {
            unlink($img['image_url']);
        }
        $images = json_decode($img['images'], true);
        if (is_array($images)) {
            foreach ($images as $image) {
                if ($image && file_exists($image)) {
                    unlink($image);
                }
            }
        }
    }
    
    $conn->query("DELETE FROM rooms WHERE hostel_id = $id");
    $conn->query("DELETE FROM hostels WHERE id = $id");
    
    $_SESSION['success'] = "Hostel and all associated images deleted successfully!";
    header("Location: admin_hostels.php");
    exit();
}

// Handle individual image deletion via AJAX
if (isset($_POST['delete_single_image']) && isset($_POST['hostel_id']) && isset($_POST['image_url'])) {
    header('Content-Type: application/json');
    $hostel_id = (int)$_POST['hostel_id'];
    $image_to_delete = $_POST['image_url'];
    $response = ['success' => false, 'message' => ''];
    
    $result = $conn->query("SELECT images, image_url FROM hostels WHERE id = $hostel_id");
    if ($row = $result->fetch_assoc()) {
        if ($image_to_delete === 'main' && !empty($row['image_url'])) {
            $main_img = $row['image_url'];
            if (file_exists($main_img) && unlink($main_img)) {
                $conn->query("UPDATE hostels SET image_url = NULL WHERE id = $hostel_id");
                $response = ['success' => true, 'message' => 'Main image deleted successfully'];
            } else {
                $response = ['success' => false, 'message' => 'Failed to delete main image file'];
            }
        } else {
            $images = json_decode($row['images'], true);
            if (is_array($images) && ($key = array_search($image_to_delete, $images)) !== false) {
                unset($images[$key]);
                if (file_exists($image_to_delete) && unlink($image_to_delete)) {
                    $new_images = json_encode(array_values($images));
                    $stmt = $conn->prepare("UPDATE hostels SET images = ? WHERE id = ?");
                    $stmt->bind_param("si", $new_images, $hostel_id);
                    if ($stmt->execute()) {
                        $response = ['success' => true, 'message' => 'Image deleted successfully'];
                    } else {
                        $response = ['success' => false, 'message' => 'Database update failed'];
                    }
                    $stmt->close();
                } else {
                    $response = ['success' => false, 'message' => 'Failed to delete image file'];
                }
            } else {
                $response = ['success' => false, 'message' => 'Image not found in hostel gallery'];
            }
        }
    } else {
        $response = ['success' => false, 'message' => 'Hostel not found'];
    }
    
    echo json_encode($response);
    exit();
}

if (isset($_GET['success'])) {
    if ($_GET['success'] == 'added') {
        $message = "Hostel added successfully!";
    }
    if ($_GET['success'] == 'updated') {
        $message = "Hostel updated successfully!";
    }
}

if (isset($_GET['error'])) {
    $error = urldecode($_GET['error']);
}

if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}
if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}

$hostels = $conn->query("SELECT h.*, COUNT(r.id) as room_count FROM hostels h LEFT JOIN rooms r ON h.id = r.hostel_id GROUP BY h.id ORDER BY h.id DESC");
$hostels_list = $hostels ? $hostels->fetch_all(MYSQLI_ASSOC) : [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Manage Hostels - Hostel Connect</title>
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

        textarea.form-control {
            resize: vertical;
            min-height: 80px;
        }

        /* Toggle Switch */
        .toggle-switch {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .toggle-switch input {
            width: 20px;
            height: 20px;
            cursor: pointer;
            accent-color: var(--success);
        }

        .toggle-switch span {
            font-weight: 500;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        /* Bank Section */
        .bank-section {
            background: var(--bg-primary);
            padding: 1rem;
            border-radius: 0.75rem;
            margin: 1rem 0;
            border: 1px solid var(--border-color);
        }

        .bank-section h3 {
            font-size: 0.9rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: var(--text-primary);
        }

        /* Verification Status */
        .verification-status {
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 0.75rem;
            font-size: 0.8rem;
        }

        .verification-status.verified {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 3px solid #10b981;
        }

        .verification-status.failed {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 3px solid #ef4444;
        }

        .verification-status.manual {
            background: rgba(245,158,11,0.1);
            color: #f59e0b;
            border-left: 3px solid #f59e0b;
        }

        .verification-status.verifying {
            background: rgba(59,130,246,0.1);
            color: #3b82f6;
            border-left: 3px solid #3b82f6;
        }

        /* Image Preview */
        .image-preview {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }

        .image-preview img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 0.5rem;
            border: 2px solid var(--border-color);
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

        .hostel-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 0.5rem;
            background: var(--bg-primary);
        }

        /* Badges */
        .badge-custom {
            padding: 0.25rem 0.5rem;
            border-radius: 50px;
            font-size: 0.65rem;
            font-weight: 600;
        }

        .badge-success {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-danger {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        .badge-warning {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
        }

        .badge-info {
            background: rgba(59,130,246,0.15);
            color: #3b82f6;
        }

        /* Buttons */
        .btn-primary-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-weight: 600;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
            color: white;
        }

        .btn-success-custom {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-weight: 600;
            font-size: 0.8rem;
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
            padding: 0.25rem 0.5rem;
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
            color: white;
        }

        .btn-info-custom {
            background: linear-gradient(135deg, #3b82f6, #1e3a8a);
            color: white;
            border: none;
            padding: 0.25rem 0.5rem;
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

        .btn-info-custom:hover {
            transform: translateY(-2px);
            color: white;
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

        /* Loader */
        .loader-small {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #3b82f6;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-right: 8px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
            .table-custom th, .table-custom td { padding: 0.5rem; font-size: 0.7rem; }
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
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_hostels.php">
                        <i class="fas fa-building me-1"></i> Hostels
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
            <i class="fas fa-building" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Manage Hostels</h1>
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

        <!-- Add Hostel Form -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-plus-circle"></i> Add New Hostel</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST" action="admin_hostels_save.php" enctype="multipart/form-data" id="addHostelForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Hostel Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Location <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="location" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">City <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="city" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Price per Year (₵) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="price_per_year" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Total Rooms <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="total_rooms" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Available Rooms <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="available_rooms" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="contact_person">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" class="form-control" name="contact_phone">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="description" rows="3" required></textarea>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Amenities</label>
                        <input type="text" class="form-control" name="amenities" placeholder="WiFi, Laundry, Parking, Security, Gym, Study Room">
                        <small class="text-muted">Separate amenities with commas</small>
                    </div>

                    <!-- Payment Policy -->
                    <div class="mt-3">
                        <label class="toggle-switch">
                            <input type="checkbox" name="allow_half_payment" value="1">
                            <span><i class="fas fa-chart-line"></i> Allow Half Payments</span>
                        </label>
                        <small class="text-muted d-block mt-1">If enabled, students can pay half of the room fee at booking and the remaining balance at check-in.</small>
                    </div>

                    <!-- Bank Information -->
                    <div class="bank-section mt-3">
                        <h3><i class="fas fa-university"></i> Bank Account Information</h3>
                        <p class="text-muted small">Student rent payments will be sent to this account.</p>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Select Bank <span class="text-danger">*</span></label>
                                <select class="form-select" name="bank_code" id="bank_code" required>
                                    <option value="">-- Select Bank --</option>
                                    <?php foreach ($banks as $code => $bank): ?>
                                        <option value="<?php echo $code; ?>"><?php echo $bank['name']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Account Number <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="bank_account" id="bank_account" 
                                       placeholder="Enter account number (10-14 digits)" required 
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,14)">
                            </div>
                        </div>

                        <div class="mt-3">
                            <label class="form-label">Account Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="account_name" id="account_name" 
                                   placeholder="Full name on the account" required>
                        </div>

                        <div id="verificationStatus" class="verification-status" style="display: none;"></div>

                        <button type="button" id="verifyBankBtn" class="btn-info-custom mt-2">
                            <i class="fas fa-check-double"></i> Verify Bank Account
                        </button>
                        <input type="hidden" name="bank_verified" id="bank_verified" value="0">
                    </div>

                    <!-- Images -->
                    <div class="mt-3">
                        <label class="form-label">Hostel Images (Multiple)</label>
                        <input type="file" class="form-control" name="images[]" id="hostel_images" accept="image/jpeg,image/png,image/jpg,image/webp" multiple>
                        <div id="imagePreview" class="image-preview"></div>
                        <small class="text-muted">Max 2MB per image, JPG, PNG, GIF, WebP</small>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Latitude (for map)</label>
                            <input type="text" class="form-control" name="latitude" placeholder="e.g., 5.6037">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Longitude (for map)</label>
                            <input type="text" class="form-control" name="longitude" placeholder="e.g., -0.1870">
                        </div>
                    </div>

                    <button type="submit" name="add_hostel" class="btn-success-custom mt-3 w-100" id="submitBtn">
                        <i class="fas fa-save me-2"></i> Add Hostel
                    </button>
                </form>
            </div>
        </div>

        <!-- Hostels List -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-list"></i> Existing Hostels (<?php echo count($hostels_list); ?>)</h2>
            </div>
            <div class="card-body-custom">
                <?php if (count($hostels_list) > 0): ?>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Image</th>
                                    <th>Name</th>
                                    <th>Location</th>
                                    <th>Price</th>
                                    <th>Rooms</th>
                                    <th>Bank</th>
                                    <th>Half Pay</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hostels_list as $hostel): ?>
                                <tr>
                                    <td>
                                        <?php 
                                        $image_src = '';
                                        if (!empty($hostel['image_url']) && file_exists($hostel['image_url'])) {
                                            $image_src = $hostel['image_url'];
                                        } elseif (!empty($hostel['images'])) {
                                            $images_array = json_decode($hostel['images'], true);
                                            if (is_array($images_array) && !empty($images_array) && file_exists($images_array[0])) {
                                                $image_src = $images_array[0];
                                            }
                                        }
                                        if (!empty($image_src)): 
                                        ?>
                                            <img src="<?php echo $image_src; ?>" class="hostel-image">
                                        <?php else: ?>
                                            <div class="hostel-image d-flex align-items-center justify-content-center bg-light">
                                                <i class="fas fa-building" style="font-size: 1.5rem; color: #999;"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($hostel['name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($hostel['location']); ?></td>
                                    <td>₵<?php echo number_format($hostel['price_per_year'], 2); ?></td>
                                    <td><?php echo $hostel['available_rooms']; ?>/<?php echo $hostel['total_rooms']; ?></td>
                                    <td>
                                        <?php if (!empty($hostel['bank_account'])): ?>
                                            <span class="badge-custom badge-success">
                                                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($hostel['bank_code'] ?? 'Bank'); ?>
                                            </span>
                                            <br><small>****<?php echo substr($hostel['bank_account'], -4); ?></small>
                                        <?php else: ?>
                                            <span class="badge-custom badge-warning">
                                                <i class="fas fa-exclamation-triangle"></i> Not set
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($hostel['allow_half_payment']): ?>
                                            <span class="badge-custom badge-success">
                                                <i class="fas fa-check-circle"></i> Yes
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-custom badge-danger">
                                                <i class="fas fa-times-circle"></i> No
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <a href="admin_edit_hostel.php?id=<?php echo $hostel['id']; ?>" class="btn-primary-custom" style="padding: 0.25rem 0.5rem; font-size: 0.7rem;">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                            <a href="admin_rooms.php?hostel_id=<?php echo $hostel['id']; ?>" class="btn-info-custom" style="padding: 0.25rem 0.5rem; font-size: 0.7rem;">
                                                <i class="fas fa-bed"></i> Rooms
                                            </a>
                                            <a href="admin_hostel_images.php?hostel_id=<?php echo $hostel['id']; ?>" class="btn-info-custom" style="padding: 0.25rem 0.5rem; font-size: 0.7rem; background: linear-gradient(135deg, #f59e0b, #d97706);">
                                                <i class="fas fa-images"></i> Gallery
                                            </a>
                                            <a href="?delete=<?php echo $hostel['id']; ?>" class="btn-danger-custom" onclick="return confirmDelete(event, this.href)">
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
                        <i class="fas fa-building"></i>
                        <h5>No hostels added yet</h5>
                        <p class="mt-2">Click "Add New Hostel" to get started.</p>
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

    function confirmDelete(event, url) {
        event.preventDefault();
        if (confirm('Are you sure you want to delete this hostel? This action cannot be undone. All rooms and images will also be deleted.')) {
            window.location.href = url;
        }
        return false;
    }

    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }

    // Image preview
    document.getElementById('hostel_images').addEventListener('change', function(e) {
        const preview = document.getElementById('imagePreview');
        preview.innerHTML = '';
        const files = Array.from(e.target.files);
        files.forEach(file => {
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(ev) {
                    const img = document.createElement('img');
                    img.src = ev.target.result;
                    preview.appendChild(img);
                };
                reader.readAsDataURL(file);
            }
        });
    });

    // Bank verification
    document.getElementById('verifyBankBtn').addEventListener('click', function() {
        const bankCode = document.getElementById('bank_code').value;
        const accountNumber = document.getElementById('bank_account').value;
        const accountName = document.getElementById('account_name').value;
        const statusDiv = document.getElementById('verificationStatus');
        
        if (!bankCode) {
            statusDiv.style.display = 'block';
            statusDiv.className = 'verification-status failed';
            statusDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Please select a bank';
            statusDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }
        
        if (!accountNumber) {
            statusDiv.style.display = 'block';
            statusDiv.className = 'verification-status failed';
            statusDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Please enter account number';
            statusDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }
        
        if (accountNumber.length < 10 || accountNumber.length > 14) {
            statusDiv.style.display = 'block';
            statusDiv.className = 'verification-status failed';
            statusDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Account number must be between 10-14 digits. You entered ' + accountNumber.length + ' digits.';
            statusDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }
        
        if (!accountName) {
            statusDiv.style.display = 'block';
            statusDiv.className = 'verification-status failed';
            statusDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Please enter account name';
            statusDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }
        
        statusDiv.style.display = 'block';
        statusDiv.className = 'verification-status verifying';
        statusDiv.innerHTML = '<span class="loader-small"></span> Verifying bank account with Paystack...';
        
        fetch('bank_verification_ajax.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'bank_code=' + encodeURIComponent(bankCode) + 
                  '&account_number=' + encodeURIComponent(accountNumber) + 
                  '&account_name=' + encodeURIComponent(accountName)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.verified === true) {
                statusDiv.className = 'verification-status verified';
                statusDiv.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message + '<br><small>Account Name: ' + data.account_name + '<br>Bank: ' + data.bank_name + '</small>';
                document.getElementById('bank_verified').value = '1';
            } else if (data.success && data.verified === 'manual') {
                statusDiv.className = 'verification-status manual';
                statusDiv.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + data.message + '<br><small>Please confirm these details with the landlord before proceeding.</small>';
                document.getElementById('bank_verified').value = '1';
            } else {
                statusDiv.className = 'verification-status failed';
                statusDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + data.message;
                document.getElementById('bank_verified').value = '0';
            }
            statusDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        })
        .catch(error => {
            console.error('Error:', error);
            statusDiv.className = 'verification-status failed';
            statusDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Verification service error. Please try again.';
            document.getElementById('bank_verified').value = '0';
        });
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