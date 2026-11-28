const fs = require('fs');
const content = fs.readFileSync('dashboard-class.php', 'utf8');
let idx = 0;
while ((idx = content.indexOf('x-data="{\n                        searchQuery:', idx)) !== -1) {
    let start = idx + 8;
    let end = content.indexOf('">', start);
    let jsonStr = content.substring(start, end);
    try {
        new Function('return ' + jsonStr);
        console.log('Valid');
    } catch(e) {
        console.error('Syntax Error at idx', idx, ':', e.message);
    }
    idx = end;
}
console.log('Done');
