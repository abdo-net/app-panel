<?php
/**
 * Web Push Encryption Helper - SAS PANEL
 * Adapted for SAS project using PDO.
 */

require_once dirname(__FILE__) . '/../config.php';

/**
 * Check if a specific notification rule is enabled
 */
function isPushRuleEnabled($key) {
    if (empty($key)) return true;
    
    try {
        $db = get_db_connection();
        $stmt = $db->prepare("SELECT is_enabled FROM sas_push_rules WHERE rule_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        
        if ($row) {
            return (int)$row['is_enabled'] === 1;
        }
    } catch (PDOException $e) {
        error_log("Push Helper Error: " . $e->getMessage());
    }
    
    $internal = ['vapid_keys', 'engine_heartbeat', 'push_icon', 'push_badge'];
    if (in_array($key, $internal)) return true;

    return true;
}

/**
 * Cleanup notifications older than 1 hour
 */
function cleanupOldNotifications() {
    try {
        $db = get_db_connection();
        $stmt = $db->prepare("DELETE FROM sas_push_pending WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        return $stmt->execute();
    } catch (PDOException $e) {
        error_log("Push Cleanup Error: " . $e->getMessage());
        return false;
    }
}

/**
 * VAPID Signing using OpenSSL CLI (Compatible with Windows/Linux)
 */
function createVapidHeader($endpoint) {
    require_once dirname(__FILE__) . '/keys.php';
    $keys = getVapidKeys();
    if (!$keys || empty($keys['privateKey'])) return [];

    $parse = parse_url($endpoint);
    $audience = $parse['scheme'] . '://' . $parse['host'];
    
    $header_arr = ['alg' => 'ES256', 'typ' => 'JWT'];
    $claims_arr = [
        'aud' => $audience,
        'iat' => time() - 30,
        'exp' => time() + 300,
        'sub' => 'mailto:admin@' . ($_SERVER['HTTP_HOST'] ?? 'sas-push.com')
    ];

    $header = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode(json_encode($header_arr)));
    $claims = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode(json_encode($claims_arr)));
    $jwt_input = $header . '.' . $claims;
    
    // Native PHP OpenSSL Signing
    $jwt_payload = $header . '.' . $claims;
    
    $private_key_resource = openssl_pkey_get_private($keys['privateKey']);
    if (!$private_key_resource) {
        error_log("Push: Failed to load private key for signing.");
        return [];
    }

    if (!openssl_sign($jwt_payload, $der_signature, $private_key_resource, OPENSSL_ALGO_SHA256)) {
        error_log("Push: Native OpenSSL Signing Failed.");
        return [];
    }
    
    $raw_sig = derToRawSignature($der_signature);
    $signature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($raw_sig));
    
    $jwt = $jwt_payload . '.' . $signature;
    return [
        'Authorization: vapid t=' . $jwt . ', k=' . $keys['publicKey']
    ];
}

function derToRawSignature($der) {
    $offset = 0;
    if (ord($der[$offset++]) !== 0x30) return $der;
    $offset++; 
    if (ord($der[$offset++]) !== 0x02) return $der;
    $lenR = ord($der[$offset++]);
    $R = substr($der, $offset, $lenR);
    $offset += $lenR;
    if (ord($der[$offset++]) !== 0x02) return $der;
    $lenS = ord($der[$offset++]);
    $S = substr($der, $offset, $lenS);
    $R = ltrim($R, "\x00");
    $S = ltrim($S, "\x00");
    return str_pad($R, 32, "\x00", STR_PAD_LEFT) . str_pad($S, 32, "\x00", STR_PAD_LEFT);
}

/**
 * Execute Push via CURL
 */
