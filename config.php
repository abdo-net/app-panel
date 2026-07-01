<?php
/**
 * Database Configuration
 */

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'sas4');
define('DB_USER', 'sas');
define('DB_PASS', 'sas123');

// Security Configuration
define('CSRF_SECRET_KEY', 'sas4_csrf_secret_' . md5(DB_NAME . DB_PASS));
define('COOKIE_SECRET_KEY', 'sas4_cookie_' . md5(DB_NAME . DB_PASS . 'cookie_salt'));
define('COOKIE_SECURE', false); // Set to true if using HTTPS only
define('COOKIE_HTTPONLY', true);
define('COOKIE_SAMESITE', 'Lax');

// Debug Mode - Set to false in production
define('DEBUG_MODE', false);

// Trusted Proxies - Add your load balancer/reverse proxy IPs here
// SECURITY: Only IPs listed here can set X-Forwarded-For header
define('TRUSTED_PROXIES', ['127.0.0.1', '::1']);

function get_db_connection() {
    try {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        return new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (\PDOException $e) {
        die("Connection failed: " . $e->getMessage());
    }
}
