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

// Function to send email using .env configuration
function sendStudentEmail($to, $subject, $message) {
    $smtp_host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
    $smtp_port = getenv('SMTP_PORT') ?: 587;
    $smtp_username = getenv('SMTP_USERNAME') ?: '';
    $smtp_password = getenv('SMTP_PASSWORD') ?: '';
    $smtp_encryption = getenv('SMTP_ENCRYPTION') ?: 'tls';
    $from_email = getenv('SMTP_FROM_EMAIL') ?: $smtp_username;
    $from_name = getenv('SMTP_FROM_NAME') ?: 'Hostel Connect';
    
    $is_localhost = ($_SERVER['SERVER_NAME'] == 'localhost' || 
                     $_SERVER['SERVER_ADDR'] == '127.0.0.1' ||
                     strpos($_SERVER['HTTP_HOST'], 'localhost') !== false);
    
    if ($is_localhost && empty($smtp_password)) {
        $log_dir = __DIR__ . '/uploads/';
        if (!is_dir($log_dir)) mkdir($log_dir, 0777, true);
        $log_file = $log_dir . 'email_log.txt';
        $log_entry = date('Y-m-d H:i:s') . "\n";
        $log_entry .= "TO: $to\n";
        $log_entry .= "SUBJECT: $subject\n";
        $log_entry .= "MESSAGE: " . strip_tags($message) . "\n";
        $log_entry .= "----------------------------------------\n\n";
        file_put_contents($log_file, $log_entry, FILE_APPEND);
        return true;
    }
    
    if (!file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
        error_log("PHPMailer not found at: " . __DIR__ . '/PHPMailer/src/PHPMailer.php');
        return false;
    }
    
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
        $mail->addAddress($to);
        
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;
        $mail->AltBody = strip_tags($message);
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email sending failed: " . $mail->ErrorInfo);
        return false;
    }
}

