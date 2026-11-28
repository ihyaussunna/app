const fs = require("fs");
const files = ["api_load_admin_donors.php", "api_load_class_donors.php", "dashboard-admin.php", "dashboard-class.php"];

for (let file of files) {
    let content = fs.readFileSync(file, "utf8");
    
    // Replace json_data generation
    content = content.replace(
        /\$json_data = htmlspecialchars\(json_encode\(\[([\s\S]*?)\]\), ENT_QUOTES, .UTF-8.\);/g,
        `$json_data_arr = [$1];
                                                          $json_str = json_encode($json_data_arr, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                                          if (!$json_str) {
                                                              $json_str = json_encode(array_map(function($v) { return is_string($v) ? @iconv("UTF-8", "UTF-8//IGNORE", $v) : $v; }, $json_data_arr));
                                                          }
                                                          $json_data = htmlspecialchars($json_str ?: "{}", ENT_QUOTES, "UTF-8");`
    );
    
    // Replace js_ variables at the top of the row
    content = content.replace(
        /\$js_([a-z]+) = htmlspecialchars\(json_encode\(\(string\)(.*?)\), ENT_QUOTES\);/g,
        `$js_$1_str = json_encode((string)$2, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                                            if (!$js_$1_str) $js_$1_str = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)$2));
                                            $js_$1 = htmlspecialchars($js_$1_str ?: "\"\"", ENT_QUOTES);`
    );
    
    fs.writeFileSync(file, content);
}
console.log("Fixed json_encode UTF-8 issues.");
