<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

include 'config.php';

$user_id = $_SESSION['user_id'];
$occupant_id = isset($_POST['occupant_id']) ? (int)$_POST['occupant_id'] : 0;
$room_id = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;

if (!$occupant_id || !$room_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

// Verify the occupant belongs to this user and is pending with no receipt uploaded
$check_stmt = $conn->prepare("
    SELECT id, status, receipt_uploaded 
    FROM occupants 
    WHERE id = ? AND user_id = ? AND status = 'pending' AND receipt_uploaded = 0
");
$check_stmt->bind_param("ii", $occupant_id, $user_id);
$check_stmt->execute();
$occupant = $check_stmt->get_result()->fetch_assoc();
$check_stmt->close();

if (!$occupant) {
    echo json_encode(['success' => false, 'message' => 'Booking cannot be cancelled (already processed or has receipt)']);
    exit();
}

// Update occupant status to cancelled
$update_stmt = $conn->prepare("UPDATE occupants SET status = 'cancelled' WHERE id = ?");
$update_stmt->bind_param("i", $occupant_id);
$update_stmt->execute();
$update_stmt->close();

// Decrease pending bookings count for the room
$update_room = $conn->prepare("UPDATE rooms SET pending_bookings = GREATEST(pending_bookings - 1, 0) WHERE id = ?");
$update_room->bind_param("i", $room_id);
$update_room->execute();
$update_room->close();

// Release any booking lock (optional, but good practice)
$conn->query("DELETE FROM booking_locks WHERE room_id = $room_id AND user_id = $user_id");

echo json_encode(['success' => true, 'message' => 'Booking cancelled successfully. You can now book another room.']);
?>