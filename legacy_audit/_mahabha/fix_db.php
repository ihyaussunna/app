<?php
require_once 'config.php';

$conn->query("UPDATE donations SET status = 'Received' WHERE is_verified = 1 AND status = 'Pending'");

echo "<h1>Database Fixed!</h1>";
echo "<p>All verified donations that were stuck in 'Pending' status have been updated to 'Received'.</p>";
echo "<p>Your dashboard totals should now be correct.</p>";
echo "<p>You can safely delete this file.</p>";
?>
