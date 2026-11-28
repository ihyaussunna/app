$files = Get-ChildItem -Path "." -Filter "*.php"
$corruptedPattern = "C3-A2-E2-80-9A-C2-B9"
$fixedPattern = "26-23-38-33-37-37-3B" # &#8377;

foreach ($file in $files) {
    $bytes = [System.IO.File]::ReadAllBytes($file.FullName)
    $hex = [System.BitConverter]::ToString($bytes)

    if ($hex.Contains($corruptedPattern)) {
        Write-Host "Found corrupted pattern in $($file.Name)!"
        $fixedHex = $hex.Replace($corruptedPattern, $fixedPattern)
        
        $hexArray = $fixedHex -split '-'
        $newBytes = New-Object byte[] $hexArray.Length
        for ($i = 0; $i -lt $hexArray.Length; $i++) {
            $newBytes[$i] = [convert]::ToByte($hexArray[$i], 16)
        }
        
        [System.IO.File]::WriteAllBytes($file.FullName, $newBytes)
        Write-Host "Fixed $($file.Name)"
    }
}
Write-Host "Done scanning all PHP files."
