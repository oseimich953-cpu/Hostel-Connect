<?php
// setup.php - Database setup script
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Hostel Connect Database Setup</h1>";

// Load database configuration
require_once 'config/database.php';

// Get the correct path to SQL file
$sql_file = __DIR__ . '/config/update_schema.sql';

echo "Looking for SQL file at: " . $sql_file . "<br>";

if (!file_exists($sql_file)) {
    die("Error: SQL file not found at: " . $sql_file . "<br>Please make sure the file exists in the config folder.");
}

// Read SQL file
$sql_content = file_get_contents($sql_file);

if (empty($sql_content)) {
    die("Error: SQL file is empty.");
}

echo "SQL file loaded successfully. Executing queries...<br><br>";

// Split SQL into individual queries
$queries = explode(';', $sql_content);
$success_count = 0;
$error_count = 0;

foreach ($queries as $query) {
    $query = trim($query);
    if (empty($query)) continue;
    
    if ($conn->query($query)) {
        $success_count++;
        echo "✓ Query executed successfully<br>";
    } else {
        // Check if error is "already exists" - that's ok
        if (strpos($conn->error, 'already exists') !== false || 
            strpos($conn->error, 'Duplicate') !== false) {
            echo "⚠ Table/column already exists (skipped)<br>";
            $success_count++;
        } else {
            $error_count++;
            echo "✗ Error: " . $conn->error . "<br>";
        }
    }
}

echo "<br><hr>";
echo "<h2>Setup Complete!</h2>";
echo "Successful operations: $success_count<br>";
echo "Errors: $error_count<br><br>";

// Create admin user if not exists
echo "<h3>Creating Admin User...</h3>";

$check_admin = $conn->query("SELECT id FROM users WHERE username = 'admin'");
if ($check_admin && $check_admin->num_rows == 0) {
    $username = 'admin';
    $password = password_hash('admin123', PASSWORD_DEFAULT);
    $email = 'admin@hostelconnect.com';
    $full_name = 'System Administrator';
    $phone = '+233200000000';
    $gender = 'male';
    $role = 'admin';
    
    $stmt = $conn->prepare("INSERT INTO users (username, password, email, full_name, phone, gender, role, service_fee_paid) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->bind_param("sssssss", $username, $password, $email, $full_name, $phone, $gender, $role);
    
    if ($stmt->execute()) {
        echo "✓ Admin user created successfully!<br>";
        echo "<strong>Username:</strong> admin<br>";
        echo "<strong>Password:</strong> admin123<br>";
    } else {
        echo "✗ Error creating admin: " . $stmt->error . "<br>";
    }
    $stmt->close();
} else {
    echo "⚠ Admin user already exists.<br>";
}

// Create uploads directory
$upload_dir = __DIR__ . '/uploads/profiles/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
    echo "✓ Uploads directory created.<br>";
} else {
    echo "⚠ Uploads directory already exists.<br>";
}

echo "<br><hr>";
echo "<h3>Next Steps:</h3>";
echo "<ol>";
echo "<li>Create a <strong>.env</strong> file in the root directory with your database settings</li>";
echo "<li>Update Paystack API keys in the .env file (use test keys for development)</li>";
echo "<li>Access the application: <a href='/HostelConnect/public/'>Click here to go to the app</a></li>";
echo "</ol>";

$conn->close();
?>