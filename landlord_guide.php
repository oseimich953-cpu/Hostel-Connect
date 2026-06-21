<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'landlord') {
    header("Location: login.php");
    exit();
}
include 'config.php';

// Get help guides for landlords
$guides = $conn->query("SELECT * FROM help_guides WHERE user_type IN ('landlord', 'both') AND is_active = 1 ORDER BY display_order");
if (!$guides) {
    $guides = $conn->query("SELECT * FROM help_guides WHERE user_type IN ('landlord', 'both') ORDER BY display_order");
}

$faqs = $conn->query("SELECT * FROM faqs WHERE user_type IN ('landlord', 'both') AND is_active = 1 ORDER BY display_order");
if (!$faqs) {
    $faqs = $conn->query("SELECT * FROM faqs WHERE user_type IN ('landlord', 'both') ORDER BY display_order");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Landlord Guide - Hostel Connect</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Poppins', sans-serif; background: #f0f2f5; }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 2rem; text-align: center; }
        .container { max-width: 1000px; margin: 2rem auto; padding: 0 2rem; }
        .back-link { display: inline-block; margin: 1rem 2rem; color: #667eea; text-decoration: none; }
        
        .guide-card { background: white; border-radius: 16px; padding: 1.5rem; margin-bottom: 1rem; transition: all 0.3s; cursor: pointer; border: 1px solid #e0e0e0; }
        .guide-card:hover { transform: translateX(5px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); border-color: #667eea; }
        .guide-title { font-size: 1.2rem; font-weight: 600; color: #667eea; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
        .guide-content { color: #666; }
        .guide-steps { margin-top: 1rem; padding-left: 1.5rem; display: none; }
        .guide-steps.show { display: block; }
        .step-item { margin-bottom: 0.75rem; padding: 0.5rem; background: #f8f9fa; border-radius: 8px; }
        .step-number { display: inline-block; width: 24px; height: 24px; background: #667eea; color: white; border-radius: 50%; text-align: center; font-size: 0.8rem; line-height: 24px; margin-right: 0.5rem; }
        
        .faq-item { background: white; border-radius: 12px; margin-bottom: 0.75rem; overflow: hidden; border: 1px solid #e0e0e0; }
        .faq-question { padding: 1rem 1.5rem; background: #f8f9fa; cursor: pointer; display: flex; justify-content: space-between; font-weight: 500; }
        .faq-answer { padding: 0 1.5rem; max-height: 0; overflow: hidden; transition: all 0.3s; color: #666; }
        .faq-answer.show { padding: 1rem 1.5rem; max-height: 500px; }
        
        .quick-links { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
        .quick-link { background: white; padding: 1rem; border-radius: 12px; text-align: center; text-decoration: none; color: #333; transition: all 0.3s; border: 1px solid #e0e0e0; }
        .quick-link:hover { transform: translateY(-3px); background: #667eea; color: white; border-color: #667eea; }
        .quick-link i { font-size: 1.5rem; margin-bottom: 0.5rem; display: block; }
        
        @media (max-width: 768px) { .container { padding: 0 1rem; } }
    </style>
</head>
<body>
    <a href="landlord_dashboard.php" class="back-link">← Back to Dashboard</a>
    
    <div class="header">
        <i class="fas fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 1rem;"></i>
        <h1>Landlord Guide</h1>
        <p>Manage your hostel, track occupants, and handle payments</p>
    </div>
    
    <div class="container">
        <div class="quick-links">
            <a href="#guides" class="quick-link"><i class="fas fa-rocket"></i> Getting Started</a>
            <a href="#faq" class="quick-link"><i class="fas fa-question-circle"></i> FAQs</a>
        </div>
        
        <div class="guide-section" id="guides">
            <h2><i class="fas fa-book"></i> Landlord Guides</h2>
            <?php if ($guides && $guides->num_rows > 0): ?>
                <?php while ($guide = $guides->fetch_assoc()): ?>
                    <div class="guide-card" onclick="toggleGuide(this)">
                        <div class="guide-title">
                            <i class="<?php echo $guide['icon']; ?>"></i> <?php echo htmlspecialchars($guide['title']); ?>
                        </div>
                        <div class="guide-content"><?php echo htmlspecialchars(substr($guide['content'], 0, 150)); ?>...</div>
                        <div class="guide-steps">
                            <?php 
                            $steps = json_decode($guide['steps'], true);
                            if ($steps && is_array($steps)):
                                foreach ($steps as $step):
                            ?>
                                <div class="step-item">
                                    <span class="step-number"><?php echo $step['step']; ?></span>
                                    <strong><?php echo htmlspecialchars($step['title']); ?></strong><br>
                                    <span style="margin-left: 32px;"><?php echo htmlspecialchars($step['description']); ?></span>
                                </div>
                            <?php 
                                endforeach;
                            endif;
                            ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="guide-card">
                    <div class="guide-title"><i class="fas fa-info-circle"></i> Getting Started as a Landlord</div>
                    <div class="guide-content">1. Complete registration (admin creates account)<br>2. Pay the one-time landlord fee (₵500)<br>3. Access your dashboard<br>4. Manage your hostel and track occupants</div>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="guide-section" id="faq">
            <h2><i class="fas fa-question-circle"></i> Frequently Asked Questions</h2>
            <?php if ($faqs && $faqs->num_rows > 0): ?>
                <?php while ($faq = $faqs->fetch_assoc()): ?>
                    <div class="faq-item">
                        <div class="faq-question" onclick="toggleFAQ(this)">
                            <span><?php echo htmlspecialchars($faq['question']); ?></span>
                            <i class="fas fa-chevron-down"></i>
                        </div>
                        <div class="faq-answer">
                            <?php echo nl2br(htmlspecialchars($faq['answer'])); ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFAQ(this)">
                        <span>How do I track payments?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">Your dashboard shows all occupants and their payment status (Paid/Partial/Owing).</div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function toggleGuide(element) {
            const steps = element.querySelector('.guide-steps');
            if (steps) steps.classList.toggle('show');
        }
        
        function toggleFAQ(element) {
            const answer = element.nextElementSibling;
            const icon = element.querySelector('i');
            if (answer) {
                answer.classList.toggle('show');
                icon.style.transform = answer.classList.contains('show') ? 'rotate(180deg)' : 'rotate(0)';
            }
        }
    </script>
</body>
</html>