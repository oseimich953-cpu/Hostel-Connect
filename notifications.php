<?php
session_start();

include 'config.php';

// MAINTENANCE MODE CHECK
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

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Mark single notification as read
if (isset($_GET['read'])) {
    $id = (int)$_GET['read'];
    $conn->query("UPDATE notifications SET is_read = 1 WHERE id = $id AND user_id = $user_id");
    
    if (isset($_GET['redirect'])) {
        header("Location: " . urldecode($_GET['redirect']));
    } else {
        header("Location: notifications.php");
    }
    exit();
}

// Mark all as read
if (isset($_GET['read_all'])) {
    $conn->query("UPDATE notifications SET is_read = 1 WHERE user_id = $user_id");
    header("Location: notifications.php");
    exit();
}

// Delete notification
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM notifications WHERE id = $id AND user_id = $user_id");
    header("Location: notifications.php");
    exit();
}

// Delete all read notifications
if (isset($_GET['delete_all_read'])) {
    $conn->query("DELETE FROM notifications WHERE user_id = $user_id AND is_read = 1");
    header("Location: notifications.php");
    exit();
}

// Get all notifications with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

$total_notifications = $conn->query("SELECT COUNT(*) as count FROM notifications WHERE user_id = $user_id")->fetch_assoc()['count'];
$total_pages = ceil($total_notifications / $per_page);

