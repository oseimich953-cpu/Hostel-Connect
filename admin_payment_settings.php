<?php
session_start();
require_once 'config.php';

// Import PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Make sure updateSetting function exists
if (!function_exists('updateSetting')) {
    function updateSetting($key, $value) {
        global $conn;
        $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        if (!$stmt) return false;
        $stmt->bind_param("sss", $key, $value, $value);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }
}

// Make sure getAllPaymentSettings function exists
if (!function_exists('getAllPaymentSettings')) {
    function getAllPaymentSettings() {
        global $conn;
        $settings = [];
        $result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        }
        if (!isset($settings['bank_name'])) $settings['bank_name'] = 'ACCESS BANK GHANA';
        if (!isset($settings['bank_account_name'])) $settings['bank_account_name'] = 'HOSTEL CONNECT SERVICES';
        if (!isset($settings['bank_account_number'])) $settings['bank_account_number'] = '0123456789';
        if (!isset($settings['bank_branch'])) $settings['bank_branch'] = 'Accra Main Branch';
        if (!isset($settings['mobile_money_number'])) $settings['mobile_money_number'] = '024XXXXXXX';
        if (!isset($settings['mobile_money_name'])) $settings['mobile_money_name'] = 'Hostel Connect';
        if (!isset($settings['mobile_money_provider'])) $settings['mobile_money_provider'] = 'MTN MoMo';
        if (!isset($settings['additional_payment_info'])) $settings['additional_payment_info'] = '';
        if (!isset($settings['admin_email'])) $settings['admin_email'] = getenv('ADMIN_EMAIL') ?: 'oseimich953@gmail.com';
        if (!isset($settings['admin_name'])) $settings['admin_name'] = getenv('ADMIN_NAME') ?: 'Hostel Connect Admin';
        if (!isset($settings['service_fee_amount'])) $settings['service_fee_amount'] = '50';
        if (!isset($settings['service_fee_enabled'])) $settings['service_fee_enabled'] = '1';
        return $settings;
    }
}

$message = '';
$error = '';

// Handle payment details update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (isset($_POST['update_payment_details'])) {
        updateSetting('bank_name', $_POST['bank_name']);
        updateSetting('bank_account_name', $_POST['bank_account_name']);
        updateSetting('bank_account_number', $_POST['bank_account_number']);
        updateSetting('bank_branch', $_POST['bank_branch']);
        updateSetting('mobile_money_number', $_POST['mobile_money_number']);
        updateSetting('mobile_money_name', $_POST['mobile_money_name']);
        updateSetting('mobile_money_provider', $_POST['mobile_money_provider']);
        updateSetting('additional_payment_info', $_POST['additional_payment_info']);
        updateSetting('admin_email', $_POST['admin_email']);
        updateSetting('admin_name', $_POST['admin_name']);
        $message = "Payment details updated successfully!";
    } elseif (isset($_POST['update_service_fee'])) {
        updateSetting('service_fee_amount', $_POST['service_fee_amount']);
        updateSetting('service_fee_enabled', isset($_POST['service_fee_enabled']) ? 1 : 0);
        $message = "Service fee settings updated successfully!";
    } elseif (isset($_POST['send_test_email'])) {
        $test_email = trim($_POST['test_email_address']);
        
        if (empty($test_email) || !filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            $smtp_host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
            $smtp_port = getenv('SMTP_PORT') ?: 587;
            $smtp_username = getenv('SMTP_USERNAME') ?: '';
            $smtp_password = getenv('SMTP_PASSWORD') ?: '';
            $from_email = getenv('SMTP_FROM_EMAIL') ?: $smtp_username;
            $from_name = getenv('SMTP_FROM_NAME') ?: 'Hostel Connect';
            
            $subject = "Test Email from Hostel Connect";
            $message_body = "<h2>✅ Test Email</h2><p>This is a test email to verify that your SMTP configuration is working correctly.</p><p>Time sent: " . date('Y-m-d H:i:s') . "</p>";
            
            if (file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
                require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
                require_once __DIR__ . '/PHPMailer/src/SMTP.php';
                require_once __DIR__ . '/PHPMailer/src/Exception.php';
                
                $mail = new PHPMailer(true);
                
                try {
                    $mail->SMTPDebug = 0;
                    $mail->isSMTP();
                    $mail->Host       = $smtp_host;
                    $mail->SMTPAuth   = true;
                    $mail->Username   = $smtp_username;
                    $mail->Password   = $smtp_password;
                    
                    if ($smtp_port == 465) {
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                    } else {
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    }
                    $mail->Port       = $smtp_port;
                    $mail->Timeout    = 30;
                    
                    $mail->setFrom($from_email, $from_name);
                    $mail->addAddress($test_email);
                    
                    $mail->isHTML(true);
                    $mail->Subject = $subject;
                    $mail->Body    = $message_body;
                    $mail->AltBody = strip_tags($message_body);
                    
                    $mail->send();
                    $message = "✅ Test email sent successfully to " . htmlspecialchars($test_email);
                } catch (Exception $e) {
                    $error = "Failed to send test email. Error: " . $mail->ErrorInfo;
                }
            } else {
                $error = "PHPMailer not found. Please install PHPMailer in the PHPMailer/src/ folder.";
            }
        }
    }
}