// Handle approve/reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['approve'])) {
        $user_id = intval($_POST['user_id']);
        $service_code = strtoupper(substr(md5($user_id . time()), 0, 8));
        
        $stmt = $conn->prepare("UPDATE users SET service_fee_paid = 1, service_fee_payment_status = 'approved', service_fee_paid_date = NOW(), service_fee_code = ? WHERE id = ?");
        $stmt->bind_param("si", $service_code, $user_id);
        $stmt->execute();
        $stmt->close();
        
        $user_result = $conn->query("SELECT email, full_name, username FROM users WHERE id = $user_id");
        $user_data = $user_result->fetch_assoc();
        $student_name = htmlspecialchars($user_data['full_name'] ?? ($user_data['username'] ?? 'Student'));
        $student_email = $user_data['email'];
        
        $service_fee_amount = getSetting('service_fee_amount', 50);
        $app_url = getenv('APP_URL') ?: 'http://localhost/HostelConnect';
        
        $email_sent = false;
        if ($student_email) {
            $subject = "✅ Service Fee Payment Approved - Hostel Connect";
            
            $email_message = "
            <!DOCTYPE html>
            <html>
            <head>
                <style>
                    body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; padding: 30px 20px; text-align: center; border-radius: 15px 15px 0 0; }
                    .content { background: #f8f9fa; padding: 30px; border-radius: 0 0 15px 15px; }
                    .info-box { background: white; padding: 20px; border-radius: 12px; margin: 20px 0; border-left: 4px solid #10b981; }
                    .button { display: inline-block; padding: 12px 30px; background: linear-gradient(135deg, #1e3a8a, #3b82f6); color: white; text-decoration: none; border-radius: 8px; margin: 20px 0; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h2>✅ Payment Approved!</h2>
                    </div>
                    <div class='content'>
                        <p>Dear <strong>{$student_name}</strong>,</p>
                        <p>Your service fee payment has been <strong style='color: #10b981;'>APPROVED</strong>.</p>
                        <div class='info-box'>
                            <p><strong>💰 Amount:</strong> ₵" . number_format($service_fee_amount, 2) . "</p>
                            <p><strong>📅 Date:</strong> " . date('F j, Y, g:i A') . "</p>
                            <p><strong>🔑 Reference:</strong> {$service_code}</p>
                        </div>
                        <p>You now have <strong>lifetime access</strong> to book hostels!</p>
                        <div style='text-align: center;'>
                            <a href='{$app_url}/student_dashboard.php' class='button'>Go to Dashboard</a>
                        </div>
                    </div>
                </div>
            </body>
            </html>
            ";
            
            $email_sent = sendStudentEmail($student_email, $subject, $email_message);
        }
        
        if ($email_sent) {
            $_SESSION['admin_msg'] = "Payment approved for user ID $user_id. Approval email sent to student.";
        } else {
            $_SESSION['admin_msg'] = "Payment approved for user ID $user_id. (Email notification failed - check SMTP settings)";
        }
        
    } elseif (isset($_POST['reject'])) {
        $user_id = intval($_POST['user_id']);
        $reason = $_POST['reject_reason'] ?? "Receipt invalid or unclear";
        
        $stmt = $conn->prepare("UPDATE users SET service_fee_payment_status = 'rejected', service_fee_admin_notes = ? WHERE id = ?");
        $stmt->bind_param("si", $reason, $user_id);
        $stmt->execute();
        $stmt->close();
        
        $user_result = $conn->query("SELECT email, full_name, username FROM users WHERE id = $user_id");
        $user_data = $user_result->fetch_assoc();
        $student_name = htmlspecialchars($user_data['full_name'] ?? ($user_data['username'] ?? 'Student'));
        $student_email = $user_data['email'];
        
        $service_fee_amount = getSetting('service_fee_amount', 50);
        $app_url = getenv('APP_URL') ?: 'http://localhost/HostelConnect';
        
        $email_sent = false;
        if ($student_email) {
            $subject = "❌ Service Fee Payment Needs Attention - Hostel Connect";
            
            $email_message = "
            <!DOCTYPE html>
            <html>
            <head>
                <style>
                    body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: #ef4444; color: white; padding: 30px 20px; text-align: center; border-radius: 15px 15px 0 0; }
                    .content { background: #f8f9fa; padding: 30px; border-radius: 0 0 15px 15px; }
                    .reason-box { background: #fef3c7; padding: 15px; border-radius: 10px; margin: 15px 0; border-left: 4px solid #f59e0b; }
                    .button { display: inline-block; padding: 12px 30px; background: #ef4444; color: white; text-decoration: none; border-radius: 8px; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h2>❌ Payment Rejected</h2>
                    </div>
                    <div class='content'>
                        <p>Dear {$student_name},</p>
                        <p>Your service fee payment receipt has been <strong>REJECTED</strong>.</p>
                        <div class='reason-box'>
                            <strong>Reason:</strong> " . htmlspecialchars($reason) . "
                        </div>
                        <p>Please upload a valid payment receipt.</p>
                        <div style='text-align: center;'>
                            <a href='{$app_url}/pay_service_fee.php' class='button'>Upload New Receipt</a>
                        </div>
                    </div>
                </div>
            </body>
            </html>
            ";
            
            $email_sent = sendStudentEmail($student_email, $subject, $email_message);
        }
        
        if ($email_sent) {
            $_SESSION['admin_msg'] = "Payment rejected for user ID $user_id. Rejection email sent to student.";
        } else {
            $_SESSION['admin_msg'] = "Payment rejected for user ID $user_id. (Email notification failed - check SMTP settings)";
        }
    }
    header("Location: admin_verify_payments.php");
    exit();
}

$pending = $conn->query("SELECT id, full_name, email, service_fee_receipt, service_fee_receipt_uploaded_at, service_fee_payment_status 
                         FROM users 
                         WHERE service_fee_payment_status IN ('pending', 'rejected') 
                         ORDER BY service_fee_receipt_uploaded_at DESC");

$total_pending = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'pending'")->fetch_assoc()['count'];
$total_rejected = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'rejected'")->fetch_assoc()['count'];
$total_approved = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_payment_status = 'approved'")->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Verify Service Fee Payments - Hostel Connect</title>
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

        /* Stats Bar */
        .stats-bar {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .stat-card {
            flex: 1;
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

        .stat-card .count {
            font-size: 1.8rem;
            font-weight: 800;
        }

        .stat-card .label {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .stat-card.pending .count { color: var(--warning); }
        .stat-card.rejected .count { color: var(--danger); }
        .stat-card.approved .count { color: var(--success); }

        /* Main Card */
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
            padding: 0;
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
            padding: 0.75rem 1rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .table-custom th {
            background: var(--bg-primary);
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
        }

        .table-custom td {
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        /* Status Badges */
        .badge-custom {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .badge-pending {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
        }

        .badge-rejected {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        /* Buttons */
        .btn-approve {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 0.4rem 0.8rem;
            border-radius: 0.5rem;
            font-size: 0.75rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-approve:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(16,185,129,0.3);
        }

        .btn-reject {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 0.4rem 0.8rem;
            border-radius: 0.5rem;
            font-size: 0.75rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            margin-left: 0.5rem;
        }

        .btn-reject:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(239,68,68,0.3);
        }

        .btn-view {
            background: linear-gradient(135deg, #3b82f6, #1e3a8a);
            color: white;
            text-decoration: none;
            padding: 0.25rem 0.6rem;
            border-radius: 0.5rem;
            font-size: 0.7rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: all 0.3s;
        }

        .btn-view:hover {
            transform: translateY(-2px);
            color: white;
        }

        /* Alert Message */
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
            max-width: 500px;
            width: 90%;
            border: 1px solid var(--border-color);
        }

        .modal-content-custom h3 {
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
            color: var(--text-primary);
        }

        .modal-content-custom textarea {
            width: 100%;
            padding: 0.6rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            margin: 1rem 0;
            resize: vertical;
        }

        .modal-content-custom textarea:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .modal-buttons {
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-bar { flex-direction: column; }
            .table-custom th, .table-custom td { padding: 0.5rem; font-size: 0.75rem; }
            .btn-approve, .btn-reject { padding: 0.25rem 0.5rem; font-size: 0.7rem; }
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
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_verify_payments.php">
                        <i class="fas fa-receipt me-1"></i> Verify Receipts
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
            <i class="fas fa-receipt" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Verify Service Fee Payments</h1>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-bar">
            <div class="stat-card pending">
                <div class="count"><?php echo $total_pending; ?></div>
                <div class="label"><i class="fas fa-clock"></i> Pending Verification</div>
            </div>
            <div class="stat-card rejected">
                <div class="count"><?php echo $total_rejected; ?></div>
                <div class="label"><i class="fas fa-times-circle"></i> Rejected</div>
            </div>
            <div class="stat-card approved">
                <div class="count"><?php echo $total_approved; ?></div>
                <div class="label"><i class="fas fa-check-circle"></i> Approved</div>
            </div>
        </div>

        <!-- Success/Error Message -->
        <?php if (isset($_SESSION['admin_msg'])): ?>
            <div class="alert-custom alert-success-custom" id="adminMsg">
                <i class="fas fa-check-circle fa-lg"></i>
                <?php echo htmlspecialchars($_SESSION['admin_msg']); unset($_SESSION['admin_msg']); ?>
            </div>
        <?php endif; ?>

        <!-- Payments Table -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-receipt"></i> Payment Receipts</h2>
            </div>
            <div class="card-body-custom">
                <?php if ($pending && $pending->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Student Name</th>
                                    <th>Email</th>
                                    <th>Receipt</th>
                                    <th>Uploaded At</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($row = $pending->fetch_assoc()): ?>
                                <tr>
                                    <td data-label="Student Name">
                                        <strong><?php echo htmlspecialchars($row['full_name'] ?? 'Unknown'); ?></strong>
                                    </td>
                                    <td data-label="Email"><?php echo htmlspecialchars($row['email'] ?? ''); ?></td>
                                    <td data-label="Receipt">
                                        <?php if($row['service_fee_receipt']): ?>
                                            <a href="<?php echo htmlspecialchars($row['service_fee_receipt']); ?>" target="_blank" class="btn-view">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">No file</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Uploaded At">
                                        <?php echo $row['service_fee_receipt_uploaded_at'] ? date('d M Y, h:i A', strtotime($row['service_fee_receipt_uploaded_at'])) : 'N/A'; ?>
                                    </td>
                                    <td data-label="Status">
                                        <span class="badge-custom badge-<?php echo $row['service_fee_payment_status']; ?>">
                                            <?php echo ucfirst($row['service_fee_payment_status']); ?>
                                        </span>
                                    </td>
                                    <td data-label="Action">
                                        <?php if ($row['service_fee_payment_status'] == 'pending'): ?>
                                            <form method="POST" style="display:inline-block;" onsubmit="return confirm('Approve this payment? The student will receive an email notification.')">
                                                <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
                                                <button type="submit" name="approve" class="btn-approve">
                                                    <i class="fas fa-check"></i> Approve
                                                </button>
                                            </form>
                                            <button onclick="showRejectModal(<?php echo $row['id']; ?>)" class="btn-reject">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        <?php else: ?>
                                            <span style="color: var(--danger);">
                                                <i class="fas fa-exclamation-circle"></i> Rejected
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-check-circle"></i>
                        <h3>All caught up!</h3>
                        <p class="mt-2">No pending payments to review.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal" class="modal-custom">
    <div class="modal-content-custom">
        <h3><i class="fas fa-exclamation-triangle" style="color: var(--danger);"></i> Reject Payment</h3>
        <p>Reason for rejection <span class="text-danger">*</span> (student will see this):</p>
        <form method="POST">
            <input type="hidden" name="user_id" id="reject_user_id">
            <textarea name="reject_reason" rows="4" placeholder="E.g., Receipt unclear, amount mismatch, invalid transaction reference..." required></textarea>
            <div class="modal-buttons">
                <button type="submit" name="reject" class="btn-reject">
                    <i class="fas fa-times"></i> Confirm Reject
                </button>
                <button type="button" onclick="closeModal()" style="background: var(--border-color); color: var(--text-secondary); border: none; padding: 0.4rem 0.8rem; border-radius: 0.5rem; cursor: pointer;">
                    Cancel
                </button>
            </div>
        </form>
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

    // Modal Functions
    function showRejectModal(userId) {
        document.getElementById('reject_user_id').value = userId;
        document.getElementById('rejectModal').classList.add('active');
    }
    
    function closeModal() {
        document.getElementById('rejectModal').classList.remove('active');
    }
    
    window.onclick = function(event) {
        const modal = document.getElementById('rejectModal');
        if (event.target == modal) closeModal();
    }
    
    // Auto-hide message after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const adminMsg = document.getElementById('adminMsg');
        if (adminMsg) {
            setTimeout(function() {
                adminMsg.style.transition = 'opacity 0.5s ease';
                adminMsg.style.opacity = '0';
                setTimeout(function() {
                    adminMsg.style.display = 'none';
                }, 500);
            }, 5000);
        }
    });
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>