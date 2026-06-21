<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Ensure hostels table has allow_half_payment column and rules columns
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS allow_half_payment TINYINT(1) NOT NULL DEFAULT 0");
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS rules_regulations VARCHAR(500) DEFAULT NULL");
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS rules_regulations_text TEXT DEFAULT NULL");

// Add mobile money columns if they don't exist
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS mobile_money_number VARCHAR(20) DEFAULT NULL");
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS mobile_money_provider VARCHAR(50) DEFAULT NULL");
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS mobile_money_name VARCHAR(100) DEFAULT NULL");

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Get landlord's hostel
$landlord_stmt = $conn->prepare("SELECT hostel_id FROM landlord_accounts WHERE id = ?");
$landlord_stmt->bind_param("i", $user_id);
$landlord_stmt->execute();
$landlord = $landlord_stmt->get_result()->fetch_assoc();
$landlord_stmt->close();

$hostel_id = $landlord['hostel_id'] ?? 0;

if (!$hostel_id) {
    $no_hostel = true;
} else {
    $no_hostel = false;
    
    // Get hostel details
    $hostel_stmt = $conn->prepare("SELECT * FROM hostels WHERE id = ?");
    $hostel_stmt->bind_param("i", $hostel_id);
    $hostel_stmt->execute();
    $hostel = $hostel_stmt->get_result()->fetch_assoc();
    $hostel_stmt->close();
}

// Helper function to upload PDF file
function uploadRulesFile($file, $hostel_id) {
    $target_dir = 'uploads/rules/';
    if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        return ['error' => 'Only PDF files are allowed for rules and regulations.'];
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return ['error' => 'File too large. Max 5MB.'];
    }
    $filename = 'rules_' . $hostel_id . '_' . time() . '.pdf';
    $filepath = $target_dir . $filename;
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => $filepath];
    }
    return ['error' => 'Failed to upload file.'];
}