// Get current payment settings
$bank_name = getSetting('bank_name', 'ACCESS BANK GHANA');
$bank_account_name = getSetting('bank_account_name', 'HOSTEL CONNECT SERVICES');
$bank_account_number = getSetting('bank_account_number', '0123456789');
$bank_branch = getSetting('bank_branch', 'Accra Main Branch');
$mobile_money_number = getSetting('mobile_money_number', '024XXXXXXX');
$mobile_money_name = getSetting('mobile_money_name', 'Ernest Asare');
$mobile_money_provider = getSetting('mobile_money_provider', 'MTN MoMo');
$additional_payment_info = getSetting('additional_payment_info', '');
$service_fee_amount = getSetting('service_fee_amount', '50');
$service_fee_enabled = getSetting('service_fee_enabled', '1');
$admin_email = getSetting('admin_email', getenv('ADMIN_EMAIL') ?: 'oseimich953@gmail.com');
$admin_name = getSetting('admin_name', getenv('ADMIN_NAME') ?: 'Hostel Connect Admin');

// Get statistics
$total_paid = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'approved' AND role = 'student'")->fetch_assoc()['count'] ?? 0;
$total_pending = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'pending' AND role = 'student'")->fetch_assoc()['count'] ?? 0;
$total_rejected = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'rejected' AND role = 'student'")->fetch_assoc()['count'] ?? 0;
$total_revenue = $total_paid * $service_fee_amount;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Payment Settings - Hostel Connect</title>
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

        .nav-link-custom.active {
            background: rgba(255,255,255,0.2);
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
            transition: all 0.3s;
        }

        .btn-secondary-custom:hover {
            transform: translateY(-2px);
        }

        /* Preview Box */
        .preview-box {
            background: var(--bg-primary);
            border-radius: 0.75rem;
            padding: 1rem;
            margin-top: 1rem;
            border: 1px solid var(--border-color);
        }

        .preview-box h3 {
            font-size: 0.9rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .preview-content {
            font-size: 0.8rem;
            color: var(--text-secondary);
            line-height: 1.6;
        }

        .preview-content i {
            width: 20px;
            color: var(--primary-orange);
        }

        /* Statistics Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
        }

        .stat-item {
            background: var(--bg-primary);
            padding: 1rem;
            border-radius: 0.75rem;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: 800;
        }

        .stat-label {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .text-success-custom { color: var(--success); }
        .text-warning-custom { color: var(--warning); }
        .text-danger-custom { color: var(--danger); }
        .text-primary-custom { color: var(--primary-blue-light); }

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

        /* SMTP Info */
        .smtp-info {
            font-size: 0.7rem;
            margin-top: 0.5rem;
            color: var(--text-secondary);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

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
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_control_panel.php">
                        <i class="fas fa-sliders-h me-1"></i> Control Panel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_payment_settings.php">
                        <i class="fas fa-credit-card me-1"></i> Payment Settings
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="#" onclick="confirmLogout(event)">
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
        <a href="admin_dashboard.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <!-- Page Title -->
        <div class="d-flex align-items-center gap-3 mb-4">
            <i class="fas fa-credit-card" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Payment Settings</h1>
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

        <!-- Bank Details Settings -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-university"></i> Bank Transfer Details</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Bank Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="bank_name" value="<?php echo htmlspecialchars($bank_name); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Account Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="bank_account_name" value="<?php echo htmlspecialchars($bank_account_name); ?>" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Account Number <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="bank_account_number" value="<?php echo htmlspecialchars($bank_account_number); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Branch</label>
                            <input type="text" class="form-control" name="bank_branch" value="<?php echo htmlspecialchars($bank_branch); ?>">
                        </div>
                    </div>

                    <hr class="my-4">

                    <h2 style="font-size: 1rem; font-weight: 700; margin-bottom: 1rem; color: var(--text-primary);">
                        <i class="fas fa-mobile-alt me-2" style="color: var(--primary-orange);"></i> Mobile Money Details
                    </h2>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Mobile Money Number <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" name="mobile_money_number" value="<?php echo htmlspecialchars($mobile_money_number); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Provider <span class="text-danger">*</span></label>
                            <select class="form-select" name="mobile_money_provider">
                                <option value="MTN MoMo" <?php echo $mobile_money_provider == 'MTN MoMo' ? 'selected' : ''; ?>>MTN MoMo</option>
                                <option value="Vodafone Cash" <?php echo $mobile_money_provider == 'Vodafone Cash' ? 'selected' : ''; ?>>Vodafone Cash</option>
                                <option value="AirtelTigo Money" <?php echo $mobile_money_provider == 'AirtelTigo Money' ? 'selected' : ''; ?>>AirtelTigo Money</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3 mt-3">
                        <label class="form-label">Account Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="mobile_money_name" value="<?php echo htmlspecialchars($mobile_money_name); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Additional Payment Instructions</label>
                        <textarea class="form-control" name="additional_payment_info" rows="3"><?php echo htmlspecialchars($additional_payment_info); ?></textarea>
                        <small class="text-muted">These instructions will be shown to students when making payment</small>
                    </div>

                    <hr class="my-4">

                    <h2 style="font-size: 1rem; font-weight: 700; margin-bottom: 1rem; color: var(--text-primary);">
                        <i class="fas fa-envelope me-2" style="color: var(--primary-orange);"></i> Admin Notification Settings
                    </h2>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Admin Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" name="admin_email" value="<?php echo htmlspecialchars($admin_email); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Admin Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="admin_name" value="<?php echo htmlspecialchars($admin_name); ?>" required>
                        </div>
                    </div>

                    <button type="submit" name="update_payment_details" class="btn-primary-custom mt-3">
                        <i class="fas fa-save me-2"></i> Save Payment Details
                    </button>
                </form>

                <!-- Preview Box -->
                <div class="preview-box mt-4">
                    <h3><i class="fas fa-eye"></i> Preview (How students will see)</h3>
                    <div class="preview-content">
                        <p><i class="fas fa-university"></i> <strong>Bank Transfer:</strong> <?php echo htmlspecialchars($bank_name); ?></p>
                        <p class="ms-4">Account: <?php echo htmlspecialchars($bank_account_name); ?> (<?php echo htmlspecialchars($bank_account_number); ?>)</p>
                        <p><i class="fas fa-mobile-alt"></i> <strong>Mobile Money:</strong> <?php echo htmlspecialchars($mobile_money_provider); ?></p>
                        <p class="ms-4">Number: <?php echo htmlspecialchars($mobile_money_number); ?> (<?php echo htmlspecialchars($mobile_money_name); ?>)</p>
                        <?php if (!empty($additional_payment_info)): ?>
                            <p><i class="fas fa-info-circle"></i> <?php echo nl2br(htmlspecialchars($additional_payment_info)); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Service Fee Settings -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-hand-holding-usd"></i> Service Fee Settings</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Service Fee Amount (₵) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="service_fee_amount" value="<?php echo htmlspecialchars($service_fee_amount); ?>" min="0" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <label class="toggle-switch d-inline-flex mt-2">
                                <input type="checkbox" name="service_fee_enabled" value="1" <?php echo $service_fee_enabled ? 'checked' : ''; ?>>
                                <span><i class="fas fa-check-circle"></i> Enable Service Fee Collection</span>
                            </label>
                        </div>
                    </div>
                    <button type="submit" name="update_service_fee" class="btn-primary-custom mt-3">
                        <i class="fas fa-save me-2"></i> Save Service Fee Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Test Email Configuration -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-paper-plane"></i> Test Email Configuration</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Send Test Email To</label>
                        <input type="email" class="form-control" name="test_email_address" value="<?php echo htmlspecialchars($admin_email); ?>" required>
                        <small class="text-muted">Enter an email address to test your SMTP configuration</small>
                    </div>
                    <button type="submit" name="send_test_email" class="btn-secondary-custom">
                        <i class="fas fa-envelope me-2"></i> Send Test Email
                    </button>
                </form>
                <div class="smtp-info mt-3">
                    <i class="fas fa-info-circle"></i> SMTP configured from .env file using: 
                    <strong><?php echo htmlspecialchars(getenv('SMTP_USERNAME') ?: 'Not set'); ?></strong>
                </div>
            </div>
        </div>

        <!-- Payment Statistics -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-chart-bar"></i> Payment Statistics</h2>
            </div>
            <div class="card-body-custom">
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-number text-success-custom"><?php echo $total_paid; ?></div>
                        <div class="stat-label">Paid</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number text-warning-custom"><?php echo $total_pending; ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number text-danger-custom"><?php echo $total_rejected; ?></div>
                        <div class="stat-label">Rejected</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number text-primary-custom">₵<?php echo number_format($total_revenue, 2); ?></div>
                        <div class="stat-label">Total Revenue</div>
                    </div>
                </div>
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

    function confirmLogout(event) {
        event.preventDefault();
        if (confirm('Are you sure you want to logout?')) {
            window.location.href = 'logout.php';
        }
        return false;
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
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>