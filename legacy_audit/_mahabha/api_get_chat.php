<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$is_receiver = isset($_SESSION['receiver_id']);

if (!$is_admin && !$is_receiver) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $requested_receiver_id = intval($_GET['receiver_id'] ?? 0);
    
    if ($is_admin && $requested_receiver_id > 0) {
        $receiver_id = $requested_receiver_id;
        // Admin reading messages - mark receiver's messages as read
        $conn->query("UPDATE messages SET is_read = 1 WHERE receiver_id = $receiver_id AND sender_type = 'receiver' AND is_read = 0");
    } elseif ($is_receiver) {
        $receiver_id = $_SESSION['receiver_id'];
        // Campaigner reading messages - mark admin's messages as read
        $conn->query("UPDATE messages SET is_read = 1 WHERE receiver_id = $receiver_id AND sender_type = 'admin' AND is_read = 0");
    } else {
        echo json_encode(['success' => false, 'message' => 'Campaigner ID is required for admin.']);
        exit;
    }
    
    $messages = [];
    $query = "SELECT * FROM messages WHERE receiver_id = $receiver_id ORDER BY created_at ASC";
    $result = $conn->query($query);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $messages[] = $row;
        }
        echo json_encode(['success' => true, 'data' => $messages]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
