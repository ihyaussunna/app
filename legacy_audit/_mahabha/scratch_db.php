<?php
require 'config.php';
$tables = ['donations', 'receivers', 'class_handovers'];
foreach($tables as $t) {
    $res = $conn->query("SHOW CREATE TABLE $t");
    if($res) {
        $row = $res->fetch_assoc();
        echo $row['Create Table'] . "\n\n";
    }
}
?>