$notifications = $conn->query("
    SELECT * FROM notifications 
    WHERE user_id = $user_id 
    ORDER BY 
        CASE WHEN is_read = 0 THEN 0 ELSE 1 END,
        created_at DESC 
    LIMIT $offset, $per_page
")->fetch_all(MYSQLI_ASSOC);

$unread_count = $conn->query("
    SELECT COUNT(*) as count FROM notifications 
    WHERE user_id = $user_id AND is_read = 0
")->fetch_assoc()['count'];

// Notification type configurations
$notification_types = [
    'receipt_approved' => ['icon' => 'fa-check-circle', 'color' => '#10b981', 'bg' => 'rgba(16,185,129,0.1)'],
    'receipt_rejected' => ['icon' => 'fa-times-circle', 'color' => '#ef4444', 'bg' => 'rgba(239,68,68,0.1)'],
    'booking_confirmed' => ['icon' => 'fa-calendar-check', 'color' => '#3b82f6', 'bg' => 'rgba(59,130,246,0.1)'],
    'booking_cancelled' => ['icon' => 'fa-calendar-times', 'color' => '#ef4444', 'bg' => 'rgba(239,68,68,0.1)'],
    'payment_received' => ['icon' => 'fa-credit-card', 'color' => '#10b981', 'bg' => 'rgba(16,185,129,0.1)'],
    'issue_updated' => ['icon' => 'fa-bug', 'color' => '#f59e0b', 'bg' => 'rgba(245,158,11,0.1)'],
    'issue_resolved' => ['icon' => 'fa-check-double', 'color' => '#10b981', 'bg' => 'rgba(16,185,129,0.1)'],
    'system' => ['icon' => 'fa-bell', 'color' => '#f97316', 'bg' => 'rgba(249,115,22,0.1)'],
    'warning' => ['icon' => 'fa-exclamation-triangle', 'color' => '#ef4444', 'bg' => 'rgba(239,68,68,0.1)'],
    'info' => ['icon' => 'fa-info-circle', 'color' => '#3b82f6', 'bg' => 'rgba(59,130,246,0.1)']
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Notifications - Hostel Connect</title>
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

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Card */
        .card-custom {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
        }

        .card-header-custom {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .card-header-custom h2 {
            font-size: 1.3rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-primary);
        }

        .badge-count {
            background: var(--danger);
            color: white;
            border-radius: 50px;
            padding: 0.2rem 0.6rem;
            font-size: 0.7rem;
            font-weight: 600;
        }

        /* Buttons */
        .btn-action {
            padding: 0.5rem 1rem;
            border-radius: 50px;
            cursor: pointer;
            font-size: 0.8rem;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
            border: none;
        }

        .btn-mark-all {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .btn-mark-all:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .btn-delete-read {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .btn-delete-read:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239,68,68,0.3);
        }

        .btn-secondary-custom {
            background: linear-gradient(135deg, #64748b, #475569);
            color: white;
        }

        .btn-secondary-custom:hover {
            transform: translateY(-2px);
        }

        /* Notification Items */
        .notification-item {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            gap: 1rem;
            transition: background 0.2s;
            text-decoration: none;
            color: inherit;
            position: relative;
        }

        .notification-item.unread {
            background: rgba(59,130,246,0.05);
        }

        .notification-item.unread::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: var(--primary-orange);
        }

        .notification-item:hover {
            background: var(--bg-primary);
        }

        .notification-icon {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .notification-icon i {
            font-size: 1.25rem;
        }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 0.25rem;
        }

        .notification-message {
            color: var(--text-secondary);
            font-size: 0.85rem;
            line-height: 1.5;
            white-space: pre-line;
        }

        .notification-time {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .notification-actions {
            display: flex;
            gap: 0.5rem;
            align-items: flex-start;
        }

        .btn-icon {
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-secondary);
            padding: 0.5rem;
            border-radius: 0.5rem;
            transition: all 0.2s;
        }

        .btn-icon:hover {
            color: var(--primary-orange);
            background: var(--bg-primary);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
            color: var(--text-secondary);
        }

        /* Pagination */
        .pagination-custom {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            padding: 1.5rem;
            border-top: 1px solid var(--border-color);
            flex-wrap: wrap;
        }

        .pagination-custom a, .pagination-custom span {
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            color: var(--primary-orange);
            transition: all 0.3s;
            border: 1px solid var(--border-color);
            background: var(--card-bg);
        }

        .pagination-custom a:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
        }

        .pagination-custom .active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
        }

        .pagination-custom .disabled {
            color: var(--text-secondary);
            pointer-events: none;
            opacity: 0.5;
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
            .main-container { padding: 1rem; }
            .notification-item { flex-wrap: wrap; }
            .notification-actions { width: 100%; justify-content: flex-end; margin-top: 0.5rem; }
            .card-header-custom { flex-direction: column; text-align: center; }
            .toast-container { left: 10px; right: 10px; max-width: none; }
            .pagination-custom a, .pagination-custom span { padding: 0.35rem 0.7rem; font-size: 0.8rem; }
        }

        @media (max-width: 480px) {
            .notification-icon { width: 40px; height: 40px; }
            .notification-icon i { font-size: 1rem; }
            .card-header-custom { padding: 1rem; }
            .notification-item { padding: 1rem; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="student_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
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
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-primary-custom px-3 py-2" href="logout.php">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <div class="card-custom">
            <div class="card-header-custom">
                <h2>
                    <i class="fas fa-bell" style="color: var(--primary-orange);"></i> Notifications
                    <?php if ($unread_count > 0): ?>
                        <span class="badge-count"><?php echo $unread_count; ?> new</span>
                    <?php endif; ?>
                </h2>
                <div class="d-flex gap-2">
                    <?php if ($unread_count > 0): ?>
                        <a href="?read_all=1" class="btn-action btn-mark-all" onclick="return confirm('Mark all notifications as read?')">
                            <i class="fas fa-check-double me-1"></i> Mark all read
                        </a>
                    <?php endif; ?>
                    <?php if ($total_notifications > 0): ?>
                        <a href="?delete_all_read=1" class="btn-action btn-delete-read" onclick="return confirm('Delete all read notifications? This cannot be undone.')">
                            <i class="fas fa-trash-alt me-1"></i> Delete read
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (count($notifications) > 0): ?>
                <?php foreach ($notifications as $notif): 
                    $type_config = $notification_types[$notif['type']] ?? $notification_types['system'];
                    $icon = $type_config['icon'];
                    $bg_color = $type_config['bg'];
                    $icon_color = $type_config['color'];
                    $notification_link = isset($notif['link']) ? $notif['link'] : '';
                ?>
                <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?>">
                    <div class="notification-icon" style="background: <?php echo $bg_color; ?>; color: <?php echo $icon_color; ?>">
                        <i class="fas <?php echo $icon; ?>"></i>
                    </div>
                    <div class="notification-content">
                        <div class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></div>
                        <div class="notification-message"><?php echo nl2br(htmlspecialchars($notif['message'])); ?></div>
                        <div class="notification-time">
                            <i class="far fa-clock"></i> <?php echo date('F j, Y g:i A', strtotime($notif['created_at'])); ?>
                            <?php if (!$notif['is_read']): ?>
                                <span class="badge" style="background: var(--primary-orange); color: white;">New</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="notification-actions">
                        <?php if (!$notif['is_read']): ?>
                            <a href="?read=<?php echo $notif['id']; ?><?php echo $notification_link ? '&redirect=' . urlencode($notification_link) : ''; ?>" class="btn-icon" title="Mark as read">
                                <i class="fas fa-check"></i>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($notification_link)): ?>
                            <a href="<?php echo htmlspecialchars($notification_link); ?>" class="btn-icon" title="View Details">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        <?php endif; ?>
                        <a href="?delete=<?php echo $notif['id']; ?>" class="btn-icon" title="Delete" 
                           onclick="return confirm('Delete this notification?')">
                            <i class="fas fa-trash"></i>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination-custom">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>">&laquo; Previous</a>
                    <?php else: ?>
                        <span class="disabled">&laquo; Previous</span>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <?php if ($i == $page): ?>
                            <span class="active"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?>">Next &raquo;</a>
                    <?php else: ?>
                        <span class="disabled">Next &raquo;</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h5>No notifications yet</h5>
                    <p class="mb-0">When your receipt is approved or rejected, you'll see it here.</p>
                </div>
            <?php endif; ?>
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