<?php
$files = glob("*.php");
$rupee_symbol_1 = "&#8377;";
$rupee_symbol_2 = "&#8377;";
$rupee_html = "&#8377;";

foreach ($files as $file) {
    if (is_file($file)) {
        $content = file_get_contents($file);
        $new_content = str_replace([$rupee_symbol_1, $rupee_symbol_2, '₹'], $rupee_html, $content);
        if ($content !== $new_content) {
            file_put_contents($file, $new_content);
            echo "Fixed $file\n";
        }
    }
}
?>

