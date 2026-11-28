<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Fetch receivers along with their latest message details and unread count
    $query = "
        SELECT 
            r.id, r.name, r.class_name, r.hn_number,
            (SELECT COUNT(*) FROM messages m WHERE m.receiver_id = r.id AND m.sender_type = 'receiver' AND m.is_read = 0) as unread_count,
            (SELECT created_at FROM messages m WHERE m.receiver_id = r.id ORDER BY created_at DESC LIMIT 1) as last_message_time,
            (SELECT message FROM messages m WHERE m.receiver_id = r.id ORDER BY created_at DESC LIMIT 1) as last_message_text
        FROM receivers r
    ";
    
    $result = $conn->query($query);
    
    $receivers = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $receivers[] = $row;
        }
        echo json_encode(['success' => true, 'data' => $receivers]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
