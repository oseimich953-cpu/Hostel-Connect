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

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Ensure issues table has all required columns
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS hostel_id INT DEFAULT NULL");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS room_id INT DEFAULT NULL");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS occupant_id INT DEFAULT NULL");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS category VARCHAR(50) DEFAULT 'maintenance'");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS priority VARCHAR(20) DEFAULT 'medium'");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS status VARCHAR(20) DEFAULT 'open'");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS title VARCHAR(200) NOT NULL");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS description TEXT");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
$conn->query("ALTER TABLE issues ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");

// Check if issue_responses table exists, if not create it
$table_check = $conn->query("SHOW TABLES LIKE 'issue_responses'");
if ($table_check->num_rows == 0) {
    $conn->query("CREATE TABLE IF NOT EXISTS issue_responses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        issue_id INT NOT NULL,
        responder_type ENUM('admin', 'landlord') DEFAULT 'admin',
        responder_id INT NOT NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE CASCADE
    )");
}

// Get all issues for this student
$issues = [];

$query = "SELECT i.* FROM issues i WHERE i.user_id = $user_id ORDER BY i.created_at DESC";
$result = $conn->query($query);
if ($result && $result->num_rows > 0) {
    $issues = $result->fetch_all(MYSQLI_ASSOC);
    
    foreach ($issues as $key => $issue) {
        $hostel_name = 'Unknown Hostel';
        $room_number = 'Unknown Room';
        
        if (!empty($issue['hostel_id'])) {
            $hostel_result = $conn->query("SELECT name FROM hostels WHERE id = " . $issue['hostel_id']);
            if ($hostel_result && $h = $hostel_result->fetch_assoc()) {
                $hostel_name = $h['name'];
            }
        }
        
        if (!empty($issue['room_id'])) {
            $room_result = $conn->query("SELECT room_number FROM rooms WHERE id = " . $issue['room_id']);
            if ($room_result && $r = $room_result->fetch_assoc()) {
                $room_number = $r['room_number'];
            }
        } elseif (!empty($issue['occupant_id'])) {
            $occ_result = $conn->query("SELECT room_id FROM occupants WHERE id = " . $issue['occupant_id']);
            if ($occ_result && $occ = $occ_result->fetch_assoc()) {
                $room_result = $conn->query("SELECT room_number FROM rooms WHERE id = " . $occ['room_id']);
                if ($room_result && $r = $room_result->fetch_assoc()) {
                    $room_number = $r['room_number'];
                }
            }
        }
        
        $issues[$key]['hostel_name'] = $hostel_name;
        $issues[$key]['room_number'] = $room_number;
        
        $response_count = $conn->query("SELECT COUNT(*) as count FROM issue_responses WHERE issue_id = " . $issue['id'])->fetch_assoc()['count'] ?? 0;
        $issues[$key]['response_count'] = $response_count;
    }
}

// Status colors and labels
$status_colors = [
    'open' => '#f59e0b',
    'in_progress' => '#3b82f6',
    'resolved' => '#10b981',
    'closed' => '#64748b'
];

$status_labels = [
    'open' => 'Open',
    'in_progress' => 'In Progress',
    'resolved' => 'Resolved',
    'closed' => 'Closed'
];

$priority_colors = [
    'low' => '#10b981',
    'medium' => '#f59e0b',
    'high' => '#f97316',
    'urgent' => '#ef4444'
];

$priority_labels = [
    'low' => 'Low',
    'medium' => 'Medium',
    'high' => 'High',
    'urgent' => 'Urgent'
];

$stats = [
    'total' => count($issues),
    'open' => 0,
    'in_progress' => 0,
    'resolved' => 0,
    'closed' => 0
];

