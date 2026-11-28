$csvPath = "Students list (Recivers).csv"
$data = Import-Csv $csvPath
$grouped = $data | Group-Object -Property "CLASS"
$output = @()

foreach ($group in $grouped) {
    $className = $group.Name
    if ([string]::IsNullOrWhiteSpace($className)) { continue }
    $count = $group.Count
    $cleanClass = $className -replace " ", ""
    $classPwd = "${cleanClass}${count}@lr"
    $output += '- **' + $className + '**: `' + $classPwd + '` (Receivers: ' + $count + ')'
}

$output | Out-File "pwd_list.txt" -Encoding UTF8
