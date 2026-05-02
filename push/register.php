<?php
/**
 * Push Registration API - SAS PANEL
 * PHP 7.x/8.x Compatible (PDO)
 */

require_once '../config.php';

session_start();

// Ensure user is logged in
if (!isset($_SESSION['user'])) {
    header('HTTP/1.1 401 Unauthorized');
    exit('Unauthorized');
}

$user_id = $_SESSION['user']['id'];
$username = $_SESSION['user']['username'];
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data || !isset($data['endpoint'])) {
    header('HTTP/1.1 400 Bad Request');
    exit('Invalid data');
}

try {
    $db = get_db_connection();
    $endpoint = $data['endpoint'];
    $endpoint_hash = md5($endpoint);
    $p256dh = $data['keys']['p256dh'] ?? '';
    $auth = $data['keys']['auth'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    // Check if subscription already exists using hash
    $stmt = $db->prepare("SELECT id FROM sas_push_subscriptions WHERE endpoint_hash = ? LIMIT 1");
    $stmt->execute([$endpoint_hash]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Update existing
        $stmtUpdate = $db->prepare("UPDATE sas_push_subscriptions SET username = ?, endpoint = ?, p256dh = ?, auth = ?, user_agent = ?, created_at = NOW() WHERE endpoint_hash = ?");
        $stmtUpdate->execute([$username, $endpoint, $p256dh, $auth, $user_agent, $endpoint_hash]);
    } else {
        // Insert new
        $stmtInsert = $db->prepare("INSERT INTO sas_push_subscriptions (username, endpoint, endpoint_hash, p256dh, auth, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmtInsert->execute([$username, $endpoint, $endpoint_hash, $p256dh, $auth, $user_agent]);
    }

    header('Content-Type: application/json');
    echo json_encode(['status' => 'success']);

} catch (PDOException $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
