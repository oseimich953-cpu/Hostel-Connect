<?php
// env_config.php - Environment configuration loader
class Environment {
    private static $env = null;
    
    public static function load($path = '.env') {
        if (self::$env !== null) {
            return;
        }
        
        self::$env = [];
        
        if (!file_exists($path)) {
            error_log("ENV file not found: " . $path);
            return;
        }
        
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            // Skip comments
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            
            // Parse key=value
            if (strpos($line, '=') !== false) {
                $parts = explode('=', $line, 2);
                $key = trim($parts[0]);
                $value = trim($parts[1]);
                
                // Remove quotes if present
                if ((strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) ||
                    (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1)) {
                    $value = substr($value, 1, -1);
                }
                
                self::$env[$key] = $value;
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
    
    public static function get($key, $default = null) {
        if (self::$env === null) {
            self::load();
        }
        return self::$env[$key] ?? $_ENV[$key] ?? getenv($key) ?: $default;
    }
}

// Load environment variables
Environment::load(__DIR__ . '/.env');

// Helper function
function env($key, $default = null) {
    return Environment::get($key, $default);
}

// Database configuration
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_NAME', env('DB_NAME', 'hostelconnect_db'));

// Paystack configuration
define('PAYSTACK_PUBLIC_KEY', env('PAYSTACK_PUBLIC_KEY', ''));
define('PAYSTACK_SECRET_KEY', env('PAYSTACK_SECRET_KEY', ''));

// Email configuration
define('SMTP_HOST', env('SMTP_HOST', ''));
define('SMTP_PORT', env('SMTP_PORT', 587));
define('SMTP_USERNAME', env('SMTP_USERNAME', ''));
define('SMTP_PASSWORD', env('SMTP_PASSWORD', ''));
define('SMTP_ENCRYPTION', env('SMTP_SECURE', 'tls'));
define('ADMIN_EMAIL', env('ADMIN_EMAIL', 'admin@hostelconnect.com'));
define('ADMIN_NAME', env('ADMIN_NAME', 'Hostel Connect Admin'));

// Africa's Talking Configuration
define('AFRICASTALKING_API_KEY', env('AFRICASTALKING_API_KEY', ''));
define('AFRICASTALKING_USERNAME', env('AFRICASTALKING_USERNAME', ''));
define('AFRICASTALKING_SENDER_ID', env('AFRICASTALKING_SENDER_ID', 'HOSTELCT'));

// App configuration
define('APP_URL', env('APP_URL', 'http://localhost/HostelConnect'));
define('APP_NAME', env('APP_NAME', 'Hostel Connect'));
define('APP_ENV', env('APP_ENV', 'development'));

// Debug logging
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
}
?>