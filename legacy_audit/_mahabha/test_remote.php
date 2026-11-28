<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'config.php';
echo "Remote DB connected successfully!\n";
$q = $conn->query("SELECT COUNT(*) as cnt FROM receivers");
if ($q) {
    $row = $q->fetch_assoc();
    echo "Receivers count: " . $row['cnt'] . "\n";
} else {
    echo "Query error: " . $conn->error . "\n";
}
?>
