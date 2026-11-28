<?php
require_once 'config.php';
$conn->query("INSERT INTO uploaded_fonts (font_family, font_weight, file_path) VALUES ('FN-Mahitha-Light', '400', 'uploads/FN-Mahitha-Light.otf')");
$conn->query("INSERT INTO uploaded_fonts (font_family, font_weight, file_path) VALUES ('FN-Mahitha-Regular', '600', 'uploads/FN-Mahitha-Regular.otf')");
echo "Inserted";
?>
