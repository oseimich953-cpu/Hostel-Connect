<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$student_id = (int)$_GET['id'];
$message = '';
$error = '';

// Get student details
$student = $conn->query("SELECT * FROM users WHERE id = $student_id AND role = 'student'")->fetch_assoc();

if (!$student) {
    header("Location: admin_students.php");
    exit();
}

// Get student's booking history
$bookings = $conn->query("
    SELECT o.*, h.name as hostel_name, r.room_number, r.room_type
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    WHERE o.user_id = $student_id
    ORDER BY o.created_at DESC
");

$bookings_list = $bookings ? $bookings->fetch_all(MYSQLI_ASSOC) : [];

// Get payment history
$payments = $conn->query("
    SELECT rp.*, o.booking_reference as occupant_booking_ref
    FROM room_payments rp
    LEFT JOIN occupants o ON rp.occupant_id = o.id
    WHERE rp.occupant_id IN (SELECT id FROM occupants WHERE user_id = $student_id)
    ORDER BY rp.payment_date DESC
");

$payments_list = $payments ? $payments->fetch_all(MYSQLI_ASSOC) : [];

// Calculate statistics
$stats['total_bookings'] = count($bookings_list);
$stats['active_bookings'] = 0;
$stats['completed_bookings'] = 0;
$stats['total_paid'] = 0;
$stats['total_pending'] = 0;

foreach ($bookings_list as $booking) {
    if ($booking['status'] == 'active') $stats['active_bookings']++;
    if ($booking['status'] == 'completed') $stats['completed_bookings']++;
}

foreach ($payments_list as $payment) {
    if ($payment['status'] == 'approved') {
        $stats['total_paid'] += $payment['amount'];
    } else {
        $stats['total_pending'] += $payment['amount'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Student Details - <?php echo htmlspecialchars($student['full_name']); ?></title>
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

        /* Profile Section */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
        }

        .profile-image {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--primary-orange);
        }

        .profile-image-placeholder {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: var(--bg-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid var(--primary-orange);
        }

        .profile-image-placeholder i {
            font-size: 3rem;
            color: var(--text-secondary);
        }

        .profile-info h3 {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: var(--bg-primary);
            padding: 1rem;
            border-radius: 0.75rem;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        .stat-card .number {
            font-size: 1.5rem;
            font-weight: 800;
        }

        .stat-card .label {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .info-item {
            padding: 0.5rem 0;
            border-bottom: 1px solid var(--border-color);
        }

        .info-label {
            font-weight: 600;
            font-size: 0.7rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            font-size: 0.9rem;
            color: var(--text-primary);
            margin-top: 0.25rem;
        }

        /* Table */
        .table-responsive {
            overflow-x: auto;
        }

        .table-custom {
            width: 100%;
            border-collapse: collapse;
        }

        .table-custom th,
        .table-custom td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .table-custom th {
            background: var(--bg-primary);
            font-weight: 600;
            font-size: 0.75rem;
            color: var(--text-primary);
        }

        .table-custom td {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        /* Badges */
        .badge-custom {
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.65rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .badge-active {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-pending {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
        }

        .badge-completed {
            background: rgba(59,130,246,0.15);
            color: #3b82f6;
        }

        .badge-cancelled {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        .badge-approved {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-rejected {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            opacity: 0.5;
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
            max-width: 400px;
            width: 90%;
            text-align: center;
            border: 1px solid var(--border-color);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .profile-header { flex-direction: column; text-align: center; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_students.php">
                        <i class="fas fa-users me-1"></i> Students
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
        <a href="admin_students.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Students
        </a>

        <!-- Student Profile -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-user-circle"></i> Student Profile</h2>
            </div>
            <div class="card-body-custom">
                <div class="profile-header">
                    <?php if (!empty($student['profile_image']) && file_exists($student['profile_image'])): ?>
                        <img src="<?php echo htmlspecialchars($student['profile_image']); ?>" class="profile-image" alt="Profile Image">
                    <?php else: ?>
                        <div class="profile-image-placeholder">
                            <i class="fas fa-user-circle"></i>
                        </div>
                    <?php endif; ?>
                    <div class="profile-info">
                        <h3><?php echo htmlspecialchars($student['full_name']); ?></h3>
                        <p class="text-muted mb-1">@<?php echo htmlspecialchars($student['username']); ?></p>
                        <p class="text-muted mb-0">
                            <span class="badge-custom <?php echo $student['status'] == 'active' ? 'badge-active' : 'badge-pending'; ?>">
                                <i class="fas <?php echo $student['status'] == 'active' ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                                <?php echo ucfirst($student['status']); ?>
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Statistics -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="number" style="color: var(--primary-blue-light);"><?php echo $stats['total_bookings']; ?></div>
                        <div class="label">Total Bookings</div>
                    </div>
                    <div class="stat-card">
                        <div class="number" style="color: var(--success);"><?php echo $stats['active_bookings']; ?></div>
                        <div class="label">Active Bookings</div>
                    </div>
                    <div class="stat-card">
                        <div class="number" style="color: var(--info);"><?php echo $stats['completed_bookings']; ?></div>
                        <div class="label">Completed</div>
                    </div>
                    <div class="stat-card">
                        <div class="number" style="color: var(--success);">₵<?php echo number_format($stats['total_paid'], 2); ?></div>
                        <div class="label">Total Paid</div>
                    </div>
                </div>

                <!-- Personal Information -->
                <h5 class="mb-3" style="color: var(--primary-orange);"><i class="fas fa-info-circle"></i> Personal Information</h5>
                <div class="info-grid mb-4">
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['full_name']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['username']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['email']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Phone Number</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['phone']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Gender</div>
                        <div class="info-value"><?php echo ucfirst($student['gender']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Student Index Number</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['student_index_number'] ?? 'Not provided'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Registered On</div>
                        <div class="info-value"><?php echo date('F j, Y', strtotime($student['created_at'])); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Service Fee Status</div>
                        <div class="info-value">
                            <?php if ($student['service_fee_paid']): ?>
                                <span class="badge-custom badge-active"><i class="fas fa-check-circle"></i> Paid</span>
                            <?php else: ?>
                                <span class="badge-custom" style="background: rgba(239,68,68,0.15); color: #ef4444;"><i class="fas fa-times-circle"></i> Unpaid</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Emergency Contact -->
                <h5 class="mb-3" style="color: var(--primary-orange);"><i class="fas fa-ambulance"></i> Emergency Contact</h5>
                <div class="info-grid mb-4">
                    <div class="info-item">
                        <div class="info-label">Contact Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_name'] ?? 'Not provided'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Contact Phone</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_phone'] ?? 'Not provided'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Relationship</div>
                        <div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_relationship'] ?? 'Not provided'); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Booking History -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-calendar-check"></i> Booking History</h2>
            </div>
            <div class="card-body-custom">
                <?php if (count($bookings_list) > 0): ?>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Hostel</th>
                                    <th>Room</th>
                                    <th>Booking Ref</th>
                                    <th>Check In</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Booked On</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings_list as $booking): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($booking['hostel_name']); ?></strong></td>
                                    <td>Room <?php echo htmlspecialchars($booking['room_number']); ?></td>
                                    <td><small><?php echo htmlspecialchars($booking['booking_reference']); ?></small></td>
                                    <td><?php echo date('M d, Y', strtotime($booking['check_in_date'])); ?></td>
                                    <td>₵<?php echo number_format($booking['room_fee_amount'], 2); ?></td>
                                    <td>
                                        <span class="badge-custom badge-<?php echo $booking['status']; ?>">
                                            <i class="fas <?php echo $booking['status'] == 'active' ? 'fa-check-circle' : ($booking['status'] == 'pending' ? 'fa-clock' : 'fa-times-circle'); ?>"></i>
                                            <?php echo ucfirst($booking['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($booking['created_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-alt"></i>
                        <p>No booking history found.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Payment History -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-credit-card"></i> Payment History</h2>
            </div>
            <div class="card-body-custom">
                <?php if (count($payments_list) > 0): ?>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Reference</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments_list as $payment): ?>
                                <tr>
                                    <td><?php echo date('M d, Y h:i A', strtotime($payment['payment_date'])); ?></td>
                                    <td><strong>₵<?php echo number_format($payment['amount'], 2); ?></strong></td>
                                    <td>
                                        <small>
                                            <?php 
                                            // Check multiple possible reference fields
                                            $reference = '';
                                            if (!empty($payment['transaction_ref'])) {
                                                $reference = $payment['transaction_ref'];
                                            } elseif (!empty($payment['booking_reference'])) {
                                                $reference = $payment['booking_reference'];
                                            } elseif (!empty($payment['occupant_booking_ref'])) {
                                                $reference = $payment['occupant_booking_ref'];
                                            } else {
                                                $reference = 'N/A';
                                            }
                                            echo htmlspecialchars($reference);
                                            ?>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="badge-custom <?php echo $payment['status'] == 'approved' ? 'badge-approved' : ($payment['status'] == 'pending' ? 'badge-pending' : 'badge-rejected'); ?>">
                                            <?php if ($payment['status'] == 'approved'): ?>
                                                <i class="fas fa-check-circle"></i> Approved
                                            <?php elseif ($payment['status'] == 'pending'): ?>
                                                <i class="fas fa-clock"></i> Pending
                                            <?php else: ?>
                                                <i class="fas fa-times-circle"></i> Rejected
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-credit-card"></i>
                        <p>No payment history found.</p>
                    </div>
                <?php endif; ?>
            </div>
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
        });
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

    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeLogoutModal();
    });
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>