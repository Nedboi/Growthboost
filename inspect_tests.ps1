Set-Location 'C:\xampp\htdocs\GrowthBoost'
Write-Output '=== FAILURES ==='
$lines = Get-Content 'nazmart_tests_out.txt'
$failIdx = $null
for ($i = 0; $i -lt $lines.Count; $i++) {
    if ($lines[$i] -match 'There were \d+ failures') { $failIdx = $i; break }
}
if ($failIdx -ne $null) {
    $lines[$failIdx..([Math]::Min($failIdx+70, $lines.Count-1))]
} else {
    Write-Output 'No failures block found'
}
Write-Output '=== ERRORS ==='
$errIdx = $null
for ($i = 0; $i -lt $lines.Count; $i++) {
    if ($lines[$i] -match 'There were \d+ errors') { $errIdx = $i; break }
}
if ($errIdx -ne $null) {
    $lines[$errIdx..([Math]::Min($errIdx+90, $lines.Count-1))]
} else {
    Write-Output 'No errors block found'
}

