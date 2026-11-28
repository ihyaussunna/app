<?php
require_once 'config.php';

header('Content-Type: application/json');

// It could be Admin or Campaigner sending the message.
// Admin sets $_SESSION['admin_logged_in'] = true
// Campaigner sets $_SESSION['receiver_id']

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$is_receiver = isset($_SESSION['receiver_id']);

if (!$is_admin && !$is_receiver) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requested_receiver_id = intval($_POST['receiver_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');
    
    if ($is_admin && $requested_receiver_id > 0) {
        $receiver_id = $requested_receiver_id;
        $sender_type = 'admin';
    } elseif ($is_receiver) {
        $receiver_id = $_SESSION['receiver_id'];
        $sender_type = 'receiver';
    } else {
        echo json_encode(['success' => false, 'message' => 'Campaigner ID is required for admin.']);
        exit;
    }
    
    if (empty($message)) {
        echo json_encode(['success' => false, 'message' => 'Message cannot be empty.']);
        exit;
    }
    
    $stmt = $conn->prepare("INSERT INTO messages (receiver_id, sender_type, message, is_read) VALUES (?, ?, ?, 0)");
    $stmt->bind_param("iss", $receiver_id, $sender_type, $message);
    
    if ($stmt->execute()) {
        $msg_id = $stmt->insert_id;
        $inserted = $conn->query("SELECT * FROM messages WHERE id = $msg_id")->fetch_assoc();
        echo json_encode(['success' => true, 'message' => 'Message sent successfully.', 'data' => $inserted]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to send message: ' . $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
