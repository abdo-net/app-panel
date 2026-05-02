<?php
/**
 * panel/ajax/delete_pending.php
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
$id = $data['id'] ?? 0;
$all = $data['all'] ?? false;
$csrf = $data['csrf_token'] ?? '';

if ($csrf !== $_SESSION['csrf_token']) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid CSRF Token']);
    exit;
}

try {
    $db = get_db_connection();
    if ($all) {
        $db->query("DELETE FROM sas_push_pending");
    } else {
        $stmt = $db->prepare("DELETE FROM sas_push_pending WHERE id = ?");
        $stmt->execute([$id]);
    }
    echo json_encode(['status' => 'success', 'message' => 'تم الحذف بنجاح']);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
