$lines = Get-Content storage\logs\laravel.log

# Find the last 3 error entry starts
$starts = @()
for ($i = $lines.Count - 1; $i -ge 0; $i--) {
    if ($lines[$i] -match '^\[\d{4}-\d{2}-\d{2}') {
        $starts += $i
        if ($starts.Count -ge 3) { break }
    }
}

foreach ($s in $starts) {
    Write-Output ("=== ENTRY at line " + ($s + 1) + " ===")
    $msg = $lines[$s].Substring(0, [Math]::Min(350, $lines[$s].Length))
    Write-Output $msg
    # print first stack frame
    for ($j = $s + 1; $j -lt [Math]::Min($s + 5, $lines.Count); $j++) {
        if ($lines[$j] -match '^#0') {
            Write-Output $lines[$j].Substring(0, [Math]::Min(250, $lines[$j].Length))
            break
        }
    }
    Write-Output ''
}