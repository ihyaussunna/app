$files = Get-ChildItem -Path "." -Filter "*.php"
foreach ($file in $files) {
    $bytes = [System.IO.File]::ReadAllBytes($file.FullName)
    $hex = [System.BitConverter]::ToString($bytes)
    
    if ($hex.Contains("C3-A2-E2-80-9A-C2-B9")) {
        Write-Host "$($file.Name): Found Corrupted UTF-8 (â‚¹)"
    }
    elseif ($hex.Contains("E2-82-B9")) {
        Write-Host "$($file.Name): Found pure UTF-8 (₹)"
    }
    elseif ($hex.Contains("26-23-38-33-37-37-3B")) {
        Write-Host "$($file.Name): Found HTML Entity (&#8377;)"
    }
}
