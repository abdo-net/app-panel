<?php
/**
 * Billing Functions
 * Balance, card recharge, and invoices
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/../../push/helper.php';

/**
 * Get User Balance from Journal (SAS 4 Standard)
 */
function getUserBalance($user_id) {
    $db = get_db_connection();
    $stmtAcc = $db->prepare("SELECT id FROM sas_users_accounts WHERE user_id = ? AND name = 'cash' LIMIT 1");
    $stmtAcc->execute([$user_id]);
    $account_id = $stmtAcc->fetchColumn();
    if (!$account_id) return 0;

    $stmtBal = $db->prepare("SELECT SUM(IF(cr = ?, amount, 0)) - SUM(IF(dr = ?, amount, 0)) FROM sas_users_journal");
    $stmtBal->execute([$account_id, $account_id]);
    return (double)$stmtBal->fetchColumn();
}

/**
 * Redeem Card - SAS 4 Compatible (Secure & Full Implementation)
 */
function redeemCard($pin, $user_id) {
    if (!$pin) return ['status' => 'error', 'message' => 'يرجى إدخال الكود'];
    
    $db = get_db_connection();
    
    // 1. Get User Data
    $stmtUser = $db->prepare("SELECT * FROM sas_users WHERE id = ? LIMIT 1");
    $stmtUser->execute([$user_id]);
    $user = $stmtUser->fetch();
    
    // 2. Find Card
    $stmtCard = $db->prepare("SELECT * FROM sas_cards WHERE pin = ? AND type = 0 LIMIT 1");
    $stmtCard->execute([$pin]);
    $card = $stmtCard->fetch();
    
    if (!$card) {
        // Increment pin tries
        $db->prepare("UPDATE sas_users SET pin_tries = pin_tries + 1 WHERE id = ?")->execute([$user_id]);
        return ['status' => 'error', 'message' => 'كود خاطئ أو مستخدم مسبقاً'];
    }
    
    // 3. Status Checks (SAS Standard)
    if (strtotime('now') >= strtotime($card['expiration'])) {
        return ['status' => 'error', 'message' => 'عذراً.. بطاقة الشحن هذه منتهية الصلاحية'];
    }
    if ($card['suspended'] != 0) {
        return ['status' => 'error', 'message' => 'عذراً.. هذه البطاقة معطلة حالياً'];
    }
    if ($card['used'] != 0 && $card['used'] != null) {
        $db->prepare("UPDATE sas_users SET pin_tries = pin_tries + 1 WHERE id = ?")->execute([$user_id]);
        return ['status' => 'error', 'message' => 'عذراً.. تم استخدام هذه البطاقة مسبقاً'];
    }

    // 4. Reject if user is still active and card is auto_activate (SAS Setting)
    $reject_active = getSettings('ucp_reject_auto_activate_on_active');
    if ($reject_active == '1' && $card['auto_activate'] == 1) {
        // Check if user is still active (not expired)
        $stmtProf = $db->prepare("SELECT limit_expiration FROM sas_profiles WHERE id = ? LIMIT 1");
        $stmtProf->execute([$user['profile_id']]);
        $limit_exp = $stmtProf->fetchColumn();
        
        if ($limit_exp == 1 && strtotime($user['expiration']) > strtotime('now') && $user['profile_id'] != $card['profile_id']) {
            return ['status' => 'error', 'message' => 'لا يمكن استخدام هذا الكرت أثناء فترة اشتراكك الحالية'];
        }
    }

    try {
        $db->beginTransaction();
        
        $amount = (double)$card['value'];
        
        // 4. Mark Card as Used
        $stmtUpdCard = $db->prepare("UPDATE sas_cards SET used = 1, used_at = NOW(), user_id = ? WHERE id = ?");
        $stmtUpdCard->execute([$user_id, $card['id']]);

        // 5. Financial Journal (SAS Journaling System)
        $manager_id = (int)($user['parent_id'] ?? 0);
        
        $stmtAcc = $db->prepare("SELECT id FROM sas_users_accounts WHERE user_id = ? AND name = 'cash' LIMIT 1");
        $stmtAcc->execute([$user_id]);
        $account_id = $stmtAcc->fetchColumn();
        if (!$account_id) {
            $db->prepare("INSERT INTO sas_users_accounts (user_id, name, created_at) VALUES (?, 'cash', NOW())")->execute([$user_id]);
            $account_id = $db->lastInsertId();
        }

        $stmtSysAcc = $db->prepare("SELECT id FROM sas_users_accounts WHERE user_id = 0 AND name = 'cash' LIMIT 1");
        $stmtSysAcc->execute([]);
        $sys_account_id = $stmtSysAcc->fetchColumn() ?: 0;

        $db->prepare("INSERT INTO sas_users_journal (cr, dr, amount, comment, created_at, created_by) VALUES (?, ?, ?, ?, NOW(), ?)")
           ->execute([$account_id, $sys_account_id, $amount, 'Redeemed voucher: ' . $pin, $manager_id]);

        // 6. Generate Invoice
        $invoice_num = generateInvoiceNumber($manager_id);
        
        $db->prepare("
            INSERT INTO sas_users_invoices 
            (user_id, amount, value, description, type, invoice_number, paid, paid_on, due_date, created_at, created_by, vat, qty, unit_price, payment_method) 
            VALUES (?, ?, ?, 'شحن رصيد بكارت', 'redeem', ?, 1, NOW(), NOW(), NOW(), ?, 0, 1, ?, 'voucher')
        ")->execute([$user_id, $amount, $amount, $invoice_num, $manager_id, $amount]);
        $invoice_id = $db->lastInsertId();

        // 7. Generate Receipt
        $receipt_num = generateReceiptNumber($manager_id);
        $db->prepare("
            INSERT INTO sas_users_receipts (amount, user_id, description, type, receipt_number, invoice_id, created_at, created_by)
            VALUES (?, ?, 'Redeem Card', 0, ?, ?, NOW(), ?)
        ")->execute([$amount, $user_id, $receipt_num, $invoice_id, $manager_id]);

        // 8. Log History
        $db->prepare("INSERT INTO sas_users_history (event, user_id, description, created_at) VALUES ('redeem', ?, ?, NOW())")
           ->execute([$user_id, 'Redeemed card (' . $amount . '), PIN: ' . $pin]);

        $db->commit();

        // 10. Update User Balance Cache (SAS Standard)
        $new_balance = getUserBalance($user_id);
        $db->prepare("UPDATE sas_users SET balance = ?, pin_tries = 0 WHERE id = ?")->execute([$new_balance, $user_id]);

        // 11. Auto-Activation Logic (Prepaid Cards)
        if ($card['auto_activate'] == 1 && $card['profile_id'] > 0) {
            $stmtProf = $db->prepare("SELECT type FROM sas_profiles WHERE id = ? LIMIT 1");
            $stmtProf->execute([$card['profile_id']]);
            $profile_type = $stmtProf->fetchColumn();
            
            if ($profile_type == 0 && $user['profile_id'] != $card['profile_id']) {
                // Change User Profile
                $db->prepare("UPDATE sas_users SET profile_id = ?, expiration = NOW() WHERE id = ?")
                   ->execute([$card['profile_id'], $user_id]);
                
                $db->prepare("INSERT INTO sas_users_history (event, user_id, description, created_at) VALUES ('profile_change', ?, '(UCP) changed user profile using refill card', NOW())")
                   ->execute([$user_id]);
            }
            
            // Trigger Activation or Extension based on profile type
            if ($profile_type == 0) {
                // Normal Profile - Activate
                activateUserService($user_id);
            } elseif ($profile_type == 3) {
                // Extension Profile - Extend
                extendUserService($user_id, $card['profile_id']);
            }
        }

        // 12. Trigger Immediate Push Notification (SAS Real-time)
        $msg_body = str_replace(['{amount}', '{currency}'], [number_format($amount), getCurrency()], 'تم إضافة {amount} {currency} إلى حسابك بنجاح.');
        sendImmediatePush($user['username'], 'تم شحن الرصيد 💰', $msg_body, 'index.php?tab=home', 'refill_notify');

        return ['status' => 'success', 'message' => 'تم شحن رصيدك بنجاح بمبلغ ' . number_format($amount) . ' ' . getCurrency()];

    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['status' => 'error', 'message' => 'فشل شحن الرصيد: ' . $e->getMessage()];
    }
}

/**
 * Get User Invoices
 */
function getUserInvoices($user_id) {
    $db = get_db_connection();
    // Join with managers and cards (for redeems)
    // We link the card using user_id and approximate timestamp since they are created together
    $stmt = $db->prepare("
        SELECT i.*, 
               CASE WHEN i.created_by = 0 THEN '(المشترك نفسه)' ELSE m.firstname END as manager_name, 
               m.username as manager_user,
               c.pin as card_pin, cm.firstname as card_creator
        FROM sas_users_invoices i
        LEFT JOIN sas_managers m ON i.created_by = m.id
        LEFT JOIN sas_cards c ON (i.type = 'redeem' AND c.user_id = i.user_id AND ABS(TIMESTAMPDIFF(SECOND, c.used_at, i.created_at)) < 10)
        LEFT JOIN sas_managers cm ON c.owner = cm.id
        WHERE i.user_id = ? 
        ORDER BY i.created_at DESC LIMIT 100
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

/**
 * Get User Receipts/Payments
 */
function getUserReceipts($user_id) {
    $db = get_db_connection();
    $stmt = $db->prepare("
        SELECT r.*, 
               CASE WHEN r.created_by = 0 THEN '(المشترك نفسه)' ELSE m.firstname END as manager_name,
               m.username as manager_user
        FROM sas_users_receipts r
        LEFT JOIN sas_managers m ON r.created_by = m.id
        WHERE r.user_id = ? 
        ORDER BY r.created_at DESC LIMIT 100
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

/**
 * Get User Journal Entries
 */
function getUserJournal($user_id) {
    $db = get_db_connection();
    $stmtAcc = $db->prepare("SELECT id FROM sas_users_accounts WHERE user_id = ? AND name = 'cash' LIMIT 1");
    $stmtAcc->execute([$user_id]);
    $account_id = $stmtAcc->fetchColumn();
    if (!$account_id) return [];
    
    $stmt = $db->prepare("
        SELECT j.*, 
               CASE WHEN j.cr = ? THEN 'credit' ELSE 'debit' END as type,
               CASE WHEN j.created_by = 0 THEN '(المشترك نفسه)' ELSE m.firstname END as manager_name, 
               m.username as manager_user
        FROM sas_users_journal j
        LEFT JOIN sas_managers m ON j.created_by = m.id
        WHERE j.cr = ? OR j.dr = ?
        ORDER BY j.created_at DESC LIMIT 100
    ");
    $stmt->execute([$account_id, $account_id, $account_id]);
    return $stmt->fetchAll();
}

/**
 * Group financial data by Year -> Month with statistics
 */
function getGroupedFinancialData($data, $sub_type = 'invoices') {
    $grouped = [];
    foreach ($data as $item) {
        $date = strtotime($item['created_at']);
        $year = date('Y', $date);
        $month = date('m', $date);
        $monthName = date('F', $date);
        $translatedMonth = __($monthName);
        
        // Determine if it's an "In" (Credit) or "Out" (Debit) transaction
        $is_in = false;
        if ($sub_type == 'invoices') {
            $is_in = in_array($item['type'], ['redeem', 'deposit', 'payment']);
        } elseif ($sub_type == 'receipts') {
            $is_in = ($item['type'] == 0);
        } elseif ($sub_type == 'journal') {
            $is_in = ($item['type'] == 'credit');
        }
        
        $amount = (double)$item['amount'];
        
        if (!isset($grouped[$year])) {
            $grouped[$year] = [
                'count' => 0,
                'total_in' => 0,
                'total_out' => 0,
                'months' => []
            ];
        }
        
        if (!isset($grouped[$year]['months'][$month])) {
            $grouped[$year]['months'][$month] = [
                'label' => $translatedMonth,
                'count' => 0,
                'total_in' => 0,
                'total_out' => 0,
                'items' => []
            ];
        }
        
        // Update Year Stats
        $grouped[$year]['count']++;
        if ($is_in) $grouped[$year]['total_in'] += $amount;
        else $grouped[$year]['total_out'] += $amount;
        
        // Update Month Stats
        $grouped[$year]['months'][$month]['count']++;
        if ($is_in) $grouped[$year]['months'][$month]['total_in'] += $amount;
        else $grouped[$year]['months'][$month]['total_out'] += $amount;
        
        // Add Item
        $item['is_in'] = $is_in; // Inject for easier UI rendering
        $grouped[$year]['months'][$month]['items'][] = $item;
    }
    return $grouped;
}

