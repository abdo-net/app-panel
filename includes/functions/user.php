<?php
/**
 * User Functions
 * User data and profile management
 */

require_once __DIR__ . '/../../config.php';

/**
 * Get comprehensive user statistics
 */
function getUserStats($user_id) {
    $db = get_db_connection();

    $stmt = $db->prepare("
        SELECT u.*, p.name as profile_name, p.limit_traffic, p.limit_download, p.limit_upload, p.limit_uptime, p.traffic_amount, p.description as profile_desc
        FROM sas_users u 
        LEFT JOIN sas_profiles p ON u.profile_id = p.id 
        WHERE u.id = ? 
        LIMIT 1
    ");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if (!$user) return null;

    $expiration = strtotime($user['expiration']);
    $remaining_seconds = max(0, $expiration - time());
    $remaining_days = floor($remaining_seconds / 86400);

    $stmtQuota = $db->prepare("SELECT SUM(rx_mbytes) as rx_m, SUM(tx_mbytes) as tx_m, SUM(rxtx_mbytes) as rxtx_m, SUM(uptime) as uptime_s FROM sas_quota WHERE user_id = ? AND effective_date <= NOW()");
    $stmtQuota->execute([$user_id]);
    $quota = $stmtQuota->fetch();

    $q_rxtx = (double)($quota['rxtx_m'] ?? 0) * 1048576;
    $q_rx   = (double)($quota['rx_m']   ?? 0) * 1048576;
    $q_uptime = (int)($quota['uptime_s'] ?? 0);

    $stmtT = $db->prepare("SELECT SUM(rx_accounted) as rx_c, SUM(tx_accounted) as tx_c, SUM(uptime) as uptime_c FROM sas_user_traffic WHERE user_id = ?");
    $stmtT->execute([$user_id]);
    $c = $stmtT->fetch();
    
    $stmtF = $db->prepare("SELECT SUM(rx) as rx_f, SUM(tx) as tx_f FROM sas_special_traffic WHERE user_id = ?");
    $stmtF->execute([$user_id]);
    $f = $stmtF->fetch();

    $cons_rxtx = (double)($c['rx_c'] ?? 0) + (double)($c['tx_c'] ?? 0);
    $free_rxtx = (double)($f['rx_f'] ?? 0) + (double)($f['tx_f'] ?? 0);
    $cons_uptime = (int)($c['uptime_c'] ?? 0);

    $rem_bytes = 0; $total_bytes = 0;
    if ($user['limit_traffic'] == 1) {
        $rem_bytes = $q_rxtx - $cons_rxtx + $free_rxtx;
        $total_bytes = (double)$user['traffic_amount'] * 1048576;
    } elseif ($user['limit_download'] == 1) {
        $rem_bytes = $q_rx - (double)($c['rx_c'] ?? 0) + (double)($f['rx_f'] ?? 0);
        $total_bytes = (double)($user['download_amount'] ?? 0) * 1048576;
    }

    // Calculate Remaining Uptime
    $rem_uptime = 0;
    if ($user['limit_uptime'] == 1) {
        $rem_uptime = max(0, $q_uptime - $cons_uptime);
    }

    // Fetch Debts (SAS Loans)
    $stmtDebt = $db->prepare("SELECT SUM(rx_mb) as rx, SUM(tx_mb) as tx, SUM(rxtx_mb) as rxtx, SUM(days) as days FROM sas_users_debts WHERE user_id = ? AND deleted_at IS NULL");
    $stmtDebt->execute([$user_id]);
    $debt = $stmtDebt->fetch();

    $percent = ($total_bytes > 0) ? round((max(0, $rem_bytes) / $total_bytes) * 100) : 100;

    // Account Status Logic
    $is_disabled = (isset($user['enabled']) && $user['enabled'] == 0);
    $is_expired = (strtotime($user['expiration'] ?? '') <= time());
    $is_quota_finished = (($user['limit_traffic'] == 1 || $user['limit_download'] == 1) && $rem_bytes <= 0);
    
    if ($is_disabled) {
        $status_label = __('status_stopped');
        $status_color = '#ef4444'; // Red
    } else if ($is_expired) {
        $status_label = __('status_expired');
        $status_color = '#f59e0b'; // Orange
    } else if ($is_quota_finished) {
        $status_label = __('status_quota_finished');
        $status_color = '#ef4444'; // Red
    } else {
        $status_label = __('status_active');
        $status_color = '#10b981'; // Green
    }

    return [
        'id' => $user['id'],
        'username' => $user['username'],
        'fullname' => trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? '')),
        'email' => $user['email'] ?? 'N/A',
        'phone' => $user['phone'] ?? 'N/A',
        'address' => $user['address'] ?? 'N/A',
        'company' => $user['company'] ?? 'N/A',
        'balance' => getUserBalance($user_id),
        'loan_balance' => (double)($user['loan_balance'] ?? 0) * -1,
        'debt' => [
            'traffic' => (double)($debt['rxtx'] ?? 0),
            'days' => (int)($debt['days'] ?? 0)
        ],
        'contract_id' => $user['contract_id'] ?? 'N/A',
        'static_ip' => $user['static_ip'] ?? 'N/A',
        'auto_renew' => $user['auto_renew'] == 1,
        'profile_id' => $user['profile_id'],
        'profile_name' => $user['profile_name'],
        'profile_desc' => $user['profile_desc'] ?? '',
        'expiration' => $user['expiration'],
        'remaining_days' => $remaining_days,
        'remaining_traffic' => formatBytes(max(0, $rem_bytes)),
        'total_traffic' => formatBytes($total_bytes),
        'remaining_traffic_bytes' => $rem_bytes,
        'total_traffic_bytes' => $total_bytes,
        'consumed_traffic' => formatBytes(max(0, $total_bytes - $rem_bytes)),
        'remaining_uptime' => $rem_uptime,
        'remaining_uptime_fmt' => formatUptime($rem_uptime),
        'traffic_percent' => min(100, $percent),
        'currency' => getCurrency(),
        'status_label' => $status_label,
        'status_color' => $status_color,
        'online' => isUserOnline($user['username'])
    ];
}

