<?php
$data = ["name" => "Abu's \"quote\" \\n newline"];
$json = json_encode($data);
$escaped = htmlspecialchars($json, ENT_QUOTES, "UTF-8");
echo "<button @click=\"console.log('" . $escaped . "')\">Test</button>";
?>
