<?php
/**
 * panel/ajax/push_actions.php
 * Handles manual push sending and health diagnostics
 */

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['manager_logged_in'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

require_once '../../config.php';
require_once '../../includes/functions/helpers.php';
require_once '../../push/helper.php';
require_once '../includes/notifications/db_init.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    $db = get_db_connection();

    if ($action === 'send_manual') {
        // ... (rest of send_manual remains the same)
        $type = $_POST['target_type'] ?? 'all';
        $title = $_POST['title'] ?? '';
        $body = $_POST['message'] ?? '';
        $url = $_POST['url'] ?? '';

        if (empty($title) || empty($body)) {
            echo json_encode(['status' => 'error', 'message' => 'العنوان والرسالة مطلوبان']);
            exit;
        }

        $targets = [];
        if ($type === 'all') {
            $stmt = $db->query("SELECT DISTINCT username FROM sas_push_subscriptions");
            $targets = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($type === 'service') {
            $srvid = $_POST['target_srvid'] ?? 0;
            $stmt = $db->prepare("SELECT DISTINCT username FROM sas_users WHERE profile_id = ?");
            $stmt->execute([$srvid]);
            $targets = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $targets = $_POST['target_usernames'] ?? [];
        }

        if (empty($targets)) {
            echo json_encode(['status' => 'error', 'message' => 'لم يتم العثور على مستخدمين مسجلين للإرسال لهم']);
            exit;
        }

        $success_count = 0;
        foreach ($targets as $user) {
            // Trigger immediate push pings to all user devices
            if (sendImmediatePush($user, $title, $body, $url)) {
                logPushNotification($user, $title, $body, $url);
                $success_count++;
            }
        }

        echo json_encode(['status' => 'success', 'message' => "تم إرسال $success_count إشعار يدوي بنجاح."]);

    } elseif ($action === 'get_health') {
        $health = [
            'php' => PHP_VERSION,
            'openssl' => extension_loaded('openssl'),
            'curl' => extension_loaded('curl'),
            'db' => [],
            'heartbeat' => 0,
            'vapid' => 'missing',
            'logs' => []
        ];

        // Check Tables with safe retry
        $tables = ['sas_push_subscriptions', 'sas_push_pending', 'sas_push_rules', 'sas_push_history', 'sas_push_logs'];
        foreach ($tables as $t) {
            try {
                $stmt = $db->query("SELECT COUNT(*) FROM $t");
                $health['db'][$t] = $stmt->fetchColumn();
            } catch (Exception $e) {
                if (strpos($e->getMessage(), '42S02') !== false || strpos($e->getMessage(), '1146') !== false) {
                    initialize_push_database($db);
                    try {
                        $stmt = $db->query("SELECT COUNT(*) FROM $t");
                        $health['db'][$t] = $stmt->fetchColumn();
                        $health['logs'][] = "Fixed missing table: $t";
                    } catch (Exception $e2) {
                        $health['db'][$t] = -1;
                    }
                } else {
                    $health['db'][$t] = -1;
                }
            }
        }

        // Check Heartbeat & VAPID (Safely)
        try {
            $stmt = $db->query("SELECT * FROM sas_push_rules WHERE rule_key IN ('engine_heartbeat', 'vapid_keys')");
            while ($r = $stmt->fetch()) {
                if ($r['rule_key'] === 'engine_heartbeat') $health['heartbeat'] = (int)$r['msg_body'];
                if ($r['rule_key'] === 'vapid_keys') $health['vapid'] = 'active';
            }
        } catch (Exception $e) {
             $health['logs'][] = "Error checking services: " . $e->getMessage();
        }

        // Check for common issues
        if ($health['heartbeat'] > 0 && (time() - $health['heartbeat'] > 600)) {
            $health['logs'][] = "CRITICAL: Engine has not run for more than 10 minutes. Check your cron job!";
        }
        if (isset($health['db']['sas_push_pending']) && $health['db']['sas_push_pending'] > 50) {
            $health['logs'][] = "WARNING: Pending queue is large (" . $health['db']['sas_push_pending'] . "). Devices might be offline.";
        }

        echo json_encode(['status' => 'success', 'health' => $health]);
    } elseif ($action === 'delete_subscription') {
        $id = $_GET['id'] ?? 0;
        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'Missing ID']);
            exit;
        }

        $stmt = $db->prepare("DELETE FROM sas_push_subscriptions WHERE id = ?");
        $stmt->execute([$id]);
        
        echo json_encode(['status' => 'success', 'message' => 'تم حذف الجهاز بنجاح.']);
    } elseif ($action === 'enable_cron') {
        // تفعيل Cron Job لمحرك التنبيهات تلقائياً باستخدام sudo (مثل user_ajax.php)
        $script_path = __DIR__ . '/../cron_manager.php';
        
        // استخدام مسار PHP للنظام
        $php_bin = '/usr/bin/php'; 
        if (!file_exists($php_bin) && file_exists('/usr/local/bin/php')) {
            $php_bin = '/usr/local/bin/php';
        }
        
        // تنفيذ الأمر
        $command = "sudo " . escapeshellarg($php_bin) . " " . escapeshellarg($script_path) . " manage push_engine add 2>&1";
        $output = shell_exec($command);
        
        if ($output === null) {
            echo json_encode(['success' => false, 'error' => 'تعذر تنفيذ الأمر. يرجى التأكد من صلاحيات sudo أو تفعيل shell_exec.']);
            exit;
        }

        $result = json_decode($output, true) ?? ['success' => false, 'error' => 'Raw output: ' . $output];
        
        if (isset($result['success']) && $result['success']) {
            echo json_encode(['success' => true, 'message' => 'تم تفعيل Cron بنجاح', 'details' => $result]);
        } else {
            echo json_encode(['success' => false, 'error' => $result['error'] ?? 'فشل تفعيل Cron', 'suggestion' => $result['suggestion'] ?? '']);
        }
    }

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

