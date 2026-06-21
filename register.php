<?php
session_start();
include 'config.php';

$error = '';
$success = '';

// Get terms and privacy content
$terms_content = "1. Acceptance of Terms: By registering, you agree to these terms. 2. Service Fee: A one-time service fee of ₵50 is required. 3. Booking Policy: Students can only have one active booking at a time. 4. Cancellation: Cancellations must be made 14 days in advance for full refund. 5. Conduct: Users must maintain respectful behaviour. 6. Liability: Hostel Connect is not liable for disputes. 7. Modifications: Terms may be updated at any time.";

$privacy_content = "1. Information Collection: We collect personal information for account management. 2. Data Usage: Your data is used only for platform functionality. 3. Data Protection: We implement security measures to protect your data. 4. Data Sharing: We do not share your personal data with third parties. 5. Cookies: We use cookies to improve your experience. 6. Your Rights: You may request data deletion at any time. 7. Contact: For privacy concerns, contact admin@hostelconnect.com";

$terms_result = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'terms_of_service'");
if ($terms_result && $terms_result->num_rows > 0) {
    $db_terms = $terms_result->fetch_assoc()['setting_value'];
    $terms_content = str_replace(array("\r\n", "\n", "\r"), ' ', $db_terms);
    $terms_content = preg_replace('/\s+/', ' ', $terms_content);
}

