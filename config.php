<?php
// config.php - Database configuration with .env support

// Prevent multiple inclusions
if (defined('CONFIG_LOADED')) {
    return;
}
define('CONFIG_LOADED', true);

// Load environment configuration
require_once __DIR__ . '/env_config.php';

// Create database connection
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    // Log error but don't expose details to users
    error_log("Database connection error: " . $e->getMessage());
    die("Unable to connect to database. Please try again later.");
}

// ========== TABLE CREATION WITH PREPARED STATEMENTS ==========
// Ensure payment_settings table exists
$conn->query("CREATE TABLE IF NOT EXISTS payment_settings (
    id INT PRIMARY KEY DEFAULT 1,
    service_fee_enabled TINYINT(1) DEFAULT 1,
    service_fee_amount DECIMAL(10,2) DEFAULT 20.00,
    room_payment_enabled TINYINT(1) DEFAULT 1,
    landlord_fee_enabled TINYINT(1) DEFAULT 1,
    landlord_fee_amount DECIMAL(10,2) DEFAULT 500.00,
    partial_payment_enabled TINYINT(1) DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Ensure system_settings table exists
$conn->query("CREATE TABLE IF NOT EXISTS system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Ensure maintenance_settings table exists
$conn->query("CREATE TABLE IF NOT EXISTS maintenance_settings (
    id INT PRIMARY KEY DEFAULT 1,
    is_enabled TINYINT(1) DEFAULT 0,
    message TEXT,
    allow_admins TINYINT(1) DEFAULT 1,
    allow_landlords TINYINT(1) DEFAULT 0,
    allow_students TINYINT(1) DEFAULT 0,
    start_time DATETIME NULL,
    end_time DATETIME NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Initialize default system settings if not present
$conn->query("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES 
    ('bank_name', 'ACCESS BANK GHANA'),
    ('bank_account_name', 'HOSTEL CONNECT SERVICES'),
    ('bank_account_number', '0123456789'),
    ('bank_branch', 'Accra Main Branch'),
    ('mobile_money_number', '024XXXXXXX'),
    ('mobile_money_name', 'Hostel Connect'),
    ('mobile_money_provider', 'MTN MoMo'),
    ('additional_payment_info', ''),
    ('admin_email', '".($conn->real_escape_string(getenv('ADMIN_EMAIL') ?: 'admin@hostelconnect.com'))."'),
    ('admin_name', '".($conn->real_escape_string(getenv('ADMIN_NAME') ?: 'Hostel Connect Admin'))."'),
    ('service_fee_enabled', '1'),
    ('service_fee_amount', '50')
");

// ========== FUNCTIONS ==========

/**
 * Send email using SMTP configuration from .env
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $message Email body (HTML)
 * @return bool Success status
 */
function sendEmail($to, $subject, $message) {
    // Get SMTP settings from .env
    $smtp_host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
    $smtp_port = getenv('SMTP_PORT') ?: 465;
    $smtp_username = getenv('SMTP_USERNAME') ?: '';
    $smtp_password = getenv('SMTP_PASSWORD') ?: '';
    $smtp_encryption = getenv('SMTP_ENCRYPTION') ?: 'ssl';
    $from_email = getenv('SMTP_FROM_EMAIL') ?: 'noreply@hostelconnect.com';
    $from_name = getenv('SMTP_FROM_NAME') ?: 'Hostel Connect';
    
    // Check if PHPMailer exists in the src folder
    if (file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
        require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/PHPMailer/src/SMTP.php';
        require_once __DIR__ . '/PHPMailer/src/Exception.php';
        
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $smtp_username;
            $mail->Password = $smtp_password;
            $mail->SMTPSecure = $smtp_encryption;
            $mail->Port = $smtp_port;
            
            $mail->setFrom($from_email, $from_name);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $message;
            
            return $mail->send();
        } catch (Exception $e) {
            error_log("Email sending failed (PHPMailer): " . $mail->ErrorInfo);
            // Fall back to native mail
            return sendNativeMail($to, $subject, $message, $from_email, $from_name);
        }
    } else {
        // Use native PHP mail function
        return sendNativeMail($to, $subject, $message, $from_email, $from_name);
    }
}

/**
 * Fallback native mail function with error suppression
 */
function sendNativeMail($to, $subject, $message, $from_email, $from_name) {
    // Don't try to send if no valid email
    if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log("Invalid recipient email: " . $to);
        return false;
    }
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . $from_name . " <" . $from_email . ">" . "\r\n";
    $headers .= "Reply-To: " . $from_email . "\r\n";
    
    // Suppress mail() warnings and log them instead
    $old_error_reporting = error_reporting();
    error_reporting(0);
    $result = @mail($to, $subject, $message, $headers);
    error_reporting($old_error_reporting);
    
    if (!$result) {
        error_log("Failed to send email to: $to - Check SMTP configuration in php.ini");
    }
    
    return $result;
}

/**
 * Get all payment settings from database (including dynamic bank/MoMo details)
 * @return array Payment settings
 */
function getAllPaymentSettings() {
    global $conn;
    $settings = [];
    
    // Get from system_settings table
    $result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }
    
    // Set defaults if not found
    if (!isset($settings['bank_name'])) $settings['bank_name'] = 'ACCESS BANK GHANA';
    if (!isset($settings['bank_account_name'])) $settings['bank_account_name'] = 'HOSTEL CONNECT SERVICES';
    if (!isset($settings['bank_account_number'])) $settings['bank_account_number'] = '0123456789';
    if (!isset($settings['bank_branch'])) $settings['bank_branch'] = 'Accra Main Branch';
    if (!isset($settings['mobile_money_number'])) $settings['mobile_money_number'] = '024XXXXXXX';
    if (!isset($settings['mobile_money_name'])) $settings['mobile_money_name'] = 'Hostel Connect';
    if (!isset($settings['mobile_money_provider'])) $settings['mobile_money_provider'] = 'MTN MoMo';
    if (!isset($settings['additional_payment_info'])) $settings['additional_payment_info'] = '';
    if (!isset($settings['admin_email'])) $settings['admin_email'] = getenv('ADMIN_EMAIL') ?: 'admin@hostelconnect.com';
    if (!isset($settings['admin_name'])) $settings['admin_name'] = getenv('ADMIN_NAME') ?: 'Hostel Connect Admin';
    if (!isset($settings['service_fee_amount'])) $settings['service_fee_amount'] = '50';
    if (!isset($settings['service_fee_enabled'])) $settings['service_fee_enabled'] = '1';
    
    return $settings;
}

/**
 * Get payment settings from database
 * @return array Payment settings
 */
function getPaymentSettings() {
    global $conn;
    
    $result = $conn->query("SELECT * FROM payment_settings WHERE id = 1");
    if ($result && $row = $result->fetch_assoc()) {
        // Also check system_settings for service fee amount (overrides)
        $system_amount = getSetting('service_fee_amount');
        $system_enabled = getSetting('service_fee_enabled');
        
        return [
            'service_fee_enabled' => $system_enabled !== null ? (bool)$system_enabled : (bool)($row['service_fee_enabled'] ?? 1),
            'service_fee_amount' => $system_amount !== null ? (float)$system_amount : (float)($row['service_fee_amount'] ?? 20.00),
            'room_payment_enabled' => (bool)($row['room_payment_enabled'] ?? 1),
            'landlord_fee_enabled' => (bool)($row['landlord_fee_enabled'] ?? 1),
            'landlord_fee_amount' => (float)($row['landlord_fee_amount'] ?? 500.00),
            'partial_payment_enabled' => (bool)($row['partial_payment_enabled'] ?? 1)
        ];
    }
    
    // Insert default settings if not exists
    $conn->query("INSERT INTO payment_settings (id, service_fee_enabled, service_fee_amount, room_payment_enabled, landlord_fee_enabled, landlord_fee_amount, partial_payment_enabled) 
                  VALUES (1, 1, 20.00, 1, 1, 500.00, 1) ON DUPLICATE KEY UPDATE id=id");
    
    // Get from system_settings
    $system_amount = getSetting('service_fee_amount');
    $system_enabled = getSetting('service_fee_enabled');
    
    return [
        'service_fee_enabled' => $system_enabled !== null ? (bool)$system_enabled : true,
        'service_fee_amount' => $system_amount !== null ? (float)$system_amount : 20.00,
        'room_payment_enabled' => true,
        'landlord_fee_enabled' => true,
        'landlord_fee_amount' => 500.00,
        'partial_payment_enabled' => true
    ];
}

/**
 * Get a system setting by key (PREPARED STATEMENT for security)
 * @param string $key Setting key
 * @param mixed $default Default value if not found
 * @return mixed Setting value or default
 */
function getSetting($key, $default = null) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
    if (!$stmt) {
        return $default;
    }
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $value = $row['setting_value'];
        $stmt->close();
        return $value;
    }
    $stmt->close();
    return $default;
}

