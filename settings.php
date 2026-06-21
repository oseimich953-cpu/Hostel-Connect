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
$user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();

$message = '';
$error = '';

// Handle password change
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate password strength
        $errors = [];
        if (strlen($new_password) < 8) {
            $errors[] = "Password must be at least 8 characters";
        }
        if (!preg_match('/[A-Z]/', $new_password)) {
            $errors[] = "Password must contain at least one uppercase letter";
        }
        if (!preg_match('/[a-z]/', $new_password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        }
        if (!preg_match('/[0-9]/', $new_password)) {
            $errors[] = "Password must contain at least one number";
        }
        
        // Verify current password
        if (password_verify($current_password, $user['password'])) {
            if (empty($errors)) {
                if ($new_password === $confirm_password) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->bind_param("si", $hashed_password, $user_id);
                    $stmt->execute();
                    $message = "Password changed successfully!";
                    $_SESSION['success'] = $message;
                } else {
                    $error = "New passwords do not match!";
                }
            } else {
                $error = implode("<br>", $errors);
            }
        } else {
            $error = "Current password is incorrect!";
        }
    } elseif (isset($_POST['update_notifications'])) {
        $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
        $push_notifications = isset($_POST['push_notifications']) ? 1 : 0;
        
        $table_check = $conn->query("SHOW TABLES LIKE 'user_settings'");
        if ($table_check->num_rows == 0) {
            $conn->query("CREATE TABLE user_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                email_notifications TINYINT DEFAULT 1,
                push_notifications TINYINT DEFAULT 1,
                profile_visibility TINYINT DEFAULT 1,
                activity_status TINYINT DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY user_id (user_id)
            )");
        }
        
        $stmt = $conn->prepare("INSERT INTO user_settings (user_id, email_notifications, push_notifications) VALUES (?, ?, ?) 
                                ON DUPLICATE KEY UPDATE email_notifications = ?, push_notifications = ?");
        $stmt->bind_param("iiiii", $user_id, $email_notifications, $push_notifications, $email_notifications, $push_notifications);
        $stmt->execute();
        
        $_SESSION['email_notifications'] = $email_notifications;
        $_SESSION['push_notifications'] = $push_notifications;
        $message = "Notification preferences updated!";
        $_SESSION['success'] = $message;
    } elseif (isset($_POST['update_privacy'])) {
        $profile_visibility = isset($_POST['profile_visibility']) ? 1 : 0;
        $activity_status = isset($_POST['activity_status']) ? 1 : 0;
        
        $table_check = $conn->query("SHOW TABLES LIKE 'user_settings'");
        if ($table_check->num_rows == 0) {
            $conn->query("CREATE TABLE user_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                email_notifications TINYINT DEFAULT 1,
                push_notifications TINYINT DEFAULT 1,
                profile_visibility TINYINT DEFAULT 1,
                activity_status TINYINT DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY user_id (user_id)
            )");
        }
        
        $stmt = $conn->prepare("INSERT INTO user_settings (user_id, profile_visibility, activity_status) VALUES (?, ?, ?) 
                                ON DUPLICATE KEY UPDATE profile_visibility = ?, activity_status = ?");
        $stmt->bind_param("iiiii", $user_id, $profile_visibility, $activity_status, $profile_visibility, $activity_status);
        $stmt->execute();
        
        $_SESSION['profile_visibility'] = $profile_visibility;
        $_SESSION['activity_status'] = $activity_status;
        $message = "Privacy settings updated!";
        $_SESSION['success'] = $message;
    }
}

// Get notification preferences
$email_notifications = $_SESSION['email_notifications'] ?? 1;
$push_notifications = $_SESSION['push_notifications'] ?? 1;
$profile_visibility = $_SESSION['profile_visibility'] ?? 1;
$activity_status = $_SESSION['activity_status'] ?? 1;

$current_session_id = session_id();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Settings - Hostel Connect</title>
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

        /* Settings Card */
        .settings-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
        }

        /* Sidebar Navigation */
        .settings-sidebar {
            background: var(--card-bg);
            border-right: 1px solid var(--border-color);
            padding: 1.5rem;
            height: 100%;
        }

        .settings-nav-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: var(--text-secondary);
            text-decoration: none;
            border-radius: 0.75rem;
            transition: all 0.3s;
            cursor: pointer;
            width: 100%;
            border: none;
            background: none;
            margin-bottom: 0.25rem;
        }

        .settings-nav-item:hover {
            background: var(--bg-primary);
            color: var(--primary-orange);
        }

        .settings-nav-item.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .settings-nav-item i {
            width: 24px;
            font-size: 1.1rem;
        }

        /* Settings Content */
        .settings-content {
            padding: 2rem;
        }

        .settings-section {
            display: none;
        }

        .settings-section.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-title i {
            color: var(--primary-orange);
        }

        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-control {
            border-radius: 0.75rem;
            border: 2px solid var(--border-color);
            padding: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .form-control:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
        }

        .form-check-input:checked {
            background-color: var(--primary-orange);
            border-color: var(--primary-orange);
        }

        .form-check-label {
            font-weight: 500;
            color: var(--text-primary);
        }

        .btn-save {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            padding: 0.6rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-save:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 0.6rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-danger-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239,68,68,0.3);
        }

        /* Theme Options */
        .theme-options {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-top: 1rem;
        }

        .theme-option {
            padding: 1rem;
            border: 2px solid var(--border-color);
            border-radius: 1rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: var(--bg-primary);
        }

        .theme-option:hover {
            border-color: var(--primary-orange);
            transform: translateY(-3px);
        }

        .theme-option.active {
            border-color: var(--primary-orange);
            background: rgba(249,115,22,0.1);
        }

        .theme-option i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            display: block;
            color: var(--primary-orange);
        }

        /* Password Strength */
        .password-strength {
            margin-top: 0.5rem;
            font-size: 0.7rem;
        }

        .strength-weak { color: #ef4444; }
        .strength-fair { color: #f59e0b; }
        .strength-good { color: #3b82f6; }
        .strength-strong { color: #10b981; }

        /* Session Item */
        .session-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            flex-wrap: wrap;
            gap: 1rem;
        }

        .session-item:last-child {
            border-bottom: none;
        }

        .session-device {
            font-weight: 600;
            color: var(--text-primary);
        }

        .session-time {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .badge-current {
            background: var(--success);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
        }

        /* Alert */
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

        hr {
            border-color: var(--border-color);
            margin: 1.5rem 0;
        }

        @media (max-width: 768px) {
            .settings-sidebar {
                border-right: none;
                border-bottom: 1px solid var(--border-color);
                padding: 1rem;
            }
            .settings-content {
                padding: 1.5rem;
            }
            .theme-options {
                grid-template-columns: 1fr;
            }
            .session-item {
                flex-direction: column;
                text-align: center;
            }
            .section-title {
                font-size: 1.2rem;
            }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="student_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <div class="d-flex align-items-center gap-2">
            <button class="theme-toggle" id="themeToggle">
                <i id="themeIcon" class="fas fa-moon"></i>
            </button>
            <a href="student_dashboard.php" class="btn btn-sm nav-link-custom px-3 py-2">
                <i class="fas fa-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <!-- Success/Error Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success-custom alert-custom">
                <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger-custom alert-custom">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="settings-card">
            <div class="row g-0">
                <!-- Sidebar -->
                <div class="col-md-4 col-lg-3">
                    <div class="settings-sidebar">
                        <div class="settings-nav-item active" data-section="appearance">
                            <i class="fas fa-palette"></i> Appearance
                        </div>
                        <div class="settings-nav-item" data-section="notifications">
                            <i class="fas fa-bell"></i> Notifications
                        </div>
                        <div class="settings-nav-item" data-section="security">
                            <i class="fas fa-shield-alt"></i> Security
                        </div>
                        <div class="settings-nav-item" data-section="privacy">
                            <i class="fas fa-lock"></i> Privacy
                        </div>
                        <div class="settings-nav-item" data-section="sessions">
                            <i class="fas fa-desktop"></i> Active Sessions
                        </div>
                    </div>
                </div>

                <!-- Content -->
                <div class="col-md-8 col-lg-9">
                    <div class="settings-content">
                        <!-- Appearance Settings -->
                        <div class="settings-section active" id="appearance">
                            <h2 class="section-title">
                                <i class="fas fa-palette"></i> Appearance
                            </h2>
                            
                            <div class="form-group mb-4">
                                <label class="form-label">Theme Mode</label>
                                <div class="theme-options">
                                    <div class="theme-option" data-theme="light">
                                        <i class="fas fa-sun"></i>
                                        <div>Light</div>
                                    </div>
                                    <div class="theme-option" data-theme="dark">
                                        <i class="fas fa-moon"></i>
                                        <div>Dark</div>
                                    </div>
                                    <div class="theme-option" data-theme="auto">
                                        <i class="fas fa-mobile-alt"></i>
                                        <div>Auto</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Notification Settings -->
                        <div class="settings-section" id="notifications">
                            <h2 class="section-title">
                                <i class="fas fa-bell"></i> Notification Preferences
                            </h2>
                            
                            <form method="POST">
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="email_notifications" id="email_notifications" value="1" <?php echo $email_notifications ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="email_notifications">
                                            Email Notifications
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Receive booking confirmations and updates via email</small>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="push_notifications" id="push_notifications" value="1" <?php echo $push_notifications ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="push_notifications">
                                            Push Notifications
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Receive instant notifications on your device</small>
                                </div>
                                
                                <button type="submit" name="update_notifications" class="btn-save">
                                    <i class="fas fa-save me-2"></i> Save Preferences
                                </button>
                            </form>
                        </div>

                        <!-- Security Settings -->
                        <div class="settings-section" id="security">
                            <h2 class="section-title">
                                <i class="fas fa-shield-alt"></i> Security
                            </h2>
                            
                            <form method="POST" id="passwordForm">
                                <div class="mb-3">
                                    <label class="form-label">Current Password</label>
                                    <input type="password" class="form-control" name="current_password" id="currentPassword" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">New Password</label>
                                    <input type="password" class="form-control" name="new_password" id="newPassword" required>
                                    <div class="password-strength" id="passwordStrength"></div>
                                    <small class="text-muted">Use at least 8 characters with uppercase, lowercase, and numbers</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Confirm New Password</label>
                                    <input type="password" class="form-control" name="confirm_password" id="confirmPassword" required>
                                    <div id="passwordMatch" style="font-size: 0.7rem; margin-top: 0.25rem;"></div>
                                </div>
                                
                                <button type="submit" name="change_password" class="btn-save" id="submitBtn">
                                    <i class="fas fa-key me-2"></i> Change Password
                                </button>
                            </form>
                        </div>

                        <!-- Privacy Settings -->
                        <div class="settings-section" id="privacy">
                            <h2 class="section-title">
                                <i class="fas fa-lock"></i> Privacy
                            </h2>
                            
                            <form method="POST">
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="profile_visibility" id="profile_visibility" value="1" <?php echo $profile_visibility ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="profile_visibility">
                                            Show my profile to other students
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Other students can view your basic profile information</small>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="activity_status" id="activity_status" value="1" <?php echo $activity_status ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="activity_status">
                                            Show my online status
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Others can see when you're active on the platform</small>
                                </div>
                                
                                <button type="submit" name="update_privacy" class="btn-save">
                                    <i class="fas fa-save me-2"></i> Save Privacy Settings
                                </button>
                            </form>
                        </div>

                        <!-- Active Sessions -->
                        <div class="settings-section" id="sessions">
                            <h2 class="section-title">
                                <i class="fas fa-desktop"></i> Active Sessions
                            </h2>
                            
                            <div class="session-list">
                                <div class="session-item">
                                    <div>
                                        <div class="session-device">
                                            <i class="fas fa-chrome me-2"></i> Chrome on 
                                            <?php 
                                            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
                                            echo strpos($user_agent, 'Windows') !== false ? 'Windows' : 
                                                (strpos($user_agent, 'Mac') !== false ? 'macOS' : 
                                                (strpos($user_agent, 'Linux') !== false ? 'Linux' : 'Unknown'));
                                            ?>
                                        </div>
                                        <div class="session-time">
                                            <i class="fas fa-circle" style="font-size: 0.5rem; color: var(--success);"></i> 
                                            Current session • Active now
                                        </div>
                                    </div>
                                    <span class="badge-current">Current</span>
                                </div>
                                <div class="session-item">
                                    <div>
                                        <div class="session-device">
                                            <i class="fas fa-mobile-alt me-2"></i> Mobile App
                                        </div>
                                        <div class="session-time">
                                            Last active <?php echo date('M j, Y g:i A'); ?>
                                        </div>
                                    </div>
                                    <button class="btn btn-sm btn-secondary" onclick="showToast('This is a demo feature', 'info')">Revoke</button>
                                </div>
                            </div>
                            
                            <hr>
                            <button class="btn-danger-custom" onclick="confirmLogoutAll()">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout from all devices
                            </button>
                            <div class="text-muted small mt-2">This will log you out on all devices except this one</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Password strength checker
    function checkPasswordStrength(password) {
        let strength = 0;
        if (password.length >= 8) strength++;
        if (password.match(/[A-Z]/)) strength++;
        if (password.match(/[a-z]/)) strength++;
        if (password.match(/[0-9]/)) strength++;
        
        if (strength === 0 || strength === 1) return { text: 'Weak', class: 'strength-weak' };
        if (strength === 2) return { text: 'Fair', class: 'strength-fair' };
        if (strength === 3) return { text: 'Good', class: 'strength-good' };
        return { text: 'Strong', class: 'strength-strong' };
    }
    
    // Password match checker
    function checkPasswordMatch() {
        const newPass = document.getElementById('newPassword').value;
        const confirmPass = document.getElementById('confirmPassword').value;
        const matchDiv = document.getElementById('passwordMatch');
        const submitBtn = document.getElementById('submitBtn');
        
        if (confirmPass === '') {
            matchDiv.innerHTML = '';
            if (submitBtn) submitBtn.disabled = false;
            return;
        }
        
        if (newPass === confirmPass) {
            matchDiv.innerHTML = '<i class="fas fa-check-circle"></i> Passwords match';
            matchDiv.style.color = '#10b981';
            if (submitBtn) submitBtn.disabled = false;
        } else {
            matchDiv.innerHTML = '<i class="fas fa-times-circle"></i> Passwords do not match';
            matchDiv.style.color = '#ef4444';
            if (submitBtn) submitBtn.disabled = true;
        }
    }
    
    // Real-time password strength
    const newPassword = document.getElementById('newPassword');
    if (newPassword) {
        newPassword.addEventListener('input', function() {
            const strength = checkPasswordStrength(this.value);
            const strengthDiv = document.getElementById('passwordStrength');
            strengthDiv.innerHTML = '<i class="fas fa-shield-alt"></i> Password strength: <span class="' + strength.class + '">' + strength.text + '</span>';
            checkPasswordMatch();
        });
    }
    
    const confirmPassword = document.getElementById('confirmPassword');
    if (confirmPassword) {
        confirmPassword.addEventListener('input', checkPasswordMatch);
    }
    
    // Theme Management
    function setTheme(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('theme', 'dark');
            const icon = document.getElementById('themeIcon');
            if (icon) icon.className = 'fas fa-sun';
        } else if (theme === 'light') {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('theme', 'light');
            const icon = document.getElementById('themeIcon');
            if (icon) icon.className = 'fas fa-moon';
        } else if (theme === 'auto') {
            localStorage.setItem('theme', 'auto');
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.setAttribute('data-theme', 'dark');
                const icon = document.getElementById('themeIcon');
                if (icon) icon.className = 'fas fa-sun';
            } else {
                document.documentElement.removeAttribute('data-theme');
                const icon = document.getElementById('themeIcon');
                if (icon) icon.className = 'fas fa-moon';
            }
        }
    }
    
    const savedTheme = localStorage.getItem('theme') || 'light';
    setTheme(savedTheme);
    
    const themeToggle = document.getElementById('themeToggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const currentTheme = localStorage.getItem('theme') || 'light';
            if (currentTheme === 'light') {
                setTheme('dark');
                showToast('Dark mode enabled', 'success');
            } else if (currentTheme === 'dark') {
                setTheme('light');
                showToast('Light mode enabled', 'success');
            } else {
                setTheme('light');
                showToast('Light mode enabled', 'success');
            }
            
            const newTheme = localStorage.getItem('theme') || 'light';
            document.querySelectorAll('.theme-option').forEach(opt => {
                opt.classList.remove('active');
                if (opt.dataset.theme === newTheme) {
                    opt.classList.add('active');
                }
            });
        });
    }
    
    document.querySelectorAll('.theme-option').forEach(option => {
        if (option.dataset.theme === savedTheme) {
            option.classList.add('active');
        }
        option.addEventListener('click', function() {
            const theme = this.dataset.theme;
            setTheme(theme);
            document.querySelectorAll('.theme-option').forEach(opt => opt.classList.remove('active'));
            this.classList.add('active');
            showToast(`${theme.charAt(0).toUpperCase() + theme.slice(1)} mode enabled`, 'success');
        });
    });
    
    // Settings navigation
    document.querySelectorAll('.settings-nav-item').forEach(item => {
        item.addEventListener('click', function() {
            const section = this.dataset.section;
            
            document.querySelectorAll('.settings-nav-item').forEach(nav => nav.classList.remove('active'));
            this.classList.add('active');
            
            document.querySelectorAll('.settings-section').forEach(sectionEl => sectionEl.classList.remove('active'));
            document.getElementById(section).classList.add('active');
            
            window.location.hash = section;
        });
    });
    
    // Check URL hash for section
    if (window.location.hash) {
        const hash = window.location.hash.substring(1);
        const targetSection = document.getElementById(hash);
        if (targetSection) {
            document.querySelectorAll('.settings-section').forEach(s => s.classList.remove('active'));
            targetSection.classList.add('active');
            document.querySelectorAll('.settings-nav-item').forEach(nav => nav.classList.remove('active'));
            const activeNav = document.querySelector(`.settings-nav-item[data-section="${hash}"]`);
            if (activeNav) activeNav.classList.add('active');
        }
    }
    
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast-custom ${type}`;
        toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i><div>${message}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }
    
    function confirmLogoutAll() {
        if (confirm('This will log you out from all devices including this one. You will need to login again.\n\nContinue?')) {
            window.location.href = 'logout_all.php';
        }
    }
    
    <?php if (isset($_SESSION['success'])): ?>
    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
    <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
</script>
</body>
</html>