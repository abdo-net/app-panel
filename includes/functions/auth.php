<?php
/**
 * Authentication Functions
 * Login and authentication logic - SAS Compatible
 */

require_once __DIR__ . '/../../config.php';

/**
 * Check if user has permission for auto-login (SAS Compatible)
 * Checks manager's ACL group for 'prm_ucp_auto_login' permission
 */
function checkAutoLoginPermission($user) {
    $db = get_db_connection();
    
    // Get user's parent (manager)
    $parent_id = $user['parent_id'] ?? 1;
    
    // Get manager's ACL group
    $stmtManager = $db->prepare("SELECT acl_group_id FROM sas_managers WHERE id = ? LIMIT 1");
    $stmtManager->execute([$parent_id]);
    $acl_group_id = $stmtManager->fetchColumn();
    
    if (!$acl_group_id) return true; // If no ACL, allow by default
    
    // Check if permission exists in group
    $stmtPerm = $db->prepare("SELECT COUNT(*) FROM sas_acl_group_items WHERE group_id = ? AND permission_id = 'prm_ucp_auto_login'");
    $stmtPerm->execute([$acl_group_id]);
    
    return $stmtPerm->fetchColumn() > 0;
}

/**
 * Check if auto-login requires password for sensitive operations
 */
function isAutoLoginPasswordRequired() {
    return getSettings('ucp_requires_password_auto_login') === '1';
}

/**
 * Attempt auto-login based on IP (SAS Compatible)
 */
function attemptAutoLogin() {
    $ip = getVisitorIP();
    if (!$ip) return ['status' => 'error', 'message' => 'No IP'];
    
    $db = get_db_connection();
    
    // Step 1: Find active session with this IP
    $stmt = $db->prepare("SELECT username FROM radacct WHERE framedipaddress = ? AND acctstoptime IS NULL LIMIT 1");
    $stmt->execute([$ip]);
    $rec = $stmt->fetch();
    
    if (!$rec) {
        return ['status' => 'fail', 'message' => 'unknown_user'];
    }
    
    // Step 2: Get user data
    $stmt2 = $db->prepare("SELECT * FROM sas_users WHERE username = ? LIMIT 1");
    $stmt2->execute([$rec['username']]);
    $user = $stmt2->fetch();
    
    if (!$user) {
        return ['status' => 'fail', 'message' => 'user_not_found'];
    }
    
    // Step 3: Check permission (SAS Compatible)
    if (!checkAutoLoginPermission($user)) {
        return ['status' => 'error', 'message' => 'auto_login_not_enabled', 'code' => -2];
    }
    
    // Step 4: Check if password required for sensitive ops
    $requires_password = isAutoLoginPasswordRequired();

    // Step 5: Set Remember Me Cookie (Persistent login from outside)
    setRememberCookie($user['id']);
    
    return [
        'status' => 'success', 
        'user' => $user,
        'auto_login' => true,
        'requires_password' => $requires_password
    ];
}

/**
 * Generate a secure signed remember-me cookie (No Database needed)
 */
function setRememberCookie($user_id) {
    $expire_days = 30;
    $expiration = time() + (86400 * $expire_days);
    
    // Use secret key from config
    $secret_key = defined('COOKIE_SECRET_KEY') ? COOKIE_SECRET_KEY : 'fallback_secret_key';
    
    // Create a signature to prevent tampering
    $signature = hash_hmac('sha256', $user_id . '|' . $expiration, $secret_key);
    
    // Cookie value includes user_id, expiration, and signature
    $cookie_value = bin2hex($user_id . '|' . $expiration . '|' . $signature);
    
    // Set cookie with secure options (PHP 7.2 compatible with SameSite)
    $expires = $expiration;
    $secure = defined('COOKIE_SECURE') ? COOKIE_SECURE : false;
    $httponly = defined('COOKIE_HTTPONLY') ? COOKIE_HTTPONLY : true;
    $samesite = 'Strict';
    
    // PHP 7.2 compatible SameSite workaround (works in 7.2, proper in 7.3+)
    if (PHP_VERSION_ID >= 70300) {
        // PHP 7.3+ supports array options
        setcookie('rm_session', $cookie_value, [
            'expires' => $expires,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => $httponly,
            'samesite' => $samesite
        ]);
    } else {
        // PHP 7.2: Use header directly for SameSite support
        $cookie_str = 'rm_session=' . $cookie_value;
        $cookie_str .= '; Expires=' . gmdate('D, d M Y H:i:s T', $expires);
        $cookie_str .= '; Path=/';
        $cookie_str .= '; SameSite=' . $samesite;
        if ($secure) $cookie_str .= '; Secure';
        if ($httponly) $cookie_str .= '; HttpOnly';
        header('Set-Cookie: ' . $cookie_str, false);
    }
}

