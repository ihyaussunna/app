<?php
require_once 'config.php';

header('Content-Type: application/json');

// Temporarily removed admin_logged_in check so Developer can use it without logging in

$action = $_POST['action'] ?? '';
$id = (int)($_POST['id'] ?? 0);

if (!in_array($action, ['add', 'update', 'delete', 'delete_multiple'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

if ($action === 'delete_multiple') {
    $ids_json = $_POST['ids'] ?? '[]';
    $ids = json_decode($ids_json, true);
    if (!is_array($ids) || empty($ids)) {
        echo json_encode(['success' => false, 'message' => 'No campaigners selected']);
        exit;
    }
    
    // Sanitize to integers
    $ids = array_map('intval', $ids);
    $ids_csv = implode(',', $ids);
    
    // Delete query
    $query = "DELETE FROM receivers WHERE id IN ($ids_csv)";
    $result = $conn->query($query);
    echo json_encode(['success' => (bool)$result]);
    exit;
}

if ($action === 'add') {
    $name = trim($_POST['name'] ?? '');
    $class_name = trim($_POST['class_name'] ?? '');
    $reg_number = trim($_POST['reg_number'] ?? '');
    $hn_number = trim($_POST['hn_number'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($name === '' || $class_name === '' || $reg_number === '' || $hn_number === '' || $password === '') {
        echo json_encode(['success' => false, 'message' => 'All campaigner fields are required']);
        exit;
    }

    $stmt_check = $conn->prepare('SELECT id FROM receivers WHERE class_name = ? AND hn_number = ?');
    $stmt_check->bind_param('ss', $class_name, $hn_number);
    $stmt_check->execute();
    $stmt_check->store_result();
    if ($stmt_check->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Campaigner with this Class and HN number already exists']);
        exit;
    }

    $stmt = $conn->prepare('INSERT INTO receivers (name, class_name, reg_number, hn_number, password) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $name, $class_name, $reg_number, $hn_number, $password);
    echo json_encode(['success' => (bool)$stmt->execute()]);
    exit;
}

if (!$id && $action !== 'delete_multiple') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

if ($action === 'delete') {
    $stmt = $conn->prepare('DELETE FROM receivers WHERE id = ?');
    $stmt->bind_param('i', $id);
    echo json_encode(['success' => (bool)$stmt->execute()]);
    exit;
}

$name = trim($_POST['name'] ?? '');
$class_name = trim($_POST['class_name'] ?? '');
$reg_number = trim($_POST['reg_number'] ?? '');
$hn_number = trim($_POST['hn_number'] ?? '');
$password = trim($_POST['password'] ?? '');

if ($name === '' || $class_name === '' || $reg_number === '' || $hn_number === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'All campaigner fields are required']);
    exit;
}

$stmt = $conn->prepare('UPDATE receivers SET name = ?, class_name = ?, reg_number = ?, hn_number = ?, password = ? WHERE id = ?');
$stmt->bind_param('sssssi', $name, $class_name, $reg_number, $hn_number, $password, $id);

echo json_encode(['success' => (bool)$stmt->execute()]);
?>
