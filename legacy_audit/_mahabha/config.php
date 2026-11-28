<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_USER', 'u788415270_mahabhauser');
define('DB_PASS', 'Mahabha@2026');
define('DB_NAME', 'u788415270_mahabha');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS);

// Check connection
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

// Select DB
$conn->select_db(DB_NAME);
$conn->set_charset("utf8mb4");
$conn->query("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_general_ci'");

// Auto-create necessary tables (Only run when ?migrate=run is appended to the URL)
if (isset($_GET['migrate']) && $_GET['migrate'] === 'run') {
$sql_receivers = 'CREATE TABLE IF NOT EXISTS receivers (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    class_name VARCHAR(50) NOT NULL,
    reg_number VARCHAR(100) NOT NULL,
    hn_number VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    total_collected DECIMAL(10,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)';
$conn->query($sql_receivers);

$sql_class_leaders = 'CREATE TABLE IF NOT EXISTS class_leaders (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    amount_handed_over DECIMAL(10,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)';
$conn->query($sql_class_leaders);

$sql_class_handovers = 'CREATE TABLE IF NOT EXISTS class_handovers (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(50) NOT NULL,
    handover_month VARCHAR(50) NOT NULL,
    leader_name VARCHAR(255) NOT NULL,
    leader_phone VARCHAR(50) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    admin_name VARCHAR(255) NOT NULL,
    receipt_no VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)';
$conn->query($sql_class_handovers);

$check_handovers = $conn->query("SHOW COLUMNS FROM class_handovers LIKE 'handover_month'");
if($check_handovers && $check_handovers->num_rows == 0) {
    $conn->query("ALTER TABLE class_handovers ADD COLUMN handover_month VARCHAR(50) NOT NULL AFTER class_name");
}

// Ensure amount_handed_over exists if table already existed
$check_handed_over = $conn->query("SHOW COLUMNS FROM class_leaders LIKE 'amount_handed_over'");
if($check_handed_over && $check_handed_over->num_rows == 0) {
    $conn->query("ALTER TABLE class_leaders ADD COLUMN amount_handed_over DECIMAL(10,2) DEFAULT 0.00");
}

$sql_donations = 'CREATE TABLE IF NOT EXISTS donations (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    receiver_id INT(11) NOT NULL,
    donor_name VARCHAR(255) NOT NULL,
    donor_phone VARCHAR(20),
    donor_whatsapp VARCHAR(20) NOT NULL,
    donor_address TEXT,
    amount DECIMAL(10,2) NOT NULL,
    donation_month VARCHAR(50) NOT NULL,
    donation_date DATE NOT NULL,
    receipt_no VARCHAR(100) NOT NULL,
    is_verified TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (receiver_id) REFERENCES receivers(id) ON DELETE CASCADE
)';
$conn->query($sql_donations);

// Performance Indexes
$conn->query("CREATE INDEX IF NOT EXISTS idx_donations_status ON donations(status)");
$conn->query("CREATE INDEX IF NOT EXISTS idx_donations_created_at ON donations(created_at)");
$conn->query("CREATE INDEX IF NOT EXISTS idx_receivers_class_name ON receivers(class_name)");

$sql_messages = 'CREATE TABLE IF NOT EXISTS messages (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    receiver_id INT(11) NOT NULL,
    sender_type VARCHAR(10) DEFAULT \'admin\',
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (receiver_id) REFERENCES receivers(id) ON DELETE CASCADE
)';
$conn->query($sql_messages);

// Add sender_type column to messages if it doesn't exist
$check_msg_column = $conn->query("SHOW COLUMNS FROM messages LIKE 'sender_type'");
if($check_msg_column && $check_msg_column->num_rows == 0) {
    $conn->query("ALTER TABLE messages ADD COLUMN sender_type VARCHAR(10) DEFAULT 'admin' AFTER receiver_id");
}

// Add month_plan column if it doesn't exist
$check_column = $conn->query("SHOW COLUMNS FROM donations LIKE 'month_plan'");
if($check_column && $check_column->num_rows == 0) {
    $conn->query("ALTER TABLE donations ADD COLUMN month_plan VARCHAR(100) DEFAULT ''");
}

// Add status column if it doesn't exist
$check_status = $conn->query("SHOW COLUMNS FROM donations LIKE 'status'");
if($check_status && $check_status->num_rows == 0) {
    $conn->query("ALTER TABLE donations ADD COLUMN status VARCHAR(20) DEFAULT 'Received'");
}

