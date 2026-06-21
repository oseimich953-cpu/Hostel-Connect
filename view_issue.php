<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$user_id = $_SESSION['user_id'];
$issue_id = (int)$_GET['id'];

// Get issue details
$issue = $conn->query("
    SELECT i.*, u.full_name as student_name, u.email, u.phone, r.room_number, h.name as hostel_name
    FROM issues i
    JOIN users u ON i.user_id = u.id
    JOIN rooms r ON i.room_id = r.id
    JOIN hostels h ON i.hostel_id = h.id
    WHERE i.id = $issue_id
")->fetch_assoc();

if (!$issue) {
    header("Location: landlord_issues.php");
    exit();
}

// Get responses
$responses = $conn->query("
    SELECT ir.*, u.full_name as responder_name, u.role
    FROM issue_responses ir
    JOIN users u ON ir.responder_id = u.id
    WHERE ir.issue_id = $issue_id
    ORDER BY ir.created_at ASC
")->fetch_all(MYSQLI_ASSOC);

// Handle status update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_status'])) {
        $new_status = $_POST['status'];
        $conn->query("UPDATE issues SET status = '$new_status', updated_at = NOW() WHERE id = $issue_id");
        header("Location: view_issue.php?id=$issue_id");
        exit();
    }
    
    if (isset($_POST['add_response'])) {
        $message = trim($_POST['message']);
        if (!empty($message)) {
            $stmt = $conn->prepare("INSERT INTO issue_responses (issue_id, responder_id, responder_type, message) VALUES (?, ?, 'landlord', ?)");
            $stmt->bind_param("iis", $issue_id, $user_id, $message);
            $stmt->execute();
            $stmt->close();
            
            // Update issue status to in_progress if it was open
            if ($issue['status'] == 'open') {
                $conn->query("UPDATE issues SET status = 'in_progress', updated_at = NOW() WHERE id = $issue_id");
            }
            header("Location: view_issue.php?id=$issue_id");
            exit();
        }
    }
}

$status_colors = [
    'open' => '#ffc107',
    'in_progress' => '#17a2b8',
    'resolved' => '#28a745',
    'closed' => '#6c757d'
];

