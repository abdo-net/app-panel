<?php
session_start();
require_once '../config.php';
require_once '../includes/BackupManager.php';

// Check if user is logged in
if (!isset($_SESSION['manager_logged_in']) || $_SESSION['manager_logged_in'] !== true) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

$action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');
$manager = new BackupManager($servername, $username, $password, $dbname, dirname(__DIR__));

// Release session lock early so other pages aren't blocked during slow cloud operations
session_write_close();

try {
    switch ($action) {
        case 'dashboard_stats':
            header('Content-Type: application/json');
            echo json_encode($manager->getDashboardStats());
            break;

        case 'list_local':
            header('Content-Type: application/json');
            echo json_encode($manager->listLocalBackups());
            break;

        case 'list_cloud':
            header('Content-Type: application/json');
            echo json_encode($manager->listCloudBackups());
            break;

        case 'get_quota':
            header('Content-Type: application/json');
            echo json_encode($manager->getCloudQuota());
            break;

        case 'create':
            if ($manager->isLocked('backup') || $manager->isLocked('auto_backup')) {
                die(json_encode(['status' => 'error', 'message' => 'هناك عملية نسخ أخرى قيد التنفيذ حالياً.']));
            }
            if (!$manager->acquireLock('backup')) {
                 die(json_encode(['status' => 'error', 'message' => 'فشل في الحصول على قفل العملية.']));
            }
            
            set_time_limit(300); 
            
            $result = $manager->createBackup();
            
            if ($result['status'] === 'success') {
                $upload_to_cloud = isset($_POST['upload_to_cloud']) && $_POST['upload_to_cloud'] == 'true';
                $local_only = isset($_POST['local_only']) && $_POST['local_only'] == 'true';
                $config = $manager->getConfig();
                
                $should_upload = $upload_to_cloud;
                if (!isset($_POST['upload_to_cloud'])) {
                    $should_upload = $config['auto_upload'];
                }

                if ($should_upload && !$local_only) {
                    $uploadRes = $manager->uploadToCloud($result['filename']);
                }
                
                $manager->purgeLocalBackups();
                $manager->releaseLock('backup');
                echo 'success'; // Match DMA text response
            } else {
                $manager->releaseLock('backup');
                echo $result['message'];
            }
            break;

        case 'save_settings':
        case 'save_config':
            $new_config = array();
            
            // Boolean fields
            $new_config['auto_backup'] = (isset($_POST['auto_backup']) && ($_POST['auto_backup'] === 'true' || $_POST['auto_backup'] == '1')) ? true : false;
            $new_config['auto_upload'] = (isset($_POST['auto_upload']) && ($_POST['auto_upload'] === 'true' || $_POST['auto_upload'] == '1')) ? true : false;
            
            // String fields
            if (isset($_POST['backup_time'])) {
                $new_config['backup_time'] = preg_replace('/[^0-9:]/', '', $_POST['backup_time']);
            }
            if (isset($_POST['backup_interval'])) {
                $new_config['backup_interval'] = $_POST['backup_interval'];
            }
            if (isset($_POST['custom_times']) && is_array($_POST['custom_times'])) {
                $new_config['custom_times'] = array_map(function($t) { return preg_replace('/[^0-9:]/', '', $t); }, $_POST['custom_times']);
            }
            if (isset($_POST['optimize_db'])) {
                $new_config['optimize_db'] = $_POST['optimize_db'] === 'true' || $_POST['optimize_db'] == '1';
            }
            if (isset($_POST['notify_enabled'])) {
                $new_config['notify_enabled'] = $_POST['notify_enabled'] === 'true' || $_POST['notify_enabled'] == '1';
            }
            if (isset($_POST['rclone_remote'])) {
                $new_config['rclone_remote'] = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['rclone_remote']);
            }
            if (isset($_POST['cloud_folder'])) {
                $new_config['cloud_folder'] = preg_replace('/[^a-zA-Z0-9_\/-]/', '', $_POST['cloud_folder']);
            }
            
            // Integer fields
            if (isset($_POST['local_retention'])) {
                $new_config['local_retention'] = max(1, min(100, intval($_POST['local_retention'])));
            }
            if (isset($_POST['cloud_retention'])) {
                $new_config['cloud_retention'] = max(1, min(100, intval($_POST['cloud_retention'])));
            }
            
            $result = $manager->saveConfig($new_config);
            
            // إضافة/حذف Cron تلقائياً باستخدام sudo (مثل user_ajax.php)
            if ($result && isset($new_config['auto_backup'])) {
                $script_path = __DIR__ . '/../cron_manager.php';
                $cronAction = $new_config['auto_backup'] ? 'add' : 'remove';
                
                // للحصول على تعدد المواعيد، نقوم الآن بتشغيل Cron كل دقيقة وهو يفحص القواعد داخلياً
                $schedule = '* * * * *'; 
                
                // استخدام مسار PHP للنظام
                $php_bin = '/usr/bin/php'; 
                if (!file_exists($php_bin) && file_exists('/usr/local/bin/php')) {
                    $php_bin = '/usr/local/bin/php';
                }
                
                // تنفيذ الأمر - نحاول بدون sudo أولاً ثم مع sudo كحل أخير إذا فشل
                $schedule_arg = escapeshellarg($schedule);
                $command = "$php_bin $script_path manage backup $cronAction $schedule_arg";
                
                $output = shell_exec($command);
                
                // تسجيل النتيجة للديماج
                $debug_log = __DIR__ . '/../logs/cron_setup_debug.log';
                $log_msg = "[" . date('Y-m-d H:i:s') . "] Command: $command\nOutput: $output\n";
                @file_put_contents($debug_log, $log_msg, FILE_APPEND);
                
                if (!$output || strpos($output, '"success":true') === false) {
                    $sudo_command = "sudo " . $command;
                    shell_exec($sudo_command);
                }
            }
            
            echo $result ? 'success' : 'فشل حفظ الإعدادات';
            break;


        case 'upload_local':
            // Check file upload error
            if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
                die(json_encode(['status' => 'error', 'message' => 'فشل رفع الملف. تأكد من حجم الملف.']));
            }
            
            $file = $_FILES['backup_file'];
            $filename = basename($file['name']);
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            
            // Validate extension
            $allowed = ['gz', 'sql'];
            if (!in_array($ext, $allowed)) {
                 // Check for .sql.gz double extension
                 if (!preg_match('/\.sql\.gz$/i', $filename)) {
                    die(json_encode(['status' => 'error', 'message' => 'نوع الملف غير مدعوم. المسموح: sql, sql.gz']));
                 }
            }
            
            $targetPath = dirname(__DIR__) . '/backups/' . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                echo json_encode(['status' => 'success', 'message' => 'تم رفع الملف بنجاح']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'فشل نقل الملف إلى مجلد النسخ الاحتياطي']);
            }
            break;

        case 'upload_cloud':
            $filename = basename($_POST['filename'] ?? '');
            $backupDir = dirname(__DIR__) . '/backups/';
            if (!$filename || !file_exists($backupDir . $filename)) {
                echo json_encode(['status' => 'error', 'message' => 'الملف غير موجود']);
                break;
            }

            // Create a progress file
            $progressFile = sys_get_temp_dir() . '/upload_progress_' . md5($filename) . '.log';
            if (file_exists($progressFile)) @unlink($progressFile);

            if ($manager->uploadToCloudBackground($filename, $progressFile)) {
                echo json_encode(['status' => 'success', 'message' => 'بدأ الرفع في الخلفية', 'progress_key' => md5($filename)]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'فشل بدء عملية الرفع']);
            }
            break;

        case 'check_progress':
            $key = $_POST['key'] ?? '';
            if (!$key) {
                echo json_encode(['progress' => 0, 'text' => '...']);
                exit;
            }
            
            $progressFile = sys_get_temp_dir() . '/upload_progress_' . $key . '.log';
            
            if (!file_exists($progressFile)) {
                // Not started or finished and deleted?
                // For now assuming starting
                echo json_encode(['progress' => 0, 'text' => 'جاري البدء...']);
                exit;
            }
            
            // Read lines to find stats
            // Rclone log example: Transferred: 10M / 100M, 10%, 1M/s, ETA 1m30s
            $lines = file($progressFile);
            $lastLines = array_slice($lines, -10); // Check last 10 lines
            $progress = 0;
            $text = "جاري الرفع...";
            $finished = false;
            
            foreach ($lastLines as $line) {
                // Rclone stats one-line: 2024/02/13 19:00:00 [40%] 1.2MiB/s, 10.5MiB / 20.0MiB, ETA 8s
                if (preg_match('/\[(\d+)%\]/', $line, $matches)) {
                    $progress = intval($matches[1]);
                    $text = "تم رفع " . $progress . "%";
                }
                
                // Transferred: 1 / 1, 100%
                if (strpos($line, 'Transferred:') !== false && strpos($line, '100%') !== false) {
                    $progress = 100;
                    $finished = true;
                }

                // Check for generic completion keywords
                // "Copied (new)" or "Transferred" (at the end of stats report)
                if (strpos($line, 'Copied') !== false || strpos($line, 'Checks: 1 / 1, 100%') !== false) {
                    $progress = 100;
                    $finished = true;
                }
            }

            // Fallback: If progress is high and file hasn't changed for 10 seconds, assume it's ended
            if (!$finished && $progress >= 95 && (time() - filemtime($progressFile) > 10)) {
                $progress = 100;
                $finished = true;
            }
            
            echo json_encode(['progress' => $progress, 'text' => $text, 'finished' => $finished]);
            break;

        case 'delete':
            // حماية من Path Traversal - استخدام basename فقط
            $filename = basename($_POST['filename'] ?? '');
            if (empty($filename)) {
                echo 'fail';
                break;
            }
            $type = $_POST['type'] ?? 'local';
            if ($type === 'local') {
                if ($manager->deleteLocalBackup($filename)) echo 'success'; else echo 'fail';
            } else {
                if ($manager->deleteCloudBackup($filename)) echo 'success'; else echo 'fail';
            }
            break;
            
        case 'restore':
            // حماية من Path Traversal
            $filename = basename($_POST['filename'] ?? '');
            if (empty($filename)) {
                echo 'اسم الملف مطلوب';
                break;
            }
            if ($manager->isLocked('backup')) { die('Locked'); }
            
            $manager->acquireLock('backup');
            set_time_limit(600);
            
            $result = $manager->restoreBackup($filename);
            $manager->releaseLock('backup');
            echo ($result['status'] === 'success') ? 'success' : $result['message'];
            break;
            



        case 'download_cloud':
            // حماية من Path Traversal
            $filename = basename($_POST['filename'] ?? '');
            if (empty($filename)) {
                echo 'اسم الملف مطلوب';
                break;
            }
            $result = $manager->downloadFromCloud($filename);
            echo ($result['status'] === 'success') ? 'success' : $result['message'];
            break;

        case 'check_lock':
             header('Content-Type: application/json');
             $locked = $manager->isLocked('backup') || $manager->isLocked('auto_backup');
             echo json_encode(['locked' => $locked]);
             break;

        // Cloud Auth
        case 'get_auth_url':
            $url = $manager->getOAuthUrl();
            header('Content-Type: application/json');
            echo json_encode(['url' => $url]);
            break;

        case 'setup_gdrive':
            $code = $_POST['auth_code'] ?? '';
            $result = $manager->setupGoogleDrive($code);
            header('Content-Type: application/json');
            echo json_encode($result);
            break;

        case 'check_cloud':
            header('Content-Type: application/json');
            echo json_encode($manager->checkCloudConnection());
            break;

        case 'disconnect_gdrive':
        case 'disconnect_google':
            header('Content-Type: application/json');
            $res = $manager->disconnectGoogleDrive();
            if ($res['status'] === 'success') {
                // Clear related cache in config
                $config = $manager->getConfig();
                unset($config['cloud_list_cache']);
                unset($config['cloud_list_time']);
                unset($config['quota_cache']);
                unset($config['quota_cache_time']);
                $manager->saveConfig($config);
            }
            echo json_encode($res);
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid Action']);
    }
} catch (Exception $e) {
    $manager->releaseLock('backup'); 
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
