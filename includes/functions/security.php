<?php
/**
 * Security Functions
 * CSRF Protection, Rate Limiting, and Security Utilities
 */

require_once __DIR__ . '/../../config.php';

// ============================================
// CSRF Token Protection
// ============================================

/**
 * Generate a CSRF token and store in session
 * Uses HMAC for tamper-proof tokens
 */
function generateCSRFToken($force_new = false) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Check for expiry (1 hour) to prevent "Security Error" loops
    if (!empty($_SESSION['csrf_timestamp']) && (time() - $_SESSION['csrf_timestamp'] > 3600)) {
        $force_new = true;
    }

    // Reuse existing token if it's there and not forced to regenerate
    if (!$force_new && !empty($_SESSION['csrf_token']) && !empty($_SESSION['csrf_timestamp'])) {
        $token = $_SESSION['csrf_token'];
        $timestamp = $_SESSION['csrf_timestamp'];
    } else {
        // Generate new random bytes for token
        $token = bin2hex(random_bytes(32));
        $timestamp = time();
        
        // Store in session
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_timestamp'] = $timestamp;
    }
    
    // Create signature using HMAC
    $signature = hash_hmac('sha256', $token . '|' . $timestamp, CSRF_SECRET_KEY);
    
    return $token . '|' . $timestamp . '|' . $signature;
}

/**
 * Validate CSRF token from form submission
 * @param string $submitted_token The token submitted from form
 * @param int $max_age Maximum age in seconds (default: 1 hour)
 * @return bool True if valid, false otherwise
 */
function validateCSRFToken($submitted_token, $max_age = 3600) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if (empty($submitted_token)) {
        error_log("security.php: Submitted CSRF token is empty");
        return false;
    }
    
    if (empty($_SESSION['csrf_token'])) {
        error_log("security.php: Session CSRF token is empty");
        return false;
    }
    
    $parts = explode('|', $submitted_token);
    if (count($parts) !== 3) {
        error_log("security.php: Submitted token format invalid (parts count: " . count($parts) . ")");
        return false;
    }
    
    list($token, $timestamp, $signature) = $parts;
    
    // Verify signature
    $expected_signature = hash_hmac('sha256', $token . '|' . $timestamp, CSRF_SECRET_KEY);
    if (!hash_equals($expected_signature, $signature)) {
        error_log("security.php: Signature mismatch");
        return false;
    }
    
    // Verify token matches session
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        error_log("security.php: Token value mismatch with session");
        return false;
    }
    
    // Check timestamp (prevent replay attacks)
    if (time() - (int)$timestamp > $max_age) {
        error_log("security.php: Token expired (age: " . (time() - (int)$timestamp) . "s)");
        return false;
    }
    
    return true;
}

/**
 * Get hidden CSRF input field for forms
 * Usage: <?php echo csrfField(); ?>
 */
function csrfField() {
    $token = generateCSRFToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
}

/**
 * Verify CSRF and abort if invalid
 * Call at the beginning of POST handlers
 */
function requireCSRF() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!validateCSRFToken($token)) {
            http_response_code(403);
            die('Security Error: Invalid or expired security token. Please refresh the page and try again.');
        }
    }
}

// ============================================
// Rate Limiting (Brute Force Protection)
// ============================================

/**
 * Check if action is rate limited
 * @param string $action The action type (login, recharge, etc.)
 * @param int $max_attempts Maximum attempts allowed
 * @param int $window_seconds Time window in seconds
 * @return bool True if rate limited, false if allowed
 */
function isRateLimited($action, $max_attempts = 5, $window_seconds = 300) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    $key = 'rate_limit_' . $action;
    $now = time();
    
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['attempts' => 0, 'first_attempt' => $now];
    }
    
    $data = &$_SESSION[$key];
    
    // Reset if window expired
    if ($now - $data['first_attempt'] > $window_seconds) {
        $data = ['attempts' => 0, 'first_attempt' => $now];
    }
    
    // Check if limit exceeded
    if ($data['attempts'] >= $max_attempts) {
        return true;
    }
    
    return false;
}

/**
 * Increment rate limit counter
 */
function incrementRateLimit($action) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    $key = 'rate_limit_' . $action;
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['attempts' => 0, 'first_attempt' => time()];
    }
    $_SESSION[$key]['attempts']++;
}

/**
 * Reset rate limit after successful action
 */
function resetRateLimit($action) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    unset($_SESSION['rate_limit_' . $action]);
}

// ============================================
// Input Sanitization
// ============================================

/**
 * Sanitize string input (XSS prevention)
 */
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate and sanitize PIN/Voucher code
 */
function sanitizePIN($pin) {
    // Remove spaces and non-alphanumeric characters
    return preg_replace('/[^a-zA-Z0-9]/', '', $pin);
}

// ============================================
// Security Logging
// ============================================

/**
 * Log security-related events for audit trail
 * Only logs when DEBUG_MODE is enabled
 * 
 * @param string $event_type Event type (login_failed, login_success, recharge, etc.)
 * @param int|null $user_id User ID if applicable
 * @param string $details Additional details
 */
function logSecurityEvent($event_type, $user_id = null, $details = '') {
    // Only log if DEBUG_MODE is enabled
    if (!defined('DEBUG_MODE') || !DEBUG_MODE) {
        return;
    }
    
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'event' => $event_type,
        'user_id' => $user_id,
        'ip' => getVisitorIP(),
        'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 200) : 'Unknown',
        'details' => $details
    ];
    
    error_log("SECURITY_EVENT: " . json_encode($log_entry, JSON_UNESCAPED_UNICODE));
}
