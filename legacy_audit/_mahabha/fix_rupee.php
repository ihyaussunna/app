<?php
function fixRupee($file) {
    $content = file_get_contents($file);
    $content = str_replace(urldecode('%EF%BF%BD%2C1'), '₹', $content); // Unicode replacement char + ',1'
    $content = str_replace(urldecode('%C3%A2%E2%80%9A%C2%B9'), '₹', $content); // â‚¹
    file_put_contents($file, $content);
}
fixRupee('dashboard-admin.php');
fixRupee('dashboard-class.php');
