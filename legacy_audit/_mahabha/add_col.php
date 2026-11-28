<?php
require_once 'config.php';
$check_vm = $conn->query("SHOW COLUMNS FROM donations LIKE 'verified_months'");
if($check_vm && $check_vm->num_rows == 0) {
    if ($conn->query("ALTER TABLE donations ADD COLUMN verified_months TEXT DEFAULT NULL")) {
        echo "Column verified_months added successfully.\n";
    } else {
        echo "Error adding column: " . $conn->error . "\n";
    }
} else {
    echo "Column verified_months already exists.\n";
}
?>
