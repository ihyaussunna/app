const fs = require('fs');

function extractAndCreateAPI(dashboardFile, apiFile, limitString, isClass) {
    let code = fs.readFileSync(dashboardFile, 'utf8');
    
    let match = code.match(/try\s*\{\s*\$donors_result\s*=\s*\$conn->query/);
    let start = match ? match.index : -1;
    let end = code.indexOf('<?php endforeach; else: ?>', start); // Stop before the 'else: no receipts found' block
    
    if (start === -1 || end === -1) {
        console.log('Failed to find block in ' + dashboardFile);
        return;
    }
    
    let block = code.substring(start, end);
    
    let sqlReplacement = isClass ? 
    `$leader_class = $_POST['class_name'] ?? '';
    try {
        $donors_result = $conn->query("
            SELECT d.*, r.name as receiver_name, r.class_name, r.hn_number, r.phone as receiver_phone
            FROM donations d
            JOIN receivers r ON d.receiver_id = r.id
            WHERE r.class_name = '" . $conn->real_escape_string($leader_class) . "'
            ORDER BY CAST(r.hn_number AS UNSIGNED) ASC, d.created_at DESC
            LIMIT 10000 OFFSET 300
        ");` 
    :
    `try {
        $donors_result = $conn->query("
            SELECT d.*, r.name as receiver_name, r.class_name, r.hn_number, r.phone as receiver_phone
            FROM donations d
            JOIN receivers r ON d.receiver_id = r.id
            ORDER BY r.class_name ASC, CAST(r.hn_number AS UNSIGNED) ASC, d.created_at DESC
            LIMIT 10000 OFFSET 300
        ");`;
        
    block = block.replace(/try\s*\{[\s\S]*?catch \([^\)]+\)\s*\{\s*\$donors_error[^}]+\}\s*/, sqlReplacement + '\n} catch(Exception $e) { $donors_error = $e->getMessage(); }\n');
    
    block = block.replace(/<script>[\s\S]*?<\/script>/, `<?php
    $response_data = [
        'payments' => array_map('array_keys', $donor_payments),
        'latestRow' => $donor_latest,
        'html' => ''
    ];
    ob_start();
?>`);

    let finalCode = `<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}
$donors_error = '';
?>
<?php
` + block + `
<?php
$response_data['html'] = ob_get_clean();
echo json_encode($response_data);
?>`;

    fs.writeFileSync(apiFile, finalCode);
    console.log('Created ' + apiFile);
}

extractAndCreateAPI('dashboard-admin.php', 'api_load_admin_donors.php', 'LIMIT 10000 OFFSET 300', false);
extractAndCreateAPI('dashboard-class.php', 'api_load_class_donors.php', 'LIMIT 10000 OFFSET 300', true);