function executePushRequest($subscription) {
    if (!$subscription || !isset($subscription['endpoint'])) {
        error_log("Push Error: Invalid subscription object");
        return false;
    }
    $endpoint = $subscription['endpoint'];
    
    // Validate endpoint
    if (empty($endpoint) || !filter_var($endpoint, FILTER_VALIDATE_URL)) {
        error_log("Push Error: Invalid endpoint URL: $endpoint");
        return false;
    }
    
    // TTL: 1 day to ensure delivery to offline devices
    $headers = [
        'Content-Type: application/octet-stream',
        'Content-Length: 0', 
        'TTL: 86400', 
        'Urgency: high',
        'Topic: sas-notification'
    ];
    
    $vapid_headers = createVapidHeader($endpoint);
    if (empty($vapid_headers)) {
        error_log("Push Error: Failed to create VAPID headers for endpoint: " . substr($endpoint, 0, 50));
        return false;
    }

    $headers = array_merge($headers, $vapid_headers);
    
    // Add Crypto-Key header for older browsers
    $keys = getVapidKeys();
    if (!empty($keys['publicKey'])) {
        $headers[] = 'Crypto-Key: p256ecdsa=' . $keys['publicKey'];
    }
    
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, "");
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    $curl_errno = curl_errno($ch);
    curl_close($ch);
    
    $success = ($httpCode == 201 || $httpCode == 200 || $httpCode == 202);
    
    // Log all attempts for debugging
    $logMsg = "Push Request: HTTP $httpCode | ";
    $logMsg .= $success ? "SUCCESS" : "FAILED";
    $logMsg .= " | User: " . ($subscription['username'] ?? 'N/A');
    $logMsg .= " | Endpoint: " . substr($endpoint, 0, 60) . "...";
    if (!$success) {
        $logMsg .= " | CURL Error ($curl_errno): $curl_error";
        $logMsg .= " | Response: " . substr($response, 0, 200);
    }
    error_log($logMsg);
    
    // Handle stale subscriptions
    if ($httpCode == 410 || $httpCode == 404) {
        error_log("Push: Removing stale subscription ID: " . ($subscription['id'] ?? 'unknown'));
        try {
            $db = get_db_connection();
            $stmt = $db->prepare("DELETE FROM sas_push_subscriptions WHERE id = ?");
            $stmt->execute([$subscription['id']]);
            $stmt2 = $db->prepare("DELETE FROM sas_push_pending WHERE endpoint_hash = ?");
            $stmt2->execute([md5($endpoint)]);
        } catch (PDOException $e) {
            error_log("Push: Failed to cleanup stale subscription: " . $e->getMessage());
        }
    }
    
    return $success;
}

/**
 * Queue a notification (Internal - Specific Endpoint)
 */
function queuePushNotification($username, $endpoint, $title, $body, $url) {
    if (!$endpoint) return false;
    try {
        $db = get_db_connection();
        $endpoint_hash = md5($endpoint);
        $stmtPend = $db->prepare("INSERT INTO sas_push_pending (username, endpoint_hash, title, body, url, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        return $stmtPend->execute([$username, $endpoint_hash, $title, $body, $url]);
    } catch (PDOException $e) {
        error_log("Push Queue Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Queue a notification (User-wide)
 */
function sas_push_queue_notification($username, $title, $body, $url) {
    try {
        $db = get_db_connection();
        
        // 1. Get all active subscriptions for this user
        $stmt = $db->prepare("SELECT endpoint FROM sas_push_subscriptions WHERE username = ?");
        $stmt->execute([$username]);
        $endpoints = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($endpoints)) return false;

        $success = false;
        foreach ($endpoints as $endpoint) {
            if (queuePushNotification($username, $endpoint, $title, $body, $url)) {
                $success = true;
            }
        }
        return $success;
    } catch (PDOException $e) {
        error_log("Push User Context Queue Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Send immediate push to all devices of a user
 */
function sendImmediatePush($username, $title, $body, $url = 'index.php?tab=home', $rule_key = null) {
    if ($rule_key !== null && !isPushRuleEnabled($rule_key)) return 0;

    try {
        $db = get_db_connection();
        $stmt = $db->prepare("SELECT * FROM sas_push_subscriptions WHERE LOWER(username) = LOWER(?)");
        $stmt->execute([trim($username)]);
        
        $count = 0;
        while ($sub = $stmt->fetch()) {
            queuePushNotification($username, $sub['endpoint'], $title, $body, $url);
            if (executePushRequest($sub)) {
                $count++;
            }
        }
        return $count;
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Log a notification to history (sas_push_logs)
 */
function logPushNotification($username, $title, $body, $url = 'index.php?tab=home') {
    try {
        $db = get_db_connection();
        $stmt = $db->prepare("INSERT INTO sas_push_logs (username, title, body, url, created_at) VALUES (?, ?, ?, ?, NOW())");
        return $stmt->execute([$username, $title, $body, $url]);
    } catch (PDOException $e) {
        error_log("Push Log Error: " . $e->getMessage());
        return false;
    }
}
