<?php
require_once 'config.php';

$query = "SELECT class_name, COUNT(id) as receivers_count FROM receivers GROUP BY class_name";
$result = $conn->query($query);

$password_list = [];

while($row = $result->fetch_assoc()) {
    $class_name = $row['class_name'];
    $receivers_count = $row['receivers_count'];
    
    // Logic: Class name + Total Class Campaigners + @ + lr
    // e.g., If class_name is "10th Grade" and receivers = 30 -> "10th Grade30@lr"
    // We should probably remove spaces for a clean password, but user said "Class name+ Total Class Recivers+ @ + lr".
    // I will use exactly what they requested. But maybe without spaces in the class name for the password? Let's just strip spaces to be safe and clean, or leave them. Let's leave them if the class name has spaces, as requested: "Class name+ Total Class Recivers+ @ + lr".
    $password = str_replace(' ', '', $class_name) . $receivers_count . '@lr';
    
    // Check if exists
    $check = $conn->prepare("SELECT id FROM class_leaders WHERE class_name = ?");
    $check->bind_param("s", $class_name);
    $check->execute();
    $res = $check->get_result();
    
    if($res->num_rows > 0) {
        $update = $conn->prepare("UPDATE class_leaders SET password = ? WHERE class_name = ?");
        $update->bind_param("ss", $password, $class_name);
        $update->execute();
    } else {
        $insert = $conn->prepare("INSERT INTO class_leaders (class_name, password) VALUES (?, ?)");
        $insert->bind_param("ss", $class_name, $password);
        $insert->execute();
    }
    
    $password_list[] = "- **" . $class_name . "**: `" . $password . "` (Campaigners: " . $receivers_count . ")";
}

echo implode("\n", $password_list);
?>
