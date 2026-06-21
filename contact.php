<?php
session_start();
require_once __DIR__ . '/vendor/autoload.php';
include 'config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

$user_logged_in = isset($_SESSION['user_id']);
$user_role = $_SESSION['role'] ?? '';
$user_name = $_SESSION['full_name'] ?? '';
$user_email = $_SESSION['email'] ?? '';

$message_sent = false;
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    
    $errors = [];
    
    if (empty($name)) $errors[] = "Please enter your name";
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Please enter a valid email address";
    if (empty($subject)) $errors[] = "Please enter a subject";
    if (empty($message)) $errors[] = "Please enter your message";
    
    if (empty($errors)) {
        // Your email address where you want to receive messages
        $your_email = "oseiacheampong968@gmail.com"; // CHANGE THIS TO YOUR EMAIL
        
        $mail = new PHPMailer(true);
        
        try {
            // Server settings - Using Gmail SMTP
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'oseiacheampong968@gmail.com'; // YOUR GMAIL EMAIL
            $mail->Password   = 'your-gmail-app-password'; // REPLACE WITH YOUR APP PASSWORD
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            
            // Recipients
            $mail->setFrom($email, $name);
            $mail->addAddress($your_email, 'Hostel Connect Admin');
            $mail->addReplyTo($email, $name);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = "Contact Form: $subject - From $name";
            
            // Email body
            $mail->Body = "
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; }
                    .container { padding: 20px; }
                    .header { background: #667eea; color: white; padding: 10px 20px; }
                    .content { padding: 20px; }
                    .field { margin-bottom: 10px; }
                    .label { font-weight: bold; color: #333; }
                    .value { color: #555; margin-top: 5px; }
                    .footer { background: #f5f5f5; padding: 10px; text-align: center; font-size: 12px; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h2>New Contact Form Message</h2>
                    </div>
                    <div class='content'>
                        <div class='field'>
                            <div class='label'>Name:</div>
                            <div class='value'>$name</div>
                        </div>
                        <div class='field'>
                            <div class='label'>Email:</div>
                            <div class='value'>$email</div>
                        </div>
                        <div class='field'>
                            <div class='label'>Subject:</div>
                            <div class='value'>$subject</div>
                        </div>
                        <div class='field'>
                            <div class='label'>Message:</div>
                            <div class='value'>" . nl2br(htmlspecialchars($message)) . "</div>
                        </div>
                        " . (isset($_SESSION['user_id']) ? "<div class='field'><div class='label'>User ID:</div><div class='value'>" . $_SESSION['user_id'] . "</div></div>" : "") . "
                    </div>
                    <div class='footer'>
                        Sent from Hostel Connect Contact Form
                    </div>
                </div>
            </body>
            </html>
            ";
            
            $mail->AltBody = strip_tags($message);
            
            $mail->send();
            $message_sent = true;
            
        } catch (Exception $e) {
            $error = "Failed to send message. Error: {$mail->ErrorInfo}";
        }
    } else {
        $error = implode("<br>", $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - Hostel Connect</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        
        .header {
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            padding: 1rem;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .header-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .logo h2 { display: flex; align-items: center; gap: 0.5rem; color: white; }
        .menu-toggle { display: none; background: none; border: none; color: white; font-size: 1.5rem; cursor: pointer; }
        .nav-links { display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; }
        .nav-link {
            color: white;
            text-decoration: none;
            padding: 0.5rem 0.8rem;
            border-radius: 8px;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }
        .nav-link:hover { background: rgba(255,255,255,0.2); transform: translateY(-2px); }
        .logout-btn { background: rgba(220,53,69,0.9); }
        .logout-btn:hover { background: #dc3545 !important; }
        
        .container { max-width: 1200px; margin: 2rem auto; padding: 0 1rem; }
        .card {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        .card h1 {
            color: #667eea;
            margin-bottom: 0.5rem;
            font-size: 1.8rem;
        }
        .card .subtitle {
            color: #666;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #eee;
        }
        
        .contact-grid {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 2rem;
        }
        
        .info-section {
            background: #f8f9fa;
            border-radius: 16px;
            padding: 1.5rem;
        }
        .info-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 0.75rem;
            border-radius: 12px;
            transition: all 0.3s;
        }
        .info-item:hover {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .info-item i {
            width: 40px;
            height: 40px;
            background: #667eea;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        .info-item h3 {
            font-size: 1rem;
            color: #333;
            margin-bottom: 0.25rem;
        }
        .info-item p {
            font-size: 0.85rem;
            color: #666;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #333;
        }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .btn-submit {
            width: 100%;
            padding: 0.85rem;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #28a745;
        }
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #dc3545;
        }
        
        .map-container {
            margin-top: 2rem;
            border-radius: 16px;
            overflow: hidden;
        }
        .map-container iframe {
            width: 100%;
            height: 300px;
            border: none;
        }
        
        .footer {
            text-align: center;
            padding: 2rem;
            color: rgba(255,255,255,0.7);
            font-size: 0.85rem;
        }
        
        @media (max-width: 768px) {
            .menu-toggle { display: block; }
            .nav-links {
                display: none;
                width: 100%;
                flex-direction: column;
                align-items: center;
                padding-top: 1rem;
            }
            .nav-links.show { display: flex; }
            .contact-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            .card { padding: 1.5rem; }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-container">
            <div class="logo">
                <h2><i class="fas fa-home"></i> Hostel Connect</h2>
            </div>
            <button class="menu-toggle" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
            <div class="nav-links" id="navLinks">
                <?php if ($user_logged_in): ?>
                    <?php if ($user_role == 'student'): ?>
                        <a href="student_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <a href="hostels.php" class="nav-link"><i class="fas fa-building"></i> Browse</a>
                        <a href="my_rentals.php" class="nav-link"><i class="fas fa-file-contract"></i> Bookings</a>
                    <?php elseif ($user_role == 'landlord'): ?>
                        <a href="landlord_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <?php endif; ?>
                    <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
                    <a href="logout.php" class="nav-link logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php else: ?>
                    <a href="index.php" class="nav-link"><i class="fas fa-home"></i> Home</a>
                    <a href="login.php" class="nav-link"><i class="fas fa-sign-in-alt"></i> Login</a>
                    <a href="register.php" class="nav-link"><i class="fas fa-user-plus"></i> Register</a>
                <?php endif; ?>
                <a href="help.php" class="nav-link"><i class="fas fa-question-circle"></i> Help</a>
                <a href="terms.php" class="nav-link"><i class="fas fa-file-contract"></i> Terms</a>
                <a href="privacy.php" class="nav-link"><i class="fas fa-shield-alt"></i> Privacy</a>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="card">
            <h1><i class="fas fa-envelope"></i> Contact Us</h1>
            <div class="subtitle">We'd love to hear from you. Send us a message and we'll respond as soon as possible.</div>
            
            <?php if ($message_sent): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i> Thank you for your message! We'll get back to you within 24-48 hours.
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <div class="contact-grid">
                <div class="info-section">
                    <h2 style="margin-bottom: 1rem; font-size: 1.2rem;"><i class="fas fa-info-circle"></i> Contact Information</h2>
                    
                    <div class="info-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <div>
                            <h3>Visit Us</h3>
                            <p>Asante-Mampong, Ashanti Region<br>Ghana</p>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-phone-alt"></i>
                        <div>
                            <h3>Call Us</h3>
                            <p>+233 (0) 54 451 7407<br>+233 (0) 24 499 3401</p>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-envelope"></i>
                        <div>
                            <h3>Email Us</h3>
                            <p>support@hostelconnect.com<br>info@hostelconnect.com</p>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-clock"></i>
                        <div>
                            <h3>Office Hours</h3>
                            <p>Monday - Friday: 8:00 AM - 6:00 PM<br>Saturday: 9:00 AM - 2:00 PM<br>Sunday: Closed</p>
                        </div>
                    </div>
                </div>
                
                <div>
                    <form method="POST" action="">
                        <div class="form-group">
                            <label>Your Name *</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($user_name); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Email Address *</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($user_email); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Subject *</label>
                            <select name="subject" required>
                                <option value="">Select a subject</option>
                                <option value="General Inquiry">General Inquiry</option>
                                <option value="Booking Issue">Booking Issue</option>
                                <option value="Payment Problem">Payment Problem</option>
                                <option value="Technical Support">Technical Support</option>
                                <option value="Feedback / Suggestion">Feedback / Suggestion</option>
                                <option value="Complaint">Complaint</option>
                                <option value="Partnership">Partnership Opportunity</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Message *</label>
                            <textarea name="message" rows="5" required placeholder="Please describe your issue or question in detail..."></textarea>
                        </div>
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-paper-plane"></i> Send Message
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="map-container">
                <iframe 
                    src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d15854.231640774254!2d-1.4009833!3d6.6833333!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0xfdbd9c6d23b0fc3%3A0x3c0f5f8b1d4f0c5a!2sMampong%2C%20Ghana!5e0!3m2!1sen!2sus!4v1700000000000!5m2!1sen!2sus" 
                    allowfullscreen="" 
                    loading="lazy">
                </iframe>
            </div>
        </div>
    </div>

    <div class="footer">
        <p>&copy; <?php echo date('Y'); ?> Hostel Connect. All rights reserved.</p>
        <p style="margin-top: 0.5rem;">
            <a href="terms.php" style="color: white;">Terms</a> | 
            <a href="privacy.php" style="color: white;">Privacy</a> | 
            <a href="help.php" style="color: white;">Help</a> | 
            <a href="contact.php" style="color: white;">Contact</a>
        </p>
    </div>

    <script>
        function toggleMenu() {
            document.getElementById('navLinks').classList.toggle('show');
        }
    </script>
</body>
</html>