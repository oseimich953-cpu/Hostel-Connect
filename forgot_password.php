<?php
session_start();
include 'config.php';
require_once 'env_loader.php'; // Load environment variables

// ========== PHPMailer Configuration ==========
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer
if (file_exists('vendor/autoload.php')) {
    require_once 'vendor/autoload.php';
} elseif (file_exists('includes/PHPMailer/src/Exception.php')) {
    require_once 'includes/PHPMailer/src/Exception.php';
    require_once 'includes/PHPMailer/src/PHPMailer.php';
    require_once 'includes/PHPMailer/src/SMTP.php';
} else {
    define('PHPMailerMissing', true);
}
// =============================================

$error = '';
$success = '';
$step = 1; // 1: request email, 2: verify code, 3: reset password, 4: success

// Helper function to send email using PHPMailer (credentials from .env)
function sendResetEmail($to, $code, $name = '') {
    if (defined('PHPMailerMissing') || !class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        error_log("PHPMailer not installed. Email not sent to: $to");
        return false;
    }
    
    $smtp_host = EnvLoader::get('SMTP_HOST', 'smtp.gmail.com');
    $smtp_port = EnvLoader::get('SMTP_PORT', 587);
    $smtp_username = EnvLoader::get('SMTP_USERNAME', '');
    $smtp_password = EnvLoader::get('SMTP_PASSWORD', '');
    $from_email = EnvLoader::get('SMTP_FROM_EMAIL', $smtp_username);
    $from_name = EnvLoader::get('SMTP_FROM_NAME', 'Hostel Connect');
    
    if (empty($smtp_username) || empty($smtp_password)) {
        error_log("SMTP credentials not configured in .env file. Email not sent to: $to");
        return false;
    }
    
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_username;
        $mail->Password   = $smtp_password;
        $mail->SMTPSecure = ($smtp_port == 465) ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $smtp_port;
        
        if (EnvLoader::get('APP_ENV', 'production') === 'development') {
            $mail->SMTPOptions = array(
                'ssl' => array(
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                )
            );
        }
        
        $mail->setFrom($from_email, $from_name);
        $mail->addAddress($to, $name);
        
        $mail->isHTML(true);
        $mail->Subject = 'Password Reset Request - Hostel Connect';
        $mail->Body = "
            <!DOCTYPE html>
            <html>
            <head>
                <style>
                    body { font-family: 'Poppins', Arial, sans-serif; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: linear-gradient(135deg, #1e3a8a, #3b82f6); color: white; padding: 30px; text-align: center; border-radius: 15px 15px 0 0; }
                    .content { background: #f8fafc; padding: 30px; border-radius: 0 0 15px 15px; }
                    .code { font-size: 32px; font-weight: bold; color: #f97316; background: white; padding: 10px 20px; display: inline-block; border-radius: 10px; letter-spacing: 5px; }
                    .button { background: linear-gradient(135deg, #1e3a8a, #3b82f6); color: white; padding: 12px 30px; text-decoration: none; border-radius: 8px; display: inline-block; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h2>Password Reset Request</h2>
                    </div>
                    <div class='content'>
                        <p>Hello " . htmlspecialchars($name) . ",</p>
                        <p>You requested to reset your password for your Hostel Connect account.</p>
                        <p>Your verification code is:</p>
                        <p style='text-align: center;'><span class='code'>$code</span></p>
                        <p>This code will expire in <strong>15 minutes</strong>.</p>
                        <p>If you did not request this, please ignore this email.</p>
                        <hr style='margin: 20px 0;'>
                        <p style='font-size: 12px; color: #999;'>Hostel Connect - Secure Student Accommodation Platform</p>
                    </div>
                </div>
            </body>
            </html>
        ";
        $mail->AltBody = "Password Reset Request\n\nHello $name,\n\nYou requested to reset your password.\nYour verification code is: $code\n\nThis code will expire in 15 minutes.\n\nIf you did not request this, please ignore this email.\n\nHostel Connect";
        
        $mail->send();
        error_log("Reset email sent successfully to: $to");
        return true;
    } catch (Exception $e) {
        error_log("Reset email could not be sent to $to. Error: {$mail->ErrorInfo}");
        return false;
    }
}

// Step 3: Reset password
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_password'])) {
    $email = $_POST['email'];
    $code = $_POST['code'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($new_password) || empty($confirm_password)) {
        $error = "Please enter new password";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match";
    } elseif (strlen($new_password) < 6) {
        $error = "Password must be at least 6 characters";
    } else {
        $stmt = $conn->prepare("SELECT id, role FROM users WHERE email = ? AND reset_token = ? AND reset_expires > NOW()");
        $stmt->bind_param("ss", $email, $code);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($user) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update = $conn->prepare("UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
            $update->bind_param("si", $hashed_password, $user['id']);
            if ($update->execute()) {
                $success = "Password reset successful! You can now login with your new password.";
                $step = 4;
            } else {
                $error = "Failed to reset password. Please try again.";
            }
            $update->close();
        } else {
            $stmt2 = $conn->prepare("SELECT id FROM landlord_accounts WHERE email = ? AND reset_token = ? AND reset_expires > NOW()");
            $stmt2->bind_param("ss", $email, $code);
            $stmt2->execute();
            $landlord = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            
            if ($landlord) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update = $conn->prepare("UPDATE landlord_accounts SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
                $update->bind_param("si", $hashed_password, $landlord['id']);
                if ($update->execute()) {
                    $success = "Password reset successful! You can now login with your new password.";
                    $step = 4;
                } else {
                    $error = "Failed to reset password. Please try again.";
                }
                $update->close();
            } else {
                $error = "Invalid or expired reset code. Please request a new one.";
            }
        }
    }
}

// Step 2: Verify code
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['verify_code'])) {
    $email = $_POST['email'];
    $code = $_POST['code'];
    
    if (empty($code)) {
        $error = "Please enter the verification code";
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND reset_token = ? AND reset_expires > NOW()");
        $stmt->bind_param("ss", $email, $code);
        $stmt->execute();
        $valid = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        
        if (!$valid) {
            $stmt2 = $conn->prepare("SELECT id FROM landlord_accounts WHERE email = ? AND reset_token = ? AND reset_expires > NOW()");
            $stmt2->bind_param("ss", $email, $code);
            $stmt2->execute();
            $valid = $stmt2->get_result()->num_rows > 0;
            $stmt2->close();
        }
        
        if ($valid) {
            $step = 3;
            $_SESSION['reset_email'] = $email;
            $_SESSION['reset_code'] = $code;
        } else {
            $error = "Invalid or expired verification code. Please request a new one.";
        }
    }
}

// Step 1: Request password reset
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_code'])) {
    $email = trim($_POST['email']);
    
    if (empty($email)) {
        $error = "Please enter your email address";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address";
    } else {
        $user = null;
        $table = null;
        
        $stmt = $conn->prepare("SELECT id, username, full_name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if (!$user) {
            $stmt2 = $conn->prepare("SELECT id, username, full_name FROM landlord_accounts WHERE email = ?");
            $stmt2->bind_param("s", $email);
            $stmt2->execute();
            $user = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            if ($user) $table = 'landlord_accounts';
        } else {
            $table = 'users';
        }
        
        if ($user) {
            $reset_code = sprintf("%06d", mt_rand(1, 999999));
            $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            
            if ($table == 'users') {
                $update = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
                $update->bind_param("ssi", $reset_code, $expires, $user['id']);
            } else {
                $update = $conn->prepare("UPDATE landlord_accounts SET reset_token = ?, reset_expires = ? WHERE id = ?");
                $update->bind_param("ssi", $reset_code, $expires, $user['id']);
            }
            
            if ($update->execute()) {
                $name = $user['full_name'] ?? $user['username'] ?? '';
                $email_sent = sendResetEmail($email, $reset_code, $name);
                
                if ($email_sent) {
                    $success = "A verification code has been sent to your email address. Please check your inbox (and spam folder).";
                } else {
                    $success = "A verification code would be sent to your email. (Development mode: Your code is: <strong style='font-size:24px;color:#f97316;'>$reset_code</strong>)<br>Please use this code to proceed.";
                }
                $_SESSION['reset_email'] = $email;
                $step = 2;
            } else {
                $error = "Failed to process request. Please try again.";
            }
            $update->close();
        } else {
            $error = "No account found with that email address";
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
    <title>Forgot Password - Hostel Connect</title>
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
        .forgot-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            width: 100%;
            max-width: 500px;
            animation: fadeInUp 0.6s ease;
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
        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1.5rem;
            text-align: center;
            color: white;
        }

        .logo-icon {
            width: 70px;
            height: 70px;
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

        .logo-icon i {
            font-size: 2rem;
            color: white;
        }

        .card-header-custom h2 {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .card-header-custom p {
            font-size: 0.8rem;
            opacity: 0.9;
            margin-bottom: 0;
        }

        /* Body */
        .card-body-custom {
            padding: 1.5rem;
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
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
            padding: 0.6rem 1rem 0.6rem 2.5rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 0.85rem;
        }

        .form-control:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
            outline: none;
        }

        /* Password Requirements */
        .password-requirements {
            font-size: 0.7rem;
            margin-top: 0.5rem;
        }

        .req {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            margin-bottom: 0.2rem;
            transition: all 0.3s;
        }

        .req.valid {
            color: var(--success);
        }

        .req.invalid {
            color: var(--danger);
        }

        /* Buttons */
        .btn-primary-custom {
            width: 100%;
            padding: 0.7rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.9rem;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(249,115,22,0.3);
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

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 3px solid #ef4444;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 3px solid #10b981;
        }

        /* Match Message */
        .match-message {
            font-size: 0.7rem;
            margin-top: 0.25rem;
        }

        /* Back Link */
        .back-link {
            text-align: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
        }

        .back-link a {
            color: var(--primary-orange);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.85rem;
            transition: all 0.3s;
        }

        .back-link a:hover {
            color: var(--primary-blue);
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 576px) {
            .card-body-custom {
                padding: 1rem;
            }
            .card-header-custom {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>

<div class="forgot-card">
    <div class="card-header-custom">
        <div class="logo-icon">
            <i class="fas fa-key"></i>
        </div>
        <?php if ($step == 1): ?>
            <h2>Forgot Password?</h2>
            <p>Enter your email to receive a verification code</p>
        <?php elseif ($step == 2): ?>
            <h2>Verify Code</h2>
            <p>Enter the 6-digit code sent to your email</p>
        <?php elseif ($step == 3): ?>
            <h2>Reset Password</h2>
            <p>Create a new password for your account</p>
        <?php elseif ($step == 4): ?>
            <h2>Password Reset!</h2>
            <p>Your password has been successfully changed</p>
        <?php endif; ?>
    </div>

    <div class="card-body-custom">
        <!-- Step 1: Request Email -->
        <?php if ($step == 1): ?>
            <?php if ($error): ?>
                <div class="alert-custom alert-danger-custom">
                    <i class="fas fa-exclamation-circle fa-lg"></i>
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert-custom alert-success-custom">
                    <i class="fas fa-check-circle fa-lg"></i>
                    <?php echo $success; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <div class="input-group-custom">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" name="email" placeholder="Enter your registered email" required autofocus>
                    </div>
                </div>
                <button type="submit" name="send_code" class="btn-primary-custom">
                    <i class="fas fa-paper-plane me-2"></i> Send Verification Code
                </button>
            </form>

        <!-- Step 2: Verify Code -->
        <?php elseif ($step == 2): ?>
            <?php if ($error): ?>
                <div class="alert-custom alert-danger-custom">
                    <i class="fas fa-exclamation-circle fa-lg"></i>
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert-custom alert-success-custom">
                    <i class="fas fa-check-circle fa-lg"></i>
                    <?php echo $success; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <input type="hidden" name="email" value="<?php echo htmlspecialchars($_SESSION['reset_email'] ?? ''); ?>">
                <div class="mb-3">
                    <label class="form-label">Verification Code</label>
                    <div class="input-group-custom">
                        <i class="fas fa-qrcode"></i>
                        <input type="text" class="form-control" name="code" placeholder="Enter 6-digit code" maxlength="6" pattern="[0-9]{6}" required autofocus>
                    </div>
                </div>
                <button type="submit" name="verify_code" class="btn-primary-custom">
                    <i class="fas fa-check-circle me-2"></i> Verify Code
                </button>
            </form>

        <!-- Step 3: Reset Password -->
        <?php elseif ($step == 3): ?>
            <?php if ($error): ?>
                <div class="alert-custom alert-danger-custom">
                    <i class="fas fa-exclamation-circle fa-lg"></i>
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="resetForm">
                <input type="hidden" name="email" value="<?php echo htmlspecialchars($_SESSION['reset_email'] ?? ''); ?>">
                <input type="hidden" name="code" value="<?php echo htmlspecialchars($_SESSION['reset_code'] ?? ''); ?>">
                <div class="mb-3">
                    <label class="form-label">New Password</label>
                    <div class="input-group-custom">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" name="new_password" id="new_password" placeholder="Enter new password" required onkeyup="checkPasswordStrength()">
                    </div>
                    <div class="password-requirements" id="passwordReqs">
                        <span class="req" id="reqLength"><i class="fas fa-times-circle"></i> At least 6 characters</span>
                        <span class="req" id="reqUpper"><i class="fas fa-times-circle"></i> Uppercase letter</span>
                        <span class="req" id="reqLower"><i class="fas fa-times-circle"></i> Lowercase letter</span>
                        <span class="req" id="reqNumber"><i class="fas fa-times-circle"></i> Number</span>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Confirm Password</label>
                    <div class="input-group-custom">
                        <i class="fas fa-check-circle"></i>
                        <input type="password" class="form-control" name="confirm_password" id="confirm_password" placeholder="Confirm new password" required onkeyup="checkPasswordMatch()">
                    </div>
                    <div id="matchMessage" class="match-message"></div>
                </div>
                <button type="submit" name="reset_password" class="btn-primary-custom">
                    <i class="fas fa-save me-2"></i> Reset Password
                </button>
            </form>

        <!-- Step 4: Success -->
        <?php elseif ($step == 4): ?>
            <?php if ($success): ?>
                <div class="alert-custom alert-success-custom">
                    <i class="fas fa-check-circle fa-lg"></i>
                    <?php echo $success; ?>
                </div>
            <?php endif; ?>
            <a href="login.php" class="btn-primary-custom d-block text-center text-decoration-none">
                <i class="fas fa-sign-in-alt me-2"></i> Login to Your Account
            </a>
        <?php endif; ?>

        <!-- Back to Login Link -->
        <div class="back-link">
            <a href="login.php"><i class="fas fa-arrow-left me-1"></i> Back to Login</a>
        </div>
    </div>
</div>

<script>
    function checkPasswordStrength() {
        const password = document.getElementById('new_password').value;
        
        const hasLength = password.length >= 6;
        const hasUpper = /[A-Z]/.test(password);
        const hasLower = /[a-z]/.test(password);
        const hasNumber = /[0-9]/.test(password);
        
        updateRequirement('reqLength', hasLength);
        updateRequirement('reqUpper', hasUpper);
        updateRequirement('reqLower', hasLower);
        updateRequirement('reqNumber', hasNumber);
        
        checkPasswordMatch();
    }
    
    function updateRequirement(id, isValid) {
        const element = document.getElementById(id);
        const text = element.innerHTML.split('</i>')[1];
        if (isValid) {
            element.innerHTML = '<i class="fas fa-check-circle"></i>' + text;
            element.classList.add('valid');
            element.classList.remove('invalid');
        } else {
            element.innerHTML = '<i class="fas fa-times-circle"></i>' + text;
            element.classList.add('invalid');
            element.classList.remove('valid');
        }
    }
    
    function checkPasswordMatch() {
        const password = document.getElementById('new_password').value;
        const confirm = document.getElementById('confirm_password').value;
        const matchMessage = document.getElementById('matchMessage');
        
        if (confirm.length > 0) {
            if (password === confirm) {
                matchMessage.innerHTML = '<i class="fas fa-check-circle" style="color: #10b981;"></i> Passwords match';
                matchMessage.style.color = '#10b981';
            } else {
                matchMessage.innerHTML = '<i class="fas fa-times-circle" style="color: #ef4444;"></i> Passwords do not match';
                matchMessage.style.color = '#ef4444';
            }
        } else {
            matchMessage.innerHTML = '';
        }
    }
    
    document.getElementById('resetForm')?.addEventListener('submit', function(e) {
        const password = document.getElementById('new_password').value;
        const confirm = document.getElementById('confirm_password').value;
        
        if (password.length < 6) {
            e.preventDefault();
            alert('Password must be at least 6 characters');
            return false;
        }
        
        if (password !== confirm) {
            e.preventDefault();
            alert('Passwords do not match!');
            return false;
        }
    });
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>