<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';
$edit_room = null;

// Get landlord's hostel
$landlord_stmt = $conn->prepare("SELECT hostel_id FROM landlord_accounts WHERE id = ?");
$landlord_stmt->bind_param("i", $user_id);
$landlord_stmt->execute();
$landlord = $landlord_stmt->get_result()->fetch_assoc();
$landlord_stmt->close();

$hostel_id = $landlord['hostel_id'] ?? 0;

if (!$hostel_id) {
    $no_hostel = true;
} else {
    $no_hostel = false;
    
    $hostel_stmt = $conn->prepare("SELECT name FROM hostels WHERE id = ?");
    $hostel_stmt->bind_param("i", $hostel_id);
    $hostel_stmt->execute();
    $hostel = $hostel_stmt->get_result()->fetch_assoc();
    $hostel_stmt->close();
}

// Ensure rooms table has all required columns
function ensureRoomsTableColumns($conn) {
    $columns_to_add = [];
    $checks = [
        'is_available' => "ADD COLUMN is_available TINYINT(1) DEFAULT 1",
        'image_url' => "ADD COLUMN image_url VARCHAR(500) DEFAULT NULL",
        'bed_size' => "ADD COLUMN bed_size VARCHAR(50) DEFAULT 'single'",
        'floor_level' => "ADD COLUMN floor_level VARCHAR(50) DEFAULT 'ground'",
        'room_size' => "ADD COLUMN room_size INT DEFAULT NULL",
        'view_type' => "ADD COLUMN view_type VARCHAR(50) DEFAULT NULL",
        'has_window' => "ADD COLUMN has_window TINYINT(1) DEFAULT 0",
        'has_ac' => "ADD COLUMN has_ac TINYINT(1) DEFAULT 0",
        'has_heater' => "ADD COLUMN has_heater TINYINT(1) DEFAULT 0",
        'has_attached_bath' => "ADD COLUMN has_attached_bath TINYINT(1) DEFAULT 0",
        'has_balcony' => "ADD COLUMN has_balcony TINYINT(1) DEFAULT 0",
        'features' => "ADD COLUMN features TEXT DEFAULT NULL",
        'current_occupants' => "ADD COLUMN current_occupants INT DEFAULT 0",
        'max_capacity' => "ADD COLUMN max_capacity INT DEFAULT NULL",
        'description' => "ADD COLUMN description TEXT DEFAULT NULL"
    ];
    foreach ($checks as $column => $sql) {
        $check = $conn->query("SHOW COLUMNS FROM rooms LIKE '$column'");
        if ($check->num_rows == 0) {
            $conn->query("ALTER TABLE rooms $sql");
            $columns_to_add[] = $column;
        }
    }
    return count($columns_to_add);
}

$columns_added = ensureRoomsTableColumns($conn);

// Room types mapping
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
        'Bidet' => 'fas fa-water',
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
        'Microwave' => 'fas fa-microphone',
        'Electric Kettle' => 'fas fa-mug-hot',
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
    ]
];

function getRoomTypeDisplay($type, $room_types) {
    return $room_types[$type] ?? ucfirst(str_replace('_', ' ', $type));
}

// Handle delete room
if (isset($_GET['delete_room']) && !$no_hostel) {
    $room_id = (int)$_GET['delete_room'];
    $img_result = $conn->query("SELECT image_url FROM rooms WHERE id = $room_id AND hostel_id = $hostel_id");
    if ($img = $img_result->fetch_assoc()) {
        if ($img['image_url'] && file_exists($img['image_url'])) unlink($img['image_url']);
    }
    $stmt = $conn->prepare("DELETE FROM rooms WHERE id = ? AND hostel_id = ?");
    $stmt->bind_param("ii", $room_id, $hostel_id);
    if ($stmt->execute()) {
        $_SESSION['success'] = "Room deleted successfully!";
        $conn->query("UPDATE hostels SET total_rooms = (SELECT COUNT(*) FROM rooms WHERE hostel_id = $hostel_id) WHERE id = $hostel_id");
        header("Location: manage_rooms.php");
        exit();
    } else {
        $error = "Error deleting room.";
    }
    $stmt->close();
}

