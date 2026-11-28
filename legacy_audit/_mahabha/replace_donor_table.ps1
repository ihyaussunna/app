$content = Get-Content -Raw -Path "dashboard-admin.php"

$table_start = '<div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">'
$table_end = '</table>
                        </div>'

$table_pos_start = $content.IndexOf($table_start)
$table_pos_end = $content.IndexOf($table_end, $table_pos_start) + $table_end.Length

if ($table_pos_start -eq -1 -or $table_pos_end -lt $table_pos_start) {
    Write-Host "Table not found."
    exit 1
}

$new_table = @'
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                <?php
                                $donors_result = $conn->query("
                                    SELECT d.donor_name, d.donor_phone, d.donor_whatsapp, d.donor_address, r.name as receiver_name, r.class_name, r.phone as receiver_phone,
                                           COUNT(d.id) as donations_count, 
                                           SUM(CASE WHEN d.status = 'Received' THEN d.amount ELSE 0 END) as total_amount,
                                           SUM(CASE WHEN d.status = 'Pending' THEN d.amount ELSE 0 END) as pending_amount,
                                           SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) as verified_count,
                                           MAX(d.created_at) as last_date,
                                           MAX(d.month_plan) as month_plan,
                                           GROUP_CONCAT(d.donation_month SEPARATOR ', ') as all_months,
                                           GROUP_CONCAT(CONCAT(d.donation_month, '|', d.status, '|', d.is_verified) SEPARATOR '||') as month_details
                                    FROM donations d
                                    JOIN receivers r ON d.receiver_id = r.id
                                    GROUP BY d.donor_name, d.donor_whatsapp, d.donor_phone, d.donor_address, r.name, r.class_name, r.phone
                                    ORDER BY total_amount DESC, pending_amount DESC, last_date DESC
                                ");
                                if($donors_result && $donors_result->num_rows > 0):
                                    while($donor = $donors_result->fetch_assoc()):
                                        $donor_blob = strtolower($donor['donor_name'].' '.$donor['donor_phone'].' '.$donor['donor_whatsapp'].' '.$donor['donor_address'].' '.$donor['receiver_name'].' '.$donor['class_name'].' '.($donor['month_plan'] ?? ''));
                                        $donor_digits = preg_replace('/\D+/', '', $donor['donor_whatsapp'] ?: $donor['donor_phone']);
                                        if (strlen($donor_digits) === 10) { $donor_digits = '91'.$donor_digits; }
                                        
                                        $month_details_raw = explode('||', $donor['month_details'] ?? '');
                                        $months_data = [];
                                        foreach ($month_details_raw as $md) {
                                            if (empty($md)) continue;
                                            $parts = explode('|', $md);
                                            if (count($parts) >= 3) {
                                                $m_name = trim($parts[0]);
                                                if (in_array($m_name, ['', 'Custom Selection', 'One Time Payment'])) continue;
                                                $months_data[$m_name] = [
                                                    'status' => $parts[1],
                                                    'verified' => (int)$parts[2]
                                                ];
                                            }
                                        }
                                        
                                        $is_10_months = false;
                                        $plan_str = $donor['month_plan'] ?? '';
                                        $plan_val = (float) str_replace('/month', '', $plan_str);
                                        if ($plan_val > 0 && $donor['total_amount'] >= ($plan_val * 10)) {
                                            $is_10_months = true;
                                        } elseif (count($months_data) >= 10) {
                                            $received_count = 0;
                                            foreach($months_data as $md) { if ($md['status'] === 'Received') $received_count++; }
                                            if ($received_count >= 10) $is_10_months = true;
                                        }
                                ?>
                                <div class="bg-white border border-gray-100 rounded-xl p-3 shadow-sm hover:shadow-md transition-shadow relative overflow-hidden group"
                                     x-show="(selectedClass === 'All Classes' || selectedClass === '<?php echo addslashes($donor['class_name']); ?>') && '<?php echo addslashes($donor_blob); ?>'.includes(searchQuery.toLowerCase())">
                                    
                                    <div class="flex justify-between items-start mb-2 border-b border-gray-100 pb-2">
                                        <div>
                                            <h3 class="font-bold text-gray-900 text-base leading-tight flex flex-wrap gap-1.5 items-center">
                                                <?php echo htmlspecialchars($donor['donor_name']); ?>
                                                <?php if ($is_10_months): ?>
                                                <span class="inline-flex items-center gap-1 bg-yellow-100 text-yellow-800 text-[9px] px-1 py-0.5 rounded font-black border border-yellow-200 uppercase" title="10 Months Fully Paid">
                                                    <i class="fa-solid fa-star text-yellow-600 text-[8px]"></i> 10M
                                                </span>
                                                <?php endif; ?>
                                                <?php if($donor['verified_count'] > 0): ?>
                                                <span class="inline-flex items-center gap-1 bg-emerald-100 text-emerald-800 text-[9px] px-1 py-0.5 rounded font-black border border-emerald-200 uppercase" title="Verified Donation">
                                                    <i class="fa-solid fa-shield-check text-emerald-600 text-[8px]"></i> Verf
                                                </span>
                                                <?php endif; ?>
                                            </h3>
                                            <div class="text-[11px] text-gray-500 mt-1 flex items-center gap-1 font-medium">
                                                <i class="fa-solid fa-location-dot text-gray-400"></i> <?php echo htmlspecialchars($donor['donor_address'] ?: 'N/A'); ?>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <div class="font-black text-emerald-600 text-[15px] leading-tight">₹<?php echo number_format($donor['total_amount'], 2); ?></div>
                                            <div class="text-[9px] text-gray-400 font-bold uppercase tracking-wider mt-0.5">Total Paid</div>
                                        </div>
                                    </div>
                                    
                                    <div class="flex justify-between items-end mb-2.5">
                                        <!-- Contact block (Stacked) -->
                                        <div class="flex flex-col gap-1.5">
                                            <div class="flex items-center gap-1.5 text-xs font-bold text-gray-700">
                                                <i class="fa-solid fa-phone text-blue-500 w-3"></i> <?php echo htmlspecialchars($donor['donor_phone'] ?: 'N/A'); ?>
                                            </div>
                                            <div class="flex items-center gap-1.5 text-xs font-bold text-gray-700">
                                                <i class="fa-brands fa-whatsapp text-green-500 w-3 text-sm"></i> 
                                                <?php echo htmlspecialchars($donor['donor_whatsapp'] ?: 'N/A'); ?>
                                                <?php if(!empty($donor_digits)): ?>
                                                <a href="https://wa.me/<?php echo htmlspecialchars($donor_digits); ?>?text=<?php echo urlencode('Thank you for supporting AL MAHABAH.'); ?>" target="_blank" class="text-green-500 hover:text-green-600 bg-green-50 w-5 h-5 rounded-full flex items-center justify-center transition-colors ml-1"><i class="fa-brands fa-whatsapp"></i></a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <!-- Campaigner -->
                                        <div class="text-right text-xs">
                                            <div class="text-gray-400 text-[9px] uppercase font-bold tracking-wider mb-0.5">Campaigner</div>
                                            <div class="font-bold text-indigo-900/90 leading-tight">
                                                <?php echo htmlspecialchars($donor['receiver_name']); ?>
                                            </div>
                                            <div class="text-[10px] text-indigo-400/90 font-semibold">
                                                <?php echo htmlspecialchars($donor['class_name']); ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($months_data)): ?>
                                    <div class="mt-1 pt-2 border-t border-gray-100 border-dashed">
                                        <div class="text-[9px] uppercase font-bold tracking-wider text-gray-400 mb-1.5 px-0.5">Months Overview</div>
                                        <div class="flex flex-wrap gap-1">
                                            <?php foreach ($months_data as $m_name => $m_info): ?>
                                                <div class="px-1.5 py-0.5 rounded text-[10px] font-bold flex items-center gap-1 
                                                    <?php echo $m_info['status'] === 'Received' ? 'bg-indigo-50 text-indigo-700 border border-indigo-100/50 shadow-sm' : 'bg-orange-50 text-orange-700 border border-orange-100/50'; ?>"
                                                    title="<?php echo $m_info['status'] === 'Received' ? 'Paid' : 'Pending'; ?>">
                                                    <?php echo substr($m_name, 0, 3); ?>
                                                    <?php if ($m_info['verified']): ?>
                                                        <i class="fa-solid fa-circle-check text-emerald-500 text-[9px]" title="Verified"></i>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                </div>
                                <?php endwhile; else: ?>
                                <div class="col-span-full py-12 text-center bg-white rounded-xl border border-gray-100 shadow-sm">
                                    <i class="fa-solid fa-users-slash text-4xl mb-3 text-gray-300"></i>
                                    <p class="text-gray-500 font-medium">No donors found.</p>
                                </div>
                                <?php endif; ?>
                            </div>
'@

$content = $content.Substring(0, $table_pos_start) + $new_table + $content.Substring($table_pos_end)
Set-Content -Path "dashboard-admin.php" -Value $content -Encoding UTF8
Write-Host "Success"