/**
 * Get Activation Page Information
 */
function getActivationInfo($user_id) {
    $db = get_db_connection();
    
    $stmt = $db->prepare("
        SELECT u.*, p.name as profile_name, p.description as profile_desc, 
               p.price, p.vat, p.expiration_amount, p.expiration_unit, p.traffic_amount
        FROM sas_users u 
        JOIN sas_profiles p ON u.profile_id = p.id 
        WHERE u.id = ? LIMIT 1
    ");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        return [
            'profile_name' => 'N/A',
            'profile_desc' => '',
            'is_expired' => true,
            'expiration' => 'N/A',
            'price' => 0,
            'balance' => 0,
            'can_activate' => false
        ];
    }
    
    $price = (double)($user['price'] ?? 0);
    $vat = (double)($user['vat'] ?? 0);
    $final_price = $price + ($price * $vat);
    $balance = getUserBalance($user_id);
    $is_expired = strtotime($user['expiration'] ?? '') <= time();
    
    return [
        'profile_name' => $user['profile_name'] ?? 'N/A',
        'profile_desc' => $user['profile_desc'] ?? '',
        'is_expired' => $is_expired,
        'expiration' => $user['expiration'] ?? 'N/A',
        'price' => $final_price,
        'balance' => $balance,
        'can_activate' => $balance >= $final_price
    ];
}

/**
 * Update user profile data
 */
function updateUserData($user_id, $data) {
    if (!$user_id || empty($data)) return null;

    $db = get_db_connection();
    try {
        $db->beginTransaction();

        $sql = "UPDATE sas_users SET email = ?, phone = ?, company = ?, address = ? WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $data['email'] ?? '',
            $data['phone'] ?? '',
            $data['company'] ?? '',
            $data['address'] ?? '',
            $user_id
        ]);

        if (!empty($data['password'])) {
            $password = $data['password'];
            
            // 1. Update Portal Password in Database (Hashed for User Login)
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmtSas = $db->prepare("UPDATE sas_users SET password = ?, use_separate_portal_password = 1 WHERE id = ?");
            $stmtSas->execute([$hashed, $user_id]);

            // 2. Store Encrypted Password in JSON for Admin View (Reversible)
            // We need the username to store it
            $stmtUser = $db->prepare("SELECT username FROM sas_users WHERE id = ? LIMIT 1");
            $stmtUser->execute([$user_id]);
            $username = $stmtUser->fetchColumn();

            if ($username) {
                require_once __DIR__ . '/../../panel/includes/user_modules/password_store.php';
                PortalPasswordStore::store($username, $password);
            }
        }

        $db->commit();
        return ['status' => 'success', 'message' => 'تم تحديث البيانات بنجاح.'];
    } catch (Exception $e) {
        $db->rollBack();
        return ['status' => 'error', 'message' => 'فشل تحديث البيانات: ' . $e->getMessage()];
    }
}

/**
 * Get Traffic Data for Chart (daily/monthly)
 */
function getTrafficData($user_id, $type = 'daily') {
    $db = get_db_connection();
    $labels = [];
    $data = [];
    
    if ($type == 'daily') {
        // Last 7 days
        $stmt = $db->prepare("
            SELECT DATE(date) as day, SUM(rx_accounted + tx_accounted) as total
            FROM sas_user_traffic 
            WHERE user_id = ? AND date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(date) ORDER BY day
        ");
        $stmt->execute([$user_id]);
        $rows = $stmt->fetchAll();
        foreach ($rows as $r) {
            $labels[] = date('D', strtotime($r['day']));
            $data[] = round(($r['total'] ?? 0) / 1048576, 2); // MB
        }
    } else {
        // Last 12 months
        $stmt = $db->prepare("
            SELECT MONTH(date) as month, SUM(rx_accounted + tx_accounted) as total
            FROM sas_user_traffic 
            WHERE user_id = ? AND YEAR(date) = YEAR(NOW())
            GROUP BY MONTH(date) ORDER BY month
        ");
        $stmt->execute([$user_id]);
        $rows = $stmt->fetchAll();
        $months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        foreach ($rows as $r) {
            $labels[] = $months[$r['month'] - 1];
            $data[] = round(($r['total'] ?? 0) / 1073741824, 2); // GB
        }
    }
    
    return ['labels' => $labels, 'data' => $data];
}

/**
 * Get linked accounts sharing the same phone number
 */
function getLinkedAccounts($current_id, $phone) {
    if (!$phone || $phone == 'N/A' || empty($phone)) return [];
    
    $db = get_db_connection();
    $stmt = $db->prepare("
        SELECT id, username, firstname, lastname, email, phone 
        FROM sas_users 
        WHERE phone = ? AND id != ? AND deleted_at IS NULL
        ORDER BY firstname ASC
    ");
    $stmt->execute([$phone, $current_id]);
    
    return $stmt->fetchAll();
}