// Receipt settings table
$sql_receipt_settings = 'CREATE TABLE IF NOT EXISTS receipt_settings (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    key_name VARCHAR(100) NOT NULL UNIQUE,
    x_pos INT(11) DEFAULT 0,
    y_pos INT(11) DEFAULT 0,
    font_size INT(11) DEFAULT 14,
    font_weight VARCHAR(30) DEFAULT \'600\',
    font_family VARCHAR(100) DEFAULT \'Poppins\',
    align VARCHAR(20) DEFAULT \'left\',
    color VARCHAR(20) DEFAULT \'#000000\'
)';
$conn->query($sql_receipt_settings);

$receipt_extra_columns = [
    'font_weight' => "ALTER TABLE receipt_settings ADD COLUMN font_weight VARCHAR(30) DEFAULT '600'",
    'font_family' => "ALTER TABLE receipt_settings ADD COLUMN font_family VARCHAR(100) DEFAULT 'Poppins'"
];
foreach ($receipt_extra_columns as $column => $alter_sql) {
    $check_column = $conn->query("SHOW COLUMNS FROM receipt_settings LIKE '$column'");
    if ($check_column && $check_column->num_rows == 0) {
        $conn->query($alter_sql);
    }
}

// App settings table for API keys etc
$sql_app_settings = 'CREATE TABLE IF NOT EXISTS app_settings (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    key_name VARCHAR(100) NOT NULL UNIQUE,
    key_value TEXT
)';
$conn->query($sql_app_settings);

// Uploaded fonts table
$sql_uploaded_fonts = 'CREATE TABLE IF NOT EXISTS uploaded_fonts (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    font_family VARCHAR(100) NOT NULL,
    font_weight VARCHAR(30) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)';
$conn->query($sql_uploaded_fonts);

// Default receipt settings if empty
$check_settings = $conn->query("SELECT COUNT(*) as count FROM receipt_settings");
$row = $check_settings->fetch_assoc();
if ($row['count'] == 0) {
    $default_settings = [
        "('receipt_no', 150, 520, 30, '600', 'Poppins', 'left', '#1f2937')",
        "('date', 720, 520, 30, '500', 'Poppins', 'left', '#1f2937')",
        "('donor_name', 190, 650, 38, '600', 'Poppins', 'left', '#111827')",
        "('address', 190, 740, 34, '400', 'Poppins', 'left', '#374151')",
        "('amount', 190, 830, 42, '700', 'Poppins', 'left', '#15803d')",
        "('plan', 840, 1070, 30, '500', 'Poppins', 'left', '#00d400')",
        "('months_grid', 840, 1150, 22, '600', 'Poppins', 'left', '#00d400')"
    ];
    $conn->query("INSERT INTO receipt_settings (key_name, x_pos, y_pos, font_size, font_weight, font_family, align, color) VALUES " . implode(",", $default_settings));
}

// Clean up unused/deprecated receipt settings
$conn->query("DELETE FROM receipt_settings WHERE key_name IN ('download_time')");

// Explicitly ensure all required receipt settings exist even if table was already seeded with partial/custom values
$required_keys = [
    'receipt_no' => "('receipt_no', 150, 520, 30, '600', 'Poppins', 'left', '#1f2937')",
    'date' => "('date', 720, 520, 30, '500', 'Poppins', 'left', '#1f2937')",
    'donor_name' => "('donor_name', 190, 650, 38, '600', 'Poppins', 'left', '#111827')",
    'address' => "('address', 190, 740, 34, '400', 'Poppins', 'left', '#374151')",
    'amount' => "('amount', 190, 830, 42, '700', 'Poppins', 'left', '#15803d')",
    'receiver_name' => "('receiver_name', 190, 930, 28, '600', 'Poppins', 'left', '#0f4c81')",
    'plan' => "('plan', 840, 1070, 30, '500', 'Poppins', 'left', '#00d400')",
    'months_grid' => "('months_grid', 840, 1150, 22, '600', 'Poppins', 'left', '#00d400')"
];

foreach ($required_keys as $key => $values) {
    $check = $conn->query("SELECT COUNT(*) as count FROM receipt_settings WHERE key_name = '$key'");
    if ($check && $check->fetch_assoc()['count'] == 0) {
        $conn->query("INSERT INTO receipt_settings (key_name, x_pos, y_pos, font_size, font_weight, font_family, align, color) VALUES " . $values);
    }
}
} // End Migration Block

