const fs = require('fs');
const content = fs.readFileSync('api_load_admin_donors.php', 'utf8');
const lines = content.split('\n');

console.log('Line 119:', lines[119].substring(0, 80));
console.log('Line 120:', lines[120].substring(0, 80));
console.log('Line 121:', lines[121].substring(0, 80));
console.log('Line 122:', lines[122].substring(0, 80));
console.log('Line 123:', lines[123].substring(0, 80));
console.log('Line 124:', lines[124].substring(0, 80));

const newBlock = [
    `                                            if (!\$js_dkey_str) \$js_dkey_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)(strtolower(trim(\$donor['donor_name'])) . '_' . preg_replace('/\\\\D+/', '', \$donor['donor_whatsapp'] ?: \$donor['donor_phone']))));`,
    `                                            \$js_dkey = htmlspecialchars(\$js_dkey_str ?: '""', ENT_QUOTES);`,
    `                                        ?>`,
    `                                        <tr class="hover:bg-gray-50 donor-row cursor-pointer border-b border-gray-100" @click="expanded = !expanded"`,
    `                                        x-show="`,
    `                                            <?php echo \$js_blob; ?>.includes(searchQuery.toLowerCase()) &&`,
    `                                            (`,
    `                                                (filterStatus !== 'Pending' &&`,
    `                                                 (filterStatus === 'All' ||`,
    `                                                  (filterStatus === 'Verified' && '<?php echo \$isVer; ?>' === '1') ||`,
    `                                                  (filterStatus === 'Unverified' && '<?php echo \$isVer; ?>' === '0')`,
    `                                                  ) &&`,
    `                                                  (filterMonth === 'All' || <?php echo \$js_dmonth; ?>.includes(filterMonth))`,
    `                                                 )`,
    `                                                 ||`,
    `                                                 (filterStatus === 'Pending' && filterMonth === 'All' && !['Received', 'Handed Over'].includes(<?php echo \$js_status; ?>))`,
    `                                                 ||`,
    `                                                 (filterStatus === 'Pending' && filterMonth !== 'All' &&`,
    `                                                  <?php echo \$rowIndex; ?> === (window.donorLatestRow && window.donorLatestRow[<?php echo \$js_dkey; ?>]) &&`,
    `                                                  <?php echo \$js_mplan; ?> !== '' && !<?php echo \$js_mplan; ?>.includes('One Time') &&`,
    `                                                  !(window.donorPayments && window.donorPayments[<?php echo \$js_dkey; ?>] ? window.donorPayments[<?php echo \$js_dkey; ?>].includes(filterMonth) : false)`,
    `                                                 )`,
    `                                             ) &&`,
    `                                            (filterPlan === 'All' ||`,
    `                                             (filterPlan === '10 Month' && (<?php echo \$js_dmonth; ?>.includes('10 Months') || <?php echo \$js_mplan; ?>.includes('10 Months') || <?php echo \$js_dmonth; ?>.includes('All Months') || <?php echo \$js_mplan; ?>.includes('All Months'))) ||`,
    `                                             (filterPlan === '100' && <?php echo \$js_mplan; ?>.includes('100')) ||`,
    `                                             (filterPlan === '200' && <?php echo \$js_mplan; ?>.includes('200')) ||`,
    `                                             (filterPlan === '500' && <?php echo \$js_mplan; ?>.includes('500')) ||`,
    `                                             (filterPlan === '1000' && <?php echo \$js_mplan; ?>.includes('1000')) ||`,
    `                                             (filterPlan === 'One Time' && (<?php echo \$js_mplan; ?>.includes('One Time') || <?php echo \$js_dmonth; ?>.includes('One Time') || (<?php echo \$js_dmonth; ?> === '' && <?php echo \$js_mplan; ?> === '')))`,
    `                                            )`,
    `                                        ">`
];

// Keep lines 0-118 (first 119), replace lines 119-123 (5 lines), keep 124+
const newLines = [...lines.slice(0, 119), ...newBlock, ...lines.slice(124)];
fs.writeFileSync('api_load_admin_donors.php', newLines.join('\n'));
console.log('Fixed! Total lines:', newLines.length);
