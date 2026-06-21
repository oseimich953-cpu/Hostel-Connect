<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Get landlord details
$landlord = $conn->query("SELECT * FROM landlord_accounts WHERE id = $user_id")->fetch_assoc();

// Check if first login (you can add a `first_login` column or check last login)
$is_first_login = !isset($landlord['last_login']) || $landlord['last_login'] === null;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validate
    if (empty($current_password)) {
        $error = "Please enter your current password";
    } elseif (strlen($new_password) < 6) {
        $error = "New password must be at least 6 characters";
    } elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match";
    } else {
        // Verify current password
        if (password_verify($current_password, $landlord['password'])) {
            // Update password
            $new_hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE landlord_accounts SET password = ?, password_changed_at = NOW(), last_login = NOW() WHERE id = ?");
            $stmt->bind_param("si", $new_hashed, $user_id);
            
            if ($stmt->execute()) {
                $message = "Password changed successfully!";
                $_SESSION['password_changed'] = true;
                // Redirect after successful change
                if ($is_first_login) {
                    echo "<script>alert('Password changed successfully! Please login again.'); window.location.href='logout.php';</script>";
                    exit();
                }
            } else {
                $error = "Failed to change password. Please try again.";
            }
            $stmt->close();
        } else {
            $error = "Current password is incorrect";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Change Password - Landlord | Hostel Connect</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        /* Card */
        .password-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            animation: fadeInUp 0.6s ease;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Header */
        .password-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 2rem;
            text-align: center;
            color: white;
        }

        .password-icon {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.4); }
            70% { box-shadow: 0 0 0 15px rgba(59, 130, 246, 0); }
            100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0); }
        }

        .password-icon i {
            font-size: 2.5rem;
            color: white;
        }

        .password-header h2 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .password-header p {
            opacity: 0.9;
            font-size: 0.9rem;
        }

        /* Form Body */
        .password-body {
            padding: 2rem;
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .input-group-custom {
            position: relative;
        }

        .input-group-custom i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary-blue-light);
            font-size: 1rem;
            z-index: 10;
        }

        .form-control {
            padding: 0.75rem 1rem 0.75rem 2.5rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .form-control:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249, 115, 22, 0.25);
            outline: none;
        }

        /* Password Strength */
        .password-strength {
            margin-top: 0.75rem;
        }

        .strength-meter {
            height: 6px;
            background: var(--border-color);
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 0.5rem;
        }

        .strength-bar {
            height: 100%;
            width: 0;
            transition: all 0.3s;
        }

        .strength-bar.weak { width: 25%; background: var(--danger); }
        .strength-bar.fair { width: 50%; background: var(--warning); }
        .strength-bar.good { width: 75%; background: var(--info); }
        .strength-bar.strong { width: 100%; background: var(--success); }

        .strength-text {
            font-size: 0.7rem;
            display: flex;
            justify-content: space-between;
            color: var(--text-secondary);
        }

        .match-message {
            font-size: 0.7rem;
            margin-top: 0.25rem;
        }

        /* Alert Box */
        .info-box {
            background: rgba(59, 130, 246, 0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
            color: var(--info);
            border-left: 4px solid var(--info);
        }

        /* Buttons */
        .btn-change {
            width: 100%;
            padding: 0.85rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-change:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(30, 58, 138, 0.3);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1.5rem;
        }

        .alert-success-custom {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger-custom {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 1.5rem;
            color: var(--primary-orange);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
        }

        .back-link:hover {
            color: var(--primary-blue);
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 576px) {
            .password-header { padding: 1.5rem; }
            .password-header h2 { font-size: 1.4rem; }
            .password-body { padding: 1.5rem; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="password-card">
                <!-- Header -->
                <div class="password-header">
                    <div class="password-icon">
                        <i class="fas fa-key"></i>
                    </div>
                    <h2>Change Password</h2>
                    <p><?php echo $is_first_login ? 'Welcome! Please set your new password.' : 'Update your password for security.'; ?></p>
                </div>

                <!-- Body -->
                <div class="password-body">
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

                    <?php if ($is_first_login): ?>
                        <div class="info-box">
                            <i class="fas fa-info-circle"></i>
                            <span>This is your first login. Please change your default password to continue.</span>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <div class="input-group-custom">
                                <i class="fas fa-lock"></i>
                                <input type="password" class="form-control" name="current_password" placeholder="Enter your current password" required autofocus>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <div class="input-group-custom">
                                <i class="fas fa-key"></i>
                                <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Enter new password" required onkeyup="checkPasswordStrength()">
                            </div>
                            <div class="password-strength">
                                <div class="strength-meter">
                                    <div class="strength-bar" id="strengthBar"></div>
                                </div>
                                <div class="strength-text">
                                    <span>Password Strength:</span>
                                    <span id="strengthText">Not entered</span>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Confirm New Password</label>
                            <div class="input-group-custom">
                                <i class="fas fa-check-circle"></i>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Confirm new password" required onkeyup="checkPasswordMatch()">
                            </div>
                            <div id="matchMessage" class="match-message"></div>
                        </div>

                        <button type="submit" class="btn-change">
                            <i class="fas fa-save me-2"></i> Change Password
                        </button>
                    </form>

                    <a href="landlord_dashboard.php" class="back-link">
                        <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Password Strength Checker
    function checkPasswordStrength() {
        const password = document.getElementById('new_password').value;
        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        
        let strength = 0;
        if (password.length >= 6) strength++;
        if (password.length >= 10) strength++;
        if (/[A-Z]/.test(password)) strength++;
        if (/[a-z]/.test(password)) strength++;
        if (/[0-9]/.test(password)) strength++;
        if (/[^a-zA-Z0-9]/.test(password)) strength++;
        
        strengthBar.className = 'strength-bar';
        if (password.length === 0) {
            strengthBar.style.width = '0%';
            strengthText.innerHTML = 'Not entered';
            strengthText.style.color = '#64748b';
        } else if (strength <= 2) {
            strengthBar.classList.add('weak');
            strengthText.innerHTML = 'Weak';
            strengthText.style.color = '#ef4444';
        } else if (strength <= 4) {
            strengthBar.classList.add('fair');
            strengthText.innerHTML = 'Fair';
            strengthText.style.color = '#f59e0b';
        } else if (strength <= 5) {
            strengthBar.classList.add('good');
            strengthText.innerHTML = 'Good';
            strengthText.style.color = '#3b82f6';
        } else {
            strengthBar.classList.add('strong');
            strengthText.innerHTML = 'Strong';
            strengthText.style.color = '#10b981';
        }
        
        checkPasswordMatch();
    }
    
    // Password Match Checker
    function checkPasswordMatch() {
        const password = document.getElementById('new_password').value;
        const confirm = document.getElementById('confirm_password').value;
        const matchMessage = document.getElementById('matchMessage');
        
        if (confirm.length > 0) {
            if (password === confirm) {
                matchMessage.innerHTML = '<i class="fas fa-check-circle me-1"></i> Passwords match';
                matchMessage.style.color = '#10b981';
            } else {
                matchMessage.innerHTML = '<i class="fas fa-times-circle me-1"></i> Passwords do not match';
                matchMessage.style.color = '#ef4444';
            }
        } else {
            matchMessage.innerHTML = '';
        }
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>