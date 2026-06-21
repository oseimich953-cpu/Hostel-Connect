<?php
session_start();
include 'config.php';

$current_page = 'privacy';
$user_logged_in = isset($_SESSION['user_id']);
$user_role = $_SESSION['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Privacy Policy - Hostel Connect</title>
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
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-600: #475569;
            --gray-800: #1e293b;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
            background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Modern Navbar */
        .navbar-custom {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: var(--shadow-md);
            padding: 0.75rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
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
            background-clip: unset;
            color: #3b82f6;
        }

        .nav-link-custom {
            color: #475569;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            transition: all 0.3s;
            margin: 0 0.25rem;
        }

        .nav-link-custom:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            transform: translateY(-2px);
        }

        .nav-link-custom.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .btn-logout {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
        }

        .btn-logout:hover {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
        }

        /* Main Container */
        .main-container {
            flex: 1;
            padding: 3rem 1rem;
        }

        /* Privacy Card */
        .privacy-card {
            background: white;
            border-radius: 2rem;
            overflow: hidden;
            box-shadow: var(--shadow-xl);
            animation: fadeInUp 0.6s ease;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Card Header */
        .privacy-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 2rem;
            text-align: center;
            color: white;
        }

        .privacy-icon {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.4); }
            70% { box-shadow: 0 0 0 15px rgba(59, 130, 246, 0); }
            100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0); }
        }

        .privacy-icon i {
            font-size: 2.5rem;
            color: white;
        }

        .privacy-header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .privacy-header .last-updated {
            opacity: 0.9;
            font-size: 0.85rem;
        }

        /* Card Body */
        .privacy-body {
            padding: 2rem;
        }

        /* Section Styles */
        .privacy-section {
            margin-bottom: 2rem;
            padding: 1.25rem;
            background: var(--gray-50);
            border-radius: 1rem;
            transition: all 0.3s;
            border-left: 4px solid #3b82f6;
        }

        .privacy-section:hover {
            transform: translateX(5px);
            box-shadow: var(--shadow-md);
        }

        .privacy-section h2 {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .privacy-section h2 i {
            width: 35px;
            height: 35px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            color: white;
        }

        .privacy-section p {
            color: var(--gray-600);
            line-height: 1.7;
            margin-bottom: 0.75rem;
            font-size: 0.95rem;
        }

        .privacy-section ul {
            margin-left: 1.5rem;
            margin-bottom: 0;
        }

        .privacy-section li {
            color: var(--gray-600);
            line-height: 1.7;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .privacy-section li i {
            color: #3b82f6;
            margin-right: 0.5rem;
            font-size: 0.8rem;
        }

        /* Button */
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            text-decoration: none;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
        }

        .btn-back:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(30, 58, 138, 0.3);
            color: white;
        }

        /* Footer */
        .footer-custom {
            background: rgba(0, 0, 0, 0.8);
            color: rgba(255, 255, 255, 0.7);
            text-align: center;
            padding: 1.5rem;
            font-size: 0.85rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .navbar-nav {
                padding-top: 1rem;
            }
            .nav-link-custom {
                text-align: center;
                margin: 0.25rem 0;
            }
            .privacy-header {
                padding: 1.5rem;
            }
            .privacy-header h1 {
                font-size: 1.5rem;
            }
            .privacy-body {
                padding: 1.25rem;
            }
            .privacy-section {
                padding: 1rem;
            }
            .privacy-section h2 {
                font-size: 1.1rem;
            }
        }

        @media (max-width: 576px) {
            .main-container {
                padding: 1rem;
            }
            .privacy-section h2 i {
                width: 30px;
                height: 30px;
                font-size: 0.85rem;
            }
        }
    </style>
</head>
<body>

