const fs = require('fs');
const files = ['api_load_admin_donors.php', 'api_load_class_donors.php', 'dashboard-admin.php', 'dashboard-class.php'];

for (let file of files) {
    let content = fs.readFileSync(file, 'utf8');
    
    // Fix the syntax error: """" to '""'
    content = content.replace(/\?: \"\"\"\"/g, "?: '\"\"'");
    
    // Add polyfill for JSON_INVALID_UTF8_SUBSTITUTE at the top
    if (content.includes('JSON_INVALID_UTF8_SUBSTITUTE') && !content.includes("define('JSON_INVALID_UTF8_SUBSTITUTE')")) {
        content = content.replace('<?php', "<?php\nif (!defined('JSON_INVALID_UTF8_SUBSTITUTE')) { define('JSON_INVALID_UTF8_SUBSTITUTE', 0); }");
    }
    
    fs.writeFileSync(file, content);
}
console.log('Fixed syntax error');
