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

$id = (int)$_GET['id'];
$hostel = $conn->query("SELECT * FROM hostels WHERE id = $id")->fetch_assoc();

if (!$hostel) {
    header("Location: admin_hostels.php");
    exit();
}

$bankVerification = new BankVerification();
$banks = $bankVerification->getBanks();

// Helper: upload a single image
function uploadHostelImage($file) {
    $target_dir = "uploads/hostels/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowed)) {
        return ['error' => 'Invalid file type. Only JPG, PNG, WebP, GIF allowed.'];
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return ['error' => 'File too large. Max 5MB.'];
    }
    $filename = 'hostel_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $filepath = $target_dir . $filename;
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => $filepath];
    }
    return ['error' => 'Failed to upload image.'];
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_hostel'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $price_per_year = floatval($_POST['price_per_year']);
    $total_rooms = intval($_POST['total_rooms']);
    $available_rooms = intval($_POST['available_rooms']);
    $location = mysqli_real_escape_string($conn, $_POST['location']);
    $city = mysqli_real_escape_string($conn, $_POST['city']);
    $amenities = mysqli_real_escape_string($conn, $_POST['amenities']);
    $contact_person = mysqli_real_escape_string($conn, $_POST['contact_person']);
    $contact_phone = mysqli_real_escape_string($conn, $_POST['contact_phone']);
    $bank_code = mysqli_real_escape_string($conn, $_POST['bank_code'] ?? null);
    $bank_account = mysqli_real_escape_string($conn, $_POST['bank_account'] ?? null);
    $account_name = mysqli_real_escape_string($conn, $_POST['account_name'] ?? null);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $allow_half_payment = isset($_POST['allow_half_payment']) ? 1 : 0;
    
    $banks_list = $bankVerification->getBanks();
    $bank_name = isset($banks_list[$bank_code]) ? $banks_list[$bank_code]['name'] : null;
    $bank_account = preg_replace('/[^0-9]/', '', $bank_account);
    
    // --- Handle image removal ---
    $removed_images = isset($_POST['removed_images']) ? json_decode($_POST['removed_images'], true) : [];
    $current_images = [];
    
    if (!empty($hostel['images'])) {
        $current_images = json_decode($hostel['images'], true);
        if (!is_array($current_images)) $current_images = [];
    }
    if (!empty($hostel['image_url']) && !in_array($hostel['image_url'], $current_images)) {
        array_unshift($current_images, $hostel['image_url']);
    }
    
    foreach ($removed_images as $removed) {
        $index = array_search($removed, $current_images);
        if ($index !== false) {
            if (file_exists($removed)) {
                unlink($removed);
            }
            unset($current_images[$index]);
        }
    }
    $current_images = array_values($current_images);
    
    // --- Handle new image upload ---
    if (isset($_FILES['new_image']) && $_FILES['new_image']['error'] === UPLOAD_ERR_OK) {
        $upload_result = uploadHostelImage($_FILES['new_image']);
        if (isset($upload_result['success'])) {
            $current_images[] = $upload_result['success'];
        } else if (isset($upload_result['error'])) {
            $error = $upload_result['error'];
        }
    }
    
    $image_url = !empty($current_images) ? $current_images[0] : null;
    $images_json = !empty($current_images) ? json_encode($current_images) : null;
    
    if (empty($error)) {
        $sql = "UPDATE hostels SET 
            name=?, description=?, price_per_year=?, total_rooms=?, available_rooms=?, 
            location=?, city=?, amenities=?, contact_person=?, contact_phone=?, 
            bank_code=?, bank_name=?, bank_account=?, account_name=?, 
            image_url=?, images=?, is_active=?, allow_half_payment=?
            WHERE id=?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssdiisssssssssssiii", 
            $name, $description, $price_per_year, $total_rooms, $available_rooms,
            $location, $city, $amenities, $contact_person, $contact_phone,
            $bank_code, $bank_name, $bank_account, $account_name,
            $image_url, $images_json, $is_active, $allow_half_payment, $id
        );
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Hostel updated successfully!";
            header("Location: admin_edit_hostel.php?id=$id");
            exit();
        } else {
            $error = "Error updating hostel: " . $stmt->error;
        }
        $stmt->close();
    }
}

if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}

