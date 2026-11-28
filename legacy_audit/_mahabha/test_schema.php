<?php
require 'config.php';
$q = $conn->query("DESCRIBE donations");
while ($row = $q->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . " - " . $row['Null'] . " - " . $row['Default'] . "\n";
}
