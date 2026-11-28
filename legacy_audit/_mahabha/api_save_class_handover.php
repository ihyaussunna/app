<?php
require_once 'config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_name = $conn->real_escape_string(trim($_POST['class_name'] ?? ''));
    $handover_month = $conn->real_escape_string(trim($_POST['handover_month'] ?? ''));
    $amount = (float)($_POST['amount'] ?? 0);
    $leader_name = $conn->real_escape_string(trim($_POST['leader_name'] ?? ''));
    $leader_phone = $conn->real_escape_string(trim($_POST['leader_phone'] ?? ''));
    $admin_name = $conn->real_escape_string(trim($_POST['admin_name'] ?? ''));
    $existing_receipt_id = (int)($_POST['existing_receipt_id'] ?? 0);

    if (empty($class_name) || empty($handover_month) || empty($leader_name) || empty($admin_name) || $amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please fill all required fields correctly.']);
        exit;
    }

    if ($existing_receipt_id > 0) {
        $chk = $conn->query("SELECT * FROM class_handovers WHERE id = $existing_receipt_id");
        if ($chk && $chk->num_rows > 0) {
            $row = $chk->fetch_assoc();
            $sql = "UPDATE class_handovers SET amount = amount + $amount WHERE id = $existing_receipt_id";
            if ($conn->query($sql)) {
                $conn->query("UPDATE class_leaders SET amount_handed_over = amount_handed_over + $amount WHERE class_name = '$class_name'");
                echo json_encode([
                    'success' => true,
                    'message' => 'Amount added to existing receipt successfully.',
                    'data' => [
                        'id' => $existing_receipt_id,
                        'class_name' => stripslashes($row['class_name']),
                        'handover_month' => stripslashes($row['handover_month']),
                        'leader_name' => stripslashes($row['leader_name']),
                        'leader_phone' => stripslashes($row['leader_phone']),
                        'amount' => $row['amount'] + $amount,
                        'admin_name' => stripslashes($admin_name),
                        'receipt_no' => $row['receipt_no'],
                        'date' => $row['created_at']
                    ]
                ]);
                exit;
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit;
            }
        }
    }

    $receipt_no = 'MHB-HO-' . date('Y') . '-' . rand(1000, 9999);

    $sql = "INSERT INTO class_handovers (class_name, handover_month, leader_name, leader_phone, amount, admin_name, receipt_no) 
            VALUES ('$class_name', '$handover_month', '$leader_name', '$leader_phone', $amount, '$admin_name', '$receipt_no')";

    if ($conn->query($sql)) {
        // Update class_leaders total amount handed over
        $conn->query("UPDATE class_leaders SET amount_handed_over = amount_handed_over + $amount WHERE class_name = '$class_name'");
        
        $inserted_id = $conn->insert_id;
        
        echo json_encode([
            'success' => true,
            'message' => 'Amount collected successfully.',
            'data' => [
                'id' => $inserted_id,
                'class_name' => stripslashes($class_name),
                'handover_month' => stripslashes($handover_month),
                'leader_name' => stripslashes($leader_name),
                'leader_phone' => stripslashes($leader_phone),
                'amount' => $amount,
                'admin_name' => stripslashes($admin_name),
                'receipt_no' => $receipt_no,
                'date' => date('Y-m-d h:i A')
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