/**
 * Set a system setting (PREPARED STATEMENT for security)
 * @param string $key Setting key
 * @param mixed $value Setting value
 * @return bool Success status
 */
function setSetting($key, $value) {
    global $conn;
    
    $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("sss", $key, $value, $value);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

/**
 * Update a system setting (alias for setSetting for compatibility)
 * @param string $key Setting key
 * @param mixed $value Setting value
 * @return bool Success status
 */
function updateSetting($key, $value) {
    return setSetting($key, $value);
}

/**
 * Check if system is in maintenance mode
 * @return array Maintenance settings
 */
function isMaintenanceMode() {
    global $conn;
    
    $result = $conn->query("SELECT is_enabled, message, allow_admins, allow_landlords, allow_students, start_time, end_time FROM maintenance_settings WHERE id = 1");
    if ($row = $result->fetch_assoc()) {
        return [
            'enabled' => (bool)$row['is_enabled'],
            'message' => $row['message'] ?? 'System under maintenance. Please check back later.',
            'allow_admins' => (bool)($row['allow_admins'] ?? 1),
            'allow_landlords' => (bool)($row['allow_landlords'] ?? 0),
            'allow_students' => (bool)($row['allow_students'] ?? 0),
            'start_time' => $row['start_time'] ?? null,
            'end_time' => $row['end_time'] ?? null
        ];
    }
    
    return [
        'enabled' => false, 
        'message' => null, 
        'allow_admins' => true, 
        'allow_landlords' => false, 
        'allow_students' => false, 
        'start_time' => null, 
        'end_time' => null
    ];
}

/**
 * Check if payments are enabled
 * @return array Payment enablement status
 */
function isPaymentsEnabled() {
    global $conn;
    
    $result = $conn->query("SELECT service_fee_enabled, room_payment_enabled FROM payment_settings ORDER BY id DESC LIMIT 1");
    if ($row = $result->fetch_assoc()) {
        return [
            'service_fee' => (bool)$row['service_fee_enabled'],
            'room_payment' => (bool)$row['room_payment_enabled']
        ];
    }
    return ['service_fee' => true, 'room_payment' => true];
}

/**
 * Check if a user can access during maintenance
 * @param string $user_role User role (admin, landlord, student)
 * @return bool True if allowed
 */
function canAccessDuringMaintenance($user_role) {
    $maintenance = isMaintenanceMode();
    if (!$maintenance['enabled']) {
        return true;
    }
    
    // Check if maintenance period is over (if end time is set)
    if (!empty($maintenance['end_time'])) {
        $end_time = strtotime($maintenance['end_time']);
        if (time() > $end_time) {
            // Maintenance period is over, auto-disable
            global $conn;
            $conn->query("UPDATE maintenance_settings SET is_enabled = 0 WHERE id = 1");
            return true;
        }
    }
    
    // Check if maintenance hasn't started yet (if start time is set)
    if (!empty($maintenance['start_time'])) {
        $start_time = strtotime($maintenance['start_time']);
        if (time() < $start_time) {
            // Maintenance hasn't started yet
            return true;
        }
    }
    
    switch ($user_role) {
        case 'admin':
            return $maintenance['allow_admins'];
        case 'landlord':
            return $maintenance['allow_landlords'];
        case 'student':
            return $maintenance['allow_students'];
        default:
            return false;
    }
}

/**
 * Redirect to maintenance page if needed
 * @return void
 */
function checkMaintenanceRedirect() {
    // Don't redirect if already on allowed pages
    $current_page = basename($_SERVER['PHP_SELF']);
    $allowed_pages = ['login.php', 'logout.php', 'index.php', 'register.php', 'help.php', 'contact.php', 'terms.php', 'privacy.php'];
    if (in_array($current_page, $allowed_pages)) {
        return;
    }
    
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        return;
    }
    
    $user_role = $_SESSION['role'] ?? 'student';
    
    if (!canAccessDuringMaintenance($user_role)) {
        $maintenance = isMaintenanceMode();
        $message = $maintenance['message'] ?? 'System under maintenance. Please check back later.';
        $start_time = $maintenance['start_time'] ?? null;
        $end_time = $maintenance['end_time'] ?? null;
        
        // Show maintenance page
        header('HTTP/1.1 503 Service Temporarily Unavailable');
        header('Status: 503 Service Temporarily Unavailable');
        renderMaintenancePage($message, $start_time, $end_time);
        exit();
    }
}

