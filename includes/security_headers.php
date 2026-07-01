<?php
/**
 * Security Headers
 * Add essential HTTP security headers to prevent common attacks
 * Compatible with PHP 7.2+
 */

// Prevent Clickjacking - Blocks site from being embedded in iframes
header('X-Frame-Options: DENY');

// Prevent MIME type sniffing
header('X-Content-Type-Options: nosniff');

// Enable XSS filter in older browsers
header('X-XSS-Protection: 1; mode=block');

// Referrer Policy - Limit referrer information
header('Referrer-Policy: strict-origin-when-cross-origin');

// Permissions Policy - Disable unnecessary features
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

// Content Security Policy - Restrict resource loading
// Note: 'unsafe-inline' needed for inline styles/scripts, adjust as needed
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self' https://cdn.jsdelivr.net;");

// If HTTPS is enabled, add HSTS header
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    // Strict Transport Security - Force HTTPS for 1 year
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Prevent caching of sensitive pages when user is logged in
if (isset($_SESSION['user'])) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
}
