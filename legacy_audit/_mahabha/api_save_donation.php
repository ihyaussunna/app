<?php
ob_start();
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['receiver_id'])) {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver_id = (int)$_SESSION['receiver_id'];
    $amount = (float)($_POST['amount'] ?? 0);
    $donor_name = trim($_POST['donor_name'] ?? '');
    $donor_phone = trim($_POST['donor_phone'] ?? '');
    $donor_whatsapp = trim($_POST['donor_whatsapp'] ?? '');
    $donor_address = trim($_POST['donor_address'] ?? '');
    $donation_month = trim($_POST['donation_month'] ?? '');
    $donation_date = $_POST['donation_date'] ?? date('Y-m-d');
    $month_plan = trim($_POST['month_plan'] ?? '');
    $custom_month_plan = trim($_POST['custom_month_plan'] ?? '');
    if ($month_plan === 'Custom' && $custom_month_plan !== '') {
        $month_plan = $custom_month_plan . '/month';
    }
    
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $status = $_POST['status'] ?? 'Received';
    if (!in_array($status, ['Received', 'Pending'])) {
        $status = 'Received';
    }

    if (empty($donor_name) || $amount <= 0) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Donor name and amount are required']);
        exit;
    }

    // Helper to combine months cleanly without duplicates
    if (!function_exists('combine_months_list')) {
        function combine_months_list($old_months, $new_months) {
            if (empty($old_months)) return $new_months;
            if (empty($new_months)) return $old_months;

            $old_arr = array_filter(array_map('trim', explode(',', $old_months)));
            $new_arr = array_filter(array_map('trim', explode(',', $new_months)));
            
            $lower_seen = [];
            $result = [];
            
            foreach (array_merge($old_arr, $new_arr) as $m) {
                $lm = strtolower($m);
                if (!empty($m) && !isset($lower_seen[$lm])) {
                    $lower_seen[$lm] = true;
                    $result[] = $m;
                }
            }
            return implode(', ', $result);
        }
    }
    
    // Prevent double-submission: Check if identical donation was made in the last 10 seconds
    $dup_check = $conn->prepare("SELECT id, receipt_no FROM donations WHERE receiver_id = ? AND donor_name = ? AND amount = ? AND created_at >= NOW() - INTERVAL 10 SECOND");
    $dup_check->bind_param("isd", $receiver_id, $donor_name, $amount);
    $dup_check->execute();
    $dup_res = $dup_check->get_result();
    if ($dup_res && $dup_res->num_rows > 0) {
        $existing = $dup_res->fetch_assoc();
        ob_clean();
        echo json_encode([
            'success' => true, 
            'receipt_no' => $existing['receipt_no'],
            'amount' => $amount,
            'donor_name' => $donor_name,
            'donor_phone' => $donor_phone,
            'donor_whatsapp' => $donor_whatsapp,
            'donation_month' => $donation_month,
            'donation_date' => $donation_date,
            'donor_address' => $donor_address,
            'status' => $status,
            'month_plan' => $month_plan,
            'receiver_name' => $_SESSION['receiver_name'] ?? '',
            'receiver_class' => $_SESSION['receiver_class'] ?? '',
            'receiver_reg' => $_SESSION['receiver_reg'] ?? ''
        ]);
        exit;
    }
    
    // Each donation entry receives its own dedicated transaction record to prevent donor names from being overwritten
    $receipt_no = 'MHB-' . date('Y') . '-' . rand(1000, 9999);
        
    $stmt = $conn->prepare("INSERT INTO donations (receiver_id, donor_name, donor_phone, donor_whatsapp, donor_address, amount, initial_amount, donation_month, donation_date, receipt_no, month_plan, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    if (!$stmt) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param("issssddsssss", $receiver_id, $donor_name, $donor_phone, $donor_whatsapp, $donor_address, $amount, $amount, $donation_month, $donation_date, $receipt_no, $month_plan, $status);
        
    if ($stmt->execute()) {
        // Invalidate aggregate caches immediately
        if (function_exists('mahabha_invalidate_donation_cache')) {
            mahabha_invalidate_donation_cache($_SESSION['receiver_class'] ?? null);
        }
        ob_clean();
        echo json_encode([
            'success' => true, 
            'receipt_no' => $receipt_no,
            'amount' => $amount,
            'donor_name' => $donor_name,
            'donor_phone' => $donor_phone,
            'donor_whatsapp' => $donor_whatsapp,
            'donation_month' => $donation_month,
            'donation_date' => $donation_date,
            'donor_address' => $donor_address,
            'status' => $status,
            'month_plan' => $month_plan,
            'receiver_name' => $_SESSION['receiver_name'] ?? '',
            'receiver_class' => $_SESSION['receiver_class'] ?? '',
            'receiver_reg' => $_SESSION['receiver_reg'] ?? ''
        ]);
        exit;
    } else {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
            exit;
        }
} else {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>


