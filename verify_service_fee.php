<?php
session_start();
require_once 'config.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Log that verification was called
error_log("=== verify_service_fee.php called ===");
error_log("GET params: " . print_r($_GET, true));
error_log("Session before: " . print_r($_SESSION, true));

// Ensure required columns exist in users table
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_paid TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_paid_date DATETIME DEFAULT NULL");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_transaction_id VARCHAR(100) DEFAULT NULL");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS service_fee_code VARCHAR(20) DEFAULT NULL");

// Ensure service_fee_payments table exists
$conn->query("CREATE TABLE IF NOT EXISTS service_fee_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    transaction_id VARCHAR(100) NOT NULL,
    payment_date DATETIME NOT NULL,
    status VARCHAR(50) DEFAULT 'completed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$reference = $_GET['reference'] ?? '';

if (empty($reference)) {
    $_SESSION['error'] = "Invalid payment reference.";
    error_log("No reference provided");
    header("Location: pay_service_fee.php");
    exit();
}

// Check if PAYSTACK_SECRET_KEY is defined
if (!defined('PAYSTACK_SECRET_KEY') || empty(PAYSTACK_SECRET_KEY)) {
    $_SESSION['error'] = "Payment gateway not configured. Please contact administrator.";
    error_log("PAYSTACK_SECRET_KEY not defined");
    header("Location: pay_service_fee.php");
    exit();
}

$paystack_secret_key = PAYSTACK_SECRET_KEY;

// Verify payment with Paystack
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://api.paystack.co/transaction/verify/" . urlencode($reference));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$paystack_secret_key}"]);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

error_log("Paystack verify response code: $http_code");

if ($curl_error) {
    $_SESSION['error'] = "Payment verification failed: Connection error.";
    error_log("cURL Error: " . $curl_error);
    header("Location: pay_service_fee.php");
    exit();
}

if ($http_code !== 200) {
    $_SESSION['error'] = "Payment verification failed: Server responded with HTTP $http_code";
    header("Location: pay_service_fee.php");
    exit();
}

$result = json_decode($response, true);

if (!$result) {
    $_SESSION['error'] = "Payment verification failed: Invalid response from payment gateway.";
    header("Location: pay_service_fee.php");
    exit();
}

if (!isset($result['status']) || $result['status'] !== true) {
    $error_message = $result['message'] ?? 'Payment verification failed';
    $_SESSION['error'] = "Payment verification failed: " . $error_message;
    error_log("Paystack verification error: " . json_encode($result));
    header("Location: pay_service_fee.php");
    exit();
}

if (!isset($result['data']['status']) || $result['data']['status'] !== 'success') {
    $_SESSION['error'] = "Payment was not successful. Please try again.";
    header("Location: pay_service_fee.php");
    exit();
}

// Payment successful
$metadata = $result['data']['metadata'] ?? [];
$user_id = 0;

// Handle metadata whether array or object
if (is_array($metadata)) {
    $user_id = $metadata['user_id'] ?? 0;
} elseif (is_object($metadata)) {
    $user_id = $metadata->user_id ?? 0;
}

$amount = ($result['data']['amount'] ?? 0) / 100;
$email = $result['data']['customer']['email'] ?? '';
$transaction_id = $result['data']['reference'] ?? $reference;

error_log("Payment successful - User ID: $user_id, Email: $email, Amount: $amount");

// If user_id not found in metadata, try to find by email
if ($user_id == 0 && !empty($email)) {
    $user_find = $conn->query("SELECT id, role, full_name FROM users WHERE email = '" . $conn->real_escape_string($email) . "'");
    if ($user_find && $user_find->num_rows > 0) {
        $user_data = $user_find->fetch_assoc();
        $user_id = $user_data['id'];
        error_log("Found user by email: $user_id");
    }
}

if ($user_id == 0) {
    $_SESSION['error'] = "User identification failed. Please contact support.";
    error_log("User identification failed - user_id: $user_id, email: $email");
    header("Location: login.php");
    exit();
}

$service_code = strtoupper(substr(md5($user_id . $transaction_id), 0, 8));

// Check if already paid
$check_paid = $conn->query("SELECT service_fee_paid FROM users WHERE id = $user_id")->fetch_assoc();
if ($check_paid && $check_paid['service_fee_paid'] == 1) {
    error_log("User $user_id already paid service fee");
    $_SESSION['success'] = "Service fee already paid!";
    
    // Still update session
    $user_data = $conn->query("SELECT id, full_name, email, role FROM users WHERE id = $user_id")->fetch_assoc();
    $_SESSION['user_id'] = $user_data['id'];
    $_SESSION['full_name'] = $user_data['full_name'];
    $_SESSION['email'] = $user_data['email'];
    $_SESSION['role'] = $user_data['role'];
    $_SESSION['service_fee_paid'] = 1;
    
    // Check for pending occupant and update its status
    if (isset($_SESSION['pending_occupant_id'])) {
        $occupant_id = $_SESSION['pending_occupant_id'];
        $conn->query("UPDATE occupants SET receipt_uploaded = 1, receipt_approved = 1, status = 'active' WHERE id = $occupant_id");
        unset($_SESSION['pending_occupant_id']);
    }
    
    header("Location: student_dashboard.php");
    exit();
}

// Update user - mark service fee as paid
$update_sql = "UPDATE users SET 
    service_fee_paid = 1, 
    service_fee_paid_date = NOW(), 
    service_fee_transaction_id = ?, 
    service_fee_code = ? 
    WHERE id = ?";
$stmt = $conn->prepare($update_sql);
if (!$stmt) {
    $_SESSION['error'] = "Database error: " . $conn->error;
    error_log("Prepare error: " . $conn->error);
    header("Location: pay_service_fee.php");
    exit();
}
$stmt->bind_param("ssi", $transaction_id, $service_code, $user_id);
$stmt->execute();
$stmt->close();

error_log("Updated user $user_id with service_fee_paid = 1");

// Insert payment record
$insert_payment = $conn->query("INSERT INTO service_fee_payments (user_id, amount, transaction_id, payment_date, status) 
    VALUES ($user_id, $amount, '$transaction_id', NOW(), 'completed')");

if (!$insert_payment) {
    error_log("Failed to insert payment record: " . $conn->error);
}

// CRITICAL: Update any pending occupants for this user
$update_occupants = $conn->query("
    UPDATE occupants 
    SET receipt_uploaded = 1, 
        receipt_approved = 1, 
        status = 'active',
        room_fee_paid = 1,
        room_fee_balance = 0,
        payment_status = 'paid'
    WHERE user_id = $user_id AND status IN ('pending', 'cancelled', 'rejected')
");

error_log("Updated occupants: " . $conn->affected_rows . " rows affected");

// If there's a pending occupant in session, update it specifically
if (isset($_SESSION['pending_occupant_id'])) {
    $occupant_id = $_SESSION['pending_occupant_id'];
    $conn->query("UPDATE occupants SET receipt_uploaded = 1, receipt_approved = 1, status = 'active', room_fee_paid = 1, room_fee_balance = 0, payment_status = 'paid' WHERE id = $occupant_id");
    error_log("Updated specific occupant $occupant_id");
    unset($_SESSION['pending_occupant_id']);
}

// Get user data for session
$user_data = $conn->query("SELECT id, full_name, email, role FROM users WHERE id = $user_id")->fetch_assoc();

if (!$user_data) {
    $_SESSION['error'] = "User data not found.";
    error_log("User data not found for ID: $user_id");
    header("Location: login.php");
    exit();
}

// Set all session variables
$_SESSION['user_id'] = $user_data['id'];
$_SESSION['full_name'] = $user_data['full_name'];
$_SESSION['email'] = $user_data['email'];
$_SESSION['role'] = $user_data['role'];
$_SESSION['service_fee_paid'] = 1;
$_SESSION['service_fee_code'] = $service_code;
$_SESSION['success'] = "Service fee paid successfully! Your code is: $service_code";

error_log("Session set successfully");

// Check for redirect after payment
if (isset($_SESSION['redirect_after_payment']) && is_array($_SESSION['redirect_after_payment'])) {
    $room_id = $_SESSION['redirect_after_payment']['room_id'] ?? 0;
    $hostel_id = $_SESSION['redirect_after_payment']['hostel_id'] ?? 0;
    unset($_SESSION['redirect_after_payment']);
    
    if ($room_id > 0 && $hostel_id > 0) {
        error_log("Redirecting to book_room.php?room_id=$room_id&hostel_id=$hostel_id");
        header("Location: book_room.php?room_id=$room_id&hostel_id=$hostel_id");
        exit();
    }
}

// Redirect to dashboard based on role
if ($user_data['role'] == 'student') {
    error_log("Redirecting to student_dashboard.php");
    header("Location: student_dashboard.php");
} elseif ($user_data['role'] == 'landlord') {
    header("Location: landlord_dashboard.php");
} elseif ($user_data['role'] == 'admin') {
    header("Location: admin_dashboard.php");
} else {
    header("Location: index.php");
}
exit();
?>