/**
 * Render maintenance page with schedule information
 * @param string $message Maintenance message
 * @param string|null $start_time Start time
 * @param string|null $end_time End time
 * @return void
 */
function renderMaintenancePage($message, $start_time = null, $end_time = null) {
    $status_message = '';
    $show_schedule = false;
    
    // Determine current status
    if (!empty($start_time) && !empty($end_time)) {
        $start_ts = strtotime($start_time);
        $end_ts = strtotime($end_time);
        $now = time();
        
        if ($now < $start_ts) {
            $status_message = "Maintenance will begin on " . date('F j, Y \a\t g:i A', $start_ts);
            $show_schedule = true;
        } elseif ($now > $end_ts) {
            $status_message = "Maintenance has been completed.";
            $show_schedule = false;
        } else {
            $status_message = "Maintenance is expected to end on " . date('F j, Y \a\t g:i A', $end_ts);
            $show_schedule = true;
        }
    } elseif (!empty($start_time)) {
        $start_ts = strtotime($start_time);
        if (time() < $start_ts) {
            $status_message = "Maintenance will begin on " . date('F j, Y \a\t g:i A', $start_ts);
            $show_schedule = true;
        }
    } elseif (!empty($end_time)) {
        $end_ts = strtotime($end_time);
        $status_message = "Maintenance is expected to end on " . date('F j, Y \a\t g:i A', $end_ts);
        $show_schedule = true;
    }
    
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Maintenance Mode</title>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: 'Poppins', sans-serif;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1rem;
            }
            .maintenance-container {
                text-align: center;
                padding: 2rem;
                background: white;
                border-radius: 20px;
                max-width: 500px;
                width: 100%;
                box-shadow: 0 20px 40px rgba(0,0,0,0.2);
                animation: fadeIn 0.5s ease;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(-20px); }
                to { opacity: 1; transform: translateY(0); }
            }
            .maintenance-icon {
                font-size: 4rem;
                color: #ffc107;
                margin-bottom: 1rem;
            }
            h1 {
                color: #333;
                margin-bottom: 1rem;
                font-size: 1.8rem;
            }
            .message {
                color: #666;
                margin-bottom: 1.5rem;
                line-height: 1.6;
            }
            .schedule-info {
                background: #f8f9fa;
                padding: 1rem;
                border-radius: 12px;
                margin: 1rem 0;
                border-left: 4px solid #ffc107;
                text-align: left;
            }
            .schedule-info p {
                margin: 0.5rem 0;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                font-size: 0.9rem;
            }
            .schedule-info i {
                width: 24px;
                color: #667eea;
            }
            .schedule-info .status {
                color: #ffc107;
                font-weight: 600;
            }
            .btn {
                display: inline-block;
                padding: 0.75rem 1.5rem;
                background: #667eea;
                color: white;
                text-decoration: none;
                border-radius: 10px;
                transition: all 0.3s;
                font-weight: 500;
                margin-top: 0.5rem;
            }
            .btn:hover {
                background: #5a67d8;
                transform: translateY(-2px);
                box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
            }
            .footer {
                margin-top: 1.5rem;
                font-size: 0.75rem;
                color: #999;
            }
            @media (max-width: 480px) {
                .maintenance-container { padding: 1.5rem; }
                h1 { font-size: 1.4rem; }
                .maintenance-icon { font-size: 3rem; }
            }
        </style>
    </head>
    <body>
        <div class="maintenance-container">
            <div class="maintenance-icon">
                <i class="fas fa-tools"></i>
            </div>
            <h1>Under Maintenance</h1>
            <div class="message">
                <?php echo nl2br(htmlspecialchars($message)); ?>
            </div>
            
            <?php if ($show_schedule && $status_message): ?>
            <div class="schedule-info">
                <p>
                    <i class="fas fa-clock"></i>
                    <span class="status">⏰ <?php echo htmlspecialchars($status_message); ?></span>
                </p>
                <?php if (!empty($start_time)): ?>
                <p>
                    <i class="fas fa-calendar-alt"></i>
                    <span>Start: <?php echo date('F j, Y \a\t g:i A', strtotime($start_time)); ?></span>
                </p>
                <?php endif; ?>
                <?php if (!empty($end_time)): ?>
                <p>
                    <i class="fas fa-calendar-check"></i>
                    <span>Expected end: <?php echo date('F j, Y \a\t g:i A', strtotime($end_time)); ?></span>
                </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <a href="login.php" class="btn">
                <i class="fas fa-sign-in-alt"></i> Go to Login
            </a>
            <div class="footer">
                <i class="fas fa-shield-alt"></i> We'll be back soon!
            </div>
        </div>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
    </body>
    </html>
    <?php
}
?>