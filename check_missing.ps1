$files = @('resources\views\user\social\post\create.blade.php')
$files += Get-ChildItem resources\views\partials -Filter *.blade.php | ForEach-Object { $_.FullName }

$all = @()
foreach ($f in $files) {
    if (Test-Path $f) {
        $raw = Get-Content $f -Raw
        $matches2 = [regex]::Matches($raw, "route\('([a-z0-9_.]+)'")
        foreach ($m in $matches2) {
            $all += $m.Groups[1].Value
        }
    }
}

$defined = php artisan route:list --json 2>$null | ConvertFrom-Json | ForEach-Object { $_.name } | Where-Object { $_ }
$missing = $all | Sort-Object -Unique | Where-Object { $defined -notcontains $_ }

if ($missing) {
    Write-Output 'MISSING:'
    $missing
}
else {
    Write-Output 'ALL DEFINED'
}