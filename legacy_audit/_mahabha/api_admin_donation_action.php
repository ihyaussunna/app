<?php
require_once 'config.php';

header('Content-Type: application/json');

// Temporarily removed admin_logged_in check so Developer can use it without logging in

$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

if (!$id || !in_array($action, ['verify', 'unverify', 'delete'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

if ($action === 'delete') {
    $stmt = $conn->prepare('DELETE FROM donations WHERE id = ?');
    $stmt->bind_param('i', $id);
} else {
    $verified = $action === 'verify' ? 1 : 0;
    if ($verified) {
        $stmt = $conn->prepare("UPDATE donations SET is_verified = 1, status = CASE WHEN status IN ('Pending', 'Not Given') THEN 'Received' ELSE status END WHERE id = ?");
    } else {
        $stmt = $conn->prepare("UPDATE donations SET is_verified = 0 WHERE id = ?");
    }
    $stmt->bind_param('i', $id);
}

echo json_encode(['success' => (bool)$stmt->execute()]);
?>
