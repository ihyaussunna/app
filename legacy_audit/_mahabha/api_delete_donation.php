<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$is_receiver = isset($_SESSION['receiver_id']);
$is_leader = isset($_SESSION['leader_class']);

if (!$is_admin && !$is_receiver && !$is_leader) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver_id = $is_receiver ? $_SESSION['receiver_id'] : 0;
    $data = json_decode(file_get_contents('php://input'), true);
    $donation_id = intval($data['donation_id'] ?? $_POST['donation_id'] ?? 0);
    
    if ($donation_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid donation ID']);
        exit;
    }

    if ($is_admin) {
        $stmt = $conn->prepare("DELETE FROM donations WHERE id = ?");
        $stmt->bind_param("i", $donation_id);
    } else if ($is_leader) {
        // Verify class ownership
        $check = $conn->prepare("
            SELECT d.id 
            FROM donations d 
            JOIN receivers r ON d.receiver_id = r.id 
            WHERE d.id = ? AND r.class_name = ?
        ");
        $check->bind_param("is", $donation_id, $_SESSION['leader_class']);
        $check->execute();
        if ($check->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Donation not found or unauthorized']);
            exit;
        }
        $check->close();
        
        $stmt = $conn->prepare("DELETE FROM donations WHERE id = ?");
        $stmt->bind_param("i", $donation_id);
    } else {
        $stmt = $conn->prepare("DELETE FROM donations WHERE id = ? AND receiver_id = ?");
        $stmt->bind_param("ii", $donation_id, $receiver_id);
    }
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            if (function_exists('mahabha_invalidate_donation_cache')) {
                mahabha_invalidate_donation_cache();
            }
            echo json_encode(['success' => true, 'message' => 'Donation deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Donation not found or unauthorized']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>
