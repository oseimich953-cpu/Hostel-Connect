<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$message = '';
$error = '';
$active_tab = $_GET['tab'] ?? 'payments';

// First, check and fix existing tables structure
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS is_enabled TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS message TEXT");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS allow_admins TINYINT(1) DEFAULT 1");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS allow_landlords TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS allow_students TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS start_time DATETIME NULL");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS end_time DATETIME NULL");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS updated_by INT DEFAULT NULL");
$conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");

// Create missing tables if they don't exist
$conn->query("CREATE TABLE IF NOT EXISTS maintenance_settings (
    id INT PRIMARY KEY DEFAULT 1
)");

$result = $conn->query("SELECT * FROM maintenance_settings WHERE id = 1");
if (!$result || $result->num_rows == 0) {
    $conn->query("INSERT INTO maintenance_settings (id) VALUES (1)");
}

$conn->query("CREATE TABLE IF NOT EXISTS payment_settings (
    id INT PRIMARY KEY DEFAULT 1,
    service_fee_enabled TINYINT(1) DEFAULT 1,
    service_fee_amount DECIMAL(10,2) DEFAULT 20.00,
    room_payment_enabled TINYINT(1) DEFAULT 1,
    landlord_fee_enabled TINYINT(1) DEFAULT 1,
    landlord_fee_amount DECIMAL(10,2) DEFAULT 500.00,
    partial_payment_enabled TINYINT(1) DEFAULT 1,
    updated_by INT DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS appearance_settings (
    id INT PRIMARY KEY DEFAULT 1,
    primary_color VARCHAR(20) DEFAULT '#1e3a8a',
    secondary_color VARCHAR(20) DEFAULT '#3b82f6',
    accent_color VARCHAR(20) DEFAULT '#f97316',
    header_bg_color VARCHAR(200) NULL,
    app_name VARCHAR(100) DEFAULT 'Hostel Connect',
    app_slogan VARCHAR(200) DEFAULT 'Your Perfect Accommodation Solution',
    updated_by INT DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_type VARCHAR(50) DEFAULT 'text',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

$result = $conn->query("SELECT * FROM payment_settings WHERE id = 1");
if (!$result || $result->num_rows == 0) {
    $conn->query("INSERT INTO payment_settings (id) VALUES (1)");
}

$result = $conn->query("SELECT * FROM appearance_settings WHERE id = 1");
if (!$result || $result->num_rows == 0) {
    $conn->query("INSERT INTO appearance_settings (id) VALUES (1)");
}

$conn->query("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES 
    ('terms_of_service', '1. Acceptance of Terms\nBy registering, you agree to these terms.\n\n2. Service Fee\nA one-time service fee of ₵20 is required.\n\n3. Booking Policy\nStudents can only have one active booking at a time.\n\n4. Cancellation\nCancellations must be made 14 days in advance for full refund.\n\n5. Conduct\nUsers must maintain respectful behaviour.\n\n6. Liability\nHostel Connect is not liable for disputes.\n\n7. Modifications\nTerms may be updated at any time.'),
    ('privacy_policy', '1. Information Collection\nWe collect personal information for account management.\n\n2. Data Usage\nYour data is used only for platform functionality.\n\n3. Data Protection\nWe implement security measures to protect your data.\n\n4. Data Sharing\nWe do not share your personal data with third parties.\n\n5. Cookies\nWe use cookies to improve your experience.\n\n6. Your Rights\nYou may request data deletion at any time.\n\n7. Contact\nFor privacy concerns, contact admin@hostelconnect.com')
");

$maintenance = $conn->query("SELECT * FROM maintenance_settings WHERE id = 1")->fetch_assoc();
if (!$maintenance) {
    $maintenance = ['is_enabled' => 0, 'message' => 'System under maintenance. Please check back later.', 'allow_admins' => 1, 'allow_landlords' => 0, 'allow_students' => 0, 'start_time' => null, 'end_time' => null];
} else {
    if (!isset($maintenance['is_enabled'])) $maintenance['is_enabled'] = 0;
    if (!isset($maintenance['message'])) $maintenance['message'] = 'System under maintenance. Please check back later.';
    if (!isset($maintenance['allow_admins'])) $maintenance['allow_admins'] = 1;
    if (!isset($maintenance['allow_landlords'])) $maintenance['allow_landlords'] = 0;
    if (!isset($maintenance['allow_students'])) $maintenance['allow_students'] = 0;
}

$payment = $conn->query("SELECT * FROM payment_settings WHERE id = 1")->fetch_assoc();
if (!$payment) {
    $payment = ['service_fee_enabled' => 1, 'service_fee_amount' => 20, 'room_payment_enabled' => 1, 'landlord_fee_enabled' => 1, 'landlord_fee_amount' => 500, 'partial_payment_enabled' => 1];
}

$appearance = $conn->query("SELECT * FROM appearance_settings WHERE id = 1")->fetch_assoc();
if (!$appearance) {
    $appearance = ['primary_color' => '#1e3a8a', 'secondary_color' => '#3b82f6', 'accent_color' => '#f97316', 'header_bg_color' => 'linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%)', 'app_name' => 'Hostel Connect', 'app_slogan' => 'Your Perfect Accommodation Solution'];
}
if (empty($appearance['header_bg_color'])) {
    $appearance['header_bg_color'] = 'linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%)';
}
if (empty($appearance['accent_color'])) {
    $appearance['accent_color'] = '#f97316';
}

$terms = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'terms_of_service'")->fetch_assoc();
$privacy = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'privacy_policy'")->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_maintenance'])) {
        $is_enabled = isset($_POST['maintenance_enabled']) ? 1 : 0;
        $message_text = $_POST['maintenance_message'] ?? '';
        $allow_admins = isset($_POST['allow_admins']) ? 1 : 0;
        $allow_landlords = isset($_POST['allow_landlords']) ? 1 : 0;
        $allow_students = isset($_POST['allow_students']) ? 1 : 0;
        $start_time = !empty($_POST['start_time']) ? $_POST['start_time'] : null;
        $end_time = !empty($_POST['end_time']) ? $_POST['end_time'] : null;
        
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS is_enabled TINYINT(1) DEFAULT 0");
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS message TEXT");
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS allow_admins TINYINT(1) DEFAULT 1");
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS allow_landlords TINYINT(1) DEFAULT 0");
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS allow_students TINYINT(1) DEFAULT 0");
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS start_time DATETIME NULL");
        $conn->query("ALTER TABLE maintenance_settings ADD COLUMN IF NOT EXISTS end_time DATETIME NULL");
        
        $stmt = $conn->prepare("UPDATE maintenance_settings SET is_enabled=?, message=?, allow_admins=?, allow_landlords=?, allow_students=?, start_time=?, end_time=? WHERE id=1");
        $stmt->bind_param("issiiss", $is_enabled, $message_text, $allow_admins, $allow_landlords, $allow_students, $start_time, $end_time);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Maintenance settings updated successfully!";
            header("Location: admin_control_panel.php?tab=maintenance");
            exit();
        } else {
            $error = "Failed to update maintenance settings: " . $stmt->error;
        }
        $stmt->close();
    }
    elseif (isset($_POST['update_payments'])) {
        $service_fee_enabled = isset($_POST['service_fee_enabled']) ? 1 : 0;
        $service_fee_amount = floatval($_POST['service_fee_amount'] ?? 20);
        $room_payment_enabled = isset($_POST['room_payment_enabled']) ? 1 : 0;
        $landlord_fee_enabled = isset($_POST['landlord_fee_enabled']) ? 1 : 0;
        $landlord_fee_amount = floatval($_POST['landlord_fee_amount'] ?? 500);
        $partial_payment_enabled = isset($_POST['partial_payment_enabled']) ? 1 : 0;
        
        if ($service_fee_amount <= 0) {
            $error = "Service fee amount must be greater than 0.";
        } elseif ($landlord_fee_amount <= 0) {
            $error = "Landlord fee amount must be greater than 0.";
        } else {
            $stmt = $conn->prepare("UPDATE payment_settings SET service_fee_enabled=?, service_fee_amount=?, room_payment_enabled=?, landlord_fee_enabled=?, landlord_fee_amount=?, partial_payment_enabled=? WHERE id=1");
            $stmt->bind_param("idiiid", $service_fee_enabled, $service_fee_amount, $room_payment_enabled, $landlord_fee_enabled, $landlord_fee_amount, $partial_payment_enabled);
            if ($stmt->execute()) {
                $_SESSION['success'] = "Payment settings updated successfully!";
                header("Location: admin_control_panel.php?tab=payments");
                exit();
            } else {
                $error = "Failed to update payment settings.";
            }
            $stmt->close();
        }
    }
    elseif (isset($_POST['update_appearance'])) {
        $primary_color = $_POST['primary_color'] ?? '#1e3a8a';
        $secondary_color = $_POST['secondary_color'] ?? '#3b82f6';
        $accent_color = $_POST['accent_color'] ?? '#f97316';
        $header_bg_color = $_POST['header_bg_color'] ?? null;
        $app_name = $_POST['app_name'] ?? 'Hostel Connect';
        $app_slogan = $_POST['app_slogan'] ?? 'Your Perfect Accommodation Solution';
        
        $stmt = $conn->prepare("UPDATE appearance_settings SET primary_color=?, secondary_color=?, accent_color=?, header_bg_color=?, app_name=?, app_slogan=? WHERE id=1");
        $stmt->bind_param("ssssss", $primary_color, $secondary_color, $accent_color, $header_bg_color, $app_name, $app_slogan);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Appearance settings updated successfully!";
            header("Location: admin_control_panel.php?tab=appearance");
            exit();
        } else {
            $error = "Failed to update appearance settings.";
        }
        $stmt->close();
    }
    elseif (isset($_POST['update_terms'])) {
        $terms_content = $_POST['terms_content'] ?? '';
        $privacy_content = $_POST['privacy_content'] ?? '';
        
        $stmt = $conn->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'terms_of_service'");
        $stmt->bind_param("s", $terms_content);
        $stmt->execute();
        
        $stmt = $conn->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'privacy_policy'");
        $stmt->bind_param("s", $privacy_content);
        $stmt->execute();
        
        $_SESSION['success'] = "Terms and Privacy Policy updated successfully!";
        header("Location: admin_control_panel.php?tab=terms");
        exit();
    }
}