// Handle edit room
if (isset($_GET['edit_room']) && !$no_hostel) {
    $room_id = (int)$_GET['edit_room'];
    $edit_result = $conn->query("SELECT * FROM rooms WHERE id = $room_id AND hostel_id = $hostel_id");
    $edit_room = $edit_result->fetch_assoc();
}

function roomNumberExists($conn, $hostel_id, $room_number, $exclude_id = null) {
    if ($exclude_id) {
        $stmt = $conn->prepare("SELECT id FROM rooms WHERE hostel_id = ? AND room_number = ? AND id != ?");
        $stmt->bind_param("isi", $hostel_id, $room_number, $exclude_id);
    } else {
        $stmt = $conn->prepare("SELECT id FROM rooms WHERE hostel_id = ? AND room_number = ?");
        $stmt->bind_param("is", $hostel_id, $room_number);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

function uploadRoomImage($file, $hostel_id) {
    $target_dir = "uploads/rooms/";
    if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
    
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

// Handle add/edit room
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$no_hostel) {
    
    if (isset($_POST['add_room'])) {
        $room_number = trim($_POST['room_number']);
        $room_type = $_POST['room_type'];
        $capacity = (int)$_POST['capacity'];
        $price_per_year = (float)$_POST['price_per_year'];
        $description = trim($_POST['description'] ?? '');
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        $bed_size = $_POST['bed_size'] ?? 'single';
        $floor_level = $_POST['floor_level'] ?? 'ground';
        $room_size = !empty($_POST['room_size']) ? (int)$_POST['room_size'] : 0;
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
                $sql = "INSERT INTO rooms (
                    hostel_id, room_number, room_type, capacity, price_per_year, description, 
                    image_url, is_available, bed_size, floor_level, room_size, view_type, 
                    has_window, has_ac, has_heater, has_attached_bath, has_balcony, features
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $stmt = $conn->prepare($sql);
                // 18 parameters: i, s, s, i, d, s, s, i, s, s, i, s, i, i, i, i, i, s
                $types = "issidssissisiiiiis";
                $stmt->bind_param(
                    $types,
                    $hostel_id,
                    $room_number,
                    $room_type,
                    $capacity,
                    $price_per_year,
                    $description,
                    $image_url,
                    $is_available,
                    $bed_size,
                    $floor_level,
                    $room_size,
                    $view_type,
                    $has_window,
                    $has_ac,
                    $has_heater,
                    $has_attached_bath,
                    $has_balcony,
                    $features
                );
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = "Room '$room_number' added successfully!";
                    $conn->query("UPDATE hostels SET total_rooms = (SELECT COUNT(*) FROM rooms WHERE hostel_id = $hostel_id) WHERE id = $hostel_id");
                    header("Location: manage_rooms.php");
                    exit();
                } else {
                    $error = "Error adding room: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
    
    if (isset($_POST['edit_room'])) {
        $room_id = (int)$_POST['room_id'];
        $room_number = trim($_POST['room_number']);
        $room_type = $_POST['room_type'];
        $capacity = (int)$_POST['capacity'];
        $price_per_year = (float)$_POST['price_per_year'];
        $description = trim($_POST['description'] ?? '');
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        $bed_size = $_POST['bed_size'] ?? 'single';
        $floor_level = $_POST['floor_level'] ?? 'ground';
        $room_size = !empty($_POST['room_size']) ? (int)$_POST['room_size'] : 0;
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
                    // 19 parameters: includes image_url
                    $sql = "UPDATE rooms SET 
                        room_number=?, room_type=?, capacity=?, price_per_year=?, description=?, 
                        image_url=?, is_available=?, bed_size=?, floor_level=?, room_size=?, 
                        view_type=?, has_window=?, has_ac=?, has_heater=?, has_attached_bath=?, 
                        has_balcony=?, features=?
                        WHERE id=? AND hostel_id=?";
                    $stmt = $conn->prepare($sql);
                    $types = "ssidssissisiiiiisii"; // 19 chars
                    $stmt->bind_param(
                        $types,
                        $room_number,
                        $room_type,
                        $capacity,
                        $price_per_year,
                        $description,
                        $image_url,
                        $is_available,
                        $bed_size,
                        $floor_level,
                        $room_size,
                        $view_type,
                        $has_window,
                        $has_ac,
                        $has_heater,
                        $has_attached_bath,
                        $has_balcony,
                        $features,
                        $room_id,
                        $hostel_id
                    );
                } else {
                    // 18 parameters: no image_url
                    $sql = "UPDATE rooms SET 
                        room_number=?, room_type=?, capacity=?, price_per_year=?, description=?, 
                        is_available=?, bed_size=?, floor_level=?, room_size=?, view_type=?, 
                        has_window=?, has_ac=?, has_heater=?, has_attached_bath=?, has_balcony=?, 
                        features=?
                        WHERE id=? AND hostel_id=?";
                    $stmt = $conn->prepare($sql);
                    $types = "ssidsissisiiiiisii"; // 18 chars (corrected)
                    $stmt->bind_param(
                        $types,
                        $room_number,
                        $room_type,
                        $capacity,
                        $price_per_year,
                        $description,
                        $is_available,
                        $bed_size,
                        $floor_level,
                        $room_size,
                        $view_type,
                        $has_window,
                        $has_ac,
                        $has_heater,
                        $has_attached_bath,
                        $has_balcony,
                        $features,
                        $room_id,
                        $hostel_id
                    );
                }
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = "Room '$room_number' updated successfully!";
                    header("Location: manage_rooms.php");
                    exit();
                } else {
                    $error = "Error updating room: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// Check for session messages
if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}

// Get all rooms for this hostel
$rooms = [];
$room_count = 0;
if (!$no_hostel) {
    $rooms_result = $conn->query("
        SELECT * FROM rooms 
        WHERE hostel_id = $hostel_id 
        ORDER BY 
            CASE 
                WHEN room_number REGEXP '^[0-9]+$' THEN CAST(room_number AS UNSIGNED)
                ELSE 999999
            END, room_number
    ");
    $room_count = $rooms_result->num_rows;
    while ($row = $rooms_result->fetch_assoc()) {
        $rooms[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Manage Rooms - <?php echo $no_hostel ? 'Hostel Connect' : htmlspecialchars($hostel['name']); ?></title>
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
        }

        /* Navbar */
        .navbar-custom {
            background: var(--bg-secondary);
            box-shadow: var(--shadow-sm);
            padding: 0.75rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
            border-bottom: 1px solid var(--border-color);
        }

        .navbar-brand {
            font-weight: 800;
            font-size: 1.5rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .navbar-brand i {
            background: none;
            -webkit-background-clip: unset;
            color: #3b82f6;
        }

        .nav-link-custom {
            color: var(--text-secondary);
            font-weight: 500;
            border-radius: 50px;
            transition: all 0.3s;
        }

        .nav-link-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .theme-toggle {
            background: none;
            border: none;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.3s;
            color: var(--text-secondary);
        }

        .theme-toggle:hover {
            background: var(--bg-primary);
            color: var(--primary-orange);
        }

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Stats */
        .stats-bar {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .stat-item {
            background: var(--card-bg);
            padding: 0.5rem 1rem;
            border-radius: 0.75rem;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: 1px solid var(--border-color);
        }

        /* Cards */
        .section-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
        }

        .section-title {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: var(--text-primary);
            border-bottom: 2px solid var(--primary-orange);
            padding-bottom: 0.5rem;
        }

        .section-title i {
            color: var(--primary-orange);
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select {
            padding: 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
            outline: none;
        }

        /* Features Section */
        .features-section {
            background: var(--bg-primary);
            border-radius: 0.75rem;
            padding: 1rem;
            max-height: 300px;
            overflow-y: auto;
        }

        .features-category {
            margin-bottom: 1.5rem;
        }

        .features-category h4 {
            font-size: 0.9rem;
            color: var(--primary-orange);
            margin-bottom: 0.75rem;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 0.5rem;
        }

        .checkbox-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 0.5rem;
        }

        .feature-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .toggle-group {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }

        .toggle-switch {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--bg-primary);
            border-radius: 50px;
            cursor: pointer;
            font-size: 0.8rem;
            border: 1px solid var(--border-color);
        }

        /* Buttons */
        .btn-submit {
            width: 100%;
            padding: 0.85rem;
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,185,129,0.3);
        }

        .btn-warning-custom {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .btn-warning-custom:hover, .btn-danger-custom:hover {
            transform: translateY(-2px);
        }

        /* Room Cards */
        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
        }

        .room-card {
            background: var(--card-bg);
            border-radius: 1rem;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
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
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .room-image i {
            font-size: 3rem;
            color: rgba(255,255,255,0.5);
        }

        .room-info {
            padding: 1rem;
        }

        .room-number {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary-blue);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .room-price {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--success);
            margin: 0.5rem 0;
        }

        .feature-tag {
            background: var(--bg-primary);
            padding: 0.2rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            color: var(--primary-orange);
            display: inline-block;
            margin: 0.2rem;
            border: 1px solid var(--border-color);
        }

        .room-actions {
            padding: 1rem;
            background: var(--bg-primary);
            border-top: 1px solid var(--border-color);
            display: flex;
            gap: 0.75rem;
        }

        .badge-available {
            background: var(--success);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
        }

        .badge-unavailable {
            background: var(--danger);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
        }

        /* Modal */
        .modal-custom {
            display: <?php echo $edit_room ? 'flex' : 'none'; ?>;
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

        .modal-content-custom {
            background: var(--card-bg);
            border-radius: 1.5rem;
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
            border-bottom: 2px solid var(--primary-orange);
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

        .image-preview {
            max-width: 150px;
            margin-top: 0.5rem;
            border-radius: 0.75rem;
            border: 2px solid var(--primary-orange);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1.5rem;
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .rooms-grid { grid-template-columns: 1fr; }
            .checkbox-grid { grid-template-columns: 1fr; }
            .row-cols-md-2 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom" style="display: none;">
    <div class="modal-content-custom" style="max-width: 400px; text-align: center;">
        <i class="fas fa-sign-out-alt" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem; display: block;"></i>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="d-flex gap-3 justify-content-center mt-3">
            <button class="btn btn-danger" onclick="confirmLogout()">Logout</button>
            <button class="btn btn-secondary" onclick="closeLogoutModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="landlord_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_hostel.php">
                        <i class="fas fa-building me-1"></i> Manage Hostel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_verify_receipts.php">
                        <i class="fas fa-receipt me-1"></i> Receipts
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-danger-custom px-3 py-2" href="#" onclick="showLogoutModal(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <?php if ($no_hostel): ?>
            <div class="section-card">
                <div class="alert alert-danger-custom alert-custom">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    No hostel has been assigned to your account yet. Please contact the administrator.
                </div>
            </div>
        <?php else: ?>
        
        <?php if ($message): ?>
            <div class="alert alert-success-custom alert-custom">
                <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger-custom alert-custom">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <!-- Stats -->
        <div class="stats-bar">
            <div class="stat-item"><i class="fas fa-bed"></i> Total Rooms: <?php echo $room_count; ?></div>
            <div class="stat-item"><i class="fas fa-check-circle" style="color: var(--success);"></i> Room numbers must be unique</div>
        </div>

        <!-- Add Room Form -->
        <div class="section-card">
            <h3 class="section-title">
                <i class="fas fa-plus-circle"></i> Add New Room
            </h3>
            <form method="POST" enctype="multipart/form-data">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Room Number *</label>
                            <input type="text" class="form-control" name="room_number" id="room_number" placeholder="e.g., 101, A101" required>
                            <div id="roomNumberHint" class="small mt-1"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Room Type *</label>
                            <select class="form-select" name="room_type" required>
                                <?php foreach ($room_types as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Capacity *</label>
                            <input type="number" class="form-control" name="capacity" value="1" min="1" max="20" required>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Price per Year (₵) *</label>
                            <input type="number" step="0.01" class="form-control" name="price_per_year" required placeholder="e.g., 3000">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Room Size (sq ft)</label>
                            <input type="number" class="form-control" name="room_size" placeholder="e.g., 250">
                        </div>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Bed Size</label>
                            <select class="form-select" name="bed_size">
                                <?php foreach ($bed_sizes as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Floor Level</label>
                            <select class="form-select" name="floor_level">
                                <?php foreach ($floor_levels as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">View Type</label>
                            <select class="form-select" name="view_type">
                                <option value="">-- Select View --</option>
                                <?php foreach ($view_types as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Room Features</label>
                    <div class="toggle-group">
                        <label class="toggle-switch"><input type="checkbox" name="has_window"> Window</label>
                        <label class="toggle-switch"><input type="checkbox" name="has_ac"> Air Conditioning</label>
                        <label class="toggle-switch"><input type="checkbox" name="has_heater"> Heater</label>
                        <label class="toggle-switch"><input type="checkbox" name="has_attached_bath"> Attached Bathroom</label>
                        <label class="toggle-switch"><input type="checkbox" name="has_balcony"> Balcony</label>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Additional Features</label>
                    <div class="features-section">
                        <?php foreach ($room_features as $category => $features): ?>
                            <div class="features-category">
                                <h4><?php echo $category; ?></h4>
                                <div class="checkbox-grid">
                                    <?php foreach ($features as $feature => $icon): ?>
                                        <label class="feature-checkbox">
                                            <input type="checkbox" name="features[]" value="<?php echo htmlspecialchars($feature); ?>">
                                            <span><i class="<?php echo $icon; ?>"></i> <?php echo htmlspecialchars($feature); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Room Image</label>
                            <input type="file" class="form-control" name="room_image" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewImage(this, 'addImagePreview')">
                            <div id="addImagePreview"></div>
                            <small class="text-muted">Recommended: 800x600 pixels, JPG/PNG, max 5MB</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3" placeholder="Room description, special features..."></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="toggle-switch" style="display: inline-flex; background: none; padding: 0;">
                        <input type="checkbox" name="is_available" checked> Available for booking
                    </label>
                </div>
                
                <button type="submit" name="add_room" class="btn-submit">
                    <i class="fas fa-save me-2"></i> Add Room
                </button>
            </form>
        </div>

        <!-- Rooms List -->
        <div class="section-card">
            <h3 class="section-title">
                <i class="fas fa-list"></i> Existing Rooms (<?php echo $room_count; ?>)
            </h3>
            <?php if ($room_count > 0): ?>
                <div class="rooms-grid">
                    <?php foreach ($rooms as $room): 
                        $features_list = [];
                        if (!empty($room['features'])) {
                            $features_list = explode(',', $room['features']);
                        }
                    ?>
                        <div class="room-card">
                            <div class="room-image">
                                <?php if (!empty($room['image_url']) && file_exists($room['image_url'])): ?>
                                    <img src="<?php echo $room['image_url']; ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                <?php else: ?>
                                    <i class="fas fa-image"></i>
                                <?php endif; ?>
                            </div>
                            <div class="room-info">
                                <div class="room-number">
                                    Room <?php echo htmlspecialchars($room['room_number']); ?>
                                    <?php if ($room['is_available']): ?>
                                        <span class="badge-available">Available</span>
                                    <?php else: ?>
                                        <span class="badge-unavailable">Booked</span>
                                    <?php endif; ?>
                                </div>
                                <div><strong><?php echo getRoomTypeDisplay($room['room_type'], $room_types); ?></strong></div>
                                <div class="room-price">₵<?php echo number_format($room['price_per_year'], 2); ?> / year</div>
                                <?php if (!empty($features_list)): ?>
                                    <div>
                                        <?php foreach (array_slice($features_list, 0, 4) as $feature): ?>
                                            <span class="feature-tag"><?php echo htmlspecialchars($feature); ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($features_list) > 4): ?>
                                            <span class="feature-tag">+<?php echo count($features_list) - 4; ?> more</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="room-actions">
                                <a href="?edit_room=<?php echo $room['id']; ?>" class="btn-warning-custom" style="flex: 1; justify-content: center;">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <a href="?delete_room=<?php echo $room['id']; ?>" class="btn-danger-custom" style="flex: 1; justify-content: center;" onclick="return confirm('Delete this room?')">
                                    <i class="fas fa-trash"></i> Delete
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-bed fa-3x mb-3" style="color: var(--text-secondary);"></i>
                    <p class="text-muted">No rooms added yet. Click "Add New Room" to get started.</p>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Room Modal -->
<?php if ($edit_room && !$no_hostel): ?>
<div id="editModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-header-custom">
            <h5 class="mb-0"><i class="fas fa-edit me-2" style="color: var(--primary-orange);"></i> Edit Room <?php echo htmlspecialchars($edit_room['room_number']); ?></h5>
            <span class="close-modal" onclick="closeModal()">&times;</span>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="room_id" value="<?php echo $edit_room['id']; ?>">
            
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label">Room Number</label>
                        <input type="text" class="form-control" name="room_number" value="<?php echo htmlspecialchars($edit_room['room_number']); ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label">Room Type</label>
                        <select class="form-select" name="room_type" required>
                            <?php foreach ($room_types as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo ($edit_room['room_type'] ?? '') == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label">Capacity</label>
                        <input type="number" class="form-control" name="capacity" value="<?php echo $edit_room['capacity']; ?>" min="1" required>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label">Price per Year (₵)</label>
                        <input type="number" step="0.01" class="form-control" name="price_per_year" value="<?php echo $edit_room['price_per_year']; ?>" required>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label">Room Size (sq ft)</label>
                        <input type="number" class="form-control" name="room_size" value="<?php echo $edit_room['room_size']; ?>">
                    </div>
                </div>
            </div>
            
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label">Bed Size</label>
                        <select class="form-select" name="bed_size">
                            <?php foreach ($bed_sizes as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo ($edit_room['bed_size'] ?? 'single') == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label">Floor Level</label>
                        <select class="form-select" name="floor_level">
                            <?php foreach ($floor_levels as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo ($edit_room['floor_level'] ?? 'ground') == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label">View Type</label>
                        <select class="form-select" name="view_type">
                            <option value="">-- Select View --</option>
                            <?php foreach ($view_types as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo $edit_room['view_type'] == $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Room Features</label>
                <div class="toggle-group">
                    <label class="toggle-switch"><input type="checkbox" name="has_window" <?php echo isset($edit_room['has_window']) && $edit_room['has_window'] ? 'checked' : ''; ?>> Window</label>
                    <label class="toggle-switch"><input type="checkbox" name="has_ac" <?php echo isset($edit_room['has_ac']) && $edit_room['has_ac'] ? 'checked' : ''; ?>> Air Conditioning</label>
                    <label class="toggle-switch"><input type="checkbox" name="has_heater" <?php echo isset($edit_room['has_heater']) && $edit_room['has_heater'] ? 'checked' : ''; ?>> Heater</label>
                    <label class="toggle-switch"><input type="checkbox" name="has_attached_bath" <?php echo isset($edit_room['has_attached_bath']) && $edit_room['has_attached_bath'] ? 'checked' : ''; ?>> Attached Bathroom</label>
                    <label class="toggle-switch"><input type="checkbox" name="has_balcony" <?php echo isset($edit_room['has_balcony']) && $edit_room['has_balcony'] ? 'checked' : ''; ?>> Balcony</label>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Additional Features</label>
                <div class="features-section">
                    <?php foreach ($room_features as $category => $features): ?>
                        <div class="features-category">
                            <h4><?php echo $category; ?></h4>
                            <div class="checkbox-grid">
                                <?php 
                                $selected_features = isset($edit_room['features']) ? explode(',', $edit_room['features']) : [];
                                foreach ($features as $feature => $icon): 
                                ?>
                                    <label class="feature-checkbox">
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
                <div class="mb-3">
                    <label class="form-label">Current Image</label><br>
                    <img src="<?php echo $edit_room['image_url']; ?>" class="image-preview">
                </div>
            <?php endif; ?>
            
            <div class="mb-3">
                <label class="form-label">Change Image (optional)</label>
                <input type="file" class="form-control" name="room_image" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewImage(this, 'editImagePreview')">
                <div id="editImagePreview"></div>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Description</label>
                <textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($edit_room['description'] ?? ''); ?></textarea>
            </div>
            
            <div class="mb-3">
                <label class="toggle-switch" style="display: inline-flex; background: none; padding: 0;">
                    <input type="checkbox" name="is_available" <?php echo $edit_room['is_available'] ? 'checked' : ''; ?>> Available for booking
                </label>
            </div>
            
            <div class="d-flex gap-2">
                <button type="submit" name="edit_room" class="btn-submit">
                    <i class="fas fa-save me-2"></i> Update Room
                </button>
                <a href="manage_rooms.php" class="btn-warning-custom">Cancel</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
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

    const existingRoomNumbers = <?php 
        $existing = [];
        if (!$no_hostel && $room_count > 0) {
            foreach ($rooms as $room) {
                $existing[] = $room['room_number'];
            }
        }
        echo json_encode($existing);
    ?>;
    
    function showLogoutModal(event) {
        event.preventDefault();
        document.getElementById('logoutModal').style.display = 'flex';
    }
    
    function closeLogoutModal() {
        document.getElementById('logoutModal').style.display = 'none';
    }
    
    function confirmLogout() {
        window.location.href = 'logout.php';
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
    
    function checkRoomNumber() {
        const roomNumber = document.getElementById('room_number').value;
        const hintDiv = document.getElementById('roomNumberHint');
        const submitBtn = document.querySelector('button[name="add_room"]');
        
        if (!roomNumber.trim()) {
            hintDiv.innerHTML = '';
            if (submitBtn) submitBtn.disabled = false;
            return;
        }
        
        if (existingRoomNumbers.includes(roomNumber)) {
            hintDiv.innerHTML = '<i class="fas fa-times-circle" style="color: #ef4444;"></i> Room number "' + roomNumber + '" already exists!';
            if (submitBtn) submitBtn.disabled = true;
        } else {
            hintDiv.innerHTML = '<i class="fas fa-check-circle" style="color: #10b981;"></i> Room number available';
            if (submitBtn) submitBtn.disabled = false;
        }
    }
    
    const roomNumberInput = document.getElementById('room_number');
    if (roomNumberInput) {
        roomNumberInput.addEventListener('input', checkRoomNumber);
    }
    
    function closeModal() {
        window.location.href = 'manage_rooms.php';
    }
    
    window.onclick = function(event) {
        const modal = document.getElementById('editModal');
        const logoutModal = document.getElementById('logoutModal');
        if (event.target == modal) closeModal();
        if (event.target == logoutModal) closeLogoutModal();
    }
    
    setTimeout(function() {
        const successMsg = document.querySelector('.alert-success-custom');
        const errorMsg = document.querySelector('.alert-danger-custom');
        if (successMsg) setTimeout(() => successMsg.style.display = 'none', 5000);
        if (errorMsg) setTimeout(() => errorMsg.style.display = 'none', 5000);
    }, 5000);
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>