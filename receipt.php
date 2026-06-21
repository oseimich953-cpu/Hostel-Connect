<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
include 'config.php';

$occupant_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'student';

// Get receipt/booking details
if ($role == 'admin') {
    $receipt = $conn->query("
        SELECT o.*, u.full_name, u.email, u.phone, u.profile_image,
               h.name as hostel_name, h.location, h.city, h.contact_person, h.contact_phone,
               r.room_number, r.room_type,
               ru.receipt_image, ru.amount, ru.transaction_reference, ru.bank_name, 
               ru.payment_date, ru.notes, ru.status as receipt_status, 
               ru.rejection_reason, ru.reviewed_at,
               la.full_name as landlord_name
        FROM occupants o
        JOIN users u ON o.user_id = u.id
        JOIN hostels h ON o.hostel_id = h.id
        JOIN rooms r ON o.room_id = r.id
        LEFT JOIN receipt_uploads ru ON ru.occupant_id = o.id
        LEFT JOIN landlord_accounts la ON h.id = la.hostel_id
        WHERE o.id = $occupant_id
        ORDER BY ru.id DESC LIMIT 1
    ")->fetch_assoc();
} else {
    $receipt = $conn->query("
        SELECT o.*, u.full_name, u.email, u.phone, u.profile_image,
               h.name as hostel_name, h.location, h.city, h.contact_person, h.contact_phone,
               r.room_number, r.room_type,
               ru.receipt_image, ru.amount, ru.transaction_reference, ru.bank_name, 
               ru.payment_date, ru.notes, ru.status as receipt_status, 
               ru.rejection_reason, ru.reviewed_at,
               la.full_name as landlord_name
        FROM occupants o
        JOIN users u ON o.user_id = u.id
        JOIN hostels h ON o.hostel_id = h.id
        JOIN rooms r ON o.room_id = r.id
        LEFT JOIN receipt_uploads ru ON ru.occupant_id = o.id
        LEFT JOIN landlord_accounts la ON h.id = la.hostel_id
        WHERE o.id = $occupant_id AND o.user_id = $user_id
        ORDER BY ru.id DESC LIMIT 1
    ")->fetch_assoc();
}

if (!$receipt) {
    header("Location: my_rentals.php");
    exit();
}

// Format dates
$check_in = date('F j, Y', strtotime($receipt['check_in_date']));
$payment_date = $receipt['payment_date'] ? date('F j, Y', strtotime($receipt['payment_date'])) : 'N/A';
$reviewed_at = $receipt['reviewed_at'] ? date('F j, Y g:i A', strtotime($receipt['reviewed_at'])) : 'N/A';

// Get payment breakdown
$room_fee = $receipt['room_fee_amount'];
$amount_paid = $receipt['amount'] ?? 0;
$balance = $room_fee - $amount_paid;

// Determine receipt status
$receipt_status = $receipt['receipt_status'] ?? 'pending';
$status_badge_class = '';
$status_text = '';

if ($receipt_status == 'approved') {
    $status_badge_class = 'approved';
    $status_text = 'Payment Approved ✓';
} elseif ($receipt_status == 'rejected') {
    $status_badge_class = 'rejected';
    $status_text = 'Payment Rejected ✗';
} else {
    $status_badge_class = 'pending';
    $status_text = 'Pending Verification ⏳';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Receipt - <?php echo htmlspecialchars($receipt['hostel_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f0f2f5;
            padding: 1rem;
        }
        
        /* Main receipt container - visible on screen */
        .receipt-container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* PDF Export Container - optimized for single page */
        #pdf-export-content {
            background: white;
            padding: 30px;
            width: 100%;
            max-width: 100%;
            font-family: 'Poppins', sans-serif;
        }
        
        /* Force all content to stay within page bounds */
        #pdf-export-content * {
            max-width: 100%;
            box-sizing: border-box;
        }
        
        .pdf-header {
            text-align: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #667eea;
        }
        
        .pdf-header h1 {
            color: #667eea;
            font-size: 24px;
            margin-bottom: 5px;
        }
        
        .pdf-header p {
            color: #666;
            font-size: 12px;
        }
        
        .pdf-status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 600;
            margin-top: 10px;
        }
        
        .pdf-status-badge.approved {
            background: #28a745;
            color: white;
        }
        
        .pdf-status-badge.rejected {
            background: #dc3545;
            color: white;
        }
        
        .pdf-status-badge.pending {
            background: #ffc107;
            color: #333;
        }
        
        .pdf-info-section {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .pdf-info-box {
            flex: 1;
            min-width: 250px;
            background: #f8f9fa;
            padding: 15px;
            border-radius: 12px;
        }
        
        .pdf-info-box h3 {
            color: #667eea;
            font-size: 14px;
            margin-bottom: 12px;
            border-bottom: 1px solid #e0e0e0;
            padding-bottom: 8px;
        }
        
        .pdf-info-row {
            display: flex;
            justify-content: space-between;
            padding: 6px 0;
            font-size: 11px;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .pdf-info-label {
            font-weight: 600;
            color: #666;
        }
        
        .pdf-info-value {
            color: #333;
        }
        
        .pdf-image-section {
            margin-bottom: 20px;
            text-align: center;
            background: #f8f9fa;
            padding: 15px;
            border-radius: 12px;
        }
        
        .pdf-image-section h3 {
            color: #667eea;
            font-size: 14px;
            margin-bottom: 10px;
        }
        
        .pdf-receipt-image {
            max-width: 100%;
            max-height: 250px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }
        
        .pdf-payment-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .pdf-payment-section h3 {
            color: #667eea;
            font-size: 14px;
            margin-bottom: 12px;
        }
        
        .pdf-payment-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        
        .pdf-payment-item {
            display: flex;
            justify-content: space-between;
            padding: 8px;
            background: white;
            border-radius: 8px;
            font-size: 11px;
        }
        
        .pdf-payment-label {
            font-weight: 600;
            color: #666;
        }
        
        .pdf-payment-value {
            color: #333;
        }
        
        .pdf-payment-value.amount {
            color: #28a745;
            font-weight: 600;
        }
        
        .pdf-payment-value.balance {
            color: #dc3545;
            font-weight: 600;
        }
        
        .pdf-rejection-box {
            background: #fef3f2;
            border-left: 3px solid #dc3545;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 11px;
        }
        
        .pdf-approval-box {
            background: #d4edda;
            border-left: 3px solid #28a745;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 11px;
        }
        
        .pdf-footer {
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #e0e0e0;
            font-size: 10px;
            color: #999;
        }
        
        /* Screen-only styles */
        .receipt-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1.5rem;
            text-align: center;
            position: relative;
        }
        
        .receipt-header h1 {
            font-size: 1.5rem;
            margin-bottom: 0.25rem;
        }
        
        .receipt-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            padding: 0.4rem 1rem;
            border-radius: 30px;
            font-weight: 600;
            font-size: 0.7rem;
        }
        
        .receipt-badge.approved { background: #28a745; color: white; }
        .receipt-badge.rejected { background: #dc3545; color: white; }
        .receipt-badge.pending { background: #ffc107; color: #333; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.2rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            font-size: 0.85rem;
        }
        
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; transform: translateY(-2px); }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5a67d8; transform: translateY(-2px); }
        .btn-secondary { background: #6c757d; color: white; }
        
        .button-group {
            display: flex;
            gap: 1rem;
            justify-content: center;
            padding: 1rem;
            background: #f8f9fa;
            flex-wrap: wrap;
        }
        
        .loading-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            flex-direction: column;
        }
        
        .loading-overlay.active { display: flex; }
        
        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .loading-text { color: white; margin-top: 1rem; }
        
        @media print {
            .no-print, .button-group, .receipt-header, .btn { display: none; }
        }
        
        @media (max-width: 768px) {
            .pdf-payment-grid { grid-template-columns: 1fr; }
            .pdf-info-section { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div id="loadingOverlay" class="loading-overlay">
        <div class="loading-spinner"></div>
        <div class="loading-text">Generating PDF, please wait...</div>
    </div>

    <!-- Screen View -->
    <div class="receipt-container">
        <div class="receipt-header">
            <h1><i class="fas fa-receipt"></i> Payment Receipt</h1>
            <p><?php echo htmlspecialchars($receipt['hostel_name']); ?></p>
            <div class="receipt-badge <?php echo $status_badge_class; ?>"><?php echo $status_text; ?></div>
        </div>
        <div class="button-group no-print">
            <button class="btn btn-success" onclick="downloadAsPDF()"><i class="fas fa-file-pdf"></i> Download PDF</button>
            <button class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Print</button>
            <a href="my_rentals.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
        </div>
    </div>

    <!-- PDF Export Content - Hidden from screen, optimized for PDF -->
    <div id="pdf-export-content" style="display: none;">
        <!-- Header -->
        <div class="pdf-header">
            <h1>HOSTEL CONNECT</h1>
            <p>Official Payment Receipt</p>
            <div class="pdf-status-badge <?php echo $status_badge_class; ?>"><?php echo $status_text; ?></div>
        </div>
        
        <!-- Student & Hostel Info -->
        <div class="pdf-info-section">
            <div class="pdf-info-box">
                <h3><i class="fas fa-user-graduate"></i> Student Information</h3>
                <div class="pdf-info-row"><span class="pdf-info-label">Full Name:</span><span class="pdf-info-value"><?php echo htmlspecialchars($receipt['full_name']); ?></span></div>
                <div class="pdf-info-row"><span class="pdf-info-label">Email:</span><span class="pdf-info-value"><?php echo htmlspecialchars($receipt['email']); ?></span></div>
                <div class="pdf-info-row"><span class="pdf-info-label">Phone:</span><span class="pdf-info-value"><?php echo htmlspecialchars($receipt['phone']); ?></span></div>
            </div>
            <div class="pdf-info-box">
                <h3><i class="fas fa-building"></i> Hostel Information</h3>
                <div class="pdf-info-row"><span class="pdf-info-label">Hostel Name:</span><span class="pdf-info-value"><?php echo htmlspecialchars($receipt['hostel_name']); ?></span></div>
                <div class="pdf-info-row"><span class="pdf-info-label">Location:</span><span class="pdf-info-value"><?php echo htmlspecialchars($receipt['location']); ?>, <?php echo htmlspecialchars($receipt['city']); ?></span></div>
                <div class="pdf-info-row"><span class="pdf-info-label">Room:</span><span class="pdf-info-value">Room <?php echo $receipt['room_number']; ?> (<?php echo ucfirst($receipt['room_type']); ?>)</span></div>
                <div class="pdf-info-row"><span class="pdf-info-label">Check-in Date:</span><span class="pdf-info-value"><?php echo $check_in; ?></span></div>
            </div>
        </div>
        
        <!-- Receipt Image -->
        <?php if (!empty($receipt['receipt_image']) && file_exists($receipt['receipt_image'])): ?>
        <div class="pdf-image-section">
            <h3><i class="fas fa-image"></i> Payment Receipt Image</h3>
            <img src="<?php echo $receipt['receipt_image']; ?>" class="pdf-receipt-image" alt="Receipt">
        </div>
        <?php endif; ?>
        
        <!-- Payment Details -->
        <div class="pdf-payment-section">
            <h3><i class="fas fa-money-bill-wave"></i> Payment Details</h3>
            <div class="pdf-payment-grid">
                <div class="pdf-payment-item"><span class="pdf-payment-label">Transaction Reference:</span><span class="pdf-payment-value"><?php echo htmlspecialchars($receipt['transaction_reference'] ?? 'N/A'); ?></span></div>
                <div class="pdf-payment-item"><span class="pdf-payment-label">Bank/Network:</span><span class="pdf-payment-value"><?php echo htmlspecialchars($receipt['bank_name'] ?? 'N/A'); ?></span></div>
                <div class="pdf-payment-item"><span class="pdf-payment-label">Payment Date:</span><span class="pdf-payment-value"><?php echo $payment_date; ?></span></div>
                <div class="pdf-payment-item"><span class="pdf-payment-label">Total Room Fee:</span><span class="pdf-payment-value">₵<?php echo number_format($room_fee, 2); ?></span></div>
                <div class="pdf-payment-item"><span class="pdf-payment-label">Amount Paid:</span><span class="pdf-payment-value amount">₵<?php echo number_format($amount_paid, 2); ?></span></div>
                <div class="pdf-payment-item"><span class="pdf-payment-label">Remaining Balance:</span><span class="pdf-payment-value balance">₵<?php echo number_format($balance, 2); ?></span></div>
            </div>
            
            <?php if ($receipt['notes']): ?>
            <div style="margin-top: 12px; padding: 10px; background: white; border-radius: 8px; font-size: 11px;">
                <strong><i class="fas fa-comment"></i> Student's Note:</strong><br>
                <?php echo nl2br(htmlspecialchars($receipt['notes'])); ?>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Rejection Reason -->
        <?php if ($receipt_status == 'rejected' && !empty($receipt['rejection_reason'])): ?>
        <div class="pdf-rejection-box">
            <strong><i class="fas fa-exclamation-triangle"></i> Rejection Reason:</strong><br>
            <?php echo htmlspecialchars($receipt['rejection_reason']); ?><br>
            <small>Reviewed on: <?php echo $reviewed_at; ?></small>
        </div>
        <?php endif; ?>
        
        <!-- Approval Info -->
        <?php if ($receipt_status == 'approved' && !empty($receipt['reviewed_at'])): ?>
        <div class="pdf-approval-box">
            <strong><i class="fas fa-check-circle"></i> Payment Approved</strong><br>
            Approved on: <?php echo $reviewed_at; ?>
            <?php if ($receipt['landlord_name']): ?> by <?php echo htmlspecialchars($receipt['landlord_name']); ?><?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="pdf-footer">
            <p>Receipt ID: <?php echo $receipt['booking_reference'] ?? 'N/A'; ?></p>
            <p>Generated on: <?php echo date('F j, Y g:i A'); ?></p>
            <p>This is an official receipt from Hostel Connect. Please keep for your records.</p>
        </div>
    </div>

    <script>
        function showLoading() {
            document.getElementById('loadingOverlay').classList.add('active');
        }
        
        function hideLoading() {
            document.getElementById('loadingOverlay').classList.remove('active');
        }
        
        async function downloadAsPDF() {
            showLoading();
            
            // Show the PDF content temporarily
            const pdfContent = document.getElementById('pdf-export-content');
            pdfContent.style.display = 'block';
            
            // Wait for any images to load
            const images = pdfContent.querySelectorAll('img');
            await Promise.all(Array.from(images).map(img => {
                if (img.complete) return Promise.resolve();
                return new Promise(resolve => {
                    img.onload = resolve;
                    img.onerror = resolve;
                    setTimeout(resolve, 2000);
                });
            }));
            
            // Additional delay for rendering
            await new Promise(resolve => setTimeout(resolve, 500));
            
            const opt = {
                margin: [0.5, 0.5, 0.5, 0.5],
                filename: 'receipt_<?php echo $receipt['booking_reference'] ?? $occupant_id; ?>.pdf',
                image: { type: 'jpeg', quality: 0.95 },
                html2canvas: { 
                    scale: 2,
                    logging: false,
                    useCORS: true,
                    letterRendering: true,
                    backgroundColor: '#ffffff'
                },
                jsPDF: { 
                    unit: 'in', 
                    format: 'a4', 
                    orientation: 'portrait' 
                },
                pagebreak: { mode: 'avoid-all' }
            };
            
            try {
                await html2pdf().set(opt).from(pdfContent).save();
            } catch (error) {
                console.error('PDF error:', error);
                alert('Error generating PDF. Please use the Print option instead.');
            } finally {
                pdfContent.style.display = 'none';
                hideLoading();
            }
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 's') {
                e.preventDefault();
                downloadAsPDF();
            } else if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                window.print();
            }
        });
    </script>
</body>
</html>