if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}

$stats['total_students'] = 0;
$student_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'student'");
if ($student_result) {
    $stats['total_students'] = $student_result->fetch_assoc()['count'] ?? 0;
}

$stats['service_fee_paid'] = 0;
$check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'service_fee_paid'");
if ($check_column && $check_column->num_rows > 0) {
    $paid_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE service_fee_paid = 1 AND role = 'student'");
    if ($paid_result) {
        $stats['service_fee_paid'] = $paid_result->fetch_assoc()['count'] ?? 0;
    }
}

$stats['service_fee_unpaid'] = $stats['total_students'] - $stats['service_fee_paid'];
$stats['total_revenue'] = 0;

$check_payments = $conn->query("SHOW TABLES LIKE 'service_fee_payments'");
if ($check_payments && $check_payments->num_rows > 0) {
    $revenue_result = $conn->query("SELECT SUM(amount) as total FROM service_fee_payments WHERE status = 'completed'");
    if ($revenue_result) {
        $stats['total_revenue'] = $revenue_result->fetch_assoc()['total'] ?? 0;
    }
}

$stats['expected_revenue'] = $stats['service_fee_paid'] * ($payment['service_fee_amount'] ?? 20);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Admin Control Panel - Hostel Connect</title>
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
            background: linear-gradient(135deg, <?php echo htmlspecialchars($appearance['primary_color'] ?? '#1e3a8a'); ?>, <?php echo htmlspecialchars($appearance['secondary_color'] ?? '#3b82f6'); ?>, <?php echo htmlspecialchars($appearance['accent_color'] ?? '#f97316'); ?>);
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

        .nav-link-custom.active {
            background: rgba(255,255,255,0.2);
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

        /* Tabs */
        .tabs-container {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 0.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .nav-tabs-custom {
            border: none;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .nav-tabs-custom .nav-link {
            border: none;
            border-radius: 0.75rem;
            padding: 0.6rem 1.2rem;
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-secondary);
            transition: all 0.3s;
        }

        .nav-tabs-custom .nav-link i {
            margin-right: 0.5rem;
        }

        .nav-tabs-custom .nav-link:hover {
            background: rgba(249,115,22,0.1);
            color: var(--primary-orange);
        }

        .nav-tabs-custom .nav-link.active {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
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

        textarea.form-control {
            min-height: 150px;
            resize: vertical;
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

        /* Checkbox Group */
        .checkbox-group {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 0.5rem;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.4rem 0.8rem;
            background: var(--bg-primary);
            border-radius: 0.5rem;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .checkbox-label input {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: var(--primary-orange);
        }

        .checkbox-label span {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        /* Color Preview */
        .color-input-group {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        input[type="color"] {
            width: 60px;
            height: 40px;
            border: 2px solid var(--border-color);
            border-radius: 0.5rem;
            cursor: pointer;
        }

        .color-preview {
            width: 40px;
            height: 40px;
            border-radius: 0.5rem;
            border: 2px solid var(--border-color);
        }

        /* Info Box */
        .info-box {
            background: rgba(59,130,246,0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-top: 1rem;
            font-size: 0.75rem;
            color: var(--info);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid var(--info);
        }

        .warning-box {
            background: rgba(245,158,11,0.1);
            color: #f59e0b;
            border-left-color: #f59e0b;
        }

        /* Stat Box */
        .stat-box {
            background: var(--bg-primary);
            padding: 1rem;
            border-radius: 0.75rem;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        .stat-box .number {
            font-size: 1.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .stat-box .label {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        /* Buttons */
        .btn-primary-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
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

        /* Live Preview */
        .live-preview {
            background: var(--bg-primary);
            border-radius: 1rem;
            padding: 1rem;
            text-align: center;
        }

        .preview-header {
            background: linear-gradient(135deg, <?php echo htmlspecialchars($appearance['primary_color'] ?? '#1e3a8a'); ?>, <?php echo htmlspecialchars($appearance['secondary_color'] ?? '#3b82f6'); ?>, <?php echo htmlspecialchars($appearance['accent_color'] ?? '#f97316'); ?>);
            padding: 1rem;
            border-radius: 0.75rem;
            color: white;
            margin-bottom: 1rem;
        }

        .preview-header h3 {
            font-size: 1.1rem;
            margin-bottom: 0.25rem;
        }

        .preview-header p {
            font-size: 0.75rem;
            opacity: 0.9;
        }

        .preview-buttons {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-preview-primary {
            background: <?php echo htmlspecialchars($appearance['primary_color'] ?? '#1e3a8a'); ?>;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: none;
        }

        .btn-preview-secondary {
            background: <?php echo htmlspecialchars($appearance['secondary_color'] ?? '#3b82f6'); ?>;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: none;
        }

        .btn-preview-accent {
            background: <?php echo htmlspecialchars($appearance['accent_color'] ?? '#f97316'); ?>;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .nav-tabs-custom .nav-link { padding: 0.4rem 0.8rem; font-size: 0.75rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .checkbox-group { flex-direction: column; }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar-custom navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-home me-2"></i><?php echo htmlspecialchars($appearance['app_name'] ?? 'Hostel Connect'); ?>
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
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_control_panel.php">
                        <i class="fas fa-sliders-h me-1"></i> Control Panel
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="#" onclick="confirmLogout(event)">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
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

        <!-- Tabs -->
        <div class="tabs-container">
            <ul class="nav nav-tabs-custom">
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_tab == 'payments' ? 'active' : ''; ?>" href="?tab=payments">
                        <i class="fas fa-credit-card"></i> Payments
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_tab == 'maintenance' ? 'active' : ''; ?>" href="?tab=maintenance">
                        <i class="fas fa-wrench"></i> Maintenance
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_tab == 'appearance' ? 'active' : ''; ?>" href="?tab=appearance">
                        <i class="fas fa-palette"></i> Appearance
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_tab == 'terms' ? 'active' : ''; ?>" href="?tab=terms">
                        <i class="fas fa-file-contract"></i> Terms & Privacy
                    </a>
                </li>
            </ul>
        </div>

        <!-- Payment Settings Tab -->
        <?php if ($active_tab == 'payments'): ?>
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-money-bill-wave"></i> Service Fee Configuration</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="toggle-switch">
                                <input type="checkbox" name="service_fee_enabled" <?php echo ($payment['service_fee_enabled'] ?? 1) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-check-circle"></i> Enable Service Fee</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Service Fee Amount (₵) <span class="required">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="service_fee_amount" value="<?php echo htmlspecialchars($payment['service_fee_amount'] ?? 20); ?>" min="0" required>
                            <small class="text-muted">Current fee: ₵<?php echo number_format($payment['service_fee_amount'] ?? 20, 2); ?> per student</small>
                        </div>
                    </div>

                    <div class="info-box mt-3">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Service Fee Impact:</strong><br>
                            - <?php echo $stats['service_fee_paid']; ?> students have already paid<br>
                            - Current fee would generate ₵<?php echo number_format(($payment['service_fee_amount'] ?? 20) * $stats['service_fee_paid'], 2); ?> from paid students<br>
                            - <?php echo $stats['service_fee_unpaid']; ?> students still need to pay<br>
                            - Total expected revenue: ₵<?php echo number_format(($payment['service_fee_amount'] ?? 20) * $stats['total_students'], 2); ?>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="toggle-switch">
                                <input type="checkbox" name="room_payment_enabled" <?php echo ($payment['room_payment_enabled'] ?? 1) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-bed"></i> Enable Room Payments</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="toggle-switch">
                                <input type="checkbox" name="partial_payment_enabled" <?php echo ($payment['partial_payment_enabled'] ?? 1) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-chart-line"></i> Enable Partial/Half Payments</span>
                            </label>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="toggle-switch">
                                <input type="checkbox" name="landlord_fee_enabled" <?php echo ($payment['landlord_fee_enabled'] ?? 1) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-chalkboard-teacher"></i> Enable Landlord Account Fee</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Landlord Account Fee (₵)</label>
                            <input type="number" step="0.01" class="form-control" name="landlord_fee_amount" value="<?php echo htmlspecialchars($payment['landlord_fee_amount'] ?? 500); ?>" min="0">
                        </div>
                    </div>

                    <button type="submit" name="update_payments" class="btn-primary-custom mt-3 w-100">
                        <i class="fas fa-save me-2"></i> Save Payment Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Revenue Preview -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-chart-line"></i> Revenue Preview</h2>
            </div>
            <div class="card-body-custom">
                <div class="row g-3">
                    <div class="col-md-3 col-6">
                        <div class="stat-box">
                            <div class="number">₵<?php echo number_format($stats['total_revenue'], 2); ?></div>
                            <div class="label">Current Revenue</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-box">
                            <div class="number">₵<?php echo number_format($stats['expected_revenue'], 2); ?></div>
                            <div class="label">Expected Revenue</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-box">
                            <div class="number"><?php echo $stats['service_fee_paid']; ?></div>
                            <div class="label">Students Who Paid</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-box">
                            <div class="number"><?php echo $stats['service_fee_unpaid']; ?></div>
                            <div class="label">Students Pending</div>
                        </div>
                    </div>
                </div>

                <div class="info-box warning-box mt-3">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>
                        <strong>Note:</strong> Changing the service fee amount will only apply to new students. Existing students who have already paid will not be affected.
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Maintenance Mode Tab -->
        <?php if ($active_tab == 'maintenance'): ?>
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-wrench"></i> Maintenance Mode Settings</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="mb-3">
                        <label class="toggle-switch">
                            <input type="checkbox" name="maintenance_enabled" <?php echo ($maintenance['is_enabled'] ?? 0) ? 'checked' : ''; ?>>
                            <span><i class="fas fa-shield-alt"></i> Enable Maintenance Mode</span>
                        </label>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Maintenance Message</label>
                        <textarea class="form-control" name="maintenance_message" rows="3"><?php echo htmlspecialchars($maintenance['message'] ?? 'System under maintenance. Please check back later.'); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Who Can Access During Maintenance?</label>
                        <div class="checkbox-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="allow_admins" <?php echo ($maintenance['allow_admins'] ?? 1) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-user-shield"></i> Administrators</span>
                            </label>
                            <label class="checkbox-label">
                                <input type="checkbox" name="allow_landlords" <?php echo ($maintenance['allow_landlords'] ?? 0) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-chalkboard-teacher"></i> Landlords</span>
                            </label>
                            <label class="checkbox-label">
                                <input type="checkbox" name="allow_students" <?php echo ($maintenance['allow_students'] ?? 0) ? 'checked' : ''; ?>>
                                <span><i class="fas fa-user-graduate"></i> Students</span>
                            </label>
                        </div>
                    </div>

                    <?php
                    $start_time_value = '';
                    $start_time_display = '';
                    if (isset($maintenance['start_time']) && !empty($maintenance['start_time']) && $maintenance['start_time'] != '0000-00-00 00:00:00') {
                        $start_time_value = date('Y-m-d\TH:i', strtotime($maintenance['start_time']));
                        $start_time_display = date('F j, Y g:i A', strtotime($maintenance['start_time']));
                    }
                    
                    $end_time_value = '';
                    $end_time_display = '';
                    if (isset($maintenance['end_time']) && !empty($maintenance['end_time']) && $maintenance['end_time'] != '0000-00-00 00:00:00') {
                        $end_time_value = date('Y-m-d\TH:i', strtotime($maintenance['end_time']));
                        $end_time_display = date('F j, Y g:i A', strtotime($maintenance['end_time']));
                    }
                    ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-calendar-alt"></i> Scheduled Start Time</label>
                            <input type="datetime-local" class="form-control" name="start_time" value="<?php echo $start_time_value; ?>">
                            <?php if (!empty($start_time_display)): ?>
                                <small class="text-success"><i class="fas fa-clock"></i> Scheduled: <?php echo $start_time_display; ?></small>
                            <?php else: ?>
                                <small class="text-muted">Leave empty for immediate start</small>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-calendar-alt"></i> Scheduled End Time</label>
                            <input type="datetime-local" class="form-control" name="end_time" value="<?php echo $end_time_value; ?>">
                            <?php if (!empty($end_time_display)): ?>
                                <small class="text-warning"><i class="fas fa-clock"></i> Scheduled: <?php echo $end_time_display; ?></small>
                            <?php else: ?>
                                <small class="text-muted">Leave empty for no end time</small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <button type="submit" name="update_maintenance" class="btn-primary-custom mt-3 w-100">
                        <i class="fas fa-save me-2"></i> Save Maintenance Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Maintenance Status Preview -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-eye"></i> Maintenance Preview</h2>
            </div>
            <div class="card-body-custom">
                <div class="info-box <?php echo ($maintenance['is_enabled'] ?? 0) ? 'warning-box' : ''; ?>" style="<?php echo ($maintenance['is_enabled'] ?? 0) ? 'background: rgba(239,68,68,0.1); border-left-color: #ef4444;' : 'background: rgba(16,185,129,0.1); border-left-color: #10b981;'; ?>">
                    <i class="fas <?php echo ($maintenance['is_enabled'] ?? 0) ? 'fa-exclamation-triangle' : 'fa-check-circle'; ?> fa-lg"></i>
                    <div>
                        <strong>Maintenance Mode is <?php echo ($maintenance['is_enabled'] ?? 0) ? 'ACTIVE' : 'OFF'; ?></strong><br>
                        <?php if ($maintenance['is_enabled'] ?? 0): ?>
                            Message: <?php echo htmlspecialchars($maintenance['message'] ?? 'System under maintenance.'); ?><br>
                            Access: 
                            <?php echo ($maintenance['allow_admins'] ?? 1) ? 'Admins ' : ''; ?>
                            <?php echo ($maintenance['allow_landlords'] ?? 0) ? 'Landlords ' : ''; ?>
                            <?php echo ($maintenance['allow_students'] ?? 0) ? 'Students' : ''; ?><br>
                            <?php if (!empty($start_time_display)): ?>
                                <i class="fas fa-hourglass-start"></i> Starts: <?php echo $start_time_display; ?><br>
                            <?php endif; ?>
                            <?php if (!empty($end_time_display)): ?>
                                <i class="fas fa-hourglass-end"></i> Ends: <?php echo $end_time_display; ?>
                            <?php endif; ?>
                        <?php else: ?>
                            The system is currently operational. Enable maintenance mode above to restrict access.
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Appearance Settings Tab -->
        <?php if ($active_tab == 'appearance'): ?>
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-palette"></i> Branding & Appearance</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Primary Color</label>
                            <div class="color-input-group">
                                <input type="color" name="primary_color" value="<?php echo htmlspecialchars($appearance['primary_color'] ?? '#1e3a8a'); ?>">
                                <div class="color-preview" style="background: <?php echo htmlspecialchars($appearance['primary_color'] ?? '#1e3a8a'); ?>"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Secondary Color</label>
                            <div class="color-input-group">
                                <input type="color" name="secondary_color" value="<?php echo htmlspecialchars($appearance['secondary_color'] ?? '#3b82f6'); ?>">
                                <div class="color-preview" style="background: <?php echo htmlspecialchars($appearance['secondary_color'] ?? '#3b82f6'); ?>"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Accent Color</label>
                            <div class="color-input-group">
                                <input type="color" name="accent_color" value="<?php echo htmlspecialchars($appearance['accent_color'] ?? '#f97316'); ?>">
                                <div class="color-preview" style="background: <?php echo htmlspecialchars($appearance['accent_color'] ?? '#f97316'); ?>"></div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3 mt-3">
                        <label class="form-label">Header Background</label>
                        <input type="text" class="form-control" name="header_bg_color" value="<?php echo htmlspecialchars($appearance['header_bg_color'] ?? 'linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%)'); ?>">
                        <small class="text-muted">Use hex code, rgb(), or gradient: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%)</small>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">App Name</label>
                            <input type="text" class="form-control" name="app_name" value="<?php echo htmlspecialchars($appearance['app_name'] ?? 'Hostel Connect'); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">App Slogan</label>
                            <input type="text" class="form-control" name="app_slogan" value="<?php echo htmlspecialchars($appearance['app_slogan'] ?? 'Your Perfect Accommodation Solution'); ?>">
                        </div>
                    </div>

                    <button type="submit" name="update_appearance" class="btn-primary-custom mt-3 w-100">
                        <i class="fas fa-save me-2"></i> Save Appearance Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Live Preview -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-desktop"></i> Live Preview</h2>
            </div>
            <div class="card-body-custom">
                <div class="live-preview">
                    <div class="preview-header">
                        <h3><?php echo htmlspecialchars($appearance['app_name'] ?? 'Hostel Connect'); ?></h3>
                        <p><?php echo htmlspecialchars($appearance['app_slogan'] ?? 'Your Perfect Accommodation Solution'); ?></p>
                    </div>
                    <div class="preview-buttons">
                        <button class="btn-preview-primary">Primary Button</button>
                        <button class="btn-preview-secondary">Secondary Button</button>
                        <button class="btn-preview-accent">Accent Button</button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Terms & Privacy Tab -->
        <?php if ($active_tab == 'terms'): ?>
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-file-contract"></i> Terms of Service</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="mb-3">
                        <textarea class="form-control" name="terms_content" rows="12"><?php echo htmlspecialchars($terms['setting_value'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" name="update_terms" class="btn-primary-custom w-100">
                        <i class="fas fa-save me-2"></i> Save Terms of Service
                    </button>
                </form>
            </div>
        </div>

        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-shield-alt"></i> Privacy Policy</h2>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="mb-3">
                        <textarea class="form-control" name="privacy_content" rows="12"><?php echo htmlspecialchars($privacy['setting_value'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" name="update_terms" class="btn-primary-custom w-100">
                        <i class="fas fa-save me-2"></i> Save Privacy Policy
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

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

    function confirmLogout(event) {
        event.preventDefault();
        if (confirm('Are you sure you want to logout?')) {
            window.location.href = 'logout.php';
        }
        return false;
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
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>