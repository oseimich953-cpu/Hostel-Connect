<?php
session_start();
include 'config.php';

// Get current page for active navigation
$current_page = 'terms';

// Get user info if logged in
$user_logged_in = isset($_SESSION['user_id']);
$user_role = $_SESSION['role'] ?? '';
$user_name = $_SESSION['full_name'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Terms and Conditions - Hostel Connect</title>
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
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
            background-attachment: fixed;
            min-height: 100vh;
        }

        /* Navbar */
        .navbar-custom {
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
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

        /* Card */
        .terms-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1.5rem;
            text-align: center;
            color: white;
        }

        .card-header-custom h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .card-header-custom p {
            font-size: 0.8rem;
            opacity: 0.9;
            margin-bottom: 0;
        }

        .card-body-custom {
            padding: 1.5rem;
        }

        /* Last Updated */
        .last-updated {
            font-size: 0.75rem;
            color: var(--text-secondary);
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
            margin-bottom: 1.5rem;
            text-align: right;
        }

        /* Sections */
        .section {
            margin-bottom: 1.5rem;
        }

        .section h2 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section h2 i {
            color: var(--primary-orange);
            font-size: 1.1rem;
        }

        .section p {
            font-size: 0.85rem;
            color: var(--text-secondary);
            line-height: 1.6;
            margin-bottom: 0.5rem;
        }

        .section ul {
            margin-left: 1.5rem;
            margin-bottom: 0.5rem;
        }

        .section li {
            font-size: 0.85rem;
            color: var(--text-secondary);
            line-height: 1.6;
            margin-bottom: 0.25rem;
        }

        /* Highlight Box */
        .highlight-box {
            background: rgba(59,130,246,0.1);
            padding: 1rem;
            border-radius: 0.75rem;
            margin: 1rem 0;
            border-left: 3px solid var(--primary-orange);
        }

        .highlight-box p {
            margin-bottom: 0.5rem;
        }

        .highlight-box p:last-child {
            margin-bottom: 0;
        }

        .highlight-box strong {
            color: var(--primary-orange);
        }

        /* Button */
        .btn-primary-custom {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            padding: 0.6rem 1.5rem;
            border-radius: 0.5rem;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.85rem;
            transition: all 0.3s;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
            color: white;
        }

        /* Footer */
        .footer {
            text-align: center;
            padding: 1.5rem;
            color: rgba(255,255,255,0.7);
            font-size: 0.8rem;
        }

        .footer a {
            color: white;
            text-decoration: none;
        }

        .footer a:hover {
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .card-body-custom { padding: 1rem; }
            .section h2 { font-size: 0.9rem; }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar-custom navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="<?php echo $user_logged_in ? ($user_role == 'student' ? 'student_dashboard.php' : ($user_role == 'landlord' ? 'landlord_dashboard.php' : 'index.php')) : 'index.php'; ?>">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <?php if ($user_logged_in): ?>
                    <?php if ($user_role == 'student'): ?>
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
                    <?php elseif ($user_role == 'landlord'): ?>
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
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom px-3 py-2" href="profile.php">
                            <i class="fas fa-user me-1"></i> Profile
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom px-3 py-2" href="logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> Logout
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="help.php">
                        <i class="fas fa-question-circle me-1"></i> Help
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="contact.php">
                        <i class="fas fa-envelope me-1"></i> Contact
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <div class="terms-card">
            <div class="card-header-custom">
                <h1><i class="fas fa-file-contract"></i> Terms and Conditions</h1>
                <p>Please read these terms carefully before using our platform</p>
            </div>
            <div class="card-body-custom">
                <div class="last-updated">
                    <i class="fas fa-calendar-alt me-1"></i> Last Updated: May 17, 2026
                </div>

                <!-- 1. Acceptance of Terms -->
                <div class="section">
                    <h2><i class="fas fa-handshake"></i> 1. Acceptance of Terms</h2>
                    <p>By accessing or using Hostel Connect ("the Platform"), you agree to be bound by these Terms and Conditions. If you do not agree to these terms, please do not use our services.</p>
                </div>

                <!-- 2. User Accounts -->
                <div class="section">
                    <h2><i class="fas fa-user-graduate"></i> 2. User Accounts</h2>
                    <p>To use our services, you must create an account. You are responsible for:</p>
                    <ul>
                        <li>Maintaining the confidentiality of your login credentials</li>
                        <li>All activities that occur under your account</li>
                        <li>Providing accurate and complete information during registration</li>
                        <li>Notifying us immediately of any unauthorized use of your account</li>
                    </ul>
                </div>

                <!-- 3. Booking and Payments -->
                <div class="section">
                    <h2><i class="fas fa-building"></i> 3. Booking and Payments</h2>
                    <p>Students can browse hostels and book rooms through the platform. Key terms include:</p>
                    <ul>
                        <li>Room fees are set by landlords and reviewed by our team</li>
                        <li>Payments are processed through our secure payment gateway</li>
                        <li>A one-time service fee applies for students using the platform</li>
                        <li>Receipts must be uploaded for verification within 48 hours of booking</li>
                        <li>Landlords have 24-48 hours to verify receipts</li>
                    </ul>
                </div>

                <!-- 4. Cancellation and Refund Policy -->
                <div class="section">
                    <h2><i class="fas fa-ban"></i> 4. Cancellation and Refund Policy</h2>
                    <p><strong>Cancellation by Student:</strong></p>
                    <ul>
                        <li>Bookings can be cancelled within 24 hours of confirmation for a full refund</li>
                        <li>Cancellations after 24 hours may incur a fee</li>
                        <li>No refunds for no-shows</li>
                    </ul>
                    <p><strong>Cancellation by Landlord:</strong></p>
                    <ul>
                        <li>If a landlord cancels a confirmed booking, a full refund will be issued</li>
                        <li>The landlord may be subject to penalties for excessive cancellations</li>
                    </ul>
                </div>

                <!-- 5. User Conduct -->
                <div class="section">
                    <h2><i class="fas fa-shield-alt"></i> 5. User Conduct</h2>
                    <p>Users agree not to:</p>
                    <ul>
                        <li>Use the platform for any illegal purpose</li>
                        <li>Harass, abuse, or harm other users</li>
                        <li>Impersonate any person or entity</li>
                        <li>Upload false or misleading information</li>
                        <li>Attempt to gain unauthorized access to our systems</li>
                    </ul>
                </div>

                <!-- 6. Privacy and Data Protection -->
                <div class="section">
                    <h2><i class="fas fa-lock"></i> 6. Privacy and Data Protection</h2>
                    <p>Your privacy is important to us. Please review our <a href="privacy.php" style="color: var(--primary-orange);">Privacy Policy</a> to understand how we collect, use, and protect your personal information.</p>
                </div>

                <!-- 7. Disclaimers and Limitation of Liability -->
                <div class="section">
                    <h2><i class="fas fa-gavel"></i> 7. Disclaimers and Limitation of Liability</h2>
                    <div class="highlight-box">
                        <p><strong>Disclaimer:</strong> Hostel Connect provides a platform for connecting students with hostel accommodations. We are not responsible for the quality, safety, or legality of any hostel listing.</p>
                        <p><strong>Limitation of Liability:</strong> To the maximum extent permitted by law, Hostel Connect shall not be liable for any indirect, incidental, or consequential damages arising from your use of the platform.</p>
                    </div>
                </div>

                <!-- 8. Modification of Terms -->
                <div class="section">
                    <h2><i class="fas fa-file-signature"></i> 8. Modification of Terms</h2>
                    <p>We reserve the right to modify these terms at any time. Changes will be effective immediately upon posting. Your continued use of the platform constitutes acceptance of the modified terms.</p>
                </div>

                <!-- 9. Contact Information -->
                <div class="section">
                    <h2><i class="fas fa-phone-alt"></i> 9. Contact Information</h2>
                    <p>If you have any questions about these Terms, please contact us:</p>
                    <ul>
                        <li>Email: support@hostelconnect.com</li>
                        <li>Phone: +233 (0) 54 451 7407</li>
                        <li>Address: Asante-Mampong, Ashanti Region, Ghana</li>
                    </ul>
                </div>

                <!-- Back Button -->
                <div class="text-center mt-4">
                    <a href="<?php echo $user_logged_in ? ($user_role == 'student' ? 'student_dashboard.php' : ($user_role == 'landlord' ? 'landlord_dashboard.php' : 'index.php')) : 'index.php'; ?>" class="btn-primary-custom">
                        <i class="fas fa-arrow-left me-2"></i> Back to Home
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<div class="footer">
    <p>&copy; <?php echo date('Y'); ?> Hostel Connect. All rights reserved.</p>
    <p class="mt-2">
        <a href="terms.php">Terms</a> | 
        <a href="privacy.php">Privacy</a> | 
        <a href="help.php">Help</a> | 
        <a href="contact.php">Contact</a>
    </p>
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
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>