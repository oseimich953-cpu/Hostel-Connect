<?php
// session_check.php - Include this at the top of every protected page

// ============================================
// SESSION TIMEOUT CHECK (5 minutes = 300 seconds)
// ============================================
function checkSessionTimeout() {
    $timeout_duration = 300; // 5 minutes in seconds
    
    if (isset($_SESSION['last_activity'])) {
        $duration = time() - $_SESSION['last_activity'];
        if ($duration > $timeout_duration) {
            // Session expired - clear and redirect to login
            $_SESSION = array();
            session_destroy();
            
            // Clear session cookie
            if (isset($_COOKIE[session_name()])) {
                setcookie(session_name(), '', time() - 3600, '/');
            }
            
            header("Location: login.php?timeout=1");
            exit();
        }
    }
    
    // Update last activity time
    $_SESSION['last_activity'] = time();
}

// ============================================
// SESSION VALIDATION
// ============================================
function validateSession() {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
    
    // Check session timeout
    checkSessionTimeout();
    
    // Optional: IP validation
    if (isset($_SESSION['ip_address']) && $_SESSION['ip_address'] !== $_SERVER['REMOTE_ADDR']) {
        // IP changed - potential session hijacking
        $_SESSION = array();
        session_destroy();
        header("Location: login.php?security=1");
        exit();
    }
    
    // Optional: User-Agent validation
    if (isset($_SESSION['user_agent']) && $_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        // User-Agent changed - potential session hijacking
        $_SESSION = array();
        session_destroy();
        header("Location: login.php?security=1");
        exit();
    }
}

// Call validation on every protected page
validateSession();
?>