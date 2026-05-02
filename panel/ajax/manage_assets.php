<?php
/**
 * panel/ajax/manage_assets.php
 */

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['manager_logged_in'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$action = $_GET['action'] ?? '';
$dir = '../../assets/img/push/';

if ($action === 'list') {
    $files = [];
    if (is_dir($dir)) {
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item !== '.' && $item !== '..' && !is_dir($dir . $item)) {
                $files[] = [
                    'name' => $item,
                    'path' => 'assets/img/push/' . $item
                ];
            }
        }
    }
    echo json_encode(['status' => 'success', 'files' => $files]);

} elseif ($action === 'delete') {
    $filename = $_POST['filename'] ?? '';
    if (!empty($filename) && file_exists($dir . $filename)) {
        unlink($dir . $filename);
        echo json_encode(['status' => 'success', 'message' => 'تم حذف الملف بنجاح']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'لم يتم العثور على الملف']);
    }
}