// Handle form submission to update hostel
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_hostel']) && !$no_hostel) {
    $name = trim($_POST['name']);
    $location = trim($_POST['location']);
    $city = trim($_POST['city']);
    $description = trim($_POST['description']);
    $contact_person = trim($_POST['contact_person']);
    $contact_phone = trim($_POST['contact_phone']);
    $bank_name = trim($_POST['bank_name']);
    $bank_account = trim($_POST['bank_account']);
    $account_name = trim($_POST['account_name']);
    $allow_half_payment = isset($_POST['allow_half_payment']) ? 1 : 0;
    
    // Mobile Money fields
    $mobile_money_number = trim($_POST['mobile_money_number'] ?? '');
    $mobile_money_provider = trim($_POST['mobile_money_provider'] ?? '');
    $mobile_money_name = trim($_POST['mobile_money_name'] ?? '');
    
    // Handle rules & regulations
    $rules_file = $hostel['rules_regulations'] ?? null;
    $remove_rules_file = isset($_POST['remove_rules_file']) ? (int)$_POST['remove_rules_file'] : 0;
    $rules_text = trim($_POST['rules_text'] ?? '');
    
    if ($remove_rules_file && !empty($rules_file) && file_exists($rules_file)) {
        unlink($rules_file);
        $rules_file = null;
    }
    
    if (isset($_FILES['rules_file']) && $_FILES['rules_file']['error'] === UPLOAD_ERR_OK) {
        $upload_result = uploadRulesFile($_FILES['rules_file'], $hostel_id);
        if (isset($upload_result['success'])) {
            if (!empty($rules_file) && file_exists($rules_file)) unlink($rules_file);
            $rules_file = $upload_result['success'];
        } else if (isset($upload_result['error'])) {
            $errors[] = $upload_result['error'];
        }
    }
    
    // Handle amenities (checkbox array)
    $amenities = isset($_POST['amenities']) ? $_POST['amenities'] : [];
    $amenities_json = json_encode($amenities);
    
    $errors = [];
    
    if (empty($name)) $errors[] = "Hostel name is required";
    if (empty($location)) $errors[] = "Location is required";
    if (empty($city)) $errors[] = "City is required";
    if (empty($contact_person)) $errors[] = "Contact person is required";
    if (empty($contact_phone)) $errors[] = "Contact phone is required";
    
    // Handle image upload
    $image_url = $hostel['image_url'];
    
    if (isset($_FILES['hostel_image']) && $_FILES['hostel_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/hostels/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $ext = strtolower(pathinfo($_FILES['hostel_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array($ext, $allowed)) {
            if ($_FILES['hostel_image']['size'] <= 5 * 1024 * 1024) {
                $filename = 'hostel_' . $hostel_id . '_' . time() . '.' . $ext;
                $filepath = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['hostel_image']['tmp_name'], $filepath)) {
                    if (!empty($hostel['image_url']) && file_exists($hostel['image_url'])) {
                        unlink($hostel['image_url']);
                    }
                    $image_url = $filepath;
                } else {
                    $errors[] = "Failed to upload image";
                }
            } else {
                $errors[] = "Image file too large (max 5MB)";
            }
        } else {
            $errors[] = "Invalid image format. Use JPG, PNG, GIF, or WEBP";
        }
    }
    
    // Handle multiple images upload
    $existing_images = [];
    if (!empty($hostel['images'])) {
        $existing_images = json_decode($hostel['images'], true);
        if (!is_array($existing_images)) {
            $existing_images = [];
        }
    }
    
    if (isset($_FILES['additional_images'])) {
        $additional_images = $existing_images;
        foreach ($_FILES['additional_images']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['additional_images']['error'][$key] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['additional_images']['name'][$key], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $filename = 'hostel_' . $hostel_id . '_' . time() . '_' . $key . '.' . $ext;
                    $filepath = $upload_dir . $filename;
                    if (move_uploaded_file($tmp_name, $filepath)) {
                        $additional_images[] = $filepath;
                    }
                }
            }
        }
        $images_json = json_encode($additional_images);
    } else {
        $images_json = json_encode($existing_images);
    }
    
    if (empty($errors)) {
        $update_stmt = $conn->prepare("
            UPDATE hostels SET 
                name = ?, 
                location = ?, 
                city = ?, 
                description = ?, 
                contact_person = ?, 
                contact_phone = ?, 
                bank_name = ?, 
                bank_account = ?, 
                account_name = ?,
                amenities = ?,
                image_url = ?,
                images = ?,
                allow_half_payment = ?,
                rules_regulations = ?,
                rules_regulations_text = ?,
                mobile_money_number = ?,
                mobile_money_provider = ?,
                mobile_money_name = ?
            WHERE id = ?
        ");
        $update_stmt->bind_param(
            "ssssssssssssiissssi",
            $name, $location, $city, $description, 
            $contact_person, $contact_phone, $bank_name, $bank_account, $account_name,
            $amenities_json, $image_url, $images_json, $allow_half_payment,
            $rules_file, $rules_text,
            $mobile_money_number, $mobile_money_provider, $mobile_money_name,
            $hostel_id
        );
        
        if ($update_stmt->execute()) {
            $_SESSION['success'] = "Hostel information updated successfully!";
            header("Location: manage_hostel.php");
            exit();
        } else {
            $error = "Error updating hostel: " . $update_stmt->error;
        }
        $update_stmt->close();
    } else {
        $error = implode("<br>", $errors);
    }
}

