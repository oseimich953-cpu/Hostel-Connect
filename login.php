<?php
session_start();

// ============================================
// SECURITY HEADERS
// ============================================
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Strict-Transport-Security: max-age=31536000; includeSubDomains");

// Force HTTPS in production (remove if using localhost)
/* if ($_SERVER['SERVER_NAME'] !== 'localhost' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'on')) {
    header("Location: https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
    exit();
}*/

include 'config.php';

// ============================================
// FIXED: AUTO-LOGOUT Check - Prevent redirect loop
// ============================================
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    // Check if session has expired due to inactivity
    $timeout_duration = 300; // 5 minutes
    $session_expired = false;
    
    if (isset($_SESSION['last_activity'])) {
        $duration = time() - $_SESSION['last_activity'];
        if ($duration > $timeout_duration) {
            $session_expired = true;
        }
    }
    
    if ($session_expired) {
        // Session expired - clear and redirect to login with timeout message
        $_SESSION = array();
        session_destroy();
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        header("Location: login.php?timeout=1");
        exit();
    }
    
    // Update last activity time
    $_SESSION['last_activity'] = time();
    
    // ============================================
    // FIXED: Check if role exists before redirecting
    // ============================================
    if (isset($_SESSION['role'])) {
        if ($_SESSION['role'] === 'admin') {
            header("Location: admin_dashboard.php");
            exit();
        } elseif ($_SESSION['role'] === 'landlord') {
            header("Location: landlord_dashboard.php");
            exit();
        } elseif ($_SESSION['role'] === 'student') {
            header("Location: student_dashboard.php");
            exit();
        } else {
            // Invalid role - clear session and redirect to login
            $_SESSION = array();
            session_destroy();
            header("Location: login.php");
            exit();
        }
    }
}

$error = '';
$success = '';

// ============================================
// CHECK FOR TIMEOUT PARAMETER
// ============================================
$timeout_message = isset($_GET['timeout']) ? true : false;

// ============================================
// CSRF TOKEN GENERATION
// ============================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================
// RATE LIMITING FUNCTIONS
// ============================================
function getLoginAttempts($identifier) {
    global $conn;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM login_attempts WHERE (username = ? OR ip_address = ?) AND attempt_time > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    $stmt->bind_param("ss", $identifier, $identifier);
    $stmt->execute();
    $count = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    return $count;
}

function logLoginAttempt($identifier, $ip, $success) {
    global $conn;
    $stmt = $conn->prepare("INSERT INTO login_attempts (username, ip_address, success, attempt_time) VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("ssi", $identifier, $ip, $success);
    $stmt->execute();
    $stmt->close();
}

function isAccountLocked($identifier) {
    global $conn;
    $stmt = $conn->prepare("SELECT account_locked, lock_time FROM users WHERE username = ? OR email = ?");
    $stmt->bind_param("ss", $identifier, $identifier);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($result && isset($result['account_locked']) && $result['account_locked']) {
        $lock_time = strtotime($result['lock_time']);
        if (time() - $lock_time < 1800) { // 30 minutes lockout
            return true;
        } else {
            // Auto-unlock
            $stmt = $conn->prepare("UPDATE users SET account_locked = 0, lock_time = NULL WHERE username = ? OR email = ?");
            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();
            $stmt->close();
            return false;
        }
    }
    return false;
}

function lockAccount($identifier) {
    global $conn;
    $stmt = $conn->prepare("UPDATE users SET account_locked = 1, lock_time = NOW() WHERE username = ? OR email = ?");
    $stmt->bind_param("ss", $identifier, $identifier);
    $stmt->execute();
    $stmt->close();
}

// ============================================
// CREATE LOGIN ATTEMPTS TABLE (if not exists)
// ============================================
$conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    success TINYINT(1) DEFAULT 0,
    attempt_time DATETIME NOT NULL,
    INDEX idx_username (username),
    INDEX idx_ip (ip_address),
    INDEX idx_time (attempt_time)
)");

