<?php
/**
 * panel/ajax/save_expired_settings.php
 * Save expired page configuration to sas_push_rules table
 */

header('Content-Type: application/json');
session_start();

// Authentication check
if (!isset($_SESSION['manager_logged_in']) || $_SESSION['manager_logged_in'] !== true) {
    echo json_encode(['success' => false, 'error' => 'غير مصرح']);
    exit;
}

require_once '../../config.php';
require_once '../../includes/functions/helpers.php';

try {
    $db = get_db_connection();
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        echo json_encode(['success' => false, 'error' => 'بيانات غير صالحة']);
        exit;
    }

    // Update each setting
    $keys = [
        'expired_page_company_name',
        'expired_page_support_phone',
        'expired_page_whatsapp',
        'expired_page_business_hours',
        'expired_page_reassurance',
        'expired_page_logo',
        'expired_page_notice',
        'expired_page_notice_enabled'
    ];

    foreach ($keys as $key) {
        if (isset($input[$key])) {
            $stmt = $db->prepare("UPDATE sas_push_rules SET msg_body = ? WHERE rule_key = ?");
            if ($key === 'expired_page_notice_enabled') {
                $stmt = $db->prepare("UPDATE sas_push_rules SET is_enabled = ? WHERE rule_key = 'expired_page_notice'");
            }
            $stmt->execute([$input[$key], $key]);
        }
    }

    // Also update branding.json
    $brandingFile = '../../push/branding.json';
    $branding = [];
    if (file_exists($brandingFile)) {
        $branding = json_decode(file_get_contents($brandingFile), true);
    }

    $mapping = [
        'expired_page_company_name' => 'company_name',
        'expired_page_support_phone' => 'support_phone',
        'expired_page_whatsapp' => 'whatsapp',
        'expired_page_business_hours' => 'business_hours',
        'expired_page_reassurance' => 'reassurance',
        'expired_page_logo' => 'logo',
        'expired_page_notice' => 'notice',
        'expired_page_notice_enabled' => 'notice_enabled'
    ];

    foreach ($mapping as $postKey => $jsonKey) {
        if (isset($input[$postKey])) {
            $branding[$jsonKey] = ($postKey === 'expired_page_notice_enabled') ? (int)$input[$postKey] : $input[$postKey];
        }
    }

    file_put_contents($brandingFile, json_encode($branding, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
