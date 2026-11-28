<?php
ob_start();
require_once 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver_id = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : (isset($_SESSION['receiver_id']) ? (int)$_SESSION['receiver_id'] : 0);
    $amount = (float)($_POST['amount'] ?? 0);
    $donor_name = trim($_POST['donor_name'] ?? '');
    $donor_phone = trim($_POST['donor_phone'] ?? '');
    $donor_whatsapp = trim($_POST['donor_whatsapp'] ?? '');
    $donor_address = trim($_POST['donor_address'] ?? '');
    $donation_month = trim($_POST['donation_month'] ?? ''); // e.g. July, August
    $month_plan = trim($_POST['month_plan'] ?? '');
    $donation_date = date('Y-m-d');
    $status = 'Received';
    
    if (empty($donor_name) || $amount <= 0 || empty($donation_month)) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Donor name, amount, and month are required']);
        exit;
    }

    // Fallback lookup if receiver_id wasn't passed directly
    if ($receiver_id <= 0) {
        $find_rec = $conn->prepare("SELECT receiver_id FROM donations WHERE donor_name = ? OR (donor_phone != '' AND donor_phone = ?) LIMIT 1");
        if ($find_rec) {
            $find_rec->bind_param("ss", $donor_name, $donor_phone);
            $find_rec->execute();
            $rec_res = $find_rec->get_result();
            if ($rec_res && $rec_res->num_rows > 0) {
                $receiver_id = (int)$rec_res->fetch_assoc()['receiver_id'];
            }
        }
        if ($receiver_id <= 0) {
            $default_rec = $conn->query("SELECT id FROM receivers ORDER BY id ASC LIMIT 1");
            if ($default_rec && $default_rec->num_rows > 0) {
                $receiver_id = (int)$default_rec->fetch_assoc()['id'];
            }
        }
    }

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

    // Check if donor record exists
    $existing = null;
    $search_query = $conn->prepare("
        SELECT id, receipt_no, amount, donation_month, month_plan, status, receiver_id, donor_address, donor_phone, donor_whatsapp
        FROM donations 
        WHERE (receiver_id = ? OR ? = 0)
          AND (
            (? != '' AND (donor_phone = ? OR donor_whatsapp = ?)) OR 
            (? != '' AND (donor_whatsapp = ? OR donor_phone = ?)) OR 
            (LOWER(TRIM(donor_name)) = LOWER(TRIM(?)))
          )
        ORDER BY id ASC LIMIT 1
    ");
    if ($search_query) {
        $search_query->bind_param("iisssssss", $receiver_id, $receiver_id, $donor_phone, $donor_phone, $donor_phone, $donor_whatsapp, $donor_whatsapp, $donor_whatsapp, $donor_name);
        $search_query->execute();
        $search_res = $search_query->get_result();
        if ($search_res && $search_res->num_rows > 0) {
            $existing = $search_res->fetch_assoc();
        }
    }
    
    if ($existing) {
        $existing_id = (int)$existing['id'];
        if ($receiver_id <= 0) $receiver_id = (int)$existing['receiver_id'];
        
        if (empty($donor_address)) $donor_address = $existing['donor_address'] ?? '';
        if (empty($donor_phone)) $donor_phone = $existing['donor_phone'] ?? '';
        if (empty($donor_whatsapp)) $donor_whatsapp = $existing['donor_whatsapp'] ?? '';
        
        $final_plan = !empty($month_plan) ? $month_plan : $existing['month_plan'];
        $new_receipt_no = 'MHB-' . date('Y') . '-' . rand(1000, 9999);

        // Insert new renewal transaction row to preserve exact receipt history per transaction
        $stmt = $conn->prepare("
            INSERT INTO donations (
                receiver_id, donor_name, donor_phone, donor_whatsapp, donor_address,
                amount, donation_month, donation_date, receipt_no, month_plan,
                status, is_verified, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Received', 0, NOW())
        ");
        $stmt->bind_param("issssdssss", $receiver_id, $donor_name, $donor_phone, $donor_whatsapp, $donor_address, $amount, $donation_month, $donation_date, $new_receipt_no, $final_plan);
        
        if ($stmt->execute()) {
            $inserted_id = $stmt->insert_id;
            
            // Calculate total accumulated support & combined months for this donor across all transactions
            $dname_esc = $conn->real_escape_string($donor_name);
            $tot_res = $conn->query("
                SELECT SUM(amount) as tot_sum, GROUP_CONCAT(donation_month SEPARATOR ', ') as all_m 
                FROM donations 
                WHERE receiver_id = $receiver_id AND LOWER(TRIM(donor_name)) = LOWER(TRIM('$dname_esc'))
            ");
            $tot_row = ($tot_res && $tot_res->num_rows > 0) ? $tot_res->fetch_assoc() : [];
            $new_total_amount = (float)($tot_row['tot_sum'] ?? $amount);
            $combined_months = combine_months_renew('', $tot_row['all_m'] ?? $donation_month);

            $rec_query = $conn->query("SELECT name, class_name, reg_number FROM receivers WHERE id = $receiver_id");
            $rec_info = ($rec_query && $rec_query->num_rows > 0) ? $rec_query->fetch_assoc() : [];

            // Invalidate financial caches
            if (function_exists('mahabha_invalidate_donation_cache')) {
                mahabha_invalidate_donation_cache($rec_info['class_name'] ?? null);
            }

            ob_clean();
            echo json_encode([
                'success' => true, 
                'id' => $inserted_id,
                'receipt_no' => $new_receipt_no, 
                'amount' => $amount, 
                'total_amount' => $new_total_amount,
                'donor_name' => $donor_name, 
                'donor_phone' => $donor_phone,
                'donor_whatsapp' => $donor_whatsapp,
                'donor_address' => $donor_address,
                'donation_month' => $combined_months, 
                'donation_month_full' => $combined_months, 
                'donation_date' => date('d M Y', strtotime($donation_date)),
                'month_plan' => $final_plan,
                'status' => 'Received',
                'is_verified' => 0,
                'receiver_name' => $rec_info['name'] ?? '',
                'receiver_class' => $rec_info['class_name'] ?? '',
                'receiver_reg' => $rec_info['reg_number'] ?? ''
            ]);
            exit;
        } else {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database error on renewal insert: ' . $stmt->error]);
            exit;
        }
    } else {
        $receipt_no = 'MHB-' . date('Y') . '-' . rand(1000, 9999);
        
        $stmt = $conn->prepare("INSERT INTO donations (receiver_id, donor_name, donor_phone, donor_whatsapp, donor_address, amount, initial_amount, donation_month, donation_date, receipt_no, month_plan, status, is_verified, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Received', 0, NOW())");
        $stmt->bind_param("issssddssss", $receiver_id, $donor_name, $donor_phone, $donor_whatsapp, $donor_address, $amount, $amount, $donation_month, $donation_date, $receipt_no, $month_plan);
        
        if ($stmt && $stmt->execute()) {
            $inserted_id = $conn->insert_id;
            $rec_query = $conn->query("SELECT name, class_name, reg_number FROM receivers WHERE id = $receiver_id");
            $rec_info = ($rec_query && $rec_query->num_rows > 0) ? $rec_query->fetch_assoc() : [];

            // Invalidate financial caches
            if (function_exists('mahabha_invalidate_donation_cache')) {
                mahabha_invalidate_donation_cache($rec_info['class_name'] ?? null);
            }

            ob_clean();
            echo json_encode([
                'success' => true, 
                'id' => $inserted_id,
                'receipt_no' => $receipt_no, 
                'amount' => $amount, 
                'donor_name' => $donor_name, 
                'donor_phone' => $donor_phone,
                'donor_whatsapp' => $donor_whatsapp,
                'donor_address' => $donor_address,
                'donation_month' => $donation_month, 
                'donation_month_full' => $donation_month, 
                'donation_date' => date('d M Y'),
                'month_plan' => $month_plan,
                'status' => 'Received',
                'is_verified' => 0,
                'receiver_name' => $rec_info['name'] ?? '',
                'receiver_class' => $rec_info['class_name'] ?? '',
                'receiver_reg' => $rec_info['reg_number'] ?? ''
            ]);
            exit;
        } else {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database error on insert: ' . $conn->error]);
            exit;
        }
    }
} else {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}

