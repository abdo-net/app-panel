<?php
/**
 * Service Functions
 * Service activation, profile changes, and extensions
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sessions.php';
require_once __DIR__ . '/../../push/helper.php';

/**
 * Debug logging helper - only logs when DEBUG_MODE is true
 */
function debug_log($message) {
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        error_log($message);
    }
}



/**
 * Fetch available profiles for user
 */
function getAvailableProfiles($user_id) {
    if (!$user_id) return [];
    
    $db = get_db_connection();
    
    // Fetch User Site ID & Current Profile
    $stmtUser = $db->prepare("SELECT profile_id, site_id FROM sas_users WHERE id = ? LIMIT 1");
    $stmtUser->execute([$user_id]);
    $u = $stmtUser->fetch();
    if (!$u) return [];
    
    $current_profile_id = $u['profile_id'];
    $site_id = $u['site_id'];

    // SAS Logic: Filter by enabled, available_ucp, price > 0, type in (0,1), and site_id match
    $sql = "
        SELECT id, name, description, price, vat, traffic_amount, limit_traffic, limit_download, carry_over
        FROM sas_profiles 
        WHERE enabled = 1 
          AND available_ucp = 1 
          AND price > 0 
          AND type IN (0, 1)
          AND (site_id IS NULL OR site_id = ?)
        ORDER BY price ASC
    ";

    try {
        $stmt = $db->prepare($sql);
        $stmt->execute([$site_id]);
        $profiles = $stmt->fetchAll();
    } catch (Exception $e) {
        // Fallback if columns missing (older DB versions)
        error_log("getAvailableProfiles error: " . $e->getMessage());
        return [];
    }

    $result = [];
    foreach ($profiles as $p) {
        $traffic = 'غير محدود';
        if (($p['limit_traffic'] ?? 0) == 1 || ($p['limit_download'] ?? 0) == 1) {
            $traffic = formatBytes((double)($p['traffic_amount'] ?? 0) * 1024 * 1024);
        }
        
        $price = (double)($p['price'] ?? 0);
        $vat = (double)($p['vat'] ?? 0);
        $final_price = $price + ($price * $vat);

        $result[] = [
            'id' => $p['id'],
            'name' => $p['name'],
            'description' => $p['description'] ?? '',
            'price' => $final_price,
            'traffic' => $traffic,
            'carry_over' => (int)($p['carry_over'] ?? 0),
            'current' => ($p['id'] == $current_profile_id)
        ];
    }
    return $result;
}

/**
 * Check Service Change Eligibility
 * Returns: 'allowed', 'warning_data_loss', 'blocked'
 */
