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
$error = '';
$success = '';

// Get student's active occupants (rooms they are staying in)
$occupants = $conn->query("
    SELECT o.*, h.name as hostel_name, h.id as hostel_id, r.room_number
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    WHERE o.user_id = $user_id AND o.status = 'active'
    ORDER BY o.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

if (empty($occupants)) {
    header("Location: student_dashboard.php?msg=no_active_booking");
    exit();
}

$issue_count = $conn->query("SELECT COUNT(*) as count FROM issues WHERE user_id = $user_id")->fetch_assoc()['count'];

$categories = [
    'maintenance' => ['label' => 'Maintenance', 'icon' => 'fa-tools', 'color' => '#f59e0b'],
    'plumbing' => ['label' => 'Plumbing', 'icon' => 'fa-faucet', 'color' => '#3b82f6'],
    'electrical' => ['label' => 'Electrical', 'icon' => 'fa-bolt', 'color' => '#f97316'],
    'cleaning' => ['label' => 'Cleaning', 'icon' => 'fa-broom', 'color' => '#10b981'],
    'noise' => ['label' => 'Noise Complaint', 'icon' => 'fa-volume-up', 'color' => '#ef4444'],
    'security' => ['label' => 'Security', 'icon' => 'fa-shield-alt', 'color' => '#64748b'],
    'payment' => ['label' => 'Payment Issue', 'icon' => 'fa-credit-card', 'color' => '#ec4899'],
    'neighbor' => ['label' => 'Neighbor Conflict', 'icon' => 'fa-users', 'color' => '#14b8a6'],
    'other' => ['label' => 'Other', 'icon' => 'fa-question-circle', 'color' => '#64748b']
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $occupant_id = (int)$_POST['occupant_id'];
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $priority = $_POST['priority'];
    $category = $_POST['category'];
    
    $errors = [];
    if (empty($title)) $errors[] = "Title is required";
    if (strlen($title) < 5) $errors[] = "Title must be at least 5 characters";
    if (empty($description)) $errors[] = "Description is required";
    if (strlen($description) < 10) $errors[] = "Description must be at least 10 characters";
    
    $occupant = $conn->query("SELECT * FROM occupants WHERE id = $occupant_id AND user_id = $user_id")->fetch_assoc();
    
    if (!$occupant) {
        $errors[] = "Invalid room selection";
    }
    
    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO issues (occupant_id, user_id, hostel_id, room_id, title, description, priority, category, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'open', NOW())");
        $stmt->bind_param("iiiissss", $occupant_id, $user_id, $occupant['hostel_id'], $occupant['room_id'], $title, $description, $priority, $category);
        
        if ($stmt->execute()) {
            $notif_title = "Issue Reported: " . substr($title, 0, 50);
            $notif_message = "Your issue has been reported successfully. The landlord will review it shortly.";
            $conn->query("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES ($user_id, '$notif_title', '$notif_message', 'info', NOW())");
            
            $success = "Issue reported successfully! The landlord will review it shortly.";
            $_POST = [];
        } else {
            $error = "Failed to report issue. Please try again.";
        }
        $stmt->close();
    } else {
        $error = implode("<br>", $errors);
    }
}

