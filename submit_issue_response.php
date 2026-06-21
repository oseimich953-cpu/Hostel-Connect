<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

include 'config.php';

$data = json_decode(file_get_contents('php://input'), true);
$issue_id = (int)$data['issue_id'];
$message = trim($data['message']);
$sender_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];
$sender_type = ($role === 'landlord') ? 'landlord' : 'student';

if (empty($message)) {
    echo json_encode(['success' => false, 'error' => 'Message cannot be empty']);
    exit();
}

// Verify user has access to this issue
if ($role === 'landlord') {
    $check = $conn->query("
        SELECT i.id, i.user_id as student_id, i.title 
        FROM issues i
        JOIN occupants o ON i.occupant_id = o.id
        JOIN landlord_accounts l ON o.hostel_id = l.hostel_id
        WHERE i.id = $issue_id AND l.id = $sender_id
    ");
} else {
    $check = $conn->query("
        SELECT id, user_id as student_id, title 
        FROM issues 
        WHERE id = $issue_id AND user_id = $sender_id
    ");
}

if (!$check || $check->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit();
}

$issue = $check->fetch_assoc();
$student_id = $issue['student_id'];
$issue_title = $issue['title'];

// Escape message for database
$message_escaped = $conn->real_escape_string($message);

// Insert response
$insert = $conn->query("
    INSERT INTO issue_responses (issue_id, sender_id, sender_type, message, created_at) 
    VALUES ($issue_id, $sender_id, '$sender_type', '$message_escaped', NOW())
");

if (!$insert) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    exit();
}

// Update issue status to 'in_progress' if it was 'open'
$conn->query("UPDATE issues SET status = 'in_progress', updated_at = NOW() WHERE id = $issue_id AND status = 'open'");

// Create notification for the other party
$notif_title = "New Response to: " . substr($issue_title, 0, 50);
$notif_message = substr($message, 0, 200);

if ($role === 'landlord') {
    // Notify student
    $conn->query("
        INSERT INTO notifications (user_id, title, message, type, created_at) 
        VALUES ($student_id, '$notif_title', '$notif_message', 'info', NOW())
    ");
} else {
    // Notify landlord - get landlord ID
    $landlord_result = $conn->query("
        SELECT l.id FROM landlord_accounts l
        JOIN hostels h ON l.hostel_id = h.id
        JOIN issues i ON i.hostel_id = h.id
        WHERE i.id = $issue_id LIMIT 1
    ");
    
    if ($landlord_result && $landlord = $landlord_result->fetch_assoc()) {
        $conn->query("
            INSERT INTO notifications (user_id, title, message, type, created_at) 
            VALUES ({$landlord['id']}, '$notif_title', '$notif_message', 'info', NOW())
        ");
    }
}

echo json_encode(['success' => true]);
?>