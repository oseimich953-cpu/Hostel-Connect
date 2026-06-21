<?php
echo "<h1>File Checker - Hostel Connect</h1>";
echo "<h2>Current Directory: " . __DIR__ . "</h2>";

echo "<h3>PHP Files in this directory:</h3>";
echo "<ul>";
$files = scandir(__DIR__);
foreach ($files as $file) {
    if (pathinfo($file, PATHINFO_EXTENSION) == 'php') {
        echo "<li><a href='$file'>$file</a></li>";
    }
}
echo "</ul>";

echo "<h3>Quick Access Links:</h3>";
echo "<ul>";
echo "<li><a href='login.php'>Login Page</a></li>";
echo "<li><a href='register.php'>Register Page</a></li>";
echo "<li><a href='admin_dashboard.php'>Admin Dashboard</a></li>";
echo "<li><a href='admin_hostels.php'>Admin Hostels</a></li>";
echo "<li><a href='admin_rentals.php'>Admin Rentals</a></li>";
echo "<li><a href='admin_users.php'>Admin Users</a></li>";
echo "<li><a href='admin_reports.php'>Admin Reports</a></li>";
echo "<li><a href='dashboard.php'>Student Dashboard</a></li>";
echo "<li><a href='hostels.php'>Browse Hostels</a></li>";
echo "<li><a href='help.php'>Help Page</a></li>";
echo "</ul>";
?>