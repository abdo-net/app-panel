<?php
/**
 * panel/ajax/save_rules.php
 * Saves automated rules and branding settings
 */

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['manager_logged_in'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

require_once '../../config.php';
require_once '../../includes/functions/helpers.php';

$data = json_decode(file_get_contents('php://input'), true);
$rules = $data['rules'] ?? [];
$csrf = $data['csrf_token'] ?? '';

if ($csrf !== $_SESSION['csrf_token']) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid CSRF Token']);
    exit;
}

try {
    $db = get_db_connection();
    $stmt = $db->prepare("UPDATE sas_push_rules SET is_enabled = ?, msg_body = ?, threshold = ? WHERE rule_key = ?");

    $db->beginTransaction();
    foreach ($rules as $r) {
        $stmt->execute([
            $r['enabled'],
            $r['body'],
            $r['threshold'] ?? 0,
            $r['key']
        ]);
    }
    $db->commit();

    echo json_encode(['status' => 'success', 'message' => 'تم حفظ الإعدادات بنجاح']);

} catch (Exception $e) {
    if (isset($db)) $db->rollBack();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