function checkServiceChangeStatus($user_id) {
    $db = get_db_connection();
    
    $stmtUser = $db->prepare("
        SELECT u.*, p.limit_traffic, p.carry_over 
        FROM sas_users u 
        JOIN sas_profiles p ON u.profile_id = p.id 
        WHERE u.id = ? LIMIT 1
    ");
    $stmtUser->execute([$user_id]);
    $user = $stmtUser->fetch();
    
    if (!$user) return ['status' => 'error', 'message' => 'user_not_found'];
    
    $is_expired = strtotime($user['expiration'] ?? '') <= time();
    $limit_traffic = $user['limit_traffic'] == 1;
    $carry_over = (int)($user['carry_over'] ?? 0);
    
    if ($carry_over == 1) {
        return ['status' => 'allowed'];
    }
    
    // Check traffic if not expired
    if (!$is_expired) {
        $traffic_depleted = false;
        if ($limit_traffic) {
            $stmtQuota = $db->prepare("SELECT SUM(rxtx_mbytes) as total FROM sas_quota WHERE user_id = ?");
            $stmtQuota->execute([$user_id]);
            $quota_total = (double)$stmtQuota->fetchColumn() * 1048576;
            
            $stmtTraffic = $db->prepare("SELECT SUM(rx_accounted + tx_accounted) as used FROM sas_user_traffic WHERE user_id = ?");
            $stmtTraffic->execute([$user_id]);
            $traffic_used = (double)$stmtTraffic->fetchColumn();
            
            $traffic_depleted = ($traffic_used >= $quota_total);
        }
        
        if (!$limit_traffic || !$traffic_depleted) {
            return ['status' => 'warning_data_loss'];
        }
    }
    
    return ['status' => 'allowed'];
}

/**
 * Check Activation/Renewal Status
 * Returns: 'allowed', 'warning_data_loss'
 */
function checkActivationStatus($user_id) {
    $db = get_db_connection();
    
    $stmtUser = $db->prepare("
        SELECT u.*, 
               p.carry_over, p.reset_expiration_on_activation, p.preserve_traffic_counters_expired
        FROM sas_users u 
        JOIN sas_profiles p ON u.profile_id = p.id 
        WHERE u.id = ? LIMIT 1
    ");
    $stmtUser->execute([$user_id]);
    $user = $stmtUser->fetch();
    
    if (!$user) return ['status' => 'error', 'message' => 'user_not_found'];
    
    $carry_over = (int)($user['carry_over'] ?? 0);
    $reset_exp = (int)($user['reset_expiration_on_activation'] ?? 0); // 0: Extend, 1: Reset
    $preserve = (int)($user['preserve_traffic_counters_expired'] ?? 0);
    $is_expired = (strtotime($user['expiration']) <= time());
    
    // Logic for Data Loss Warning:
    // Loss happens if:
    // 1. Carry Over is OFF (0) AND user has data AND user is NOT expired (or is expired but system resets anyway).
    // 2. actually, if Carry Over is OFF, it ALWAYS resets. The question is if there is data TO lose.
    
    // Check if user has remaining data
    $stmtQuotaSum = $db->prepare("SELECT SUM(rxtx_mbytes) FROM sas_quota WHERE user_id = ? AND effective_date <= NOW()");
    $stmtQuotaSum->execute([$user_id]);
    $total_quota = (double)$stmtQuotaSum->fetchColumn();
    
    $stmtTrafficSum = $db->prepare("SELECT SUM(rx_accounted + tx_accounted) FROM sas_user_traffic WHERE user_id = ?");
    $stmtTrafficSum->execute([$user_id]);
    $total_used = (double)$stmtTrafficSum->fetchColumn() / 1048576; // MB
    
    $remaining = $total_quota - $total_used;
    
    if ($remaining > 1) { // Threshold 1MB
        // If Carry Over is OFF, they lose data.
        if ($carry_over == 0) {
            return ['status' => 'warning_data_loss'];
        }
        
        // If Carry Over is ON, but expired AND preserve is OFF -> Lose data
        if ($carry_over == 1 && $is_expired && $preserve == 0) {
             return ['status' => 'warning_data_loss'];
        }
    }
    
    return ['status' => 'allowed'];
}

/**
 * Change User Service (Profile) - SAS Compatible
 * This is a FREE profile change (no charging).
 * User must be expired to change. After change, user needs to activate separately.
 */
function changeUserService($user_id, $new_profile_id, $confirmed = false) {
    $db = get_db_connection();
    
    // 1. Get User and Current Profile
    $stmtUser = $db->prepare("
        SELECT u.*, p.name as current_profile_name, p.limit_traffic, p.carry_over 
        FROM sas_users u 
        JOIN sas_profiles p ON u.profile_id = p.id 
        WHERE u.id = ? LIMIT 1
    ");
    $stmtUser->execute([$user_id]);
    $user = $stmtUser->fetch();
    
    if (!$user) return ['status' => 'error', 'message' => 'المستخدم غير موجود'];
    
    // 2. Get New Profile
    $stmtProfile = $db->prepare("SELECT * FROM sas_profiles WHERE id = ? LIMIT 1");
    $stmtProfile->execute([$new_profile_id]);
    $profile = $stmtProfile->fetch();
    
    if (!$profile) return ['status' => 'error', 'message' => 'الباقة غير موجودة'];
    
    // 3. Check if same profile
    if ($user['profile_id'] == $new_profile_id) {
        return ['status' => 'error', 'message' => 'أنت بالفعل على هذه الباقة'];
    }
    
    // 4. Check User Status (SAS blocks if user is still active)
    $is_expired = strtotime($user['expiration'] ?? '') <= time();
    $limit_traffic = $user['limit_traffic'] == 1;
    
    // Calculate traffic status if traffic limited
    $traffic_depleted = false;
    if ($limit_traffic) {
        $stmtQuota = $db->prepare("SELECT SUM(rxtx_mbytes) as total FROM sas_quota WHERE user_id = ?");
        $stmtQuota->execute([$user_id]);
        $quota_total = (double)$stmtQuota->fetchColumn() * 1048576;
        
        $stmtTraffic = $db->prepare("SELECT SUM(rx_accounted + tx_accounted) as used FROM sas_user_traffic WHERE user_id = ?");
        $stmtTraffic->execute([$user_id]);
        $traffic_used = (double)$stmtTraffic->fetchColumn();
        
        $traffic_depleted = ($traffic_used >= $quota_total);
    }
    
    // SAS Logic Modified:
    // 1. If carry_over == 1 -> Allow always (preserve traffic).
    // 2. If carry_over == 0 -> Block only if active AND has traffic AND not confirmed.
    
    $allow_change = false;
    $warning_required = false;
    $current_carry_over = (int)($user['carry_over'] ?? 0);
    
    if ($current_carry_over == 1) {
        // Condition 1: Carry over active -> Allow
        $allow_change = true;
    } else {
        // Condition 2: No Carry over
        if (!$is_expired && (!$limit_traffic || !$traffic_depleted)) {
            // Active and has data -> Warning needed
            $warning_required = true;
        } else {
            // Expired or no data -> Allow
            $allow_change = true;
        }
    }
    
    if ($warning_required && !$confirmed) {
        return ['status' => 'error_confirmation', 'message' => 'الباقة الحالية لا تدعم الترحيل. ستفقد الميجابايتس المتبقية عند التغيير. هل أنت متأكد؟'];
    }
    // If warning required but confirmed, proceed (allow_change will be effectively true)

    
    // 5. Check Price Validity (SAS validates price > 0)
    $price = (double)$profile['price'];
    if ($price <= 0) {
        return ['status' => 'error', 'message' => 'سعر الباقة غير صالح'];
    }
    
    try {
        $db->beginTransaction();
        
        // 6. Update User - Set profile and expiration = NOW() (SAS style)
        $stmtUpdate = $db->prepare("UPDATE sas_users SET profile_id = ?, expiration = NOW() WHERE id = ?");
        $stmtUpdate->execute([$new_profile_id, $user_id]);
        
        // 7. Check setting for traffic reset
        $reset_traffic = getSettings('adv_reset_traffic_on_profile_change');
        if ($reset_traffic === '1' || $reset_traffic === 'true') {
            // SAS Style: Instead of deleting, we add a negative quota to zero out the balance
            // This preserves history and matches SAS backend logic
            $stmtQuotaSum = $db->prepare("SELECT SUM(rxtx_mbytes) as total_m FROM sas_quota WHERE user_id = ? AND effective_date <= NOW()");
            $stmtQuotaSum->execute([$user_id]);
            $total_q_m = (double)$stmtQuotaSum->fetchColumn();

            $stmtTrafficSum = $db->prepare("SELECT SUM(rx_accounted + tx_accounted) as used_b FROM sas_user_traffic WHERE user_id = ?");
            $stmtTrafficSum->execute([$user_id]);
            $used_b = (double)$stmtTrafficSum->fetchColumn();
            $used_m = $used_b / 1048576;

            $remaining_m = $total_q_m - $used_m;

            if ($remaining_m != 0) {
                $stmtReset = $db->prepare("INSERT INTO sas_quota (user_id, rxtx_mbytes, rx_mbytes, tx_mbytes, uptime, effective_date) VALUES (?, ?, 0, 0, 0, NOW())");
                $stmtReset->execute([$user_id, ($remaining_m * -1)]);
                debug_log("changeUserService: Traffic reset applied (Negative quota: " . ($remaining_m * -1) . " MB)");
            }
        }
        
        // 8. Create History Record (SAS style)
        $manager_id = (int)($user['parent_id'] ?? 0);
        try {
            $stmtHistory = $db->prepare("INSERT INTO sas_users_history (event, user_id, description, created_at, created_by_manager_id) VALUES (?, ?, ?, NOW(), ?)");
            $stmtHistory->execute(['change service', $user_id, '(UCP) changed user service from ' . $user['current_profile_name'] . ' to ' . $profile['name'], 0]);
        } catch (Exception $e) {
            // History table might not have created_by_manager_id or might not exist
            try {
                $stmtHistory = $db->prepare("INSERT INTO sas_users_history (event, user_id, description, created_at) VALUES (?, ?, ?, NOW())");
                $stmtHistory->execute(['change service', $user_id, '(UCP) changed user service from ' . $user['current_profile_name'] . ' to ' . $profile['name']]);
            } catch (Exception $e2) {}
        }
        
        // 9. Disconnect User
        disconnectUser($user['username'], $user_id, 0);
        
        $db->commit();
        // 10. Trigger Immediate Push Notification
        sendImmediatePush($user['username'], 'تغيير الخدمة ⚙️', 'تم تغيير اشتراكك إلى خدمة "' . $profile['name'] . '" بنجاح.', 'index.php?tab=home', 'srvchange_notify');

        return ['status' => 'success', 'message' => 'تم تغيير الباقة بنجاح. يرجى تفعيل الباقة الجديدة للبدء.'];
    } catch (Exception $e) {
        $db->rollBack();
        return ['status' => 'error', 'message' => 'فشل تغيير الباقة: ' . $e->getMessage()];
    }
}

/**
 * Activate/Renew Current Account (SAS Logic Alignment)
 */
function activateUserService($user_id, $confirmed = false) {
    $db = get_db_connection();
    
    debug_log("activateUserService: Starting for user_id: " . $user_id);
    
    // 0. Pre-check for Data Loss Warning (if not confirmed)
    if (!$confirmed) {
        $check = checkActivationStatus($user_id);
        if ($check['status'] === 'warning_data_loss') {
            return ['status' => 'error_warning', 'message' => 'سيتم فقدان الميجابايتس المتبقية لأن الباقة لا تدعم الترحيل. هل أنت متأكد؟'];
        }
    }

    // 1. Fetch User & Profile Details + SAS Specific Flags
    $stmtUser = $db->prepare("
        SELECT u.*, 
               p.name as profile_name, p.price, p.vat, 
               p.expiration_amount, p.expiration_unit, 
               p.traffic_amount, p.limit_traffic, p.limit_download, p.limit_upload, p.limit_expiration,
               p.carry_over, p.reset_expiration_on_activation, 
               p.quota_addition_date, p.preserve_traffic_counters_expired,
               p.download_amount, p.upload_amount,
               p.limit_uptime, p.uptime_amount, p.uptime_unit
        FROM sas_users u 
        JOIN sas_profiles p ON u.profile_id = p.id 
        WHERE u.id = ? LIMIT 1
    ");
    $stmtUser->execute([$user_id]);
    $user = $stmtUser->fetch();
    
    if (!$user) {
        return ['status' => 'error', 'message' => 'فشل العثور على بيانات المستخدم'];
    }
    
    // 2. Validate Price & Balance
    $price = (double)($user['price'] ?? 0);
    $vat = (double)($user['vat'] ?? 0);
    $final_price = $price + ($price * $vat);
    
    if ($final_price <= 0) {
        return ['status' => 'error', 'message' => 'سعر الباقة غير صالح'];
    }
    
    $balance = getUserBalance($user_id);
    if ($balance < $final_price) {
        return ['status' => 'error', 'message' => 'رصيدك غير كافٍ. المطلوب: ' . number_format($final_price) . ' ' . getCurrency()];
    }

    try {
        $db->beginTransaction();
        
        // 3. Check for Debts (SAS Logic)
        $debt_days = 0;
        $debt_traffic = 0; // rxtx
        $debt_rx = 0;
        $debt_tx = 0;
        
        $stmtDebt = $db->prepare("SELECT * FROM sas_users_debts WHERE user_id = ?");
        $stmtDebt->execute([$user_id]);
        while($d = $stmtDebt->fetch()) {
            $debt_days += (int)$d['days'];
            $debt_traffic += (double)$d['rxtx_mb'];
            $debt_rx += (double)$d['rx_mb'];
            $debt_tx += (double)$d['tx_mb'];
        }
        
        if ($debt_days > 0 || $debt_traffic > 0 || $debt_rx > 0 || $debt_tx > 0) {
            debug_log("activateUserService: Found Debts - Days: $debt_days, Traffic: $debt_traffic MB");
            // Clear debts as they will be deducted
            $db->prepare("DELETE FROM sas_users_debts WHERE user_id = ?")->execute([$user_id]);
        }

        // 4. Calculate Expiration (SAS Logic)
        $old_expiration = $user['expiration'];
        $is_expired = (strtotime($old_expiration) <= time());
        
        if ($user['limit_expiration'] == 1) {
            $exp_amount = (int)($user['expiration_amount'] ?? 1);
            $exp_unit = (int)($user['expiration_unit'] ?? 1); // 0=days, 1=months, 2=hours
            
            $unit_str = 'days';
            if ($exp_unit === 1) $unit_str = 'months';
            if ($exp_unit === 2) $unit_str = 'hours';
            
            $base_time = time(); // Default start from NOW
            
            // If reset_expiration_on_activation is 0 AND user is NOT expired => Extend from old expiration
            if ($user['reset_expiration_on_activation'] == 0 && !$is_expired) {
                $base_time = strtotime($old_expiration);
                debug_log("activateUserService: Extending from Old Expiration: $old_expiration");
            } else {
                debug_log("activateUserService: Starting new expiration from NOW");
            }
            
            // Calculate new date
            $new_expiration_ts = strtotime("+$exp_amount $unit_str", $base_time);
            
            // Deduct Debt Days
            if ($debt_days > 0) {
                $new_expiration_ts = strtotime("-$debt_days days", $new_expiration_ts);
                debug_log("activateUserService: Deducted $debt_days debt days");
            }
            
            $new_expiration = date('Y-m-d H:i:s', $new_expiration_ts);
            
            // Fixed Expiration Time Logic (If applicable, SAS checks 'fixed_expiration_time')
            // ... (Skipped custom Profile Logic for brevity unless requested)

            $db->prepare("UPDATE sas_users SET expiration = ? WHERE id = ?")->execute([$new_expiration, $user_id]);
        }

        // 5. Quota & Carry Over Logic (SAS Logic)
        $carry_over = (int)($user['carry_over'] ?? 0);
        $preserve_expired = (int)($user['preserve_traffic_counters_expired'] ?? 0);
        
        // Determine whether to RESET existing quota
        $should_reset = false;
        
        if ($carry_over == 0) {
            $should_reset = true; // Always reset if carry over is OFF
        } elseif ($carry_over == 1 && $is_expired && $preserve_expired == 0) {
            $should_reset = true; // Reset if expired AND preserve is OFF
        }
        
        if ($should_reset) {
            debug_log("activateUserService: Resetting Quota (CarryOver=$carry_over)");
            // Calculate remaining negative quota needed (SAS Style)
            // Get current NET balance
             $stmtQuotaSum = $db->prepare("SELECT SUM(rxtx_mbytes) FROM sas_quota WHERE user_id = ? AND effective_date <= NOW()");
             $stmtQuotaSum->execute([$user_id]);
             $total_quota = (double)$stmtQuotaSum->fetchColumn();
             
             $stmtTrafficSum = $db->prepare("SELECT SUM(rx_accounted + tx_accounted) FROM sas_user_traffic WHERE user_id = ?");
             $stmtTrafficSum->execute([$user_id]);
             $total_used = (double)$stmtTrafficSum->fetchColumn() / 1048576; // Convert to MB
             
             $remaining = $total_quota - $total_used;
             
             if (abs($remaining) > 0.1) {
                 // Zero it out
                 $stmtReset = $db->prepare("INSERT INTO sas_quota (user_id, rxtx_mbytes, rx_mbytes, tx_mbytes, uptime, effective_date) VALUES (?, ?, 0, 0, 0, NOW())");
                 $stmtReset->execute([$user_id, ($remaining * -1)]);
             }
             
             // Reset Daily Traffic if enabled
             if (($user['reset_daily_traffic'] ?? 0) == 1) {
                 $db->prepare("UPDATE sas_user_traffic SET rx_accounted=0, tx_accounted=0, uptime=0 WHERE user_id=? AND date=CURDATE()")->execute([$user_id]);
             }
        }
        
        // 6. Add New Quota
        $quota_rxtx = $user['traffic_amount'] ?? 0;
        $quota_rx = $user['download_amount'] ?? 0;
        $quota_tx = $user['upload_amount'] ?? 0;
        $quota_uptime = 0;
        
        if ($user['limit_uptime'] == 1) {
            $u_amount = (int)$user['uptime_amount'];
            $u_unit = (int)$user['uptime_unit']; // 0=mins, 1=hours
            $quota_uptime = ($u_unit == 1) ? ($u_amount * 3600) : ($u_amount * 60);
        }

        // Deduct Debt from new Quota
        if ($debt_traffic > 0) $quota_rxtx -= $debt_traffic;
        if ($debt_rx > 0) $quota_rx -= $debt_rx;
        if ($debt_tx > 0) $quota_tx -= $debt_tx;
        
        // Effective Date Calculation
        $effective_date = date('Y-m-d H:i:s');
        // If 'quota_addition_date' is 1 AND user was NOT expired => effective date starts from OLD Expiration
        if (($user['quota_addition_date'] ?? 0) == 1 && !$is_expired) {
            $effective_date = $old_expiration;
            debug_log("activateUserService: Quota Effective Date set to Old Expiration: $effective_date");
        }

        if ($quota_rxtx > 0 || $quota_rx > 0 || $quota_tx > 0 || $quota_uptime > 0) {
            $stmtAddQuota = $db->prepare("INSERT INTO sas_quota (user_id, rxtx_mbytes, rx_mbytes, tx_mbytes, uptime, effective_date) VALUES (?, ?, ?, ?, ?, ?)");
            $stmtAddQuota->execute([$user_id, $quota_rxtx, $quota_rx, $quota_tx, $quota_uptime, $effective_date]);
        }
        
        // 7. Financial Transactions (Invoice & Journal)
        // Correct attribution for Self-Renewal (UCP) -> ID 0
        $manager_id = 0; 
        $invoice_num = generateInvoiceNumber($manager_id);
        
        $desc = "تجديد باقة: " . $user['profile_name'];
        if ($debt_days > 0) $desc .= " (خصم دين: $debt_days يوم)";
        
        // Invoice
        $stmtInv = $db->prepare("
            INSERT INTO sas_users_invoices 
            (user_id, amount, value, description, type, invoice_number, paid, paid_on, due_date, created_at, created_by, vat, qty, unit_price, payment_method, discount) 
            VALUES (?, ?, ?, ?, 'purchase', ?, 1, NOW(), NOW(), NOW(), ?, ?, 1, ?, 'balance', 0)
        ");
        $stmtInv->execute([$user_id, $final_price, $final_price, $desc, $invoice_num, $manager_id, $vat, $price]);
        
        // Journal
        $stmtAcc = $db->prepare("SELECT id FROM sas_users_accounts WHERE user_id = ? AND name = 'cash' LIMIT 1");
        $stmtAcc->execute([$user_id]);
        $account_id = $stmtAcc->fetchColumn();
        
        $stmtSysAcc = $db->prepare("SELECT id FROM sas_users_accounts WHERE user_id = 0 AND name = 'cash' LIMIT 1");
        $stmtSysAcc->execute([]);
        $sys_account_id = $stmtSysAcc->fetchColumn() ?: 0;
        
        if ($account_id) {
            $stmtJrnl = $db->prepare("INSERT INTO sas_users_journal (cr, dr, amount, comment, created_at, created_by) VALUES (?, ?, ?, ?, NOW(), ?)");
            $stmtJrnl->execute([$sys_account_id, $account_id, $final_price, 'Service Renewal: ' . $user['profile_name'], 0]);
        }

        // 8. Disconnect User
        disconnectUser($user['username'], $user_id, 0);
        
        // 9. Clear Profile Notifications
        $db->prepare("DELETE FROM sas_users_profile_notifications WHERE user_id = ?")->execute([$user_id]);
        
        $db->commit();
        
        // 10. Notifications
        sendImmediatePush($user['username'], 'تجديد الاشتراك ✅', 'تم تجديد اشتراكك بنجاح حتى ' . $new_expiration, 'index.php?tab=home', 'renewal_notify');
        
        return ['status' => 'success', 'message' => 'تم تجديد الباقة بنجاح'];

    } catch (Exception $e) {
        $db->rollBack();
        debug_log("activateUserService: ERROR - " . $e->getMessage());
        return ['status' => 'error', 'message' => 'فشل التجديد: ' . $e->getMessage()];
    }
}

/**
 * Activate with Voucher
 */
function activateWithVoucher($user_id, $pin) {
    $redeem_result = redeemCard($pin, $user_id);
    if ($redeem_result['status'] !== 'success') {
        return $redeem_result;
    }
    
    $activate_result = activateUserService($user_id);
    if ($activate_result['status'] !== 'success') {
        return ['status' => 'error', 'message' => 'تم الشحن لكن فشل التفعيل: ' . $activate_result['message']];
    }
    
    return ['status' => 'success', 'message' => 'تم الشحن والتفعيل بنجاح!'];
}

/**
 * Get Available Extensions
 */
function getAvailableExtensions($user_id) {
    return [];
}

/**
 * Extend User Service
 */
function extendUserService($user_id, $ext_id) {
    return ['status' => 'error', 'message' => 'هذه الخاصية غير مفعلة حالياً'];
}
