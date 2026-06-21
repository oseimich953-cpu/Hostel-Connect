<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

include 'config.php';

$issue_id = (int)$_GET['issue_id'];
$role = $_SESSION['role'];

// Verify user has access to this issue
if ($role === 'landlord') {
    $check = $conn->query("
        SELECT i.id FROM issues i
        JOIN occupants o ON i.occupant_id = o.id
        JOIN landlord_accounts l ON o.hostel_id = l.hostel_id
        WHERE i.id = $issue_id AND l.id = " . (int)$_SESSION['user_id']
    );
} elseif ($role === 'student') {
    $check = $conn->query("
        SELECT id FROM issues 
        WHERE id = $issue_id AND user_id = " . (int)$_SESSION['user_id']
    );
} else {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

if (!$check || $check->num_rows === 0) {
    echo json_encode(['error' => 'Access denied']);
    exit();
}

$responses = $conn->query("
    SELECT ir.*, 
           CASE 
               WHEN ir.sender_type = 'landlord' THEN 'landlord'
               ELSE 'student'
           END as sender_type,
           CASE 
               WHEN ir.sender_type = 'landlord' THEN (SELECT full_name FROM landlord_accounts WHERE id = ir.sender_id)
               ELSE (SELECT full_name FROM users WHERE id = ir.sender_id)
           END as sender_name
    FROM issue_responses ir
    WHERE ir.issue_id = $issue_id
    ORDER BY ir.created_at ASC
");

$data = [];
if ($responses) {
    while ($row = $responses->fetch_assoc()) {
        $data[] = [
            'id' => $row['id'],
            'message' => nl2br(htmlspecialchars($row['message'])),
            'created_at' => date('M j, Y g:i A', strtotime($row['created_at'])),
            'sender_type' => $row['sender_type'],
            'sender_name' => htmlspecialchars($row['sender_name'] ?? 'Unknown')
        ];
    }
}

echo json_encode($data);
?>