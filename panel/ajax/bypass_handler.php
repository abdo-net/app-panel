<?php
// ajax/bypass_handler.php
session_start();
header('Content-Type: application/json');

// Security Check: Ensure user is logged in
if (!isset($_SESSION['manager_logged_in']) || $_SESSION['manager_logged_in'] !== true) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'install_bypass') {
    $script_path = realpath(__DIR__ . '/../bin/install_bypass.sh');
    
    if (!$script_path || !file_exists($script_path)) {
        echo json_encode(['success' => false, 'error' => 'Installer script not found at: ' . $script_path]);
        exit;
    }

    // Attempt to execute
    // Note: This requires the web user to have permissions to run bash and modifying /opt/sas4
    // If it fails, it's likely a permission issue.
    $output = [];
    $return_var = 0;
    
    // We use sudo because the script needs to stop services and write to /opt
    // The user must configure sudoers for this to work (see instructions)
    $command = "sudo bash \"$script_path\" 2>&1";
    exec($command, $output, $return_var);
    
    $log = implode("\n", $output);
    
    if ($return_var === 0) {
        echo json_encode(['success' => true, 'message' => 'Bypass Installed Successfully!', 'log' => $log]);
    } else {
        echo json_encode([
            'success' => false, 
            'error' => 'Installation Failed (Exit Code: ' . $return_var . ')',
            'log' => $log
        ]);
    }
    exit;
}

else if ($action === 'restore_original') {
    $script_path = realpath(__DIR__ . '/../bin/remove_bypass.sh');
    
    if (!$script_path || !file_exists($script_path)) {
        echo json_encode(['success' => false, 'error' => 'Restore script not found at: ' . $script_path]);
        exit;
    }

    $command = "sudo bash \"$script_path\" 2>&1";
    exec($command, $output, $return_var);
    
    $log = implode("\n", $output);
    
    if ($return_var === 0) {
        echo json_encode(['success' => true, 'message' => 'System Restored Successfully!', 'log' => $log]);
    } else {
        echo json_encode([
            'success' => false, 
            'error' => 'Restore Failed (Exit Code: ' . $return_var . ')',
            'log' => $log
        ]);
    }
    exit;
}
?>
