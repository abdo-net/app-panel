<?php
/**
 * Admin Notification Logic
 * Detects admin actions (deposits, activations, etc) and alerts the user
 */

function checkRemoteAdminEvents($user_id) {
    $db = get_db_connection();
    
    // 1. Cleanup old notifications (optional, keep table clean)
    // $db->query("DELETE FROM sas_users_notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    
    // 2. Poll User History for Admin Actions (created_by_manager_id != 0 or NULL)
    // The history table captures ALL admin actions: deposits, activations, profile changes, etc.
    // We ORDER BY DESC to ensure we always check the MOST RECENT events first.
    $stmt = $db->prepare("
        SELECT id, created_at, event, description, created_by_manager_id 
        FROM sas_users_history 
        WHERE user_id = ? 
        AND created_by_manager_id > 0
        AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ORDER BY id DESC LIMIT 20
    ");
    $stmt->execute([$user_id]);
    $history = $stmt->fetchAll();
    
    foreach ($history as $h) {
        $event = $h['event'];
        $desc = $h['description']; 
        $created_at = $h['created_at'];
        $time_str = date('H:i', strtotime($created_at));
        
        $title = "";
        $msg_body = "";
        
        // Match Event Types
        if ($event == 'cash_deposit') {
            $title = "إيداع رصيد";
            // Extract number from description (e.g. "deposit: EGP 100.00" OR "deposit EGP 100.00")
            // Handle optional colon and currency
            if (preg_match('/deposit(?:.*?)\s(\d[\d\.]*)/i', $desc, $matches)) {
                 $msg_body = "تم إيداع " . $matches[1] . " " . getCurrency() . " في رصيدك بواسطة الإدارة.";
            } else {
                 $msg_body = "تم إيداع رصيد جديد في حسابك بواسطة الإدارة.";
            }
        } 
        elseif ($event == 'cash_withdrawal') {
            $title = "خصم رصيد";
            // Extract number (e.g. "withdrawal EGP 500.00")
            if (preg_match('/withdrawal(?:.*?)\s(\d[\d\.]*)/i', $desc, $matches)) {
                 $msg_body = "تم خصم " . $matches[1] . " " . getCurrency() . " من رصيدك بواسطة الإدارة.";
            } else {
                 $msg_body = "تم خصم مبلغ من رصيدك بواسطة الإدارة.";
            }
        }
        elseif ($event == 'service_activation') {
            $title = "تفعيل / تجديد الخدمة";
            $msg_body = "تم تفعيل أو تجديد اشتراكك بنجاح بواسطة الإدارة.";
        }
        elseif ($event == 'profile_change') {
            $title = "تغيير الباقة";
            $msg_body = "تم تغيير باقتك الحالية بواسطة الإدارة. يرجى مراجعة تفاصيل حسابك.";
        }
        elseif ($event == 'change_service') {
             $title = "تغيير الخدمة";
             $msg_body = "تم تعديل تفاصيل خدمتك بواسطة الإدارة. راجع حسابك للمزيد من التفاصيل.";
        }
        elseif ($event == 'redeem') {
             $title = "شحن كارت";
             $msg_body = "تم شحن كارت رصيد لحسابك بواسطة الإدارة.";
        }
        
        if ($title && $msg_body) {
            // Append time to ensure uniqueness for duplicate checker
            $msg_body .= " ({$time_str})";
            _createNotificationIfNotExists($db, $user_id, $title, $msg_body, $created_at);
        }
    }
}

/**
 * Helper to prevent duplicates
 */
function _createNotificationIfNotExists($db, $user_id, $title, $message, $ref_date) {
    // Check if the exact same notification has already been sent
    // Now that message includes ID/Time, strict matching works better
    
    // We search for ANY notification with this message content
    // We ignore the timestamp check slightly or make it loose because message is now unique-ish
    // But keeping it >= ref_date is safe to ensure we don't match OLDER unrelated messages (if somehow text matches)
    
    $check = $db->prepare("SELECT id FROM sas_users_notifications 
                           WHERE user_id = ? 
                           AND message = ?");
    $check->execute([$user_id, $message]);
    
    if (!$check->fetch()) {
        $ins = $db->prepare("
            INSERT INTO sas_users_notifications 
            (user_id, subject, message, created_at, updated_at, notified) 
            VALUES (?, ?, ?, NOW(), NOW(), 0)
        ");
        $ins->execute([$user_id, $title, $message]);
    }
}
