<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}
include 'config.php';
require_once 'room_availability_check.php';

// ========== Load Environment Variables ==========
function loadEnv($path = '.env') {
    if (!file_exists($path)) return false;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) == 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            if (!array_key_exists($name, $_ENV)) {
                $_ENV[$name] = $value;
                putenv("$name=$value");
            }
        }
    }
    return true;
}
loadEnv(__DIR__ . '/.env');

// ========== PHPMailer Autoload ==========
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$phpmailer_loaded = false;
if (file_exists('vendor/autoload.php')) {
    require_once 'vendor/autoload.php';
    $phpmailer_loaded = true;
} elseif (file_exists('includes/PHPMailer/src/Exception.php')) {
    require_once 'includes/PHPMailer/src/Exception.php';
    require_once 'includes/PHPMailer/src/PHPMailer.php';
    require_once 'includes/PHPMailer/src/SMTP.php';
    $phpmailer_loaded = true;
}
if (!$phpmailer_loaded) {
    define('PHPMailerMissing', true);
    error_log("PHPMailer not loaded in upload_receipt.php");
}

function sendEmailNotification($to, $subject, $body) {
    if (defined('PHPMailerMissing') || !class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        error_log("PHPMailer not loaded");
        return false;
    }
    
    $smtp_host = $_ENV['SMTP_HOST'] ?? getenv('SMTP_HOST');
    $smtp_port = (int)($_ENV['SMTP_PORT'] ?? getenv('SMTP_PORT'));
    $smtp_user = $_ENV['SMTP_USERNAME'] ?? getenv('SMTP_USERNAME');
    $smtp_pass = $_ENV['SMTP_PASSWORD'] ?? getenv('SMTP_PASSWORD');
    $smtp_enc  = $_ENV['SMTP_ENCRYPTION'] ?? getenv('SMTP_ENCRYPTION');
    $from_email = $_ENV['SMTP_FROM_EMAIL'] ?? getenv('SMTP_FROM_EMAIL');
    $from_name  = $_ENV['SMTP_FROM_NAME'] ?? getenv('SMTP_FROM_NAME');
    
    if (empty($smtp_host) || empty($smtp_user) || empty($smtp_pass)) {
        error_log("SMTP credentials missing");
        return false;
    }
    
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = $smtp_pass;
        $mail->Port       = $smtp_port;
        
        if ($smtp_enc === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($smtp_enc === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }
        
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ];
        
        $mail->setFrom($from_email, $from_name);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);
        
        $mail->send();
        error_log("Email sent successfully to: $to");
        return true;
    } catch (Exception $e) {
        error_log("Email could not be sent. Error: {$mail->ErrorInfo}");
        return false;
    }
}

// ---------- Ensure transaction_reference column is VARCHAR ----------
$conn->query("ALTER TABLE receipt_uploads MODIFY COLUMN transaction_reference VARCHAR(100) DEFAULT NULL");
$conn->query("ALTER TABLE receipt_uploads MODIFY COLUMN bank_name VARCHAR(100) DEFAULT NULL");

$user_id = $_SESSION['user_id'];
$occupant_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$success = '';

// Create table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS receipt_uploads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    occupant_id INT NOT NULL,
    user_id INT NOT NULL,
    receipt_image VARCHAR(500) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(50),
    transaction_reference VARCHAR(100),
    bank_name VARCHAR(100),
    payment_date DATE,
    notes TEXT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    admin_notes TEXT,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    INDEX idx_occupant (occupant_id),
    INDEX idx_user (user_id),
    INDEX idx_status (status)
)");

$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS receipt_uploaded TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS receipt_status VARCHAR(50) DEFAULT NULL");

