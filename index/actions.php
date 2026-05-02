<?php
/**
 * Logic and Action Handler - SAS Compatible
 */

require_once 'includes/bootstrap.php';
require_once 'includes/functions/admin_notifications.php';

// Handle Logout
if (isset($_GET['logout'])) {
    clearRememberCookie();
    unset($_SESSION['user']);
    header("Location: index.php?nologin=1");
    exit;
}

// 1. Attempt Cookie-based Persistent Login
if (!isset($_SESSION['user'])) {
    verifyRememberCookie();
}

// 2. Attempt Auto-Login
$auth = null;
$skip_autologin = isset($_GET['nologin']);
if (!isset($_SESSION['user']) && !$skip_autologin) {
    $auth = attemptAutoLogin();
    if ($auth['status'] === 'success') {
        session_regenerate_id(true);
        $_SESSION['user'] = $auth['user'];
    }
}

// Handle Manual Login Submission
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'])) {
    if (isRateLimited('login', 5, 300)) {
        $error = __('too_many_login_attempts');
    } else {
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!validateCSRFToken($csrf_token)) {
            $error = __('csrf_error');
        } else {
            $manualAuth = attemptManualLogin($_POST['username'], $_POST['password']);
            if ($manualAuth['status'] === 'success') {
                resetRateLimit('login');
                session_regenerate_id(true);
                $_SESSION['user'] = $manualAuth['user'];
                header("Location: index.php");
                exit;
            } else {
                incrementRateLimit('login');
                $error = __('login_failed');
            }
        }
    }
}

$user = isset($_SESSION['user']) ? $_SESSION['user'] : null;

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user && isset($_POST['action'])) {
    if (defined('DEBUG_MODE') && DEBUG_MODE) error_log("index.php: POST request received - action: " . $_POST['action']);
    
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($csrf_token)) {
        if (defined('DEBUG_MODE') && DEBUG_MODE) error_log("index.php: CSRF validation FAILED for action: " . $_POST['action']);
        $_SESSION['action_response'] = [
            'action' => 'security_error',
            'result' => ['status' => 'error', 'message' => __('csrf_error')]
        ];
        header("Location: index.php?tab=" . ($_GET['tab'] ?? 'home'));
        exit;
    }
    
    if (defined('DEBUG_MODE') && DEBUG_MODE) error_log("index.php: CSRF validation passed for action: " . $_POST['action']);
    $action = $_POST['action'];
    $response = null;
    $tab = isset($_GET['tab']) ? $_GET['tab'] : 'home';

    switch ($action) {
        case 'recharge':
            if (isRateLimited('recharge', 5, 300)) {
                $response = ['status' => 'error', 'message' => __('too_many_attempts')];
            } else {
                $pin = sanitizePIN($_POST['pin'] ?? '');
                $response = redeemCard($pin, $user['id']);
                if ($response['status'] === 'error') incrementRateLimit('recharge');
                else resetRateLimit('recharge');
            }
            break;
        case 'kick_session':
            $response = disconnectUser($user['username'], $user['id']);
            break;
        case 'update_profile':
            $safe_data = [
                'email' => $_POST['email'] ?? '',
                'phone' => preg_replace('/[^0-9+]/', '', $_POST['phone'] ?? ''),
                'company' => sanitizeInput($_POST['company'] ?? ''),
                'address' => sanitizeInput($_POST['address'] ?? ''),
                'password' => $_POST['password'] ?? ''
            ];
            
            $response = updateUserData($user['id'], $safe_data);
            break;
        case 'activate_service':
            $confirmed = isset($_POST['confirmed']) && $_POST['confirmed'] == '1';
            $response = activateUserService($user['id'], $confirmed);
            break;
        case 'check_activation':
            // Verify session valid for AJAX
            if (!$user) {
                echo json_encode(['status' => 'error', 'message' => 'session_expired']);
                exit;
            }
            $status = checkActivationStatus($user['id']);
            header('Content-Type: application/json');
            echo json_encode($status);
            exit;
        case 'change_service':
            $new_profile_id = filter_var($_POST['new_profile_id'] ?? 0, FILTER_VALIDATE_INT);
            $confirmed = isset($_POST['confirmed']) && $_POST['confirmed'] == '1';
            
            if ($new_profile_id === false || $new_profile_id <= 0) {
                $response = ['status' => 'error', 'message' => __('invalid_profile')];
            } else {
                $response = changeUserService($user['id'], $new_profile_id, $confirmed);
            }
            break;
        case 'check_service_change':
            // Verify session valid for AJAX
            if (!$user) {
                echo json_encode(['status' => 'error', 'message' => 'session_expired']);
                exit;
            }
            $status = checkServiceChangeStatus($user['id']);
            header('Content-Type: application/json');
            echo json_encode($status);
            exit;

        case 'extend_service':
            $extension_id = filter_var($_POST['extension_id'] ?? 0, FILTER_VALIDATE_INT);
            if ($extension_id === false || $extension_id <= 0) {
                $response = ['status' => 'error', 'message' => __('invalid_extension')];
            } else {
                $response = extendUserService($user['id'], $extension_id);
            }
            break;
        case 'activate_with_voucher':
            $pin = sanitizePIN($_POST['voucher_pin'] ?? '');
            $response = activateWithVoucher($user['id'], $pin);
            $tab = 'activate';
            break;
        case 'switch_account':
            $target_username = $_POST['target_username'] ?? '';
            $target_password = $_POST['target_password'] ?? '';
            $target_auth = attemptManualLogin($target_username, $target_password);
            if ($target_auth['status'] === 'success') {
                $target_user = $target_auth['user'];
                if (!empty($user['phone']) && $user['phone'] !== 'N/A' && $user['phone'] === $target_user['phone']) {
                    $_SESSION['user'] = $target_user;
                    $_SESSION['action_response'] = [
                        'action' => 'switch_account',
                        'result' => ['status' => 'success', 'message' => __('switch_success')]
                    ];
                    header("Location: index.php");
                    exit;
                } else {
                    $response = ['status' => 'error', 'message' => __('switch_fail_phone')];
                }
            } else {
                $response = ['status' => 'error', 'message' => __('login_failed')];
            }
            break;
    }

    if ($response) {
        $_SESSION['action_response'] = ['action' => $action, 'result' => $response];
        header("Location: index.php?tab=" . $tab);
        exit;
    }
}