/**
 * Verify signed cookie and log user in
 */
function verifyRememberCookie() {
    if (!isset($_COOKIE['rm_session'])) return false;
    
    try {
        $decoded = hex2bin($_COOKIE['rm_session']);
        $parts = explode('|', $decoded);
        if (count($parts) !== 3) return false;
        
        $user_id = $parts[0];
        $expiration = $parts[1];
        $signature = $parts[2];
        
        // Check if expired
        if (time() > $expiration) return false;
        
        // Verify signature
        $secret_key = defined('COOKIE_SECRET_KEY') ? COOKIE_SECRET_KEY : 'fallback_secret_key';
        $expected_signature = hash_hmac('sha256', $user_id . '|' . $expiration, $secret_key);
        
        if (hash_equals($expected_signature, $signature)) {
            $db = get_db_connection();
            $stmt = $db->prepare("SELECT * FROM sas_users WHERE id = ? LIMIT 1");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
            
            if ($user) {
                $_SESSION['user'] = $user;
                return true;
            }
        }
    } catch (Exception $e) {
        return false;
    }
    
    return false;
}

/**
 * Clear remember-me cookie on logout
 * Must use same options as setRememberCookie for proper clearing
 */
function clearRememberCookie() {
    // Clear cookie with matching options (PHP 7.2 compatible with SameSite)
    $expires = time() - 3600;
    $secure = defined('COOKIE_SECURE') ? COOKIE_SECURE : false;
    $httponly = defined('COOKIE_HTTPONLY') ? COOKIE_HTTPONLY : true;
    $samesite = 'Strict';
    
    if (PHP_VERSION_ID >= 70300) {
        setcookie('rm_session', '', [
            'expires' => $expires,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => $httponly,
            'samesite' => $samesite
        ]);
    } else {
        // PHP 7.2: Use header directly for SameSite support
        $cookie_str = 'rm_session=';
        $cookie_str .= '; Expires=' . gmdate('D, d M Y H:i:s T', $expires);
        $cookie_str .= '; Path=/';
        $cookie_str .= '; SameSite=' . $samesite;
        if ($secure) $cookie_str .= '; Secure';
        if ($httponly) $cookie_str .= '; HttpOnly';
        header('Set-Cookie: ' . $cookie_str, false);
    }
    
    // Also unset the cookie from the current request
    unset($_COOKIE['rm_session']);
}

/**
 * Attempt manual login with username/password
 * SECURITY: Uses constant-time comparison to prevent timing attacks
 */
function attemptManualLogin($username, $password) {
    if (empty($username) || empty($password)) return ['status' => 'error'];
    
    $db = get_db_connection();
    
    // Step 1: Get user data (including hashed portal password) and Radius password
    $stmt = $db->prepare("SELECT u.*, r.value as radius_password 
                         FROM sas_users u 
                         LEFT JOIN radcheck r ON u.username = r.username AND r.attribute = 'Cleartext-Password'
                         WHERE (u.username = ? OR u.phone = ?) AND u.deleted_at IS NULL LIMIT 1");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    
    if (!$user) {
        return ['status' => 'error', 'message' => 'user_not_found'];
    }

    $valid = false;
    $auth_method = 'portal';

    // Step 2: Try Portal Hashed Password First (Bcrypt)
    if (!empty($user['password']) && password_verify($password, $user['password'])) {
        $valid = true;
    } 
    // Step 3: Fallback to Radius password if not using separate portal password
    else if ((int)$user['use_separate_portal_password'] === 0 && !empty($user['radius_password'])) {
        if (hash_equals($user['radius_password'], $password)) {
            $valid = true;
            $auth_method = 'radius';
            
            // Self-healing: Update the portal hash to match the new Radius password
            try {
                $new_hash = password_hash($password, PASSWORD_DEFAULT);
                $update_stmt = $db->prepare("UPDATE sas_users SET password = ? WHERE id = ?");
                $update_stmt->execute([$new_hash, $user['id']]);
                // Also update the object in memory
                $user['password'] = $new_hash;
            } catch (Exception $e) {
                // Ignore update errors during login
            }
        }
    }

    // Step 4: Return result
    if ($valid) {
        // Clean up sensitive data before returning
        unset($user['radius_password']);
        setRememberCookie($user['id']);
        return [
            'status' => 'success', 
            'user' => $user, 
            'auth_method' => $auth_method,
            'auto_login' => false
        ];
    }
    
    return ['status' => 'error', 'message' => 'invalid_credentials'];
}

