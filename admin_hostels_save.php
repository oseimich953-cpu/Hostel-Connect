<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';
require_once 'bank_verification.php';

$bankVerification = new BankVerification();

// Ensure hostels table has allow_half_payment column
$conn->query("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS allow_half_payment TINYINT(1) NOT NULL DEFAULT 0");

function uploadHostelImages($files) {
    $upload_dir = 'uploads/hostels/';
    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
    
    $image_paths = [];
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    if (isset($files['tmp_name']) && is_array($files['tmp_name'])) {
        $file_count = count($files['name']);
        for ($i = 0; $i < $file_count; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed) && $files['size'][$i] <= 5 * 1024 * 1024) {
                    $filename = 'hostel_' . time() . '_' . $i . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    $filepath = 'uploads/hostels/' . $filename;
                    if (move_uploaded_file($files['tmp_name'][$i], $filepath)) {
                        $image_paths[] = $filepath;
                    }
                }
            }
        }
    }
    return $image_paths;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_hostel'])) {
    // Get and sanitize inputs
    $name = trim($_POST['name'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $price_per_year = floatval($_POST['price_per_year'] ?? 0);
    $total_rooms = intval($_POST['total_rooms'] ?? 0);
    $available_rooms = intval($_POST['available_rooms'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $amenities = trim($_POST['amenities'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $bank_code = trim($_POST['bank_code'] ?? '');
    $bank_account = trim($_POST['bank_account'] ?? '');
    $account_name = trim($_POST['account_name'] ?? '');
    $bank_verified = intval($_POST['bank_verified'] ?? 0);
    $latitude = !empty($_POST['latitude']) ? floatval($_POST['latitude']) : null;
    $longitude = !empty($_POST['longitude']) ? floatval($_POST['longitude']) : null;
    $landlord_id = !empty($_POST['landlord_id']) ? intval($_POST['landlord_id']) : null;
    $allow_half_payment = isset($_POST['allow_half_payment']) ? 1 : 0;
    
    $banks_list = $bankVerification->getBanks();
    $bank_name = isset($banks_list[$bank_code]) ? $banks_list[$bank_code]['name'] : null;
    
    // Validation
    $errors = [];
    if (empty($name)) $errors[] = "Hostel name is required.";
    if (empty($location)) $errors[] = "Location is required.";
    if (empty($city)) $errors[] = "City is required.";
    if ($price_per_year <= 0) $errors[] = "Valid price per year is required.";
    if ($total_rooms <= 0) $errors[] = "Total rooms must be greater than 0.";
    if ($available_rooms < 0 || $available_rooms > $total_rooms) $errors[] = "Available rooms must be between 0 and total rooms.";
    if (empty($description)) $errors[] = "Description is required.";
    
    if (!empty($bank_account) && (strlen($bank_account) < 10 || strlen($bank_account) > 14)) {
        $errors[] = "Bank account number must be between 10 and 14 digits.";
    }
    
    if (!empty($errors)) {
        header("Location: admin_hostels.php?error=" . urlencode(implode(" ", $errors)));
        exit();
    }
    
    // Check duplicate hostel name
    $check = $conn->prepare("SELECT id FROM hostels WHERE name = ?");
    $check->bind_param("s", $name);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        header("Location: admin_hostels.php?error=" . urlencode("A hostel with the name '{$name}' already exists. Please use a different name."));
        $check->close();
        exit();
    }
    $check->close();
    
    // Handle image uploads
    $image_url = null;
    $images_json = null;
    if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
        $uploaded = uploadHostelImages($_FILES['images']);
        if (!empty($uploaded)) {
            $images_json = json_encode($uploaded);
            $image_url = $uploaded[0];
        }
    }
    
    // Convert amenities to JSON
    $amenities_json = null;
    if (!empty($amenities)) {
        $amenities_array = array_map('trim', explode(',', $amenities));
        $amenities_json = json_encode($amenities_array);
    }
    
    $status = 'active';
    $is_available = 1;
    $is_active = 1;
    
    // Get existing columns to avoid errors
    $columns_result = $conn->query("SHOW COLUMNS FROM hostels");
    $existing = [];
    while ($row = $columns_result->fetch_assoc()) {
        $existing[] = $row['Field'];
    }
    
    // Build query parts
    $fields = [];
    $placeholders = [];
    $types = '';
    $params = [];
    
    // Core required fields
    $core_fields = ['name', 'location', 'city', 'description', 'total_rooms', 'available_rooms', 'price_per_year', 'status', 'is_available', 'is_active', 'allow_half_payment'];
    foreach ($core_fields as $field) {
        if (in_array($field, $existing)) {
            $fields[] = $field;
            $placeholders[] = '?';
            // Add corresponding variable
            switch ($field) {
                case 'name': $val = $name; break;
                case 'location': $val = $location; break;
                case 'city': $val = $city; break;
                case 'description': $val = $description; break;
                case 'total_rooms': $val = $total_rooms; break;
                case 'available_rooms': $val = $available_rooms; break;
                case 'price_per_year': $val = $price_per_year; break;
                case 'status': $val = $status; break;
                case 'is_available': $val = $is_available; break;
                case 'is_active': $val = $is_active; break;
                case 'allow_half_payment': $val = $allow_half_payment; break;
                default: $val = null;
            }
            $params[] = $val;
            $types .= is_int($val) ? 'i' : (is_float($val) ? 'd' : 's');
        }
    }
    
    // Optional fields (only if column exists)
    $optional_fields = [
        'landlord_id' => $landlord_id,
        'contact_person' => $contact_person,
        'contact_phone' => $contact_phone,
        'amenities' => $amenities_json,
        'images' => $images_json,
        'image_url' => $image_url,
        'latitude' => $latitude,
        'longitude' => $longitude,
        'bank_code' => $bank_code,
        'bank_name' => $bank_name,
        'bank_account' => $bank_account,
        'account_name' => $account_name,
        'bank_verified' => $bank_verified
    ];
    
    foreach ($optional_fields as $field => $value) {
        if (in_array($field, $existing) && $value !== null && $value !== '') {
            $fields[] = $field;
            $placeholders[] = '?';
            $params[] = $value;
            $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
        }
    }
    
    // Add created_at if exists
    if (in_array('created_at', $existing)) {
        $fields[] = 'created_at';
        $placeholders[] = 'NOW()';
        // No param or type for NOW()
    }
    
    // Build final query
    $sql = "INSERT INTO hostels (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
    $sql = str_replace("'NOW()'", "NOW()", $sql); // ensure NOW() is not quoted
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        header("Location: admin_hostels.php?error=" . urlencode("Prepare failed: " . $conn->error));
        exit();
    }
    
    // Bind parameters only if there are any
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if ($stmt->execute()) {
        $hostel_id = $stmt->insert_id;
        
        // Create rooms if total_rooms > 0
        if ($total_rooms > 0) {
            $room_stmt = $conn->prepare("INSERT INTO rooms (hostel_id, room_number, room_type, capacity, price_per_year, status, is_available) VALUES (?, ?, ?, ?, ?, 'available', 1)");
            for ($i = 1; $i <= $total_rooms; $i++) {
                $room_number = (string)$i;
                $room_type = 'single';
                $capacity = 1;
                $room_price = $price_per_year;
                $room_stmt->bind_param("issid", $hostel_id, $room_number, $room_type, $capacity, $room_price);
                $room_stmt->execute();
            }
            $room_stmt->close();
        }
        
        header("Location: admin_hostels.php?success=added");
        exit();
    } else {
        $error_msg = $stmt->error;
        if (strpos($error_msg, 'Duplicate entry') !== false) {
            $error_msg = "A hostel with the name '{$name}' already exists.";
        }
        header("Location: admin_hostels.php?error=" . urlencode("Database error: " . $error_msg));
        exit();
    }
    $stmt->close();
}

header("Location: admin_hostels.php");
exit();
?>