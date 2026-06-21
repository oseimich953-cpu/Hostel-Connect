<?php
session_start();

// MAINTENANCE MODE CHECK
include 'config.php';

$maintenance = isMaintenanceMode();
if ($maintenance['enabled']) {
    $is_admin = (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
    if (!$is_admin) {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Maintenance Mode</title>
            <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body {
                    font-family: 'Poppins', sans-serif;
                    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .maintenance-container {
                    text-align: center;
                    padding: 2rem;
                    background: white;
                    border-radius: 20px;
                    max-width: 500px;
                    margin: 1rem;
                    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
                }
                .maintenance-icon { font-size: 4rem; color: #f97316; margin-bottom: 1rem; }
                h1 { color: #1e3a8a; margin-bottom: 1rem; }
                p { color: #475569; margin-bottom: 2rem; line-height: 1.6; }
                .btn {
                    display: inline-block;
                    padding: 0.75rem 1.5rem;
                    background: linear-gradient(135deg, #f97316, #fb923c);
                    color: white;
                    text-decoration: none;
                    border-radius: 50px;
                    transition: all 0.3s;
                }
                .btn:hover { background: linear-gradient(135deg, #1e3a8a, #3b82f6); transform: translateY(-2px); }
            </style>
        </head>
        <body>
            <div class="maintenance-container">
                <div class="maintenance-icon"><i class="fas fa-tools"></i></div>
                <h1>Under Maintenance</h1>
                <p><?php echo htmlspecialchars($maintenance['message'] ?? 'The system is currently under maintenance. Please check back later.'); ?></p>
                <a href="login.php" class="btn">Go to Login</a>
            </div>
            <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
        </body>
        </html>
        <?php
        exit();
    }
}

// Get user info if logged in
$user = null;
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'student') {
    $user_id = $_SESSION['user_id'];
    $user_result = $conn->query("SELECT * FROM users WHERE id = $user_id");
    $user = $user_result->fetch_assoc();
}

// Get help guides with proper error handling
$guides = $conn->query("SELECT * FROM help_guides WHERE user_type IN ('student', 'both', 'all') AND is_active = 1 ORDER BY display_order");
if (!$guides) {
    // Create table if not exists
    $conn->query("CREATE TABLE IF NOT EXISTS help_guides (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_type VARCHAR(20) DEFAULT 'both',
        title VARCHAR(200) NOT NULL,
        content TEXT,
        steps TEXT,
        icon VARCHAR(50) DEFAULT 'fas fa-info-circle',
        display_order INT DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Insert default guides
    $conn->query("INSERT INTO help_guides (title, content, icon, display_order) VALUES 
        ('Welcome to Hostel Connect', '<h3>Getting Started with Hostel Connect</h3><p>Hostel Connect is a platform that connects students with quality accommodation. Here\\'s how to get started:</p><ul><li>Complete your profile information</li><li>Pay the one-time service fee</li><li>Browse available hostels and rooms</li><li>Book your preferred room</li><li>Make payment to secure your booking</li></ul><p><strong>Tip:</strong> Keep your profile updated for better recommendations!</p>', 'fas fa-rocket', 1),
        ('How to Book a Room', '<h3>Booking a Room - Step by Step</h3><ol><li>Log in to your student account</li><li>Go to \"Browse Hostels\" from the menu</li><li>Search and filter hostels by location, price, or amenities</li><li>Click on a hostel to view available rooms</li><li>Select your preferred room and click \"Book Now\"</li><li>Enter your payment details to complete the booking</li><li>You will receive a confirmation email with your booking details</li></ol><p><strong>Note:</strong> You must pay the service fee before booking a room.</p>', 'fas fa-book', 2),
        ('Making Payments', '<h3>Payment Guide</h3><p>Hostel Connect supports secure online payments. Here\\'s how to make payments:</p><h4>Service Fee Payment:</h4><ul><li>Go to Dashboard and click \"Pay Service Fee\"</li><li>Select your preferred payment method</li><li>Complete the payment via Paystack</li><li>You will receive a service fee code after successful payment</li></ul><h4>Room Payment:</h4><ul><li>After booking, go to \"My Bookings\"</li><li>Click \"Make Payment\" for your booking</li><li>Follow the payment instructions</li><li>Keep your payment receipt for reference</li></ul>', 'fas fa-credit-card', 3),
        ('Reporting Issues', '<h3>How to Report an Issue</h3><p>If you encounter any problems with your accommodation:</p><ol><li>Go to \"Report Issue\" from the menu</li><li>Select the hostel and room</li><li>Choose the issue category (maintenance, payment, complaint, etc.)</li><li>Describe the issue clearly</li><li>Upload supporting photos if possible</li><li>Submit the report</li><li>You will be notified when the issue is updated</li></ol><p>Our team will respond within 24-48 hours.</p>', 'fas fa-exclamation-triangle', 4),
        ('Account Management', '<h3>Managing Your Account</h3><ul><li><strong>Update Profile:</strong> Go to Profile page to update your personal information</li><li><strong>Change Password:</strong> Use the password change option in Profile settings</li><li><strong>View Bookings:</strong> Check \"My Bookings\" for all your booking history</li><li><strong>Notifications:</strong> Enable notifications to stay updated</li></ul><p>Keep your contact information current to receive important updates.</p>', 'fas fa-user-cog', 5)
    ");
    $guides = $conn->query("SELECT * FROM help_guides WHERE user_type IN ('student', 'both', 'all') AND is_active = 1 ORDER BY display_order");
}

$faqs = $conn->query("SELECT * FROM faqs WHERE user_type IN ('student', 'both', 'all') AND is_active = 1 ORDER BY display_order");
if (!$faqs) {
    $conn->query("CREATE TABLE IF NOT EXISTS faqs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_type VARCHAR(20) DEFAULT 'both',
        question VARCHAR(300) NOT NULL,
        answer TEXT NOT NULL,
        display_order INT DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Insert default FAQs
    $conn->query("INSERT INTO faqs (question, answer, display_order) VALUES 
        ('How do I create an account?', '<p>To create an account:</p><ol><li>Click on \"Register\" on the homepage</li><li>Fill in your personal details</li><li>Choose a username and password</li><li>Verify your email address</li><li>Complete your profile</li></ol>', 1),
        ('How much is the service fee?', '<p>The one-time service fee is <strong>₵20</strong>. This fee gives you access to browse and book rooms on our platform. This is a one-time payment and does not need to be paid again.</p>', 2),
        ('Can I cancel my booking?', '<p>Yes, you can cancel your booking. However, cancellation policies may apply:</p><ul><li>Cancellations made 7+ days before check-in: Full refund</li><li>Cancellations made 3-7 days before check-in: 50% refund</li><li>Cancellations made less than 3 days before check-in: No refund</li></ul><p>Contact your landlord for specific cancellation terms.</p>', 3),
        ('How do I contact my landlord?', '<p>After booking a room, you can:</p><ul><li>Find landlord contact information in your booking details</li><li>Use the in-app messaging feature</li><li>Email or call the provided contact number</li></ul>', 4),
        ('What if I have a maintenance issue?', '<p>For maintenance issues:</p><ol><li>Go to \"Report Issue\" from your dashboard</li><li>Select the affected hostel and room</li><li>Describe the maintenance problem</li><li>Upload photos if possible</li><li>The landlord will be notified and should respond within 48 hours</li></ol>', 5),
        ('Is my payment secure?', '<p>Yes! We use <strong>Paystack</strong> for all payment processing. Paystack is PCI-DSS compliant and uses industry-standard encryption to protect your financial information. We never store your card details on our servers.</p>', 6),
        ('How do I get a refund?', '<p>Refund requests should be directed to your landlord first. If the issue cannot be resolved, contact our support team with your booking details and we will assist you in resolving the matter.</p>', 7),
        ('Can I book a room for a friend?', '<p>Each booking must be made under the name of the person who will be staying. You can, however, add the friend\'s information during the booking process. The person staying must have their own account for proper documentation.</p>', 8)
    ");
    $faqs = $conn->query("SELECT * FROM faqs WHERE user_type IN ('student', 'both', 'all') AND is_active = 1 ORDER BY display_order");
}

// Search functionality
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_results_guides = [];
$search_results_faqs = [];

if (!empty($search_query)) {
    // Search guides
    $search_stmt = $conn->prepare("SELECT * FROM help_guides WHERE (title LIKE ? OR content LIKE ?) AND user_type IN ('student', 'both', 'all') AND is_active = 1");
    $search_term = "%$search_query%";
    $search_stmt->bind_param("ss", $search_term, $search_term);
    $search_stmt->execute();
    $search_results_guides = $search_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $search_stmt->close();
    
    // Search FAQs
    $search_stmt = $conn->prepare("SELECT * FROM faqs WHERE (question LIKE ? OR answer LIKE ?) AND user_type IN ('student', 'both', 'all') AND is_active = 1");
    $search_stmt->bind_param("ss", $search_term, $search_term);
    $search_stmt->execute();
    $search_results_faqs = $search_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $search_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Student Guide - Hostel Connect</title>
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

        /* Hero Section */
        .hero-section {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 3rem 1rem;
            text-align: center;
            color: white;
        }

        .hero-section i {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .hero-section h1 {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }

        .hero-section p {
            font-size: 1rem;
            opacity: 0.9;
        }

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Search Box */
        .search-container {
            margin-bottom: 2rem;
        }

        .search-box {
            display: flex;
            background: var(--card-bg);
            border-radius: 50px;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
        }

        .search-box input {
            flex: 1;
            padding: 0.9rem 1.5rem;
            border: none;
            font-family: 'Poppins', sans-serif;
            font-size: 1rem;
            background: var(--card-bg);
            color: var(--text-primary);
        }

        .search-box input:focus { outline: none; }

        .search-box button {
            padding: 0.9rem 2rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            border: none;
            color: white;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: 600;
        }

        .search-box button:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
        }

        /* Quick Links */
        .quick-links {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .quick-link {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: 1rem;
            text-align: center;
            text-decoration: none;
            color: var(--text-primary);
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }

        .quick-link:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
        }

        .quick-link i {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
            display: block;
        }

        .quick-link:hover i {
            color: white;
        }

        /* Section Titles */
        .section-title {
            font-size: 1.5rem;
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

        /* Guide Cards */
        .guide-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1rem;
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .guide-card:hover {
            transform: translateX(5px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary-orange);
        }

        .guide-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .guide-preview {
            color: var(--text-secondary);
            font-size: 0.85rem;
            margin-bottom: 0.5rem;
        }

        .guide-content {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
            display: none;
            color: var(--text-secondary);
            line-height: 1.7;
        }

        .guide-content.show { display: block; }

        .guide-content h3, .guide-content h4 {
            color: var(--text-primary);
            margin: 1rem 0 0.5rem 0;
        }

        .guide-content ul, .guide-content ol {
            margin-left: 1.5rem;
            margin-bottom: 0.75rem;
        }

        .guide-content li {
            margin-bottom: 0.25rem;
        }

        /* FAQ Items */
        .faq-item {
            background: var(--card-bg);
            border-radius: 1rem;
            margin-bottom: 0.75rem;
            overflow: hidden;
            border: 1px solid var(--border-color);
        }

        .faq-question {
            padding: 1rem 1.5rem;
            background: var(--bg-primary);
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            color: var(--text-primary);
            transition: all 0.3s;
        }

        .faq-question:hover {
            background: var(--border-color);
        }

        .faq-question i {
            transition: transform 0.3s;
            color: var(--primary-orange);
        }

        .faq-answer {
            padding: 0 1.5rem;
            max-height: 0;
            overflow: hidden;
            transition: all 0.3s ease;
            color: var(--text-secondary);
            line-height: 1.6;
        }

        .faq-answer.show {
            padding: 1rem 1.5rem;
            max-height: 1000px;
        }

        .faq-answer p { margin-bottom: 0.5rem; }
        .faq-answer ul, .faq-answer ol { margin-left: 1.5rem; margin-bottom: 0.5rem; }

        /* Search Results */
        .search-results {
            background: rgba(59,130,246,0.1);
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--info);
        }

        /* Support Box */
        .support-box {
            background: linear-gradient(135deg, rgba(249,115,22,0.1), rgba(251,146,60,0.05));
            border-radius: 1.5rem;
            padding: 2rem;
            text-align: center;
            margin-top: 2rem;
            border: 1px solid var(--border-color);
        }

        .support-box i {
            font-size: 2.5rem;
            color: var(--primary-orange);
            margin-bottom: 0.5rem;
        }

        .support-box h3 {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .btn-custom {
            display: inline-block;
            padding: 0.6rem 1.5rem;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
            margin: 0.25rem;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            color: white;
        }

        .btn-success-custom {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .btn-success-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,185,129,0.3);
        }

        /* No Results */
        .no-results {
            text-align: center;
            padding: 2rem;
            background: var(--card-bg);
            border-radius: 1rem;
            color: var(--text-secondary);
        }

        /* Toast */
        .toast-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1100;
        }

        .toast-custom {
            background: var(--card-bg);
            padding: 1rem 1.5rem;
            border-radius: 1rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
            transform: translateX(400px);
            transition: transform 0.3s ease;
            border: 1px solid var(--border-color);
            color: var(--text-primary);
        }

        .toast-custom.show { transform: translateX(0); }
        .toast-custom.success { border-left: 4px solid var(--success); }
        .toast-custom.error { border-left: 4px solid var(--danger); }

        /* Responsive */
        @media (max-width: 768px) {
            .hero-section h1 { font-size: 1.5rem; }
            .quick-links { grid-template-columns: repeat(2, 1fr); }
            .search-box input { padding: 0.7rem 1rem; }
            .search-box button { padding: 0.7rem 1rem; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }

        @media (max-width: 480px) {
            .quick-links { grid-template-columns: 1fr; }
            .hero-section { padding: 2rem 1rem; }
            .section-title { font-size: 1.2rem; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="<?php echo isset($_SESSION['user_id']) && $_SESSION['role'] === 'student' ? 'student_dashboard.php' : 'index.php'; ?>">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'student'): ?>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="student_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="hostels.php">
                        <i class="fas fa-building me-1"></i> Browse
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="my_rentals.php">
                        <i class="fas fa-file-contract me-1"></i> Bookings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="profile.php">
                        <i class="fas fa-user me-1"></i> Profile
                    </a>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="index.php">
                        <i class="fas fa-home me-1"></i> Home
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="login.php">
                        <i class="fas fa-sign-in-alt me-1"></i> Login
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="register.php">
                        <i class="fas fa-user-plus me-1"></i> Register
                    </a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'student'): ?>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-primary-custom px-3 py-2" href="logout.php">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<section class="hero-section">
    <i class="fas fa-graduation-cap"></i>
    <h1>Student Guide</h1>
    <p>Everything you need to know about using Hostel Connect</p>
</section>

<div class="main-container">
    <div class="container">
        <!-- Search Box -->
        <div class="search-container">
            <form method="GET" action="">
                <div class="search-box">
                    <input type="text" name="search" placeholder="Search for help topics..." value="<?php echo htmlspecialchars($search_query); ?>">
                    <button type="submit"><i class="fas fa-search me-2"></i> Search</button>
                </div>
            </form>
        </div>

        <!-- Quick Links -->
        <div class="quick-links">
            <a href="#guides" class="quick-link">
                <i class="fas fa-rocket"></i>
                <span>Getting Started</span>
            </a>
            <a href="#faq" class="quick-link">
                <i class="fas fa-question-circle"></i>
                <span>FAQs</span>
            </a>
            <a href="#support" class="quick-link">
                <i class="fas fa-headset"></i>
                <span>Support</span>
            </a>
            <?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'student'): ?>
            <a href="report_issue.php" class="quick-link">
                <i class="fas fa-exclamation-triangle"></i>
                <span>Report Issue</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- Search Results -->
        <?php if (!empty($search_query) && (count($search_results_guides) > 0 || count($search_results_faqs) > 0)): ?>
            <div class="search-results mb-4">
                <strong><i class="fas fa-search me-2"></i> Search Results for: "<?php echo htmlspecialchars($search_query); ?>"</strong>
                <p class="mb-0 mt-1">Found <?php echo count($search_results_guides) + count($search_results_faqs); ?> results</p>
            </div>

            <?php foreach ($search_results_guides as $guide): ?>
                <div class="guide-card" onclick="toggleGuide(this)">
                    <div class="guide-title">
                        <i class="<?php echo $guide['icon']; ?>"></i> <?php echo htmlspecialchars($guide['title']); ?>
                    </div>
                    <div class="guide-preview">
                        <?php 
                        $plain_content = strip_tags($guide['content']);
                        echo htmlspecialchars(substr($plain_content, 0, 150)) . '...';
                        ?>
                    </div>
                    <div class="guide-content">
                        <?php echo html_entity_decode($guide['content']); ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php foreach ($search_results_faqs as $faq): ?>
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFAQ(this)">
                        <span><?php echo htmlspecialchars($faq['question']); ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <?php echo html_entity_decode($faq['answer']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php elseif (!empty($search_query)): ?>
            <div class="no-results">
                <i class="fas fa-search fa-2x mb-2 d-block" style="color: var(--text-secondary);"></i>
                <h5>No results found</h5>
                <p>Try different keywords or browse the guides below.</p>
            </div>
        <?php endif; ?>

        <!-- Getting Started Guides -->
        <div id="guides">
            <h2 class="section-title">
                <i class="fas fa-rocket"></i> Getting Started Guides
            </h2>
            
            <?php if ($guides && $guides->num_rows > 0): ?>
                <?php while ($guide = $guides->fetch_assoc()): ?>
                    <div class="guide-card" onclick="toggleGuide(this)">
                        <div class="guide-title">
                            <i class="<?php echo $guide['icon']; ?>"></i> <?php echo htmlspecialchars($guide['title']); ?>
                        </div>
                        <div class="guide-preview">
                            <?php 
                            $plain_content = strip_tags($guide['content']);
                            echo htmlspecialchars(substr($plain_content, 0, 150)) . '...';
                            ?>
                        </div>
                        <div class="guide-content">
                            <?php echo html_entity_decode($guide['content']); ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="guide-card" onclick="toggleGuide(this)">
                    <div class="guide-title"><i class="fas fa-info-circle"></i> Welcome to Hostel Connect</div>
                    <div class="guide-preview">Learn how to use the Hostel Connect platform...</div>
                    <div class="guide-content">
                        <h3>Welcome to Hostel Connect!</h3>
                        <p>Here's how to get started:</p>
                        <ol>
                            <li>Register an account</li>
                            <li>Search for your preferred Hostel and pay the service fee</li>
                            <li>Proceed to the landlord payment page</li>
                            <li>Make room payment to your landlord account</li>
                            <li>Wait for room confirmation by your landlord to secure your booking</li>
                        </ol>
                        <p>Contact support if you need any assistance!</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- FAQ Section -->
        <div id="faq" class="mt-4">
            <h2 class="section-title">
                <i class="fas fa-question-circle"></i> Frequently Asked Questions
            </h2>
            
            <?php if ($faqs && $faqs->num_rows > 0): ?>
                <?php while ($faq = $faqs->fetch_assoc()): ?>
                    <div class="faq-item">
                        <div class="faq-question" onclick="toggleFAQ(this)">
                            <span><?php echo htmlspecialchars($faq['question']); ?></span>
                            <i class="fas fa-chevron-down"></i>
                        </div>
                        <div class="faq-answer">
                            <?php echo html_entity_decode($faq['answer']); ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFAQ(this)">
                        <span>How do I pay the service fee?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">Go to your dashboard and click "Pay Service Fee". Complete payment via Paystack.</div>
                </div>
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFAQ(this)">
                        <span>How do I book a room?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">Browse hostels, select a room, enter your service fee code, and complete payment.</div>
                </div>
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFAQ(this)">
                        <span>What if I have issues with my landlord?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">Contact our support team at <a href="mailto:support@hostelconnect@gmail.com">support@hostelconnect@gmail.com</a> and we will help resolve the issue.</div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Contact Support -->
        <div id="support" class="support-box">
            <i class="fas fa-headset"></i>
            <h3>Need More Help?</h3>
            <p>Our support team is here to assist you</p>
            <div>
                <a href="mailto:support@hostelconnect@gmail.com" class="btn-custom btn-primary-custom">
                    <i class="fas fa-envelope me-2"></i> Email Support
                </a>
                <?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'student'): ?>
                    <a href="report_issue.php" class="btn-custom btn-success-custom">
                        <i class="fas fa-exclamation-triangle me-2"></i> Report Issue
                    </a>
                <?php endif; ?>
            </div>
            <p class="mt-3 small">
                <i class="fas fa-clock me-1"></i> Support Hours: Monday - Friday, 9AM - 6PM
            </p>
        </div>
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
            showToast(newTheme === 'dark' ? 'Dark mode enabled' : 'Light mode enabled', 'success');
        });
    }

    // Guide Toggle
    function toggleGuide(element) {
        const content = element.querySelector('.guide-content');
        if (content) {
            content.classList.toggle('show');
        }
    }

    // FAQ Toggle
    function toggleFAQ(element) {
        const answer = element.nextElementSibling;
        const icon = element.querySelector('i');
        if (answer) {
            answer.classList.toggle('show');
            if (icon) {
                icon.style.transform = answer.classList.contains('show') ? 'rotate(180deg)' : 'rotate(0)';
                icon.style.transition = 'transform 0.3s';
            }
        }
    }

    // Toast Notification
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const toast = document.createElement('div');
        toast.className = `toast-custom ${type}`;
        toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i><div>${message}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }

    // Smooth scroll for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });

    // Open first guide if hash is #guides
    document.addEventListener('DOMContentLoaded', function() {
        if (window.location.hash === '#guides') {
            const firstGuide = document.querySelector('.guide-card .guide-content');
            if (firstGuide) {
                firstGuide.classList.add('show');
            }
        }
    });

    <?php if (isset($_SESSION['success'])): ?>
    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
    <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
    showToast('<?php echo addslashes($_SESSION['error']); ?>', 'error');
    <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>