<!-- Modern Navbar with Bootstrap -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="<?php echo $user_logged_in ? ($user_role == 'student' ? 'student_dashboard.php' : ($user_role == 'landlord' ? 'landlord_dashboard.php' : 'index.php')) : 'index.php'; ?>">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-1">
                <?php if ($user_logged_in): ?>
                    <?php if ($user_role == 'student'): ?>
                        <li class="nav-item">
                            <a class="nav-link nav-link-custom" href="student_dashboard.php">
                                <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link nav-link-custom" href="hostels.php">
                                <i class="fas fa-building me-1"></i> Browse
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link nav-link-custom" href="my_rentals.php">
                                <i class="fas fa-file-contract me-1"></i> Bookings
                            </a>
                        </li>
                    <?php elseif ($user_role == 'landlord'): ?>
                        <li class="nav-item">
                            <a class="nav-link nav-link-custom" href="landlord_dashboard.php">
                                <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                            </a>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="profile.php">
                            <i class="fas fa-user me-1"></i> Profile
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom btn-logout" href="logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> Logout
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="index.php">
                            <i class="fas fa-home me-1"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="login.php">
                            <i class="fas fa-sign-in-alt me-1"></i> Login
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="register.php">
                            <i class="fas fa-user-plus me-1"></i> Register
                        </a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom" href="help.php">
                        <i class="fas fa-question-circle me-1"></i> Help
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom active" href="terms.php">
                        <i class="fas fa-file-contract me-1"></i> Terms
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main class="main-container">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="privacy-card">
                    <!-- Header -->
                    <div class="privacy-header">
                        <div class="privacy-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h1>Privacy Policy</h1>
                        <div class="last-updated">
                            <i class="fas fa-calendar-alt me-1"></i> Last Updated: May 17, 2026
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="privacy-body">
                        <div class="privacy-section">
                            <h2><i class="fas fa-database"></i> 1. Information We Collect</h2>
                            <p>We collect information you provide directly to us, including:</p>
                            <ul class="list-unstyled">
                                <li><i class="fas fa-check-circle"></i> Name, email address, phone number, and profile information</li>
                                <li><i class="fas fa-check-circle"></i> Payment information (processed securely through Paystack)</li>
                                <li><i class="fas fa-check-circle"></i> Booking history and preferences</li>
                                <li><i class="fas fa-check-circle"></i> Communications with landlords and support</li>
                            </ul>
                        </div>

                        <div class="privacy-section">
                            <h2><i class="fas fa-chart-line"></i> 2. How We Use Your Information</h2>
                            <p>We use your information to:</p>
                            <ul class="list-unstyled">
                                <li><i class="fas fa-check-circle"></i> Process bookings and payments</li>
                                <li><i class="fas fa-check-circle"></i> Communicate with you about your bookings</li>
                                <li><i class="fas fa-check-circle"></i> Improve our services</li>
                                <li><i class="fas fa-check-circle"></i> Send important notifications and updates</li>
                                <li><i class="fas fa-check-circle"></i> Comply with legal obligations</li>
                            </ul>
                        </div>

                        <div class="privacy-section">
                            <h2><i class="fas fa-share-alt"></i> 3. Information Sharing</h2>
                            <p>We may share your information with:</p>
                            <ul class="list-unstyled">
                                <li><i class="fas fa-check-circle"></i> Landlords when you book their properties</li>
                                <li><i class="fas fa-check-circle"></i> Payment processors (Paystack) to handle transactions</li>
                                <li><i class="fas fa-check-circle"></i> Service providers who assist in our operations</li>
                                <li><i class="fas fa-check-circle"></i> Law enforcement when required by law</li>
                            </ul>
                        </div>

                        <div class="privacy-section">
                            <h2><i class="fas fa-cookie-bite"></i> 4. Cookies and Tracking</h2>
                            <p>We use cookies to enhance your experience, remember your preferences, and analyze site traffic. You can control cookie settings through your browser.</p>
                        </div>

                        <div class="privacy-section">
                            <h2><i class="fas fa-user-secret"></i> 5. Data Security</h2>
                            <p>We implement appropriate technical and organizational measures to protect your personal information against unauthorized access, alteration, disclosure, or destruction.</p>
                        </div>

                        <div class="privacy-section">
                            <h2><i class="fas fa-child"></i> 6. Children's Privacy</h2>
                            <p>Our services are not intended for individuals under 18 years of age. We do not knowingly collect personal information from children.</p>
                        </div>

                        <div class="privacy-section">
                            <h2><i class="fas fa-envelope"></i> 7. Contact Us</h2>
                            <p>If you have questions about this Privacy Policy, please contact us:</p>
                            <ul class="list-unstyled">
                                <li><i class="fas fa-envelope me-2"></i> Email: privacy@hostelconnect.com</li>
                                <li><i class="fas fa-phone me-2"></i> Phone: +233 (0) 54 451 7407</li>
                            </ul>
                        </div>

                        <!-- Back Button -->
                        <div class="text-center mt-4">
                            <a href="<?php echo $user_logged_in ? ($user_role == 'student' ? 'student_dashboard.php' : ($user_role == 'landlord' ? 'landlord_dashboard.php' : 'index.php')) : 'index.php'; ?>" class="btn-back">
                                <i class="fas fa-arrow-left"></i> Back to Home
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Footer -->
<footer class="footer-custom">
    <div class="container">
        <p class="mb-0">&copy; <?php echo date('Y'); ?> Hostel Connect. All rights reserved.</p>
    </div>
</footer>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>