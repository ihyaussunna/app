<?php
ob_start();
if (!defined('JSON_INVALID_UTF8_SUBSTITUTE')) { define('JSON_INVALID_UTF8_SUBSTITUTE', 0); }
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'config.php';
error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_SESSION['leader_logged_in']) && !isset($_SESSION['admin_logged_in']) && !isset($_SESSION['user_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}
session_write_close(); // Prevent session file locking on concurrent requests
$donors_error = '';
?>
<?php
$leader_class = $_POST['class_name'] ?? $_SESSION['leader_class'] ?? '';
header('Content-Type: application/json; charset=utf-8');
    try {
        $donors_result = $conn->query("
            SELECT d.*, r.name as receiver_name, r.class_name, r.hn_number, r.phone as receiver_phone
            FROM donations d
            JOIN receivers r ON d.receiver_id = r.id
            WHERE r.class_name = '" . $conn->real_escape_string($leader_class) . "'
            ORDER BY CAST(r.hn_number AS UNSIGNED) ASC, d.created_at DESC
        ");
} catch(Exception $e) { $donors_error = $e->getMessage(); }
if($donors_result && $donors_result->num_rows > 0):
                                         $all_donors = [];
                                         $donor_payments = [];
                                         $donor_payments_keys = [];
                                         $donor_month_statuses = [];
                                         $donor_latest = [];
                                         $donor_totals = [];
                                         $donor_verified_totals = [];
                                         $donor_unverified_totals = [];
                                         $donor_rows = [];
                                         
                                         while($donor = $donors_result->fetch_assoc()) {
                                             $dkey = strtolower(trim((string)($donor['donor_name'] ?? ''))) . '_' . preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? ''));
                                             $donor_totals[$dkey] = ($donor_totals[$dkey] ?? 0) + $donor['amount'];
                                             if ($donor['is_verified'] == 1) {
                                                 $donor_verified_totals[$dkey] = ($donor_verified_totals[$dkey] ?? 0) + $donor['amount'];
                                             } else {
                                                 $donor_unverified_totals[$dkey] = ($donor_unverified_totals[$dkey] ?? 0) + $donor['amount'];
                                             }
                                             $donor_rows[$dkey][] = $donor;
                                         }
                                         
                                         $rowIndex = 0;
                                         $class_sl_no_counter = 0;
                                         $processed_dkeys = [];
                                         $donors_result->data_seek(0);
                                         while($donor = $donors_result->fetch_assoc()) {
                                             $dkey = strtolower(trim((string)($donor['donor_name'] ?? ''))) . '_' . preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? ''));
                                             if (!in_array($dkey, $processed_dkeys)) {
                                                 $processed_dkeys[] = $dkey;
                                                 $rowIndex++;
                                                 $class_sl_no_counter++;
                                                 $donor['sl_no'] = $class_sl_no_counter;
                                                 $donor_latest[$dkey] = $rowIndex;
                                                 $all_donors[] = $donor;
                                             }
                                         }
                                         
                                                                                   $all_months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                                          foreach ($donor_rows as $dkey => $rows) {
                                              $latest_donor = $rows[0];
                                              $plan_str = $latest_donor['month_plan'] ?? '';
                                              
                                              if ($latest_donor['donation_month'] === 'One Time Payment' || $plan_str === 'One Time Payment' || ($latest_donor['donation_month'] === '' && $plan_str === '')) {
                                                  $donor_payments[$dkey] = [];
                                                  $donor_payments_keys[$dkey] = [];
                                                  continue;
                                              }
                                              
                                              $donor_payments[$dkey] = [];
                                              $donor_payments_keys[$dkey] = [];
                                              $donor_month_statuses[$dkey] = [];
                                              
                                              // Initialize all months as unpaid
                                              foreach ($all_months as $m) {
                                                  $donor_payments[$dkey][$m] = ['status' => 'unpaid'];
                                              }
                                              
                                              // Loop through all receipts of this donor in reverse order (chronological)
                                              $reversed_rows = array_reverse($rows);
                                              foreach ($reversed_rows as $r) {
                                                  $donation_months = $r['donation_month'] ?? '';
                                                  $is_all = (stripos($donation_months, '10 Months') !== false || stripos($donation_months, 'All Months') !== false || stripos($plan_str, 'All Months') !== false);
                                                  
                                                  foreach ($all_months as $m) {
                                                      $is_active = $is_all || stripos($donation_months, $m) !== false;
                                                      if ($is_active) {
                                                          // Check if this month is verified for this receipt
                                                          $verified_months_arr = array_filter(array_map('trim', explode(',', $r['verified_months'] ?? '')));
                                                          $is_verif_old = ($r['is_verified'] ?? 0) == 1;
                                                          if ($is_verif_old && empty($verified_months_arr)) {
                                                              $is_verif = true;
                                                          } else {
                                                              $is_verif = false;
                                                              foreach ($verified_months_arr as $vm) {
                                                                  if (stripos($vm, $m) !== false || stripos($m, $vm) !== false) {
                                                                      $is_verif = true;
                                                                      break;
                                                                  }
                                                              }
                                                          }
                                                          
                                                          $status = $is_verif ? 'verified' : 'unverified';
                                                          
                                                          // Store the status, prioritizing verified if a month has multiple entries
                                                          if (($donor_payments[$dkey][$m]['status'] ?? 'unpaid') !== 'verified') {
                                                              $donor_payments[$dkey][$m] = [
                                                                  'status' => $status,
                                                                  'donor' => $r
                                                              ];
                                                              $donor_month_statuses[$dkey][$m] = $status;
                                                              if (!in_array($m, $donor_payments_keys[$dkey])) {
                                                                  $donor_payments_keys[$dkey][] = $m;
                                                              }
                                                          }
                                                      }
                                                  }
                                              }
                                          }
                                      ?>
                                     <?php
    $response_data = [
        'payments' => $donor_month_statuses,
        'latestRow' => $donor_latest,
        'html' => ''
    ];
    ob_start();
