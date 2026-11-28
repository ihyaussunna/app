<?php
require_once 'config.php';

header('Content-Type: application/json');

if (isset($_GET['class']) && isset($_GET['hn'])) {
    $class = $conn->real_escape_string(trim($_GET['class']));
    $hn = $conn->real_escape_string(trim($_GET['hn']));

    $query = "SELECT name, reg_number FROM receivers WHERE class_name = '$class' AND hn_number = '$hn' LIMIT 1";
    $result = $conn->query($query);

    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        echo json_encode(['success' => true, 'name' => $row['name'], 'reg' => $row['reg_number']]);
    } else {
        echo json_encode(['success' => false]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
}
?>
