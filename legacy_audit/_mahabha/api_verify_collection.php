<?php
require_once 'config.php';

header('Content-Type: application/json');

$is_admin = !empty($_SESSION['admin_logged_in']);
$is_leader = !empty($_SESSION['leader_logged_in']);

if (!$is_admin && !$is_leader) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$receiver_id = (int)($_POST['receiver_id'] ?? 0);
$amount = (float)($_POST['amount'] ?? 0);
$donation_id = (int)($_POST['donation_id'] ?? 0);
$action = $_POST['action'] ?? 'verify';

if ($donation_id > 0) {
    if (!$is_admin && $is_leader) {
        $leader_class = $_SESSION['leader_class'] ?? '';
        $stmt = $conn->prepare("SELECT r.class_name FROM receivers r JOIN donations d ON r.id = d.receiver_id WHERE d.id = ?");
        $stmt->bind_param("i", $donation_id);
        $stmt->execute();
        $stmt->bind_result($rec_class);
        $stmt->fetch();
        $stmt->close();
        if ($rec_class !== $leader_class) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized for this class.']);
            exit;
        }
    }
    
    $new_status = ($action === 'unverify') ? 0 : 1;
    if ($action === 'verify') {
        $update_stmt = $conn->prepare("UPDATE donations SET is_verified = 1, status = 'Received' WHERE id = ?");
        $update_stmt->bind_param("i", $donation_id);
    } else {
        $update_stmt = $conn->prepare("UPDATE donations SET is_verified = 0 WHERE id = ?");
        $update_stmt->bind_param("i", $donation_id);
    }
    
    if ($update_stmt->execute()) {
        if (function_exists('mahabha_invalidate_donation_cache')) {
            mahabha_invalidate_donation_cache();
        }
        echo json_encode(['success' => true, 'updated' => $update_stmt->affected_rows, 'action' => $action]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
    exit;
}

if (!$receiver_id || $amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Select receiver and enter amount']);
    exit;
}

if (!$is_admin && $is_leader) {
    $leader_class = $_SESSION['leader_class'] ?? '';
    $class_stmt = $conn->prepare('SELECT class_name FROM receivers WHERE id = ?');
    $class_stmt->bind_param('i', $receiver_id);
    $class_stmt->execute();
    $class_stmt->bind_result($rec_class);
    $class_stmt->fetch();
    $class_stmt->close();
    
    if ($rec_class !== $leader_class) {
         echo json_encode(['success' => false, 'message' => 'Unauthorized to verify collections for other classes.']);
         exit;
    }
}

$pending_stmt = $conn->prepare('SELECT COALESCE(SUM(amount), 0) AS pending_total, COUNT(*) AS pending_count FROM donations WHERE receiver_id = ? AND is_verified = 0');
$pending_stmt->bind_param('i', $receiver_id);
$pending_stmt->execute();
$pending_stmt->bind_result($pending_total, $pending_count);
$pending_stmt->fetch();
$pending_total = (float)$pending_total;
$pending_count = (int)$pending_count;
$pending_stmt->close();

if ($pending_count === 0) {
    echo json_encode(['success' => false, 'message' => 'No pending collections for this campaigner']);
    exit;
}

if (abs($pending_total - $amount) > 0.01) {
    echo json_encode([
        'success' => false,
        'message' => 'Entered amount must match pending total &#8377;' . number_format($pending_total, 2)
    ]);
    exit;
}

$stmt = $conn->prepare("UPDATE donations SET is_verified = 1, status = 'Received' WHERE receiver_id = ? AND is_verified = 0");
$stmt->bind_param('i', $receiver_id);

$success = (bool)$stmt->execute();
if ($success && function_exists('mahabha_invalidate_donation_cache')) {
    mahabha_invalidate_donation_cache();
}
echo json_encode(['success' => $success, 'updated' => $stmt->affected_rows]);
?>