?>
                                     <?php
                                          $rowIndex = 0;
                                          foreach($all_donors as $donor):
                                             $rowIndex++;
                                             $dkey = strtolower(trim((string)($donor['donor_name'] ?? ''))) . '_' . preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? ''));
                                             if ($rowIndex !== $donor_latest[$dkey]) continue;
                                            $donor_blob = str_replace(array("\r", "\n"), ' ', strtolower(($donor['receipt_no'] ?? '').' '.($donor['donor_name'] ?? '').' '.($donor['donor_phone'] ?? '').' '.($donor['donor_whatsapp'] ?? '').' '.($donor['donor_address'] ?? '').' '.($donor['receiver_name'] ?? '').' '.($donor['month_plan'] ?? '').' '.($donor['status'] ?? '')));
                                             $donor_digits = preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? ''));
                                             if (strlen($donor_digits) === 10) { $donor_digits = '91'.$donor_digits; }
                                             
                                             $js_dkey_str = json_encode((string)(strtolower(trim((string)($donor['donor_name'] ?? ''))) . '_' . preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? ''))), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                             if (!$js_dkey_str) $js_dkey_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)(strtolower(trim((string)($donor['donor_name'] ?? ''))) . '_' . preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? '')))));
                                             $js_dkey = htmlspecialchars($js_dkey_str ?: '""', ENT_QUOTES);
                                    ?>
                                    <tbody class="donor-group" x-data="{ expanded: sessionStorage.getItem('expandedDkey') === <?php echo $js_dkey; ?> }"
                                        data-index="<?php echo $rowIndex; ?>"
                                        data-donor-name="<?php echo htmlspecialchars($donor['donor_name'] ?? ''); ?>"
                                        data-donor-phone="<?php echo htmlspecialchars($donor['donor_phone'] ?? ''); ?>"
                                        data-donor-plan="<?php echo htmlspecialchars($donor['month_plan'] ?? ''); ?>"
                                        data-donor-amount="<?php echo htmlspecialchars($donor['amount'] ?? '0'); ?>"
                                        data-donor-receipt="<?php echo htmlspecialchars($donor['receipt_no'] ?? ''); ?>"
                                        data-donor-date="<?php echo date('d M Y', strtotime($donor['donation_date'] ?? $donor['created_at'])); ?>"
                                        data-donor-month="<?php echo htmlspecialchars($donor['donation_month'] ?? ''); ?>"
                                        data-donor-status="<?php echo htmlspecialchars($donor['status'] ?? ''); ?>"
