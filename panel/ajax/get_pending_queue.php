<?php
/**
 * panel/ajax/get_pending_queue.php
 */

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['manager_logged_in'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

require_once '../../config.php';
require_once '../../includes/functions/helpers.php';

try {
    $db = get_db_connection();
    $stmt = $db->query("SELECT * FROM sas_push_pending ORDER BY created_at DESC LIMIT 100");
    $items = $stmt->fetchAll();
    echo json_encode(['status' => 'success', 'items' => $items]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
