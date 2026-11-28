$transcriptPath = 'C:\Users\MSI PC\.gemini\antigravity\brain\79cde7bc-dcc0-45c6-82e3-4d01cfccd36c\.system_generated\logs\transcript.jsonl'
$lines = Get-Content -Path $transcriptPath

foreach ($line in $lines) {
    if ($line -match '"type":"SYSTEM_RESPONSE"') {
        $json = $line | ConvertFrom-Json
        if ($json.tool_calls) {
            foreach ($res in $json.tool_calls) {
                if ($res.name -match 'view_file' -and $res.response.output -match 'dashboard-admin.php') {
                    Write-Host "Found view_file output at step $($json.step_index)"
                }
            }
        }
    }
}
