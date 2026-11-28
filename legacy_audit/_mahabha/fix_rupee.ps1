$files = Get-ChildItem -Path "c:\Users\MSI PC\.gemini\antigravity\scratch\mahabba\*.php"
foreach ($file in $files) {
    $content = Get-Content $file.FullName -Raw -Encoding UTF8
    $newContent = $content -replace "â‚¹", "&#8377;"
    $newContent = $newContent -replace "₹", "&#8377;"
    $newContent = $newContent -replace ",1", "&#8377;"
    if ($content -cne $newContent) {
        Set-Content -Path $file.FullName -Value $newContent -Encoding UTF8
        Write-Host "Fixed $($file.Name)"
    }
}
