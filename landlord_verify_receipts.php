<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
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
}

// ---------- Ensure all required tables and columns exist ----------
$conn->query("CREATE TABLE IF NOT EXISTS room_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    occupant_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_date DATETIME NOT NULL,
    recorded_by_name VARCHAR(100),
    receipt_id INT,
    status VARCHAR(50) DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("ALTER TABLE receipt_uploads ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL");
$conn->query("ALTER TABLE receipt_uploads ADD COLUMN IF NOT EXISTS approved_by INT NULL");
$conn->query("ALTER TABLE receipt_uploads ADD COLUMN IF NOT EXISTS rejection_reason TEXT NULL");
$conn->query("ALTER TABLE receipt_uploads ADD COLUMN IF NOT EXISTS reviewed_by INT NULL");
$conn->query("ALTER TABLE receipt_uploads ADD COLUMN IF NOT EXISTS reviewed_at DATETIME NULL");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS receipt_approved TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS max_capacity INT DEFAULT NULL");
$conn->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS capacity INT DEFAULT 1");
$conn->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS current_occupants INT DEFAULT 0");
$conn->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS pending_bookings INT DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS status VARCHAR(50) DEFAULT 'pending'");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS payment_status VARCHAR(50) DEFAULT 'unpaid'");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS booking_expires_at DATETIME NULL");
$conn->query("ALTER TABLE receipt_uploads MODIFY COLUMN transaction_reference VARCHAR(100) DEFAULT NULL");
$conn->query("ALTER TABLE receipt_uploads MODIFY COLUMN bank_name VARCHAR(100) DEFAULT NULL");

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

$landlord_stmt = $conn->prepare("SELECT id, hostel_id, full_name FROM landlord_accounts WHERE id = ?");
$landlord_stmt->bind_param("i", $user_id);
$landlord_stmt->execute();
$landlord = $landlord_stmt->get_result()->fetch_assoc();
$landlord_stmt->close();

$hostel_id = $landlord['hostel_id'] ?? 0;
$landlord_name = $landlord['full_name'] ?? $_SESSION['full_name'] ?? 'Landlord';

$availability = new RoomAvailability($conn);

