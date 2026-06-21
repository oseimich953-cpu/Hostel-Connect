<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

/**
 * Execute a prepared statement with automatic parameter binding
 * 
 * @param mysqli $conn Database connection
 * @param string $sql SQL query with placeholders
 * @param array $params Array of parameters to bind
 * @return mysqli_stmt|false Returns statement on success, false on failure
 */
function executePreparedStatement($conn, $sql, $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    
    if (!empty($params)) {
        $types = '';
        $bindParams = [];
        
        foreach ($params as $param) {
            if (is_int($param)) {
                $types .= 'i';
            } elseif (is_float($param) || is_double($param)) {
                $types .= 'd';
            } elseif (is_string($param)) {
                $types .= 's';
            } else {
                $types .= 's';
            }
            $bindParams[] = $param;
        }
        
        array_unshift($bindParams, $types);
        call_user_func_array([$stmt, 'bind_param'], $bindParams);
    }
    
    return $stmt;
}

/**
 * Execute a query and return results safely
 */
function executeQuery($conn, $sql, $params = []) {
    $stmt = executePreparedStatement($conn, $sql, $params);
    if ($stmt && $stmt->execute()) {
        return $stmt->get_result();
    }
    return false;
}

$hostel_id = (int)$_GET['hostel_id'];
$message = '';
$error = '';
$edit_room = null;

// Get hostel info
$hostel = $conn->query("SELECT * FROM hostels WHERE id = $hostel_id")->fetch_assoc();
if (!$hostel) {
    header("Location: admin_hostels.php");
    exit();
}

// Function to ensure rooms table has all required columns
function ensureRoomsTableColumns($conn) {
    $columns_to_add = [];
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'is_available'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN is_available TINYINT(1) DEFAULT 1";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'image_url'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN image_url VARCHAR(500) DEFAULT NULL";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'bed_size'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN bed_size VARCHAR(50) DEFAULT 'single'";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'floor_level'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN floor_level VARCHAR(50) DEFAULT 'ground'";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'room_size'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN room_size INT DEFAULT NULL";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'view_type'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN view_type VARCHAR(50) DEFAULT NULL";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'has_window'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN has_window TINYINT(1) DEFAULT 0";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'has_ac'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN has_ac TINYINT(1) DEFAULT 0";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'has_heater'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN has_heater TINYINT(1) DEFAULT 0";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'has_attached_bath'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN has_attached_bath TINYINT(1) DEFAULT 0";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'has_balcony'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN has_balcony TINYINT(1) DEFAULT 0";
    }
    
    $check = $conn->query("SHOW COLUMNS FROM rooms LIKE 'features'");
    if ($check->num_rows == 0) {
        $columns_to_add[] = "ADD COLUMN features TEXT DEFAULT NULL";
    }
    
    foreach ($columns_to_add as $sql) {
        $alter_sql = "ALTER TABLE rooms $sql";
        $conn->query($alter_sql);
    }
    
    return count($columns_to_add);
}

$columns_added = ensureRoomsTableColumns($conn);

// Room types - "X in a room" format
$room_types = [
    '1_in_room' => '1 in a room',
    '2_in_room' => '2 in a room',
    '3_in_room' => '3 in a room',
    '4_in_room' => '4 in a room',
    '5_in_room' => '5 in a room',
    '6_in_room' => '6 in a room',
    '8_in_room' => '8 in a room',
    '10_in_room' => '10 in a room'
];

function getRoomTypeDisplay($room_type, $room_types) {
    if (isset($room_types[$room_type])) {
        return $room_types[$room_type];
    }
    return ucfirst(str_replace('_', ' ', $room_type));
}

$bed_sizes = [
    'single' => 'Single Bed (90x190cm)',
    'double' => 'Double Bed (140x190cm)',
    'queen' => 'Queen Bed (160x200cm)',
    'king' => 'King Bed (180x200cm)',
    'bunk' => 'Bunk Bed'
];

$floor_levels = [
    'ground' => 'Ground Floor',
    'first' => 'First Floor',
    'second' => 'Second Floor',
    'third' => 'Third Floor',
    'fourth' => 'Fourth Floor',
    'fifth' => 'Fifth Floor',
    'basement' => 'Basement'
];

$view_types = [
    'city' => 'City View',
    'garden' => 'Garden View',
    'pool' => 'Pool View',
    'mountain' => 'Mountain View',
    'courtyard' => 'Courtyard View',
    'street' => 'Street View'
];

