<?php
require_once 'config.php';

$res = $conn->query("SELECT status, SUM(amount) as total_amount, COUNT(*) as cnt FROM donations WHERE is_verified = 1 GROUP BY status");
echo "<h3>Verified Donations by Status:</h3>";
echo "<table border='1'><tr><th>Status</th><th>Total Amount</th><th>Count</th></tr>";
while ($row = $res->fetch_assoc()) {
    echo "<tr><td>" . htmlspecialchars($row['status']) . "</td><td>" . $row['total_amount'] . "</td><td>" . $row['cnt'] . "</td></tr>";
}
echo "</table>";

$res2 = $conn->query("SELECT is_verified, SUM(amount) as total_amount, COUNT(*) as cnt FROM donations WHERE status IN ('Received', 'Handed Over') GROUP BY is_verified");
echo "<h3>Received/Handed Over Donations by Verification:</h3>";
echo "<table border='1'><tr><th>Is Verified</th><th>Total Amount</th><th>Count</th></tr>";
while ($row = $res2->fetch_assoc()) {
    echo "<tr><td>" . htmlspecialchars($row['is_verified']) . "</td><td>" . $row['total_amount'] . "</td><td>" . $row['cnt'] . "</td></tr>";
}
echo "</table>";
?>
