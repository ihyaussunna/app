$bytes = [System.IO.File]::ReadAllBytes("dashboard-admin.php")
$hex = [System.BitConverter]::ToString($bytes)

# Let's search for the hex pattern of the corrupted Rupee symbol
# The UTF-8 representation of 'â‚¹' is C3-A2-E2-80-9A-C2-B9
$corruptedPattern = "C3-A2-E2-80-9A-C2-B9"
if ($hex.Contains($corruptedPattern)) {
    Write-Host "Found corrupted pattern!"
    # Replace the corrupted pattern with the HTML entity for Rupee: &#8377;
    # which is 26-23-38-33-37-37-3B in Hex (ASCII)
    $fixedHex = $hex.Replace($corruptedPattern, "26-23-38-33-37-37-3B")
    
    # Convert hex back to bytes
    $hexArray = $fixedHex -split '-'
    $newBytes = New-Object byte[] $hexArray.Length
    for ($i = 0; $i -lt $hexArray.Length; $i++) {
        $newBytes[$i] = [convert]::ToByte($hexArray[$i], 16)
    }
    
    [System.IO.File]::WriteAllBytes("dashboard-admin.php", $newBytes)
    Write-Host "Fixed dashboard-admin.php"
} else {
    Write-Host "Pattern not found."
}