// Add account_locked columns if they don't exist
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS account_locked TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS lock_time DATETIME DEFAULT NULL");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_device VARCHAR(100) DEFAULT NULL");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_browser VARCHAR(100) DEFAULT NULL");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_os VARCHAR(100) DEFAULT NULL");

// ============================================
// DEVICE INFO FUNCTION
// ============================================
function getDeviceInfo($user_agent) {
    $info = [
        'browser' => 'Unknown',
        'os' => 'Unknown',
        'device' => 'Desktop'
    ];
    
    // Detect browser
    if (strpos($user_agent, 'Chrome') !== false) {
        $info['browser'] = 'Chrome';
    } elseif (strpos($user_agent, 'Firefox') !== false) {
        $info['browser'] = 'Firefox';
    } elseif (strpos($user_agent, 'Safari') !== false && strpos($user_agent, 'Chrome') === false) {
        $info['browser'] = 'Safari';
    } elseif (strpos($user_agent, 'Edge') !== false) {
        $info['browser'] = 'Edge';
    } elseif (strpos($user_agent, 'Opera') !== false || strpos($user_agent, 'OPR') !== false) {
        $info['browser'] = 'Opera';
    } elseif (strpos($user_agent, 'MSIE') !== false || strpos($user_agent, 'Trident') !== false) {
        $info['browser'] = 'Internet Explorer';
    }
    
    // Detect OS
    if (strpos($user_agent, 'Windows') !== false) {
        $info['os'] = 'Windows';
    } elseif (strpos($user_agent, 'Mac') !== false) {
        $info['os'] = 'macOS';
    } elseif (strpos($user_agent, 'Linux') !== false) {
        $info['os'] = 'Linux';
    } elseif (strpos($user_agent, 'Android') !== false) {
        $info['os'] = 'Android';
    } elseif (strpos($user_agent, 'iPhone') !== false || strpos($user_agent, 'iPad') !== false) {
        $info['os'] = 'iOS';
    }
    
    // Detect device type
    if (strpos($user_agent, 'Mobile') !== false || strpos($user_agent, 'Android') !== false || strpos($user_agent, 'iPhone') !== false) {
        $info['device'] = 'Mobile';
    } elseif (strpos($user_agent, 'iPad') !== false) {
        $info['device'] = 'Tablet';
    }
    
    // Sanitize values
    $info['device'] = preg_replace('/[^a-zA-Z0-9\s\-]/', '', $info['device']);
    $info['browser'] = preg_replace('/[^a-zA-Z0-9\s\-]/', '', $info['browser']);
    $info['os'] = preg_replace('/[^a-zA-Z0-9\s\-]/', '', $info['os']);
    
    return $info;
}

