<?php
$files = ['dashboard-admin.php', 'dashboard-class.php', 'dashboard-receiver.php'];

function fix_double_encoded($matches) {
    // Convert the double-encoded UTF-8 back to Latin-1 bytes, which are the original UTF-8 bytes
    return utf8_decode($matches[0]);
}

foreach ($files as $file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        
        // Malayalam bytes in UTF-8 are E0 B4 80 to E0 B5 BF
        // Double encoded, E0 -> C3 A0
        // B4 -> C2 B4
        // B5 -> C2 B5
        // 80-BF -> C2 80 to C2 BF
        // So we match C3 A0 followed by C2 B4 or C2 B5, followed by C2 80-BF
        // But wait! There are other Arabic characters that might be double encoded in the WhatsApp message!
        // The WhatsApp message has: `Ø¬Ø²Ø§ÙƒÙ… Ø§Ù„Ù„Ù‡ Ø®ÙŠØ± Ø§Ù„Ø¬Ø²Ø§Ø¡..`
        // Arabic bytes: D8 A0 to D9 BF
        // Double encoded: D8 -> C3 98
        // A0 -> C2 A0
        // So let's write a regex that matches ANY sequence of characters where each character is a double-encoded byte (i.e. code points 0x80 to 0xFF).
        // Actually, we can match any character from U+0080 to U+00FF.
        // In UTF-8, these are [\x80-\xFF] when interpreted as Latin-1, but since it's double encoded, they are actual UTF-8 characters U+0080 to U+00FF.
        // Wait, the regex `[\x{0080}-\x{00FF}]+` with `/u` modifier matches these.
        
        $fixed_content = preg_replace_callback('/[\x{0080}-\x{00FF}]+/u', function($m) {
            return utf8_decode($m[0]);
        }, $content);
        
        file_put_contents($file . '.fixed', $fixed_content);
        echo "Created $file.fixed\n";
    }
}
?>
