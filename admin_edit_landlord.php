<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$landlord_id = (int)$_GET['id'];
$message = '';
$error = '';

// Get landlord details
$landlord = $conn->query("SELECT * FROM landlord_accounts WHERE id = $landlord_id")->fetch_assoc();

if (!$landlord) {
    header("Location: admin_landlords.php");
    exit();
}

// Get all hostels for assignment dropdown
$hostels = $conn->query("SELECT id, name, location FROM hostels ORDER BY name");

// Get user details for this landlord
$user = null;
if (isset($landlord['user_id']) && $landlord['user_id'] > 0) {
    $user_result = $conn->query("SELECT * FROM users WHERE id = " . (int)$landlord['user_id']);
    $user = $user_result->fetch_assoc();
}

// If user not found, create a fallback
if (!$user) {
    $user = [
        'full_name' => $landlord['full_name'] ?? 'Unknown',
        'email' => $landlord['email'] ?? 'unknown@example.com',
        'phone' => $landlord['phone'] ?? 'N/A'
    ];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $hostel_id = (int)$_POST['hostel_id'];
    $status = $_POST['status'];
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } else {
        $update_success = true;
        
        if (isset($landlord['user_id']) && $landlord['user_id'] > 0) {
            $user_update = $conn->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
            $user_update->bind_param("sssi", $full_name, $email, $phone, $landlord['user_id']);
            
            if (!$user_update->execute()) {
                $update_success = false;
                $error = "Error updating user: " . $conn->error;
            }
            $user_update->close();
        }
        
        if ($update_success) {
            $landlord_update = $conn->prepare("UPDATE landlord_accounts SET hostel_id = ?, status = ? WHERE id = ?");
            $landlord_update->bind_param("isi", $hostel_id, $status, $landlord_id);
            
            if ($landlord_update->execute()) {
                $_SESSION['success'] = "Landlord updated successfully!";
                header("Location: admin_landlords.php");
                exit();
            } else {
                $error = "Error updating landlord account: " . $conn->error;
            }
            $landlord_update->close();
        }
    }
}

if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    unset($_SESSION['success']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Edit Landlord - Hostel Connect</title>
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

        /* Card */
        .card-custom {
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
            overflow: hidden;
        }

        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1.25rem;
            color: white;
            text-align: center;
        }

        .card-header-custom h1 {
            font-size: 1.3rem;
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

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-label i {
            margin-right: 0.5rem;
            color: var(--primary-orange);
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

        /* Info Box */
        .info-box {
            background: var(--bg-primary);
            border-radius: 0.75rem;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .info-box i {
            font-size: 2rem;
            color: var(--primary-orange);
        }

        .info-box-content {
            flex: 1;
        }

        .info-box-content p {
            margin-bottom: 0.25rem;
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .info-box-content strong {
            color: var(--text-primary);
        }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 0.2rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-active {
            background: rgba(16,185,129,0.15);
            color: #10b981;
        }

        .status-inactive {
            background: rgba(239,68,68,0.15);
            color: #ef4444;
        }

        .status-suspended {
            background: rgba(245,158,11,0.15);
            color: #f59e0b;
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
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
        }

        .btn-secondary-custom {
            background: linear-gradient(135deg, #64748b, #475569);
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .btn-secondary-custom:hover {
            transform: translateY(-2px);
            color: white;
        }

        .button-group {
            display: flex;
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .button-group .btn-primary-custom,
        .button-group .btn-secondary-custom {
            flex: 1;
            justify-content: center;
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
            .button-group { flex-direction: column; }
            .info-box { flex-direction: column; text-align: center; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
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
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_landlords.php">
                        <i class="fas fa-user-tie me-1"></i> Landlords
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="admin_hostels.php">
                        <i class="fas fa-building me-1"></i> Hostels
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
        <a href="admin_landlords.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Landlords
        </a>

        <!-- Page Title -->
        <div class="d-flex align-items-center gap-3 mb-4">
            <i class="fas fa-user-edit" style="font-size: 2rem; color: var(--primary-orange);"></i>
            <h1 style="font-size: 1.5rem; font-weight: 700; margin: 0; color: var(--text-primary);">Edit Landlord</h1>
        </div>

        <!-- Success/Error Messages -->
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

        <!-- Main Card -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h1><i class="fas fa-user-tie"></i> Edit Landlord Information</h1>
                <p>Update landlord details and hostel assignment</p>
            </div>
            <div class="card-body-custom">
                <!-- Landlord Info Box -->
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <div class="info-box-content">
                        <p><strong><i class="fas fa-id-badge"></i> Landlord ID:</strong> <?php echo $landlord['id']; ?></p>
                        <p><strong><i class="fas fa-link"></i> User ID:</strong> <?php echo $landlord['user_id'] ?? 'Not linked'; ?></p>
                        <p><strong><i class="fas fa-calendar-alt"></i> Registered:</strong> <?php echo date('F d, Y', strtotime($landlord['created_at'])); ?></p>
                        <p><strong><i class="fas fa-toggle-on"></i> Status:</strong> 
                            <span class="status-badge status-<?php echo $landlord['status'] ?? 'active'; ?>">
                                <?php echo ucfirst($landlord['status'] ?? 'Active'); ?>
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Edit Form -->
                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-user"></i> Full Name</label>
                        <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-envelope"></i> Email Address</label>
                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-phone"></i> Phone Number</label>
                            <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-building"></i> Assigned Hostel</label>
                            <select class="form-select" name="hostel_id" required>
                                <option value="0">-- None --</option>
                                <?php 
                                if ($hostels) {
                                    $hostels->data_seek(0);
                                    while ($hostel = $hostels->fetch_assoc()): 
                                ?>
                                    <option value="<?php echo $hostel['id']; ?>" <?php echo ($landlord['hostel_id'] == $hostel['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($hostel['name']); ?> - <?php echo htmlspecialchars($hostel['location']); ?>
                                    </option>
                                <?php 
                                    endwhile;
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="fas fa-toggle-on"></i> Account Status</label>
                            <select class="form-select" name="status" required>
                                <option value="active" <?php echo ($landlord['status'] ?? 'active') == 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($landlord['status'] ?? '') == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                <option value="suspended" <?php echo ($landlord['status'] ?? '') == 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                            </select>
                        </div>
                    </div>

                    <div class="button-group">
                        <button type="submit" class="btn-primary-custom">
                            <i class="fas fa-save me-2"></i> Update Landlord
                        </button>
                        <a href="admin_landlords.php" class="btn-secondary-custom">
                            <i class="fas fa-times me-2"></i> Cancel
                        </a>
                    </div>
                </form>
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

    window.onclick = function(event) {
        const modal = document.getElementById('logoutModal');
        if (event.target == modal) closeLogoutModal();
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

    <?php if ($message): ?>
    showToast('<?php echo addslashes($message); ?>', 'success');
    <?php endif; ?>
    <?php if ($error): ?>
    showToast('<?php echo addslashes($error); ?>', 'error');
    <?php endif; ?>
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>