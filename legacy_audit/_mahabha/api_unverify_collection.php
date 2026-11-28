<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = !empty($_SESSION['admin_logged_in']);
if (!$is_admin) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$donation_id = (int)($_POST['donation_id'] ?? 0);

if ($donation_id > 0) {
    $update_stmt = $conn->prepare("UPDATE donations SET is_verified = 0 WHERE id = ?");
    $update_stmt->bind_param("i", $donation_id);
    if ($update_stmt->execute()) {
        echo json_encode(['success' => true, 'updated' => $update_stmt->affected_rows]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
    $update_stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid donation ID']);
}
?>
