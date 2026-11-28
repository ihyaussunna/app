<?php
require_once 'config.php';

function read_docx($filename){
    $stripped_content = '';
    
    if(!$filename || !file_exists($filename)) return false;
    
    $zip = new ZipArchive;
    if ($zip->open($filename) === TRUE) {
        if (($index = $zip->locateName('word/document.xml')) !== false) {
            $data = $zip->getFromIndex($index);
            $zip->close();
            
            $data = preg_replace('/<[^>]+>/', ' ', $data);
            $stripped_content = preg_replace('/\s+/', ' ', $data);
            return $stripped_content;
        }
        $zip->close();
    }
    return false;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Upload Word Docs</title>
    <style>
        body { font-family: sans-serif; padding: 20px; }
        .success { color: green; }
        .error { color: red; }
        .box { border: 1px solid #ccc; padding: 15px; margin-bottom: 20px; border-radius: 5px; }
    </style>
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body>
    <h2>Upload Word Documents (.docx) to Update Phones</h2>
    
    <div class="box">
        <form action="" method="POST" enctype="multipart/form-data">
            <label>Select all .docx files from your Downloads folder:</label><br><br>
            <input type="file" name="docs[]" multiple accept=".docx" required><br><br>
            <button type="submit" name="upload" style="padding: 10px 20px; background: #4f46e5; color: white; border: none; border-radius: 5px; cursor: pointer;">Upload & Process</button>
        </form>
    </div>

    <?php
    if (isset($_POST['upload']) && isset($_FILES['docs'])) {
        $total_updated = 0;
        $total_not_found = 0;
        
        echo "<h3>Processing Results:</h3>";
        
        $files = $_FILES['docs'];
        $count = count($files['name']);
        
        for ($i = 0; $i < $count; $i++) {
            $tmp_name = $files['tmp_name'][$i];
            $name = $files['name'][$i];
            $error = $files['error'][$i];
            
            if ($error !== UPLOAD_ERR_OK) {
                echo "<div class='error'>Error uploading $name</div>";
                continue;
            }
            
            $text = read_docx($tmp_name);
            if (!$text) {
                echo "<div class='error'>Failed to read text from: $name</div>";
                continue;
            }
            
            preg_match_all('/(?:^|\s)(\d{4})\s+.*?(\d{10})(?=\s|$)/', $text, $matches, PREG_SET_ORDER);
            
            $updated = 0;
            $not_found = 0;
            
            foreach ($matches as $match) {
                $reg_no = $match[1];
                $phone = $match[2];
                
                $stmt = $conn->prepare("UPDATE receivers SET phone = ? WHERE reg_number = ?");
                $stmt->bind_param("ss", $phone, $reg_no);
                $stmt->execute();
                
                if ($stmt->affected_rows > 0) {
                    $updated++;
                    $total_updated++;
                } else {
                    $not_found++;
                    $total_not_found++;
                }
            }
            
            echo "<div class='success'>Processed <b>$name</b> -> Updated: $updated, Not Found: $not_found</div>";
        }
        
        echo "<h4>Grand Total: Updated $total_updated, Not Found $total_not_found</h4>";
    }
    ?>
    <br>
    <a href="dashboard-admin.php">Return to Dashboard</a>
</body>
</html>
