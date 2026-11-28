<?php
require 'config.php';
$res = $conn->query("
    SELECT d.donor_name, d.donor_phone, d.donor_whatsapp, d.donor_address, r.name as receiver_name, r.class_name,
            COUNT(d.id) as donations_count, SUM(d.amount) as total_amount, MAX(d.created_at) as last_date,
            MAX(d.month_plan) as month_plan
    FROM donations d
    JOIN receivers r ON d.receiver_id = r.id
    GROUP BY d.donor_name, d.donor_whatsapp, d.donor_phone, d.donor_address, r.name, r.class_name
    ORDER BY total_amount DESC, last_date DESC
");
if (!$res) {
    echo "SQL Error: " . $conn->error;
} else {
    echo "Query OK. Rows: " . $res->num_rows;
}
