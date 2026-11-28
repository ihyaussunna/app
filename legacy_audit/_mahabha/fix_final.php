<?php
$files = ['dashboard-admin.php', 'dashboard-class.php', 'dashboard-receiver.php'];
foreach ($files as $file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        $content = str_replace('â,¹', '₹', $content);
        $content = str_replace('&#8377;', '₹', $content);
        $content = str_replace('&#8377;', '₹', $content);
        $content = str_replace('&#8377;', '₹', $content);
        file_put_contents($file, $content);
        echo "Fixed $file\n";
    }
}
?>