// Extract response from session if exists
$action_res = $_SESSION['action_response'] ?? null;
unset($_SESSION['action_response']);

$recharge_msg = ($action_res && $action_res['action'] == 'recharge') ? $action_res['result'] : '';
$kick_msg = ($action_res && $action_res['action'] == 'kick_session') ? $action_res['result'] : '';
$profile_msg = ($action_res && $action_res['action'] == 'update_profile') ? $action_res['result'] : '';
$activation_msg = ($action_res && ($action_res['action'] == 'activate_service' || $action_res['action'] == 'activate_with_voucher')) ? $action_res['result'] : '';
$service_change_msg = ($action_res && $action_res['action'] == 'change_service') ? $action_res['result'] : '';
$extension_msg = ($action_res && $action_res['action'] == 'extend_service') ? $action_res['result'] : '';

$stats = $user ? getUserStats($user['id']) : null;
$linked_accounts = ($user && $stats) ? getLinkedAccounts($user['id'], $stats['phone']) : [];

// Check for Admin Events on Page Load (Optional, but good for immediate feedback)
if ($user) {
    checkRemoteAdminEvents($user['id']);
}

// Fetch lists for the UI
$available_profiles = $user ? getAvailableProfiles($user['id']) : [];
$available_extensions = $user ? getAvailableExtensions($user['id']) : [];

// Fetch Push Rules Configuration
$push_rules = [
    'whatsapp' => ['enabled' => false, 'link' => ''],
    'expiry' => ['enabled' => false, 'threshold' => 5],
    'low_data' => ['enabled' => false, 'threshold' => 10]
];

if ($user) {
    try {
        $db = get_db_connection();
        $stmt = $db->query("SELECT rule_key, is_enabled, msg_body, threshold FROM sas_push_rules WHERE rule_key IN ('whatsapp_support', 'expiry_warning', 'low_data_warning')");
        $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rules as $row) {
            if ($row['rule_key'] === 'whatsapp_support') {
                $push_rules['whatsapp']['enabled'] = ((int)$row['is_enabled'] === 1);
                $push_rules['whatsapp']['link'] = trim($row['msg_body']);
            } elseif ($row['rule_key'] === 'expiry_warning') {
                $push_rules['expiry']['enabled'] = ((int)$row['is_enabled'] === 1);
                $push_rules['expiry']['threshold'] = (int)$row['threshold'];
            } elseif ($row['rule_key'] === 'low_data_warning') {
                $push_rules['low_data']['enabled'] = ((int)$row['is_enabled'] === 1);
                $push_rules['low_data']['threshold'] = (int)$row['threshold'];
            }
        }
    } catch (PDOException $e) {}
}
$whatsapp_config = $push_rules['whatsapp'];

// Active Tab logic
$allowed_tabs = ['home', 'sessions', 'invoices', 'recharge', 'profiles', 'activate', 'settings'];
$tab = (isset($_GET['tab']) && in_array($_GET['tab'], $allowed_tabs, true)) ? $_GET['tab'] : 'home';
