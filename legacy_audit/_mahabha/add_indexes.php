<?php
/**
 * AL MAHABAH - Automated Database Index Migration & Optimization Script
 * 
 * Usage:
 * - Browser: https://mahabha.ihyaussunna.in/add_indexes.php?secret=mahabha_optimize_2026
 * - CLI: php add_indexes.php
 */

require_once __DIR__ . '/config.php';

// Security: Require CLI or secret key for web invocation
if (php_sapi_name() !== 'cli') {
    $secret = $_GET['secret'] ?? '';
    if ($secret !== 'mahabha_optimize_2026' && (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true)) {
        header('HTTP/1.1 403 Forbidden');
        die('<h3>403 Forbidden: Please provide valid authorization to run database optimizations.</h3>');
    }
}

header('Content-Type: text/plain; charset=utf-8');
echo "=== AL MAHABAH Database Optimization & Indexing ===\n";
echo "Host: " . DB_HOST . "\n";
echo "Database: " . DB_NAME . "\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n\n";

$startTime = microtime(true);

/**
 * Check if index already exists
 */
function indexExists($conn, $table, $indexName) {
    $table = $conn->real_escape_string($table);
    $indexName = $conn->real_escape_string($indexName);
    $sql = "SELECT COUNT(1) as cnt FROM INFORMATION_SCHEMA.STATISTICS 
            WHERE table_schema = DATABASE() 
              AND table_name = '$table' 
              AND index_name = '$indexName'";
    $res = $conn->query($sql);
    if ($res && $row = $res->fetch_assoc()) {
        return (int)$row['cnt'] > 0;
    }
    return false;
}

$indexes = [
    // [table, index_name, columns_sql]
    ['receivers', 'idx_receivers_class_hn', '(`class_name`, `hn_number`)'],
    ['receivers', 'idx_receivers_class_name', '(`class_name`, `name`)'],
    ['donations', 'idx_donations_receiver_status_amt', '(`receiver_id`, `status`, `amount`)'],
    ['donations', 'idx_donations_receiver_id', '(`receiver_id`, `id`)'],
    ['donations', 'idx_donations_receiver_verified', '(`receiver_id`, `is_verified`)'],
    ['donations', 'idx_donations_created_status_amt', '(`created_at`, `status`, `amount`)'],
    ['donations', 'idx_donations_verified_created', '(`is_verified`, `created_at`, `amount`)'],
    ['donations', 'idx_donations_donor_name', '(`donor_name`(50))'],
    ['donations', 'idx_donations_donor_phone', '(`donor_phone`(20))'],
    ['donations', 'idx_donations_month', '(`donation_month`)'],
    ['messages', 'idx_messages_receiver_read', '(`receiver_id`, `is_read`)']
];

$added = 0;
$skipped = 0;
$errors = 0;

foreach ($indexes as $item) {
    list($table, $idxName, $cols) = $item;
    
    // Check if table exists first
    $tableCheck = $conn->query("SHOW TABLES LIKE '$table'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        echo "[SKIP] Table `$table` does not exist.\n";
        $skipped++;
        continue;
    }

    if (indexExists($conn, $table, $idxName)) {
        echo "[EXISTS] Index `$idxName` already exists on table `$table`.\n";
        $skipped++;
    } else {
        $alterSql = "ALTER TABLE `$table` ADD INDEX `$idxName` $cols";
        if ($conn->query($alterSql)) {
            echo "[SUCCESS] Added index `$idxName` on `$table`.\n";
            $added++;
        } else {
            echo "[ERROR] Failed to add `$idxName` on `$table`: " . $conn->error . "\n";
            $errors++;
        }
    }
}

// Analyze tables
echo "\nRunning ANALYZE TABLE to refresh MySQL optimizer statistics...\n";
$conn->query("ANALYZE TABLE `receivers`, `donations`, `messages`, `classes`");

$elapsed = round(microtime(true) - $startTime, 4);
echo "\n========================================\n";
echo "Summary: $added added, $skipped skipped, $errors errors in {$elapsed}s.\n";
echo "Database optimization completed successfully.\n";
