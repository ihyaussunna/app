with open('api_load_admin_donors.php', 'r', encoding='utf-8') as f:
    content = f.read()

lines = content.split('\n')

# Print lines 119-124 for diagnosis
for i in range(118, 126):
    print(f'Line {i+1}: {repr(lines[i][:100])}')

# Lines 119 (0-indexed) ends with js_dkey_str = json_encode(...)
# Lines 120-123 are orphan x-show fragments that need to be replaced
# with proper $js_dkey assignment + complete x-show tr tag

new_block = [
    "                                            if (!$js_dkey_str) $js_dkey_str = json_encode(@iconv(\"UTF-8\", \"UTF-8//IGNORE\", (string)(strtolower(trim($donor['donor_name'])) . '_' . preg_replace('/\\D+/', '', $donor['donor_whatsapp'] ?: $donor['donor_phone']))));",
    "                                            $js_dkey = htmlspecialchars($js_dkey_str ?: '\"\"', ENT_QUOTES);",
    "                                        ?>",
    "                                        <tr class=\"hover:bg-gray-50 donor-row cursor-pointer border-b border-gray-100\" @click=\"expanded = !expanded\"",
    "                                        x-show=\"",
    "                                            <?php echo $js_blob; ?>.includes(searchQuery.toLowerCase()) &&",
    "                                            (",
    "                                                (filterStatus !== 'Pending' &&",
    "                                                 (filterStatus === 'All' ||",
    "                                                  (filterStatus === 'Verified' && '<?php echo $isVer; ?>' === '1') ||",
    "                                                  (filterStatus === 'Unverified' && '<?php echo $isVer; ?>' === '0')",
    "                                                  ) &&",
    "                                                  (filterMonth === 'All' || <?php echo $js_dmonth; ?>.includes(filterMonth))",
    "                                                 )",
    "                                                 ||",
    "                                                 (filterStatus === 'Pending' && filterMonth === 'All' && !['Received', 'Handed Over'].includes(<?php echo $js_status; ?>))",
    "                                                 ||",
    "                                                 (filterStatus === 'Pending' && filterMonth !== 'All' &&",
    "                                                  <?php echo $rowIndex; ?> === (window.donorLatestRow && window.donorLatestRow[<?php echo $js_dkey; ?>]) &&",
    "                                                  <?php echo $js_mplan; ?> !== '' && !<?php echo $js_mplan; ?>.includes('One Time') &&",
    "                                                  !(window.donorPayments && window.donorPayments[<?php echo $js_dkey; ?>] ? window.donorPayments[<?php echo $js_dkey; ?>].includes(filterMonth) : false)",
    "                                                 )",
    "                                             ) &&",
    "                                            (filterPlan === 'All' ||",
    "                                             (filterPlan === '10 Month' && (<?php echo $js_dmonth; ?>.includes('10 Months') || <?php echo $js_mplan; ?>.includes('10 Months') || <?php echo $js_dmonth; ?>.includes('All Months') || <?php echo $js_mplan; ?>.includes('All Months'))) ||",
    "                                             (filterPlan === '100' && <?php echo $js_mplan; ?>.includes('100')) ||",
    "                                             (filterPlan === '200' && <?php echo $js_mplan; ?>.includes('200')) ||",
    "                                             (filterPlan === '500' && <?php echo $js_mplan; ?>.includes('500')) ||",
    "                                             (filterPlan === '1000' && <?php echo $js_mplan; ?>.includes('1000')) ||",
    "                                             (filterPlan === 'One Time' && (<?php echo $js_mplan; ?>.includes('One Time') || <?php echo $js_dmonth; ?>.includes('One Time') || (<?php echo $js_dmonth; ?> === '' && <?php echo $js_mplan; ?> === '')))",
    "                                            )",
    "                                        \">"
]

# Keep lines 0-119 (first 120 lines), replace lines 120-123 with new_block, keep lines 124+
new_lines = lines[:119] + new_block + lines[124:]

with open('api_load_admin_donors.php', 'w', encoding='utf-8') as f:
    f.write('\n'.join(new_lines))

print(f'Fixed! Total lines: {len(new_lines)}')
