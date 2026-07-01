<?php
/**
 * Push Notification Engine - SAS PANEL
 * Autonomous scanner for SAS (PDO Compatible).
 */

require_once dirname(__FILE__) . '/../config.php';
require_once dirname(__FILE__) . '/../includes/functions/helpers.php';
require_once dirname(__FILE__) . '/../includes/functions/user.php';
require_once dirname(__FILE__) . '/helper.php';

$is_cli = (php_sapi_name() === 'cli');

// 0. Debugging & Error Reporting (Helpful for browser runs)
if (!$is_cli) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    echo "<pre><h3>جاري تشغيل محرك التنبيهات (PHP Push Engine)...</h3>";
    echo "الحالة: جاري التحقق من الملفات والاتصال بـ Database...\n";
    ob_flush(); flush();
}

// Anti-Collision Lock
$lock_file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "sas_push_engine.lock";
$fp = fopen($lock_file, "w+");
$force = (isset($_GET['force']) && $_GET['force'] == 1);

if (!$force && !flock($fp, LOCK_EX | LOCK_NB)) {
    die("Engine is already running.");
}
fwrite($fp, getmypid());

try {
    $db = get_db_connection();
    
    // Heartbeat
    $stmtH = $db->prepare("INSERT INTO sas_push_rules (rule_key, is_enabled, msg_title, msg_body) 
                          VALUES ('engine_heartbeat', 1, 'Engine Status', ?) 
                          ON DUPLICATE KEY UPDATE msg_body = VALUES(msg_body)");
    $stmtH->execute([time()]);
    
    // Auto-Cleanup Stale Subscriptions (Not seen > 60 days)
    $db->exec("DELETE FROM sas_push_subscriptions WHERE created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)");

} catch (PDOException $e) {
    die("DB Error: " . $e->getMessage());
}

/**
 * Scan SAS users for warnings (Data/Expiry)
 */
function scanAndNotify() {
    try {
        $db = get_db_connection();
        
        $rules = [];
        $resRules = $db->query("SELECT * FROM sas_push_rules");
        while ($r = $resRules->fetch()) {
            $rules[$r['rule_key']] = $r;
        }

        $stmtSubs = $db->query("
            SELECT s.*, u.id as user_id 
            FROM sas_push_subscriptions s 
            JOIN sas_users u ON s.username = u.username 
            GROUP BY s.endpoint
        ");

        $count = 0;
        while ($sub = $stmtSubs->fetch()) {
            $username = $sub['username'];
            $stats = getUserStats($sub['user_id']);
            if (!$stats) continue;

            $msg = null;
            $title = "";
            $url = 'index.php?tab=home';

            // 1. Data Logic
            $rule_data = $rules['low_data_warning'] ?? null;
            if ($rule_data && $rule_data['is_enabled']) {
                $threshold = (int)$rule_data['threshold'];
                if ($stats['traffic_percent'] <= $threshold && $stats['total_traffic_bytes'] > 0) {
                    $title = $rule_data['msg_title'];
                    $msg = str_replace('{percent}', $stats['traffic_percent'], $rule_data['msg_body']);
                }
            }

            // 2. Expiry Logic
            $rule_exp = $rules['expiry_warning'] ?? null;
            if ($rule_exp && $rule_exp['is_enabled']) {
                $threshold = (int)$rule_exp['threshold'];
                if ($stats['remaining_days'] <= $threshold && $stats['expiration'] != 'N/A') {
                    // Only override if data warning isn't already set, or if expiry is more critical
                    if (!$msg || $stats['remaining_days'] <= 1) {
                        $title = $rule_exp['msg_title'];
                        $msg = str_replace('{days}', $stats['remaining_days'], $rule_exp['msg_body']);
                    }
                }
            }

            if ($msg) {
                $rule_key = (isset($stats['remaining_days']) && $stats['remaining_days'] <= ($rules['expiry_warning']['threshold'] ?? 3)) ? 'warning_expiry' : 'warning_data';
                $cooldown = ($rule_key == 'warning_expiry') ? 12 * 3600 : 1 * 3600;

                $stmtHist = $db->prepare("SELECT created_at FROM sas_push_history WHERE item_type = ? AND item_id = ? ORDER BY id DESC LIMIT 1");
                $stmtHist->execute([$rule_key, $sub['id']]);
                $last_sent = $stmtHist->fetchColumn();
                $last_sent_ts = $last_sent ? strtotime($last_sent) : 0;

                if (time() - $last_sent_ts > $cooldown) {
                    if (sendWebPush($sub, $title, $msg, $url)) {
                    logPushNotification($sub['username'], $title, $msg, $url);
                    $stmtLogHist = $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES (?, ?, NOW())");
                        $stmtLogHist->execute([$rule_key, $sub['id']]);
                        $count++;
                    }
                }
            }
        }
        return $count;
    } catch (PDOException $e) {
        error_log("Engine Scan Error: " . $e->getMessage());
        return 0;
    }
}

function sendWebPush($subscription, $title, $body, $url) {
    queuePushNotification($subscription['username'], $subscription['endpoint'], $title, $body, $url);
    return executePushRequest($subscription);
}

/**
 * Scan SAS Invoices for Admin Actions
 */
function scanAdminActions() {
    try {
        $db = get_db_connection();
        
        $rules = [];
        $resRules = $db->query("SELECT * FROM sas_push_rules");
        while ($r = $resRules->fetch()) {
            $rules[$r['rule_key']] = $r;
        }

        $last_id = $db->query("SELECT MAX(item_id) FROM sas_push_history WHERE item_type = 'invoice'")->fetchColumn();
        
        // If first run (no history), skip old invoices by setting last_id to current max
        if ($last_id === null) {
            $last_id = $db->query("SELECT MAX(id) FROM sas_users_invoices")->fetchColumn() ?: 0;
            // Record this jump in history to mark everything before as read
            $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('invoice', ?, NOW())")->execute([$last_id]);
        }
        
        // Scan sas_users_invoices (Join with users AND profiles to get details)
        $stmtInv = $db->prepare("
            SELECT i.*, u.username, p.name as profile_name
            FROM sas_users_invoices i
            JOIN sas_users u ON i.user_id = u.id
            LEFT JOIN sas_profiles p ON u.profile_id = p.id
            WHERE i.id > ? 
            ORDER BY i.id ASC LIMIT 100
        ");
        $stmtInv->execute([$last_id]);
        
        $notified_count = 0;
        while ($inv = $stmtInv->fetch()) {
            $username = $inv['username'];
            if (empty($username)) {
                 $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('invoice', ?, NOW())")->execute([$inv['id']]);
                 continue;
            }

            $title = ""; $msg = "";
            $amount = (double)$inv['amount'];
            $description = $inv['description'] ?? '';
            $type = $inv['type'] ?? '';
            $profile_name = $inv['profile_name'] ?? 'الباكج الحالية';

            // 1. Refill Pattern (Balance Ibtila/Add)
            $rule_refill = $rules['refill_notify'] ?? null;
            if ($rule_refill && $rule_refill['is_enabled'] && (
                strpos($description, 'شحن') !== false || 
                strpos($description, 'Balance') !== false || 
                strpos($description, 'Refill') !== false ||
                $type === 'refill' || $type === 'balance'
            )) {
                $title = $rule_refill['msg_title'];
                $msg = str_replace(['{amount}', '{currency}', '{balance}'], [$amount, getCurrency(), ''], $rule_refill['msg_body']);
            }
            // 2. Renewal / Activation Pattern
            else if (
                strpos($description, 'تجديد') !== false || 
                strpos($description, 'Renewal') !== false || 
                strpos($description, 'activated') !== false || 
                strpos($description, 'تفعيل') !== false ||
                $type === 'acp_activation' || $type === 'service_renewal'
            ) {
                $rule_renew = $rules['renewal_notify'] ?? null;
                if ($rule_renew && $rule_renew['is_enabled']) {
                    $title = $rule_renew['msg_title'];
                    // Use actual profile name instead of raw description
                    $msg = str_replace('{service}', $profile_name, $rule_renew['msg_body']);
                }
            }
            // 3. Service Change Pattern
            else if (
                strpos($description, 'profile') !== false || 
                strpos($description, 'بروفايل') !== false || 
                strpos($description, 'تغيير') !== false ||
                $type === 'profile_change' || $type === 'srv_change'
            ) {
                $rule_srv = $rules['srvchange_notify'] ?? null;
                if ($rule_srv && $rule_srv['is_enabled']) {
                    $title = $rule_srv['msg_title'];
                    $msg = str_replace('{service}', $profile_name, $rule_srv['msg_body']);
                }
            }
            // 4. General Balance Increase (Admin Adjustment not caught above)
            else if ($amount > 0) {
                 $rule_refill = $rules['refill_notify'] ?? null;
                 if ($rule_refill && $rule_refill['is_enabled']) {
                     $title = "إضافة رصيد 💰";
                     $msg = "تم إضافة مبلغ " . number_format($amount) . " " . getCurrency() . " إلى حسابك بواسطة الإدارة.";
                 }
            }
            // 5. Balance Removal (Negative Amount)
            else if ($amount < 0) {
                 $rule_refill = $rules['refill_notify'] ?? null;
                 if ($rule_refill && $rule_refill['is_enabled']) {
                     $title = "إزالة رصيد 📉";
                     $abs_amt = abs($amount);
                     $msg = "تم خصم مبلغ " . number_format($abs_amt) . " " . getCurrency() . " من رصيدك بواسطة الإدارة.";
                 }
            }

            if ($title && $msg) {
                sendImmediatePush($username, $title, $msg);
                $notified_count++;
            }
            
            $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('invoice', ?, NOW())")->execute([$inv['id']]);
        }
        return $notified_count;
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Scan for service/profile changes performed via Admin Panel
 */
function scanAdminProfileChanges() {
    try {
        $db = get_db_connection();
        
        $last_id = $db->query("SELECT MAX(item_id) FROM sas_push_history WHERE item_type = 'profile_change'")->fetchColumn();
        if ($last_id === null) {
            $last_id = $db->query("SELECT MAX(id) FROM sas_profile_change")->fetchColumn() ?: 0;
            $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('profile_change', ?, NOW())")->execute([$last_id]);
        }

        // Scan sas_profile_change
        $stmt = $db->prepare("
            SELECT pc.*, u.username, p.name as profile_name
            FROM sas_profile_change pc
            JOIN sas_users u ON pc.user_id = u.id
            JOIN sas_profiles p ON pc.profile_id = p.id
            WHERE pc.id > ? AND pc.created_by > 0
            ORDER BY pc.id ASC LIMIT 50
        ");
        $stmt->execute([$last_id]);
        
        $notified_count = 0;
        while ($row = $stmt->fetch()) {
            $username = $row['username'];
            $profile_name = $row['profile_name'];
            $title = "تغيير باقة الخدمة 🔄";
            $msg = "تم تغيير باقة اشتراكك إلى \"" . $profile_name . "\" بواسطة الإدارة.";
            
            error_log("Push Engine: Detected Profile Change via Admin (#".$row['id'].") for $username");
            sendImmediatePush($username, $title, $msg, 'index.php?tab=home', 'srvchange_notify');
            
            $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('profile_change', ?, NOW())")->execute([$row['id']]);
            $notified_count++;
        }
        return $notified_count;
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Process Manual/Pending Queue
 */
function processManualQueue() {
    try {
        $db = get_db_connection();
        
        // Fetch pending pings grouped by endpoint to avoid redundant requests
        $stmt = $db->query("SELECT DISTINCT username, endpoint_hash FROM sas_push_pending WHERE endpoint_hash IS NOT NULL LIMIT 100");
        $notified_count = 0;
        
        while ($row = $stmt->fetch()) {
            $username = $row['username'];
            $hash = $row['endpoint_hash'];
            
            // Get subscription details for this hash
            $stmtSub = $db->prepare("SELECT * FROM sas_push_subscriptions WHERE endpoint_hash = ? LIMIT 1");
            $stmtSub->execute([$hash]);
            $sub = $stmtSub->fetch();
            
            if ($sub) {
                // Trigger the ping!
                if (executePushRequest($sub)) {
                    // Success? Remove ALL pending pings for this specific endpoint to clear the queue
                    $db->prepare("DELETE FROM sas_push_pending WHERE endpoint_hash = ?")->execute([$hash]);
                    $notified_count++;
                }
            } else {
                // Subscription missing? Cleanup pending
                $db->prepare("DELETE FROM sas_push_pending WHERE endpoint_hash = ?")->execute([$hash]);
            }
        }
        return $notified_count;
    } catch (PDOException $e) {
        return 0;
    }
}

// Execution Loop
if (isset($_GET['run']) || $is_cli || isset($_GET['force'])) {
    $runtime = 55;
    $start_time = time();
    $interval = 5; // Faster interval while debugging
    
    while (time() - $start_time < $runtime) {
        try {
            $db = get_db_connection();
            $db->exec("DELETE FROM sas_push_pending WHERE endpoint_hash NOT IN (SELECT endpoint_hash FROM sas_push_subscriptions)");
            cleanupOldNotifications();

            processManualQueue();
            // scanAdminActions(); // Replaced by scanHistoryEvents
            // scanAdminProfileChanges(); // Replaced by scanHistoryEvents
            scanHistoryEvents();
            scanAndNotify();
            
            if (!$is_cli) {
                echo "تمت دورة فحص ناجحة في: " . date('H:i:s') . "\n";
                ob_flush(); flush();
            }
        } catch (Exception $e) {
            if (!$is_cli) echo "خطأ في الدورة: " . $e->getMessage() . "\n";
        }
        
        if ($is_cli) echo "Cycle complete at " . date('H:i:s') . "\n";
        
        sleep($interval);
    }
}

/**
 * Scan User History for ALL Admin Actions (Deposit, Withdraw, Renewal, etc)
 * Replaces scanAdminActions and scanAdminProfileChanges
 */
function scanHistoryEvents() {
    try {
        $db = get_db_connection();
        
        // Track progress using 'history' item_type
        $last_id = $db->query("SELECT MAX(item_id) FROM sas_push_history WHERE item_type = 'history'")->fetchColumn();
        
        // First run initialization: start from current max to avoid spamming old events
        if ($last_id === null) {
            $last_id = $db->query("SELECT MAX(id) FROM sas_users_history")->fetchColumn() ?: 0;
            $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('history', ?, NOW())")->execute([$last_id]);
        }
        
        // Fetch new events from history
        // Join users and profiles to get friendly names
        $stmt = $db->prepare("
            SELECT h.*, u.username, p.name as profile_name
            FROM sas_users_history h
            JOIN sas_users u ON h.user_id = u.id
            LEFT JOIN sas_profiles p ON u.profile_id = p.id
            WHERE h.id > ? AND (h.created_by_manager_id > 0 OR h.created_by_manager_id IS NOT NULL)
            ORDER BY h.id ASC LIMIT 50
        ");
        $stmt->execute([$last_id]);
        
        $notified_count = 0;
        
        while ($row = $stmt->fetch()) {
            $username = $row['username'];
            $event = $row['event'];
            $desc = $row['description'];
            $profile_name = $row['profile_name'] ?? 'الباكج الحالية';
            
            $title = ""; 
            $msg = "";
            
            // Logic mirrored from admin_notifications.php
            if ($event == 'cash_deposit') {
                $title = "إيداع رصيد 💰";
                if (preg_match('/deposit(?:.*?)\s(\d[\d\.]*)/i', $desc, $matches)) {
                     $msg = "تم إضافة مبلغ " . $matches[1] . " " . getCurrency() . " إلى حسابك بواسطة الإدارة.";
                } else {
                     $msg = "تم إيداع رصيد جديد في حسابك بواسطة الإدارة.";
                }
            } 
            elseif ($event == 'cash_withdrawal') {
                $title = "خصم رصيد 📉";
                if (preg_match('/withdrawal(?:.*?)\s(\d[\d\.]*)/i', $desc, $matches)) {
                     $msg = "تم خصم مبلغ " . $matches[1] . " " . getCurrency() . " من رصيدك بواسطة الإدارة.";
                } else {
                     $msg = "تم خصم مبلغ من رصيدك بواسطة الإدارة.";
                }
            }
            elseif ($event == 'service_activation') {
                $title = "تجديد الخدمة ⚡";
                $msg = "تم تفعيل أو تجديد اشتراكك في باقة \"{$profile_name}\" بنجاح.";
            }
            elseif ($event == 'profile_change') {
                $title = "تغيير الباقة 🔄";
                $msg = "تم تغيير باقتك إلى \"{$profile_name}\" بواسطة الإدارة.";
            }
            elseif ($event == 'change_service') {
                 $title = "تعديل الخدمة ⚙️";
                 $msg = "تم تعديل تفاصيل خدمتك بواسطة الإدارة.";
            }
            elseif ($event == 'redeem') {
                 $title = "شحن كارت 🎫";
                 $msg = "تم شحن كارت رصيد لحسابك بواسطة الإدارة.";
            }
            
            if ($title && $msg) {
                // Determine URL based on event type
                $url = 'index.php?tab=home';
                if (in_array($event, ['cash_deposit', 'cash_withdrawal'])) {
                    $url = 'index.php?tab=invoices&sub=journal';
                }
                
                sendImmediatePush($username, $title, $msg, $url);
                logPushNotification($username, $title, $msg, $url);
                $notified_count++;
            }
            
            // Mark as processed
            $db->prepare("INSERT INTO sas_push_history (item_type, item_id, created_at) VALUES ('history', ?, NOW())")->execute([$row['id']]);
        }
        
        return $notified_count;
    } catch (PDOException $e) {
        if (php_sapi_name() === 'cli') echo "History Scan Error: " . $e->getMessage() . "\n";
        return 0;
    }
}
