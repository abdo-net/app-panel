<?php
/**
 * Push Management API - SAS CLIENT
 * List and Delete Subscriptions (User-side)
 * PDO + Modern PHP
 */

session_start();
require_once '../config.php';

header('Content-Type: application/json');

// Ensure user is logged in
if (!isset($_SESSION['user']) || !isset($_SESSION['user']['username'])) {
    http_response_code(401);
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

$username = $_SESSION['user']['username'];

// Helper to detect device type
function getDeviceType($ua) {
    if (empty($ua)) return ['name' => 'Unknown', 'icon' => '❓'];
    $ua = strtolower($ua);
    if (strpos($ua, 'tablet') !== false || strpos($ua, 'ipad') !== false) return ['name' => 'Tablet', 'icon' => '📟'];
    if (strpos($ua, 'mobile') !== false || strpos($ua, 'iphone') !== false || strpos($ua, 'android') !== false) return ['name' => 'Mobile', 'icon' => '📱'];
    if (strpos($ua, 'windows') !== false || strpos($ua, 'macintosh') !== false || strpos($ua, 'linux') !== false) return ['name' => 'PC / Laptop', 'icon' => '💻'];
    return ['name' => 'Browser', 'icon' => '🌐'];
}

try {
    $db = get_db_connection();
    
    // Handle GET (List devices)
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $db->prepare("SELECT id, endpoint, user_agent, created_at FROM sas_push_subscriptions WHERE username = ? ORDER BY created_at DESC");
        $stmt->execute([$username]);
        $subscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Clean subscriptions for frontend
        foreach ($subscriptions as &$s) {
            $device = getDeviceType($s['user_agent']);
            $s['device_name'] = $device['name'];
            $s['device_icon'] = $device['icon'];
            $s['display_name'] = substr($s['endpoint'], 0, 30) . '...';
        }
        
        echo json_encode($subscriptions);
        exit;
    }
    
    // Handle POST (Delete device)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (!$data || !isset($data['action']) || $data['action'] !== 'delete' || !isset($data['id'])) {
            http_response_code(400);
            exit(json_encode(['status' => 'error', 'message' => 'Invalid request']));
        }
        
        $id = (int)$data['id'];
        
        // Security: Only delete if owned by user
        $stmt = $db->prepare("DELETE FROM sas_push_subscriptions WHERE id = ? AND username = ?");
        $stmt->execute([$id, $username]);
        
        if ($stmt->rowCount() > 0) {
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Device not found or not authorized']);
        }
        exit;
    }
    
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database error']);
}
?>
