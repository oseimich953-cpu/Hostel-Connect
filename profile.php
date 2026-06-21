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

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Get user data
$user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $gender = $_POST['gender'];
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_phone = trim($_POST['emergency_phone']);
    $emergency_relationship = $_POST['emergency_relationship'];
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validate
    $errors = [];
    if (empty($full_name)) $errors[] = "Full name is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required";
    if (!preg_match('/^[0-9]{10,15}$/', $phone)) $errors[] = "Valid phone number is required";
    
    // Handle profile image upload
    $profile_image = $user['profile_image'];
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/profiles/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
        
        $ext = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array($ext, $allowed) && $_FILES['profile_image']['size'] <= 2 * 1024 * 1024) {
            // Delete old image
            if ($profile_image && file_exists($profile_image)) {
                unlink($profile_image);
            }
            $filename = 'user_' . $user_id . '_' . time() . '.' . $ext;
            $filepath = $upload_dir . $filename;
            if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $filepath)) {
                $profile_image = $filepath;
            }
        } else {
            $errors[] = "Profile image must be JPG, PNG, GIF, or WEBP and less than 2MB";
        }
    }
    
    // Password change
    $password_updated = false;
    if (!empty($new_password)) {
        if (empty($current_password)) {
            $errors[] = "Current password is required to change password";
        } elseif (strlen($new_password) < 6) {
            $errors[] = "New password must be at least 6 characters";
        } elseif ($new_password !== $confirm_password) {
            $errors[] = "New passwords do not match";
        } else {
            // Verify current password
            if (password_verify($current_password, $user['password'])) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $conn->query("UPDATE users SET password = '$hashed_password' WHERE id = $user_id");
                $password_updated = true;
            } else {
                $errors[] = "Current password is incorrect";
            }
        }
    }
    
    if (empty($errors)) {
        // Check if email is already used by another user
        $check_email = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check_email->bind_param("si", $email, $user_id);
        $check_email->execute();
        if ($check_email->get_result()->num_rows > 0) {
            $error = "Email already in use by another account";
        } else {
            $stmt = $conn->prepare("UPDATE users SET full_name=?, email=?, phone=?, gender=?, profile_image=?, emergency_contact_name=?, emergency_contact_phone=?, emergency_contact_relationship=? WHERE id=?");
            $stmt->bind_param("ssssssssi", $full_name, $email, $phone, $gender, $profile_image, $emergency_name, $emergency_phone, $emergency_relationship, $user_id);
            
            if ($stmt->execute()) {
                if ($password_updated) {
                    $message = "Profile and password updated successfully!";
                } else {
                    $message = "Profile updated successfully!";
                }
                // Update session
                $_SESSION['full_name'] = $full_name;
                $_SESSION['email'] = $email;
                $_SESSION['phone'] = $phone;
                $_SESSION['profile_image'] = $profile_image;
                // Refresh user data
                $user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();
            } else {
                $error = "Update failed: " . $stmt->error;
            }
            $stmt->close();
        }
        $check_email->close();
    } else {
        $error = implode("<br>", $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>My Profile - Hostel Connect</title>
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

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Profile Card */
        .profile-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
        }

        /* Profile Header */
        .profile-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 2rem;
            text-align: center;
            color: white;
            position: relative;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            margin: 0 auto 1rem;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border: 4px solid white;
            box-shadow: var(--shadow-md);
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-avatar i {
            font-size: 3rem;
            color: var(--primary-blue);
        }

        .profile-name {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .profile-username {
            opacity: 0.9;
            font-size: 0.85rem;
        }

        .profile-edit-badge {
            position: absolute;
            bottom: -15px;
            left: 50%;
            transform: translateX(-50%);
            background: white;
            border-radius: 50px;
            padding: 0.25rem 1rem;
            font-size: 0.7rem;
            color: var(--primary-orange);
            box-shadow: var(--shadow-sm);
            font-weight: 500;
        }

        /* Profile Form */
        .profile-form {
            padding: 2rem;
        }

        .form-section {
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }

        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .form-section-title {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1.25rem;
            color: var(--primary-orange);
            font-size: 1.1rem;
            font-weight: 600;
        }

        .form-label-custom {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-control-custom, .form-select-custom {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
        }

        .form-control-custom:focus, .form-select-custom:focus {
            outline: none;
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
        }

        .form-control-custom[readonly],
        .form-control-custom:disabled {
            background: var(--bg-primary);
            cursor: not-allowed;
            opacity: 0.7;
        }

        /* Image Upload */
        .image-upload-container {
            text-align: center;
            margin-bottom: 1.5rem;
        }

        .upload-btn {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            padding: 0.6rem 1.2rem;
            border-radius: 50px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .upload-btn:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .file-input {
            display: none;
        }

        /* Password Hint */
        .password-hint {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .password-match-success {
            color: var(--success);
        }

        .password-match-error {
            color: var(--danger);
        }

        /* Buttons */
        .btn-save {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
            width: 100%;
        }

        .btn-save:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1.5rem;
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
        .toast-custom.error { border-left: 4px solid var(--danger); }

        /* Responsive */
        @media (max-width: 768px) {
            .profile-header { padding: 1.5rem; }
            .profile-avatar { width: 100px; height: 100px; }
            .profile-form { padding: 1.25rem; }
            .profile-name { font-size: 1.2rem; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }

        @media (max-width: 480px) {
            .main-container { padding: 1rem; }
            .profile-avatar { width: 80px; height: 80px; }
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
        <a class="navbar-brand" href="student_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="student_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="hostels.php">
                        <i class="fas fa-building me-1"></i> Browse
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="my_rentals.php">
                        <i class="fas fa-file-contract me-1"></i> Bookings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2 active" href="profile.php">
                        <i class="fas fa-user me-1"></i> Profile
                    </a>
                </li>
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
                    <a class="nav-link btn-custom btn-primary-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main class="main-container">
    <div class="container">
        <div class="profile-card">
            <!-- Profile Header -->
            <div class="profile-header">
                <div class="profile-avatar" id="profileAvatar">
                    <?php if (!empty($user['profile_image']) && file_exists($user['profile_image'])): ?>
                        <img src="<?php echo htmlspecialchars($user['profile_image']); ?>" alt="Profile" id="avatarImg">
                    <?php else: ?>
                        <i class="fas fa-user-circle" id="avatarIcon"></i>
                    <?php endif; ?>
                </div>
                <div class="profile-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                <div class="profile-username">@<?php echo htmlspecialchars($user['username']); ?></div>
                <div class="profile-edit-badge">
                    <i class="fas fa-pen me-1"></i> Edit Profile
                </div>
            </div>
            
            <!-- Profile Form -->
            <div class="profile-form">
                <?php if ($message): ?>
                    <div class="alert alert-success-custom alert-custom">
                        <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                    </div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger-custom alert-custom">
                        <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data" id="profileForm">
                    <!-- Image Upload -->
                    <div class="image-upload-container">
                        <label class="upload-btn">
                            <i class="fas fa-camera me-2"></i> Change Profile Picture
                            <input type="file" name="profile_image" class="file-input" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp">
                        </label>
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-info-circle me-1"></i> Max 2MB. Allowed: JPG, PNG, GIF, WEBP
                        </small>
                    </div>
                    
                    <!-- Personal Information -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-user-circle"></i> Personal Information
                        </h3>
                        
                        <div class="mb-3">
                            <label class="form-label-custom">Username</label>
                            <input type="text" class="form-control-custom" value="<?php echo htmlspecialchars($user['username']); ?>" disabled>
                            <small class="text-muted">Username cannot be changed</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label-custom">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control-custom" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                        </div>
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label-custom">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control-custom" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Phone <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control-custom" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                                <small class="text-muted">Format: 10-15 digits</small>
                            </div>
                        </div>
                        
                        <div class="mt-3">
                            <label class="form-label-custom">Gender</label>
                            <select class="form-select-custom" name="gender">
                                <option value="male" <?php echo ($user['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
                                <option value="female" <?php echo ($user['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Emergency Contact -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-ambulance"></i> Emergency Contact
                        </h3>
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label-custom">Emergency Contact Name</label>
                                <input type="text" class="form-control-custom" name="emergency_name" value="<?php echo htmlspecialchars($user['emergency_contact_name'] ?? ''); ?>" placeholder="Full name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Emergency Contact Phone</label>
                                <input type="tel" class="form-control-custom" name="emergency_phone" value="<?php echo htmlspecialchars($user['emergency_contact_phone'] ?? ''); ?>" placeholder="Phone number">
                            </div>
                        </div>
                        
                        <div class="mt-3">
                            <label class="form-label-custom">Relationship</label>
                            <select class="form-select-custom" name="emergency_relationship">
                                <option value="">Select relationship</option>
                                <option value="parent" <?php echo ($user['emergency_contact_relationship'] ?? '') == 'parent' ? 'selected' : ''; ?>>Parent</option>
                                <option value="guardian" <?php echo ($user['emergency_contact_relationship'] ?? '') == 'guardian' ? 'selected' : ''; ?>>Guardian</option>
                                <option value="sibling" <?php echo ($user['emergency_contact_relationship'] ?? '') == 'sibling' ? 'selected' : ''; ?>>Sibling</option>
                                <option value="relative" <?php echo ($user['emergency_contact_relationship'] ?? '') == 'relative' ? 'selected' : ''; ?>>Relative</option>
                                <option value="friend" <?php echo ($user['emergency_contact_relationship'] ?? '') == 'friend' ? 'selected' : ''; ?>>Friend</option>
                                <option value="other" <?php echo ($user['emergency_contact_relationship'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Change Password -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-lock"></i> Change Password
                        </h3>
                        
                        <div class="mb-3">
                            <label class="form-label-custom">Current Password</label>
                            <input type="password" class="form-control-custom" name="current_password" id="currentPassword">
                            <small class="password-hint">Required only if changing password</small>
                        </div>
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label-custom">New Password</label>
                                <input type="password" class="form-control-custom" name="new_password" id="newPassword">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Confirm New Password</label>
                                <input type="password" class="form-control-custom" name="confirm_password" id="confirmPassword">
                            </div>
                        </div>
                        <div id="passwordMatchHint" class="password-hint mt-2"></div>
                    </div>
                    
                    <button type="submit" class="btn-save" id="submitBtn">
                        <i class="fas fa-save me-2"></i> Save Changes
                    </button>
                </form>
            </div>
        </div>
    </div>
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
    
    // Password match validation
    const newPassword = document.getElementById('newPassword');
    const confirmPassword = document.getElementById('confirmPassword');
    const passwordMatchHint = document.getElementById('passwordMatchHint');
    
    function checkPasswordMatch() {
        if (newPassword.value || confirmPassword.value) {
            if (newPassword.value === confirmPassword.value && newPassword.value.length >= 6) {
                passwordMatchHint.innerHTML = '<i class="fas fa-check-circle me-1"></i> Passwords match';
                passwordMatchHint.className = 'password-hint mt-2 password-match-success';
            } else if (newPassword.value !== confirmPassword.value && confirmPassword.value) {
                passwordMatchHint.innerHTML = '<i class="fas fa-times-circle me-1"></i> Passwords do not match';
                passwordMatchHint.className = 'password-hint mt-2 password-match-error';
            } else if (newPassword.value.length > 0 && newPassword.value.length < 6) {
                passwordMatchHint.innerHTML = '<i class="fas fa-info-circle me-1"></i> Password must be at least 6 characters';
                passwordMatchHint.className = 'password-hint mt-2';
            } else {
                passwordMatchHint.innerHTML = '';
            }
        } else {
            passwordMatchHint.innerHTML = '';
        }
    }
    
    if (newPassword && confirmPassword) {
        newPassword.addEventListener('keyup', checkPasswordMatch);
        confirmPassword.addEventListener('keyup', checkPasswordMatch);
    }
    
    // Profile image preview
    const fileInput = document.querySelector('input[name="profile_image"]');
    if (fileInput) {
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    const avatarDiv = document.getElementById('profileAvatar');
                    avatarDiv.innerHTML = `<img src="${event.target.result}" alt="Profile" style="width:100%;height:100%;object-fit:cover">`;
                };
                reader.readAsDataURL(file);
            }
        });
    }
    
    // Toast Notification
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
    
    // Logout Functions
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
    
    // Auto-hide messages after 5 seconds
    setTimeout(function() {
        const messages = document.querySelectorAll('.alert-custom');
        messages.forEach(msg => {
            setTimeout(() => {
                msg.style.opacity = '0';
                setTimeout(() => msg.remove(), 300);
            }, 5000);
        });
    }, 1000);
    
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