<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$occupant_id = (int)$_GET['id'];
$amount = (float)$_GET['amount'];

if ($occupant_id && $amount > 0) {
    // Get occupant details
    $occupant = $conn->query("SELECT * FROM occupants WHERE id = $occupant_id")->fetch_assoc();
    
    if ($occupant) {
        $new_balance = $occupant['room_fee_balance'] - $amount;
        
        if ($new_balance <= 0) {
            // Fully paid
            $conn->query("UPDATE occupants SET room_fee_paid = 1, room_fee_balance = 0, payment_status = 'paid' WHERE id = $occupant_id");
            $message = "Payment recorded! Room fee is now FULLY PAID.";
        } else {
            // Partial payment
            $conn->query("UPDATE occupants SET room_fee_balance = $new_balance, payment_status = 'partial' WHERE id = $occupant_id");
            $message = "Payment recorded! Remaining balance: ₵" . number_format($new_balance, 2);
        }
        
        // Record payment transaction
        $conn->query("INSERT INTO room_payments (occupant_id, amount, payment_date, recorded_by) VALUES ($occupant_id, $amount, NOW(), {$_SESSION['user_id']})");
        
        $_SESSION['success'] = $message;
    } else {
        $_SESSION['error'] = "Occupant not found";
    }
}

header("Location: admin_occupants.php");
exit();
?>