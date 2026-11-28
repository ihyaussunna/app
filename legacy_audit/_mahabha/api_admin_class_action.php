<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'set_password') {
        $class_name = $_POST['class_name'] ?? '';
        $password = $_POST['password'] ?? '';
        
        if (empty($class_name) || empty($password)) {
            echo json_encode(['success' => false, 'message' => 'Class name and password are required.']);
            exit;
        }
        
        // Check if class exists
        $stmt = $conn->prepare("SELECT id FROM class_leaders WHERE class_name = ?");
        $stmt->bind_param("s", $class_name);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            // Update
            $update_stmt = $conn->prepare("UPDATE class_leaders SET password = ? WHERE class_name = ?");
            $update_stmt->bind_param("ss", $password, $class_name);
            if ($update_stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error']);
            }
        } else {
            // Insert
            $insert_stmt = $conn->prepare("INSERT INTO class_leaders (class_name, password) VALUES (?, ?)");
            $insert_stmt->bind_param("ss", $class_name, $password);
            if ($insert_stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error']);
            }
        }
        exit;
    }
    
    if ($action === 'update_handover') {
        $class_name = $_POST['class_name'] ?? '';
        $amount_handed_over = (float)($_POST['amount_handed_over'] ?? 0);
        
        if (empty($class_name)) {
            echo json_encode(['success' => false, 'message' => 'Class name is required.']);
            exit;
        }
        
        // Ensure class leader record exists for this class
        $stmt = $conn->prepare("SELECT id FROM class_leaders WHERE class_name = ?");
        $stmt->bind_param("s", $class_name);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $update_stmt = $conn->prepare("UPDATE class_leaders SET amount_handed_over = ? WHERE class_name = ?");
            $update_stmt->bind_param("ds", $amount_handed_over, $class_name);
            if ($update_stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error']);
            }
        } else {
            // Generate a default password if creating just for handover amount
            $password = str_replace(' ', '', $class_name) . '@lr';
            $insert_stmt = $conn->prepare("INSERT INTO class_leaders (class_name, password, amount_handed_over) VALUES (?, ?, ?)");
            $insert_stmt->bind_param("ssd", $class_name, $password, $amount_handed_over);
            if ($insert_stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error']);
            }
        }
        exit;
    }
}
echo json_encode(['success' => false, 'message' => 'Invalid action']);
