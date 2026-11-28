<?php
$files = ['dashboard-admin.php', 'dashboard-class.php', 'dashboard-receiver.php'];
foreach ($files as $file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        
        // Replace known literal ? that used to be rupee
        $content = str_replace('(?)', '(₹)', $content);
        $content = str_replace('>?100', '>₹100', $content);
        $content = str_replace('>?200', '>₹200', $content);
        $content = str_replace('>?313', '>₹313', $content);
        $content = str_replace('? 0.00', '₹ 0.00', $content);
        
        // Let's also check if the placeholder has `?` and fix it:
        // Actually, in the HTML for the big custom input:
        // class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-indigo/60 text-xl font-extrabold"> ? </div>
        // Let's replace "ext-xl font-extrabold">\n                                                ?\n" with "₹"
        $content = preg_replace('/font-extrabold">\s*\?\s*<\/div>/', 'font-extrabold"> ₹ </div>', $content);
        
        // For admin dashboard, the JS chart values were fixed with `&#8377;` to `₹` earlier.
        
        file_put_contents($file, $content);
        echo "Fixed ? in $file\n";
    }
}
?>
