$file = 'C:\Users\MSI PC\.gemini\antigravity\brain\79cde7bc-dcc0-45c6-82e3-4d01cfccd36c\.system_generated\logs\transcript.jsonl'
$lines = Get-Content -Path $file
$count = 0

foreach ($line in $lines) {
    if ($line -match 'dashboard-admin.php') {
        try {
            $json = $line | ConvertFrom-Json
            if ($json.type -eq 'TOOL_RESPONSE' -and $json.output) {
                if ($json.output -match 'dashboard-admin.php' -and $json.output.Length -gt 10000) {
                    Set-Content -Path "dashboard-admin_dump_$count.txt" -Value $json.output
                    Write-Host "Dumped version $count (step $($json.step_index))"
                    $count++
                }
            }
        } catch {
            # Ignore parsing errors for huge lines if any
        }
    }
}
