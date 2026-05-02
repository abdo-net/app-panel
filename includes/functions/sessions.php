<?php
/**
 * Session Functions
 * User sessions, online status, and usage data
 */

require_once __DIR__ . '/../../config.php';

/**
 * Check if user is currently online
 */
function isUserOnline($username) {
    $db = get_db_connection();
    $stmt = $db->prepare("SELECT COUNT(*) FROM radacct WHERE username = ? AND acctstoptime IS NULL");
    $stmt->execute([$username]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Request user disconnect
 */
function disconnectUser($username, $user_id = null, $manager_id = 0) {
    $db = get_db_connection();
    try {
        // Try with all columns first
        $stmt = $db->prepare("INSERT INTO sas_users_disconnect (user_id, username, created_by, created_at) VALUES (?, ?, ?, NOW())");
        return $stmt->execute([$user_id, $username, $manager_id]);
    } catch (Exception $e) {
        try {
            // Fallback: try with just username
            $stmt = $db->prepare("INSERT INTO sas_users_disconnect (username, created_by, created_at) VALUES (?, ?, NOW())");
            return $stmt->execute([$username, $manager_id]);
        } catch (Exception $e2) {
            // Silently fail - disconnect request is not critical
            return false;
        }
    }
}

/**
 * Get user session history
 */
function getUserSessions($username) {
    $db = get_db_connection();
    $stmt = $db->prepare("SELECT r.radacctid, r.acctstarttime, r.acctstoptime, r.framedipaddress, r.acctoutputoctets, r.acctinputoctets, r.callingstationid, r.acctterminatecause, r.nasipaddress, r.profile_id, p.name as profile_name 
                         FROM radacct r 
                         LEFT JOIN sas_profiles p ON r.profile_id = p.id
                         WHERE r.username = ? ORDER BY r.acctstarttime DESC LIMIT 100");
    $stmt->execute([$username]);
    return $stmt->fetchAll();
}

/**
 * Get grouped session history: Month -> Day -> Sessions
 */
function getGroupedSessions($username) {
    $db = get_db_connection();
    // Fetch last 1000 sessions to have enough data for grouping
    $stmt = $db->prepare("SELECT r.radacctid, r.acctstarttime, r.acctstoptime, r.framedipaddress, r.acctoutputoctets, r.acctinputoctets, r.callingstationid, r.acctterminatecause, r.nasipaddress, r.profile_id, p.name as profile_name 
                         FROM radacct r 
                         LEFT JOIN sas_profiles p ON r.profile_id = p.id
                         WHERE r.username = ? ORDER BY r.acctstarttime DESC LIMIT 1000");
    $stmt->execute([$username]);
    $sessions = $stmt->fetchAll();

    $grouped = [];
    foreach ($sessions as $s) {
        $startTime = strtotime($s['acctstarttime']);
        // Use Stop Time for grouping if available, otherwise use Start Time (or 'Active')
        $groupTime = $s['acctstoptime'] ? strtotime($s['acctstoptime']) : $startTime;
        
        $monthKey = date('Y-m', $groupTime);
        $dayKey = date('Y-m-d', $groupTime);
        $usage = (double)($s['acctoutputoctets'] + $s['acctinputoctets']);

        if (!isset($grouped[$monthKey])) {
            $grouped[$monthKey] = [
                'label' => __ (date('F', $startTime)) . ' ' . date('Y', $startTime),
                'usage' => 0,
                'days' => []
            ];
        }

        if (!isset($grouped[$monthKey]['days'][$dayKey])) {
            $grouped[$monthKey]['days'][$dayKey] = [
                'label' => date('l, d M', $startTime),
                'usage' => 0,
                'sessions' => []
            ];
        }

        $grouped[$monthKey]['usage'] += $usage;
        $grouped[$monthKey]['days'][$dayKey]['usage'] += $usage;
        $grouped[$monthKey]['days'][$dayKey]['sessions'][] = $s;
    }

    return $grouped;
}

/**
 * Get usage chart data (daily or monthly)
 */
function getUsageChartData($user_id, $type = 'daily', $limit = 30) {
    $db = get_db_connection();
    $limit = (int)$limit;
    
    if ($type === 'monthly') {
        $stmt = $db->prepare("SELECT DATE_FORMAT(date, '%Y-%m') as day, SUM(rx_accounted) as rx, SUM(tx_accounted) as tx 
                             FROM sas_user_traffic WHERE user_id = ? GROUP BY DATE_FORMAT(date, '%Y-%m') ORDER BY day DESC LIMIT ?");
    } else {
        $stmt = $db->prepare("SELECT DATE(date) as day, SUM(rx_accounted) as rx, SUM(tx_accounted) as tx 
                             FROM sas_user_traffic WHERE user_id = ? GROUP BY DATE(date) ORDER BY DATE(date) DESC LIMIT ?");
    }
    
    $stmt->execute([$user_id, $limit]);
    return array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Get hourly usage data for a specific day
 */
function getHourlyUsageData($user_id, $date) {
    $db = get_db_connection();
    $stmt = $db->prepare("SELECT HOUR(date) as hr, SUM(rx_accounted) as rx, SUM(tx_accounted) as tx 
                         FROM sas_user_traffic WHERE user_id = ? AND DATE(date) = ? 
                         GROUP BY HOUR(date) ORDER BY HOUR(date) ASC");
    $stmt->execute([$user_id, $date]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
