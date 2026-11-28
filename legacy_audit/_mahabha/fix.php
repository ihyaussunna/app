<?php
$rupee_patterns = ['&#8377;', '&#8377;', '&#8377;'];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.'));
foreach ($iterator as $file) {
    if ($file->isFile()) {
        $ext = $file->getExtension();
        if (in_array($ext, ['php', 'js', 'html'])) {
            $filepath = $file->getPathname();
            $content = file_get_contents($filepath);
            $original_content = $content;
            
            foreach ($rupee_patterns as $p) {
                $content = str_replace($p, '&#8377;', $content);
            }
            
            $content = str_replace('Amount (&#8377;)', 'Amount (&#8377;)', $content);
            $content = str_replace('>?<', '>?<', $content);
            $content = str_replace('>? ', '>? ', $content);
            $content = str_replace(' ? ', ' ? ', $content);
            $content = str_replace('\'?\'', '\'&#8377;\'', $content);
            $content = str_replace('"?\"', '"&#8377;"', $content);
            $content = str_replace('&#8377;<?php', '&#8377;<?php', $content);
            $content = str_replace('&#8377; <?php', '&#8377; <?php', $content);
            $content = str_replace('?<?=', '?<?=', $content);
            
            // Revert fix.php replacing itself incorrectly
            if (strpos($filepath, 'fix.php') !== false) {
                continue;
            }
            
            if ($content !== $original_content) {
                file_put_contents($filepath, $content);
                echo "Fixed $filepath\n";
            }
        }
    }
}
?>
