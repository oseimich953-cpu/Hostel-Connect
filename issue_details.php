<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
include 'config.php';

$issue_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// First, let's check what columns exist in issue_responses table
$columns_check = $conn->query("SHOW COLUMNS FROM issue_responses");
$response_columns = [];
if ($columns_check) {
    while ($col = $columns_check->fetch_assoc()) {
        $response_columns[] = $col['Field'];
    }
}

// Determine column names
$has_responder_id = in_array('responder_id', $response_columns);
$has_user_id = in_array('user_id', $response_columns);
$has_responder_type = in_array('responder_type', $response_columns);
$has_responder_name = in_array('responder_name', $response_columns);
$has_message = in_array('message', $response_columns);
$has_created_at = in_array('created_at', $response_columns);

// Get issue details - using correct column names
$issue_query = "
    SELECT i.*, h.name as hostel_name, r.room_number, u.full_name as student_name
    FROM issues i
    LEFT JOIN hostels h ON i.hostel_id = h.id
    LEFT JOIN rooms r ON i.room_id = r.id
    LEFT JOIN users u ON i.user_id = u.id
    WHERE i.id = $issue_id
";

$issue_result = $conn->query($issue_query);
if (!$issue_result) {
    die("Query Error: " . $conn->error);
}
$issue = $issue_result->fetch_assoc();

if (!$issue) {
    header("Location: " . ($role == 'student' ? 'student_dashboard.php' : 'landlord_dashboard.php'));
    exit();
}

// Build responses query based on available columns
if ($has_responder_id && in_array('users', array_column($conn->query("SHOW TABLES")->fetch_all(), 0))) {
    $responses_query = "
        SELECT ir.*, u.full_name as responder_name, u.role as responder_role
        FROM issue_responses ir
        LEFT JOIN users u ON ir.responder_id = u.id
        WHERE ir.issue_id = $issue_id
        ORDER BY ir.created_at ASC
    ";
} elseif ($has_user_id) {
    $responses_query = "
        SELECT ir.*, u.full_name as responder_name, u.role as responder_role
        FROM issue_responses ir
        LEFT JOIN users u ON ir.user_id = u.id
        WHERE ir.issue_id = $issue_id
        ORDER BY ir.created_at ASC
    ";
} else {
    $responses_query = "
        SELECT ir.*
        FROM issue_responses ir
        WHERE ir.issue_id = $issue_id
        ORDER BY ir.created_at ASC
    ";
}

$responses_result = $conn->query($responses_query);
$responses = $responses_result ? $responses_result->fetch_all(MYSQLI_ASSOC) : [];