// Function to safely execute queries without mysqlnd
function executeQuery($conn, $query) {
    $result = $conn->query($query);
    if (!$result) {
        error_log('MySQL Error: ' . $conn->error);
    }
    return $result;
}

// AUTO GENERATE CLASS PASSWORDS ONCE
if (!file_exists(__DIR__ . '/passwords_generated.txt')) {
    $q = "SELECT class_name, COUNT(id) as receivers_count FROM receivers GROUP BY class_name";
    $res = $conn->query($q);
    $pwd_list = [];
    if ($res) {
        while($row = $res->fetch_assoc()) {
            $c_name = $row['class_name'];
            $r_count = $row['receivers_count'];
            $pwd = str_replace(' ', '', $c_name) . $r_count . '@lr';
            $chk = $conn->query("SELECT id FROM class_leaders WHERE class_name = '" . $conn->real_escape_string($c_name) . "'");
            if ($chk && $chk->num_rows > 0) {
                $conn->query("UPDATE class_leaders SET password = '" . $conn->real_escape_string($pwd) . "' WHERE class_name = '" . $conn->real_escape_string($c_name) . "'");
            } else {
                $conn->query("INSERT INTO class_leaders (class_name, password) VALUES ('" . $conn->real_escape_string($c_name) . "', '" . $conn->real_escape_string($pwd) . "')");
            }
            $pwd_list[] = "- **" . $c_name . "**: `" . $pwd . "` (Campaigners: " . $r_count . ")";
        }
        file_put_contents(__DIR__ . '/passwords_generated.txt', implode("\n", $pwd_list));
    }

    // Add verified_months column if it doesn't exist (added for per-month verification)
    $check_vm = $conn->query("SHOW COLUMNS FROM donations LIKE 'verified_months'");
    if($check_vm && $check_vm->num_rows == 0) {
        $conn->query("ALTER TABLE donations ADD COLUMN verified_months TEXT DEFAULT NULL");
    }

    // Add initial_amount column if it doesn't exist
    $check_ia = $conn->query("SHOW COLUMNS FROM donations LIKE 'initial_amount'");
    if($check_ia && $check_ia->num_rows == 0) {
        $conn->query("ALTER TABLE donations ADD COLUMN initial_amount DECIMAL(10,2) DEFAULT NULL AFTER amount");
        $conn->query("UPDATE donations SET initial_amount = amount WHERE initial_amount IS NULL");
    }
}

// Load Caching Architecture
require_once __DIR__ . '/cache.php';

if (!function_exists('combine_months_renew')) {
    function combine_months_renew($old_months, $new_months) {
        if (empty($old_months)) return $new_months;
        if (empty($new_months)) return $old_months;

        $month_map = [
            'june' => 'Jun', 'jun' => 'Jun',
            'july' => 'Jul', 'jul' => 'Jul',
            'august' => 'Aug', 'aug' => 'Aug',
            'september' => 'Sep', 'sept' => 'Sep', 'sep' => 'Sep',
            'october' => 'Oct', 'oct' => 'Oct',
            'november' => 'Nov', 'nov' => 'Nov',
            'december' => 'Dec', 'dec' => 'Dec',
            'january' => 'Jan', 'jan' => 'Jan',
            'february' => 'Feb', 'feb' => 'Feb',
            'march' => 'Mar', 'mar' => 'Mar'
        ];
        
        $order = ['Jun' => 1, 'Jul' => 2, 'Aug' => 3, 'Sep' => 4, 'Oct' => 5, 'Nov' => 6, 'Dec' => 7, 'Jan' => 8, 'Feb' => 9, 'Mar' => 10];

        $old_arr = array_filter(array_map('trim', explode(',', $old_months)));
        $new_arr = array_filter(array_map('trim', explode(',', $new_months)));
        
        $seen = [];
        $result = [];
        
        foreach (array_merge($old_arr, $new_arr) as $m) {
            $lm = strtolower(trim($m));
            $norm = $month_map[$lm] ?? trim($m);
            if (!empty($norm) && !isset($seen[$norm])) {
                $seen[$norm] = true;
                $result[] = $norm;
            }
        }

        usort($result, function($a, $b) use ($order) {
            $oa = $order[$a] ?? 99;
            $ob = $order[$b] ?? 99;
            return $oa <=> $ob;
        });

        return implode(', ', $result);
    }
}
?>