// Predefined amenities list
$amenities_list = [
    'Free WiFi' => 'fas fa-wifi',
    'Air Conditioning' => 'fas fa-wind',
    'Heating' => 'fas fa-fire',
    '24/7 Security' => 'fas fa-shield-alt',
    'CCTV' => 'fas fa-video',
    'Parking' => 'fas fa-parking',
    'Laundry Service' => 'fas fa-tshirt',
    'Housekeeping' => 'fas fa-broom',
    'Study Room' => 'fas fa-book',
    'TV Room' => 'fas fa-tv',
    'Kitchen' => 'fas fa-utensils',
    'Dining Area' => 'fas fa-utensil-spoon',
    'Elevator' => 'fas fa-arrow-up',
    'Backup Generator' => 'fas fa-bolt',
    'Water Supply' => 'fas fa-tint',
    'Hot Water' => 'fas fa-hot-tub',
    'Library' => 'fas fa-book-open',
    'Gym' => 'fas fa-dumbbell',
    'Swimming Pool' => 'fas fa-swimmer',
    'Conference Room' => 'fas fa-chalkboard',
    'Reception' => 'fas fa-concierge-bell',
    'Fire Extinguisher' => 'fas fa-fire-extinguisher',
    'Smoke Detector' => 'fas fa-smog',
    'Electronic Lock' => 'fas fa-door-closed',
    'Power Outlets' => 'fas fa-plug',
    'Study Lamp' => 'fas fa-lightbulb',
    'Desk' => 'fas fa-chair',
    'Wardrobe' => 'fas fa-tshirt',
    'Bedding' => 'fas fa-bed',
    'Mosquito Net' => 'fas fa-bug',
    'Curtains' => 'fas fa-window-maximize'
];

// Bank list for dropdown
$banks = [
    'GCB Bank Limited' => 'GCB Bank Limited',
    'Access Bank Ghana' => 'Access Bank Ghana',
    'Stanbic Bank Ghana' => 'Stanbic Bank Ghana',
    'Standard Chartered Bank' => 'Standard Chartered Bank',
    'Ecobank Ghana' => 'Ecobank Ghana',
    'Fidelity Bank Ghana' => 'Fidelity Bank Ghana',
    'Republic Bank' => 'Republic Bank',
    'CalBank' => 'CalBank',
    'Absa Bank Ghana' => 'Absa Bank Ghana',
    'First National Bank' => 'First National Bank',
    'Prudential Bank' => 'Prudential Bank',
    'Universal Merchant Bank' => 'Universal Merchant Bank',
    'OmniBSIC Bank' => 'OmniBSIC Bank',
    'Zenith Bank Ghana' => 'Zenith Bank Ghana',
    'United Bank for Africa' => 'United Bank for Africa'
];

// Mobile Money providers
$mobile_money_providers = [
    'MTN MoMo' => 'MTN MoMo',
    'Vodafone Cash' => 'Vodafone Cash',
    'AirtelTigo Money' => 'AirtelTigo Money'
];

