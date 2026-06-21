<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';
require_once 'room_availability_check.php'; // optional, for consistency

// ========== Define notification functions if they don't exist ==========
if (!function_exists('sendEmailNotification')) {
    function sendEmailNotification($to, $subject, $body) {
        // This function should be defined in config.php
        // If not, log error and return false
        error_log("sendEmailNotification called but not defined. Email would be sent to: $to");
        return false;
    }
}

if (!function_exists('sendSMSNotification')) {
    function sendSMSNotification($phone, $message) {
        error_log("sendSMSNotification called but not defined. SMS would be sent to: $phone");
        return false;
    }
}

if (!function_exists('createNotification')) {
    function createNotification($conn, $user_id, $title, $message, $type = 'payment') {
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, ?, ?, ?, NOW())");
        if ($notif_stmt) {
            $notif_stmt->bind_param("isss", $user_id, $title, $message, $type);
            $notif_stmt->execute();
            $notif_stmt->close();
        }
    }
}

// Landlord info
$user_id = $_SESSION['user_id'];
$landlord_name = $_SESSION['full_name'] ?? 'Landlord';

// Get POST data
$occupant_id = isset($_POST['occupant_id']) ? (int)$_POST['occupant_id'] : 0;
$amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;

if (!$occupant_id || $amount <= 0) {
    $_SESSION['error'] = "Invalid request. Missing occupant ID or amount.";
    header("Location: landlord_dashboard.php");
    exit();
}

// Verify occupant belongs to this landlord's hostel
$check_stmt = $conn->prepare("
    SELECT o.id, o.user_id, o.room_fee_balance, o.room_fee_amount, o.payment_status, o.status,
           u.full_name, u.email, u.phone,
           r.room_number, h.name as hostel_name, h.landlord_id
    FROM occupants o
    JOIN rooms r ON o.room_id = r.id
    JOIN hostels h ON o.hostel_id = h.id
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ? AND h.landlord_id = ? AND o.status = 'active'
");
$check_stmt->bind_param("ii", $occupant_id, $user_id);
$check_stmt->execute();
$occupant = $check_stmt->get_result()->fetch_assoc();
$check_stmt->close();

if (!$occupant) {
    $_SESSION['error'] = "Invalid occupant, not active, or you don't have permission.";
    header("Location: landlord_dashboard.php");
    exit();
}

// Verify amount matches the remaining balance
$remaining = floatval($occupant['room_fee_balance']);
if (abs($amount - $remaining) > 0.01) {
    $_SESSION['error'] = "Amount does not match the remaining balance. Expected: ₵" . number_format($remaining, 2);
    header("Location: landlord_dashboard.php");
    exit();
}

// Check if already fully paid
if ($remaining <= 0) {
    $_SESSION['error'] = "This occupant has already fully paid their room fee.";
    header("Location: landlord_dashboard.php");
    exit();
}

// Start transaction
$conn->begin_transaction();

try {
    // 1. Insert into room_payments
    $insert_payment = $conn->prepare("
        INSERT INTO room_payments (occupant_id, amount, payment_date, recorded_by_name, status)
        VALUES (?, ?, NOW(), ?, 'approved')
    ");
    $insert_payment->bind_param("ids", $occupant_id, $amount, $landlord_name);
    if (!$insert_payment->execute()) {
        throw new Exception("Failed to insert payment record: " . $insert_payment->error);
    }
    $insert_payment->close();

    // 2. Update occupant: clear balance, mark fully paid, record collection time
    $update_occupant = $conn->prepare("
        UPDATE occupants SET 
            room_fee_balance = 0,
            payment_status = 'paid',
            receipt_approved = 1,
            balance_collected_at = NOW()
        WHERE id = ?
    ");
    $update_occupant->bind_param("i", $occupant_id);
    if (!$update_occupant->execute()) {
        throw new Exception("Failed to update occupant: " . $update_occupant->error);
    }
    $update_occupant->close();

    $conn->commit();

    // 3. Send notifications
    $student_name = $occupant['full_name'];
    $student_email = $occupant['email'];
    $student_phone = $occupant['phone'];
    $student_id = $occupant['user_id'];
    $room_number = $occupant['room_number'];
    $hostel_name = $occupant['hostel_name'];
    $amount_paid = number_format($amount, 2);

    // Email notification
    $email_subject = "Balance Payment Collected - $hostel_name";
    $email_body = "
        <html>
        <head>
            <style>
                body { font-family: 'Poppins', Arial, sans-serif; line-height: 1.6; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 15px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f8f9fa; padding: 20px; border-radius: 0 0 10px 10px; }
                .footer { text-align: center; padding-top: 20px; font-size: 12px; color: #999; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>✅ Balance Payment Collected</h2>
                </div>
                <div class='content'>
                    <p>Dear <strong>$student_name</strong>,</p>
                    <p>Your remaining balance of <strong>₵$amount_paid</strong> for <strong>$hostel_name</strong> (Room $room_number) has been collected at check‑in.</p>
                    <p>Your booking is now <strong>fully paid</strong>. Thank you for staying with us!</p>
                    <p>If you have any questions, please contact your landlord.</p>
                </div>
                <div class='footer'>
                    <p>Hostel Connect - Making hostel management easy</p>
                </div>
            </div>
        </body>
        </html>
    ";
    
    if (function_exists('sendEmailNotification')) {
        sendEmailNotification($student_email, $email_subject, $email_body);
        error_log("Email sent to: $student_email");
    } else {
        error_log("sendEmailNotification not defined. Email would be sent to: $student_email");
    }

    // SMS notification
    $sms_text = "Hostel Connect: Your remaining balance of ₵$amount_paid for $hostel_name (Room $room_number) has been collected. Your booking is now fully paid.";
    if (function_exists('sendSMSNotification')) {
        sendSMSNotification($student_phone, $sms_text);
        error_log("SMS sent to: $student_phone");
    } else {
        error_log("SMS would be sent to: $student_phone - $sms_text");
    }

    // In-app notification
    if (function_exists('createNotification')) {
        createNotification($conn, $student_id, "Balance Collected", 
            "Your remaining balance of ₵$amount_paid for $hostel_name (Room $room_number) has been collected. Your booking is now fully paid.", 
            "payment");
    } else {
        // Fallback notification insertion
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, ?, ?, ?, NOW())");
        if ($notif_stmt) {
            $title = "Balance Collected";
            $message = "Your remaining balance of ₵$amount_paid for $hostel_name (Room $room_number) has been collected. Your booking is now fully paid.";
            $type = "payment";
            $notif_stmt->bind_param("isss", $student_id, $title, $message, $type);
            $notif_stmt->execute();
            $notif_stmt->close();
        }
    }

    $_SESSION['success'] = "Successfully collected balance of ₵$amount_paid from $student_name.";
    header("Location: landlord_dashboard.php");
    exit();

} catch (Exception $e) {
    $conn->rollback();
    error_log("Balance collection error: " . $e->getMessage());
    $_SESSION['error'] = "Failed to collect balance. Error: " . $e->getMessage();
    header("Location: landlord_dashboard.php");
    exit();
}
?>