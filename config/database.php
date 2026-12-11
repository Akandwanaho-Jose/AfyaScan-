<?php
/**
 * Database Configuration File
 * This file establishes connection to MySQL database
 */

if (!function_exists('env_value')) {
    function env_value(string $key, $default = '') {
        $value = getenv($key);
        return $value === false || $value === '' ? $default : $value;
    }
}

$localDatabaseConfig = __DIR__ . '/database.local.php';
if (is_file($localDatabaseConfig)) {
    $localConfig = require $localDatabaseConfig;
    if (is_array($localConfig)) {
        foreach ($localConfig as $key => $value) {
            $constant = 'DB_' . strtoupper($key);
            if (!defined($constant)) {
                define($constant, $value);
            }
        }
    }
}

// Database credentials. Override these with environment variables outside local development.
defined('DB_HOST') || define('DB_HOST', env_value('DB_HOST', '	ai-tb-db'));
defined('DB_USER') || define('DB_USER', env_value('DB_USER', 'root'));
defined('DB_PASS') || define('DB_PASS', env_value('DB_PASS', ''));
defined('DB_NAME') || define('DB_NAME', env_value('DB_NAME', 'tb_ai_platform'));

// Create connection using mysqli (MySQL Improved)
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check if connection was successful
if ($conn->connect_error) {
    // If connection fails, stop execution and show error
    die("Database Connection Failed: " . $conn->connect_error);
}

// Set character encoding to UTF-8 (supports special characters)
if (!$conn->set_charset("utf8mb4")) {
    die("Error loading character set utf8mb4: " . $conn->error);
}

// Optional: Display success message (remove in production)
// echo "Database connected successfully!";

/**
 * Function to safely close database connection
 * Call this at the end of your scripts
 */
function closeConnection() {
    global $conn;
    if ($conn) {
        $conn->close();
    }
}
?>