// ============================================
// LOGIN HANDLER
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Protection
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        error_log("CSRF attack detected from IP: " . $_SERVER['REMOTE_ADDR']);
        $error = "Invalid request. Please try again.";
    }
    
    // Honeypot protection
    if (!empty($_POST['website'])) {
        error_log("Bot detected: " . $_SERVER['REMOTE_ADDR']);
        header("HTTP/1.0 403 Forbidden");
        exit();
    }
    
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password";
    } else {
        // Rate limiting check
        $attempts = getLoginAttempts($username);
        if ($attempts >= 5) {
            $error = "Too many login attempts. Please try again later.";
            logLoginAttempt($username, $ip_address, false);
        }
        
        // Check if account is locked
        if (isAccountLocked($username)) {
            $error = "Your account has been locked due to multiple failed login attempts. Please try again after 30 minutes.";
            logLoginAttempt($username, $ip_address, false);
        }
        
        if (empty($error)) {
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $device_info = getDeviceInfo($user_agent);
            $now = date('Y-m-d H:i:s');
        
            // Check users table
            $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
            $stmt->bind_param("ss", $username, $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($row = $result->fetch_assoc()) {
                // Check password
                $password_valid = false;
                if (isset($row['password_hash']) && password_verify($password, $row['password_hash'])) {
                    $password_valid = true;
                } elseif (isset($row['password']) && password_verify($password, $row['password'])) {
                    $password_valid = true;
                }
                
                if ($password_valid) {
                    // Reset failed attempts
                    $conn->query("DELETE FROM login_attempts WHERE username = '$username' OR username = '{$row['email']}'");
                    
                    // Session regeneration (prevent session fixation)
                    session_regenerate_id(true);
                    
                    // Update login tracking
                    $update = $conn->prepare("
                        UPDATE users SET 
                            last_login_at = ?,
                            last_login_ip = ?,
                            last_login_device = ?,
                            last_login_browser = ?,
                            last_login_os = ?,
                            login_count = login_count + 1
                        WHERE id = ?
                    ");
                    $update->bind_param("sssssi", $now, $ip_address, $device_info['device'], $device_info['browser'], $device_info['os'], $row['id']);
                    $update->execute();
                    $update->close();
                    
                    // Set session with auto-logout timer (5 minutes = 300 seconds)
                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['username'] = $row['username'];
                    $_SESSION['full_name'] = $row['full_name'] ?? $row['username'];
                    $_SESSION['role'] = $row['role'];
                    $_SESSION['email'] = $row['email'];
                    $_SESSION['phone'] = $row['phone'] ?? '';
                    $_SESSION['login_time'] = time();
                    $_SESSION['last_activity'] = time(); // For auto-logout
                    $_SESSION['ip_address'] = $ip_address;
                    $_SESSION['user_agent'] = $user_agent;
                    
                    // Regenerate CSRF token
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    
                    logLoginAttempt($username, $ip_address, true);
                    
                    if ($row['role'] === 'admin') {
                        header("Location: admin_dashboard.php");
                        exit();
                    } elseif ($row['role'] === 'landlord') {
                        header("Location: landlord_dashboard.php");
                        exit();
                    } else {
                        header("Location: student_dashboard.php");
                        exit();
                    }
                } else {
                    $error = "Invalid username or password";
                    logLoginAttempt($username, $ip_address, false);
                    
                    // Lock account after 5 failed attempts
                    if (getLoginAttempts($username) >= 5) {
                        lockAccount($username);
                        $error = "Your account has been locked due to multiple failed login attempts. Please try again after 30 minutes.";
                    }
                }
            } else {
                // Check landlord_accounts table
                $stmt2 = $conn->prepare("SELECT * FROM landlord_accounts WHERE email = ? OR username = ?");
                $stmt2->bind_param("ss", $username, $username);
                $stmt2->execute();
                $result2 = $stmt2->get_result();
                
                if ($row2 = $result2->fetch_assoc()) {
                    $password_valid = false;
                    if (isset($row2['password_hash']) && password_verify($password, $row2['password_hash'])) {
                        $password_valid = true;
                    } elseif (isset($row2['password']) && password_verify($password, $row2['password'])) {
                        $password_valid = true;
                    }
                    
                    if ($password_valid) {
                        // Reset failed attempts
                        $conn->query("DELETE FROM login_attempts WHERE username = '$username'");
                        
                        session_regenerate_id(true);
                        
                        $update = $conn->prepare("
                            UPDATE landlord_accounts SET 
                                last_login_at = ?,
                                last_login_ip = ?,
                                last_login_device = ?,
                                last_login_browser = ?,
                                last_login_os = ?,
                                login_count = login_count + 1
                            WHERE id = ?
                        ");
                        $update->bind_param("sssssi", $now, $ip_address, $device_info['device'], $device_info['browser'], $device_info['os'], $row2['id']);
                        $update->execute();
                        $update->close();
                        
                        $_SESSION['user_id'] = $row2['id'];
                        $_SESSION['username'] = $row2['username'] ?? $row2['email'];
                        $_SESSION['full_name'] = $row2['full_name'] ?? $row2['company_name'] ?? '';
                        $_SESSION['role'] = 'landlord';
                        $_SESSION['email'] = $row2['email'];
                        $_SESSION['phone'] = $row2['phone'] ?? '';
                        $_SESSION['hostel_id'] = $row2['hostel_id'] ?? null;
                        $_SESSION['login_time'] = time();
                        $_SESSION['last_activity'] = time(); // For auto-logout
                        $_SESSION['ip_address'] = $ip_address;
                        $_SESSION['user_agent'] = $user_agent;
                        
                        logLoginAttempt($username, $ip_address, true);
                        
                        header("Location: landlord_dashboard.php");
                        exit();
                    } else {
                        $error = "Invalid username or password";
                        logLoginAttempt($username, $ip_address, false);
                    }
                } else {
                    // Generic error message to prevent user enumeration
                    $error = "Invalid username or password";
                    logLoginAttempt($username, $ip_address, false);
                }
                $stmt2->close();
            }
            $stmt->close();
        }
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Login - Hostel Connect</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
            background-attachment: fixed;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            position: relative;
        }
        
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" opacity="0.05"><path fill="white" d="M10,10 L90,10 L90,90 L10,90 Z" stroke="white" stroke-width="0.5"/><circle cx="50" cy="50" r="20" fill="none" stroke="white" stroke-width="0.5"/></svg>');
            pointer-events: none;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 2rem;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.2);
            padding: 2.5rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            animation: fadeInUp 0.6s ease;
            width: 100%;
            max-width: 550px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .login-card {
                padding: 1.8rem;
            }
        }

        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.25);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .logo-wrapper {
            text-align: center;
            margin-bottom: 2rem;
        }

        .logo-icon {
            background: linear-gradient(145deg, #1e3a8a, #3b82f6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.2rem;
            width: 80px;
            height: 80px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(59,130,246,0.4); }
            70% { box-shadow: 0 0 0 20px rgba(59,130,246,0); }
            100% { box-shadow: 0 0 0 0 rgba(59,130,246,0); }
        }

        .logo-icon i {
            font-size: 2.5rem;
            color: white;
        }

        h2 {
            color: #1e293b;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }

        .subtitle {
            color: #64748b;
        }

        .form-label {
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.5rem;
        }

        .input-group-text {
            background: white;
            border-right: none;
            color: #3b82f6;
            transition: all 0.3s;
        }

        .form-control {
            border-left: none;
            border: 1px solid #e2e8f0;
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
        }

        .form-control:focus {
            border-color: #f97316;
            box-shadow: 0 0 0 0.2rem rgba(249, 115, 22, 0.25);
        }

        .form-control:focus + .input-group-text {
            border-color: #f97316;
            color: #f97316;
        }

        .btn-login {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border: none;
            font-weight: 700;
            border-radius: 50px;
            transition: all 0.3s ease;
            color: white;
            width: 100%;
            padding: 0.8rem;
            position: relative;
            overflow: hidden;
        }

        .btn-login::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }

        .btn-login:hover::before {
            width: 300px;
            height: 300px;
        }

        .btn-login:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(249, 115, 22, 0.4);
        }

        .link-orange {
            color: #f97316;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s;
        }

        .link-orange:hover {
            color: #1e3a8a;
            text-decoration: underline;
        }

        .link-blue {
            color: #3b82f6;
            text-decoration: none;
            font-weight: 600;
        }

        .link-blue:hover {
            color: #f97316;
            text-decoration: underline;
        }

        .divider {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 1.8rem 0;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #e2e8f0;
        }

        .divider span {
            padding: 0 1rem;
            color: #94a3b8;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .alert {
            border-radius: 1rem;
            font-size: 0.9rem;
            border: none;
            padding: 1rem;
        }

        .toggle-password {
            background: white;
            border: 1px solid #e2e8f0;
            border-left: none;
            color: #94a3b8;
            cursor: pointer;
            transition: all 0.3s;
        }

        .toggle-password:hover {
            color: #f97316;
            background: white;
        }

        .session-timeout-notice {
            font-size: 0.7rem;
            color: #94a3b8;
            margin-top: 1rem;
            text-align: center;
        }

        @media (max-width: 576px) {
            .login-card { padding: 1.5rem; }
            .logo-icon { width: 60px; height: 60px; }
            .logo-icon i { font-size: 1.8rem; }
            h2 { font-size: 1.4rem; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center align-items-center min-vh-100">
        <div class="col-12 col-md-8 col-lg-6 col-xl-5">
            <div class="login-card">
                <!-- Logo Section -->
                <div class="logo-wrapper">
                    <div class="logo-icon">
                        <i class="fas fa-home"></i>
                    </div>
                    <h2>Welcome Back</h2>
                    <p class="subtitle">Login to your Hostel Connect account</p>
                </div>

                <!-- Error / Success Messages -->
                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success d-flex align-items-center" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo htmlspecialchars($success); ?>
                    </div>
                <?php endif; ?>

                <!-- ============================================ -->
                <!-- SESSION TIMEOUT MESSAGE -->
                <!-- ============================================ -->
                <?php if ($timeout_message): ?>
                    <div class="alert alert-warning d-flex align-items-center" role="alert">
                        <i class="fas fa-clock me-2"></i>
                        Your session has expired due to inactivity. Please login again.
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" action="" id="loginForm">
                    <!-- CSRF Token -->
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <!-- Honeypot -->
                    <div style="display:none;">
                        <input type="text" name="website" value="">
                    </div>
                    
                    <!-- Username / Email Field -->
                    <div class="mb-4">
                        <label for="username" class="form-label">Username or Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                            <input type="text" class="form-control" id="username" name="username" 
                                   placeholder="Enter your username or email" 
                                   value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" 
                                   required autofocus>
                        </div>
                    </div>

                    <!-- Password Field with Toggle -->
                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" 
                                   placeholder="Enter your password" required>
                            <button class="btn btn-outline-secondary toggle-password" type="button" id="togglePasswordBtn">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Login Button -->
                    <button type="submit" class="btn btn-login" id="loginBtn">
                        <i class="fas fa-sign-in-alt me-2"></i> Login
                    </button>
                </form>

                <!-- Forgot Password Link -->
                <div class="text-center mt-4">
                    <a href="forgot_password.php" class="link-orange">
                        <i class="fas fa-key me-1"></i> Forgot Password?
                    </a>
                </div>

                <!-- Divider -->
                <div class="divider">
                    <span>or</span>
                </div>

                <!-- Register Link -->
                <div class="text-center mb-3">
                    <p class="mb-2">Don't have an account? 
                        <a href="register.php" class="link-blue fw-bold">Register as Student</a>
                    </p>
                </div>

                <!-- Back to Home Link -->
                <div class="text-center">
                    <a href="index.php" class="link-orange">
                        <i class="fas fa-arrow-left me-1"></i> Back to Home
                    </a>
                </div>

                <!-- Session Timeout Notice -->
                <div class="session-timeout-notice">
                    <i class="md-2">Version 2.0</i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Toggle password visibility
    const togglePasswordBtn = document.getElementById('togglePasswordBtn');
    const passwordInput = document.getElementById('password');

    if (togglePasswordBtn) {
        togglePasswordBtn.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            const icon = this.querySelector('i');
            if (type === 'text') {
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    }

    // Form submit loading state
    const loginForm = document.getElementById('loginForm');
    const loginBtn = document.getElementById('loginBtn');

    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            loginBtn.innerHTML = '<i class="fas fa-spinner fa-pulse me-2"></i> Logging in...';
            loginBtn.disabled = true;
        });
    }

    // Auto-hide error/success messages after 5 seconds
    setTimeout(function() {
        const alertDiv = document.querySelector('.alert');
        if (alertDiv) {
            alertDiv.style.transition = 'opacity 0.5s ease';
            alertDiv.style.opacity = '0';
            setTimeout(() => alertDiv.remove(), 500);
        }
    }, 5000);
</script>
</body>
</html>