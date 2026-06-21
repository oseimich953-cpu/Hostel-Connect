<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}
include 'config.php';

$user_id = $_SESSION['user_id'];
$occupant_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$success = '';

// Get occupant details and calculate total paid from approved payments only
$stmt = $conn->prepare("
    SELECT 
        o.*, 
        h.name as hostel_name, 
        h.bank_name, 
        h.bank_account, 
        h.account_name, 
        h.contact_person,
        h.contact_phone,
        r.room_number, 
        u.full_name as student_name,
        COALESCE((
            SELECT SUM(amount) 
            FROM room_payments 
            WHERE occupant_id = o.id AND status = 'approved'
        ), 0) as total_paid
    FROM occupants o
    JOIN hostels h ON o.hostel_id = h.id
    JOIN rooms r ON o.room_id = r.id
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ? AND o.user_id = ? AND o.status = 'active'
    GROUP BY o.id
");
$stmt->bind_param("ii", $occupant_id, $user_id);
$stmt->execute();
$occupant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$occupant) {
    $_SESSION['error'] = "Invalid booking or not active.";
    header("Location: my_rentals.php");
    exit();
}

$total_amount = floatval($occupant['room_fee_amount']);
$total_paid = floatval($occupant['total_paid']);
$remaining_balance = $total_amount - $total_paid;

// If already fully paid, redirect with message
if ($remaining_balance <= 0) {
    $_SESSION['info'] = "This booking has already been fully paid.";
    header("Location: my_rentals.php");
    exit();
}

