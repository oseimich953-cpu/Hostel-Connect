<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

include 'config.php';

$occupant_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$landlord_id = $_SESSION['user_id'];

if (!$occupant_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid occupant ID']);
    exit();
}

// Verify this occupant belongs to landlord's hostel
$verify_stmt = $conn->prepare("
    SELECT o.id, o.hostel_id 
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN landlord_accounts la ON h.id = la.hostel_id
    WHERE o.id = ? AND la.id = ?
");
$verify_stmt->bind_param("ii", $occupant_id, $landlord_id);
$verify_stmt->execute();
$verify_result = $verify_stmt->get_result();
if ($verify_result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}
$verify_stmt->close();

// Get occupant details with payment information
$stmt = $conn->prepare("
    SELECT 
        o.id,
        o.user_id,
        o.room_id,
        o.room_fee_amount,
        o.room_fee_balance,
        o.payment_status,
        o.check_in_date,
        o.status,
        o.created_at as registered_date,
        u.full_name,
        u.email,
        u.phone,
        u.profile_image,
        r.room_number,
        r.room_type,
        h.name as hostel_name
    FROM occupants o
    JOIN users u ON o.user_id = u.id
    JOIN rooms r ON o.room_id = r.id
    JOIN hostels h ON o.hostel_id = h.id
    WHERE o.id = ?
");
$stmt->bind_param("i", $occupant_id);
$stmt->execute();
$occupant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$occupant) {
    echo json_encode(['success' => false, 'message' => 'Occupant not found']);
    exit();
}

// Get payment history from room_payments (approved payments)
$payments = [];
$pay_stmt = $conn->prepare("
    SELECT 
        DATE(payment_date) as payment_date,
        amount,
        recorded_by_name as recorded_by,
        status,
        created_at,
        NULL as transaction_reference,
        'room_payment' as source
    FROM room_payments 
    WHERE occupant_id = ? AND status = 'approved'
    ORDER BY payment_date DESC
");
$pay_stmt->bind_param("i", $occupant_id);
$pay_stmt->execute();
$pay_result = $pay_stmt->get_result();
while ($row = $pay_result->fetch_assoc()) {
    $payments[] = $row;
}
$pay_stmt->close();

// Also get receipt uploads that were approved
$receipt_stmt = $conn->prepare("
    SELECT 
        payment_date,
        amount,
        payment_method,
        transaction_reference,
        status,
        uploaded_at,
        'receipt' as source
    FROM receipt_uploads 
    WHERE occupant_id = ? AND status = 'approved'
    ORDER BY payment_date DESC
");
$receipt_stmt->bind_param("i", $occupant_id);
$receipt_stmt->execute();
$receipt_result = $receipt_stmt->get_result();
while ($row = $receipt_result->fetch_assoc()) {
    // Check if this payment already exists in room_payments
    $exists = false;
    foreach ($payments as $p) {
        if (abs($p['amount'] - $row['amount']) < 0.01 && 
            date('Y-m-d', strtotime($p['payment_date'])) == date('Y-m-d', strtotime($row['payment_date']))) {
            $exists = true;
            break;
        }
    }
    if (!$exists) {
        $payments[] = [
            'payment_date' => $row['payment_date'],
            'amount' => $row['amount'],
            'recorded_by' => $row['payment_method'] ?? 'Student',
            'status' => $row['status'],
            'transaction_reference' => $row['transaction_reference'] ?? 'N/A',
            'source' => 'receipt'
        ];
    }
}
$receipt_stmt->close();

// Sort payments by date (newest first)
usort($payments, function($a, $b) {
    return strtotime($b['payment_date']) - strtotime($a['payment_date']);
});

// Calculate totals
$balance = floatval($occupant['room_fee_balance']);
$total_fee = floatval($occupant['room_fee_amount']);
$total_paid = $total_fee - $balance;

// Determine payment status label
if ($balance <= 0) {
    $payment_status_label = '<span class="badge-paid"><i class="fas fa-check-circle"></i> Fully Paid</span>';
    $payment_status_class = 'paid';
} elseif ($occupant['payment_status'] == 'partial') {
    $payment_status_label = '<span class="badge-partial"><i class="fas fa-chart-line"></i> Partial Payment</span>';
    $payment_status_class = 'partial';
} else {
    $payment_status_label = '<span class="badge-owing"><i class="fas fa-times-circle"></i> Owing</span>';
    $payment_status_class = 'owing';
}

// Prepare response with HTML formatted content for better display
$response = [
    'success' => true,
    'full_name' => $occupant['full_name'],
    'email' => $occupant['email'],
    'phone' => $occupant['phone'],
    'profile_image' => (!empty($occupant['profile_image']) && file_exists($occupant['profile_image'])) ? $occupant['profile_image'] : null,
    'registered_date' => date('M d, Y', strtotime($occupant['registered_date'])),
    'room_number' => $occupant['room_number'],
    'room_type' => ucfirst(str_replace('_', ' ', $occupant['room_type'])),
    'check_in_date' => date('M d, Y', strtotime($occupant['check_in_date'])),
    'room_fee_amount' => $total_fee,
    'room_fee_balance' => $balance,
    'total_paid' => $total_paid,
    'payment_status_label' => $payment_status_label,
    'payment_status_class' => $payment_status_class,
    'payment_history' => $payments
];

echo json_encode($response);
?>