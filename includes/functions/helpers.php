<?php
/**
 * Helper Functions
 * Utility functions used across the application
 */

require_once __DIR__ . '/../../config.php';

/**
 * Get setting value from database
 */
function getSettings($key) {
    $db = get_db_connection();
    $stmt = $db->prepare("SELECT value FROM sas_settings WHERE `key` = ? LIMIT 1");
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row ? $row['value'] : null;
}

/**
 * Get currency symbol from settings
 */
function getCurrency() {
    $sym = getSettings('gnrl_currency');
    return $sym ? $sym : 'EGP';
}

/**
 * Get visitor IP address (Handles proxy/load balancer)
 * SECURITY: Only trusts X-Forwarded-For from configured trusted proxies
 */
function getVisitorIP() {
    // SECURITY: Define trusted proxy IPs (add your load balancer/proxy IPs here)
    // For local development, 127.0.0.1 and ::1 are common
    $trusted_proxies = defined('TRUSTED_PROXIES') ? TRUSTED_PROXIES : ['127.0.0.1', '::1'];
    
    // Get the direct connection IP
    $remote_addr = isset($_SERVER["REMOTE_ADDR"]) ? $_SERVER["REMOTE_ADDR"] : '';
    
    // Only trust X-Forwarded-For if request comes from a trusted proxy
    if (in_array($remote_addr, $trusted_proxies, true)) {
        // Check X-Forwarded-For header
        if (!empty($_SERVER["HTTP_X_FORWARDED_FOR"])) {
            $ips = explode(',', $_SERVER["HTTP_X_FORWARDED_FOR"]);
            $client_ip = trim($ips[0]);
            // Validate it's a proper IP address
            if (filter_var($client_ip, FILTER_VALIDATE_IP)) {
                return $client_ip;
            }
        }
        // Check HTTP_CLIENT_IP as fallback
        if (!empty($_SERVER["HTTP_CLIENT_IP"])) {
            $client_ip = $_SERVER["HTTP_CLIENT_IP"];
            if (filter_var($client_ip, FILTER_VALIDATE_IP)) {
                return $client_ip;
            }
        }
    }
    
    // Default: Return the direct connection IP (cannot be spoofed)
    return $remote_addr;
}

/**
 * Format bytes to human readable
 */
function formatBytes($bytes, $precision = 2) {
    $bytes = (float)$bytes;
    if ($bytes <= 0) return '0 B';
    $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    $pow = min(floor(log($bytes, 1024)), count($units) - 1);
    return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
}

/**
 * Format seconds to human readable uptime
 */
function formatUptime($seconds) {
    if ($seconds <= 0) return '00:00:00';
    
    $days = floor($seconds / 86400);
    $hours = floor(($seconds % 86400) / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $secs = $seconds % 60;
    
    if ($days > 0) {
        return sprintf("%dd %02d:%02d:%02d", $days, $hours, $minutes, $secs);
    }
    return sprintf("%02d:%02d:%02d", $hours, $minutes, $secs);
}

/**
 * Generate SAS-standard Invoice Number: YEAR-MANAGERID-SEQUENCE
 */
function generateInvoiceNumber($manager_id = 0) {
    $db = get_db_connection();
    $year = date('Y');
    $stmt = $db->query("SELECT invoice_number FROM sas_users_invoices ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    $seq = 1;
    if ($last) {
        $parts = explode('-', $last);
        if (count($parts) >= 3) {
            $seq = (int)$parts[2] + 1;
        }
    }
    return $year . '-' . $manager_id . '-' . $seq;
}

/**
 * Generate SAS-standard Receipt Number: YEAR-MANAGERID-SEQUENCE
 */
function generateReceiptNumber($manager_id = 0) {
    $db = get_db_connection();
    $year = date('Y');
    $stmt = $db->query("SELECT receipt_number FROM sas_users_receipts ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    $seq = 1;
    if ($last) {
        $parts = explode('-', $last);
        if (count($parts) >= 3) {
            $seq = (int)$parts[2] + 1;
        }
    }
    return $year . '-' . $manager_id . '-' . $seq;
}
