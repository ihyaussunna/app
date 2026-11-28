<?php
require_once 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!isset($_POST['donation_id']) || !is_numeric($_POST['donation_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid donation ID.']);
    exit;
}

$donation_id = (int)$_POST['donation_id'];
$unverify = isset($_POST['unverify']) && $_POST['unverify'] == 1 ? true : false;
$month_to_verify = isset($_POST['month']) ? trim($_POST['month']) : '';

try {
    // Get current record
    $stmt = $conn->prepare("SELECT donation_month, is_verified, verified_months FROM donations WHERE id = ?");
    $stmt->bind_param("i", $donation_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Donation not found.']);
        exit;
    }
    
    $row = $result->fetch_assoc();
    $stmt->close();
    
    $donation_months_str = $row['donation_month'];
    $is_verified_old = (int)$row['is_verified'];
    $verified_months_str = (string)$row['verified_months'];
    
    if ($month_to_verify !== '') {
        // Handle per-month verification
        
        // Backward compatibility: if it was fully verified but verified_months is empty
        if ($is_verified_old === 1 && empty($verified_months_str)) {
            if (stripos($donation_months_str, '10 Months') !== false || stripos($donation_months_str, 'All Months') !== false) {
                $all_m = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                $verified_months_str = implode(',', $all_m);
            } else {
                $verified_months_str = $donation_months_str;
            }
        }
        
        $verified_arr = array_filter(array_map('trim', explode(',', $verified_months_str)));
        
        if ($unverify) {
            // Remove month
            $verified_arr = array_diff($verified_arr, [$month_to_verify]);
        } else {
            // Add month
            if (!in_array($month_to_verify, $verified_arr)) {
                $verified_arr[] = $month_to_verify;
            }
        }
        
        $new_verified_str = implode(',', $verified_arr);
        $new_is_verified = (count($verified_arr) > 0) ? 1 : 0; // If any month is verified, keep is_verified=1 for simple checks
        
        $upd = $conn->prepare("UPDATE donations SET is_verified = ?, verified_months = ? WHERE id = ?");
        $upd->bind_param("isi", $new_is_verified, $new_verified_str, $donation_id);
        $upd->execute();
        $upd->close();
        
        if (function_exists('mahabha_invalidate_donation_cache')) {
            mahabha_invalidate_donation_cache();
        }
        
        echo json_encode(['success' => true, 'message' => 'Month verification updated.']);
    } else {
        // Full payment verification (e.g., One Time Payment)
        $new_is_verified = $unverify ? 0 : 1;
        $new_verified_str = $unverify ? '' : $donation_months_str;
        
        $upd = $conn->prepare("UPDATE donations SET is_verified = ?, verified_months = ? WHERE id = ?");
        $upd->bind_param("isi", $new_is_verified, $new_verified_str, $donation_id);
        $upd->execute();
        $upd->close();
        
        if (function_exists('mahabha_invalidate_donation_cache')) {
            mahabha_invalidate_donation_cache();
        }
        
        echo json_encode(['success' => true, 'message' => 'Payment verification updated.']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
