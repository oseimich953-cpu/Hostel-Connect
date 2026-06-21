<?php
session_start();
require_once 'config.php';

// Import PHPMailer classes for email
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check login and role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

// Function to send email using .env configuration
function sendEmailFromEnv($to, $subject, $message) {
    $smtp_host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
    $smtp_port = getenv('SMTP_PORT') ?: 587;
    $smtp_username = getenv('SMTP_USERNAME') ?: '';
    $smtp_password = getenv('SMTP_PASSWORD') ?: '';
    $smtp_encryption = getenv('SMTP_ENCRYPTION') ?: 'tls';
    $from_email = getenv('SMTP_FROM_EMAIL') ?: $smtp_username;
    $from_name = getenv('SMTP_FROM_NAME') ?: 'Hostel Connect';
    
    if (!file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
        error_log("PHPMailer not found");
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

$user_id = $_SESSION['user_id'];

$user_query = "SELECT id, full_name, email, username, service_fee_paid, service_fee_payment_status, 
               service_fee_receipt, service_fee_receipt_uploaded_at 
               FROM users WHERE id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc();
$stmt->close();

$user_name = $user['full_name'] ?? ($user['username'] ?? ($user['email'] ?? 'Student'));

$payment_settings = getPaymentSettings();
$service_fee_amount = $payment_settings['service_fee_amount'];
$service_fee_enabled = $payment_settings['service_fee_enabled'];

$bank_settings = getAllPaymentSettings();
$bank_name = $bank_settings['bank_name'] ?? 'ACCESS BANK GHANA';
$bank_account_name = $bank_settings['bank_account_name'] ?? 'HOSTEL CONNECT SERVICES';
$bank_account_number = $bank_settings['bank_account_number'] ?? '0123456789';
$bank_branch = $bank_settings['bank_branch'] ?? '';
$mobile_money_number = $bank_settings['mobile_money_number'] ?? '024XXXXXXX';
$mobile_money_name = $bank_settings['mobile_money_name'] ?? 'Hostel Connect';
$mobile_money_provider = $bank_settings['mobile_money_provider'] ?? 'MTN MoMo';
$additional_payment_info = $bank_settings['additional_payment_info'] ?? '';
$admin_email = $bank_settings['admin_email'] ?? getenv('ADMIN_EMAIL') ?: 'admin@hostelconnect.com';
$admin_name = $bank_settings['admin_name'] ?? getenv('ADMIN_NAME') ?: 'Hostel Connect Admin';

$redirect_room_id = isset($_GET['redirect_room_id']) ? (int)$_GET['redirect_room_id'] : (isset($_POST['redirect_room_id']) ? (int)$_POST['redirect_room_id'] : 0);
$redirect_hostel_id = isset($_GET['redirect_hostel_id']) ? (int)$_GET['redirect_hostel_id'] : (isset($_POST['redirect_hostel_id']) ? (int)$_POST['redirect_hostel_id'] : 0);

$_SESSION['redirect_after_payment'] = [
    'room_id' => $redirect_room_id,
    'hostel_id' => $redirect_hostel_id
];

if (!$service_fee_enabled) {
    $service_code = strtoupper(substr(md5($user_id . time()), 0, 8));
    $conn->query("UPDATE users SET service_fee_paid = 1, service_fee_payment_status = 'approved', service_fee_paid_date = NOW(), service_fee_code = '$service_code' WHERE id = $user_id");
    $_SESSION['service_fee_paid'] = 1;
    if ($redirect_room_id && $redirect_hostel_id) {
        header("Location: book_room.php?room_id=$redirect_room_id&hostel_id=$redirect_hostel_id");
    } else {
        header("Location: student_dashboard.php");
    }
    exit();
}

if (($user['service_fee_paid'] ?? 0) == 1 && ($user['service_fee_payment_status'] ?? '') == 'approved') {
    if ($redirect_room_id && $redirect_hostel_id) {
        header("Location: book_room.php?room_id=$redirect_room_id&hostel_id=$redirect_hostel_id");
    } else {
        header("Location: student_dashboard.php");
    }
    exit();
}

$upload_error = '';
$upload_success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['payment_receipt'])) {
    if (($user['service_fee_payment_status'] ?? '') == 'approved') {
        $upload_error = "You have already paid the service fee.";
    } elseif (($user['service_fee_payment_status'] ?? '') == 'pending') {
        $upload_error = "Your previous payment is under review. Please wait for admin approval.";
    } else {
        $file = $_FILES['payment_receipt'];
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf'];
        $max_size = 5 * 1024 * 1024;
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $upload_error = "File upload failed. Error code: " . $file['error'];
        } elseif (!in_array($file['type'], $allowed_types)) {
            $upload_error = "Invalid file type. Only JPG, PNG, PDF allowed.";
        } elseif ($file['size'] > $max_size) {
            $upload_error = "File too large. Max 5MB.";
        } else {
            $upload_dir = __DIR__ . '/uploads/receipts/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'receipt_' . $user_id . '_' . time() . '.' . $ext;
            $destination = $upload_dir . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $relative_path = 'uploads/receipts/' . $filename;
                $update_stmt = $conn->prepare("UPDATE users SET service_fee_payment_status = 'pending', service_fee_receipt = ?, service_fee_receipt_uploaded_at = NOW() WHERE id = ?");
                $update_stmt->bind_param("si", $relative_path, $user_id);
                if ($update_stmt->execute()) {
                    $upload_success = "Receipt uploaded successfully! Your payment will be verified by admin within 24 hours.";
                    
                    $refresh_stmt = $conn->prepare($user_query);
                    $refresh_stmt->bind_param("i", $user_id);
                    $refresh_stmt->execute();
                    $user_result = $refresh_stmt->get_result();
                    $user = $user_result->fetch_assoc();
                    $refresh_stmt->close();
                    
                    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
                    $host = $_SERVER['HTTP_HOST'];
                    $base_url = $protocol . $host . dirname($_SERVER['PHP_SELF']);
                    $verify_link = $base_url . "/admin_verify_payments.php";
                    
                    $student_name_display = htmlspecialchars($user_name);
                    $student_email_display = htmlspecialchars($user['email'] ?? '');
                    
                    $admin_subject = "🔔 New Service Fee Payment Receipt - Action Required";
                    $admin_message = "
                    <!DOCTYPE html>
                    <html>
                    <head><style>body{font-family:Arial;}</style></head>
                    <body>
                        <h2>New Payment Verification Required</h2>
                        <p>Student: {$student_name_display}</p>
                        <p>Email: {$student_email_display}</p>
                        <p>Amount: ₵" . number_format($service_fee_amount, 2) . "</p>
                        <p><a href='{$verify_link}'>Verify Payment Now</a></p>
                    </body>
                    </html>";
                    
                    sendEmailFromEnv($admin_email, $admin_subject, $admin_message);
                    
                    if (!empty($user['email'])) {
                        $student_subject = "Payment Receipt Received - Hostel Connect";
                        $student_message = "
                        <html>
                        <body>
                            <h2>Payment Receipt Received</h2>
                            <p>Dear {$student_name_display},</p>
                            <p>Your receipt has been received and is pending verification. You will be notified within 24 hours.</p>
                        </body>
                        </html>";
                        sendEmailFromEnv($user['email'], $student_subject, $student_message);
                    }
                } else {
                    $upload_error = "Database error. Please try again.";
                    unlink($destination);
                }
                $update_stmt->close();
            } else {
                $upload_error = "Failed to save file. Check folder permissions.";
            }
        }
    }
}

