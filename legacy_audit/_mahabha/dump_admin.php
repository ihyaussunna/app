<?php
$file = 'C:\Users\MSI PC\.gemini\antigravity\brain\79cde7bc-dcc0-45c6-82e3-4d01cfccd36c\.system_generated\logs\transcript.jsonl';
$handle = fopen($file, 'r');
$count = 0;
while (($line = fgets($handle)) !== false) {
    if (strpos($line, 'dashboard-admin.php') !== false) {
        $json = json_decode($line, true);
        if ($json && isset($json['type']) && $json['type'] === 'TOOL_RESPONSE') {
            if (isset($json['output'])) {
                $output = $json['output'];
                if (strpos($output, 'dashboard-admin.php') !== false && strlen($output) > 50000) {
                    file_put_contents("dashboard-admin_dump_$count.php", $output);
                    echo "Dumped version $count (step " . $json['step_index'] . ")\n";
                    $count++;
                }
            }
        }
    }
}
fclose($handle);
?>