// ---------- Email Notification Function ----------
function sendEmailNotification($to, $subject, $body) {
    if (defined('PHPMailerMissing') || !class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        error_log("PHPMailer not loaded. Email not sent to: $to");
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
        error_log("SMTP credentials missing in environment variables");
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
        
        if ($smtp_enc === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($smtp_enc === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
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

function sendSMSNotification($phone, $message) {
    if (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false) {
        error_log("SMS would be sent to: $phone - Message: $message");
    } else {
        error_log("SMS would be sent to: $phone - Message: $message");
    }
    return true;
}

function createNotification($conn, $user_id, $title, $message, $type = 'receipt') {
    $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, ?, ?, ?, NOW())");
    $notif_stmt->bind_param("isss", $user_id, $title, $message, $type);
    $notif_stmt->execute();
    $notif_stmt->close();
}

// ---------- Approval/Rejection Logic ----------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $receipt_id = (int)$_POST['receipt_id'];
    $action = $_POST['action'];
    $rejection_reason = $_POST['rejection_reason'] ?? '';
    
    $receipt_stmt = $conn->prepare("SELECT * FROM receipt_uploads WHERE id = ?");
    $receipt_stmt->bind_param("i", $receipt_id);
    $receipt_stmt->execute();
    $receipt = $receipt_stmt->get_result()->fetch_assoc();
    $receipt_stmt->close();
    
    if (!$receipt) {
        $error = "Receipt not found.";
    } else {
        $occupant_stmt = $conn->prepare("
            SELECT o.*, u.full_name, u.email, u.phone, u.id as student_id, r.room_number, 
                   COALESCE(r.max_capacity, r.capacity, 1) as max_capacity, 
                   COALESCE(r.current_occupants, 0) as current_occupants, 
                   r.id as room_id, h.name as hostel_name, o.check_in_date,
                   COALESCE((SELECT SUM(amount) FROM receipt_uploads WHERE occupant_id = o.id AND status = 'approved'), 0) as total_approved_paid
            FROM occupants o
            JOIN users u ON o.user_id = u.id
            JOIN rooms r ON o.room_id = r.id
            JOIN hostels h ON o.hostel_id = h.id
            WHERE o.id = ?
        ");
        $occupant_stmt->bind_param("i", $receipt['occupant_id']);
        $occupant_stmt->execute();
        $occupant = $occupant_stmt->get_result()->fetch_assoc();
        $occupant_stmt->close();
        
        if (!$occupant) {
            $error = "Occupant record not found.";
        } elseif ($action == 'approve') {
            if (!empty($occupant['booking_expires_at']) && strtotime($occupant['booking_expires_at']) < time()) {
                $error = "This booking has expired. Cannot approve.";
            } else {
                // ================================================
                // FIXED: Use checkAvailabilityForApproval() instead of getAvailableSpots()
                // This excludes the current occupant from the count
                // ================================================
                $room_check = $availability->checkAvailabilityForApproval($occupant['room_id'], $occupant['id'], 1);
                
                if (!$room_check['available'] && $occupant['total_approved_paid'] == 0) {
                    $error = "Room is already full. Cannot approve this receipt.";
                    $error .= "<br>Available spots: " . $room_check['available_spots'];
                    $error .= "<br>Total capacity: " . $room_check['total_capacity'];
                    $error .= "<br>Current occupants: " . $room_check['current_occupants'];
                } else {
                    $conn->begin_transaction();
                    try {
                        $new_total_paid = $occupant['total_approved_paid'] + $receipt['amount'];
                        $new_balance = max(0, $occupant['room_fee_amount'] - $new_total_paid);
                        
                        if ($new_balance <= 0) {
                            $payment_status = 'paid';
                        } elseif ($new_total_paid > 0 && $new_balance > 0) {
                            $payment_status = 'partial';
                        } else {
                            $payment_status = 'unpaid';
                        }
                        
                        $update_occupant = $conn->prepare("
                            UPDATE occupants 
                            SET status = 'active', 
                                payment_status = ?,
                                room_fee_balance = ?,
                                receipt_approved = 1,
                                check_in_date = COALESCE(check_in_date, ?)
                            WHERE id = ?
                        ");
                        $update_occupant->bind_param("sdsi", $payment_status, $new_balance, $occupant['check_in_date'], $occupant['id']);
                        $update_occupant->execute();
                        $update_occupant->close();
                        
                        // Only increment occupants if this is their first approved payment
                        if ($occupant['total_approved_paid'] == 0) {
                            $new_occupants = $occupant['current_occupants'] + 1;
                            $update_room = $conn->prepare("UPDATE rooms SET current_occupants = ? WHERE id = ?");
                            $update_room->bind_param("ii", $new_occupants, $occupant['room_id']);
                            $update_room->execute();
                            $update_room->close();
                        }
                        
                        $payment_date = date('Y-m-d H:i:s');
                        $insert_payment = $conn->prepare("
                            INSERT INTO room_payments (occupant_id, amount, payment_date, recorded_by_name, receipt_id, status)
                            VALUES (?, ?, ?, ?, ?, 'approved')
                        ");
                        $insert_payment->bind_param("idssi", $receipt['occupant_id'], $receipt['amount'], $payment_date, $landlord_name, $receipt_id);
                        $insert_payment->execute();
                        $insert_payment->close();
                        
                        $update_receipt = $conn->prepare("
                            UPDATE receipt_uploads 
                            SET status = 'approved', 
                                approved_at = NOW(), 
                                approved_by = ?,
                                reviewed_at = NOW(),
                                reviewed_by = ?
                            WHERE id = ?
                        ");
                        $update_receipt->bind_param("iii", $user_id, $user_id, $receipt_id);
                        $update_receipt->execute();
                        $update_receipt->close();
                        
                        $conn->commit();
                        
                        $payment_status_text = ($payment_status == 'paid') ? 'fully paid' : 'partially paid';
                        
                        $subject = "Receipt Approved - Payment Confirmed";
                        $body = "<h2>Payment Confirmed</h2>
                                <p>Dear {$occupant['full_name']},</p>
                                <p>Your payment of <strong>₵" . number_format($receipt['amount'], 2) . "</strong> for <strong>{$occupant['hostel_name']}</strong> (Room {$occupant['room_number']}) has been approved by the landlord.</p>
                                <p>Your payment has been recorded and your booking is now <strong>{$payment_status_text}</strong>.</p>
                                <p><strong>Remaining Balance:</strong> ₵" . number_format($new_balance, 2) . "</p>
                                <p>Thank you for choosing Hostel Connect.</p>";
                        sendEmailNotification($occupant['email'], $subject, $body);
                        sendSMSNotification($occupant['phone'], "Your payment of ₵" . number_format($receipt['amount'], 2) . " has been approved. Remaining balance: ₵" . number_format($new_balance, 2));
                        createNotification($conn, $occupant['student_id'], "Payment Approved", "Your payment of ₵" . number_format($receipt['amount'], 2) . " has been approved. Remaining balance: ₵" . number_format($new_balance, 2), 'receipt');
                        
                        $message = "Receipt approved successfully. Student notified.";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Database error: " . $e->getMessage();
                    }
                }
            }
        } elseif ($action == 'reject') {
            if (empty($rejection_reason)) {
                $error = "Please provide a reason for rejection.";
            } else {
                $update_receipt = $conn->prepare("
                    UPDATE receipt_uploads 
                    SET status = 'rejected', 
                        rejection_reason = ?,
                        reviewed_at = NOW(),
                        reviewed_by = ?
                    WHERE id = ?
                ");
                $update_receipt->bind_param("sii", $rejection_reason, $user_id, $receipt_id);
                if ($update_receipt->execute()) {
                    $update_occupant = $conn->prepare("UPDATE occupants SET status = 'rejected', receipt_approved = 0 WHERE id = ?");
                    $update_occupant->bind_param("i", $receipt['occupant_id']);
                    $update_occupant->execute();
                    $update_occupant->close();
                    
                    $subject = "Receipt Rejected - Action Required";
                    $body = "<h2>Payment Receipt Rejected</h2>
                            <p>Dear {$occupant['full_name']},</p>
                            <p>Your payment receipt for <strong>{$occupant['hostel_name']}</strong> (Room {$occupant['room_number']}) has been rejected by the landlord.</p>
                            <p><strong>Reason:</strong> " . htmlspecialchars($rejection_reason) . "</p>
                            <p>Please upload a clear, valid receipt or contact the landlord directly.</p>";
                    sendEmailNotification($occupant['email'], $subject, $body);
                    sendSMSNotification($occupant['phone'], "Your receipt was rejected. Reason: " . substr($rejection_reason, 0, 100));
                    createNotification($conn, $occupant['student_id'], "Receipt Rejected", "Your receipt was rejected. Reason: " . $rejection_reason, 'receipt');
                    
                    $message = "Receipt rejected and student notified.";
                } else {
                    $error = "Failed to update receipt status.";
                }
                $update_receipt->close();
            }
        } else {
            $error = "Invalid action.";
        }
    }
}

// ----- Fetch pending receipts -----
$pending_stmt = $conn->prepare("
    SELECT r.*, u.full_name, u.email, u.phone, o.room_id, o.check_in_date, o.room_fee_amount, o.room_fee_balance,
           ro.room_number, COALESCE(ro.max_capacity, ro.capacity, 1) as max_capacity, 
           COALESCE(ro.current_occupants, 0) as current_occupants,
           COALESCE((SELECT SUM(amount) FROM receipt_uploads WHERE occupant_id = o.id AND status = 'approved'), 0) as total_paid
    FROM receipt_uploads r
    JOIN users u ON r.user_id = u.id
    JOIN occupants o ON r.occupant_id = o.id
    JOIN rooms ro ON o.room_id = ro.id
    WHERE o.hostel_id = ? AND r.status = 'pending'
    ORDER BY r.uploaded_at ASC
");
$pending_stmt->bind_param("i", $hostel_id);
$pending_stmt->execute();
$pending_receipts = $pending_stmt->get_result();
$pending_stmt->close();

$pending_list = [];
while ($row = $pending_receipts->fetch_assoc()) {
    // ================================================
    // FIXED: Use checkAvailabilityForApproval() for accurate spot calculation
    // ================================================
    $room_check = $availability->checkAvailabilityForApproval($row['room_id'], $row['occupant_id'], 1);
    $row['available_spots'] = $room_check['available_spots'] ?? 0;
    $row['total_capacity'] = $room_check['total_capacity'] ?? $row['max_capacity'];
    $row['current_occupants'] = $room_check['current_occupants'] ?? $row['current_occupants'];
    $pending_list[] = $row;
}

// ----- Fetch approved receipts -----
$approved_stmt = $conn->prepare("
    SELECT r.*, u.full_name, u.email, ro.room_number, r.reviewed_at as approved_at, r.amount,
           r.transaction_reference
    FROM receipt_uploads r
    JOIN users u ON r.user_id = u.id
    JOIN occupants o ON r.occupant_id = o.id
    JOIN rooms ro ON o.room_id = ro.id
    WHERE o.hostel_id = ? AND r.status = 'approved'
    ORDER BY r.reviewed_at DESC LIMIT 20
");
$approved_stmt->bind_param("i", $hostel_id);
$approved_stmt->execute();
$approved_receipts = $approved_stmt->get_result();
$approved_stmt->close();
$approved_list = $approved_receipts->fetch_all(MYSQLI_ASSOC);

// ----- Fetch rejected receipts -----
$rejected_stmt = $conn->prepare("
    SELECT r.*, u.full_name, u.email, ro.room_number, r.reviewed_at, r.rejection_reason, o.status as occupant_status
    FROM receipt_uploads r
    JOIN users u ON r.user_id = u.id
    JOIN occupants o ON r.occupant_id = o.id
    JOIN rooms ro ON o.room_id = ro.id
    WHERE o.hostel_id = ? AND r.status = 'rejected'
    ORDER BY r.reviewed_at DESC LIMIT 20
");
$rejected_stmt->bind_param("i", $hostel_id);
$rejected_stmt->execute();
$rejected_receipts = $rejected_stmt->get_result();
$rejected_stmt->close();
$rejected_list = $rejected_receipts->fetch_all(MYSQLI_ASSOC);

$stats['total_pending'] = count($pending_list);
$stats['total_approved'] = count($approved_list);
$stats['total_rejected'] = count($rejected_list);
$total_amount = 0;
foreach ($approved_list as $receipt) $total_amount += floatval($receipt['amount']);
$stats['total_amount'] = $total_amount;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Receipt Verification - Landlord | Hostel Connect</title>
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

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: 1rem;
            text-align: center;
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .stat-card i {
            font-size: 2rem;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
        }

        .stat-card .number {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--text-primary);
        }

        .stat-card .label {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        /* Cards */
        .section-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
        }

        .section-title {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: var(--text-primary);
            border-bottom: 2px solid var(--primary-orange);
            padding-bottom: 0.5rem;
        }

        .section-title i {
            color: var(--primary-orange);
        }

        /* Receipt Card */
        .receipt-card {
            border: 1px solid var(--border-color);
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s;
            background: var(--card-bg);
        }

        .receipt-card:hover {
            box-shadow: var(--shadow-lg);
        }

        .receipt-image {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 0.75rem;
            cursor: pointer;
            border: 2px solid var(--border-color);
            transition: all 0.3s;
        }

        .receipt-image:hover {
            transform: scale(1.02);
            border-color: var(--primary-orange);
        }

        .availability-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .availability-good { background: rgba(16,185,129,0.15); color: #10b981; }
        .availability-warning { background: rgba(245,158,11,0.15); color: #f59e0b; }
        .availability-danger { background: rgba(239,68,68,0.15); color: #ef4444; }

        .ref-missing {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
            padding: 0.2rem 0.5rem;
            border-radius: 50px;
            font-size: 0.7rem;
            display: inline-block;
        }

        /* Buttons */
        .btn-custom {
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: none;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-success-custom {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .btn-success-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,185,129,0.3);
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .btn-danger-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239,68,68,0.3);
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
        }

        /* Table */
        .table-custom {
            width: 100%;
            border-collapse: collapse;
        }

        .table-custom th,
        .table-custom td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .table-custom th {
            background: var(--bg-primary);
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        .table-custom td {
            color: var(--text-secondary);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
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
            max-width: 500px;
            width: 90%;
            border: 1px solid var(--border-color);
        }

        /* Alert */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1.5rem;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 4px solid #10b981;
        }

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 4px solid #ef4444;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 1rem; }
            .receipt-image { width: 100px; height: 100px; }
            .table-custom th, .table-custom td { padding: 0.5rem; font-size: 0.75rem; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom" style="text-align: center;">
        <i class="fas fa-sign-out-alt" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem; display: block;"></i>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn-custom btn-danger-custom" onclick="confirmLogout()">Logout</button>
            <button class="btn-custom btn-primary-custom" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Image Modal -->
<div id="imageModal" class="modal-custom" onclick="closeImageModal()">
    <div class="modal-content-custom" style="max-width: 90%; text-align: center;" onclick="event.stopPropagation()">
        <span class="close-modal" style="float: right; font-size: 1.5rem; cursor: pointer;" onclick="closeImageModal()">&times;</span>
        <img id="modalImage" src="" alt="Receipt" style="max-width: 100%; max-height: 80vh; margin-top: 1rem;">
    </div>
</div>

<!-- Rejection Modal -->
<div id="rejectModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0"><i class="fas fa-times-circle me-2" style="color: var(--danger);"></i> Reject Receipt</h5>
            <span class="close-modal" style="font-size: 1.5rem; cursor: pointer;" onclick="closeRejectModal()">&times;</span>
        </div>
        <form method="POST" id="rejectForm">
            <input type="hidden" name="receipt_id" id="reject_receipt_id">
            <input type="hidden" name="action" value="reject">
            <div class="mb-3">
                <label class="form-label">Rejection Reason:</label>
                <textarea name="rejection_reason" id="rejection_reason" class="form-control" rows="4" required></textarea>
            </div>
            <div class="d-flex gap-2 justify-content-end">
                <button type="button" class="btn-custom btn-primary-custom" onclick="closeRejectModal()">Cancel</button>
                <button type="submit" class="btn-custom btn-danger-custom">Submit Rejection</button>
            </div>
        </form>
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_hostel.php">
                        <i class="fas fa-building me-1"></i> Manage Hostel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_rooms.php">
                        <i class="fas fa-bed me-1"></i> Manage Rooms
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-danger-custom px-3 py-2" href="#" id="logoutBtn">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-success-custom alert-custom" id="successMessage">
                <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger-custom alert-custom" id="errorMessage">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-clock"></i>
                <div class="number"><?php echo $stats['total_pending']; ?></div>
                <div class="label">Pending Verification</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-check-circle"></i>
                <div class="number"><?php echo $stats['total_approved']; ?></div>
                <div class="label">Approved</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-times-circle"></i>
                <div class="number"><?php echo $stats['total_rejected']; ?></div>
                <div class="label">Rejected</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-money-bill-wave"></i>
                <div class="number">₵<?php echo number_format($stats['total_amount'], 2); ?></div>
                <div class="label">Total Confirmed</div>
            </div>
        </div>

        <!-- Pending Receipts -->
        <div class="section-card">
            <h3 class="section-title">
                <i class="fas fa-clock"></i> Pending Verification (<?php echo $stats['total_pending']; ?>)
            </h3>
            
            <?php if (count($pending_list) > 0): ?>
                <?php foreach ($pending_list as $receipt): 
                    $available_spots = $receipt['available_spots'];
                    $can_approve = $available_spots > 0 || $receipt['total_paid'] > 0;
                    
                    if ($available_spots > 0) {
                        $status_class = 'availability-good';
                        $status_text = $available_spots . " spot(s) available";
                    } elseif ($receipt['total_paid'] > 0) {
                        $status_class = 'availability-warning';
                        $status_text = "Additional payment (room full but payment accepted)";
                    } else {
                        $status_class = 'availability-danger';
                        $status_text = "Room Full - Cannot Approve";
                    }
                    
                    $transaction_ref = trim($receipt['transaction_reference'] ?? '');
                    if (empty($transaction_ref) || $transaction_ref === '0' || $transaction_ref === '') {
                        $transaction_display = '<span class="ref-missing"><i class="fas fa-exclamation-triangle me-1"></i> Not provided</span>';
                    } else {
                        $transaction_display = htmlspecialchars($transaction_ref);
                    }
                ?>
                <div class="receipt-card">
                    <div class="row g-4">
                        <div class="col-md-3 col-12">
                            <a href="#" onclick="showImage('<?php echo htmlspecialchars($receipt['receipt_image']); ?>'); return false;">
                                <img src="<?php echo htmlspecialchars($receipt['receipt_image']); ?>" class="receipt-image w-100" alt="Receipt" style="object-fit: cover;">
                            </a>
                        </div>
                        <div class="col-md-9 col-12">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <p class="mb-1"><strong><i class="fas fa-user me-2"></i>Student:</strong></p>
                                    <p class="mb-0"><?php echo htmlspecialchars($receipt['full_name']); ?></p>
                                    <small class="text-muted"><?php echo htmlspecialchars($receipt['email']); ?></small><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($receipt['phone']); ?></small>
                                </div>
                                <div class="col-md-3">
                                    <p class="mb-1"><strong><i class="fas fa-door-open me-2"></i>Room:</strong></p>
                                    <p class="mb-0">Room <?php echo htmlspecialchars($receipt['room_number']); ?></p>
                                    <small>Capacity: <?php echo $receipt['total_capacity'] ?? $receipt['max_capacity']; ?></small>
                                </div>
                                <div class="col-md-3">
                                    <p class="mb-1"><strong><i class="fas fa-money-bill-wave me-2"></i>Payment:</strong></p>
                                    <p class="mb-0"><strong>₵<?php echo number_format($receipt['amount'], 2); ?></strong></p>
                                    <small>Previously Paid: ₵<?php echo number_format($receipt['total_paid'] ?? 0, 2); ?></small>
                                    <?php
                                    $balance_after = ($receipt['room_fee_balance'] ?? $receipt['room_fee_amount']) - ($receipt['total_paid'] ?? 0) - $receipt['amount'];
                                    ?>
                                    <div class="mt-1"><strong>Balance after: ₵<?php echo number_format(max(0, $balance_after), 2); ?></strong></div>
                                </div>
                                <div class="col-md-2">
                                    <p class="mb-1"><strong><i class="fas fa-university me-2"></i>Transaction:</strong></p>
                                    <p class="mb-0"><?php echo $transaction_display; ?></p>
                                </div>
                            </div>
                            <div class="mt-3 p-2 bg-light rounded">
                                <span class="availability-badge <?php echo $status_class; ?>">
                                    <i class="fas <?php echo $can_approve ? 'fa-check-circle' : 'fa-times-circle'; ?> me-1"></i> <?php echo $status_text; ?>
                                </span>
                            </div>
                            <div class="mt-3 d-flex gap-2 justify-content-end">
                                <?php if ($can_approve): ?>
                                    <form method="POST" onsubmit="return confirm('Approve this receipt?')">
                                        <input type="hidden" name="receipt_id" value="<?php echo $receipt['id']; ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn-custom btn-success-custom">
                                            <i class="fas fa-check-circle"></i> Approve
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button type="button" class="btn-custom btn-danger-custom" onclick="showRejectModal(<?php echo $receipt['id']; ?>)">
                                    <i class="fas fa-times-circle"></i> Reject
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>No pending receipts to verify.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Approved Receipts -->
        <?php if (count($approved_list) > 0): ?>
        <div class="section-card">
            <h3 class="section-title">
                <i class="fas fa-history"></i> Recently Confirmed Payments
            </h3>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Room</th>
                            <th>Amount</th>
                            <th>Transaction Ref</th>
                            <th>Confirmed On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approved_list as $receipt): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($receipt['full_name']); ?></td>
                            <td>Room <?php echo htmlspecialchars($receipt['room_number']); ?></td>
                            <td>₵<?php echo number_format($receipt['amount'], 2); ?></td>
                            <td>
                                <?php 
                                $ref = trim($receipt['transaction_reference'] ?? '');
                                if (empty($ref) || $ref === '0') {
                                    echo '<span class="ref-missing">Not provided</span>';
                                } else {
                                    echo htmlspecialchars($ref);
                                }
                                ?>
                            </td>
                            <td><?php echo date('M j, Y g:i A', strtotime($receipt['approved_at'] ?? 'now')); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Rejected Receipts -->
        <?php if (count($rejected_list) > 0): ?>
        <div class="section-card">
            <h3 class="section-title">
                <i class="fas fa-times-circle"></i> Rejected Receipts
            </h3>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Room</th>
                            <th>Amount</th>
                            <th>Rejection Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rejected_list as $receipt): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($receipt['full_name']); ?></td>
                            <td>Room <?php echo htmlspecialchars($receipt['room_number']); ?></td>
                            <td>₵<?php echo number_format($receipt['amount'], 2); ?></td>
                            <td><?php echo htmlspecialchars($receipt['rejection_reason']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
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

    // Logout Functions
    function showLogoutModal(e) { e.preventDefault(); document.getElementById('logoutModal').classList.add('active'); }
    function closeLogoutModal() { document.getElementById('logoutModal').classList.remove('active'); }
    function confirmLogout() { window.location.href = 'logout.php'; }
    
    // Image Modal
    function showImage(src) { 
        document.getElementById('modalImage').src = src; 
        document.getElementById('imageModal').classList.add('active'); 
    }
    function closeImageModal() { 
        document.getElementById('imageModal').classList.remove('active'); 
    }
    
    // Reject Modal
    function showRejectModal(id) { 
        document.getElementById('reject_receipt_id').value = id; 
        document.getElementById('rejectModal').classList.add('active'); 
    }
    function closeRejectModal() { 
        document.getElementById('rejectModal').classList.remove('active'); 
    }
    
    // Auto-hide messages
    setTimeout(function() {
        let s = document.getElementById('successMessage'), e = document.getElementById('errorMessage');
        if(s) { s.style.opacity = '0'; setTimeout(() => s.style.display = 'none', 500); }
        if(e) { e.style.opacity = '0'; setTimeout(() => e.style.display = 'none', 500); }
    }, 5000);
    
    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) { 
        if(e.key === 'Escape') { 
            closeImageModal(); 
            closeRejectModal(); 
            closeLogoutModal(); 
        } 
    });
    
    // Click outside modal
    window.onclick = function(e) { 
        if(e.target == document.getElementById('imageModal')) closeImageModal(); 
        if(e.target == document.getElementById('rejectModal')) closeRejectModal(); 
        if(e.target == document.getElementById('logoutModal')) closeLogoutModal(); 
    }

    document.getElementById('logoutBtn')?.addEventListener('click', showLogoutModal);
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>