$payment_status = $user['service_fee_payment_status'] ?? 'none';
$receipt_path = $user['service_fee_receipt'] ?? null;
$receipt_uploaded_at = $user['service_fee_receipt_uploaded_at'] ?? null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Service Fee - Hostel Connect</title>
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
            padding: 2rem 1rem;
        }

        /* Main Container */
        .main-container {
            max-width: 600px;
            margin: 0 auto;
        }

        /* Payment Card */
        .payment-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-color);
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
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .card-header-custom p {
            opacity: 0.9;
            font-size: 0.85rem;
            margin-bottom: 0;
        }

        /* Body */
        .card-body-custom {
            padding: 1.5rem;
        }

        /* Amount Box */
        .amount-box {
            background: linear-gradient(135deg, rgba(30,58,138,0.05), rgba(59,130,246,0.05));
            border-radius: 1rem;
            padding: 1.25rem;
            text-align: center;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .amount {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #10b981, #059669);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .amount small {
            font-size: 0.9rem;
            font-weight: normal;
            color: var(--text-secondary);
        }

        /* Payment Details */
        .payment-details {
            background: var(--bg-primary);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .payment-details h3 {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid var(--primary-orange);
            padding-left: 0.75rem;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 0.6rem 0;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.85rem;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-weight: 600;
            color: var(--text-secondary);
        }

        .detail-value {
            color: var(--text-primary);
            font-family: monospace;
            font-size: 0.85rem;
            font-weight: 500;
            word-break: break-all;
        }

        /* Info Box */
        .info-box {
            background: rgba(59,130,246,0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 1rem;
            font-size: 0.75rem;
            color: var(--info);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid var(--info);
        }

        .info-box i {
            font-size: 1rem;
        }

        /* Status Messages */
        .status-message {
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
        }

        .status-pending {
            background: rgba(245,158,11,0.1);
            color: #f59e0b;
            border-left: 3px solid #f59e0b;
        }

        .status-approved {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 3px solid #10b981;
        }

        .status-error {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 3px solid #ef4444;
        }

        .status-success {
            background: rgba(59,130,246,0.1);
            color: #3b82f6;
            border-left: 3px solid #3b82f6;
        }

        /* Upload Form */
        .upload-form {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px dashed var(--border-color);
        }

        .upload-form h4 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-control-file {
            width: 100%;
            padding: 0.6rem;
            border: 2px dashed var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            cursor: pointer;
            font-size: 0.85rem;
        }

        .form-control-file:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .btn-submit {
            width: 100%;
            padding: 0.75rem;
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            margin-top: 1rem;
        }

        .btn-submit:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,185,129,0.3);
        }

        .btn-submit:disabled {
            background: linear-gradient(135deg, #94a3b8, #cbd5e1);
            cursor: not-allowed;
            opacity: 0.7;
        }

        .btn-secondary {
            background: linear-gradient(135deg, #64748b, #475569);
        }

        .btn-secondary:hover:not(:disabled) {
            box-shadow: 0 5px 15px rgba(100,116,139,0.3);
        }

        /* Trust Badge */
        .trust-badge {
            display: flex;
            justify-content: center;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
            font-size: 0.7rem;
            color: var(--text-secondary);
        }

        .trust-badge i {
            margin-right: 0.25rem;
            color: var(--primary-orange);
        }

        /* Back Link */
        .back-link {
            display: block;
            text-align: center;
            margin-top: 1rem;
            color: var(--primary-orange);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .back-link:hover {
            color: var(--primary-blue);
        }

        /* Receipt Link */
        .receipt-link {
            color: var(--primary-orange);
            text-decoration: none;
            font-weight: 500;
        }

        .receipt-link:hover {
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 576px) {
            body {
                padding: 1rem;
            }
            .card-body-custom {
                padding: 1rem;
            }
            .detail-row {
                flex-direction: column;
                gap: 0.25rem;
            }
            .trust-badge {
                gap: 1rem;
            }
        }
    </style>
</head>
<body>

<div class="main-container">
    <div class="payment-card">
        <!-- Header -->
        <div class="card-header-custom">
            <div class="logo-icon">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <h2>Service Fee Required</h2>
            <p>One-time payment for lifetime access</p>
        </div>

        <!-- Body -->
        <div class="card-body-custom">
            <!-- Amount Box -->
            <div class="amount-box">
                <div class="amount">₵<?php echo number_format($service_fee_amount, 2); ?> <small>GHS</small></div>
            </div>

            <!-- Status Messages -->
            <?php if ($payment_status == 'pending'): ?>
                <div class="status-message status-pending">
                    <i class="fas fa-clock fa-lg"></i>
                    <span>Your payment is pending verification. You uploaded a receipt on <?php echo $receipt_uploaded_at ? date('d M Y, h:i A', strtotime($receipt_uploaded_at)) : 'recently'; ?>. Admin will review it soon.</span>
                </div>
                <?php if ($receipt_path): ?>
                    <div class="info-box">
                        <i class="fas fa-receipt"></i>
                        <span>Your receipt: <a href="<?php echo htmlspecialchars($receipt_path ?? ''); ?>" target="_blank" class="receipt-link">View uploaded file</a></span>
                    </div>
                <?php endif; ?>
            <?php elseif ($payment_status == 'approved'): ?>
                <div class="status-message status-approved">
                    <i class="fas fa-check-circle fa-lg"></i>
                    <span>Service fee paid! You have lifetime access.</span>
                </div>
                <script>
                    setTimeout(function() {
                        <?php if ($redirect_room_id && $redirect_hostel_id): ?>
                        window.location.href = "book_room.php?room_id=<?php echo $redirect_room_id; ?>&hostel_id=<?php echo $redirect_hostel_id; ?>";
                        <?php else: ?>
                        window.location.href = "student_dashboard.php";
                        <?php endif; ?>
                    }, 2000);
                </script>
            <?php elseif ($payment_status == 'rejected'): ?>
                <div class="status-message status-error">
                    <i class="fas fa-times-circle fa-lg"></i>
                    <span>Your previous receipt was rejected. Please upload a valid payment proof below.</span>
                </div>
            <?php endif; ?>

            <?php if ($upload_success): ?>
                <div class="status-message status-success">
                    <i class="fas fa-check-circle fa-lg"></i>
                    <span><?php echo htmlspecialchars($upload_success); ?></span>
                </div>
            <?php endif; ?>
            <?php if ($upload_error): ?>
                <div class="status-message status-error">
                    <i class="fas fa-exclamation-triangle fa-lg"></i>
                    <span><?php echo htmlspecialchars($upload_error); ?></span>
                </div>
            <?php endif; ?>

            <!-- Payment Instructions (only if not approved and not pending) -->
            <?php if ($payment_status != 'approved' && $payment_status != 'pending'): ?>
                <div class="payment-details">
                    <h3><i class="fas fa-university"></i> Make Payment via</h3>
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-building"></i> Bank Transfer:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($bank_name ?? 'ACCESS BANK GHANA'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Account Name:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($bank_account_name ?? 'HOSTEL CONNECT SERVICES'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Account Number:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($bank_account_number ?? '0123456789'); ?></span>
                    </div>
                    <?php if (!empty($bank_branch)): ?>
                    <div class="detail-row">
                        <span class="detail-label">Branch:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($bank_branch); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-mobile-alt"></i> Mobile Money:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($mobile_money_number ?? '024XXXXXXX'); ?> (<?php echo htmlspecialchars($mobile_money_name ?? 'Hostel Connect'); ?>)</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Provider:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($mobile_money_provider ?? 'MTN MoMo'); ?></span>
                    </div>
                    <?php if (!empty($additional_payment_info)): ?>
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <span><?php echo nl2br(htmlspecialchars($additional_payment_info)); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <span>After payment, upload your transaction receipt below. Your account will be activated once verified by admin.</span>
                    </div>
                </div>

                <!-- Upload Form -->
                <div class="upload-form">
                    <h4><i class="fas fa-upload"></i> Upload Payment Receipt</h4>
                    <form method="POST" enctype="multipart/form-data" action="">
                        <input type="hidden" name="redirect_room_id" value="<?php echo $redirect_room_id; ?>">
                        <input type="hidden" name="redirect_hostel_id" value="<?php echo $redirect_hostel_id; ?>">
                        <input type="file" name="payment_receipt" class="form-control-file" accept="image/*,application/pdf" required>
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-check-circle"></i> Submit for Verification
                        </button>
                    </form>
                    <p class="text-muted mt-2" style="font-size: 0.7rem; text-align: center;">
                        <i class="fas fa-info-circle"></i> Accepted formats: JPG, PNG, PDF (max 5MB)
                    </p>
                </div>
            <?php elseif ($payment_status == 'pending'): ?>
                <div class="upload-form">
                    <h4><i class="fas fa-hourglass-half"></i> Awaiting Admin Review</h4>
                    <p class="text-muted" style="font-size: 0.85rem;">You will be notified once your payment is confirmed. If you have questions, contact support.</p>
                    <button class="btn-submit btn-secondary" disabled>
                        <i class="fas fa-spinner fa-pulse"></i> Pending Verification
                    </button>
                </div>
            <?php endif; ?>

            <!-- Trust Badge -->
            <div class="trust-badge">
                <span><i class="fas fa-shield-alt"></i> 100% Secure</span>
                <span><i class="fas fa-headset"></i> 24/7 Support</span>
                <span><i class="fas fa-receipt"></i> Receipt Required</span>
            </div>

            <!-- Back Link -->
            <a href="student_dashboard.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>