<?php
                                            $js_blob_str = json_encode((string)$donor_blob, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                            if (!$js_blob_str) $js_blob_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)$donor_blob));
                                            $js_blob = htmlspecialchars($js_blob_str ?: '""', ENT_QUOTES);
                                            $js_status_str = json_encode((string)($donor['status'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                            if (!$js_status_str) $js_status_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)($donor['status'] ?? '')));
                                            $js_status = htmlspecialchars($js_status_str ?: '""', ENT_QUOTES);
                                            $js_dmonth_str = json_encode((string)($donor['donation_month'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                            if (!$js_dmonth_str) $js_dmonth_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)($donor['donation_month'] ?? '')));
                                            $js_dmonth = htmlspecialchars($js_dmonth_str ?: '""', ENT_QUOTES);
                                            $js_mplan_str = json_encode((string)($donor['month_plan'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                            if (!$js_mplan_str) $js_mplan_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)($donor['month_plan'] ?? '')));
                                            $js_mplan = htmlspecialchars($js_mplan_str ?: '""', ENT_QUOTES);
                                            $js_is_verified = $donor['is_verified'] == 1 ? '1' : '0';
                                        ?>
                                          x-show="(filterStatus || filterMonth || filterPlan || searchQuery || sortOrder || true) && <?php echo $js_blob; ?>.includes(searchQuery.toLowerCase()) && shouldShowRow(<?php echo $js_dkey; ?>, <?php echo $js_status; ?>, <?php echo $js_mplan; ?>, <?php echo $js_is_verified === '1' ? 'true' : 'false'; ?>)">
                                        
                                        <tr class="hover:bg-gray-50 donor-row cursor-pointer border-b border-gray-100" @click="expanded = !expanded; sessionStorage.setItem('expandedDkey', expanded ? <?php echo $js_dkey; ?> : '');">
                                        
                                        <td class="py-4 px-6 font-semibold text-gray-700 text-center sl-no">
                                            <?php echo htmlspecialchars($donor['sl_no']); ?>
                                        </td>
                                        
                                        <td class="py-4 px-6 font-semibold text-gray-900">
                                            <?php echo htmlspecialchars($donor['receipt_no'] ?? ''); ?>
                                            <div class="text-xs text-indigo-600 font-bold mt-0.5" title="Donation Date"><i class="fa-regular fa-calendar-check mr-1"></i><?php echo date('d M Y', strtotime($donor['donation_date'] ?? $donor['created_at'])); ?></div>
                                        </td>
                                        
                                        <td class="py-4 px-6 font-semibold text-gray-900">
                                            <div class="flex items-center justify-between">
                                                <div>
                                                    <?php echo htmlspecialchars($donor['donor_name'] ?? ''); ?>
                                                    <div class="text-xs text-gray-500 font-normal mt-0.5"><i class="fa-solid fa-phone mr-1"></i><a href="tel:<?php echo htmlspecialchars($donor['donor_phone'] ?: 'N/A'); ?>" class="hover:text-blue-600 transition-colors"><?php echo htmlspecialchars($donor['donor_phone'] ?: 'N/A'); ?></a></div>
                                                    <?php if(!empty($donor['donor_whatsapp'])): ?>
                                                    <?php
                                                    $wa_digits = preg_replace('/\D+/', '', (string)($donor['donor_whatsapp'] ?? ''));
                                                    if (strlen($wa_digits) === 10) { $wa_digits = '91'.$wa_digits; }
                                                    ?>
                                                    <div class="text-xs text-green-600 font-bold mt-0.5"><i class="fa-brands fa-whatsapp mr-1"></i><a href="https://wa.me/<?php echo $wa_digits; ?>" target="_blank" class="hover:text-green-700 transition-colors"><?php echo htmlspecialchars($donor['donor_whatsapp'] ?? ''); ?></a></div>
                                                    <?php endif; ?>
                                                </div>
                                                <i class="fa-solid fa-chevron-down text-gray-400 transition-transform ml-2" :class="expanded ? 'rotate-180' : ''"></i>
                                            </div>
                                        </td>
                                        
                                        <td class="py-4 px-6 text-center">
                                            <?php 
                                            $donation_months = $donor['donation_month'] ?? '';
                                            $plan = $donor['month_plan'] ?? '';
                                            $is_verified = ($donor['is_verified'] == 1);
                                            
                                            if ($donation_months === 'One Time Payment' || $plan === 'One Time Payment' || ($donation_months === '' && $plan === '')) {
                                                echo '<span class="bg-indigo-100 text-indigo-700 px-2 py-1 rounded text-xs font-bold whitespace-nowrap">' . ($plan ?: 'One Time Payment') . '</span>';
                                            } else {
                                                if ($plan) echo '<div class="text-[11px] font-bold text-indigo-600 mb-1.5 text-center uppercase tracking-wider">' . htmlspecialchars($plan) . '</div>';
                                                $all_months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                                                echo '<div class="grid grid-cols-5 gap-1.5 justify-center min-w-[160px] mx-auto" title="' . htmlspecialchars($plan) . '">';
                                                
                                                $plan_rate = 100;
                                                if (stripos($plan, '10 Month') !== false) {
                                                    $plan_rate = 100;
                                                } else if (preg_match('/(\d+)/', $plan, $matches)) {
                                                    $val = (float)$matches[1];
                                                    if ($val > 0) {
                                                        $plan_rate = $val;
                                                    }
                                                }
                                                
                                                foreach($all_months as $m) {
                                                    $pay_info = $donor_payments[$dkey][$m] ?? ['status' => 'unpaid'];
                                                    if ($pay_info['status'] !== 'unpaid') {
                                                        $receipt_data = $pay_info['donor'];
                                                        $is_verified = ($pay_info['status'] === 'verified');
                                                        $r_status = $receipt_data['status'] ?? 'Received';
                                                        
                                                        if ($r_status === 'Received') {
                                                            if ($is_verified) {
                                                                $bg = 'bg-emerald-500 text-white border-emerald-600 shadow-sm hover:bg-emerald-600';
                                                            } else {
                                                                $bg = 'bg-blue-500 text-white border-blue-600 shadow-sm hover:bg-blue-600';
                                                            }
                                                        } else {
                                                            $bg = 'bg-gray-800 text-white border-gray-900 shadow-sm hover:bg-gray-700';
                                                        }
                                                        
                                                        // Calculate exact amount for this specific month transaction
                                                        $exact_m_amount = 0;
                                                        if (!empty($receipt_data['amount']) && (float)$receipt_data['amount'] > 0) {
                                                            $r_months_str = $receipt_data['donation_month'] ?? '';
                                                            $r_months_arr = array_values(array_filter(array_map('trim', explode(',', $r_months_str)), function($v) {
                                                                return !empty($v) && !in_array($v, ['One Time Payment', 'Custom Selection', '10 Months', 'All Months']);
                                                            }));
                                                            
                                                            $r_m_count = count($r_months_arr);
                                                            $tx_amount = (float)$receipt_data['amount'];
                                                            
                                                            if ($r_m_count > 1 && $plan_rate > 0) {
                                                                $expected_total = $r_m_count * $plan_rate;
                                                                if ($tx_amount > $expected_total) {
                                                                    $m_idx = array_search($m, $r_months_arr);
                                                                    if ($m_idx !== false && $m_idx === ($r_m_count - 1)) {
                                                                        $exact_m_amount = $plan_rate + ($tx_amount - $expected_total);
                                                                    } else {
                                                                        $exact_m_amount = $plan_rate;
                                                                    }
                                                                } else {
                                                                    $exact_m_amount = round($tx_amount / $r_m_count, 2);
                                                                }
                                                            } else if ($r_m_count === 1) {
                                                                $exact_m_amount = $tx_amount;
                                                            } else {
                                                                $exact_m_amount = $tx_amount;
                                                            }
                                                        }
                                                        if ($exact_m_amount <= 0) {
                                                            $exact_m_amount = $plan_rate;
                                                        }

                                                         $all_donor_paid_months = isset($donor_payments_keys[$dkey]) ? implode(', ', $donor_payments_keys[$dkey]) : ($receipt_data['donation_month'] ?? $m);
                                                         $json_data_arr = [
                                                             'id' => $receipt_data['id'] ?? 0,
                                                             'is_verified' => $is_verified ? 1 : 0,
                                                             'receipt_no' => $receipt_data['receipt_no'],
                                                             'donor_name' => $receipt_data['donor_name'],
                                                             'donor_address' => $receipt_data['donor_address'] ?? $donor['donor_address'],
                                                             'amount' => $exact_m_amount,
                                                             'donation_date' => date('d M Y', strtotime($receipt_data['donation_date'] ?? $receipt_data['created_at'])),
                                                             'month_plan' => $receipt_data['month_plan'] ?? $plan,
                                                             'donation_month' => $all_donor_paid_months,
                                                             'donation_month_full' => $all_donor_paid_months,
                                                            'status' => $r_status,
                                                            'donor_whatsapp' => preg_replace('/\D+/', '', $receipt_data['donor_whatsapp'] ?: $receipt_data['donor_phone']),
                                                            'donor_phone' => preg_replace('/\D+/', '', $receipt_data['donor_whatsapp'] ?: $receipt_data['donor_phone']),
                                                            'receiver_name' => $receipt_data['receiver_name'] ?? $donor['receiver_name'],
                                                            'receiver_class' => $receipt_data['receiver_class'] ?? $donor['receiver_class'] ?? $leader_class,
                                                            'receiver_reg' => $receipt_data['receiver_reg'] ?? $donor['receiver_reg'] ?? ''
                                                        ];
                                                        $json_str = json_encode($json_data_arr, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                                        if (!$json_str) {
                                                            $json_str = json_encode(array_map(function($v) { return is_string($v) ? @iconv("UTF-8", "UTF-8//IGNORE", $v) : $v; }, $json_data_arr));
                                                        }
                                                        $json_data = htmlspecialchars($json_str ?: "{}", ENT_QUOTES, "UTF-8");
                                                        
                                                        echo '<button type="button" onclick=\'window.dispatchEvent(new CustomEvent("open-month-receipt", { detail: ' . $json_data . ' }))\' class="cursor-pointer text-[10px] sm:text-xs font-bold border rounded px-1 py-1 text-center whitespace-nowrap tracking-tight transition ' . $bg . '" title="View Receipt">' . $m . '</button>';
                                                    } else {
                                                        $bg = 'bg-gray-50 text-gray-400 border-gray-200';
                                                        echo '<div class="text-[10px] sm:text-xs font-bold border rounded px-1 py-1 text-center whitespace-nowrap tracking-tight ' . $bg . '">' . $m . '</div>';
                                                    }
                                                }
                                                echo '</div>';
                                            }
                                            ?>
                                        </td>
                                        
                                        <td class="py-4 px-6 text-gray-600"><?php echo htmlspecialchars($donor['donor_address'] ?: 'N/A'); ?></td>
                                        
                                        <td class="py-4 px-6">
                                            <div class="font-bold text-indigo-700 text-sm flex items-center gap-2 mb-1">
                                                <span class="w-5 h-5 rounded-full bg-indigo-100 flex items-center justify-center text-[10px]"><?php echo htmlspecialchars($donor['hn_number'] ?: '-'); ?></span>
                                                <?php echo htmlspecialchars($donor['receiver_name'] ?? ''); ?>
                                            </div>
                                            <div class="text-xs text-gray-500 flex items-center gap-2">
                                                <span><?php echo htmlspecialchars($donor['class_name'] ?? ''); ?></span>
                                                <?php if(!empty($donor['receiver_phone'])): ?>
                                                <span class="text-gray-300">|</span>
                                                <span><i class="fa-solid fa-phone text-[10px] text-gray-400 mr-1"></i><a href="tel:<?php echo htmlspecialchars($donor['receiver_phone']); ?>" class="hover:text-blue-600 transition-colors"><?php echo htmlspecialchars($donor['receiver_phone']); ?></a></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <td class="py-4 px-6 font-extrabold text-emerald-600 text-right">
                                            <span x-show="filterStatus !== 'Pending' || filterMonth === 'All'">&#8377;<?php echo number_format((float)($donor_totals[$dkey] ?? 0), 2); ?></span>
                                            <span x-show="filterStatus === 'Pending' && filterMonth !== 'All'" class="text-red-500">&#8377;0.00</span>
                                        </td>
                                        
                                        <td class="py-4 px-6 text-center">
                                            <span x-show="filterStatus !== 'Pending' || filterMonth === 'All'">
                                                <?php if ($donor['status'] == 'Received'): ?>
                                                    <span class="inline-block bg-blue-100 text-blue-700 px-2 py-1 rounded text-[10px] font-bold mb-1">Received</span>
                                                <?php elseif ($donor['status'] == 'Handed Over'): ?>
                                                    <span class="inline-block bg-yellow-100 text-yellow-700 px-2 py-1 rounded text-[10px] font-bold mb-1">Handed Over</span>
                                                <?php else: ?>
                                                    <span class="inline-block bg-gray-100 text-gray-600 px-2 py-1 rounded text-[10px] font-bold mb-1">Not Given</span>
                                                <?php endif; ?>
                                            </span>
                                            <span style="display: none;" x-show="filterStatus === 'Pending' && filterMonth !== 'All'" class="inline-block bg-red-100 text-red-700 px-2 py-1 rounded text-[10px] font-bold mb-1">
                                                Pending for <span x-text="filterMonth"></span>
                                            </span>
                                            <br>
                                            <?php if ($donor['is_verified'] == 1): ?>
                                                <span x-show="filterStatus !== 'Pending' || filterMonth === 'All'" class="inline-flex items-center gap-1 bg-green-100 text-green-700 px-2 py-0.5 rounded text-[10px] font-bold"><i class="fa-solid fa-check-circle"></i> Verified</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td class="py-4 px-6 text-right whitespace-nowrap">
                                            <a href="https://wa.me/<?php echo htmlspecialchars($donor_digits); ?>?text=<?php echo urlencode('Thank you for supporting AL MAHABAH.'); ?>" target="_blank" class="text-green-600 hover:text-green-800 mx-1 inline-block align-middle" title="WhatsApp Message"><i class="fa-brands fa-whatsapp text-lg"></i></a>
                                            <?php $current_dkey = strtolower(trim((string)($donor['donor_name'] ?? ''))) . '_' . preg_replace('/\D+/', '', (string)(($donor['donor_whatsapp'] ?: $donor['donor_phone']) ?? '')); ?>
                                            <?php
                                            $renew_data = json_encode([
                                                'name' => $donor['donor_name'] ?? '',
                                                'phone' => $donor['donor_phone'] ?? '',
                                                'whatsapp' => $donor['donor_whatsapp'] ?? '',
                                                'address' => $donor['donor_address'] ?? '',
                                                'plan' => $donor['month_plan'] ?? '',
                                                'paidMonths' => isset($donor_payments_keys[$current_dkey]) ? implode(',', $donor_payments_keys[$current_dkey]) : '',
                                                'receiver_id' => $donor['receiver_id'] ?? ''
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
                                            ?>
                                            <button type="button" onclick='window.dispatchEvent(new CustomEvent("open-renew-modal", { detail: <?php echo $renew_data; ?> }))' class="text-indigo-600 hover:text-indigo-800 mx-1 bg-indigo-50 hover:bg-indigo-100 px-2 py-1 rounded shadow-sm text-xs font-bold transition inline-block align-middle border border-indigo-200" title="Add Next Payment">
                                                <i class="fa-solid fa-plus mr-1"></i>Renew
                                            </button>
                                        </td>
                                    </tr>
                                    <tr x-show="expanded" class="bg-gray-50/50 border-b border-gray-200" style="display: none;">
                                        <td colspan="8" class="p-4 sm:p-6 cursor-default">
                                            <div class="bg-white rounded-xl border border-indigo-100 shadow-sm p-4">
                                                <h4 class="text-xs font-black text-indigo-800 uppercase tracking-wider mb-3 pb-2 border-b border-indigo-50"><i class="fa-solid fa-list-check mr-2"></i>Month Verification</h4>
                                                <div class="flex flex-wrap gap-2">
                                                    <?php
                                                    $all_months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                                                    $donation_months = $donor['donation_month'] ?? '';
                                                    $plan = $donor['month_plan'] ?? '';
                                                    $is_all = (stripos($donation_months, '10 Months') !== false || stripos($donation_months, 'All Months') !== false || stripos($plan, 'All Months') !== false);
                                                    
                                                                                                         foreach($all_months as $m) {
                                                         $pay_info = $donor_payments[$current_dkey][$m] ?? null;
                                                         if ($pay_info && $pay_info['status'] !== 'unpaid') {
                                                             $receipt_data = $pay_info['donor'];
                                                             $is_verif = ($pay_info['status'] === 'verified');
                                                            
                                                            if ($is_verif) {
                                                                echo '<button type="button" @click.stop="if(confirm(\'Unverify this month?\')){ let fd=new FormData(); fd.append(\'action\',\'verify\'); fd.append(\'donation_id\', '.$receipt_data['id'].'); fd.append(\'month\', \''.$m.'\'); fd.append(\'unverify\', 1); fetch(\'api_verify_receipt.php\',{method:\'POST\',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.dispatchEvent(new CustomEvent(\'refresh-donors\')); else alert(res.message);}); }" class="text-xs bg-red-50 text-red-600 border border-red-200 px-3 py-1.5 rounded-lg font-bold hover:bg-red-100 transition shadow-sm"><i class="fa-solid fa-xmark mr-1"></i> Unverify '.$m.'</button>';
                                                            } else {
                                                                echo '<button type="button" @click.stop="if(confirm(\'Verify this month?\')){ let fd=new FormData(); fd.append(\'action\',\'verify\'); fd.append(\'donation_id\', '.$receipt_data['id'].'); fd.append(\'month\', \''.$m.'\'); fetch(\'api_verify_receipt.php\',{method:\'POST\',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.dispatchEvent(new CustomEvent(\'refresh-donors\')); else alert(res.message);}); }" class="text-xs bg-emerald-50 text-emerald-700 border border-emerald-200 px-3 py-1.5 rounded-lg font-bold hover:bg-emerald-100 transition shadow-sm"><i class="fa-solid fa-check mr-1"></i> Verify '.$m.'</button>';
                                                            }
                                                        }
                                                    }
                                                    if ($donation_months === 'One Time Payment' || $plan === 'One Time Payment' || ($donation_months === '' && $plan === '')) {
                                                        $is_verif = ($donor['is_verified'] ?? 0) == 1;
                                                        if ($is_verif) {
                                                            echo '<button type="button" @click.stop="if(confirm(\'Unverify this amount?\')){ let fd=new FormData(); fd.append(\'action\',\'verify\'); fd.append(\'donation_id\', '.$donor['id'].'); fd.append(\'unverify\', 1); fetch(\'api_verify_receipt.php\',{method:\'POST\',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.dispatchEvent(new CustomEvent(\'refresh-donors\')); else alert(res.message);}); }" class="text-xs bg-red-50 text-red-600 border border-red-200 px-3 py-1.5 rounded-lg font-bold hover:bg-red-100 transition shadow-sm"><i class="fa-solid fa-xmark mr-1"></i> Unverify Payment</button>';
                                                        } else {
                                                            echo '<button type="button" @click.stop="if(confirm(\'Verify this amount?\')){ let fd=new FormData(); fd.append(\'action\',\'verify\'); fd.append(\'donation_id\', '.$donor['id'].'); fetch(\'api_verify_receipt.php\',{method:\'POST\',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.dispatchEvent(new CustomEvent(\'refresh-donors\')); else alert(res.message);}); }" class="text-xs bg-emerald-50 text-emerald-700 border border-emerald-200 px-3 py-1.5 rounded-lg font-bold hover:bg-emerald-100 transition shadow-sm"><i class="fa-solid fa-check mr-1"></i> Verify Payment</button>';
                                                        }
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    </tbody>
                                    <?php endforeach; ?>
<?php
$response_data['html'] = ob_get_clean();
$json = json_encode(array_merge(['success' => true], $response_data), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
if (!$json) {
    // fallback if json_encode fails due to malformed chars
    $json = json_encode(['success' => true, 'payments' => [], 'latestRow' => [], 'html' => '']);
}
if (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');
echo $json;
else:
if (!empty($donors_error)) {
    $json = json_encode(['success' => false, 'message' => $donors_error]);
} else {
    $json = json_encode(['success' => true, 'payments' => [], 'latestRow' => [], 'html' => '']);
}
if (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');
echo $json;
endif;
?>