$priority_colors = [
    'low' => '#28a745',
    'medium' => '#ffc107',
    'high' => '#fd7e14',
    'urgent' => '#dc3545'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Issue - Landlord</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Poppins',sans-serif;background:#f0f2f5}
        .header{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;padding:1rem 2rem}
        .container{max-width:1000px;margin:2rem auto;padding:0 1rem}
        .card{background:#fff;border-radius:16px;padding:1.5rem;margin-bottom:1.5rem;box-shadow:0 2px 10px rgba(0,0,0,0.05)}
        .issue-title{font-size:1.3rem;font-weight:600;margin-bottom:0.5rem}
        .issue-meta{display:flex;gap:1rem;flex-wrap:wrap;font-size:0.8rem;color:#666;margin-bottom:1rem}
        .badge{padding:0.25rem 0.75rem;border-radius:20px;font-size:0.7rem;font-weight:600}
        .response-item{display:flex;gap:1rem;margin-bottom:1.5rem;padding-bottom:1rem;border-bottom:1px solid #eee}
        .response-avatar{width:40px;height:40px;border-radius:50%;background:#667eea;color:#fff;display:flex;align-items:center;justify-content:center}
        .response-content{flex:1}
        .response-name{font-weight:600;margin-bottom:0.25rem}
        .response-time{font-size:0.7rem;color:#999;margin-bottom:0.5rem}
        .response-message{color:#333;line-height:1.5}
        .form-group{margin-bottom:1rem}
        select,textarea{width:100%;padding:0.75rem;border:2px solid #e0e0e0;border-radius:12px;font-family:'Poppins',sans-serif}
        textarea:focus,select:focus{outline:none;border-color:#667eea}
        .btn{padding:0.5rem 1rem;border-radius:8px;border:none;cursor:pointer;font-weight:500}
        .btn-primary{background:#667eea;color:#fff}
        .btn-success{background:#28a745;color:#fff}
        .action-buttons{display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:1rem}
        .student-info{background:#f8f9fa;padding:1rem;border-radius:12px;margin-bottom:1rem}
        .back-link{display:inline-block;color:#667eea;text-decoration:none;margin-top:1rem}
        @media (max-width:480px){.card{padding:1rem}}
    </style>
</head>
<body>
    <header class="header">
        <h1><i class="fas fa-ticket-alt"></i> Issue Details</h1>
        <a href="landlord_issues.php" style="color:#fff">← Back to Issues</a>
    </header>
    
    <div class="container">
        <!-- Issue Details Card -->
        <div class="card">
            <div class="issue-title"><?php echo htmlspecialchars($issue['title']); ?></div>
            <div class="issue-meta">
                <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($issue['student_name']); ?></span>
                <span><i class="fas fa-envelope"></i> <?php echo $issue['email']; ?></span>
                <span><i class="fas fa-phone"></i> <?php echo $issue['phone']; ?></span>
                <span><i class="fas fa-door-open"></i> Room <?php echo $issue['room_number']; ?></span>
                <span><i class="fas fa-calendar"></i> <?php echo date('F d, Y g:i A', strtotime($issue['created_at'])); ?></span>
            </div>
            <div style="margin-bottom:1rem">
                <span class="badge" style="background:<?php echo $priority_colors[$issue['priority']]; ?>20; color:<?php echo $priority_colors[$issue['priority']]; ?>">
                    Priority: <?php echo ucfirst($issue['priority']); ?>
                </span>
                <span class="badge" style="background:<?php echo $status_colors[$issue['status']]; ?>20; color:<?php echo $status_colors[$issue['status']]; ?>; margin-left:0.5rem">
                    Status: <?php echo ucfirst(str_replace('_', ' ', $issue['status'])); ?>
                </span>
                <span class="badge" style="background:#17a2b820; color:#17a2b8; margin-left:0.5rem">
                    Category: <?php echo ucfirst($issue['category']); ?>
                </span>
            </div>
            <div class="student-info">
                <strong><i class="fas fa-info-circle"></i> Description:</strong>
                <p style="margin-top:0.5rem; line-height:1.6"><?php echo nl2br(htmlspecialchars($issue['description'])); ?></p>
            </div>
            
            <!-- Status Update Form -->
            <form method="POST" class="action-buttons">
                <select name="status" style="width:auto; min-width:150px">
                    <option value="open" <?php echo $issue['status'] == 'open' ? 'selected' : ''; ?>>Open</option>
                    <option value="in_progress" <?php echo $issue['status'] == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                    <option value="resolved" <?php echo $issue['status'] == 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                    <option value="closed" <?php echo $issue['status'] == 'closed' ? 'selected' : ''; ?>>Closed</option>
                </select>
                <button type="submit" name="update_status" class="btn btn-success">Update Status</button>
            </form>
        </div>
        
        <!-- Responses Card -->
        <div class="card">
            <h3><i class="fas fa-comments"></i> Conversation (<?php echo count($responses); ?> responses)</h3>
            
            <?php if (count($responses) > 0): ?>
                <?php foreach ($responses as $response): ?>
                <div class="response-item">
                    <div class="response-avatar">
                        <?php echo strtoupper(substr($response['responder_name'], 0, 1)); ?>
                    </div>
                    <div class="response-content">
                        <div class="response-name">
                            <?php echo htmlspecialchars($response['responder_name']); ?>
                            <span style="font-size:0.7rem; color:#999; margin-left:0.5rem">
                                (<?php echo ucfirst($response['responder_type']); ?>)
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
                <p style="color:#999; text-align:center; padding:1rem">No responses yet.</p>
            <?php endif; ?>
        </div>
        
        <!-- Add Response Card -->
        <?php if ($issue['status'] != 'closed'): ?>
        <div class="card">
            <h3><i class="fas fa-reply"></i> Respond to Student</h3>
            <form method="POST">
                <div class="form-group">
                    <textarea name="message" rows="4" placeholder="Type your response here..." required></textarea>
                </div>
                <button type="submit" name="add_response" class="btn btn-primary">Send Response</button>
            </form>
        </div>
        <?php else: ?>
        <div class="card" style="background:#f8f9fa; text-align:center">
            <p><i class="fas fa-lock"></i> This issue is closed. No further responses allowed.</p>
        </div>
        <?php endif; ?>
        
        <a href="landlord_issues.php" class="back-link">← Back to Issues List</a>
    </div>
</body>
</html>