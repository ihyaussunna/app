<?php
$file = 'dashboard-admin.php';
$content = file_get_contents($file);

$table_start = '<table class="w-full text-left border-collapse whitespace-nowrap min-w-[500px] text-sm">';
$table_end = '</table>';

$table_pos_start = strpos($content, $table_start);
if ($table_pos_start === false) {
    die("Table start not found");
}

$table_pos_end = strpos($content, $table_end, $table_pos_start) + strlen($table_end);

$old_table = substr($content, $table_pos_start, $table_pos_end - $table_pos_start);

$new_table = '<table class="w-full text-left border-collapse text-sm min-w-full">
                                <thead class="hidden sm:table-header-group">
                                    <tr class="bg-indigo-50/50 text-xs uppercase tracking-wider text-indigo-800 border-y border-indigo-100 shadow-sm">
                                        <th class="py-3 px-4 font-extrabold rounded-tl-lg">Donor Info</th>
                                        <th class="py-3 px-4 font-extrabold hidden sm:table-cell">Location & Campaigner</th>
                                        <th class="py-3 px-4 font-extrabold min-w-[240px]">Contributions</th>
                                        <th class="py-3 px-4 font-extrabold text-right">Total</th>
                                        <th class="py-3 px-4 font-extrabold text-center rounded-tr-lg">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 block sm:table-row-group">
                                    <?php
                                    $donors_result = $conn->query("
                                        SELECT d.donor_name, d.donor_phone, d.donor_whatsapp, d.donor_address, r.name as receiver_name, r.class_name, r.phone as receiver_phone,
                                               COUNT(d.id) as donations_count, 
                                               SUM(CASE WHEN d.status = \'Received\' THEN d.amount ELSE 0 END) as total_amount,
                                               SUM(CASE WHEN d.status = \'Pending\' THEN d.amount ELSE 0 END) as pending_amount,
                                               SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) as verified_count,
                                               MAX(d.created_at) as last_date,
                                               MAX(d.month_plan) as month_plan,
                                               GROUP_CONCAT(d.donation_month SEPARATOR \', \') as all_months,
                                               GROUP_CONCAT(CONCAT(d.donation_month, \'|\', d.status, \'|\', d.is_verified) SEPARATOR \'||\') as month_details
                                        FROM donations d
                                        JOIN receivers r ON d.receiver_id = r.id
                                        GROUP BY d.donor_name, d.donor_whatsapp, d.donor_phone, d.donor_address, r.name, r.class_name, r.phone
                                        ORDER BY total_amount DESC, pending_amount DESC, last_date DESC
                                    ");
                                    if($donors_result && $donors_result->num_rows > 0):
                                        while($donor = $donors_result->fetch_assoc()):
                                            $donor_blob = strtolower($donor[\'donor_name\'].\' \'.$donor[\'donor_phone\'].\' \'.$donor[\'donor_whatsapp\'].\' \'.$donor[\'donor_address\'].\' \'.$donor[\'receiver_name\'].\' \'.$donor[\'class_name\'].\' \'.($donor[\'month_plan\'] ?? \'\'));
                                            $donor_digits = preg_replace(\'/\D+/\', \'\', $donor[\'donor_whatsapp\'] ?: $donor[\'donor_phone\']);
                                            if (strlen($donor_digits) === 10) { $donor_digits = \'91\'.$donor_digits; }
                                      ?>
                                      <tr class="block sm:table-row hover:bg-indigo-50/30 transition-colors group mb-4 sm:mb-0 bg-white sm:bg-transparent rounded-2xl sm:rounded-none shadow-sm sm:shadow-none border border-gray-100 sm:border-0"
                                          x-show="(selectedClass === \'All Classes\' || selectedClass === \'<?php echo addslashes($donor[\'class_name\']); ?>\') && \'<?php echo addslashes($donor_blob); ?>\'.includes(searchQuery.toLowerCase())">
                                          
                                          <!-- Donor Info -->
                                          <td class="py-3 px-4 sm:align-top block sm:table-cell border-b sm:border-0 border-gray-100">
                                              <div class="font-bold text-gray-900 text-base flex flex-wrap items-center gap-1.5 mb-1.5 leading-tight">
                                                  <?php echo htmlspecialchars($donor[\'donor_name\']); ?>
                                                  <?php 
                                                      $is_10_months = false;
                                                      $plan_str = $donor[\'month_plan\'] ?? \'\';
                                                      $plan_val = (float) str_replace(\'/month\', \'\', $plan_str);
                                                      
                                                      if ($plan_val > 0) {
                                                          if ($donor[\'total_amount\'] >= ($plan_val * 10)) {
                                                              $is_10_months = true;
                                                          }
                                                      } else {
                                                          $all_m_str = $donor[\'all_months\'] ?? \'\';
                                                          if (strpos($all_m_str, \'10 Months\') !== false) {
                                                              $is_10_months = true;
                                                          } else {
                                                              $m_arr = array_filter(array_map(\'trim\', explode(\',\', $all_m_str)), function($m) {
                                                                  return !in_array($m, [\'\', \'Custom Selection\', \'One Time Payment\', \'10 Months\']);
                                                              });
                                                              if (count(array_unique($m_arr)) >= 10) {
                                                                  $is_10_months = true;
                                                              }
                                                          }
                                                      }
                                                      if ($is_10_months): 
                                                  ?>
                                                  <span class="inline-flex items-center gap-1 bg-yellow-100 text-yellow-800 text-[10px] px-1.5 py-0.5 rounded font-black border border-yellow-200 uppercase" title="10 Months Fully Paid">
                                                      <i class="fa-solid fa-star text-yellow-600 text-[9px]"></i> 10M
                                                  </span>
                                                  <?php endif; ?>
                                                  <?php if($donor[\'verified_count\'] > 0): ?>
                                                  <span class="inline-flex items-center gap-1 bg-emerald-100 text-emerald-800 text-[10px] px-1.5 py-0.5 rounded font-black border border-emerald-200 uppercase" title="Verified Donation">
                                                      <i class="fa-solid fa-shield-check text-emerald-600 text-[9px]"></i> Verf
                                                  </span>
                                                  <?php endif; ?>
                                              </div>
                                              
                                              <div class="flex flex-col gap-1 text-[12px] text-gray-500 font-medium">
                                                  <?php if($donor[\'donor_phone\']): ?>
                                                  <span class="flex items-center gap-1.5 hover:text-indigo transition-colors"><i class="fa-solid fa-phone text-indigo-300 w-3 text-center"></i> <?php echo htmlspecialchars($donor[\'donor_phone\']); ?></span>
                                                  <?php endif; ?>
                                                  <?php if($donor[\'donor_whatsapp\']): ?>
                                                  <span class="flex items-center gap-1.5 text-emerald-600 hover:text-emerald-700 transition-colors"><i class="fa-brands fa-whatsapp w-3 text-center text-[14px]"></i> <?php echo htmlspecialchars($donor[\'donor_whatsapp\']); ?></span>
                                                  <?php endif; ?>
                                                  <?php if(!$donor[\'donor_phone\'] && !$donor[\'donor_whatsapp\']): ?>
                                                  <span class="italic text-gray-400">No contact info</span>
                                                  <?php endif; ?>
                                              </div>
                                              
                                              <!-- Mobile View Place & Campaigner fallback -->
                                              <div class="sm:hidden mt-4 text-xs bg-gray-50 p-3 rounded-xl border border-gray-100/80">
                                                  <div class="flex items-start gap-2 mb-2">
                                                      <i class="fa-solid fa-location-dot text-indigo-400 mt-0.5 w-3 text-center"></i>
                                                      <span class="text-gray-700 font-semibold"><?php echo htmlspecialchars($donor[\'donor_address\'] ?: \'N/A\'); ?></span>
                                                  </div>
                                                  <div class="flex items-start gap-2 pt-2 border-t border-gray-200/60">
                                                      <i class="fa-solid fa-user-graduate text-gray-400 mt-0.5 w-3 text-center"></i>
                                                      <div>
                                                          <span class="font-extrabold text-indigo leading-none"><?php echo htmlspecialchars($donor[\'receiver_name\']); ?></span>
                                                          <span class="text-[10px] text-gray-500 block font-bold uppercase mt-0.5"><?php echo htmlspecialchars($donor[\'class_name\']); ?></span>
                                                      </div>
                                                  </div>
                                              </div>
                                          </td>

                                          <!-- Place & Campaigner (Desktop) -->
                                          <td class="py-3 px-4 hidden sm:table-cell align-top">
                                              <div class="text-sm font-semibold text-gray-700 mb-2 whitespace-normal line-clamp-2 max-w-[200px]">
                                                  <i class="fa-solid fa-location-dot text-indigo-400 mr-1 text-xs"></i> <?php echo htmlspecialchars($donor[\'donor_address\'] ?: \'N/A\'); ?>
                                              </div>
                                              <div class="text-xs text-gray-600 bg-gray-50 inline-block px-2.5 py-1.5 rounded-lg border border-gray-200/80 shadow-sm max-w-[200px] whitespace-normal">
                                                  <span class="font-bold text-indigo block truncate"><?php echo htmlspecialchars($donor[\'receiver_name\']); ?></span>
                                                  <span class="text-[10px] text-gray-500 block uppercase tracking-wider font-bold mt-0.5"><?php echo htmlspecialchars($donor[\'class_name\']); ?></span>
                                              </div>
                                          </td>

                                          <!-- Contributions -->
                                          <td class="py-3 px-4 sm:align-top block sm:table-cell border-b sm:border-0 border-gray-100 overflow-x-auto">
                                              <div class="flex flex-wrap items-center gap-2 mb-2">
                                                  <span class="bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300 px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase border border-purple-200 shadow-sm">Plan: <?php echo !empty($donor[\'month_plan\']) ? htmlspecialchars($donor[\'month_plan\']) : \'N/A\'; ?></span>
                                                  <span class="text-[10px] text-gray-500 font-bold bg-gray-100 px-2 py-0.5 rounded-full"><i class="fa-solid fa-receipt mr-1"></i><?php echo (int)$donor[\'donations_count\']; ?> times</span>
                                              </div>
                                              <?php
                                              $academic_months = [\'June\', \'July\', \'August\', \'September\', \'October\', \'November\', \'December\', \'January\', \'February\', \'March\'];
                                              $month_status = [];
                                              
                                              if(!empty($donor[\'month_details\'])) {
                                                  $m_list = explode(\'||\', $donor[\'month_details\']);
                                                  foreach($m_list as $m_item) {
                                                      $parts = explode(\'|\', $m_item);
                                                      if(count($parts) >= 3) {
                                                          $m_name = trim($parts[0]);
                                                          $status = trim($parts[1]);
                                                          $verified = (int)$parts[2];
                                                          
                                                          $indiv_months = array_map(\'trim\', explode(\',\', $m_name));
                                                          foreach($indiv_months as $ind_m) {
                                                              if(empty($ind_m) || $ind_m === \'Custom Selection\') continue;
                                                              
                                                              if(isset($month_status[$ind_m])) {
                                                                  $existing = $month_status[$ind_m];
                                                                  if($status === \'Received\' && $existing[\'status\'] === \'Pending\') {
                                                                      $month_status[$ind_m] = [\'status\' => $status, \'verified\' => $verified];
                                                                  } elseif($status === \'Received\' && $existing[\'status\'] === \'Received\' && $verified == 1) {
                                                                      $month_status[$ind_m][\'verified\'] = 1;
                                                                  }
                                                              } else {
                                                                  $month_status[$ind_m] = [\'status\' => $status, \'verified\' => $verified];
                                                              }
                                                          }
                                                      }
                                                  }
                                              }

                                              if (isset($month_status[\'10 Months\'])) {
                                                  $tm = $month_status[\'10 Months\'];
                                                  foreach($academic_months as $am) {
                                                      if (!isset($month_status[$am]) || $month_status[$am][\'status\'] !== \'Received\' || ($tm[\'status\'] === \'Received\' && $tm[\'verified\'] == 1)) {
                                                          $month_status[$am] = $tm;
                                                      }
                                                  }
                                                  unset($month_status[\'10 Months\']);
                                              }
                                              ?>
                                              <div class="flex flex-col gap-1.5 w-full">
                                                  <div class="grid grid-cols-5 gap-1.5 w-max max-w-full">
                                                      <?php
                                                      foreach($academic_months as $m) {
                                                          $short_m = substr($m, 0, 3);
                                                          $st = isset($month_status[$m]) ? $month_status[$m] : null;
                                                          
                                                          if ($st && $st[\'status\'] === \'Received\') {
                                                              if ($st[\'verified\'] == 1) {
                                                                  echo \'<div class="flex items-center justify-center gap-0.5 w-[38px] h-[22px] rounded text-[9px] font-bold bg-emerald-500 text-white shadow-sm border border-emerald-600" title="\'.$m.\' (Verified)"><i class="fa-solid fa-check text-[7px]"></i> \'.$short_m.\'</div>\';
                                                              } else {
                                                                  echo \'<div class="flex items-center justify-center w-[38px] h-[22px] rounded text-[9px] font-bold bg-blue-500 text-white shadow-sm border border-blue-600" title="\'.$m.\' (Received)">\'.$short_m.\'</div>\';
                                                              }
                                                          } elseif ($st && $st[\'status\'] === \'Pending\') {
                                                              echo \'<div class="flex items-center justify-center w-[38px] h-[22px] rounded text-[9px] font-bold bg-amber-100 text-amber-700 border border-amber-200" title="\'.$m.\' (Pending)">\'.$short_m.\'</div>\';
                                                          } else {
                                                              echo \'<div class="flex items-center justify-center w-[38px] h-[22px] rounded text-[9px] font-bold bg-gray-100 text-gray-400 border border-gray-200" title="\'.$m.\' (Unpaid)">\'.$short_m.\'</div>\';
                                                          }
                                                      }
                                                      ?>
                                                  </div>
                                                  
                                                  <?php if(isset($month_status[\'One Time Payment\'])): 
                                                      $otp = $month_status[\'One Time Payment\'];
                                                      $otp_class = ($otp[\'status\'] === \'Received\') ? ($otp[\'verified\'] == 1 ? \'bg-emerald-500 text-white border-emerald-600\' : \'bg-blue-500 text-white border-blue-600\') : \'bg-amber-100 text-amber-700 border-amber-200\';
                                                  ?>
                                                      <div class="inline-flex items-center justify-center px-2 py-0.5 rounded text-[10px] font-bold <?php echo $otp_class; ?> border shadow-sm w-max mt-0.5">
                                                          <?php if($otp[\'verified\'] == 1) echo \'<i class="fa-solid fa-check mr-1 text-[8px]"></i>\'; ?>
                                                          One Time Payment
                                                      </div>
                                                  <?php endif; ?>
                                              </div>
                                          </td>

                                          <!-- Total & Action (Mobile Grouped) -->
                                          <td class="py-3 px-4 sm:align-top block sm:table-cell w-full bg-gray-50/50 sm:bg-transparent rounded-b-2xl sm:rounded-none">
                                              <div class="flex items-center justify-between sm:flex-col sm:items-end w-full">
                                                  <!-- Total -->
                                                  <div class="flex flex-col items-start sm:items-end">
                                                      <span class="sm:hidden font-bold text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">Total Contributions</span>
                                                      <div class="font-black text-emerald-600 text-xl sm:text-lg leading-none">₹<?php echo number_format($donor[\'total_amount\'], 0); ?></div>
                                                      <?php if($donor[\'pending_amount\'] > 0): ?>
                                                      <div class="text-[9px] text-orange-600 mt-1 font-bold bg-orange-50 inline-block px-1.5 py-0.5 rounded border border-orange-200 shadow-sm uppercase tracking-wider">Pending: ₹<?php echo number_format($donor[\'pending_amount\'], 0); ?></div>
                                                      <?php endif; ?>
                                                  </div>

                                                  <!-- Action (WhatsApp) -->
                                                  <div class="mt-0 sm:hidden">
                                                      <a href="https://wa.me/<?php echo htmlspecialchars($donor_digits); ?>?text=<?php echo urlencode(\'Thank you for supporting AL MAHABAH.\'); ?>" target="_blank" class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-green-500 text-white hover:bg-green-600 transition-all shadow-md font-bold gap-2">
                                                          <i class="fa-brands fa-whatsapp text-lg"></i> <span>Message</span>
                                                      </a>
                                                  </div>
                                              </div>
                                          </td>
                                          
                                          <!-- Desktop Action -->
                                          <td class="py-3 px-4 align-top text-center hidden sm:table-cell">
                                              <a href="https://wa.me/<?php echo htmlspecialchars($donor_digits); ?>?text=<?php echo urlencode(\'Thank you for supporting AL MAHABAH.\'); ?>" target="_blank" class="inline-flex items-center justify-center w-9 h-9 rounded-full bg-green-50 text-green-600 hover:bg-green-500 hover:text-white transition-all shadow-sm border border-green-100 group-hover:shadow-md">
                                                  <i class="fa-brands fa-whatsapp text-lg"></i>
                                              </a>
                                          </td>
                                      </tr>
                                      <?php endwhile; else: ?>
                                      <tr><td colspan="5" class="py-16 text-center text-gray-400 font-medium bg-gray-50/50 block sm:table-cell"><i class="fa-solid fa-folder-open text-3xl block mb-3 text-gray-300"></i> No donors found matching your criteria.</td></tr>
                                      <?php endif; ?>
                                  </tbody>
                              </table>';

$content = str_replace($old_table, $new_table, $content);
file_put_contents($file, $content);
echo "Replaced donor table successfully!";
?>
