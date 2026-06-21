<?php
/**
 * .env file loader - securely loads environment variables
 * Place this file in your project root
 */

class EnvLoader {
    private static $loaded = false;
    private static $envPath = null;
    
    /**
     * Load .env file
     * @param string $path Path to .env file (optional)
     * @return void
     */
    public static function load($path = null) {
        if (self::$loaded) return;
        
        if ($path === null) {
            // Try to find .env in current directory or parent directories
            $possiblePaths = [
                __DIR__ . '/.env',
                dirname(__DIR__) . '/.env',
                __DIR__ . '/../.env',
                $_SERVER['DOCUMENT_ROOT'] . '/../.env'
            ];
            
            foreach ($possiblePaths as $possiblePath) {
                if (file_exists($possiblePath)) {
                    $path = $possiblePath;
                    break;
                }
            }
        }
        
        if (!$path || !file_exists($path)) {
            error_log(".env file not found at: " . ($path ?? 'unknown path'));
            return;
        }
        
        self::$envPath = $path;
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            // Skip comments
            if (strpos(trim($line), '#') === 0) continue;
            
            // Parse key=value
            $parts = explode('=', $line, 2);
            if (count($parts) == 2) {
                $key = trim($parts[0]);
                $value = trim($parts[1]);
                
                // Remove quotes if present
                if (strlen($value) > 1 && (strpos($value, '"') === 0 || strpos($value, "'") === 0)) {
                    $value = substr($value, 1, -1);
                }
                
                // Clean escaped quotes
                $value = str_replace(['\"', "\'"], ['"', "'"], $value);
                
                putenv("$key=$value");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
        
        self::$loaded = true;
    }
    
    /**
     * Get environment variable
     * @param string $key Variable name
     * @param mixed $default Default value if not found
     * @return mixed
     */
    public static function get($key, $default = null) {
        if (!self::$loaded) {
            self::load();
        }
        
        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }
        
        return isset($_ENV[$key]) ? $_ENV[$key] : $default;
    }
}

// Auto-load when this file is included
EnvLoader::load();
?>