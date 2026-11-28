<?php
require 'config.php';
$q = $conn->query("SELECT DISTINCT class_name FROM receivers WHERE class_name LIKE '%\n%' OR class_name LIKE '%\r%'");
if ($q && $q->num_rows > 0) {
    echo "Found newlines in class_name:\n";
    while($r = $q->fetch_assoc()) {
        echo json_encode($r['class_name']) . "\n";
    }
} else {
    echo "No newlines in class_name.";
}
