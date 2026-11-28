<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['receiver_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver_id = $_SESSION['receiver_id'];
    $message_id = intval($_POST['message_id'] ?? 0);
    
    if ($message_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Message ID is required.']);
        exit;
    }
    
    $stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?");
    $stmt->bind_param("ii", $message_id, $receiver_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to mark as read.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