// Check for session success message
if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Manage Hostel - Hostel Connect</title>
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
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
            background-attachment: fixed;
            min-height: 100vh;
        }

        /* Navbar */
        .navbar-custom {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: var(--shadow-sm);
            padding: 0.75rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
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
            color: #475569;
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
            color: #64748b;
        }

        .theme-toggle:hover {
            background: #f1f5f9;
            color: var(--primary-orange);
        }

        /* Back Link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: white;
            text-decoration: none;
            margin-bottom: 1rem;
            background: rgba(0,0,0,0.3);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            transition: all 0.3s;
        }

        .back-link:hover {
            background: rgba(0,0,0,0.5);
            transform: translateX(-5px);
            color: white;
        }

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Card */
        .manage-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1.5rem;
            color: white;
        }

        .card-header-custom h2 {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-header-custom p {
            opacity: 0.9;
            font-size: 0.85rem;
        }

        .card-body-custom {
            padding: 1.5rem;
        }

        /* Section Titles */
        .section-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin: 1.5rem 0 1rem;
            color: var(--text-primary);
            border-left: 3px solid var(--primary-orange);
            padding-left: 0.75rem;
        }

        .section-title:first-of-type {
            margin-top: 0;
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-label .required {
            color: var(--danger);
            margin-left: 0.25rem;
        }

        .form-control, .form-select {
            padding: 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
            outline: none;
        }

        textarea.form-control {
            resize: vertical;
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

        /* Amenities Grid */
        .amenities-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 0.75rem;
            margin-top: 0.5rem;
            padding: 1rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid var(--border-color);
        }

        .amenity-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem;
            background: var(--card-bg);
            border-radius: 0.5rem;
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }

        .amenity-checkbox:hover {
            background: var(--bg-primary);
            border-color: var(--primary-orange);
        }

        .amenity-checkbox input {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: var(--primary-orange);
        }

        .amenity-checkbox span {
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-secondary);
        }

        .amenity-checkbox span i {
            width: 20px;
            color: var(--primary-orange);
        }

        /* Rules Section */
        .rules-section {
            background: rgba(249,115,22,0.1);
            border-radius: 1rem;
            padding: 1rem;
            margin: 1rem 0;
            border-left: 4px solid var(--primary-orange);
        }

        .rules-section h3 {
            color: var(--primary-orange);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1rem;
        }

        .current-rules-file {
            background: var(--bg-primary);
            padding: 0.5rem;
            border-radius: 0.5rem;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-remove-rules {
            background: var(--danger);
            color: white;
            border: none;
            padding: 0.2rem 0.5rem;
            border-radius: 0.25rem;
            cursor: pointer;
            font-size: 0.7rem;
        }

        .btn-remove-rules:hover {
            background: #dc2626;
        }

        /* Image Preview */
        .image-preview {
            max-width: 200px;
            margin-top: 0.5rem;
            border-radius: 0.75rem;
            border: 2px solid var(--primary-orange);
        }

        .image-preview-small {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 0.5rem;
            border: 2px solid var(--primary-orange);
        }

        /* Submit Button */
        .btn-submit {
            width: 100%;
            padding: 0.85rem;
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(16,185,129,0.3);
        }

        /* Info Box */
        .info-box {
            background: rgba(59,130,246,0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 1rem;
            font-size: 0.8rem;
            color: var(--info);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 4px solid var(--info);
        }

        /* Payment Methods Section */
        .payment-methods-section {
            background: var(--bg-primary);
            border-radius: 1rem;
            padding: 1rem;
            border: 1px solid var(--border-color);
        }

        .payment-methods-section .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1rem;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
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
            .card-body-custom { padding: 1rem; }
            .amenities-grid { grid-template-columns: 1fr; }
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_rooms.php">
                        <i class="fas fa-bed me-1"></i> Manage Rooms
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_verify_receipts.php">
                        <i class="fas fa-receipt me-1"></i> Receipts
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
        <a href="landlord_dashboard.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <!-- Main Card -->
        <div class="manage-card">
            <div class="card-header-custom">
                <h2><i class="fas fa-building"></i> Manage Hostel</h2>
                <p>Update your hostel information, contact details, and payment methods</p>
            </div>
            <div class="card-body-custom">
                <?php if ($error): ?>
                    <div class="alert alert-danger-custom alert-custom">
                        <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($message): ?>
                    <div class="alert alert-success-custom alert-custom">
                        <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($no_hostel): ?>
                    <div class="alert alert-danger-custom alert-custom">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        No hostel has been assigned to your account yet. Please contact the administrator.
                    </div>
                <?php else: ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <!-- Basic Information -->
                    <h3 class="section-title">Basic Information</h3>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Hostel Name <span class="required">*</span></label>
                                <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($hostel['name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Location <span class="required">*</span></label>
                                <input type="text" class="form-control" name="location" value="<?php echo htmlspecialchars($hostel['location']); ?>" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">City <span class="required">*</span></label>
                                <input type="text" class="form-control" name="city" value="<?php echo htmlspecialchars($hostel['city']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Contact Person <span class="required">*</span></label>
                                <input type="text" class="form-control" name="contact_person" value="<?php echo htmlspecialchars($hostel['contact_person']); ?>" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Contact Phone <span class="required">*</span></label>
                                <input type="tel" class="form-control" name="contact_phone" value="<?php echo htmlspecialchars($hostel['contact_phone']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Total Rooms</label>
                                <input type="text" class="form-control" value="<?php echo $hostel['total_rooms']; ?>" disabled readonly>
                                <small class="text-muted">Total rooms are automatically calculated from room listings</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="4"><?php echo htmlspecialchars($hostel['description']); ?></textarea>
                    </div>
                    
                    <!-- Payment Policy -->
                    <h3 class="section-title">Payment Policy</h3>
                    
                    <div class="mb-3">
                        <label class="toggle-switch">
                            <input type="checkbox" name="allow_half_payment" value="1" <?php echo ($hostel['allow_half_payment'] ?? 0) ? 'checked' : ''; ?>>
                            <span><i class="fas fa-chart-line"></i> Allow Half Payments</span>
                        </label>
                        <small class="text-muted d-block mt-1">If enabled, students can pay half of the room fee at booking and the remaining balance at check-in.</small>
                    </div>
                    
                    <!-- Rules & Regulations -->
                    <h3 class="section-title">Rules & Regulations</h3>
                    
                    <div class="rules-section">
                        <h3><i class="fas fa-file-contract"></i> Hostel Rules</h3>
                        
                        <div class="mb-3">
                            <label class="form-label">Upload Rules Document (PDF)</label>
                            <input type="file" class="form-control" name="rules_file" accept="application/pdf" onchange="previewRulesFile(this)">
                            <?php if (!empty($hostel['rules_regulations']) && file_exists($hostel['rules_regulations'])): ?>
                                <div class="current-rules-file">
                                    <i class="fas fa-file-pdf" style="color: var(--danger);"></i>
                                    <a href="<?php echo htmlspecialchars($hostel['rules_regulations']); ?>" target="_blank">Current Rules Document</a>
                                    <button type="button" class="btn-remove-rules" onclick="removeRulesFile()">Remove</button>
                                    <input type="hidden" name="remove_rules_file" id="remove_rules_file" value="0">
                                </div>
                            <?php endif; ?>
                            <small class="text-muted">Upload a PDF file containing hostel rules and regulations (max 5MB).</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Or Enter Rules as Text</label>
                            <textarea class="form-control" name="rules_text" rows="6" placeholder="Enter hostel rules and regulations here..."><?php echo htmlspecialchars($hostel['rules_regulations_text'] ?? ''); ?></textarea>
                            <small class="text-muted">If both file and text are provided, the file will be shown first to students.</small>
                        </div>
                    </div>
                    
                    <!-- Payment Methods Section -->
                    <h3 class="section-title">Payment Methods</h3>
                    
                    <div class="payment-methods-section">
                        <p class="text-muted mb-3">Provide payment details for students. At least one payment method is recommended.</p>
                        
                        <!-- Bank Account Information -->
                        <h4 class="mb-3" style="font-size: 1rem; font-weight: 600; color: var(--text-primary);">
                            <i class="fas fa-university" style="color: var(--primary-orange);"></i> Bank Transfer
                        </h4>
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Bank Name</label>
                                    <select class="form-select" name="bank_name">
                                        <option value="">-- Select Bank --</option>
                                        <?php foreach ($banks as $bank): ?>
                                            <option value="<?php echo htmlspecialchars($bank); ?>" <?php echo ($hostel['bank_name'] == $bank) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($bank); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Account Number</label>
                                    <input type="text" class="form-control" name="bank_account" value="<?php echo htmlspecialchars($hostel['bank_account']); ?>" placeholder="e.g., 1011100879053">
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Account Name</label>
                            <input type="text" class="form-control" name="account_name" value="<?php echo htmlspecialchars($hostel['account_name']); ?>" placeholder="e.g., Michael Acheampong Osei">
                        </div>
                        
                        <hr class="my-4">
                        
                        <!-- Mobile Money Information -->
                        <h4 class="mb-3" style="font-size: 1rem; font-weight: 600; color: var(--text-primary);">
                            <i class="fas fa-mobile-alt" style="color: var(--primary-orange);"></i> Mobile Money
                        </h4>
                        
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Mobile Money Number</label>
                                    <input type="tel" class="form-control" name="mobile_money_number" value="<?php echo htmlspecialchars($hostel['mobile_money_number'] ?? ''); ?>" placeholder="024XXXXXXX">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Provider</label>
                                    <select class="form-select" name="mobile_money_provider">
                                        <option value="">-- Select Provider --</option>
                                        <?php foreach ($mobile_money_providers as $provider): ?>
                                            <option value="<?php echo htmlspecialchars($provider); ?>" <?php echo (isset($hostel['mobile_money_provider']) && $hostel['mobile_money_provider'] == $provider) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($provider); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Account Name</label>
                                    <input type="text" class="form-control" name="mobile_money_name" value="<?php echo htmlspecialchars($hostel['mobile_money_name'] ?? ''); ?>" placeholder="Name on account">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <div>Payment information will be shown to students when they need to make payments. Please ensure it's accurate.</div>
                    </div>
                    
                    <!-- Amenities -->
                    <h3 class="section-title">Amenities</h3>
                    
                    <div class="amenities-grid">
                        <?php 
                        $current_amenities = [];
                        if (!empty($hostel['amenities'])) {
                            $current_amenities = json_decode($hostel['amenities'], true);
                            if (!is_array($current_amenities)) {
                                $current_amenities = [];
                            }
                        }
                        foreach ($amenities_list as $amenity => $icon): 
                        ?>
                            <label class="amenity-checkbox">
                                <input type="checkbox" name="amenities[]" value="<?php echo htmlspecialchars($amenity); ?>" 
                                    <?php echo in_array($amenity, $current_amenities) ? 'checked' : ''; ?>>
                                <span><i class="<?php echo $icon; ?>"></i> <?php echo htmlspecialchars($amenity); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Images -->
                    <h3 class="section-title">Images</h3>
                    
                    <div class="mb-3">
                        <label class="form-label">Main Hostel Image</label>
                        <input type="file" class="form-control" name="hostel_image" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewImage(this, 'mainImagePreview')">
                        <div id="mainImagePreview">
                            <?php if (!empty($hostel['image_url']) && file_exists($hostel['image_url'])): ?>
                                <img src="<?php echo $hostel['image_url']; ?>" class="image-preview">
                            <?php endif; ?>
                        </div>
                        <small class="text-muted">Recommended: 800x600 pixels, JPG or PNG format, max 5MB</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Additional Images (Multiple)</label>
                        <input type="file" class="form-control" name="additional_images[]" accept="image/jpeg,image/png,image/jpg,image/webp" multiple onchange="previewMultipleImages(this, 'additionalImagesPreview')">
                        <div id="additionalImagesPreview" class="d-flex flex-wrap gap-2 mt-2">
                            <?php 
                            $additional_imgs = [];
                            if (!empty($hostel['images'])) {
                                $additional_imgs = json_decode($hostel['images'], true);
                                if (is_array($additional_imgs)) {
                                    foreach ($additional_imgs as $img):
                                        if (file_exists($img)):
                            ?>
                                            <img src="<?php echo $img; ?>" class="image-preview-small">
                            <?php 
                                        endif;
                                    endforeach;
                                }
                            }
                            ?>
                        </div>
                        <small class="text-muted">You can select multiple images. Supported formats: JPG, PNG, WEBP (max 5MB each)</small>
                    </div>
                    
                    <button type="submit" name="update_hostel" class="btn-submit mt-3">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </form>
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

    let removedImages = [];
    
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
    
    function previewImage(input, previewId) {
        const preview = document.getElementById(previewId);
        if (!preview) return;
        preview.innerHTML = '';
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'image-preview';
                preview.appendChild(img);
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    function previewMultipleImages(input, previewId) {
        const preview = document.getElementById(previewId);
        if (!preview) return;
        preview.innerHTML = '';
        if (input.files) {
            for (let i = 0; i < input.files.length; i++) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'image-preview-small';
                    preview.appendChild(img);
                };
                reader.readAsDataURL(input.files[i]);
            }
        }
    }
    
    function previewRulesFile(input) {
        const file = input.files[0];
        if (file && file.type === 'application/pdf') {
            alert('File "' + file.name + '" selected for upload.');
        } else if (file) {
            alert('Please select a PDF file.');
            input.value = '';
        }
    }
    
    function removeRulesFile() {
        if (confirm('Remove the current rules document?')) {
            document.getElementById('remove_rules_file').value = '1';
            const fileDiv = document.querySelector('.current-rules-file');
            if (fileDiv) fileDiv.style.display = 'none';
        }
    }
    
    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>