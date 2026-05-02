<?php
/**
 * Test Push Notification Handler
 */
require_once '../config.php';
require_once 'helper.php';

session_start();
header('Content-Type: application/json');

// Auth Check
if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$username = $_SESSION['user']['username'];

// CSRF Check (Optional but recommended)
// if (empty($input['csrf_token']) || $input['csrf_token'] !== $_SESSION['csrf_token']) {
//     echo json_encode(['status' => 'error', 'message' => 'CSRF Token Mismatch']);
//     exit;
// }

try {
    $db = get_db_connection();
    
    // Check if user has active subscriptions
    $stmt = $db->prepare("SELECT COUNT(*) FROM sas_push_subscriptions WHERE username = ?");
    $stmt->execute([$username]);
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        echo json_encode(['status' => 'error', 'message' => 'لا يوجد أجهزة مسجلة لهذا الحساب']);
        exit;
    }

    // Send Test Notification
    $title = "تجربة التنبيهات 🔔";
    $body = "نظام التنبيهات يعمل بنجاح! ستصلك إشعارات عند قرب انتهاء باقتك.";
    $url = "index.php?tab=settings";
    
    $sent = sendImmediatePush($username, $title, $body, $url);
    
    if ($sent > 0) {
        logPushNotification($username, $title, $body, $url);
        echo json_encode(['status' => 'success', 'count' => $sent]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'فشل الإرسال، ربما الإذن محظور أو الجهاز غير متصل']);
    }

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
