<?php
require 'config.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$q = $conn->query("SELECT r.id, r.name, r.hn_number, r.class_name, COALESCE(SUM(d.amount), 0) AS total_collected, COUNT(d.id) AS total_donors, SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) AS verified_donors FROM receivers r LEFT JOIN donations d ON r.id = d.receiver_id GROUP BY r.id, r.class_name, r.hn_number ORDER BY r.class_name, LENGTH(r.hn_number), r.hn_number");
if (!$q) { echo "Admin Query Error: " . $conn->error; } else { echo "Admin Query Success"; }

$q2 = $conn->query("SELECT r.class_name, SUM(d.amount) as total_collected, SUM(CASE WHEN d.is_verified = 1 THEN d.amount ELSE 0 END) as total_verified FROM receivers r LEFT JOIN donations d ON r.id = d.receiver_id AND d.status = 'Received' GROUP BY r.class_name");
if (!$q2) { echo " | Stats Query Error: " . $conn->error; } else { echo " | Stats Query Success"; }