// Room features
$room_features = [
    'Comfort & Convenience' => [
        'Air Conditioning' => 'fas fa-wind',
        'Heating' => 'fas fa-fire',
        'Ceiling Fan' => 'fas fa-fan',
        'Blackout Curtains' => 'fas fa-moon',
        'Soundproof' => 'fas fa-volume-mute',
    ],
    'Bathroom' => [
        'Private Bathroom' => 'fas fa-toilet',
        'Shared Bathroom' => 'fas fa-users',
        'Hot Water' => 'fas fa-hot-tub',
        'Bathtub' => 'fas fa-bath',
    ],
    'Furniture' => [
        'Desk' => 'fas fa-chair',
        'Wardrobe' => 'fas fa-tshirt',
        'Dressing Table' => 'fas fa-female',
        'Sofa' => 'fas fa-couch',
        'Nightstand' => 'fas fa-bed',
    ],
    'Electronics' => [
        'TV' => 'fas fa-tv',
        'Mini Fridge' => 'fas fa-ice-cream',
        'Study Lamp' => 'fas fa-lightbulb',
    ],
    'Study & Work' => [
        'Study Table' => 'fas fa-book',
        'Bookshelf' => 'fas fa-book-open',
        'Reading Light' => 'fas fa-lightbulb',
        'Power Outlets' => 'fas fa-plug',
        'High Speed Internet' => 'fas fa-wifi',
    ],
    'Safety & Security' => [
        '24/7 Security' => 'fas fa-shield-alt',
        'CCTV' => 'fas fa-video',
        'Smoke Detector' => 'fas fa-smog',
        'Fire Extinguisher' => 'fas fa-fire-extinguisher',
        'Electronic Lock' => 'fas fa-door-closed',
    ],
    'Services' => [
        'Free WiFi' => 'fas fa-wifi',
        'Laundry Service' => 'fas fa-tshirt',
        'Housekeeping' => 'fas fa-broom',
        'Room Service' => 'fas fa-concierge-bell',
    ],
];