// Get user phone number for reference
$user_stmt = $conn->prepare("SELECT phone FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_data = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();
$user_phone = $user_data['phone'] ?? '';

// Get occupant details - Include mobile money columns
$stmt = $conn->prepare("
    SELECT 
        o.*, 
        h.name as hostel_name, 
        h.location, 
        h.bank_name, 
        h.bank_account, 
        h.account_name, 
        h.contact_person, 
        h.contact_phone,
        h.mobile_money_number,
        h.mobile_money_provider,
        h.mobile_money_name,
        r.room_number, 
        r.capacity as room_capacity,
        u.full_name as student_name,
        u.phone as student_phone,
        COALESCE((SELECT SUM(amount) FROM room_payments WHERE occupant_id = o.id AND status = 'approved'), 0) as total_paid
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ? AND o.user_id = ? AND (o.receipt_uploaded = 0 OR o.receipt_uploaded IS NULL)
");
$stmt->bind_param("ii", $occupant_id, $user_id);
$stmt->execute();
$occupant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$occupant) {
    $_SESSION['error'] = "No pending booking found or receipt already uploaded.";
    header("Location: my_rentals.php");
    exit();
}

$amount_to_pay = floatval($occupant['room_fee_balance']);
$total_amount = floatval($occupant['room_fee_amount']);
$total_paid = floatval($occupant['total_paid']);

if ($amount_to_pay <= 0) {
    $_SESSION['error'] = "No outstanding balance for this booking.";
    header("Location: my_rentals.php");
    exit();
}

// ================================================
// CRITICAL: CHECK IF ROOM STILL HAS CAPACITY
// ================================================
$availability = new RoomAvailability($conn);
$room_check = $availability->checkAvailabilityForApproval($occupant['room_id'], $occupant_id, 1);

if (!$room_check['available']) {
    // Room is full - prevent receipt upload
    $error = "❌ This room is now FULLY BOOKED. Unfortunately, you cannot upload a receipt for this booking.";
    $error .= "<br><br>Room Capacity: " . $room_check['total_capacity'] . " students";
    $error .= "<br>Current Occupants: " . $room_check['current_occupants'];
    $error .= "<br>Pending Bookings: " . ($room_check['pending_occupants'] + $room_check['pending_confirmations']);
    $error .= "<br><br>Please contact the landlord for assistance.";
    
    // Mark the booking as cancelled since room is full
    $conn->query("UPDATE occupants SET status = 'cancelled' WHERE id = $occupant_id");
    
    // Display error and prevent form submission
    $room_full = true;
} else {
    $room_full = false;
}

// ================================================
// CHECK FOR EXISTING PAYMENTS FOR THIS BOOKING
// ================================================
$existing_payment_stmt = $conn->prepare("
    SELECT COUNT(*) as count, SUM(amount) as total 
    FROM receipt_uploads 
    WHERE occupant_id = ? AND status IN ('pending', 'approved')
");
$existing_payment_stmt->bind_param("i", $occupant_id);
$existing_payment_stmt->execute();
$existing_payment = $existing_payment_stmt->get_result()->fetch_assoc();
$existing_payment_stmt->close();

if ($existing_payment['count'] > 0) {
    $error = "⚠️ You have already submitted a receipt for this booking.";
    $error .= "<br>Amount: ₵" . number_format($existing_payment['total'], 2);
    $error .= "<br>Status: " . ($existing_payment['total'] >= $amount_to_pay ? 'Complete' : 'Partial');
    $error .= "<br><br>Please wait for verification or contact the landlord.";
}

// ========== Get Landlord Email ==========
$landlord_email = null;
$landlord_name = 'Landlord';

$landlord_stmt = $conn->prepare("
    SELECT u.email, u.full_name 
    FROM hostels h
    JOIN users u ON h.landlord_id = u.id
    WHERE h.id = ?
");
$landlord_stmt->bind_param("i", $occupant['hostel_id']);
$landlord_stmt->execute();
$res = $landlord_stmt->get_result();
if ($res->num_rows > 0) {
    $row = $res->fetch_assoc();
    $landlord_email = $row['email'];
    $landlord_name = $row['full_name'];
}
$landlord_stmt->close();

if (empty($landlord_email)) {
    $landlord_stmt = $conn->prepare("
        SELECT u.email, la.full_name 
        FROM landlord_accounts la
        JOIN users u ON la.id = u.id
        WHERE la.hostel_id = ?
    ");
    $landlord_stmt->bind_param("i", $occupant['hostel_id']);
    $landlord_stmt->execute();
    $res = $landlord_stmt->get_result();
    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $landlord_email = $row['email'];
        $landlord_name = $row['full_name'];
    }
    $landlord_stmt->close();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_receipt_submit']) && !$room_full && empty($error)) {
    // DOUBLE-CHECK: Verify room still has capacity before processing upload
    $final_room_check = $availability->checkAvailabilityForApproval($occupant['room_id'], $occupant_id, 1);
    
    if (!$final_room_check['available']) {
        $error = "❌ This room became FULL while you were uploading. Please contact the landlord.";
        $room_full = true;
    } else {
        $amount = (float)$_POST['amount_hidden'];
        $payment_method = $_POST['payment_method'] ?? '';
        $transaction_reference = trim($_POST['transaction_reference'] ?? '');
        $bank_name = trim($_POST['bank_name'] ?? '');
        $payment_date = $_POST['payment_date'] ?? '';
        $notes = trim($_POST['notes'] ?? '');
        
        $errors = [];
        
        if ($amount <= 0) $errors[] = "Invalid amount.";
        if (abs($amount - $amount_to_pay) > 0.01) $errors[] = "Amount must be ₵" . number_format($amount_to_pay, 2);
        if (empty($transaction_reference)) $errors[] = "Transaction reference is required.";
        if (empty($payment_method)) $errors[] = "Please select a payment method.";
        if (empty($payment_date)) $errors[] = "Please select payment date.";
        
        $receipt_image = null;
        
        if (isset($_FILES['receipt_image']) && $_FILES['receipt_image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/receipts/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $ext = strtolower(pathinfo($_FILES['receipt_image']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
            
            if (in_array($ext, $allowed)) {
                if ($_FILES['receipt_image']['size'] <= 5 * 1024 * 1024) {
                    $filename = 'receipt_' . $user_id . '_' . $occupant_id . '_' . time() . '.' . $ext;
                    $filepath = $upload_dir . $filename;
                    if (move_uploaded_file($_FILES['receipt_image']['tmp_name'], $filepath)) {
                        $receipt_image = $filepath;
                    } else {
                        $errors[] = "Failed to save file. Check directory permissions.";
                    }
                } else {
                    $errors[] = "File size exceeds 5MB limit.";
                }
            } else {
                $errors[] = "Invalid file type. Allowed: " . implode(', ', $allowed);
            }
        } else {
            $errors[] = "Please select a receipt image.";
        }
        
        if (empty($errors) && $receipt_image) {
            // FINAL CHECK: Double-check no duplicate payment
            $dup_check = $conn->query("SELECT id FROM receipt_uploads WHERE occupant_id = $occupant_id AND status IN ('pending', 'approved')");
            if ($dup_check && $dup_check->num_rows > 0) {
                $error = "⚠️ You have already submitted a receipt for this booking.";
            } else {
                $insert = $conn->prepare("
                    INSERT INTO receipt_uploads (occupant_id, user_id, receipt_image, amount, payment_method, 
                                                 transaction_reference, bank_name, payment_date, notes, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                ");
                $insert->bind_param("iisdsssss", 
                    $occupant_id,      // i
                    $user_id,          // i
                    $receipt_image,    // s
                    $amount,           // d (decimal)
                    $payment_method,   // s
                    $transaction_reference, // s
                    $bank_name,        // s
                    $payment_date,     // s
                    $notes             // s
                );
                
                if ($insert->execute()) {
                    $update = $conn->prepare("UPDATE occupants SET receipt_uploaded = 1, receipt_status = 'pending' WHERE id = ?");
                    $update->bind_param("i", $occupant_id);
                    $update->execute();
                    $update->close();
                    $insert->close();
                    
                    // Send email to landlord
                    if ($landlord_email) {
                        $subject = "📢 New Receipt Submitted for Verification - {$occupant['hostel_name']}";
                        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
                        $host = $_SERVER['HTTP_HOST'];
                        $verification_link = $protocol . "://" . $host . "/HostelConnect/landlord_verify_receipts.php";
                        
                        $email_body = "
                        <html>
                        <head><style>body{font-family:Poppins,Arial,sans-serif;}</style></head>
                        <body>
                            <h2>New Receipt Submission</h2>
                            <p>Dear {$landlord_name},</p>
                            <p>A student has submitted a payment receipt for verification.</p>
                            <p><strong>Student:</strong> {$occupant['student_name']}<br>
                            <strong>Room:</strong> {$occupant['room_number']}<br>
                            <strong>Hostel:</strong> {$occupant['hostel_name']}<br>
                            <strong>Amount:</strong> ₵" . number_format($amount, 2) . "<br>
                            <strong>Payment Method:</strong> " . htmlspecialchars($payment_method) . "<br>
                            <strong>Transaction Reference:</strong> " . htmlspecialchars($transaction_reference) . "<br>
                            <strong>Bank/Provider:</strong> " . htmlspecialchars($bank_name ?: 'N/A') . "<br>
                            <strong>Payment Date:</strong> " . date('F j, Y', strtotime($payment_date)) . "</p>
                            <a href='{$verification_link}'>Click here to verify</a>
                        </body>
                        </html>
                        ";
                        sendEmailNotification($landlord_email, $subject, $email_body);
                    }
                    
                    $_SESSION['success'] = "✓ Receipt uploaded successfully! The landlord will verify it within 24-48 hours.";
                    header("Location: my_rentals.php");
                    exit();
                } else {
                    $error = "Database error: " . $insert->error;
                }
                $insert->close();
            }
        } else {
            $error = implode("<br>", $errors);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Upload Receipt - <?php echo htmlspecialchars($occupant['hostel_name']); ?></title>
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
            padding: 2rem 1rem;
        }

        .main-container { max-width: 800px; margin: 0 auto; }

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

        .upload-card {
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
            margin-bottom: 0;
        }

        .card-body-custom { padding: 1.5rem; }

        /* ======================================== */
        /* IMPORTANT WARNING BOX */
        /* ======================================== */
        .warning-box {
            background: rgba(239,68,68,0.08);
            border: 2px solid var(--danger);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            position: relative;
        }

        .warning-box::before {
            content: '⚠️';
            position: absolute;
            top: -12px;
            left: 20px;
            font-size: 1.5rem;
            background: var(--card-bg);
            padding: 0 0.5rem;
        }

        .warning-box h4 {
            color: var(--danger);
            font-weight: 700;
            margin-bottom: 0.5rem;
            margin-top: 0.25rem;
        }

        .warning-box p {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
            line-height: 1.6;
        }

        .warning-box ul {
            padding-left: 1.5rem;
            margin-bottom: 0.5rem;
        }

        .warning-box ul li {
            font-size: 0.85rem;
            color: var(--text-secondary);
            line-height: 1.6;
            margin-bottom: 0.25rem;
        }

        .warning-box .highlight-text {
            color: var(--danger);
            font-weight: 700;
        }

        .warning-box .phone-reference {
            background: rgba(16,185,129,0.1);
            padding: 0.75rem;
            border-radius: 0.5rem;
            border-left: 3px solid var(--success);
            margin-top: 0.75rem;
        }

        .warning-box .phone-reference strong {
            color: var(--success);
        }
        /* ======================================== */

        .contact-card {
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .contact-card h3 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .contact-card p {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 0.25rem;
        }

        .contact-card p strong { color: var(--text-primary); }

        .contact-card.landlord {
            background: rgba(59,130,246,0.05);
            border-left: 4px solid var(--primary-blue-light);
        }

        .contact-card.mobile-money {
            background: rgba(249,115,22,0.05);
            border-left: 4px solid var(--primary-orange);
        }

        .payment-summary {
            background: rgba(245,158,11,0.1);
            border-radius: 0.75rem;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .payment-summary p {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 0.25rem;
        }

        .payment-summary .balance-amount {
            font-weight: 700;
            color: var(--success);
            font-size: 1.1rem;
        }

        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-label .required { color: var(--danger); margin-left: 0.25rem; }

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
            margin-top: 1rem;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(16,185,129,0.3);
        }
        .btn-submit:disabled {
            background: var(--text-secondary);
            cursor: not-allowed;
            opacity: 0.6;
        }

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

        .alert-warning-custom {
            background: rgba(245,158,11,0.1);
            color: #f59e0b;
            border-left: 3px solid #f59e0b;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 3px solid #10b981;
        }

        @media (max-width: 768px) {
            .main-container { padding: 0; }
            .card-body-custom { padding: 1rem; }
        }
    </style>
</head>
<body>

<div class="main-container">
    <a href="my_rentals.php" class="back-link">
        <i class="fas fa-arrow-left"></i> Back to My Bookings
    </a>

    <div class="upload-card">
        <div class="card-header-custom">
            <h2><i class="fas fa-receipt"></i> Upload Payment Receipt</h2>
            <p><?php echo htmlspecialchars($occupant['hostel_name']); ?> - Room <?php echo $occupant['room_number']; ?></p>
        </div>
        <div class="card-body-custom">
            <?php if ($error): ?>
                <div class="alert-custom alert-danger-custom">
                    <i class="fas fa-exclamation-circle fa-lg"></i>
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <?php if ($room_full): ?>
                <div class="alert-custom alert-danger-custom">
                    <i class="fas fa-times-circle fa-lg"></i>
                    <div>
                        <strong>Room is Fully Booked!</strong><br>
                        This room has reached its maximum capacity. Your booking has been cancelled.
                        Please contact the landlord or browse other available rooms.
                        <div class="mt-2">
                            <a href="hostels.php" class="btn btn-primary btn-sm">Browse Other Hostels</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- ======================================== -->
            <!-- ⚠️ IMPORTANT WARNING BOX -->
            <!-- ======================================== -->
            <div class="warning-box">
                <h4><i class="fas fa-exclamation-triangle"></i> Important: Confirm Room Availability Before Payment</h4>
                <p>
                    To avoid payment and refund issues, please take the following steps <strong>BEFORE</strong> making your payment:
                </p>
                <ul>
                    <li>📞 <strong>Call the landlord</strong> at <span class="highlight-text"><?php echo htmlspecialchars($occupant['contact_phone'] ?? 'Not specified'); ?></span> to confirm the room is still available</li>
                    <li>✅ <strong>Confirm the room capacity</strong> and that there are still spots available</li>
                    <li>💰 <strong>Verify the exact amount</strong> to pay (₵<?php echo number_format($amount_to_pay, 2); ?>)</li>
                </ul>
                <p>
                    <span class="highlight-text">⚠️ No Refund Policy:</span> 
                    If you make payment and the room becomes fully occupied before your receipt is verified, 
                    <strong>you will NOT be eligible for a refund</strong>. The room will be allocated to the first 
                    students whose receipts are verified.
                </p>
                <p>
                    <strong>Only make payment after the landlord confirms availability!</strong>
                </p>
                
                <!-- Phone Number Reference -->
                <div class="phone-reference">
                    <i class="fas fa-phone me-2"></i>
                    <strong>Use Your Phone Number as Reference:</strong><br>
                    When making payment, please use your phone number 
                    <strong><?php echo htmlspecialchars($user_phone ?: 'Your Phone Number'); ?></strong> 
                    as the transaction reference to help the landlord identify your payment quickly.
                    <br><small class="text-muted">Example: <?php echo htmlspecialchars($user_phone ?: '024XXXXXXX'); ?></small>
                </div>
            </div>
            <!-- ======================================== -->

            <!-- Landlord Contact -->
            <div class="contact-card landlord">
                <h3><i class="fas fa-building" style="color: var(--primary-blue-light);"></i> Landlord Contact</h3>
                <p><strong>Contact Person:</strong> <?php echo htmlspecialchars($occupant['contact_person'] ?? 'Not specified'); ?></p>
                <p><strong>Phone:</strong> <?php echo htmlspecialchars($occupant['contact_phone'] ?? 'Not specified'); ?></p>
            </div>

            <!-- Mobile Money -->
            <?php if (!empty($occupant['mobile_money_number'])): ?>
            <div class="contact-card mobile-money">
                <h3><i class="fas fa-mobile-alt" style="color: var(--primary-orange);"></i> Mobile Money</h3>
                <p><strong>Provider:</strong> <?php echo htmlspecialchars($occupant['mobile_money_provider'] ?? 'MTN MoMo'); ?></p>
                <p><strong>Number:</strong> <?php echo htmlspecialchars($occupant['mobile_money_number']); ?></p>
                <p><strong>Account Name:</strong> <?php echo htmlspecialchars($occupant['mobile_money_name'] ?? $occupant['contact_person']); ?></p>
            </div>
            <?php endif; ?>

            <!-- Payment Summary -->
            <div class="payment-summary">
                <p><strong>Payment Summary:</strong></p>
                <p>Total: ₵<?php echo number_format($total_amount, 2); ?> | Paid: ₵<?php echo number_format($total_paid, 2); ?></p>
                <p><strong>Balance to Pay: <span class="balance-amount">₵<?php echo number_format($amount_to_pay, 2); ?></span></strong></p>
                <?php if (!$room_full && empty($error)): ?>
                    <p class="text-muted small mt-2">
                        <i class="fas fa-info-circle"></i> 
                        Room Capacity: <?php echo $room_check['total_capacity']; ?> students | 
                        <?php echo $room_check['available_spots']; ?> spots remaining
                    </p>
                <?php endif; ?>
            </div>

            <!-- Upload Form -->
            <?php if (!$room_full && empty($error) && !$existing_payment['count'] > 0): ?>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="upload_receipt_submit" value="1">
                <input type="hidden" name="amount_hidden" value="<?php echo $amount_to_pay; ?>">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Amount Paid</label>
                        <input type="text" class="form-control" value="₵<?php echo number_format($amount_to_pay, 2); ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Payment Method <span class="required">*</span></label>
                        <select class="form-select" name="payment_method" required>
                            <option value="">Select Method</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="cash_deposit">Cash Deposit</option>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mt-2">
                    <div class="col-md-6">
                        <label class="form-label">Bank / Provider Name</label>
                        <input type="text" class="form-control" name="bank_name" placeholder="e.g., GCB Bank / MTN MoMo">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Transaction Reference <span class="required">*</span></label>
                        <input type="text" class="form-control" name="transaction_reference" 
                               placeholder="Use your phone number: <?php echo htmlspecialchars($user_phone ?: '024XXXXXXX'); ?>" 
                               value="<?php echo htmlspecialchars($user_phone); ?>" required>
                        <small class="text-muted">Please use your phone number as reference for easy identification</small>
                    </div>
                </div>

                <div class="row g-3 mt-2">
                    <div class="col-md-6">
                        <label class="form-label">Payment Date <span class="required">*</span></label>
                        <input type="date" class="form-control" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Upload Receipt <span class="required">*</span></label>
                        <input type="file" class="form-control" name="receipt_image" accept="image/*,application/pdf" required>
                        <small class="text-muted">Max 5MB. Supported: JPG, PNG, PDF</small>
                    </div>
                </div>

                <div class="mt-3">
                    <label class="form-label">Additional Notes</label>
                    <textarea class="form-control" name="notes" rows="2" placeholder="Optional notes for landlord"></textarea>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fas fa-upload"></i> Submit for Verification
                </button>
            </form>
            <?php elseif ($existing_payment['count'] > 0): ?>
            <div class="alert-custom alert-warning-custom">
                <i class="fas fa-clock fa-lg"></i>
                <div>
                    <strong>Receipt Already Submitted!</strong><br>
                    You have already submitted a receipt for this booking.
                    Please wait for the landlord to verify it.
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>