<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if (!$is_admin) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver_id = intval($_POST['receiver_id'] ?? 0);
    
    if ($receiver_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Campaigner ID is required.']);
        exit;
    }
    
    // Clear all messages for this campaigner
    $query = "DELETE FROM messages WHERE receiver_id = $receiver_id";
    if ($conn->query($query)) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
