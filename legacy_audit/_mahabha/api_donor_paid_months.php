<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['receiver_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$receiver_id = $_SESSION['receiver_id'];
$phone = isset($_GET['phone']) ? trim($_GET['phone']) : '';

if (empty($phone)) {
    echo json_encode(['success' => true, 'paid_months' => []]);
    exit;
}

$stmt = $conn->prepare("SELECT donation_month, month_plan FROM donations WHERE receiver_id = ? AND (donor_phone = ? OR donor_whatsapp = ?)");
$stmt->bind_param("iss", $receiver_id, $phone, $phone);
$stmt->execute();
$result = $stmt->get_result();

$paid_months = [];
while ($row = $result->fetch_assoc()) {
    $months = explode(',', $row['donation_month']);
    foreach ($months as $m) {
        $m = trim($m);
        if (!empty($m) && $m !== '10 Months' && $m !== 'One Time Payment' && $m !== 'All Months') {
            $paid_months[] = strtolower($m);
        }
    }
    
    // Handle special cases
    if (stripos($row['donation_month'], '10 Months') !== false || stripos($row['month_plan'], 'All Months') !== false) {
        $paid_months = array_merge($paid_months, ['january', 'february', 'march', 'june', 'july', 'august', 'september', 'october', 'november', 'december']);
    }
}

$stmt->close();

$paid_months = array_unique($paid_months);

echo json_encode([
    'success' => true,
    'paid_months' => array_values($paid_months)
]);