// Process POST
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['make_payment'])) {
    $amount = (float)$_POST['amount'];
    $payment_method = $_POST['payment_method'];
    $transaction_reference = trim($_POST['transaction_reference']);
    $bank_name = trim($_POST['bank_name'] ?? '');
    $payment_date = $_POST['payment_date'];
    $notes = trim($_POST['notes'] ?? '');
    
    $errors = [];
    
    if ($amount <= 0) $errors[] = "Invalid amount.";
    if ($amount > $remaining_balance) $errors[] = "Amount exceeds remaining balance.";
    if (empty($transaction_reference)) $errors[] = "Transaction reference required.";
    if (empty($payment_method)) $errors[] = "Payment method required.";
    if (empty($payment_date)) $errors[] = "Payment date required.";
    
    $receipt_image = null;
    if (isset($_FILES['receipt_image']) && $_FILES['receipt_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/receipts/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
        
        $ext = strtolower(pathinfo($_FILES['receipt_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
        
        if (in_array($ext, $allowed)) {
            if ($_FILES['receipt_image']['size'] <= 5 * 1024 * 1024) {
                $filename = 'receipt_' . $user_id . '_' . $occupant_id . '_' . time() . '.' . $ext;
                $filepath = $upload_dir . $filename;
                if (move_uploaded_file($_FILES['receipt_image']['tmp_name'], $filepath)) {
                    $receipt_image = $filepath;
                } else {
                    $errors[] = "Failed to save file. Check directory permissions.";
                }
            } else {
                $errors[] = "File too large (max 5MB).";
            }
        } else {
            $errors[] = "Invalid file type. Allowed: " . implode(', ', $allowed);
        }
    } else {
        $errors[] = "No receipt file uploaded.";
    }
    
    if (empty($errors) && $receipt_image) {
        $insert = $conn->prepare("
            INSERT INTO receipt_uploads (occupant_id, user_id, receipt_image, amount, payment_method, 
                                         transaction_reference, bank_name, payment_date, notes, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $insert->bind_param("iisdsdsss", $occupant_id, $user_id, $receipt_image, $amount, 
                            $payment_method, $transaction_reference, $bank_name, $payment_date, $notes);
        
        if ($insert->execute()) {
            $update = $conn->prepare("UPDATE occupants SET receipt_uploaded = 1, receipt_status = 'pending' WHERE id = ?");
            $update->bind_param("i", $occupant_id);
            $update->execute();
            $update->close();
            $insert->close();
            
            $_SESSION['success'] = "✓ Receipt uploaded successfully! The landlord will verify it within 24-48 hours.";
            header("Location: my_rentals.php");
            exit();
        } else {
            $error = "Database error: " . $insert->error;
        }
        $insert->close();
    } else {
        $error = implode("<br>", $errors);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Make Payment - <?php echo htmlspecialchars($occupant['hostel_name']); ?> | Hostel Connect</title>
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
            padding: 1rem;
        }

        /* Back Link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: white;
            text-decoration: none;
            margin-bottom: 1rem;
            background: rgba(0,0,0,0.3);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            transition: all 0.3s;
        }

        .back-link:hover {
            background: rgba(0,0,0,0.5);
            transform: translateX(-5px);
            color: white;
        }

        /* Payment Card */
        .payment-card {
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

        /* Card Header */
        .payment-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 1.5rem;
            color: white;
        }

        .payment-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .payment-header p {
            opacity: 0.9;
            font-size: 0.85rem;
        }

        /* Card Body */
        .payment-body {
            padding: 1.5rem;
        }

        /* Balance Info */
        .balance-info {
            background: linear-gradient(135deg, rgba(245,158,11,0.1), rgba(249,115,22,0.05));
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--warning);
            text-align: center;
        }

        .balance-info .amount {
            font-size: 2rem;
            font-weight: 800;
            color: var(--warning);
        }

        .payment-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.5rem;
            margin-top: 0.75rem;
            font-size: 0.75rem;
        }

        .payment-summary span {
            display: block;
            color: var(--text-secondary);
        }

        /* Bank Details */
        .bank-details {
            background: linear-gradient(135deg, rgba(16,185,129,0.1), rgba(5,150,105,0.05));
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--success);
        }

        .bank-details h3 {
            color: var(--success);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1rem;
            font-weight: 700;
        }

        .bank-details p {
            margin-bottom: 0.5rem;
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        .bank-details i {
            width: 24px;
            color: var(--success);
        }

        /* Divider */
        .divider {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 1rem 0;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid var(--border-color);
        }

        .divider span {
            padding: 0 1rem;
            color: var(--text-secondary);
            font-size: 0.8rem;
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
            padding: 0.75rem;
            border: 2px solid var(--border-color);
            border-radius: 0.75rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249,115,22,0.25);
            outline: none;
        }

        textarea.form-control {
            resize: vertical;
        }

        /* File Upload */
        .custom-file-input {
            position: relative;
            display: inline-block;
            width: 100%;
        }

        .custom-file-input input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .custom-file-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            width: 100%;
            padding: 0.75rem;
            background: var(--bg-primary);
            border: 2px dashed var(--primary-orange);
            border-radius: 0.75rem;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
            color: var(--text-secondary);
        }

        .custom-file-label:hover {
            background: rgba(249,115,22,0.1);
            border-color: var(--primary-orange-light);
        }

        .file-name-display {
            margin-top: 0.5rem;
            font-size: 0.75rem;
            color: var(--success);
            text-align: center;
        }

        .preview-container {
            margin-top: 1rem;
            padding: 1rem;
            background: var(--bg-primary);
            border-radius: 0.75rem;
            text-align: center;
            display: none;
        }

        .preview-container img {
            max-width: 200px;
            max-height: 200px;
            border-radius: 0.75rem;
            border: 2px solid var(--primary-orange);
            object-fit: cover;
        }

        /* Submit Button */
        .btn-submit {
            width: 100%;
            padding: 0.85rem;
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(16,185,129,0.3);
        }

        .btn-submit:disabled {
            background: linear-gradient(135deg, #94a3b8, #64748b);
            cursor: not-allowed;
            transform: none;
        }

        /* Info Box */
        .info-box {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem;
            background: rgba(59,130,246,0.1);
            border-radius: 0.75rem;
            margin-top: 1rem;
            font-size: 0.8rem;
            color: var(--info);
            border-left: 4px solid var(--info);
        }

        .info-box.warning {
            background: rgba(245,158,11,0.1);
            color: var(--warning);
            border-left-color: var(--warning);
        }

        /* Alerts */
        .alert-custom {
            border-radius: 1rem;
            border: none;
            margin-bottom: 1rem;
        }

        .alert-danger-custom {
            background: rgba(239,68,68,0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .alert-success-custom {
            background: rgba(16,185,129,0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        /* Spinner */
        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid white;
            border-top-color: transparent;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .payment-body { padding: 1rem; }
            .payment-summary { grid-template-columns: 1fr; text-align: center; }
            .payment-summary div { margin-bottom: 0.5rem; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <!-- Back Link -->
            <a href="my_rentals.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Back to My Bookings
            </a>

            <!-- Payment Card -->
            <div class="payment-card">
                <div class="payment-header">
                    <h2>
                        <i class="fas fa-credit-card"></i> Make Payment
                    </h2>
                    <p><?php echo htmlspecialchars($occupant['hostel_name']); ?> - Room <?php echo htmlspecialchars($occupant['room_number']); ?></p>
                </div>

                <div class="payment-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger-custom alert-custom">
                            <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success-custom alert-custom">
                            <i class="fas fa-check-circle me-2"></i> <?php echo $success; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Balance Info -->
                    <div class="balance-info">
                        <h5 class="mb-2"><i class="fas fa-info-circle me-2"></i> Outstanding Balance</h5>
                        <div class="amount">₵<?php echo number_format($remaining_balance, 2); ?></div>
                        <div class="payment-summary">
                            <div><strong>Total Fee:</strong><br>₵<?php echo number_format($total_amount, 2); ?></div>
                            <div><strong>Already Paid:</strong><br>₵<?php echo number_format($total_paid, 2); ?></div>
                            <div><strong>Remaining:</strong><br>₵<?php echo number_format($remaining_balance, 2); ?></div>
                        </div>
                        <p class="mt-2 small text-muted">Please complete your payment and upload receipt below</p>
                    </div>

                    <!-- Bank Details -->
                    <div class="bank-details">
                        <h3><i class="fas fa-university me-2"></i> Make Payment To:</h3>
                        <p><i class="fas fa-building me-2"></i> <strong>Bank:</strong> <?php echo htmlspecialchars($occupant['bank_name'] ?? 'GCB Bank'); ?></p>
                        <p><i class="fas fa-hashtag me-2"></i> <strong>Account Number:</strong> <?php echo htmlspecialchars($occupant['bank_account'] ?? 'Not specified'); ?></p>
                        <p><i class="fas fa-user me-2"></i> <strong>Account Name:</strong> <?php echo htmlspecialchars($occupant['account_name'] ?? $occupant['contact_person']); ?></p>
                        <?php if (!empty($occupant['contact_phone'])): ?>
                        <p><i class="fas fa-phone me-2"></i> <strong>Contact:</strong> <?php echo htmlspecialchars($occupant['contact_phone']); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="divider">
                        <span>Upload Payment Receipt</span>
                    </div>

                    <!-- Payment Form -->
                    <form method="POST" enctype="multipart/form-data" id="paymentForm">
                        <input type="hidden" name="make_payment" value="1">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Amount to Pay <span class="required">*</span></label>
                                    <input type="number" step="0.01" class="form-control" name="amount" id="amount" 
                                           value="<?php echo $remaining_balance; ?>" 
                                           max="<?php echo $remaining_balance; ?>" min="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Payment Method <span class="required">*</span></label>
                                    <select class="form-select" name="payment_method" id="payment_method" required>
                                        <option value="">Select Payment Method</option>
                                        <option value="bank_transfer">🏦 Bank Transfer</option>
                                        <option value="mobile_money">📱 Mobile Money (MTN/Vodafone)</option>
                                        <option value="cash_deposit">💰 Cash Deposit</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Bank Name</label>
                                    <input type="text" class="form-control" name="bank_name" 
                                           placeholder="e.g., GCB Bank, Access Bank" 
                                           value="<?php echo htmlspecialchars($occupant['bank_name'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Transaction Reference <span class="required">*</span></label>
                                    <input type="text" class="form-control" name="transaction_reference" id="transaction_reference" 
                                           placeholder="e.g., TRX-1234567890" required>
                                    <small class="text-muted">Enter the reference number from your payment</small>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Payment Date <span class="required">*</span></label>
                                    <input type="date" class="form-control" name="payment_date" id="payment_date" 
                                           value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Upload Receipt <span class="required">*</span></label>
                                    <div class="custom-file-input">
                                        <input type="file" name="receipt_image" id="receipt_image" accept="image/*,application/pdf" required>
                                        <div class="custom-file-label" id="fileLabel">
                                            <i class="fas fa-cloud-upload-alt me-2"></i> Click to upload receipt
                                        </div>
                                        <div class="file-name-display" id="fileNameDisplay"></div>
                                    </div>
                                    <div id="previewContainer" class="preview-container"></div>
                                    <small class="text-muted">Allowed: JPG, PNG, GIF, PDF (Max 5MB)</small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Additional Notes</label>
                            <textarea class="form-control" name="notes" rows="2" 
                                      placeholder="Any additional information about the payment..."></textarea>
                        </div>

                        <button type="submit" class="btn-submit" id="submitBtn">
                            <i class="fas fa-upload me-2"></i> Submit Payment & Upload Receipt
                        </button>
                    </form>

                    <div class="info-box warning mt-3">
                        <i class="fas fa-shield-alt"></i>
                        <div><strong>Note:</strong> Your payment receipt will be verified by the landlord within 24-48 hours. Once verified, your payment status will be updated.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // File Upload Preview
    const fileInput = document.getElementById('receipt_image');
    const fileLabel = document.getElementById('fileLabel');
    const fileNameDisplay = document.getElementById('fileNameDisplay');
    const previewContainer = document.getElementById('previewContainer');
    
    if (fileLabel) {
        fileLabel.addEventListener('click', (e) => { 
            e.preventDefault(); 
            fileInput.click(); 
        });
    }
    
    function removeFile() { 
        fileInput.value = ''; 
        previewContainer.innerHTML = ''; 
        previewContainer.style.display = 'none'; 
        fileNameDisplay.innerHTML = ''; 
        if (fileLabel) fileLabel.innerHTML = '<i class="fas fa-cloud-upload-alt me-2"></i> Click to upload receipt';
    }
    
    if (fileInput) {
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                fileNameDisplay.innerHTML = `<i class="fas fa-check-circle me-1" style="color: #10b981;"></i> Selected: ${file.name}`;
                if (fileLabel) fileLabel.innerHTML = '<i class="fas fa-sync-alt me-2"></i> Change file';
                previewContainer.innerHTML = ''; 
                previewContainer.style.display = 'block';
                
                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(ev) {
                        const img = document.createElement('img'); 
                        img.src = ev.target.result; 
                        img.alt = 'Receipt Preview';
                        img.style.maxWidth = '200px';
                        img.style.maxHeight = '200px';
                        img.style.borderRadius = '0.75rem';
                        img.style.border = '2px solid #f97316';
                        img.style.objectFit = 'cover';
                        previewContainer.appendChild(img);
                        const removeBtn = document.createElement('button'); 
                        removeBtn.className = 'btn btn-danger btn-sm mt-2';
                        removeBtn.innerHTML = '<i class="fas fa-trash me-1"></i> Remove'; 
                        removeBtn.onclick = (e) => {
                            e.preventDefault();
                            removeFile();
                        };
                        previewContainer.appendChild(removeBtn);
                    };
                    reader.readAsDataURL(file);
                } else if (file.type === 'application/pdf') {
                    previewContainer.innerHTML = `<div class="p-3 bg-light rounded text-center">
                        <i class="fas fa-file-pdf" style="font-size: 3rem; color: #ef4444;"></i>
                        <p class="mt-2">${file.name}</p>
                        <button class="btn btn-danger btn-sm" onclick="removeFile()">
                            <i class="fas fa-trash me-1"></i> Remove
                        </button>
                    </div>`;
                } else {
                    previewContainer.innerHTML = `<div class="p-3 bg-light rounded text-center">
                        <i class="fas fa-file" style="font-size: 3rem; color: #3b82f6;"></i>
                        <p class="mt-2">${file.name}</p>
                        <button class="btn btn-danger btn-sm" onclick="removeFile()">
                            <i class="fas fa-trash me-1"></i> Remove
                        </button>
                    </div>`;
                }
            } else { 
                removeFile(); 
            }
        });
    }
    
    // Amount Validation
    const amountInput = document.getElementById('amount');
    const maxAmount = <?php echo $remaining_balance; ?>;
    
    if (amountInput) {
        amountInput.addEventListener('change', function() {
            let val = parseFloat(this.value);
            if (isNaN(val)) val = 0;
            if (val > maxAmount) { 
                alert(`Amount cannot exceed balance of ₵${maxAmount.toFixed(2)}`); 
                this.value = maxAmount; 
            }
            if (val <= 0) { 
                alert('Amount must be greater than 0'); 
                this.value = maxAmount; 
            }
        });
        
        amountInput.addEventListener('input', function() {
            let val = parseFloat(this.value);
            if (val > maxAmount) {
                this.value = maxAmount;
            }
        });
    }
    
    // Form Submission
    const paymentForm = document.getElementById('paymentForm');
    if (paymentForm) {
        paymentForm.addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitBtn');
            const receiptFile = document.getElementById('receipt_image').files[0];
            const amount = document.getElementById('amount').value;
            const paymentMethod = document.getElementById('payment_method').value;
            const transactionRef = document.getElementById('transaction_reference').value;
            const paymentDate = document.getElementById('payment_date').value;
            let errors = [];
            
            if (!amount || parseFloat(amount) <= 0) errors.push("Please enter a valid amount");
            if (parseFloat(amount) > maxAmount) errors.push(`Amount cannot exceed ₵${maxAmount.toFixed(2)}`);
            if (!paymentMethod) errors.push("Please select a payment method");
            if (!transactionRef.trim()) errors.push("Please enter transaction reference");
            if (!paymentDate) errors.push("Please select payment date");
            if (!receiptFile) errors.push("Please select a receipt image to upload");
            
            if (errors.length > 0) {
                e.preventDefault();
                alert("❌ " + errors.join("\n❌ "));
                return false;
            }
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner me-2"></span> Submitting...';
            return true;
        });
    }
    
    // Set max attribute on amount input
    if (amountInput) {
        amountInput.max = maxAmount;
    }
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>