const fs = require('fs');
const path = require('path');
function fixDir(dir) {
    fs.readdirSync(dir).forEach(file => {
        let fPath = path.join(dir, file);
        if (fs.statSync(fPath).isDirectory() && !file.includes('.git') && !file.includes('node_modules')) {
            fixDir(fPath);
        } else if (fPath.endsWith('.php') || fPath.endsWith('.js') || fPath.endsWith('.html')) {
            let content = fs.readFileSync(fPath, 'utf8');
            let original = content;
            
            content = content.replace(/\?\<\?php echo number_format/g, '&#8377;<?php echo number_format');
            content = content.replace(/\? \<\?php echo number_format/g, '&#8377; <?php echo number_format');
            content = content.replace(/\?\<\?php echo/g, '&#8377;<?php echo');
            content = content.replace(/\? \<\?php echo/g, '&#8377; <?php echo');
            content = content.replace(/\?\<\span/g, '&#8377;<span');
            content = content.replace(/\?\<span/g, '&#8377;<span');
            content = content.replace(/\? \<span/g, '&#8377; <span');
            content = content.replace(/ \? \</g, ' &#8377; <');
            content = content.replace(/\?\" \./g, '&#8377;\" .');
            content = content.replace(/\?\' \./g, '&#8377;\' .');
            content = content.replace(/collected \? \$/g, 'collected \\u20B9 $');
            content = content.replace(/\(Amount \?\)/g, '(Amount &#8377;)');
            content = content.replace(/Amount \(\?\)/g, 'Amount (&#8377;)');
            content = content.replace(/font-bold\"\>\?/g, 'font-bold\">&#8377;');
            content = content.replace(/Amount:\<\/span\> \?/g, 'Amount:</span> &#8377;');
            content = content.replace(/defaultText: \"\? 1/g, 'defaultText: \"\\u20B9 1');
            content = content.replace(/\? \<\?php/g, '&#8377; <?php');
            content = content.replace(/\?\<\?php/g, '&#8377;<?php');
            
            // For buttons in dashboard-receiver.php like: >&#8377;100</button>
            content = content.replace(/\>\?([0-9]+)\</g, '>&#8377;$1<');
            
            // For "amount &#8377;'.$d['amount']" inside php string (Wait, that was already there. But if it's "amount ?".$d['amount'])
            content = content.replace(/amount \?\'\./g, 'amount &#8377;\'\.');
            content = content.replace(/Amount: \?\" \./g, 'Amount: &#8377;\" \.');
            
            // For JS strings in dashboard-receiver.php: `... collected \u20B9 ${totalCollected}`
            content = content.replace(/collected \? \$\{totalCollected\}/g, 'collected \\u20B9 ${totalCollected}');
            
            // DrawReceiptText
            content = content.replace(/\`\? \$\{data.amount/g, '\`\\u20B9 ${data.amount');

            if (content !== original) {
                fs.writeFileSync(fPath, content, 'utf8');
                console.log('Fixed ' + fPath);
            }
        }
    });
}
fixDir('.');