// Handle delete room
if (isset($_GET['delete_room'])) {
    $room_id = (int)$_GET['delete_room'];
    
    $img_result = $conn->query("SELECT image_url FROM rooms WHERE id = $room_id");
    if ($img = $img_result->fetch_assoc()) {
        if ($img['image_url'] && file_exists($img['image_url'])) {
            unlink($img['image_url']);
        }
    }
    
    $stmt = $conn->prepare("DELETE FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $room_id);
    if ($stmt->execute()) {
        $_SESSION['success'] = "Room deleted successfully!";
        $conn->query("UPDATE hostels SET total_rooms = (SELECT COUNT(*) FROM rooms WHERE hostel_id = $hostel_id) WHERE id = $hostel_id");
        header("Location: admin_rooms.php?hostel_id=$hostel_id");
        exit();
    } else {
        $error = "Error deleting room.";
    }
    $stmt->close();
}

// Handle edit room
if (isset($_GET['edit_room'])) {
    $room_id = (int)$_GET['edit_room'];
    $edit_result = $conn->query("SELECT * FROM rooms WHERE id = $room_id");
    $edit_room = $edit_result->fetch_assoc();
}

function roomNumberExists($conn, $hostel_id, $room_number, $exclude_id = null) {
    if ($exclude_id) {
        $sql = "SELECT id FROM rooms WHERE hostel_id = ? AND room_number = ? AND id != ?";
        $result = executeQuery($conn, $sql, [$hostel_id, $room_number, $exclude_id]);
    } else {
        $sql = "SELECT id FROM rooms WHERE hostel_id = ? AND room_number = ?";
        $result = executeQuery($conn, $sql, [$hostel_id, $room_number]);
    }
    return $result && $result->num_rows > 0;
}

// Handle add/edit room
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    function uploadRoomImage($file, $hostel_id) {
        $target_dir = "uploads/rooms/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        
        if (!in_array($file_extension, $allowed_extensions)) {
            return ['error' => 'Invalid file type. Only JPG, PNG, WebP, GIF allowed.'];
        }
        
        if ($file['size'] > 5 * 1024 * 1024) {
            return ['error' => 'File too large. Max 5MB.'];
        }
        
        $filename = 'room_' . $hostel_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $file_extension;
        $filepath = $target_dir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => $filepath];
        }
        return ['error' => 'Failed to upload image.'];
    }
    
    if (isset($_POST['add_room'])) {
        $room_number = trim($_POST['room_number']);
        $room_type = $_POST['room_type'];
        $capacity = (int)$_POST['capacity'];
        $price_per_year = (float)$_POST['price_per_year'];
        $description = '';
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        $bed_size = $_POST['bed_size'] ?? 'single';
        $floor_level = $_POST['floor_level'] ?? 'ground';
        $room_size = !empty($_POST['room_size']) ? (int)$_POST['room_size'] : null;
        $view_type = $_POST['view_type'] ?? null;
        $has_window = isset($_POST['has_window']) ? 1 : 0;
        $has_ac = isset($_POST['has_ac']) ? 1 : 0;
        $has_heater = isset($_POST['has_heater']) ? 1 : 0;
        $has_attached_bath = isset($_POST['has_attached_bath']) ? 1 : 0;
        $has_balcony = isset($_POST['has_balcony']) ? 1 : 0;
        
        $features = isset($_POST['features']) ? implode(',', $_POST['features']) : '';
        
        if (roomNumberExists($conn, $hostel_id, $room_number)) {
            $error = "Room number '$room_number' already exists in this hostel.";
        } else {
            $image_url = null;
            if (isset($_FILES['room_image']) && $_FILES['room_image']['error'] === UPLOAD_ERR_OK) {
                $upload_result = uploadRoomImage($_FILES['room_image'], $hostel_id);
                if (isset($upload_result['success'])) {
                    $image_url = $upload_result['success'];
                } else if (isset($upload_result['error'])) {
                    $error = $upload_result['error'];
                }
            }
            
            if (empty($error)) {
                $sql = "INSERT INTO rooms (hostel_id, room_number, room_type, capacity, price_per_year, description, image_url, is_available, bed_size, floor_level, room_size, view_type, has_window, has_ac, has_heater, has_attached_bath, has_balcony, features) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $params = [
                    $hostel_id, $room_number, $room_type, $capacity, $price_per_year, 
                    $description, $image_url, $is_available, $bed_size, $floor_level, 
                    $room_size, $view_type, $has_window, $has_ac, $has_heater, 
                    $has_attached_bath, $has_balcony, $features
                ];
                
                $stmt = executePreparedStatement($conn, $sql, $params);
                
                if ($stmt && $stmt->execute()) {
                    $_SESSION['success'] = "Room '$room_number' added successfully!";
                    $conn->query("UPDATE hostels SET total_rooms = (SELECT COUNT(*) FROM rooms WHERE hostel_id = $hostel_id) WHERE id = $hostel_id");
                    header("Location: admin_rooms.php?hostel_id=$hostel_id");
                    exit();
                } else {
                    $error = "Error adding room: " . ($stmt ? $stmt->error : "Statement preparation failed");
                }
                if ($stmt) $stmt->close();
            }
        }
    }
    
    if (isset($_POST['edit_room'])) {
        $room_id = (int)$_POST['room_id'];
        $room_number = trim($_POST['room_number']);
        $room_type = $_POST['room_type'];
        $capacity = (int)$_POST['capacity'];
        $price_per_year = (float)$_POST['price_per_year'];
        $description = '';
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        $bed_size = $_POST['bed_size'] ?? 'single';
        $floor_level = $_POST['floor_level'] ?? 'ground';
        $room_size = !empty($_POST['room_size']) ? (int)$_POST['room_size'] : null;
        $view_type = $_POST['view_type'] ?? null;
        $has_window = isset($_POST['has_window']) ? 1 : 0;
        $has_ac = isset($_POST['has_ac']) ? 1 : 0;
        $has_heater = isset($_POST['has_heater']) ? 1 : 0;
        $has_attached_bath = isset($_POST['has_attached_bath']) ? 1 : 0;
        $has_balcony = isset($_POST['has_balcony']) ? 1 : 0;
        
        $features = isset($_POST['features']) ? implode(',', $_POST['features']) : '';
        
        if (roomNumberExists($conn, $hostel_id, $room_number, $room_id)) {
            $error = "Room number '$room_number' already exists in this hostel.";
        } else {
            $image_url = null;
            if (isset($_FILES['room_image']) && $_FILES['room_image']['error'] === UPLOAD_ERR_OK) {
                $old_img = $conn->query("SELECT image_url FROM rooms WHERE id = $room_id")->fetch_assoc();
                if ($old_img && $old_img['image_url'] && file_exists($old_img['image_url'])) {
                    unlink($old_img['image_url']);
                }
                $upload_result = uploadRoomImage($_FILES['room_image'], $hostel_id);
                if (isset($upload_result['success'])) {
                    $image_url = $upload_result['success'];
                } else if (isset($upload_result['error'])) {
                    $error = $upload_result['error'];
                }
            }
            
            if (empty($error)) {
                if ($image_url) {
                    $sql = "UPDATE rooms SET 
                        room_number=?, room_type=?, capacity=?, price_per_year=?, description=?, 
                        image_url=?, is_available=?, bed_size=?, floor_level=?, room_size=?, 
                        view_type=?, has_window=?, has_ac=?, has_heater=?, has_attached_bath=?, 
                        has_balcony=?, features=? 
                        WHERE id=?";
                    
                    $params = [
                        $room_number, $room_type, $capacity, $price_per_year, $description,
                        $image_url, $is_available, $bed_size, $floor_level, $room_size,
                        $view_type, $has_window, $has_ac, $has_heater, $has_attached_bath,
                        $has_balcony, $features, $room_id
                    ];
                } else {
                    $sql = "UPDATE rooms SET 
                        room_number=?, room_type=?, capacity=?, price_per_year=?, description=?, 
                        is_available=?, bed_size=?, floor_level=?, room_size=?, view_type=?, 
                        has_window=?, has_ac=?, has_heater=?, has_attached_bath=?, has_balcony=?, 
                        features=? 
                        WHERE id=?";
                    
                    $params = [
                        $room_number, $room_type, $capacity, $price_per_year, $description,
                        $is_available, $bed_size, $floor_level, $room_size, $view_type,
                        $has_window, $has_ac, $has_heater, $has_attached_bath, $has_balcony,
                        $features, $room_id
                    ];
                }
                
                $stmt = executePreparedStatement($conn, $sql, $params);
                
                if ($stmt && $stmt->execute()) {
                    $_SESSION['success'] = "Room '$room_number' updated successfully!";
                    header("Location: admin_rooms.php?hostel_id=$hostel_id");
                    exit();
                } else {
                    $error = "Error updating room: " . ($stmt ? $stmt->error : "Statement preparation failed");
                }
                if ($stmt) $stmt->close();
            }
        }
    }
}

