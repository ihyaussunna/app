<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if (!$is_admin) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $donation_id = intval($data['donation_id'] ?? $_POST['donation_id'] ?? 0);
    $new_amount = floatval($data['amount'] ?? $_POST['amount'] ?? 0);
    
    if ($donation_id <= 0 || $new_amount < 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid data provided']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE donations SET amount = ? WHERE id = ?");
    $stmt->bind_param("di", $new_amount, $donation_id);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Amount updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Donation not found or amount is the same']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>
