<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Ensure required columns exist in occupants table
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_amount DECIMAL(10,2) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_balance DECIMAL(10,2) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS room_fee_paid TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE occupants ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid', 'partial', 'paid') DEFAULT 'unpaid'");

// Get all occupants with payment status
$occupants = $conn->query("
    SELECT o.*, u.full_name, u.email, u.phone, h.name as hostel_name, r.room_number, r.room_type
    FROM occupants o
    JOIN users u ON o.user_id = u.id
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    ORDER BY o.created_at DESC
");

$occupants_list = $occupants ? $occupants->fetch_all(MYSQLI_ASSOC) : [];

// Get room fee statistics
$stats['total_occupants'] = count($occupants_list);
$stats['fully_paid'] = count(array_filter($occupants_list, function($o) { return ($o['room_fee_paid'] ?? 0) == 1; }));
$stats['owing'] = count(array_filter($occupants_list, function($o) { return ($o['room_fee_paid'] ?? 0) == 0 && ($o['payment_status'] ?? 'unpaid') != 'partial'; }));
$stats['partial'] = count(array_filter($occupants_list, function($o) { return ($o['payment_status'] ?? 'unpaid') == 'partial'; }));

// Calculate total revenue
$stats['total_revenue'] = array_sum(array_column($occupants_list, 'room_fee_amount'));
$stats['collected_revenue'] = $stats['total_revenue'] - array_sum(array_column($occupants_list, 'room_fee_balance'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Occupants & Payments - Hostel Connect</title>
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

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1rem;
            border-radius: 1rem;
            text-align: center;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            transition: all 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card i {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        .stat-card .number {
            font-size: 1.6rem;
            font-weight: 800;
        }

        .stat-card .label {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .stat-card.total i { color: var(--primary-blue-light); }
        .stat-card.paid i { color: var(--success); }
        .stat-card.owing i { color: var(--danger); }
        .stat-card.partial i { color: var(--warning); }
        .stat-card.revenue i { color: var(--primary-orange); }

        /* Card */
        .card-custom {
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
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
            padding: 0;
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
            padding: 0.75rem 1rem;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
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
            padding: 0.25rem 0.5rem;
            border-radius: 50px;
            font-size: 0.65rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .badge-paid {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .badge-owing {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        .badge-partial {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
        }

        /* Buttons */
        .btn-record {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.25rem 0.6rem;
            border-radius: 0.5rem;
            font-size: 0.7rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .btn-record:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 3rem;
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

        .modal-content-custom i {
            font-size: 3rem;
            color: var(--warning);
            margin-bottom: 1rem;
        }

        .modal-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 1.5rem;
        }

        /* Toast */
        .toast-container {
            position: fixed;
            top: 70px;
            right: 20px;
            z-index: 1100;
            max-width: 350px;
        }

        .toast-custom {
            background: var(--card-bg);
            border-left: 4px solid var(--success);
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            margin-bottom: 0.5rem;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
            color: var(--text-primary);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .table-custom th, .table-custom td { padding: 0.5rem; font-size: 0.7rem; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
        }

        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Logout Modal -->
<div id="logoutModal" class="modal-custom">
    <div class="modal-content-custom">
        <i class="fas fa-sign-out-alt"></i>
        <h3 class="mb-2">Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="modal-buttons">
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_hostels.php">
                        <i class="fas fa-building me-1"></i> Hostels
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom active px-3 py-2" href="admin_occupants.php">
                        <i class="fas fa-users me-1"></i> Occupants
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
        <!-- Page Title -->
        <div class="d-flex align-items-center gap-3 mb-4">
            <i class="fas fa-users" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Occupants & Payments</h1>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card total">
                <i class="fas fa-users"></i>
                <div class="number"><?php echo $stats['total_occupants']; ?></div>
                <div class="label">Total Occupants</div>
            </div>
            <div class="stat-card paid">
                <i class="fas fa-check-circle"></i>
                <div class="number"><?php echo $stats['fully_paid']; ?></div>
                <div class="label">Fully Paid</div>
            </div>
            <div class="stat-card owing">
                <i class="fas fa-times-circle"></i>
                <div class="number"><?php echo $stats['owing']; ?></div>
                <div class="label">Owing</div>
            </div>
            <div class="stat-card partial">
                <i class="fas fa-chart-line"></i>
                <div class="number"><?php echo $stats['partial']; ?></div>
                <div class="label">Partial Payments</div>
            </div>
            <div class="stat-card revenue">
                <i class="fas fa-money-bill-wave"></i>
                <div class="number">₵<?php echo number_format($stats['collected_revenue'], 2); ?></div>
                <div class="label">Collected Revenue</div>
            </div>
        </div>

        <!-- Occupants Table -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h2><i class="fas fa-list"></i> Current Occupants</h2>
            </div>
            <div class="card-body-custom">
                <?php if (count($occupants_list) > 0): ?>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Hostel</th>
                                    <th>Room</th>
                                    <th>Room Fee</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($occupants_list as $occ): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($occ['full_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($occ['email']); ?></small>
                                    </div>
                                    <td><?php echo htmlspecialchars($occ['hostel_name']); ?> </div>
                                    <td>
                                        <?php echo $occ['room_number']; ?>
                                        <br><small class="text-muted"><?php echo ucfirst(str_replace('_', ' ', $occ['room_type'])); ?></small>
                                     </div>
                                    <td><strong>₵<?php echo number_format($occ['room_fee_amount'], 2); ?></strong> </div>
                                    <td>
                                        <strong class="<?php echo ($occ['room_fee_balance'] > 0) ? 'text-danger' : 'text-success'; ?>">
                                            ₵<?php echo number_format($occ['room_fee_balance'], 2); ?>
                                        </strong>
                                     </div>
                                    <td>
                                        <?php if (($occ['room_fee_paid'] ?? 0) == 1): ?>
                                            <span class="badge-custom badge-paid">
                                                <i class="fas fa-check-circle"></i> Paid
                                            </span>
                                        <?php elseif (($occ['payment_status'] ?? 'unpaid') == 'partial'): ?>
                                            <span class="badge-custom badge-partial">
                                                <i class="fas fa-chart-line"></i> Partial
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-custom badge-owing">
                                                <i class="fas fa-times-circle"></i> Owing
                                            </span>
                                        <?php endif; ?>
                                     </div>
                                    <td>
                                        <button class="btn-record" onclick="markPayment(<?php echo $occ['id']; ?>, <?php echo $occ['room_fee_balance']; ?>)">
                                            <i class="fas fa-credit-card"></i> Record Payment
                                        </button>
                                     </div>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-users"></i>
                        <h5>No occupants yet</h5>
                        <p class="mt-2">When students book rooms, they will appear here.</p>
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

    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const toast = document.createElement('div');
        toast.className = 'toast-custom';
        const icon = type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle');
        toast.innerHTML = `<i class="fas ${icon}" style="color: var(--${type === 'success' ? 'success' : (type === 'error' ? 'danger' : 'info')});"></i><div>${escapeHtml(message)}</div>`;
        container.appendChild(toast);
        setTimeout(() => toast.style.opacity = '1', 10);
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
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

    function markPayment(id, balance) {
        let amount = prompt("Enter payment amount (₵)\nOutstanding Balance: ₵" + balance.toFixed(2));
        if (amount && !isNaN(amount) && parseFloat(amount) > 0) {
            if (parseFloat(amount) > balance) {
                alert("Amount cannot exceed balance of ₵" + balance.toFixed(2));
                return;
            }
            window.location.href = "record_room_payment.php?id=" + id + "&amount=" + amount;
        } else if (amount) {
            alert("Please enter a valid amount.");
        }
    }

    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeLogoutModal();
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