<?php
/**
 * AJAX Endpoint for Real-Time User Statistics
 * Returns updated data for the dashboard gauges and info boxes.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');

// Session check
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$user = $_SESSION['user'];
$stats = getUserStats($user['id']);

if (!$stats) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'User not found']);
    exit;
}

echo json_encode([
    'status' => 'success',
    'data' => [
        'balance' => number_format($stats['balance'], 2),
        'loan_balance' => number_format($stats['loan_balance'], 2),
        'remaining_traffic' => $stats['remaining_traffic'],
        'consumed_traffic' => $stats['consumed_traffic'],
        'traffic_percent' => $stats['traffic_percent'],
        'remaining_days' => $stats['remaining_days'],
        'expiration_date' => date('Y-m-d', strtotime($stats['expiration'])),
        'status_label' => $stats['status_label'],
        'status_color' => $stats['status_color'],
        'online' => $stats['online']
    ]
]);
