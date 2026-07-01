<?php
/**
 * Bootstrap - Load all function modules
 * This file loads all function modules in the correct order
 */

// Load configuration
require_once __DIR__ . '/../config.php';

// ============================================
// Language / Localization System
// ============================================

// Start session early for language preference
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load security headers (must be before any output)
require_once __DIR__ . '/security_headers.php';

// Handle language switch request
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'])) {
    $_SESSION['lang'] = $_GET['lang'];
}

// Get current language (default: Arabic)
$GLOBALS['current_lang'] = $_SESSION['lang'] ?? 'ar';

// Load language file
$lang_file = __DIR__ . '/languages/' . $GLOBALS['current_lang'] . '.php';
if (file_exists($lang_file)) {
    $GLOBALS['lang'] = require $lang_file;
} else {
    $GLOBALS['lang'] = require __DIR__ . '/languages/ar.php'; // Fallback to Arabic
}

/**
 * Translation helper function
 * Usage: __('key') or __('key', 'default value')
 */
function __($key, $default = null) {
    return $GLOBALS['lang'][$key] ?? ($default ?? $key);
}

/**
 * Get current language code
 */
function getCurrentLang() {
    return $GLOBALS['current_lang'];
}

/**
 * Check if current language is RTL
 */
function isRTL() {
    return $GLOBALS['current_lang'] === 'ar';
}

// ============================================
// Load Modules in dependency order
// ============================================
require_once __DIR__ . '/functions/helpers.php';   // Must be first (no dependencies)
require_once __DIR__ . '/functions/security.php';  // Security (CSRF, Rate Limiting)
require_once __DIR__ . '/functions/billing.php';   // getUserBalance needed by others
require_once __DIR__ . '/functions/sessions.php';  // disconnectUser needed by services
require_once __DIR__ . '/functions/user.php';      // Depends on helpers, billing
require_once __DIR__ . '/functions/services.php';  // Depends on all above
require_once __DIR__ . '/functions/auth.php';      // Depends on helpers, security