$selected_occupant = $_POST['occupant_id'] ?? '';
$selected_title = $_POST['title'] ?? '';
$selected_description = $_POST['description'] ?? '';
$selected_priority = $_POST['priority'] ?? 'medium';
$selected_category = $_POST['category'] ?? 'maintenance';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Report Issue - Hostel Connect</title>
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
            padding: 2rem 1rem;
        }

        /* Card */
        .report-card {
            background: var(--card-bg);
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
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

        /* Header */
        .report-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 2rem;
            text-align: center;
            color: white;
        }

        .report-icon {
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

        .report-icon i {
            font-size: 2.5rem;
            color: white;
        }

        .report-header h2 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .report-header p {
            opacity: 0.9;
            font-size: 0.9rem;
        }

        /* Form Body */
        .report-body {
            padding: 2rem;
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .form-label .required {
            color: var(--danger);
            margin-left: 0.25rem;
        }

        .form-control, .form-select {
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249, 115, 22, 0.25);
            outline: none;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

        /* Priority Buttons */
        .priority-buttons {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .priority-btn {
            flex: 1;
            padding: 0.6rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-secondary);
        }

        .priority-btn:hover {
            transform: translateY(-2px);
        }

        .priority-btn.low.active { background: #10b981; border-color: #10b981; color: white; }
        .priority-btn.medium.active { background: #f59e0b; border-color: #f59e0b; color: white; }
        .priority-btn.high.active { background: #f97316; border-color: #f97316; color: white; }
        .priority-btn.urgent.active { background: #ef4444; border-color: #ef4444; color: white; }

        /* Category Grid */
        .category-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 0.75rem;
        }

        .category-option {
            padding: 0.6rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            background: var(--bg-primary);
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
            font-size: 0.8rem;
            font-weight: 500;
            color: var(--text-secondary);
        }

        .category-option:hover {
            transform: translateY(-2px);
            border-color: var(--primary-orange);
        }

        .category-option.active {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border-color: transparent;
        }

        .category-option i {
            margin-right: 0.5rem;
        }

        /* Character Counter */
        .character-counter {
            font-size: 0.7rem;
            color: var(--text-secondary);
            text-align: right;
            margin-top: 0.25rem;
        }

        /* Info Box */
        .info-box {
            background: rgba(59, 130, 246, 0.1);
            padding: 0.75rem;
            border-radius: 0.75rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.8rem;
            color: var(--info);
            border-left: 4px solid var(--info);
        }

        /* Buttons */
        .btn-submit {
            width: 100%;
            padding: 0.85rem;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-submit:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(30, 58, 138, 0.3);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1.5rem;
        }

        .alert-success-custom {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger-custom {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 1rem;
            color: var(--primary-orange);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
        }

        .back-link:hover {
            color: var(--primary-blue);
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 768px) {
            body { padding: 1rem; }
            .report-header { padding: 1.5rem; }
            .report-header h2 { font-size: 1.4rem; }
            .report-body { padding: 1.5rem; }
            .priority-buttons { flex-direction: column; }
            .category-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="report-card">
                <!-- Header -->
                <div class="report-header">
                    <div class="report-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h2>Report an Issue</h2>
                    <p>Let your landlord know about any problems</p>
                </div>

                <!-- Body -->
                <div class="report-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger-custom alert-custom">
                            <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success-custom alert-custom">
                            <i class="fas fa-check-circle me-2"></i> <?php echo $success; ?>
                        </div>
                        <div class="info-box">
                            <i class="fas fa-bell"></i>
                            You will be notified when the landlord responds to your issue.
                        </div>
                        <div class="text-center mt-3">
                            <a href="my_issues.php" class="btn-submit" style="display: inline-block; width: auto; padding: 0.6rem 1.5rem;">
                                <i class="fas fa-eye me-2"></i> View My Issues
                            </a>
                        </div>
                        <a href="student_dashboard.php" class="back-link mt-3">← Back to Dashboard</a>
                    <?php else: ?>
                        <form method="POST" id="issueForm">
                            <!-- Select Room -->
                            <div class="mb-3">
                                <label class="form-label">Select Room <span class="required">*</span></label>
                                <select name="occupant_id" class="form-select" required>
                                    <option value="">-- Select your room --</option>
                                    <?php foreach ($occupants as $occ): ?>
                                        <option value="<?php echo $occ['id']; ?>" <?php echo $selected_occupant == $occ['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($occ['hostel_name']); ?> - Room <?php echo $occ['room_number']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Issue Title -->
                            <div class="mb-3">
                                <label class="form-label">Issue Title <span class="required">*</span></label>
                                <input type="text" class="form-control" name="title" id="title" placeholder="Brief summary of the issue" required value="<?php echo htmlspecialchars($selected_title); ?>" maxlength="100">
                                <div class="character-counter" id="titleCounter">0/100 characters</div>
                            </div>
                            
                            <!-- Category -->
                            <div class="mb-3">
                                <label class="form-label">Category <span class="required">*</span></label>
                                <div class="category-grid" id="categorySelect">
                                    <?php foreach ($categories as $key => $cat): ?>
                                        <div class="category-option <?php echo $selected_category == $key ? 'active' : ''; ?>" data-value="<?php echo $key; ?>">
                                            <i class="fas <?php echo $cat['icon']; ?>"></i> <?php echo $cat['label']; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <input type="hidden" name="category" id="category" value="<?php echo htmlspecialchars($selected_category); ?>">
                            </div>
                            
                            <!-- Priority -->
                            <div class="mb-3">
                                <label class="form-label">Priority <span class="required">*</span></label>
                                <div class="priority-buttons" id="prioritySelect">
                                    <div class="priority-btn low <?php echo $selected_priority == 'low' ? 'active' : ''; ?>" data-value="low">
                                        <i class="fas fa-thermometer-low me-1"></i> Low
                                    </div>
                                    <div class="priority-btn medium <?php echo $selected_priority == 'medium' ? 'active' : ''; ?>" data-value="medium">
                                        <i class="fas fa-thermometer-half me-1"></i> Medium
                                    </div>
                                    <div class="priority-btn high <?php echo $selected_priority == 'high' ? 'active' : ''; ?>" data-value="high">
                                        <i class="fas fa-thermometer-high me-1"></i> High
                                    </div>
                                    <div class="priority-btn urgent <?php echo $selected_priority == 'urgent' ? 'active' : ''; ?>" data-value="urgent">
                                        <i class="fas fa-exclamation-triangle me-1"></i> Urgent
                                    </div>
                                </div>
                                <input type="hidden" name="priority" id="priority" value="<?php echo htmlspecialchars($selected_priority); ?>">
                            </div>
                            
                            <!-- Description -->
                            <div class="mb-3">
                                <label class="form-label">Description <span class="required">*</span></label>
                                <textarea class="form-control" name="description" id="description" placeholder="Please provide detailed information about the issue..." required maxlength="500"><?php echo htmlspecialchars($selected_description); ?></textarea>
                                <div class="character-counter" id="descCounter">0/500 characters</div>
                            </div>
                            
                            <div class="info-box">
                                <i class="fas fa-info-circle"></i> 
                                The landlord will be notified immediately and will respond to your issue within 24-48 hours.
                            </div>
                            
                            <button type="submit" class="btn-submit">
                                <i class="fas fa-paper-plane me-2"></i> Submit Report
                            </button>
                        </form>
                        <a href="student_dashboard.php" class="back-link mt-3">← Back to Dashboard</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Category selection
    const categoryOptions = document.querySelectorAll('.category-option');
    const categoryInput = document.getElementById('category');
    
    categoryOptions.forEach(option => {
        option.addEventListener('click', function() {
            categoryOptions.forEach(opt => opt.classList.remove('active'));
            this.classList.add('active');
            categoryInput.value = this.dataset.value;
        });
    });
    
    // Priority selection
    const priorityOptions = document.querySelectorAll('.priority-btn');
    const priorityInput = document.getElementById('priority');
    
    priorityOptions.forEach(option => {
        option.addEventListener('click', function() {
            priorityOptions.forEach(opt => opt.classList.remove('active'));
            this.classList.add('active');
            priorityInput.value = this.dataset.value;
        });
    });
    
    // Character counter for title
    const titleInput = document.getElementById('title');
    const titleCounter = document.getElementById('titleCounter');
    
    if (titleInput) {
        titleInput.addEventListener('input', function() {
            const count = this.value.length;
            titleCounter.textContent = `${count}/100 characters`;
            if (count >= 100) {
                titleCounter.style.color = '#ef4444';
            } else {
                titleCounter.style.color = '#64748b';
            }
        });
        titleInput.dispatchEvent(new Event('input'));
    }
    
    // Character counter for description
    const descInput = document.getElementById('description');
    const descCounter = document.getElementById('descCounter');
    
    if (descInput) {
        descInput.addEventListener('input', function() {
            const count = this.value.length;
            descCounter.textContent = `${count}/500 characters`;
            if (count >= 500) {
                descCounter.style.color = '#ef4444';
            } else {
                descCounter.style.color = '#64748b';
            }
        });
        descInput.dispatchEvent(new Event('input'));
    }
    
    // Form validation
    const form = document.getElementById('issueForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const title = titleInput.value.trim();
            const description = descInput.value.trim();
            
            if (title.length < 5) {
                e.preventDefault();
                alert('Please enter a title with at least 5 characters');
                titleInput.focus();
                return false;
            }
            
            if (description.length < 10) {
                e.preventDefault();
                alert('Please provide a detailed description (at least 10 characters)');
                descInput.focus();
                return false;
            }
        });
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>