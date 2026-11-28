<?php
require 'config.php';
$start = microtime(true);
$campaigners_q = $conn->query("
    SELECT r.id, r.name, r.class_name, r.hn_number,
           COALESCE(SUM(d.amount), 0) AS total_collected,
           COUNT(d.id) AS total_donors,
           SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) AS verified_donors
    FROM receivers r
    LEFT JOIN donations d ON r.id = d.receiver_id
    GROUP BY r.id
    ORDER BY r.class_name, CAST(r.hn_number AS UNSIGNED), r.hn_number
");
echo "First query took: " . (microtime(true) - $start) . "s\n";
if (!$campaigners_q) {
    echo "Error: " . $conn->error;
} else {
    echo "Success. Rows: " . $campaigners_q->num_rows . "\n";
}
?>
