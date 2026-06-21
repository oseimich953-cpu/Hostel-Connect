<?php
session_start();
include 'config.php';

// Get statistics for display
$stats = [];

// Get total hostels count
$hostel_result = $conn->query("SELECT COUNT(*) as count FROM hostels WHERE is_active = 1");
$stats['total_hostels'] = $hostel_result ? $hostel_result->fetch_assoc()['count'] : 0;

// Get total students count
$student_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'student'");
$stats['total_students'] = $student_result ? $student_result->fetch_assoc()['count'] : 0;

// Get available rooms count
$room_result = $conn->query("SELECT COUNT(*) as count FROM rooms WHERE is_available = 1 AND is_active = 1");
$stats['available_rooms'] = $room_result ? $room_result->fetch_assoc()['count'] : 0;

// Get satisfied students (those with completed bookings)
$satisfied_result = $conn->query("SELECT COUNT(DISTINCT user_id) as count FROM occupants WHERE status = 'completed'");
$stats['satisfied_students'] = $satisfied_result ? $satisfied_result->fetch_assoc()['count'] : 0;

// Get featured hostels
$featured_hostels = $conn->query("SELECT * FROM hostels WHERE is_active = 1 ORDER BY id DESC LIMIT 3");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Hostel Connect - Find Your Perfect Accommodation</title>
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
            overflow-x: hidden;
            background: var(--gray-50);
        }

        /* Hero Section with Background Image - NO GRADIENT OVERLAY */
        .hero {
            position: relative;
            background: url('https://images.unsplash.com/photo-1555854877-bab0e564b8d5?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80') no-repeat center center/cover;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Dark overlay for text readability - subtle and clean */
        .hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1;
        }

        .hero > * {
            position: relative;
            z-index: 2;
        }

        /* Modern Navbar - Transparent */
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

        .btn-nav {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white !important;
            border-radius: 50px;
            padding: 0.5rem 1.2rem !important;
        }

        .btn-nav:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        /* Hero Content */
        .hero-content {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 4rem 2rem;
        }

        .hero-text {
            max-width: 800px;
            color: white;
        }

        .hero-text h1 {
            font-size: 3.5rem;
            font-weight: 800;
            margin-bottom: 1rem;
            animation: fadeInUp 0.8s ease;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .hero-text p {
            font-size: 1.2rem;
            margin-bottom: 2rem;
            opacity: 0.95;
            animation: fadeInUp 1s ease;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.3);
        }

        .hero-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
            animation: fadeInUp 1.2s ease;
        }

        .btn-hero {
            display: inline-block;
            padding: 0.9rem 2rem;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-hero-primary {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            box-shadow: 0 4px 15px rgba(249, 115, 22, 0.4);
        }

        .btn-hero-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(249, 115, 22, 0.5);
            color: white;
        }

        .btn-hero-secondary {
            background: rgba(0, 0, 0, 0.5);
            color: white;
            backdrop-filter: blur(5px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .btn-hero-secondary:hover {
            background: rgba(0, 0, 0, 0.7);
            transform: translateY(-3px);
            color: white;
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

        /* Stats Container */
        .stats-container {
            margin-top: -3rem;
            position: relative;
            z-index: 10;
            padding: 0 1rem;
        }

        .stats-card {
            background: white;
            border-radius: 2rem;
            padding: 2rem;
            box-shadow: var(--shadow-xl);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            transition: all 0.3s;
        }

        .stat-item:hover {
            transform: translateY(-5px);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .stat-label {
            color: var(--gray-600);
            font-size: 0.9rem;
            margin-top: 0.5rem;
            font-weight: 500;
        }

        /* Section Styles */
        .section-padding {
            padding: 5rem 0;
        }

        .section-title {
            text-align: center;
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
        }

        .section-subtitle {
            text-align: center;
            color: var(--gray-600);
            margin-bottom: 3rem;
            font-size: 1rem;
        }

        /* Feature Cards */
        .feature-card {
            background: white;
            padding: 2rem;
            border-radius: 1.5rem;
            text-align: center;
            transition: all 0.3s;
            border: 1px solid var(--gray-200);
            height: 100%;
        }

        .feature-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .feature-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, rgba(30, 58, 138, 0.1), rgba(59, 130, 246, 0.1));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
        }

        .feature-icon i {
            font-size: 2.5rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .feature-card h3 {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 0.75rem;
            color: var(--gray-800);
        }

        .feature-card p {
            color: var(--gray-600);
            line-height: 1.6;
        }

        /* Hostel Cards */
        .hostel-card {
            background: white;
            border-radius: 1.5rem;
            overflow: hidden;
            transition: all 0.3s;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--gray-200);
            height: 100%;
        }

        .hostel-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-xl);
        }

        .hostel-image {
            height: 220px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .hostel-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .hostel-image i {
            font-size: 3rem;
            color: rgba(255, 255, 255, 0.5);
        }

        .hostel-info {
            padding: 1.5rem;
        }

        .hostel-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .hostel-location {
            color: var(--gray-600);
            font-size: 0.85rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .hostel-price {
            color: var(--primary-orange);
            font-weight: 700;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .btn-book {
            display: inline-block;
            padding: 0.6rem 1.5rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            text-decoration: none;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
            width: 100%;
            text-align: center;
        }

        .btn-book:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            color: white;
        }

        /* Steps */
        .step-card {
            text-align: center;
            padding: 2rem;
            background: white;
            border-radius: 1.5rem;
            transition: all 0.3s;
            border: 1px solid var(--gray-200);
            height: 100%;
        }

        .step-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
        }

        .step-number {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            font-weight: 700;
            margin: 0 auto 1rem;
        }

        .step-card h4 {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--gray-800);
        }

        .step-card p {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Testimonials */
        .testimonial-card {
            background: white;
            padding: 1.5rem;
            border-radius: 1.5rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--gray-200);
            height: 100%;
            transition: all 0.3s;
        }

        .testimonial-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .testimonial-text {
            color: var(--gray-600);
            line-height: 1.7;
            margin-bottom: 1rem;
            font-style: italic;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-top: 1rem;
        }

        .testimonial-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        .testimonial-name {
            font-weight: 700;
            color: var(--gray-800);
        }

        .testimonial-role {
            font-size: 0.75rem;
            color: var(--gray-600);
        }

        /* CTA Section */
        .cta-section {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border-radius: 2rem;
            padding: 3rem;
            text-align: center;
            color: white;
        }

        .cta-section h3 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .cta-section p {
            margin-bottom: 2rem;
            opacity: 0.95;
        }

        .btn-cta {
            display: inline-block;
            padding: 0.8rem 2rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            text-decoration: none;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-cta:hover {
            background: white;
            color: #1e3a8a;
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        /* Footer */
        .footer {
            background: #0f172a;
            color: white;
            padding: 3rem 0 1rem;
            margin-top: 3rem;
        }

        .footer h4 {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .footer p, .footer a {
            color: #94a3b8;
            font-size: 0.85rem;
            line-height: 1.7;
            text-decoration: none;
        }

        .footer a:hover {
            color: var(--primary-orange);
        }

        .social-links {
            display: flex;
            gap: 0.75rem;
            margin-top: 1rem;
        }

        .social-links a {
            width: 35px;
            height: 35px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .social-links a:hover {
            background: var(--primary-orange);
            transform: translateY(-3px);
        }

        .copyright {
            text-align: center;
            padding-top: 2rem;
            margin-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: #94a3b8;
            font-size: 0.8rem;
        }

        /* Responsive */
        @media (max-width: 991px) {
            .hero-text h1 {
                font-size: 2.5rem;
            }
            .section-padding {
                padding: 3rem 0;
            }
        }

        @media (max-width: 768px) {
            .hero-text h1 {
                font-size: 2rem;
            }
            .hero-text p {
                font-size: 1rem;
            }
            .section-title {
                font-size: 1.8rem;
            }
            .stats-card {
                padding: 1.5rem;
            }
            .cta-section {
                padding: 2rem;
            }
            .cta-section h3 {
                font-size: 1.5rem;
            }
        }

        @media (max-width: 576px) {
            .hero-buttons {
                flex-direction: column;
                align-items: center;
            }
            .btn-hero {
                width: 100%;
                text-align: center;
            }
            .stat-number {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>

<!-- Hero Section with Background Image - CLEAR IMAGE, NO GRADIENT OVERLAY -->
<section class="hero" id="home">
    <!-- Navigation -->
    <nav class="navbar navbar-custom navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-home me-2"></i>Hostel Connect
            </a>
            <i>V2.0</i>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center gap-1">
                    <li class="nav-item"><a class="nav-link nav-link-custom" href="#home">Home</a></li>
                    <li class="nav-item"><a class="nav-link nav-link-custom" href="#features">Features</a></li>
                    <li class="nav-item"><a class="nav-link nav-link-custom" href="#hostels">Hostels</a></li>
                    <li class="nav-item"><a class="nav-link nav-link-custom" href="#how-it-works">How It Works</a></li>
                    <li class="nav-item"><a class="nav-link nav-link-custom" href="#testimonials">Testimonials</a></li>
                    <li class="nav-item"><a class="nav-link nav-link-custom" href="help.php">Help</a></li>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <li class="nav-item"><a class="nav-link btn-nav" href="admin_dashboard.php">Dashboard</a></li>
                        <?php elseif ($_SESSION['role'] === 'landlord'): ?>
                            <li class="nav-item"><a class="nav-link btn-nav" href="landlord_dashboard.php">Dashboard</a></li>
                        <?php else: ?>
                            <li class="nav-item"><a class="nav-link btn-nav" href="student_dashboard.php">Dashboard</a></li>
                        <?php endif; ?>
                        <li class="nav-item"><a class="nav-link btn-nav" href="logout.php">Logout</a></li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link btn-nav" href="login.php">Login</a></li>
                        <li class="nav-item"><a class="nav-link btn-nav" href="register.php">Register</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Content -->
    <div class="hero-content">
        <div class="container">
            <div class="hero-text mx-auto">
                <h1>Find Your Perfect Accommodation</h1>
                <p>Connect with trusted hostels, book rooms easily, and enjoy a comfortable stay near your campus.</p>
                <div class="hero-buttons">
                    <a href="register.php" class="btn-hero btn-hero-primary">Get Started <i class="fas fa-arrow-right ms-2"></i></a>
                    <a href="#features" class="btn-hero btn-hero-secondary">Learn More <i class="fas fa-chevron-down ms-2"></i></a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Statistics -->
<div class="stats-container">
    <div class="container">
        <div class="stats-card">
            <div class="row g-4">
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo number_format($stats['total_hostels']); ?>+</div>
                        <div class="stat-label">Verified Hostels</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo number_format($stats['available_rooms']); ?>+</div>
                        <div class="stat-label">Available Rooms</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo number_format($stats['total_students']); ?>+</div>
                        <div class="stat-label">Happy Students</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo number_format($stats['satisfied_students']); ?>+</div>
                        <div class="stat-label">Satisfied Students</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Features Section -->
<section id="features" class="section-padding">
    <div class="container">
        <h2 class="section-title">Why Choose Hostel Connect?</h2>
        <p class="section-subtitle">We make finding accommodation simple, safe, and convenient</p>

        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-check-circle"></i></div>
                    <h3>Verified Hostels</h3>
                    <p>All hostels are verified by our team to ensure quality and safety standards.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-credit-card"></i></div>
                    <h3>Secure Online Payments</h3>
                    <p>COMING SOON</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-headset"></i></div>
                    <h3>24/7 Support</h3>
                    <p>Our dedicated support team is always ready to assist you with any issues.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <h3>Prime Locations</h3>
                    <p>Hostels located near major campuses for your convenience.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-shield-alt"></i></div>
                    <h3>Safe & Secure</h3>
                    <p>All properties meet safety standards with 24/7 security.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-wifi"></i></div>
                    <h3>Modern Amenities</h3>
                    <p>Enjoy high-speed WiFi, study areas, and modern facilities.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Featured Hostels -->
<section id="hostels" class="section-padding" style="background: var(--gray-100);">
    <div class="container">
        <h2 class="section-title">Featured Hostels</h2>
        <p class="section-subtitle">Discover some of our most popular accommodations</p>

        <div class="row g-4">
            <?php if ($featured_hostels && $featured_hostels->num_rows > 0): ?>
                <?php while ($hostel = $featured_hostels->fetch_assoc()): ?>
                    <div class="col-lg-4 col-md-6">
                        <div class="hostel-card">
                            <div class="hostel-image">
                                <?php if (!empty($hostel['image_url']) && file_exists($hostel['image_url'])): ?>
                                    <img src="<?php echo $hostel['image_url']; ?>" alt="<?php echo htmlspecialchars($hostel['name']); ?>">
                                <?php else: ?>
                                    <i class="fas fa-building"></i>
                                <?php endif; ?>
                            </div>
                            <div class="hostel-info">
                                <h3 class="hostel-name"><?php echo htmlspecialchars($hostel['name']); ?></h3>
                                <div class="hostel-location">
                                    <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($hostel['location']); ?>, <?php echo htmlspecialchars($hostel['city'] ?? 'Asante-Mampong'); ?>
                                </div>
                                <div class="hostel-price">
                                    From ₵<?php echo number_format($hostel['price_per_year'], 2); ?>/year
                                </div>
                                <a href="register.php" class="btn-book">Book Now →</a>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-lg-4 col-md-6">
                    <div class="hostel-card">
                        <div class="hostel-image"><i class="fas fa-building"></i></div>
                        <div class="hostel-info">
                            <h3 class="hostel-name">Modern Student Hostel</h3>
                            <div class="hostel-location"><i class="fas fa-map-marker-alt"></i> Near Campus</div>
                            <div class="hostel-price">From ₵3,000/year</div>
                            <a href="register.php" class="btn-book">Book Now →</a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="hostel-card">
                        <div class="hostel-image"><i class="fas fa-building"></i></div>
                        <div class="hostel-info">
                            <h3 class="hostel-name">Comfort Lodge</h3>
                            <div class="hostel-location"><i class="fas fa-map-marker-alt"></i> Mampong Central</div>
                            <div class="hostel-price">From ₵3,500/year</div>
                            <a href="register.php" class="btn-book">Book Now →</a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="hostel-card">
                        <div class="hostel-image"><i class="fas fa-building"></i></div>
                        <div class="hostel-info">
                            <h3 class="hostel-name">Executive Hostel</h3>
                            <div class="hostel-location"><i class="fas fa-map-marker-alt"></i> University Area</div>
                            <div class="hostel-price">From ₵4,000/year</div>
                            <a href="register.php" class="btn-book">Book Now →</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- How It Works -->
<section id="how-it-works" class="section-padding">
    <div class="container">
        <h2 class="section-title">How It Works</h2>
        <p class="section-subtitle">Simple steps to find and book your perfect room</p>

        <div class="row g-4">
            <div class="col-lg-3 col-md-6">
                <div class="step-card">
                    <div class="step-number">1</div>
                    <h4>Create Account</h4>
                    <p>Register for free as a student to get started.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="step-card">
                    <div class="step-number">2</div>
                    <h4>Browse Hostels</h4>
                    <p>Search and compare hostels near your campus.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="step-card">
                    <div class="step-number">3</div>
                    <h4>Book Room</h4>
                    <p>Select your preferred room and complete booking.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="step-card">
                    <div class="step-number">4</div>
                    <h4>Move In</h4>
                    <p>Complete payment and start your stay.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Testimonials -->
<section id="testimonials" class="section-padding" style="background: var(--gray-100);">
    <div class="container">
        <h2 class="section-title">What Students Say</h2>
        <p class="section-subtitle">Real experiences from students who found their home with us</p>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="testimonial-card">
                    <div class="testimonial-text">
                        "Hostel Connect made finding accommodation so easy! I found a great room near my campus within days."
                    </div>
                    <div class="testimonial-author">
                        <div class="testimonial-avatar"><i class="fas fa-user"></i></div>
                        <div>
                            <div class="testimonial-name">Kwame Mensah</div>
                            <div class="testimonial-role">USTED - MAMPONG</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="testimonial-card">
                    <div class="testimonial-text">
                        "The platform is very user-friendly. I love how I can browse and compare different hostels before booking."
                    </div>
                    <div class="testimonial-author">
                        <div class="testimonial-avatar"><i class="fas fa-user"></i></div>
                        <div>
                            <div class="testimonial-name">Kwadwo Agyei</div>
                            <div class="testimonial-role">USTED - MAMPONG</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="testimonial-card">
                    <div class="testimonial-text">
                        "Secure payments and responsive support. I highly recommend Hostel Connect to all students."
                    </div>
                    <div class="testimonial-author">
                        <div class="testimonial-avatar"><i class="fas fa-user"></i></div>
                        <div>
                            <div class="testimonial-name">Michael Osei</div>
                            <div class="testimonial-role">USTED - MAMPONG</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="section-padding">
    <div class="container">
        <div class="cta-section">
            <h3>Ready to Find Your Perfect Room?</h3>
            <p>Join thousands of students who have found their home through Hostel Connect</p>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="student_dashboard.php" class="btn-cta">Go to Dashboard</a>
            <?php else: ?>
                <a href="register.php" class="btn-cta">Get Started Now</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <h4>Hostel Connect</h4>
                <p>Your trusted platform for finding quality student accommodation near campuses across Ghana.</p>
                <div class="social-links">
                    <a href="#"><i class="fab fa-facebook-f"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
            <div class="col-lg-2 col-md-6">
                <h4>Quick Links</h4>
                <p><a href="#home">Home</a></p>
                <p><a href="#features">Features</a></p>
                <p><a href="#hostels">Hostels</a></p>
                <p><a href="#how-it-works">How It Works</a></p>
            </div>
            <div class="col-lg-2 col-md-6">
                <h4>Support</h4>
                <p><a href="help.php">Help Center</a></p>
                <p><a href="terms.php">Terms of Service</a></p>
                <p><a href="privacy.php">Privacy Policy</a></p>
            </div>
            <div class="col-lg-4 col-md-6">
                <h4>Contact Info</h4>
                <p><i class="fas fa-envelope me-2"></i> hostelconect@gmail.com</p>
                <p><i class="fas fa-phone me-2"></i> +233 54 708 1195 / +233 53 193 0076</p>
                <p><i class="fas fa-map-marker-alt me-2"></i> Asante-Mampong</p>
            </div>
        </div>
        <div class="copyright">
            <p>&copy; <?php echo date('Y'); ?> Hostel Connect. All rights reserved.</p>
            <p>Software Developed By Magnanimous IT Consult.</p>
        </div>
    </div>
</footer>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });

    // Navbar scroll effect
    window.addEventListener('scroll', function() {
        const navbar = document.querySelector('.navbar-custom');
        if (window.scrollY > 50) {
            navbar.style.background = 'rgba(255, 255, 255, 0.98)';
            navbar.style.boxShadow = '0 4px 6px -1px rgba(0, 0, 0, 0.1)';
        } else {
            navbar.style.background = 'rgba(255, 255, 255, 0.95)';
            navbar.style.boxShadow = '0 1px 3px rgba(0, 0, 0, 0.1)';
        }
    });
</script>
</body>
</html>