$privacy_result = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'privacy_policy'");
if ($privacy_result && $privacy_result->num_rows > 0) {
    $db_privacy = $privacy_result->fetch_assoc()['setting_value'];
    $privacy_content = str_replace(array("\r\n", "\n", "\r"), ' ', $db_privacy);
    $privacy_content = preg_replace('/\s+/', ' ', $db_privacy);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $student_index_number = trim($_POST['student_index_number']);
    $gender = $_POST['gender'] ?? '';
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_phone = trim($_POST['emergency_phone']);
    $emergency_relationship = trim($_POST['emergency_relationship']);
    $agree_terms = isset($_POST['agree_terms']) ? 1 : 0;
    $agree_privacy = $agree_terms;
    
    // Validate
    $errors = [];
    if (strlen($username) < 3) $errors[] = "Username must be at least 3 characters";
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) $errors[] = "Username can only contain letters, numbers, and underscores";
    if (empty($full_name)) $errors[] = "Full name is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required";
    if (!preg_match('/^[0-9]{10,15}$/', $phone)) $errors[] = "Valid phone number is required (10-15 digits)";
    
    if (!empty($student_index_number)) {
        if (!preg_match('/^[A-Za-z0-9\/-]+$/', $student_index_number)) {
            $errors[] = "Student Index Number can only contain letters, numbers, slashes, and hyphens";
        }
    }
    
    if (!in_array($gender, ['male', 'female'])) $errors[] = "Please select gender";
    
    $password_strength = 0;
    if (strlen($password) >= 8) $password_strength++;
    if (preg_match('/[A-Z]/', $password)) $password_strength++;
    if (preg_match('/[a-z]/', $password)) $password_strength++;
    if (preg_match('/[0-9]/', $password)) $password_strength++;
    if (preg_match('/[^a-zA-Z0-9]/', $password)) $password_strength++;
    
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters";
    } elseif ($password_strength < 3) {
        $errors[] = "Password is too weak. Use a mix of uppercase, lowercase, numbers, and special characters.";
    }
    
    if ($password !== $confirm_password) $errors[] = "Passwords do not match";
    if (empty($emergency_name)) $errors[] = "Emergency contact name is required";
    if (empty($emergency_phone)) $errors[] = "Emergency contact phone is required";
    if (empty($emergency_relationship)) $errors[] = "Emergency contact relationship is required";
    if (!$agree_terms) $errors[] = "You must agree to the Terms of Service and Privacy Policy";
    
    $profile_image = null;
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/profiles/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
        
        $ext = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array($ext, $allowed) && $_FILES['profile_image']['size'] <= 2 * 1024 * 1024) {
            $filename = 'user_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $filepath = $upload_dir . $filename;
            if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $filepath)) {
                $profile_image = $filepath;
            }
        } else {
            $errors[] = "Profile image must be JPG, PNG, GIF, or WebP and less than 2MB";
        }
    }
    
    if (empty($errors)) {
        $check = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $check->bind_param("ss", $username, $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Username or email already exists";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash, phone, student_index_number, full_name, gender, profile_image, emergency_contact_name, emergency_contact_phone, emergency_contact_relationship, role, terms_accepted, privacy_accepted, registration_date, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'student', ?, ?, NOW(), 'active', NOW())");
            
            $stmt->bind_param("sssssssssssii", 
                $username,
                $email,
                $hashed_password,
                $phone,
                $student_index_number,
                $full_name,
                $gender,
                $profile_image,
                $emergency_name,
                $emergency_phone,
                $emergency_relationship,
                $agree_terms,
                $agree_privacy
            );
            
            if ($stmt->execute()) {
                $success = "Registration successful! Please login.";
                echo '<meta http-equiv="refresh" content="2;url=login.php">';
            } else {
                $error = "Registration failed: " . $stmt->error;
            }
            $stmt->close();
        }
        $check->close();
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
    <title>Register - Hostel Connect</title>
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
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --info: #3b82f6;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #f97316 100%);
            background-attachment: fixed;
            min-height: 100vh;
            padding: 2rem 1rem;
        }

        /* Modern Card Design */
        .register-card {
            background: var(--white);
            border-radius: 2rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            overflow: hidden;
            animation: fadeInUp 0.6s ease;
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

        /* Header Section */
        .register-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            padding: 2rem;
            text-align: center;
            color: white;
        }

        .logo-icon {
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

        .logo-icon i {
            font-size: 2.5rem;
            color: white;
        }

        .register-header h2 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .register-header p {
            opacity: 0.9;
            font-size: 0.9rem;
        }

        /* Form Body */
        .register-body {
            padding: 2rem;
        }

        /* Section Titles */
        .section-title {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid var(--gray-200);
        }

        .section-title i {
            width: 35px;
            height: 35px;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1rem;
        }

        .section-title h3 {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--gray-800);
            margin: 0;
        }

        /* Form Controls */
        .form-label {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--gray-600);
            margin-bottom: 0.5rem;
        }

        .form-label .required {
            color: var(--danger);
            margin-left: 0.25rem;
        }

        .input-group-custom {
            position: relative;
        }

        .input-group-custom i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary-blue-light);
            font-size: 1rem;
            z-index: 10;
        }

        .form-control, .form-select {
            padding: 0.75rem 1rem 0.75rem 2.5rem;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            font-size: 0.9rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249, 115, 22, 0.25);
            outline: none;
        }

        /* Radio Group */
        .radio-group {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
            padding-top: 0.5rem;
        }

        .form-check-inline {
            display: inline-flex;
            align-items: center;
            margin: 0;
        }

        .radio-group .form-check-input {
            width: 1.1rem;
            height: 1.1rem;
            margin-top: 0;
            margin-right: 0.5rem;
            cursor: pointer;
        }

        .radio-group .form-check-input:checked {
            background-color: var(--primary-orange);
            border-color: var(--primary-orange);
            box-shadow: 0 0 0 0.2rem rgba(249, 115, 22, 0.25);
        }

        .radio-group .form-check-label {
            font-weight: normal;
            cursor: pointer;
            color: var(--gray-600);
        }

        .radio-group .form-check-label i {
            margin-right: 0.25rem;
            color: var(--primary-blue-light);
        }

        /* Image Upload */
        .image-upload-container {
            text-align: center;
            margin-bottom: 2rem;
        }

        .image-preview-wrapper {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            background: var(--gray-100);
            border: 3px dashed var(--primary-blue-light);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.75rem;
            overflow: hidden;
            cursor: pointer;
            transition: all 0.3s;
        }

        .image-preview-wrapper:hover {
            border-color: var(--primary-orange);
            transform: scale(1.02);
        }

        .image-preview {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .upload-placeholder {
            text-align: center;
            color: var(--gray-600);
        }

        .upload-placeholder i {
            font-size: 2rem;
            margin-bottom: 0.25rem;
            display: block;
            color: var(--primary-blue-light);
        }

        .upload-placeholder span {
            font-size: 0.7rem;
        }

        /* Password Strength */
        .password-strength {
            margin-top: 0.75rem;
        }

        .strength-meter {
            height: 6px;
            background: var(--gray-200);
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 0.5rem;
        }

        .strength-bar {
            height: 100%;
            width: 0;
            transition: all 0.3s;
        }

        .strength-bar.weak { width: 25%; background: var(--danger); }
        .strength-bar.fair { width: 50%; background: var(--warning); }
        .strength-bar.good { width: 75%; background: var(--info); }
        .strength-bar.strong { width: 100%; background: var(--success); }

        .strength-text {
            font-size: 0.7rem;
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }

        .password-requirements {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            font-size: 0.7rem;
        }

        .password-requirements .req.valid {
            color: var(--success);
        }

        .password-requirements .req.invalid {
            color: var(--danger);
        }

        .password-requirements .req i {
            margin-right: 0.25rem;
        }

        /* Checkbox */
        .form-check-input:checked {
            background-color: var(--primary-orange);
            border-color: var(--primary-orange);
        }

        .terms-link {
            color: var(--primary-orange);
            text-decoration: none;
            font-weight: 600;
        }

        .terms-link:hover {
            color: var(--primary-blue);
            text-decoration: underline;
        }

        /* Submit Button - FIXED: Always enabled by default */
        .btn-register {
            width: 100%;
            padding: 0.9rem;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border: none;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 1rem;
        }

        .btn-register:hover:not(:disabled) {
            background: linear-gradient(135deg, #f97316, #fb923c);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(249, 115, 22, 0.3);
        }

        .btn-register:disabled {
            background: linear-gradient(135deg, #94a3b8, #cbd5e1);
            cursor: not-allowed;
            opacity: 0.7;
        }

        /* Alerts */
        .alert-custom {
            border-radius: 12px;
            border: none;
            padding: 1rem;
            margin-bottom: 1.5rem;
        }

        .alert-error {
            background: #fef2f2;
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .alert-success {
            background: #ecfdf5;
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .info-text {
            font-size: 0.7rem;
            color: var(--gray-600);
            margin-top: 0.25rem;
        }

        .info-text i {
            margin-right: 0.25rem;
        }

        /* Login Link */
        .login-link {
            text-align: center;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid var(--gray-200);
        }

        .login-link a {
            color: var(--primary-orange);
            text-decoration: none;
            font-weight: 600;
        }

        .login-link a:hover {
            color: var(--primary-blue);
            text-decoration: underline;
        }

        /* Modal Styles */
        .modal-content-custom {
            border-radius: 1.5rem;
            border: none;
            overflow: hidden;
        }

        .modal-header-custom {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            padding: 1.25rem 1.5rem;
            border: none;
        }

        .modal-header-custom .btn-close-white {
            filter: brightness(0) invert(1);
        }

        .modal-body-custom {
            padding: 1.5rem;
            max-height: 60vh;
            overflow-y: auto;
        }

        .terms-content {
            line-height: 1.7;
            font-size: 0.9rem;
            color: var(--gray-600);
        }

        .terms-content strong {
            color: var(--primary-blue);
        }

        /* Responsive */
        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }
            .register-body {
                padding: 1.5rem;
            }
            .register-header {
                padding: 1.5rem;
            }
            .register-header h2 {
                font-size: 1.5rem;
            }
            .section-title h3 {
                font-size: 1rem;
            }
            .section-title i {
                width: 30px;
                height: 30px;
                font-size: 0.85rem;
            }
            .radio-group {
                gap: 1rem;
            }
        }

        @media (max-width: 576px) {
            .password-requirements {
                flex-direction: column;
                gap: 0.3rem;
            }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-10 col-xl-9">
            <div class="register-card">
                <!-- Header -->
                <div class="register-header">
                    <div class="logo-icon">
                        <i class="fas fa-home"></i>
                    </div>
                    <h2>Create Account</h2>
                    <p>Join Hostel Connect to find your perfect accommodation</p>
                </div>

                <!-- Body -->
                <div class="register-body">
                    <!-- Error/Success Messages -->
                    <?php if ($error): ?>
                        <div class="alert-custom alert-error">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            <?php echo $error; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                        <div class="alert-custom alert-success">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $success; ?> 
                            <a href="login.php" class="fw-bold" style="color: var(--success);">Click here to login</a>
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" id="registerForm">
                        <!-- Profile Picture -->
                        <div class="image-upload-container">
                            <label class="form-label">Upload Photo</label>
                            <div class="image-preview-wrapper" onclick="document.getElementById('profile_image').click()">
                                <div id="imagePlaceholder" class="upload-placeholder">
                                    <i class="fas fa-camera"></i>
                                    <span>Upload Photo</span>
                                </div>
                                <img id="imagePreview" class="image-preview" style="display: none;">
                            </div>
                            <input type="file" id="profile_image" name="profile_image" accept="image/*" class="d-none" onchange="previewImage(this)">
                            <small class="text-muted"><i class="fas fa-info-circle"></i> Max 2MB | JPG, PNG, GIF, WebP</small>
                        </div>

                        <!-- Personal Information -->
                        <div class="section-title">
                            <i class="fas fa-user-circle"></i>
                            <h3>Personal Information</h3>
                        </div>
                        
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Full Name <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-user"></i>
                                    <input type="text" class="form-control" name="full_name" id="fullName" placeholder="e.g John Doe" value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Username <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-at"></i>
                                    <input type="text" class="form-control" name="username" id="username" placeholder="e.g johndoe (at least 3 letters)" pattern="[a-zA-Z0-9_]+" value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" required>
                                </div>
                                <small class="text-muted">Letters, numbers, and underscores only</small>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Email Address <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-envelope"></i>
                                    <input type="email" class="form-control" name="email" id="email" placeholder="your@gmail.com" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone Number <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-phone"></i>
                                    <input type="tel" class="form-control" name="phone" id="phone" placeholder="024XXXXXXX" value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Student Index Number / Applicant ID</label>
                                <div class="input-group-custom">
                                    <i class="fas fa-id-card"></i>
                                    <input type="text" class="form-control" name="student_index_number" id="studentIndexNumber" placeholder="e.g., 12345/2024" value="<?php echo isset($_POST['student_index_number']) ? htmlspecialchars($_POST['student_index_number']) : ''; ?>">
                                </div>
                                <div class="info-text"><i class="fas fa-info-circle"></i> Your school ID or application reference</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Gender <span class="required">*</span></label>
                                <div class="radio-group">
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="gender" value="male" id="genderMale" 
                                               <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'male') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label" for="genderMale">
                                            <i class="fas fa-mars"></i> Male
                                        </label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="gender" value="female" id="genderFemale" 
                                               <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'female') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label" for="genderFemale">
                                            <i class="fas fa-venus"></i> Female
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Security -->
                        <div class="section-title">
                            <i class="fas fa-lock"></i>
                            <h3>Security</h3>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Password <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-key"></i>
                                    <input type="password" class="form-control" name="password" id="password" placeholder="Create a strong password" required onkeyup="checkPasswordStrength()">
                                </div>
                                <div class="password-strength">
                                    <div class="strength-meter">
                                        <div class="strength-bar" id="strengthBar"></div>
                                    </div>
                                    <div class="strength-text">
                                        <span>Password Strength:</span>
                                        <span id="strengthText">Not entered</span>
                                    </div>
                                    <div class="password-requirements" id="passwordReqs">
                                        <span class="req" id="reqLength"><i class="fas fa-times-circle"></i> 6+ characters</span>
                                        <span class="req" id="reqUpper"><i class="fas fa-times-circle"></i> Uppercase</span>
                                        <span class="req" id="reqLower"><i class="fas fa-times-circle"></i> Lowercase</span>
                                        <span class="req" id="reqNumber"><i class="fas fa-times-circle"></i> Number</span>
                                        <span class="req" id="reqSpecial"><i class="fas fa-times-circle"></i> Special char</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Confirm Password <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-check-circle"></i>
                                    <input type="password" class="form-control" name="confirm_password" id="confirmPassword" placeholder="Confirm your password" required onkeyup="checkPasswordMatch()">
                                </div>
                                <small id="matchMessage" class="text-muted"></small>
                            </div>
                        </div>

                        <!-- Emergency Contact -->
                        <div class="section-title">
                            <i class="fas fa-ambulance"></i>
                            <h3>Emergency Contact</h3>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Contact Name <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-user-friends"></i>
                                    <input type="text" class="form-control" name="emergency_name" id="emergencyName" placeholder="Full name" value="<?php echo isset($_POST['emergency_name']) ? htmlspecialchars($_POST['emergency_name']) : ''; ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Contact Phone <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-phone-alt"></i>
                                    <input type="tel" class="form-control" name="emergency_phone" id="emergencyPhone" placeholder="024XXXXXXX" value="<?php echo isset($_POST['emergency_phone']) ? htmlspecialchars($_POST['emergency_phone']) : ''; ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-12">
                                <label class="form-label">Relationship <span class="required">*</span></label>
                                <div class="input-group-custom">
                                    <i class="fas fa-heart"></i>
                                    <select class="form-select" name="emergency_relationship" id="emergencyRelationship" required>
                                        <option value="">Select relationship</option>
                                        <option value="parent" <?php echo (isset($_POST['emergency_relationship']) && $_POST['emergency_relationship'] == 'parent') ? 'selected' : ''; ?>>Parent</option>
                                        <option value="guardian" <?php echo (isset($_POST['emergency_relationship']) && $_POST['emergency_relationship'] == 'guardian') ? 'selected' : ''; ?>>Guardian</option>
                                        <option value="sibling" <?php echo (isset($_POST['emergency_relationship']) && $_POST['emergency_relationship'] == 'sibling') ? 'selected' : ''; ?>>Sibling</option>
                                        <option value="relative" <?php echo (isset($_POST['emergency_relationship']) && $_POST['emergency_relationship'] == 'relative') ? 'selected' : ''; ?>>Relative</option>
                                        <option value="friend" <?php echo (isset($_POST['emergency_relationship']) && $_POST['emergency_relationship'] == 'friend') ? 'selected' : ''; ?>>Friend</option>
                                        <option value="spouse" <?php echo (isset($_POST['emergency_relationship']) && $_POST['emergency_relationship'] == 'spouse') ? 'selected' : ''; ?>>Spouse</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Terms & Conditions -->
                        <div class="mb-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="agree_terms" id="agreeCheckbox" <?php echo isset($_POST['agree_terms']) ? 'checked' : ''; ?> required>
                                <label class="form-check-label" for="agreeCheckbox">
                                    I agree to the 
                                    <a href="#" class="terms-link" onclick="openModal('termsModal'); return false;">Terms of Service</a> 
                                    and 
                                    <a href="#" class="terms-link" onclick="openModal('privacyModal'); return false;">Privacy Policy</a>
                                </label>
                            </div>
                        </div>

                        <!-- Submit Button - FIXED: Enabled by default -->
                        <button type="submit" class="btn-register" id="submitBtn">
                            <i class="fas fa-user-plus me-2"></i> Create Account
                        </button>

                        <!-- Login Link -->
                        <div class="login-link">
                            Already have an account? <a href="login.php">Login here</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Terms Modal -->
<div class="modal fade" id="termsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title"><i class="fas fa-file-contract me-2"></i> Terms of Service</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="terms-content">
                    <?php
                    $formatted_terms = preg_replace('/(\d+\.)/', '<strong>$1</strong>', htmlspecialchars($terms_content));
                    $formatted_terms = str_replace('. ', '.<br>', $formatted_terms);
                    echo nl2br($formatted_terms);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Privacy Modal -->
<div class="modal fade" id="privacyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title"><i class="fas fa-shield-alt me-2"></i> Privacy Policy</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body modal-body-custom">
                <div class="terms-content">
                    <?php
                    $formatted_privacy = preg_replace('/(\d+\.)/', '<strong>$1</strong>', htmlspecialchars($privacy_content));
                    $formatted_privacy = str_replace('. ', '.<br>', $formatted_privacy);
                    echo nl2br($formatted_privacy);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Image preview
    function previewImage(input) {
        const preview = document.getElementById('imagePreview');
        const placeholder = document.getElementById('imagePlaceholder');
        
        if (input.files && input.files[0]) {
            const file = input.files[0];
            if (file.size > 2 * 1024 * 1024) {
                alert('File too large! Max 2MB.');
                input.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
                placeholder.style.display = 'none';
            };
            reader.readAsDataURL(file);
        }
    }
    
    let currentStrength = 0;
    
    function checkPasswordStrength() {
        const password = document.getElementById('password').value;
        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        
        const hasLength = password.length >= 6;
        const hasUpper = /[A-Z]/.test(password);
        const hasLower = /[a-z]/.test(password);
        const hasNumber = /[0-9]/.test(password);
        const hasSpecial = /[^a-zA-Z0-9]/.test(password);
        
        updateRequirement('reqLength', hasLength);
        updateRequirement('reqUpper', hasUpper);
        updateRequirement('reqLower', hasLower);
        updateRequirement('reqNumber', hasNumber);
        updateRequirement('reqSpecial', hasSpecial);
        
        let strength = 0;
        if (hasLength) strength++;
        if (hasUpper) strength++;
        if (hasLower) strength++;
        if (hasNumber) strength++;
        if (hasSpecial) strength++;
        currentStrength = strength;
        
        strengthBar.className = 'strength-bar';
        if (password.length === 0) {
            strengthBar.style.width = '0%';
            strengthText.innerHTML = 'Not entered';
            strengthText.style.color = '#6c757d';
        } else if (strength <= 2) {
            strengthBar.classList.add('weak');
            strengthText.innerHTML = 'Weak';
            strengthText.style.color = '#ef4444';
        } else if (strength === 3) {
            strengthBar.classList.add('fair');
            strengthText.innerHTML = 'Fair';
            strengthText.style.color = '#f59e0b';
        } else if (strength === 4) {
            strengthBar.classList.add('good');
            strengthText.innerHTML = 'Good';
            strengthText.style.color = '#3b82f6';
        } else {
            strengthBar.classList.add('strong');
            strengthText.innerHTML = 'Strong';
            strengthText.style.color = '#10b981';
        }
        
        checkPasswordMatch();
        validateForm();
    }
    
    function updateRequirement(id, isValid) {
        const element = document.getElementById(id);
        const text = element.innerHTML.split('</i>')[1];
        if (isValid) {
            element.innerHTML = '<i class="fas fa-check-circle"></i>' + text;
            element.classList.add('valid');
            element.classList.remove('invalid');
        } else {
            element.innerHTML = '<i class="fas fa-times-circle"></i>' + text;
            element.classList.add('invalid');
            element.classList.remove('valid');
        }
    }
    
    function checkPasswordMatch() {
        const password = document.getElementById('password').value;
        const confirm = document.getElementById('confirmPassword').value;
        const matchMessage = document.getElementById('matchMessage');
        
        if (confirm.length > 0) {
            if (password === confirm) {
                matchMessage.innerHTML = '<i class="fas fa-check-circle text-success"></i> Passwords match';
                matchMessage.style.color = '#10b981';
            } else {
                matchMessage.innerHTML = '<i class="fas fa-times-circle text-danger"></i> Passwords do not match';
                matchMessage.style.color = '#ef4444';
            }
        } else {
            matchMessage.innerHTML = '';
        }
        validateForm();
    }
    
    function validateForm() {
        const username = document.getElementById('username').value.trim();
        const fullName = document.getElementById('fullName').value.trim();
        const email = document.getElementById('email').value.trim();
        const phone = document.getElementById('phone').value.trim();
        const gender = document.querySelector('input[name="gender"]:checked');
        const password = document.getElementById('password').value;
        const confirm = document.getElementById('confirmPassword').value;
        const emergencyName = document.getElementById('emergencyName').value.trim();
        const emergencyPhone = document.getElementById('emergencyPhone').value.trim();
        const emergencyRelationship = document.getElementById('emergencyRelationship').value;
        const agree = document.getElementById('agreeCheckbox').checked;
        
        let isValid = true;
        
        if (username.length < 3) isValid = false;
        if (fullName === '') isValid = false;
        if (!email.match(/^[^\s@]+@[^\s@]+\.[^\s@]+$/)) isValid = false;
        if (!phone.match(/^[0-9]{10,15}$/)) isValid = false;
        if (!gender) isValid = false;
        if (currentStrength < 3) isValid = false;
        if (password !== confirm) isValid = false;
        if (password === '') isValid = false;
        if (emergencyName === '') isValid = false;
        if (emergencyPhone === '' || !emergencyPhone.match(/^[0-9]{10,15}$/)) isValid = false;
        if (emergencyRelationship === '') isValid = false;
        if (!agree) isValid = false;
        
        // FIXED: Only disable the button if invalid, otherwise enable it
        document.getElementById('submitBtn').disabled = !isValid;
    }
    
    // Event listeners
    ['username', 'fullName', 'email', 'phone', 'emergencyName', 'emergencyPhone'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', validateForm);
    });
    
    document.getElementById('emergencyRelationship').addEventListener('change', validateForm);
    
    document.querySelectorAll('input[name="gender"]').forEach(radio => {
        radio.addEventListener('change', validateForm);
    });
    
    document.getElementById('agreeCheckbox').addEventListener('change', validateForm);
    
    function openModal(modalId) {
        const modal = new bootstrap.Modal(document.getElementById(modalId));
        modal.show();
    }
    
    // FIXED: Validate on page load but keep button enabled initially
    // Wait for DOM to be fully loaded before validating
    document.addEventListener('DOMContentLoaded', function() {
        // Small delay to ensure all fields are loaded
        setTimeout(function() {
            validateForm();
        }, 100);
    });
</script>
</body>
</html>