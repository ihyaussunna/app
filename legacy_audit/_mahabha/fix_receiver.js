const fs = require('fs');

let code = fs.readFileSync('dashboard-class.php', 'utf8');

// 1. Add receiver_id to FormData
code = code.replace(
    /fd\.append\('donation_month', this\.formData\.month\);/g,
    "fd.append('donation_month', this.formData.month);\n                            fd.append('receiver_id', this.formData.receiver_id);"
);

// 2. Add receiver_id assignment in open-renew-modal listener
code = code.replace(
    /this\.formData\.paidMonths = \(e\.detail\.paidMonths \|\| ''\)\.split\(\/,\/\)\.map\(m => m\.trim\(\)\);/g,
    "this.formData.paidMonths = (e.detail.paidMonths || '').split(',').map(m => m.trim());\n                                this.formData.receiver_id = e.detail.receiver_id;"
);

// 3. Add receiver_id to formData initial state
code = code.replace(
    /formData: \{ name: '', phone: '', whatsapp: '', address: '', plan: '', amount: '', month: '', paidMonths: \[\] \}/g,
    "formData: { name: '', phone: '', whatsapp: '', address: '', plan: '', amount: '', month: '', paidMonths: [], receiver_id: '' }"
);

// 4. Update the $dispatch payload
code = code.replace(
    /paidMonths: '<\?php echo htmlspecialchars\(addslashes\(isset\(\$donor_payments\[\$current_dkey\]\) \? implode\(',', array_keys\(\$donor_payments\[\$current_dkey\]\)\) : ''\)\); \?>'}\)"/g,
    "paidMonths: '<?php echo htmlspecialchars(addslashes(isset($donor_payments[$current_dkey]) ? implode(',', array_keys($donor_payments[$current_dkey])) : '')); ?>', receiver_id: '<?php echo htmlspecialchars(addslashes($donor['receiver_id'] ?? '')); ?>'})\""
);

fs.writeFileSync('dashboard-class.php', code);

// 5. Update api_load_class_donors.php
let code2 = fs.readFileSync('api_load_class_donors.php', 'utf8');
code2 = code2.replace(
    /paidMonths: '<\?php echo htmlspecialchars\(addslashes\(isset\(\$donor_payments\[\$current_dkey\]\) \? implode\(',', array_keys\(\$donor_payments\[\$current_dkey\]\)\) : ''\)\); \?>'}\)"/g,
    "paidMonths: '<?php echo htmlspecialchars(addslashes(isset($donor_payments[$current_dkey]) ? implode(',', array_keys($donor_payments[$current_dkey])) : '')); ?>', receiver_id: '<?php echo htmlspecialchars(addslashes($donor['receiver_id'] ?? '')); ?>'})\""
);
fs.writeFileSync('api_load_class_donors.php', code2);
