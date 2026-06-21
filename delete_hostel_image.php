<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

include 'config.php';

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hostel_id'], $_POST['image_url'])) {
    $hostel_id = (int)$_POST['hostel_id'];
    $image_to_delete = $_POST['image_url'];
    
    // Get current images
    $result = $conn->query("SELECT images FROM hostels WHERE id = $hostel_id");
    if ($row = $result->fetch_assoc()) {
        $images = json_decode($row['images'], true);
        if (!is_array($images)) $images = [];
        
        // Remove the image from array if it exists
        if (($key = array_search($image_to_delete, $images)) !== false) {
            unset($images[$key]);
            // Delete the physical file
            if (file_exists($image_to_delete)) {
                unlink($image_to_delete);
            }
            // Update database
            $new_images = json_encode(array_values($images));
            $stmt = $conn->prepare("UPDATE hostels SET images = ? WHERE id = ?");
            $stmt->bind_param("si", $new_images, $hostel_id);
            if ($stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'Image deleted successfully';
            } else {
                $response['message'] = 'Database update failed';
            }
            $stmt->close();
        } else {
            // Also check if it's the main image_url
            if ($image_to_delete === 'main' && !empty($row['image_url'])) {
                $main_img = $row['image_url'];
                if (file_exists($main_img)) unlink($main_img);
                $conn->query("UPDATE hostels SET image_url = NULL WHERE id = $hostel_id");
                $response['success'] = true;
                $response['message'] = 'Main image deleted';
            } else {
                $response['message'] = 'Image not found in hostel gallery';
            }
        }
    } else {
        $response['message'] = 'Hostel not found';
    }
} else {
    $response['message'] = 'Invalid request';
}

header('Content-Type: application/json');
echo json_encode($response);