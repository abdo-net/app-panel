<?php
/**
 * settings_handler.php
 * Handles AJAX requests from the settings page
 */

session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['manager_logged_in']) || $_SESSION['manager_logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

require_once '../config.php';
require_once '../cron_manager.php';

header('Content-Type: application/json');

if (!isset($_POST['action'])) {
    echo json_encode(['success' => false, 'error' => 'No action specified']);
    exit;
}

$action = $_POST['action'];
$config_file = __DIR__ . '/../auto_restart_config.json';
$cronManager = new CronManager();

try {
    switch ($action) {
        case 'manual_restart':
            // Log the attempt
            $log = __DIR__ . '/../auto_restart.log';
            $timestamp = date("Y-m-d H:i:s");
            file_put_contents($log, "[$timestamp] Manual restart triggered by user.\n", FILE_APPEND);

            // Execute reboot
            // Requires: www-data ALL=(ALL) NOPASSWD: /sbin/reboot in visudo
            exec('sudo /sbin/reboot > /dev/null 2>&1 &');
            
            echo json_encode(['success' => true]);
            break;

        case 'save_schedule':
            $enabled = $_POST['enabled'] === 'true';
            $hour = $_POST['hour'];
            $minute = $_POST['minute'];

            $new_config = [
                'enabled' => $enabled,
                'hour' => $hour,
                'minute' => $minute
            ];

            // Save config
            file_put_contents($config_file, json_encode($new_config, JSON_PRETTY_PRINT));

            // Update Cron
            if ($enabled) {
                // Determine if we are on Linux to execute cron update
                if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                    $schedule = "$minute $hour * * *";
                    
                    // استخدام sudo لتحديث Cron (مثل user_ajax.php)
                    $script_path = __DIR__ . '/../cron_manager.php';
                    $php_bin = '/usr/bin/php'; 
                    if (!file_exists($php_bin) && file_exists('/usr/local/bin/php')) {
                        $php_bin = '/usr/local/bin/php';
                    }
                    
                    // Escape schedule
                    $schedule_arg = escapeshellarg($schedule);
                    $command = "sudo $php_bin $script_path manage auto_restart add $schedule_arg";
                    shell_exec($command);
                } else {
                    // Windows: Cannot auto-update cron, just save config
                }
            } else {
                if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                    // استخدام sudo لإزالة Cron
                    $script_path = __DIR__ . '/../cron_manager.php';
                    $php_bin = '/usr/bin/php'; 
                    if (!file_exists($php_bin) && file_exists('/usr/local/bin/php')) {
                        $php_bin = '/usr/local/bin/php';
                    }
                    
                    $command = "sudo $php_bin $script_path manage auto_restart remove 2>&1";
                    $output = shell_exec($command);
                    $result = json_decode($output, true);
                    
                    if (isset($result['success']) && !$result['success']) {
                        echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Unknown error during cron removal']);
                        exit;
                    }
                }
            }

            echo json_encode(['success' => true]);
            break;

        case 'get_cron_status':
            $status = $cronManager->manageCronJob('auto_restart', 'status');
            echo json_encode($status);
            break;

        case 'save_monitor_config':
            $enabled = $_POST['enabled'] === 'true';
            $cpu_threshold = (int)$_POST['cpu_threshold'];
            $ram_threshold = (int)$_POST['ram_threshold'];
            $duration_minutes = (int)$_POST['duration_minutes'];
            
            // Load existing to preserve notification flags
            $monitor_config_file = __DIR__ . '/../server_monitor_config.json';
            $current_config = [];
            if (file_exists($monitor_config_file)) {
                $current_config = json_decode(file_get_contents($monitor_config_file), true);
            }

            $new_config = [
                'enabled' => $enabled,
                'cpu_threshold' => max(10, min(100, $cpu_threshold)),
                'ram_threshold' => max(10, min(100, $ram_threshold)),
                'duration_minutes' => max(1, min(60, $duration_minutes)),
                'notify_cpu' => isset($_POST['notify_cpu']) ? ($_POST['notify_cpu'] === 'true') : ($current_config['notify_cpu'] ?? false),
                'notify_ram' => isset($_POST['notify_ram']) ? ($_POST['notify_ram'] === 'true') : ($current_config['notify_ram'] ?? false),
                'notify_disk' => isset($_POST['notify_disk']) ? ($_POST['notify_disk'] === 'true') : ($current_config['notify_disk'] ?? false),
                'notify_reboot' => isset($_POST['notify_reboot']) ? ($_POST['notify_reboot'] === 'true') : ($current_config['notify_reboot'] ?? false)
            ];

            // Save config
            file_put_contents($monitor_config_file, json_encode($new_config, JSON_PRETTY_PRINT));

            // Update Cron
            $script_path = __DIR__ . '/../cron_manager.php';
            $php_bin = '/usr/bin/php'; 
            if (!file_exists($php_bin) && file_exists('/usr/local/bin/php')) {
                $php_bin = '/usr/local/bin/php';
            }

            if ($enabled) {
                // Add Cron (Runs every minute)
                $command = "sudo $php_bin $script_path manage server_monitor add";
                shell_exec($command);
            } else {
                // Remove Cron
                $command = "sudo $php_bin $script_path manage server_monitor remove";
                shell_exec($command);
            }

            echo json_encode(['success' => true]);
            break;

        case 'get_system_stats':
            // 1. Uptime
            $uptime = "N/A";
            if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                $uptime = shell_exec('uptime -p');
                if (!$uptime) {
                    $uptime_seconds = shell_exec('cat /proc/uptime | awk "{print $1}"');
                    $uptime = gmdate("H:i:s", (int)$uptime_seconds);
                }
            } else {
                $uptime = "Windows Uptime N/A";
            }

            // 2. CPU Usage
            $cpu = 0;
            if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                $cmd = "top -bn1 | grep 'Cpu(s)' | awk '{print $2 + $4}'";
                $cpu = (float)shell_exec($cmd);
            }

            // 3. RAM Usage
            $ram = 0;
            if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN' && file_exists('/proc/meminfo')) {
                $meminfo = file_get_contents('/proc/meminfo');
                preg_match('/MemTotal:\s+(\d+) kB/', $meminfo, $m1);
                preg_match('/MemAvailable:\s+(\d+) kB/', $meminfo, $m2);
                if (isset($m1[1]) && isset($m2[1])) {
                    $ram = round((($m1[1] - $m2[1]) / $m1[1]) * 100, 1);
                }
            }

            // 4. Disk Usage
            $disk = 0;
            if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                $disk_output = shell_exec("df / | tail -1 | awk '{print $5}'");
                $disk = (int)str_replace('%', '', $disk_output);
            } else {
                $disk = 45; // Mock
            }

            echo json_encode([
                'success' => true,
                'uptime' => trim($uptime),
                'cpu' => $cpu,
                'ram' => $ram,
                'disk' => $disk
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
