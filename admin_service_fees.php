<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Get students with service fee status
$students = $conn->query("
    SELECT * FROM users WHERE role = 'student' ORDER BY created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$stats['total'] = count($students);
$stats['paid'] = count(array_filter($students, function($s) { return $s['service_fee_paid'] == 1; }));
$stats['unpaid'] = $stats['total'] - $stats['paid'];
$stats['revenue'] = $stats['paid'] * 50;

// Get payment history
$payments = $conn->query("
    SELECT * FROM service_fee_payments WHERE status = 'completed' ORDER BY payment_date DESC LIMIT 20
")->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Service Fee Tracking - Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Poppins', sans-serif; background: #f8f9fa; }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1rem 2rem; }
        .container { max-width: 1200px; margin: 2rem auto; padding: 0 2rem; }
        .card { background: white; border-radius: 10px; padding: 1.5rem; margin-bottom: 2rem; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stats { display: flex; gap: 1rem; margin-bottom: 1.5rem; }
        .stat { background: #f8f9fa; padding: 1rem; border-radius: 8px; text-align: center; flex: 1; }
        .stat .number { font-size: 1.8rem; font-weight: 600; color: #667eea; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 0.75rem; text-align: left; border-bottom: 1px solid #dee2e6; }
        th { background: #f8f9fa; }
        .badge-paid { background: #28a745; color: white; padding: 0.25rem 0.5rem; border-radius: 20px; font-size: 0.7rem; }
        .badge-unpaid { background: #dc3545; color: white; padding: 0.25rem 0.5rem; border-radius: 20px; font-size: 0.7rem; }
        .btn { padding: 0.5rem 1rem; border-radius: 5px; text-decoration: none; display: inline-block; background: #667eea; color: white; }
        @media (max-width: 768px) { .stats { flex-direction: column; } }
    </style>
</head>
<body>
    <header class="header">
        <h1><i class="fas fa-money-bill-wave"></i> Service Fee Tracking</h1>
        <a href="admin_dashboard.php" style="color: white;">← Dashboard</a>
    </header>
    
    <div class="container">
        <div class="stats">
            <div class="stat"><span class="number"><?php echo $stats['total']; ?></span><br>Total Students</div>
            <div class="stat"><span class="number" style="color:#28a745;"><?php echo $stats['paid']; ?></span><br>Paid (₵50)</div>
            <div class="stat"><span class="number" style="color:#dc3545;"><?php echo $stats['unpaid']; ?></span><br>Unpaid</div>
            <div class="stat"><span class="number">₵<?php echo number_format($stats['revenue'], 2); ?></span><br>Total Revenue</div>
        </div>
        
        <div class="card">
            <h2><i class="fas fa-users"></i> Students Service Fee Status</h2>
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Status</th><th>Paid Date</th></tr></thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                        <td><?php echo $student['email']; ?></td>
                        <td><?php echo $student['phone']; ?></td>
                        <td>
                            <?php if ($student['service_fee_paid']): ?>
                                <span class="badge-paid"><i class="fas fa-check"></i> Paid</span>
                            <?php else: ?>
                                <span class="badge-unpaid"><i class="fas fa-times"></i> Unpaid</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $student['service_fee_paid_date'] ?? '-'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div class="card">
            <h2><i class="fas fa-history"></i> Recent Payments</h2>
            <table>
                <thead><tr><th>Student ID</th><th>Amount</th><th>Transaction ID</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><?php echo $payment['user_id']; ?></td>
                        <td>₵<?php echo number_format($payment['amount'], 2); ?></td>
                        <td><?php echo $payment['transaction_id']; ?></td>
                        <td><?php echo $payment['payment_date']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>