<?php
session_start();
require_once 'config.php';

// Check if user is logged in and is admin
if(!isset($_SESSION['admin_logged_in']) && !isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Release session lock immediately so concurrent requests are not blocked
session_write_close();

header('Content-Type: application/json');

$chart_cache = function_exists('mahabha_cache_get') ? mahabha_cache_get('admin_chart_30days') : null;
if ($chart_cache !== null) {
    echo json_encode([
        'labels' => json_decode($chart_cache['labels'], true),
        'received' => json_decode($chart_cache['received'], true),
        'pending' => json_decode($chart_cache['pending'], true)
    ]);
    exit;
}

// Fetch daily collection for the last 30 days
$chart_labels = [];
$chart_received = [];
$chart_pending = [];

for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart_labels[$d] = date('d M', strtotime($d));
    $chart_received[$d] = 0;
    $chart_pending[$d] = 0;
}

$chart_query = $conn->query("
    SELECT DATE(created_at) as cdate, is_verified, SUM(amount) as total 
    FROM donations 
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) 
    GROUP BY cdate, is_verified
");

if($chart_query) {
    while($row = $chart_query->fetch_assoc()) {
        $cdate = $row['cdate'];
        if(isset($chart_received[$cdate])) {
            if($row['is_verified'] == 1) $chart_received[$cdate] = (float)$row['total'];
            else $chart_pending[$cdate] = (float)$row['total'];
        }
    }
}

$out_labels = array_values($chart_labels);
$out_received = array_values($chart_received);
$out_pending = array_values($chart_pending);

if (function_exists('mahabha_cache_set')) {
    mahabha_cache_set('admin_chart_30days', [
        'labels' => json_encode($out_labels),
        'received' => json_encode($out_received),
        'pending' => json_encode($out_pending)
    ], 120);
}

echo json_encode([
    'labels' => $out_labels,
    'received' => $out_received,
    'pending' => $out_pending
]);
?>