$all_images = [];
if (!empty($hostel['image_url'])) {
    $all_images[] = $hostel['image_url'];
}
if (!empty($hostel['images'])) {
    $images_array = json_decode($hostel['images'], true);
    if (is_array($images_array)) {
        foreach ($images_array as $img) {
            if (!in_array($img, $all_images)) {
                $all_images[] = $img;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Edit Hostel - Hostel Connect</title>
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

        /* Cards */
        .card-custom {
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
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
            min-height: 100px;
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

        .info-box {
            background: rgba(59,130,246,0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 0.5rem;
            font-size: 0.75rem;
            color: var(--info);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid var(--info);
        }

        /* Image Gallery */
        .image-gallery {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin: 1rem 0;
        }

        .image-item {
            position: relative;
            width: 120px;
            height: 120px;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            overflow: hidden;
            background: var(--bg-primary);
            transition: all 0.3s;
        }

        .image-item:hover {
            transform: scale(1.02);
            border-color: var(--primary-orange);
        }

        .image-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            cursor: pointer;
        }

        .remove-image-btn {
            position: absolute;
            top: 5px;
            right: 5px;
            background: rgba(239,68,68,0.9);
            color: white;
            border: none;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            cursor: pointer;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }

        .remove-image-btn:hover {
            background: var(--danger);
            transform: scale(1.1);
        }

        .image-preview {
            margin-top: 0.5rem;
            max-width: 200px;
            border-radius: 0.75rem;
            border: 2px solid var(--border-color);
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
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
        }

        .btn-secondary-custom {
            background: linear-gradient(135deg, #64748b, #475569);
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .btn-secondary-custom:hover {
            transform: translateY(-2px);
            color: white;
        }

        /* Checkbox */
        .form-check-input:checked {
            background-color: var(--primary-orange);
            border-color: var(--primary-orange);
        }

        /* Alert Messages */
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

        /* Lightbox */
        .lightbox {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.95);
            z-index: 3000;
            cursor: pointer;
            align-items: center;
            justify-content: center;
        }

        .lightbox.active { display: flex; }

        .lightbox img {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
            animation: zoomIn 0.3s ease;
        }

        @keyframes zoomIn {
            from { transform: scale(0.8); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }

        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 30px;
            font-size: 40px;
            color: white;
            cursor: pointer;
            transition: transform 0.3s;
        }

        .lightbox-close:hover {
            transform: scale(1.2);
            color: var(--danger);
        }

        .lightbox-caption {
            position: absolute;
            bottom: 20px;
            left: 0;
            right: 0;
            text-align: center;
            color: white;
            font-size: 0.85rem;
            background: rgba(0,0,0,0.7);
            padding: 0.5rem;
            width: fit-content;
            margin: 0 auto;
            border-radius: 0.5rem;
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
            .image-gallery { justify-content: center; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }
    </style>
</head>
<body>

<!-- Lightbox -->
<div id="lightbox" class="lightbox" onclick="closeLightbox()">
    <span class="lightbox-close" onclick="closeLightbox()">&times;</span>
    <img id="lightboxImg" src="" alt="Full size image">
    <div class="lightbox-caption" id="lightboxCaption"></div>
</div>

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
        <!-- Back Link -->
        <a href="admin_hostels.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Hostels
        </a>

        <!-- Page Title -->
        <div class="d-flex align-items-center gap-3 mb-4">
            <i class="fas fa-edit" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Edit Hostel</h1>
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

        <!-- Edit Form -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-building"></i> Hostel Information</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST" enctype="multipart/form-data" id="editForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Hostel Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($hostel['name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Location <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="location" value="<?php echo htmlspecialchars($hostel['location']); ?>" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">City <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="city" value="<?php echo htmlspecialchars($hostel['city']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Price per Year (₵) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="price_per_year" value="<?php echo $hostel['price_per_year']; ?>" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Total Rooms <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="total_rooms" value="<?php echo $hostel['total_rooms']; ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Available Rooms <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="available_rooms" value="<?php echo $hostel['available_rooms']; ?>" required>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="description" rows="3" required><?php echo htmlspecialchars($hostel['description']); ?></textarea>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Amenities</label>
                        <input type="text" class="form-control" name="amenities" value="<?php echo htmlspecialchars($hostel['amenities']); ?>" placeholder='["WiFi", "Laundry", "Parking"]'>
                        <small class="text-muted">Use JSON format: ["WiFi","Parking","Gym"]</small>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="contact_person" value="<?php echo htmlspecialchars($hostel['contact_person'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" class="form-control" name="contact_phone" value="<?php echo htmlspecialchars($hostel['contact_phone'] ?? ''); ?>">
                        </div>
                    </div>

                    <!-- Payment Policy -->
                    <div class="mt-4">
                        <label class="form-label">Payment Policy</label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="allow_half_payment" value="1" <?php echo ($hostel['allow_half_payment'] ?? 0) ? 'checked' : ''; ?>>
                            <span><i class="fas fa-chart-line"></i> Allow Half Payments</span>
                        </label>
                        <div class="info-box mt-2">
                            <i class="fas fa-info-circle"></i>
                            If enabled, students can pay half of the room fee at booking and the remaining balance at check‑in. If disabled, students must pay the full amount upfront.
                        </div>
                    </div>

                    <!-- Bank Information -->
                    <div class="mt-4">
                        <label class="form-label">Bank Name</label>
                        <select class="form-select" name="bank_code">
                            <option value="">-- Select Bank --</option>
                            <?php foreach ($banks as $code => $bank): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>" <?php echo (isset($hostel['bank_code']) && $hostel['bank_code'] == $code) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($bank['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Bank Account Number</label>
                            <input type="text" class="form-control" name="bank_account" value="<?php echo htmlspecialchars($hostel['bank_account'] ?? ''); ?>" placeholder="Enter account number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Account Name</label>
                            <input type="text" class="form-control" name="account_name" value="<?php echo htmlspecialchars($hostel['account_name'] ?? ''); ?>" placeholder="Name on account">
                        </div>
                    </div>

                    <!-- Image Gallery -->
                    <div class="mt-4">
                        <label class="form-label">Current Images</label>
                        <div id="imageGallery" class="image-gallery">
                            <?php foreach ($all_images as $img): ?>
                                <div class="image-item" data-img="<?php echo htmlspecialchars($img); ?>">
                                    <img src="<?php echo htmlspecialchars($img); ?>" onclick="openLightbox('<?php echo htmlspecialchars($img); ?>', 'Hostel Image')">
                                    <button type="button" class="remove-image-btn" onclick="markForRemoval(this, '<?php echo htmlspecialchars($img); ?>')">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (empty($all_images)): ?>
                            <p class="text-muted"><i class="fas fa-image"></i> No images uploaded.</p>
                        <?php endif; ?>
                        <input type="hidden" name="removed_images" id="removedImages" value="[]">
                    </div>

                    <!-- Add New Image -->
                    <div class="mt-3">
                        <label class="form-label">Add New Image</label>
                        <input type="file" class="form-control" name="new_image" id="new_image" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewImage(this)">
                        <div id="imagePreview"></div>
                        <small class="text-muted">Adds a new image without deleting existing ones. Max 5MB. Supported: JPG, PNG, WebP, GIF</small>
                    </div>

                    <!-- Active Status -->
                    <div class="mt-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_active" id="isActive" <?php echo (isset($hostel['is_active']) && $hostel['is_active']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="isActive">
                                Active (visible to students)
                            </label>
                        </div>
                    </div>

                    <!-- Form Buttons -->
                    <div class="d-flex gap-3 mt-4">
                        <button type="submit" name="update_hostel" class="btn-primary-custom">
                            <i class="fas fa-save me-2"></i> Update Hostel
                        </button>
                        <a href="admin_hostels.php" class="btn-secondary-custom">
                            <i class="fas fa-times me-2"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    let removedImages = [];
    const removedInput = document.getElementById('removedImages');
    
    function markForRemoval(btn, imgPath) {
        if (confirm('Remove this image? It will be deleted permanently.')) {
            const imageDiv = btn.parentElement;
            imageDiv.style.opacity = '0.5';
            imageDiv.style.filter = 'grayscale(1)';
            btn.disabled = true;
            if (!removedImages.includes(imgPath)) {
                removedImages.push(imgPath);
                removedInput.value = JSON.stringify(removedImages);
            }
        }
    }
    
    function openLightbox(imageUrl, caption) {
        const lightbox = document.getElementById('lightbox');
        const lightboxImg = document.getElementById('lightboxImg');
        const lightboxCaption = document.getElementById('lightboxCaption');
        if (lightboxImg && lightboxCaption) {
            lightboxImg.src = imageUrl;
            lightboxCaption.textContent = caption || 'Hostel Image';
            lightbox.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    }
    
    function closeLightbox() {
        const lightbox = document.getElementById('lightbox');
        if (lightbox) {
            lightbox.classList.remove('active');
            document.body.style.overflow = '';
        }
    }
    
    function previewImage(input) {
        const preview = document.getElementById('imagePreview');
        if (!preview) return;
        preview.innerHTML = '';
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'image-preview';
                img.style.maxWidth = '200px';
                img.style.cursor = 'pointer';
                img.onclick = function() { openLightbox(e.target.result, 'New Image Preview'); };
                preview.appendChild(img);
            };
            reader.readAsDataURL(input.files[0]);
        }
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
    
    // Close modals on escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeLightbox();
            closeLogoutModal();
        }
    });
    
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        const lightbox = document.getElementById('lightbox');
        if (event.target == modal) closeLogoutModal();
        if (event.target == lightbox) closeLightbox();
    }
    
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