const fs = require('fs');
const path = require('path');

const dir = '.';

function walkDir(currentPath) {
    const files = fs.readdirSync(currentPath);
    for (const file of files) {
        const fullPath = path.join(currentPath, file);
        if (fs.statSync(fullPath).isDirectory()) {
            if (file !== 'node_modules' && file !== '.git') {
                walkDir(fullPath);
            }
        } else if (['.php', '.js', '.html'].includes(path.extname(fullPath))) {
            fixFile(fullPath);
        }
    }
}

function fixFile(filePath) {
    let content = '';
    try {
        content = fs.readFileSync(filePath, 'utf8');
    } catch (e) {
        content = fs.readFileSync(filePath, 'latin1');
    }
    
    const original = content;

    // Remove the bad fix_rupee.php
    if (filePath.includes('fix_rupee.php')) return;
    if (filePath.includes('fix.js')) return;

    // Known corrupted encodings of the Rupee symbol
    const patterns = [
        'Ã¢â€šÂ¹',
        'â‚¹',
        '₹',
        'A?sA1',
        'ï¿½Å¸â€”â€œï¸',  // Not Rupee but corrupted emojis
        'â ±ï¸'
    ];

    patterns.forEach(p => {
        content = content.split(p).join('&#8377;');
    });

    // Fix the literal '?' used as Rupee symbol
    content = content.replace(/Amount \(\?\)/g, 'Amount (&#8377;)');
    content = content.replace(/\>\?\</g, '>?<');
    content = content.replace(/\>\? /g, '>? ');
    content = content.replace(/ \? /g, ' ? ');
    content = content.replace(/\'\?\'/g, "'\\u20B9'"); // For JS
    content = content.replace(/\"\?\"/g, '"\\u20B9"'); // For JS
    content = content.replace(/\?\<\?php/g, '&#8377;<?php');
    content = content.replace(/\? \<\?php/g, '&#8377; <?php');
    content = content.replace(/\?\<\?\=/g, '?<?=');
    
    // Specifically for dashboard-admin.php JS formatting line 1781:
    // return '?' + (value >= 1000 ? (value/1000) + 'k' : value);
    content = content.replace(/return \'\?\' \+ \(value/g, "return '\\u20B9' + (value");
    content = content.replace(/return \'\?\' \+ value;/g, "return '\\u20B9' + value;");

    // Fix animation: false, in dashboard-admin.php
    if (filePath.includes('dashboard-admin.php')) {
        content = content.replace(/animation: false,\r?\n\s*/g, '');
    }

    if (content !== original) {
        fs.writeFileSync(filePath, content, 'utf8');
        console.log('Fixed ' + filePath);
    }
}

walkDir(dir);
