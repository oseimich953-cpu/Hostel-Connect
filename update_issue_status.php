<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

include 'config.php';

$data = json_decode(file_get_contents('php://input'), true);
$issue_id = (int)$data['issue_id'];
$status = $conn->real_escape_string($data['status']);
$landlord_id = (int)$_SESSION['user_id'];

// Verify landlord has access to this issue
$check = $conn->query("
    SELECT i.id, i.user_id as student_id, i.title 
    FROM issues i
    JOIN occupants o ON i.occupant_id = o.id
    JOIN landlord_accounts l ON o.hostel_id = l.hostel_id
    WHERE i.id = $issue_id AND l.id = $landlord_id
");

if (!$check || $check->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit();
}

$issue = $check->fetch_assoc();
$student_id = $issue['student_id'];
$issue_title = $issue['title'];

// Update status
$update = $conn->query("
    UPDATE issues 
    SET status = '$status', updated_at = NOW() 
    WHERE id = $issue_id
");

if (!$update) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    exit();
}

// Create notification for student
$status_display = ucfirst(str_replace('_', ' ', $status));
$notif_title = "Issue Status Updated: " . substr($issue_title, 0, 50);
$notif_message = "Your issue status has been updated to: $status_display";

$conn->query("
    INSERT INTO notifications (user_id, title, message, type, created_at) 
    VALUES ($student_id, '$notif_title', '$notif_message', 'info', NOW())
");

echo json_encode(['success' => true]);
?>