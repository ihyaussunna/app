<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$is_receiver = isset($_SESSION['receiver_id']);
$is_leader = isset($_SESSION['leader_class']);
$leader_class = $is_leader ? $_SESSION['leader_class'] : '';

if (!$is_admin && !$is_receiver && !$is_leader) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver_id = $is_receiver ? $_SESSION['receiver_id'] : 0;
    $donation_id = intval($_POST['donation_id'] ?? 0);
    $donor_name = $_POST['donor_name'] ?? '';
    $donor_phone = $_POST['donor_phone'] ?? '';
    $donor_whatsapp = $_POST['donor_whatsapp'] ?? '';
    $donor_address = $_POST['donor_address'] ?? '';
    $status = $_POST['status'] ?? 'Received';
    $donation_month = $_POST['donation_month'] ?? '';
    $month_plan = $_POST['month_plan'] ?? '';
    $custom_month_plan = trim($_POST['custom_month_plan'] ?? '');
    
    // Only admins or class leaders can change the amount
    $amount = null;
    if (($is_admin || $is_leader) && isset($_POST['amount']) && $_POST['amount'] !== '') {
        $amount = floatval($_POST['amount']);
    }
    
    if ($month_plan === 'Custom' && $custom_month_plan !== '') {
        $month_plan = $custom_month_plan . '/month';
    } else if ($month_plan === 'Custom') {
        $month_plan = '';
    }
    
    if (!in_array($status, ['Received', 'Pending'])) {
        $status = 'Received';
    }
    
    if ($donation_id <= 0 || empty($donor_name) || empty($donor_whatsapp)) {
        echo json_encode(['success' => false, 'message' => 'Invalid or missing required fields']);
        exit;
    }

    // Verify ownership
    if ($is_admin) {
        $check = $conn->prepare("SELECT id FROM donations WHERE id = ?");
        $check->bind_param("i", $donation_id);
    } else if ($is_leader) {
        $check = $conn->prepare("
            SELECT d.id 
            FROM donations d 
            JOIN receivers r ON d.receiver_id = r.id 
            WHERE d.id = ? AND r.class_name = ?
        ");
        $check->bind_param("is", $donation_id, $leader_class);
    } else {
        $check = $conn->prepare("SELECT id FROM donations WHERE id = ? AND receiver_id = ?");
        $check->bind_param("ii", $donation_id, $receiver_id);
    }
    
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Donation not found or unauthorized']);
        exit;
    }
    $check->close();
    
    if (($is_admin || $is_leader) && $amount !== null) {
        $stmt = $conn->prepare("UPDATE donations SET donor_name = ?, donor_phone = ?, donor_whatsapp = ?, donor_address = ?, status = ?, month_plan = ?, donation_month = ?, amount = ? WHERE id = ?");
        $stmt->bind_param("sssssssdi", $donor_name, $donor_phone, $donor_whatsapp, $donor_address, $status, $month_plan, $donation_month, $amount, $donation_id);
    } else {
        if ($is_admin || $is_leader) {
            $stmt = $conn->prepare("UPDATE donations SET donor_name = ?, donor_phone = ?, donor_whatsapp = ?, donor_address = ?, status = ?, month_plan = ?, donation_month = ? WHERE id = ?");
            $stmt->bind_param("sssssssi", $donor_name, $donor_phone, $donor_whatsapp, $donor_address, $status, $month_plan, $donation_month, $donation_id);
        } else {
            $stmt = $conn->prepare("UPDATE donations SET donor_name = ?, donor_phone = ?, donor_whatsapp = ?, donor_address = ?, status = ?, month_plan = ?, donation_month = ? WHERE id = ? AND receiver_id = ?");
            $stmt->bind_param("sssssssii", $donor_name, $donor_phone, $donor_whatsapp, $donor_address, $status, $month_plan, $donation_month, $donation_id, $receiver_id);
        }
    }
    
    if ($stmt->execute()) {
        if (function_exists('mahabha_invalidate_donation_cache')) {
            mahabha_invalidate_donation_cache();
        }
        echo json_encode(['success' => true, 'message' => 'Donation updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>