foreach ($issues as $issue) {
    $status = $issue['status'] ?? 'open';
    if (isset($stats[$status])) {
        $stats[$status]++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>My Issues - Hostel Connect</title>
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

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1.25rem;
            text-align: center;
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            line-height: 1;
        }

        .stat-label {
            font-size: 0.8rem;
            color: var(--text-secondary);
            margin-top: 0.5rem;
        }

        .stat-card.total .stat-number { color: var(--primary-blue); }
        .stat-card.open .stat-number { color: var(--warning); }
        .stat-card.in_progress .stat-number { color: var(--info); }
        .stat-card.resolved .stat-number { color: var(--success); }
        .stat-card.closed .stat-number { color: var(--text-secondary); }

        /* Filter Buttons */
        .filter-buttons {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 0.5rem 1.25rem;
            border: 2px solid var(--border-color);
            background: var(--card-bg);
            color: var(--text-secondary);
            border-radius: 50px;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .filter-btn:hover,
        .filter-btn.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
            transform: translateY(-2px);
        }

        /* Issues Grid */
        .issues-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 1.5rem;
        }

        /* Issue Card */
        .issue-card {
            background: var(--card-bg);
            border-radius: 1.25rem;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }

        .issue-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-orange);
        }

        .issue-header {
            padding: 1rem;
            background: var(--bg-primary);
            border-bottom: 1px solid var(--border-color);
        }

        .issue-title {
            font-weight: 700;
            font-size: 1rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .issue-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.7rem;
            color: var(--text-secondary);
            flex-wrap: wrap;
        }

        .issue-body {
            padding: 1rem;
        }

        .issue-description {
            color: var(--text-secondary);
            font-size: 0.85rem;
            margin-bottom: 1rem;
            line-height: 1.6;
        }

        .issue-footer {
            padding: 1rem;
            background: var(--bg-primary);
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        /* Badges */
        .status-badge, .priority-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .response-indicator {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            font-size: 0.7rem;
            color: var(--primary-orange);
        }

        /* Buttons */
        .btn-custom {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.8rem;
            transition: all 0.3s;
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

        .btn-outline-custom {
            border: 2px solid var(--border-color);
            color: var(--text-secondary);
            background: transparent;
        }

        .btn-outline-custom:hover {
            border-color: var(--primary-orange);
            color: var(--primary-orange);
            transform: translateY(-2px);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
        }

        .empty-state i {
            font-size: 3rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .issues-grid { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .filter-buttons { justify-content: center; }
            .issue-footer { flex-direction: column; }
            .btn-custom { width: 100%; justify-content: center; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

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
                    <a class="nav-link nav-link-custom px-3 py-2 active" href="my_issues.php">
                        <i class="fas fa-bug me-1"></i> Issues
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
        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card total" onclick="filterIssues('all')">
                <div class="stat-number"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Issues</div>
            </div>
            <div class="stat-card open" onclick="filterIssues('open')">
                <div class="stat-number"><?php echo $stats['open']; ?></div>
                <div class="stat-label">Open</div>
            </div>
            <div class="stat-card in_progress" onclick="filterIssues('in_progress')">
                <div class="stat-number"><?php echo $stats['in_progress']; ?></div>
                <div class="stat-label">In Progress</div>
            </div>
            <div class="stat-card resolved" onclick="filterIssues('resolved')">
                <div class="stat-number"><?php echo $stats['resolved']; ?></div>
                <div class="stat-label">Resolved</div>
            </div>
            <div class="stat-card closed" onclick="filterIssues('closed')">
                <div class="stat-number"><?php echo $stats['closed']; ?></div>
                <div class="stat-label">Closed</div>
            </div>
        </div>

        <!-- Main Card -->
        <div class="card-custom">
            <div class="filter-buttons">
                <button class="filter-btn active" data-filter="all">All Issues</button>
                <button class="filter-btn" data-filter="open">Open</button>
                <button class="filter-btn" data-filter="in_progress">In Progress</button>
                <button class="filter-btn" data-filter="resolved">Resolved</button>
                <button class="filter-btn" data-filter="closed">Closed</button>
                <a href="report_issue.php" class="btn-custom btn-primary-custom" style="margin-left: auto;">
                    <i class="fas fa-plus-circle me-1"></i> Report New Issue
                </a>
            </div>

            <?php if (count($issues) > 0): ?>
            <div class="issues-grid" id="issuesGrid">
                <?php foreach ($issues as $issue): ?>
                <?php 
                    $status = $issue['status'] ?? 'open';
                    $priority = $issue['priority'] ?? 'medium';
                    $status_icon = $status == 'open' ? 'fa-circle' : ($status == 'in_progress' ? 'fa-spinner fa-pulse' : ($status == 'resolved' ? 'fa-check-circle' : 'fa-check-double'));
                ?>
                <div class="issue-card" data-status="<?php echo $status; ?>">
                    <div class="issue-header">
                        <div class="issue-title"><?php echo htmlspecialchars($issue['title'] ?? 'Untitled Issue'); ?></div>
                        <div class="issue-meta">
                            <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($issue['hostel_name'] ?? 'Unknown Hostel'); ?></span>
                            <span><i class="fas fa-door-open"></i> Room <?php echo $issue['room_number'] ?? 'Unknown'; ?></span>
                            <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($issue['created_at'] ?? 'now')); ?></span>
                        </div>
                    </div>
                    <div class="issue-body">
                        <div class="issue-description">
                            <?php 
                            $desc = $issue['description'] ?? '';
                            echo htmlspecialchars(substr($desc, 0, 120));
                            if (strlen($desc) > 120) echo '...';
                            ?>
                        </div>
                        <div class="d-flex gap-2 flex-wrap mb-2">
                            <span class="priority-badge" style="background:<?php echo $priority_colors[$priority]; ?>20; color:<?php echo $priority_colors[$priority]; ?>">
                                <i class="fas fa-flag"></i> <?php echo $priority_labels[$priority]; ?>
                            </span>
                            <span class="status-badge" style="background:<?php echo $status_colors[$status]; ?>20; color:<?php echo $status_colors[$status]; ?>">
                                <i class="fas <?php echo $status_icon; ?>"></i> <?php echo $status_labels[$status]; ?>
                            </span>
                            <?php if (($issue['response_count'] ?? 0) > 0): ?>
                                <span class="response-indicator">
                                    <i class="fas fa-comment-dots"></i> <?php echo $issue['response_count']; ?> response(s)
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="issue-footer">
                        <a href="issue_details.php?id=<?php echo $issue['id']; ?>" class="btn-custom btn-primary-custom">
                            <i class="fas fa-eye"></i> View Details
                        </a>
                        <?php if ($status == 'open'): ?>
                            <span class="small text-warning">
                                <i class="fas fa-clock"></i> Awaiting response
                            </span>
                        <?php elseif ($status == 'resolved'): ?>
                            <span class="small text-success">
                                <i class="fas fa-check-circle"></i> Resolved
                            </span>
                        <?php elseif ($status == 'closed'): ?>
                            <span class="small text-secondary">
                                <i class="fas fa-check-double"></i> Closed
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-check-circle"></i>
                <h5>No Issues Reported</h5>
                <p class="text-muted">You haven't reported any issues yet.</p>
                <a href="report_issue.php" class="btn-custom btn-primary-custom mt-2">
                    <i class="fas fa-plus-circle me-1"></i> Report an Issue
                </a>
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
        });
    }

    // Filter Issues
    function filterIssues(status) {
        const cards = document.querySelectorAll('.issue-card');
        const filterBtns = document.querySelectorAll('.filter-btn');
        
        filterBtns.forEach(btn => {
            if (btn.dataset.filter === status) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
        
        cards.forEach(card => {
            if (status === 'all') {
                card.style.display = 'block';
            } else {
                if (card.dataset.status === status) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            }
        });
    }
    
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            filterIssues(this.dataset.filter);
        });
    });
    
    window.filterIssues = filterIssues;
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>