if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}

$rooms = $conn->query("SELECT * FROM rooms WHERE hostel_id = $hostel_id ORDER BY 
                       CASE 
                           WHEN room_number REGEXP '^[0-9]+$' THEN CAST(room_number AS UNSIGNED)
                           ELSE 999999
                       END, room_number");
$room_count = $rooms ? $rooms->num_rows : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Rooms - <?php echo htmlspecialchars($hostel['name']); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --primary-blue-light: #3b82f6;
            --primary-orange: #f97316;
            --primary-orange-light: #fb923c;
            --white: #ffffff;
            --bg-primary: #f8fafc;
            --bg-secondary: #ffffff;
            --text-primary: #1e293b;
            --text-secondary: #475569;
            --border-color: #e2e8f0;
            --card-bg: #ffffff;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --info: #3b82f6;
        }

        [data-theme="dark"] {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --border-color: #334155;
            --card-bg: #1e293b;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.3);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.3);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.3);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            transition: background 0.3s ease, color 0.3s ease;
            min-height: 100vh;
        }

        /* Navbar */
        .navbar-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6, #f97316);
            box-shadow: var(--shadow-sm);
            padding: 0.75rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-brand {
            font-weight: 800;
            font-size: 1.5rem;
            color: white;
        }

        .navbar-brand i {
            color: white;
        }

        .nav-link-custom {
            color: white;
            font-weight: 500;
            border-radius: 50px;
            transition: all 0.3s;
        }

        .nav-link-custom:hover {
            background: rgba(255,255,255,0.2);
            transform: translateY(-2px);
        }

        .theme-toggle {
            background: rgba(255,255,255,0.2);
            border: none;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.3s;
            color: white;
        }

        .theme-toggle:hover {
            background: rgba(255,255,255,0.3);
        }

        /* Main Container */
        .main-container {
            padding: 1.5rem 1rem;
        }

        /* Back Link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-orange);
            text-decoration: none;
            margin-bottom: 1.5rem;
            transition: all 0.3s;
            font-weight: 500;
        }

        .back-link:hover {
            color: var(--primary-blue);
            transform: translateX(-5px);
        }

        /* Cards */
        .card-custom {
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
            margin-bottom: 1.5rem;
            overflow: hidden;
        }

        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1rem 1.25rem;
            color: white;
        }

        .card-header-custom h2 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-body-custom {
            padding: 1.25rem;
        }

        /* Stats */
        .stats-row {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .stat-badge {
            background: var(--bg-primary);
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: 1px solid var(--border-color);
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select {
            padding: 0.6rem 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 0.85rem;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
            outline: none;
        }

        /* Toggle Switch */
        .toggle-switch {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .toggle-switch input {
            width: 20px;
            height: 20px;
            cursor: pointer;
            accent-color: var(--success);
        }

        .toggle-switch span {
            font-weight: 500;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        /* Features Section */
        .features-section {
            background: var(--bg-primary);
            border-radius: 0.75rem;
            padding: 1rem;
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid var(--border-color);
        }

        .features-category {
            margin-bottom: 1rem;
        }

        .features-category h4 {
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
            padding-bottom: 0.25rem;
            border-bottom: 1px solid var(--border-color);
        }

        .checkbox-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 0.5rem;
        }

        .stylish-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.4rem 0.6rem;
            background: var(--card-bg);
            border-radius: 0.5rem;
            cursor: pointer;
            border: 1px solid var(--border-color);
            transition: all 0.3s;
        }

        .stylish-checkbox:hover {
            border-color: var(--primary-orange);
            transform: translateX(3px);
        }

        .stylish-checkbox input {
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: var(--primary-orange);
        }

        .stylish-checkbox span {
            font-size: 0.75rem;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .stylish-checkbox span i {
            width: 18px;
            color: var(--primary-blue-light);
        }

        /* Toggle Group */
        .toggle-group {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 0.5rem;
        }

        /* Rooms Grid */
        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.25rem;
        }

        .room-card {
            background: var(--card-bg);
            border-radius: 1rem;
            overflow: hidden;
            border: 1px solid var(--border-color);
            transition: all 0.3s;
        }

        .room-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .room-image {
            width: 100%;
            height: 180px;
            object-fit: cover;
            background: var(--bg-primary);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .room-image i {
            font-size: 3rem;
            color: var(--text-secondary);
            opacity: 0.5;
        }

        .room-info {
            padding: 1rem;
        }

        .room-number {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .room-type {
            display: inline-block;
            background: var(--bg-primary);
            padding: 0.2rem 0.6rem;
            border-radius: 50px;
            font-size: 0.65rem;
            margin: 0.5rem 0;
            color: var(--text-secondary);
        }

        .room-price {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--success);
            margin: 0.5rem 0;
        }

        .room-features {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 0.5rem 0;
        }

        .feature-badge {
            background: rgba(59,130,246,0.1);
            padding: 0.2rem 0.5rem;
            border-radius: 50px;
            font-size: 0.65rem;
            color: var(--primary-blue-light);
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .room-actions {
            padding: 0.75rem 1rem;
            background: var(--bg-primary);
            display: flex;
            gap: 0.5rem;
            border-top: 1px solid var(--border-color);
        }

        /* Badges */
        .badge-available {
            background: rgba(16,185,129,0.15);
            color: #10b981;
            padding: 0.25rem 0.5rem;
            border-radius: 50px;
            font-size: 0.65rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .badge-unavailable {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
            padding: 0.25rem 0.5rem;
            border-radius: 50px;
            font-size: 0.65rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        /* Buttons */
        .btn-primary-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-weight: 600;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
            color: white;
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-weight: 600;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-danger-custom:hover {
            transform: translateY(-2px);
            color: white;
        }

        .btn-success-custom {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 0.6rem 1rem;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-success-custom:hover {
            transform: translateY(-2px);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 0.75rem;
            border: none;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: #10b981;
            border-left: 3px solid #10b981;
        }

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
            border-left: 3px solid #ef4444;
        }

        .alert-info-custom {
            background: rgba(59,130,246,0.1);
            color: #3b82f6;
            border-left: 3px solid #3b82f6;
        }

        /* Image Preview */
        .image-preview {
            margin-top: 0.5rem;
            max-width: 150px;
            border-radius: 0.5rem;
            border: 1px solid var(--border-color);
        }

        /* Modal */
        .modal-custom {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(5px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal-custom.active { display: flex; }

        .modal-content-custom {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.5rem;
            max-width: 900px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            border: 1px solid var(--border-color);
        }

        .modal-header-custom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--border-color);
        }

        .modal-header-custom h2 {
            font-size: 1.2rem;
            font-weight: 700;
            margin: 0;
        }

        .close-modal {
            cursor: pointer;
            font-size: 1.5rem;
            color: var(--text-secondary);
            transition: color 0.3s;
        }

        .close-modal:hover {
            color: var(--danger);
        }

        /* Toast */
        .toast-container {
            position: fixed;
            top: 70px;
            right: 20px;
            z-index: 1100;
            max-width: 350px;
        }

        .toast-custom {
            background: var(--card-bg);
            border-left: 4px solid var(--success);
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            margin-bottom: 0.5rem;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        /* Room Number Hint */
        .room-number-hint {
            font-size: 0.7rem;
            margin-top: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .room-number-hint.valid { color: var(--success); }
        .room-number-hint.invalid { color: var(--danger); }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .rooms-grid { grid-template-columns: 1fr; }
            .checkbox-grid { grid-template-columns: 1fr; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom" style="max-width: 400px;">
        <div class="modal-header-custom">
            <h2>Confirm Logout</h2>
            <span class="close-modal" onclick="closeLogoutModal()">&times;</span>
        </div>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn-danger-custom" onclick="confirmLogout()">Logout</button>
            <button class="btn-primary-custom" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar-custom navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_hostels.php">
                        <i class="fas fa-building me-1"></i> Hostels
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <!-- Back Link -->
        <a href="admin_hostels.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Hostels
        </a>

        <!-- Page Title -->
        <div class="d-flex align-items-center gap-3 mb-4">
            <i class="fas fa-bed" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">
                Rooms - <?php echo htmlspecialchars($hostel['name']); ?>
            </h1>
        </div>

        <!-- Database Update Alert -->
        <?php if ($columns_added > 0): ?>
            <div class="alert-custom alert-info-custom">
                <i class="fas fa-info-circle fa-lg"></i>
                <div>Database columns have been automatically updated. You can now use all room features.</div>
            </div>
        <?php endif; ?>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert-custom alert-success-custom" id="successMessage">
                <i class="fas fa-check-circle fa-lg"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-custom alert-danger-custom" id="errorMessage">
                <i class="fas fa-exclamation-circle fa-lg"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="stats-row">
            <div class="stat-badge"><i class="fas fa-bed"></i> Total Rooms: <?php echo $room_count; ?></div>
            <div class="stat-badge"><i class="fas fa-check-circle" style="color: var(--success);"></i> Room numbers must be unique per hostel</div>
        </div>

        <!-- Add Room Form -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-plus-circle"></i> Add New Room</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST" enctype="multipart/form-data" id="addRoomForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-hashtag"></i> Room Number <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="room_number" id="room_number" placeholder="e.g., 101, A101, B202" required>
                            <div id="roomNumberHint" class="room-number-hint"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-tag"></i> Room Type <span class="text-danger">*</span></label>
                            <select class="form-select" name="room_type" required>
                                <?php foreach ($room_types as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-users"></i> Capacity <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="capacity" value="1" min="1" max="10" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-money-bill-wave"></i> Price per Year (₵) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="price_per_year" required placeholder="e.g., 3000">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-arrows-alt"></i> Room Size (sq ft)</label>
                            <input type="number" class="form-control" name="room_size" placeholder="e.g., 250">
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-bed"></i> Bed Size</label>
                            <select class="form-select" name="bed_size">
                                <?php foreach ($bed_sizes as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-layer-group"></i> Floor Level</label>
                            <select class="form-select" name="floor_level">
                                <?php foreach ($floor_levels as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-eye"></i> View Type</label>
                            <select class="form-select" name="view_type">
                                <option value="">-- Select View --</option>
                                <?php foreach ($view_types as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label"><i class="fas fa-toggle-on"></i> Room Features</label>
                        <div class="toggle-group">
                            <label class="toggle-switch">
                                <input type="checkbox" name="has_window">
                                <span><i class="fas fa-window-maximize"></i> Window</span>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="has_ac">
                                <span><i class="fas fa-wind"></i> Air Conditioning</span>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="has_heater">
                                <span><i class="fas fa-fire"></i> Heater</span>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="has_attached_bath">
                                <span><i class="fas fa-bath"></i> Attached Bathroom</span>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="has_balcony">
                                <span><i class="fas fa-building"></i> Balcony</span>
                            </label>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label"><i class="fas fa-star"></i> Amenities & Features</label>
                        <div class="features-section">
                            <?php foreach ($room_features as $category => $features): ?>
                                <div class="features-category">
                                    <h4><i class="fas fa-folder-open"></i> <?php echo $category; ?></h4>
                                    <div class="checkbox-grid">
                                        <?php foreach ($features as $feature => $icon): ?>
                                            <label class="stylish-checkbox">
                                                <input type="checkbox" name="features[]" value="<?php echo htmlspecialchars($feature); ?>">
                                                <span><i class="<?php echo $icon; ?>"></i> <?php echo htmlspecialchars($feature); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label"><i class="fas fa-image"></i> Room Image</label>
                        <input type="file" class="form-control" name="room_image" id="room_image" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewImage(this, 'addImagePreview')">
                        <div id="addImagePreview"></div>
                        <small class="text-muted">Recommended: 800x600 pixels, JPG or PNG format, max 5MB</small>
                    </div>

                    <div class="mt-3">
                        <label class="toggle-switch" style="display: inline-flex; background: none; padding: 0;">
                            <input type="checkbox" name="is_available" checked>
                            <span><i class="fas fa-check-circle"></i> Available for booking immediately</span>
                        </label>
                    </div>

                    <button type="submit" name="add_room" class="btn-success-custom mt-3 w-100" id="submitBtn">
                        <i class="fas fa-save me-2"></i> Add Room
                    </button>
                </form>
            </div>
        </div>

        <!-- Rooms List -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-list"></i> Existing Rooms (<?php echo $room_count; ?>)</h2>
            </div>
            <div class="card-body-custom">
                <?php if ($room_count > 0): ?>
                    <div class="rooms-grid">
                        <?php 
                        if ($rooms) $rooms->data_seek(0);
                        while ($room = $rooms->fetch_assoc()): 
                        ?>
                            <div class="room-card">
                                <div class="room-image">
                                    <?php if (!empty($room['image_url']) && file_exists($room['image_url'])): ?>
                                        <img src="<?php echo $room['image_url']; ?>" style="width: 100%; height: 180px; object-fit: cover;">
                                    <?php else: ?>
                                        <i class="fas fa-bed"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="room-info">
                                    <div class="room-number">
                                        Room <?php echo htmlspecialchars($room['room_number']); ?>
                                        <?php if ($room['is_available']): ?>
                                            <span class="badge-available"><i class="fas fa-check"></i> Available</span>
                                        <?php else: ?>
                                            <span class="badge-unavailable"><i class="fas fa-times"></i> Booked</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="room-type"><i class="fas fa-tag"></i> <?php echo getRoomTypeDisplay($room['room_type'], $room_types); ?></div>
                                    <div class="room-price">₵<?php echo number_format($room['price_per_year'], 2); ?> <span class="text-muted">/ year</span></div>
                                    
                                    <?php if (!empty($room['features'])): ?>
                                        <div class="room-features">
                                            <?php 
                                            $features = explode(',', $room['features']);
                                            foreach (array_slice($features, 0, 3) as $feature): 
                                            ?>
                                                <span class="feature-badge"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($feature); ?></span>
                                            <?php endforeach; ?>
                                            <?php if (count($features) > 3): ?>
                                                <span class="feature-badge">+<?php echo count($features) - 3; ?> more</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="room-actions">
                                    <a href="?hostel_id=<?php echo $hostel_id; ?>&edit_room=<?php echo $room['id']; ?>" class="btn-primary-custom" style="padding: 0.35rem 0.7rem; font-size: 0.75rem;">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <a href="?hostel_id=<?php echo $hostel_id; ?>&delete_room=<?php echo $room['id']; ?>" class="btn-danger-custom" style="padding: 0.35rem 0.7rem; font-size: 0.75rem;" onclick="return confirm('Delete room <?php echo htmlspecialchars($room['room_number']); ?>? This action cannot be undone.')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state text-center py-5">
                        <i class="fas fa-bed" style="font-size: 3rem; opacity: 0.5;"></i>
                        <p class="mt-3">No rooms added yet. Click "Add New Room" to get started.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Edit Room Modal -->
<?php if ($edit_room): ?>
<div id="editModal" class="modal-custom active">
    <div class="modal-content-custom">
        <div class="modal-header-custom">
            <h2><i class="fas fa-edit"></i> Edit Room <?php echo htmlspecialchars($edit_room['room_number']); ?></h2>
            <span class="close-modal" onclick="closeModal()">&times;</span>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="room_id" value="<?php echo $edit_room['id']; ?>">
            
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Room Number</label>
                    <input type="text" class="form-control" name="room_number" id="edit_room_number" value="<?php echo htmlspecialchars($edit_room['room_number']); ?>" required>
                    <div id="editRoomNumberHint" class="room-number-hint"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Room Type</label>
                    <select class="form-select" name="room_type" required>
                        <?php foreach ($room_types as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($edit_room['room_type'] ?? '') == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-3 mt-2">
                <div class="col-md-4">
                    <label class="form-label">Capacity</label>
                    <input type="number" class="form-control" name="capacity" value="<?php echo $edit_room['capacity']; ?>" min="1" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Price per Year (₵)</label>
                    <input type="number" step="0.01" class="form-control" name="price_per_year" value="<?php echo $edit_room['price_per_year']; ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Room Size (sq ft)</label>
                    <input type="number" class="form-control" name="room_size" value="<?php echo $edit_room['room_size']; ?>" placeholder="e.g., 250">
                </div>
            </div>

            <div class="row g-3 mt-2">
                <div class="col-md-4">
                    <label class="form-label">Bed Size</label>
                    <select class="form-select" name="bed_size">
                        <?php foreach ($bed_sizes as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($edit_room['bed_size'] ?? 'single') == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Floor Level</label>
                    <select class="form-select" name="floor_level">
                        <?php foreach ($floor_levels as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($edit_room['floor_level'] ?? 'ground') == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">View Type</label>
                    <select class="form-select" name="view_type">
                        <option value="">-- Select View --</option>
                        <?php foreach ($view_types as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo $edit_room['view_type'] == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mt-3">
                <label class="form-label">Room Features</label>
                <div class="toggle-group">
                    <label class="toggle-switch">
                        <input type="checkbox" name="has_window" <?php echo isset($edit_room['has_window']) && $edit_room['has_window'] ? 'checked' : ''; ?>>
                        <span><i class="fas fa-window-maximize"></i> Window</span>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="has_ac" <?php echo isset($edit_room['has_ac']) && $edit_room['has_ac'] ? 'checked' : ''; ?>>
                        <span><i class="fas fa-wind"></i> Air Conditioning</span>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="has_heater" <?php echo isset($edit_room['has_heater']) && $edit_room['has_heater'] ? 'checked' : ''; ?>>
                        <span><i class="fas fa-fire"></i> Heater</span>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="has_attached_bath" <?php echo isset($edit_room['has_attached_bath']) && $edit_room['has_attached_bath'] ? 'checked' : ''; ?>>
                        <span><i class="fas fa-bath"></i> Attached Bathroom</span>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="has_balcony" <?php echo isset($edit_room['has_balcony']) && $edit_room['has_balcony'] ? 'checked' : ''; ?>>
                        <span><i class="fas fa-building"></i> Balcony</span>
                    </label>
                </div>
            </div>

            <div class="mt-3">
                <label class="form-label">Amenities & Features</label>
                <div class="features-section">
                    <?php foreach ($room_features as $category => $features): ?>
                        <div class="features-category">
                            <h4><i class="fas fa-folder-open"></i> <?php echo $category; ?></h4>
                            <div class="checkbox-grid">
                                <?php 
                                $selected_features = isset($edit_room['features']) ? explode(',', $edit_room['features']) : [];
                                foreach ($features as $feature => $icon): 
                                ?>
                                    <label class="stylish-checkbox">
                                        <input type="checkbox" name="features[]" value="<?php echo htmlspecialchars($feature); ?>" 
                                            <?php echo in_array($feature, $selected_features) ? 'checked' : ''; ?>>
                                        <span><i class="<?php echo $icon; ?>"></i> <?php echo htmlspecialchars($feature); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!empty($edit_room['image_url']) && file_exists($edit_room['image_url'])): ?>
                <div class="mt-3">
                    <label class="form-label">Current Image</label><br>
                    <img src="<?php echo $edit_room['image_url']; ?>" style="max-width: 150px; border-radius: 0.5rem;">
                </div>
            <?php endif; ?>

            <div class="mt-3">
                <label class="form-label">Change Image (optional)</label>
                <input type="file" class="form-control" name="room_image" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewImage(this, 'editImagePreview')">
                <div id="editImagePreview"></div>
            </div>

            <div class="mt-3">
                <label class="toggle-switch" style="display: inline-flex; background: none; padding: 0;">
                    <input type="checkbox" name="is_available" <?php echo $edit_room['is_available'] ? 'checked' : ''; ?>>
                    <span><i class="fas fa-check-circle"></i> Available for booking</span>
                </label>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" name="edit_room" class="btn-primary-custom"><i class="fas fa-save me-2"></i> Update Room</button>
                <a href="?hostel_id=<?php echo $hostel_id; ?>" class="btn-danger-custom">Cancel</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    const existingRoomNumbers = <?php 
        $existing = [];
        if ($rooms) {
            $rooms->data_seek(0);
            while ($room = $rooms->fetch_assoc()) {
                $existing[] = $room['room_number'];
            }
        }
        echo json_encode($existing);
    ?>;

    // Theme Management
    function setTheme(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('theme', 'dark');
            const icon = document.getElementById('themeIcon');
            if (icon) icon.className = 'fas fa-sun';
        } else {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('theme', 'light');
            const icon = document.getElementById('themeIcon');
            if (icon) icon.className = 'fas fa-moon';
        }
    }

    const savedTheme = localStorage.getItem('theme') || 'light';
    setTheme(savedTheme);

    const themeToggle = document.getElementById('themeToggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const currentTheme = localStorage.getItem('theme') || 'light';
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            setTheme(newTheme);
        });
    }

    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const toast = document.createElement('div');
        toast.className = 'toast-custom';
        const icon = type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle');
        toast.innerHTML = `<i class="fas ${icon}" style="color: var(--${type === 'success' ? 'success' : (type === 'error' ? 'danger' : 'info')});"></i><div>${escapeHtml(message)}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.style.opacity = '1', 10);
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function checkRoomNumber(roomNumber, isEdit = false, currentRoom = null) {
        const hintDiv = document.getElementById(isEdit ? 'editRoomNumberHint' : 'roomNumberHint');
        const submitBtn = document.getElementById('submitBtn');
        
        if (!hintDiv) return;
        
        if (!roomNumber.trim()) {
            hintDiv.innerHTML = '';
            hintDiv.className = 'room-number-hint';
            if (submitBtn) submitBtn.disabled = false;
            return;
        }
        
        let exists = false;
        if (isEdit && currentRoom) {
            exists = existingRoomNumbers.some(num => num === roomNumber && num !== currentRoom);
        } else {
            exists = existingRoomNumbers.includes(roomNumber);
        }
        
        if (exists) {
            hintDiv.innerHTML = '<i class="fas fa-times-circle"></i> Room number "' + roomNumber + '" already exists in this hostel!';
            hintDiv.className = 'room-number-hint invalid';
            if (submitBtn) submitBtn.disabled = true;
        } else {
            hintDiv.innerHTML = '<i class="fas fa-check-circle"></i> Room number available';
            hintDiv.className = 'room-number-hint valid';
            if (submitBtn) submitBtn.disabled = false;
        }
    }

    function previewImage(input, previewId) {
        const preview = document.getElementById(previewId);
        if (!preview) return;
        preview.innerHTML = '';
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'image-preview';
                preview.appendChild(img);
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function showLogoutModal(event) {
        if (event) event.preventDefault();
        document.getElementById('logoutModal').classList.add('active');
    }

    function closeLogoutModal() {
        document.getElementById('logoutModal').classList.remove('active');
    }

    function confirmLogout() {
        window.location.href = 'logout.php';
    }

    function closeModal() {
        window.location.href = '?hostel_id=<?php echo $hostel_id; ?>';
    }

    window.onclick = function(event) {
        const modal = document.getElementById('editModal');
        const logoutModal = document.getElementById('logoutModal');
        if (event.target == modal) closeModal();
        if (event.target == logoutModal) closeLogoutModal();
    }

    const roomNumberInput = document.getElementById('room_number');
    if (roomNumberInput) {
        roomNumberInput.addEventListener('input', function() {
            checkRoomNumber(this.value, false);
        });
    }

    const editRoomNumberInput = document.getElementById('edit_room_number');
    if (editRoomNumberInput) {
        const currentRoom = '<?php echo $edit_room ? addslashes($edit_room['room_number']) : ''; ?>';
        editRoomNumberInput.addEventListener('input', function() {
            checkRoomNumber(this.value, true, currentRoom);
        });
    }

    // Auto-hide messages after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const successMessage = document.getElementById('successMessage');
        const errorMessage = document.getElementById('errorMessage');
        if (successMessage) {
            setTimeout(function() {
                successMessage.style.transition = 'opacity 0.5s ease';
                successMessage.style.opacity = '0';
                setTimeout(function() {
                    successMessage.style.display = 'none';
                }, 500);
            }, 5000);
        }
        if (errorMessage) {
            setTimeout(function() {
                errorMessage.style.transition = 'opacity 0.5s ease';
                errorMessage.style.opacity = '0';
                setTimeout(function() {
                    errorMessage.style.display = 'none';
                }, 500);
            }, 5000);
        }
    });

    <?php if ($message): ?>
    showToast('<?php echo addslashes($message); ?>', 'success');
    <?php endif; ?>
    <?php if ($error): ?>
    showToast('<?php echo addslashes($error); ?>', 'error');
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>