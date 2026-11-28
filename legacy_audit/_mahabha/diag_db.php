<?php
require 'config.php';
header('Content-Type: text/plain');

echo "Donations Table Columns:\n";
$q = $conn->query("DESCRIBE donations");
while ($row = $q->fetch_assoc()) {
    echo "  " . $row['Field'] . " - " . $row['Type'] . " - Null: " . $row['Null'] . " - Default: " . $row['Default'] . "\n";
}

echo "\nReceivers Table Columns:\n";
$q2 = $conn->query("DESCRIBE receivers");
while ($row = $q2->fetch_assoc()) {
    echo "  " . $row['Field'] . " - " . $row['Type'] . "\n";
}

echo "\nLatest 20 Donations:\n";
$q3 = $conn->query("SELECT d.id, d.receipt_no, d.donor_name, d.receiver_id, d.amount, d.donation_month, d.donation_date, d.created_at, d.status, d.is_verified, r.name as receiver_name, r.class_name FROM donations d LEFT JOIN receivers r ON d.receiver_id = r.id ORDER BY d.id DESC LIMIT 20");
if ($q3 && $q3->num_rows > 0) {
    while ($row = $q3->fetch_assoc()) {
        echo "ID: " . $row['id'] . " | Receipt: " . $row['receipt_no'] . " | Donor: " . $row['donor_name'] . " | Amt: " . $row['amount'] . " | Month: " . $row['donation_month'] . " | Date: " . $row['donation_date'] . " | Created: " . $row['created_at'] . " | Verified: " . $row['is_verified'] . " | RecId: " . $row['receiver_id'] . " | RecName: " . ($row['receiver_name'] ?? 'NULL') . " | Class: " . ($row['class_name'] ?? 'NULL') . "\n";
    }
} else {
    echo "No donations found.\n";
}

echo "\nDonations with missing or invalid receivers:\n";
$q4 = $conn->query("SELECT d.id, d.receipt_no, d.donor_name, d.receiver_id FROM donations d LEFT JOIN receivers r ON d.receiver_id = r.id WHERE r.id IS NULL LIMIT 20");
if ($q4 && $q4->num_rows > 0) {
    while ($row = $q4->fetch_assoc()) {
        echo "ID: " . $row['id'] . " | Receipt: " . $row['receipt_no'] . " | Donor: " . $row['donor_name'] . " | RecId: " . $row['receiver_id'] . "\n";
    }
} else {
    echo "None found.\n";
}
?>
