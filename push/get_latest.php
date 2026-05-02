<?php
/**
 * Push API - Get Latest Pending Notification (SAS PANEL)
 * Fetches the most recent notification and removes it from queue.
 */

require_once '../config.php';

session_start();

// 1. Identification
$hash = "";
if (isset($_GET['e'])) {
    $hash = md5($_GET['e']);
} elseif (isset($_GET['h'])) {
    $hash = $_GET['h'];
}

try {
    $db = get_db_connection();
    
    // 2. Fetch Logic
    if ($hash) {
        $stmt = $db->prepare("SELECT * FROM sas_push_pending WHERE endpoint_hash = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$hash]);
    } else {
        if (!isset($_SESSION['user'])) {
            header('HTTP/1.1 401 Unauthorized');
            exit('Unauthorized');
        }
        $username = $_SESSION['user']['username'];
        $stmt = $db->prepare("SELECT * FROM sas_push_pending WHERE username = ? AND (endpoint_hash IS NULL OR endpoint_hash = '') ORDER BY id DESC LIMIT 1");
        $stmt->execute([$username]);
    }

    $data = $stmt->fetch();
    header('Content-Type: application/json');

    if ($data) {
        // Fetch Branding
        $branding = ['icon' => '', 'badge' => ''];
        $stmtB = $db->query("SELECT rule_key, msg_body FROM sas_push_rules WHERE rule_key IN ('push_icon', 'push_badge')");
        while($br = $stmtB->fetch()) {
            $key = str_replace('push_', '', $br['rule_key']);
            $branding[$key] = $br['msg_body'];
        }

        echo json_encode([
            'title' => $data['title'],
            'body' => $data['body'],
            'url' => $data['url'],
            'icon' => $branding['icon'],
            'badge' => $branding['badge']
        ]);
        
        // Cleanup
        $stmtDel = $db->prepare("DELETE FROM sas_push_pending WHERE id = ?");
        $stmtDel->execute([$data['id']]);
    } else {
        echo json_encode(null);
    }

} catch (PDOException $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['error' => $e->getMessage()]);
}
