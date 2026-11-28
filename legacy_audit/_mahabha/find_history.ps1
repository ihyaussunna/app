$transcriptPath = 'C:\Users\MSI PC\.gemini\antigravity\brain\79cde7bc-dcc0-45c6-82e3-4d01cfccd36c\.system_generated\logs\transcript.jsonl'
$lines = Get-Content -Path $transcriptPath

foreach ($line in $lines) {
    if ($line -match '"type":"PLANNER_RESPONSE"') {
        $json = $line | ConvertFrom-Json
        foreach ($tool in $json.tool_calls) {
            if ($tool.name -eq 'write_to_file' -and $tool.args.TargetFile -match 'dashboard-admin.php') {
                Write-Host "Found write_to_file at step $($json.step_index)"
            }
            if ($tool.name -eq 'replace_file_content' -and $tool.args.TargetFile -match 'dashboard-admin.php') {
                Write-Host "Found replace_file_content at step $($json.step_index)"
            }
        }
    }
}
