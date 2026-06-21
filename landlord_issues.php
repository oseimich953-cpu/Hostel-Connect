<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$user_id = (int)$_SESSION['user_id'];
$landlord = $conn->query("SELECT * FROM landlord_accounts WHERE id = $user_id")->fetch_assoc();
$hostel_id = $landlord['hostel_id'] ?? 0;

if ($hostel_id == 0) {
    header("Location: landlord_dashboard.php?error=no_hostel");
    exit();
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$query = "
    SELECT i.*, 
           u.full_name as student_name, 
           u.email as student_email, 
           u.phone as student_phone,
           r.room_number,
           h.name as hostel_name,
           (SELECT COUNT(*) FROM issue_responses WHERE issue_id = i.id) as response_count
    FROM issues i
    JOIN occupants o ON i.occupant_id = o.id
    JOIN users u ON i.user_id = u.id
    JOIN rooms r ON o.room_id = r.id
    JOIN hostels h ON o.hostel_id = h.id
    WHERE o.hostel_id = $hostel_id
";

if ($status_filter != 'all') {
    $query .= " AND i.status = '" . $conn->real_escape_string($status_filter) . "'";
}

if (!empty($search)) {
    $search_escaped = $conn->real_escape_string($search);
    $query .= " AND (u.full_name LIKE '%$search_escaped%' OR i.title LIKE '%$search_escaped%')";
}

$query .= " ORDER BY 
    CASE 
        WHEN i.status = 'open' THEN 1
        WHEN i.status = 'in_progress' THEN 2
        ELSE 3
    END,
    i.created_at DESC";

$issues = $conn->query($query);
$issues_list = [];
if ($issues) {
    $issues_list = $issues->fetch_all(MYSQLI_ASSOC);
}

// Get counts for stats
$stats['open'] = $conn->query("SELECT COUNT(*) as count FROM issues i JOIN occupants o ON i.occupant_id = o.id WHERE o.hostel_id = $hostel_id AND i.status = 'open'")->fetch_assoc()['count'] ?? 0;
$stats['in_progress'] = $conn->query("SELECT COUNT(*) as count FROM issues i JOIN occupants o ON i.occupant_id = o.id WHERE o.hostel_id = $hostel_id AND i.status = 'in_progress'")->fetch_assoc()['count'] ?? 0;
$stats['resolved'] = $conn->query("SELECT COUNT(*) as count FROM issues i JOIN occupants o ON i.occupant_id = o.id WHERE o.hostel_id = $hostel_id AND i.status = 'resolved'")->fetch_assoc()['count'] ?? 0;
$stats['closed'] = $conn->query("SELECT COUNT(*) as count FROM issues i JOIN occupants o ON i.occupant_id = o.id WHERE o.hostel_id = $hostel_id AND i.status = 'closed'")->fetch_assoc()['count'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Student Issues - Landlord | Hostel Connect</title>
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
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: 1rem;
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

        .stat-card .number {
            font-size: 2rem;
            font-weight: 800;
        }

        .stat-card .label {
            font-size: 0.8rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .stat-card.open .number { color: var(--danger); }
        .stat-card.in_progress .number { color: var(--warning); }
        .stat-card.resolved .number { color: var(--success); }
        .stat-card.closed .number { color: var(--text-secondary); }

        /* Filter Bar */
        .filter-card {
            background: var(--card-bg);
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .search-box {
            position: relative;
            flex: 1;
        }

        .search-box input {
            width: 100%;
            padding: 0.6rem 1rem 0.6rem 2.5rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .search-box input:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-secondary);
        }

        .filter-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 0.5rem 1rem;
            border: 2px solid var(--border-color);
            background: var(--bg-primary);
            color: var(--text-secondary);
            border-radius: 50px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .filter-btn:hover,
        .filter-btn.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
        }

        /* Issues Grid */
        .issues-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(500px, 1fr));
            gap: 1.5rem;
        }

        /* Issue Card */
        .issue-card {
            background: var(--card-bg);
            border-radius: 1rem;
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
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            position: relative;
        }

        .issue-title {
            font-weight: 700;
            margin-bottom: 0.25rem;
            padding-right: 100px;
        }

        .issue-meta {
            font-size: 0.7rem;
            opacity: 0.9;
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .status-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-open { background: var(--danger); color: white; }
        .status-in_progress { background: var(--warning); color: #333; }
        .status-resolved { background: var(--success); color: white; }
        .status-closed { background: var(--text-secondary); color: white; }

        .issue-body {
            padding: 1rem;
        }

        .student-info {
            background: var(--bg-primary);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-bottom: 1rem;
            font-size: 0.8rem;
        }

        .student-info i {
            width: 20px;
            color: var(--primary-orange);
        }

        .issue-description {
            color: var(--text-secondary);
            font-size: 0.85rem;
            line-height: 1.6;
            margin-bottom: 1rem;
            background: var(--bg-primary);
            padding: 0.75rem;
            border-radius: 0.75rem;
        }

        .response-count {
            font-size: 0.75rem;
            color: var(--primary-orange);
        }

        .issue-footer {
            padding: 1rem;
            background: var(--bg-primary);
            border-top: 1px solid var(--border-color);
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
        }

        /* Buttons */
        .btn-custom {
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: none;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.8rem;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59,130,246,0.3);
        }

        .btn-warning-custom {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .btn-warning-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(245,158,11,0.3);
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
            border-radius: 1.5rem;
            padding: 1.5rem;
            max-width: 600px;
            width: 90%;
            max-height: 85vh;
            overflow-y: auto;
            border: 1px solid var(--border-color);
        }

        .modal-header-custom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid var(--primary-orange);
        }

        .response-list {
            max-height: 300px;
            overflow-y: auto;
            margin-bottom: 1rem;
        }

        .response-item {
            padding: 0.75rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            margin-bottom: 0.5rem;
        }

        .response-item.landlord {
            background: rgba(249,115,22,0.1);
            border-left: 3px solid var(--primary-orange);
        }

        .response-text {
            font-size: 0.85rem;
            margin-bottom: 0.25rem;
            color: var(--text-primary);
        }

        .response-time {
            font-size: 0.7rem;
            color: var(--text-secondary);
        }

        textarea {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            resize: vertical;
            font-family: inherit;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        textarea:focus {
            outline: none;
            border-color: var(--primary-orange);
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

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: var(--card-bg);
            border-radius: 1rem;
            border: 1px solid var(--border-color);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container { padding: 1rem; }
            .issues-grid { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 1rem; }
            .filter-buttons { justify-content: center; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
            .issue-title { font-size: 0.9rem; padding-right: 80px; }
        }
    </style>
</head>
<body>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Response Modal -->
<div id="responseModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-header-custom">
            <h5 class="mb-0"><i class="fas fa-reply me-2" style="color: var(--primary-orange);"></i> Respond to Issue</h5>
            <span style="cursor: pointer; font-size: 1.5rem;" onclick="closeResponseModal()">&times;</span>
        </div>
        <div id="modalIssueInfo"></div>
        <div class="response-list" id="responseList">
            <div style="text-align: center; padding: 1rem;">Loading responses...</div>
        </div>
        <textarea id="responseMessage" rows="4" placeholder="Type your response here..."></textarea>
        <div class="d-flex gap-2 justify-content-end mt-3">
            <button class="btn-custom btn-primary-custom" onclick="closeResponseModal()">Cancel</button>
            <button class="btn-custom btn-warning-custom" onclick="submitResponse()">Send Response</button>
        </div>
    </div>
</div>

<!-- Status Update Modal -->
<div id="statusModal" class="modal-custom">
    <div class="modal-content-custom">
        <div class="modal-header-custom">
            <h5 class="mb-0"><i class="fas fa-tasks me-2" style="color: var(--primary-orange);"></i> Update Issue Status</h5>
            <span style="cursor: pointer; font-size: 1.5rem;" onclick="closeStatusModal()">&times;</span>
        </div>
        <input type="hidden" id="statusIssueId">
        <div class="mb-3">
            <label class="form-label">Select Status:</label>
            <select id="newStatus" class="form-select">
                <option value="open">Open</option>
                <option value="in_progress">In Progress</option>
                <option value="resolved">Resolved</option>
                <option value="closed">Closed</option>
            </select>
        </div>
        <div class="d-flex gap-2 justify-content-end">
            <button class="btn-custom btn-primary-custom" onclick="closeStatusModal()">Cancel</button>
            <button class="btn-custom btn-warning-custom" onclick="updateStatus()">Update Status</button>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="landlord_dashboard.php">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_dashboard.php">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="landlord_verify_receipts.php">
                        <i class="fas fa-receipt me-1"></i> Receipts
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom px-3 py-2" href="manage_hostel.php">
                        <i class="fas fa-building me-1"></i> Manage Hostel
                    </a>
                </li>
                <li class="nav-item">
                    <button class="theme-toggle" id="themeToggle">
                        <i id="themeIcon" class="fas fa-moon"></i>
                    </button>
                </li>
                <li class="nav-item">
                    <a class="nav-link btn-custom btn-danger-custom px-3 py-2" href="#" onclick="logout()">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card open" onclick="filterByStatus('open')">
                <div class="number"><?php echo $stats['open']; ?></div>
                <div class="label">Open Issues</div>
            </div>
            <div class="stat-card in_progress" onclick="filterByStatus('in_progress')">
                <div class="number"><?php echo $stats['in_progress']; ?></div>
                <div class="label">In Progress</div>
            </div>
            <div class="stat-card resolved" onclick="filterByStatus('resolved')">
                <div class="number"><?php echo $stats['resolved']; ?></div>
                <div class="label">Resolved</div>
            </div>
            <div class="stat-card closed" onclick="filterByStatus('closed')">
                <div class="number"><?php echo $stats['closed']; ?></div>
                <div class="label">Closed</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-card">
            <div class="row g-3 align-items-center">
                <div class="col-md-5">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchInput" placeholder="Search by student name or issue title..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="filter-buttons">
                        <button class="filter-btn <?php echo $status_filter == 'all' ? 'active' : ''; ?>" onclick="filterByStatus('all')">All</button>
                        <button class="filter-btn <?php echo $status_filter == 'open' ? 'active' : ''; ?>" onclick="filterByStatus('open')">Open</button>
                        <button class="filter-btn <?php echo $status_filter == 'in_progress' ? 'active' : ''; ?>" onclick="filterByStatus('in_progress')">In Progress</button>
                        <button class="filter-btn <?php echo $status_filter == 'resolved' ? 'active' : ''; ?>" onclick="filterByStatus('resolved')">Resolved</button>
                        <button class="filter-btn <?php echo $status_filter == 'closed' ? 'active' : ''; ?>" onclick="filterByStatus('closed')">Closed</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Issues List -->
        <?php if (count($issues_list) > 0): ?>
        <div class="issues-grid">
            <?php foreach ($issues_list as $issue): 
                $status_class = '';
                $status_display = '';
                if ($issue['status'] == 'open') {
                    $status_class = 'status-open';
                    $status_display = 'Open';
                } elseif ($issue['status'] == 'in_progress') {
                    $status_class = 'status-in_progress';
                    $status_display = 'In Progress';
                } elseif ($issue['status'] == 'resolved') {
                    $status_class = 'status-resolved';
                    $status_display = 'Resolved';
                } else {
                    $status_class = 'status-closed';
                    $status_display = 'Closed';
                }
            ?>
            <div class="issue-card" data-status="<?php echo $issue['status']; ?>">
                <div class="issue-header">
                    <div class="issue-title"><?php echo htmlspecialchars($issue['title']); ?></div>
                    <div class="issue-meta">
                        <span><i class="fas fa-door-open"></i> Room <?php echo $issue['room_number']; ?></span>
                        <span><i class="far fa-clock"></i> <?php echo date('M j, Y g:i A', strtotime($issue['created_at'])); ?></span>
                    </div>
                    <div class="status-badge <?php echo $status_class; ?>">
                        <?php echo $status_display; ?>
                    </div>
                </div>
                <div class="issue-body">
                    <div class="student-info">
                        <div class="row">
                            <div class="col-md-12">
                                <p class="mb-1"><i class="fas fa-user-graduate me-2"></i> <?php echo htmlspecialchars($issue['student_name']); ?></p>
                                <p class="mb-1"><i class="fas fa-envelope me-2"></i> <?php echo htmlspecialchars($issue['student_email']); ?></p>
                                <p class="mb-0"><i class="fas fa-phone me-2"></i> <?php echo htmlspecialchars($issue['student_phone']); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="issue-description">
                        <strong>Description:</strong><br>
                        <?php echo nl2br(htmlspecialchars($issue['description'])); ?>
                    </div>
                    <div class="response-count">
                        <i class="fas fa-comments me-1"></i> <?php echo $issue['response_count']; ?> response(s)
                    </div>
                </div>
                <div class="issue-footer">
                    <button class="btn-custom btn-primary-custom" onclick="openResponseModal(<?php echo $issue['id']; ?>, '<?php echo addslashes($issue['student_name']); ?>', '<?php echo addslashes($issue['title']); ?>')">
                        <i class="fas fa-reply"></i> Respond
                    </button>
                    <button class="btn-custom btn-warning-custom" onclick="openStatusModal(<?php echo $issue['id']; ?>, '<?php echo $issue['status']; ?>')">
                        <i class="fas fa-tasks"></i> Update Status
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-check-circle fa-3x mb-3" style="color: var(--success);"></i>
            <h5>No Issues Found</h5>
            <p class="text-muted">There are no issues reported by students.</p>
        </div>
        <?php endif; ?>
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

    let currentIssueId = null;
    
    function filterByStatus(status) {
        let url = '?status=' + status;
        const search = document.getElementById('searchInput').value;
        if (search) url += '&search=' + encodeURIComponent(search);
        window.location.href = url;
    }
    
    // Search with debounce
    let searchTimeout;
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                let url = '?';
                const status = '<?php echo $status_filter; ?>';
                const search = this.value;
                if (status !== 'all') url += 'status=' + status + '&';
                if (search) url += 'search=' + encodeURIComponent(search);
                window.location.href = url;
            }, 500);
        });
    }
    
    function openResponseModal(issueId, studentName, issueTitle) {
        currentIssueId = issueId;
        document.getElementById('modalIssueInfo').innerHTML = `
            <div class="mb-3">
                <p class="mb-1"><strong>Student:</strong> ${studentName}</p>
                <p><strong>Issue:</strong> ${issueTitle}</p>
                <hr>
            </div>
        `;
        
        // Load existing responses
        fetch(`get_issue_responses.php?issue_id=${issueId}`)
            .then(response => response.json())
            .then(data => {
                const responseList = document.getElementById('responseList');
                if (data.error) {
                    responseList.innerHTML = `<div class="text-center p-3 text-danger">${data.error}</div>`;
                    return;
                }
                
                if (data.length > 0) {
                    let html = '<h6 class="mb-2">Previous Responses:</h6>';
                    data.forEach(resp => {
                        html += `
                            <div class="response-item ${resp.sender_type}">
                                <div class="response-text">${resp.message}</div>
                                <div class="response-time">${resp.created_at} - ${resp.sender_name}</div>
                            </div>
                        `;
                    });
                    responseList.innerHTML = html;
                } else {
                    responseList.innerHTML = '<p class="text-muted text-center py-3">No responses yet.</p>';
                }
            })
            .catch(error => {
                document.getElementById('responseList').innerHTML = '<div class="text-center p-3 text-danger">Error loading responses</div>';
            });
        
        document.getElementById('responseModal').classList.add('active');
    }
    
    function closeResponseModal() {
        document.getElementById('responseModal').classList.remove('active');
        document.getElementById('responseMessage').value = '';
    }
    
    function submitResponse() {
        const message = document.getElementById('responseMessage').value.trim();
        if (!message) {
            showToast('Please enter a response message', 'error');
            return;
        }
        
        fetch('submit_issue_response.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                issue_id: currentIssueId,
                message: message
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast('Response sent successfully!', 'success');
                closeResponseModal();
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(data.error || 'Failed to send response', 'error');
            }
        })
        .catch(error => {
            showToast('Error sending response', 'error');
            console.error(error);
        });
    }
    
    function openStatusModal(issueId, currentStatus) {
        currentIssueId = issueId;
        document.getElementById('statusIssueId').value = issueId;
        document.getElementById('newStatus').value = currentStatus;
        document.getElementById('statusModal').classList.add('active');
    }
    
    function closeStatusModal() {
        document.getElementById('statusModal').classList.remove('active');
    }
    
    function updateStatus() {
        const newStatus = document.getElementById('newStatus').value;
        
        fetch('update_issue_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                issue_id: currentIssueId,
                status: newStatus
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast('Status updated successfully!', 'success');
                closeStatusModal();
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(data.error || 'Failed to update status', 'error');
            }
        })
        .catch(error => {
            showToast('Error updating status', 'error');
            console.error(error);
        });
    }
    
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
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
    
    function logout() {
        window.location.href = 'logout.php';
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>