// Add response
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_response'])) {
    $message = trim($_POST['message']);
    
    if (!empty($message)) {
        $responder_type = ($role == 'student') ? 'student' : (($role == 'landlord') ? 'landlord' : 'admin');
        
        // Build insert query based on available columns
        if ($has_responder_id && $has_responder_type && $has_message) {
            $stmt = $conn->prepare("INSERT INTO issue_responses (issue_id, responder_id, responder_type, message, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->bind_param("iiss", $issue_id, $user_id, $responder_type, $message);
        } elseif ($has_user_id && $has_message) {
            $stmt = $conn->prepare("INSERT INTO issue_responses (issue_id, user_id, message, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->bind_param("iis", $issue_id, $user_id, $message);
        } elseif ($has_responder_name && $has_responder_type && $has_message) {
            $user_info = $conn->query("SELECT full_name FROM users WHERE id = $user_id")->fetch_assoc();
            $responder_name = $user_info['full_name'];
            $stmt = $conn->prepare("INSERT INTO issue_responses (issue_id, responder_name, responder_type, message, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->bind_param("isss", $issue_id, $responder_name, $responder_type, $message);
        } else {
            die("Unable to insert response: Unknown table structure. Please check your issue_responses table columns.");
        }
        
        if ($stmt->execute()) {
            // Update issue status if student responds to resolved issue
            if ($role == 'student' && $issue['status'] == 'resolved') {
                $conn->query("UPDATE issues SET status = 'in_progress', updated_at = NOW() WHERE id = $issue_id");
            }
            header("Location: issue_details.php?id=$issue_id");
            exit();
        } else {
            $error = "Failed to add response: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error = "Please enter a message.";
    }
}

$status_colors = [
    'open' => '#ffc107',
    'in_progress' => '#17a2b8',
    'resolved' => '#28a745',
    'closed' => '#6c757d'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Issue Details - Hostel Connect</title>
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
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--gray-50);
            color: var(--gray-800);
        }

        /* Navbar */
        .navbar-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1rem 0;
        }

        .navbar-brand {
            font-weight: 800;
            font-size: 1.5rem;
            color: white;
        }

        .navbar-brand i {
            color: #f97316;
        }

        .nav-link-custom {
            color: rgba(255,255,255,0.9);
            font-weight: 500;
            transition: all 0.3s;
        }

        .nav-link-custom:hover {
            color: #f97316;
        }

        /* Main Container */
        .main-container {
            padding: 2rem 1rem;
        }

        /* Cards */
        .card-custom {
            background: white;
            border-radius: 1.5rem;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
            border: none;
        }

        .card-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1rem 1.5rem;
            color: white;
        }

        .card-header-custom h3 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .card-body-custom {
            padding: 1.5rem;
        }

        /* Issue Details */
        .issue-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .issue-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            font-size: 0.8rem;
            color: var(--gray-600);
            margin-bottom: 1rem;
        }

        .badge-custom {
            padding: 0.35rem 0.75rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        /* Response Item */
        .response-item {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: var(--gray-50);
            border-radius: 1rem;
        }

        .response-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .response-avatar-student {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
        }

        .response-content {
            flex: 1;
        }

        .response-name {
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .response-time {
            font-size: 0.7rem;
            color: var(--gray-600);
            margin-bottom: 0.5rem;
        }

        .response-message {
            color: var(--gray-700);
            line-height: 1.6;
            font-size: 0.9rem;
        }

        /* Form */
        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--gray-700);
        }

        .form-control {
            border-radius: 0.75rem;
            border: 2px solid var(--gray-200);
            padding: 0.75rem;
            font-family: 'Poppins', sans-serif;
        }

        .form-control:focus {
            border-color: #f97316;
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
        }

        .btn-submit {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
            border: none;
            padding: 0.6rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-submit:hover {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            transform: translateY(-2px);
        }

        .btn-back {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            padding: 0.5rem 1.2rem;
            border-radius: 50px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s;
            display: inline-block;
        }

        .btn-back:hover {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        /* Alert */
        .alert-custom {
            border-radius: 1rem;
            border: none;
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--gray-600);
        }

        @media (max-width: 768px) {
            .issue-title { font-size: 1.1rem; }
            .card-body-custom { padding: 1rem; }
            .response-item { padding: 0.75rem; }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-custom navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="<?php echo ($role == 'student') ? 'student_dashboard.php' : 'landlord_dashboard.php'; ?>">
            <i class="fas fa-home me-2"></i>Hostel Connect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <a class="nav-link nav-link-custom" href="<?php echo ($role == 'student') ? 'student_dashboard.php' : 'landlord_dashboard.php'; ?>">
                        <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom" href="<?php echo ($role == 'student') ? 'my_issues.php' : 'landlord_issues.php'; ?>">
                        <i class="fas fa-bug me-1"></i> My Issues
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-custom" href="logout.php">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="main-container">
    <div class="container">
        <!-- Back Button -->
        <div class="mb-3">
            <a href="<?php echo ($role == 'student') ? 'my_issues.php' : 'landlord_issues.php'; ?>" class="btn-back">
                <i class="fas fa-arrow-left me-2"></i> Back to Issues
            </a>
        </div>

        <!-- Error/Success Messages -->
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-custom mb-3">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-custom mb-3">
                <i class="fas fa-check-circle me-2"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <!-- Issue Details Card -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h3><i class="fas fa-ticket-alt me-2"></i> Issue Details</h3>
            </div>
            <div class="card-body-custom">
                <div class="issue-title"><?php echo htmlspecialchars($issue['title']); ?></div>
                <div class="issue-meta">
                    <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($issue['hostel_name']); ?></span>
                    <span><i class="fas fa-door-open"></i> Room <?php echo $issue['room_number']; ?></span>
                    <span><i class="fas fa-user"></i> Reported by: <?php echo htmlspecialchars($issue['student_name']); ?></span>
                    <span><i class="fas fa-calendar"></i> <?php echo date('F d, Y g:i A', strtotime($issue['created_at'])); ?></span>
                </div>
                <div class="mb-3 d-flex gap-2 flex-wrap">
                    <span class="badge-custom" style="background: <?php echo $status_colors[$issue['status']]; ?>20; color: <?php echo $status_colors[$issue['status']]; ?>;">
                        <i class="fas fa-circle" style="font-size: 0.6rem;"></i> Status: <?php echo ucfirst(str_replace('_', ' ', $issue['status'])); ?>
                    </span>
                    <span class="badge-custom" style="background: #10b98120; color: #10b981;">
                        <i class="fas fa-flag"></i> Priority: <?php echo ucfirst($issue['priority']); ?>
                    </span>
                    <span class="badge-custom" style="background: #3b82f620; color: #3b82f6;">
                        <i class="fas fa-tag"></i> Category: <?php echo ucfirst($issue['category']); ?>
                    </span>
                </div>
                <div>
                    <strong class="mb-2 d-block">Description:</strong>
                    <p style="line-height: 1.6; color: var(--gray-700);"><?php echo nl2br(htmlspecialchars($issue['description'])); ?></p>
                </div>
            </div>
        </div>
        
        <!-- Responses Card -->
        <div class="card-custom">
            <div class="card-header-custom">
                <h3><i class="fas fa-comments me-2"></i> Conversation (<?php echo count($responses); ?> responses)</h3>
            </div>
            <div class="card-body-custom">
                <?php if (count($responses) > 0): ?>
                    <?php foreach ($responses as $response): 
                        $is_student = false;
                        if (isset($response['responder_type'])) {
                            $is_student = $response['responder_type'] == 'student';
                        } elseif (isset($response['responder_role'])) {
                            $is_student = $response['responder_role'] == 'student';
                        }
                    ?>
                    <div class="response-item">
                        <div class="response-avatar <?php echo $is_student ? 'response-avatar-student' : ''; ?>">
                            <?php 
                            if (isset($response['responder_name'])) {
                                echo strtoupper(substr($response['responder_name'], 0, 1));
                            } else {
                                echo '<i class="fas fa-user"></i>';
                            }
                            ?>
                        </div>
                        <div class="response-content">
                            <div class="response-name">
                                <?php 
                                if (isset($response['responder_name'])) {
                                    echo htmlspecialchars($response['responder_name']);
                                } else {
                                    echo 'User';
                                }
                                ?>
                                <span style="font-size:0.7rem; color: var(--gray-600); margin-left:0.5rem">
                                    (<?php 
                                    if (isset($response['responder_type'])) {
                                        echo ucfirst($response['responder_type']);
                                    } elseif (isset($response['responder_role'])) {
                                        echo ucfirst($response['responder_role']);
                                    } else {
                                        echo 'User';
                                    }
                                    ?>)
                                </span>
                            </div>
                            <div class="response-time">
                                <?php echo date('F d, Y g:i A', strtotime($response['created_at'])); ?>
                            </div>
                            <div class="response-message">
                                <?php echo nl2br(htmlspecialchars($response['message'])); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-comment-dots fa-3x mb-3" style="color: var(--gray-400);"></i>
                        <p class="mb-0">No responses yet. Be the first to respond!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Add Response Card -->
        <?php if ($issue['status'] != 'closed'): ?>
        <div class="card-custom">
            <div class="card-header-custom">
                <h3><i class="fas fa-reply me-2"></i> Add Response</h3>
            </div>
            <div class="card-body-custom">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Your Message</label>
                        <textarea class="form-control" name="message" rows="4" placeholder="Type your message here..." required></textarea>
                    </div>
                    <button type="submit" name="add_response" class="btn-submit">
                        <i class="fas fa-paper-plane me-2"></i> Send Response
                    </button>
                </form>
            </div>
        </div>
        <?php else: ?>
        <div class="card-custom" style="background: var(--gray-100);">
            <div class="card-body-custom text-center">
                <i class="fas fa-lock fa-2x mb-2" style="color: var(--gray-600);"></i>
                <p class="mb-0">This issue is closed. No further responses allowed.</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>