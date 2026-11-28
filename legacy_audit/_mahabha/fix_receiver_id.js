const fs = require('fs');
let content = fs.readFileSync('dashboard-class.php', 'utf8');
content = content.replace(
    /this\.formData\.paidMonths = \(e\.detail\.paidMonths \|\| ''\)\.split\(\/,\/\)\.map\(m => m\.trim\(\)\);/,
    "this.formData.paidMonths = (e.detail.paidMonths || '').split(',').map(m => m.trim());\n                                  this.formData.receiver_id = e.detail.receiver_id;"
);
fs.writeFileSync('dashboard-class.php', content);
console.log('Fixed receiver_id mapping');
