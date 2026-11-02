Stop-Process -Id 7404 -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 2
$p = Start-Process -FilePath 'php' -ArgumentList '-S','127.0.0.1:8010','-t','public' -NoNewWindow -PassThru -WorkingDirectory 'C:\xampp\htdocs\nazzmart\core' -RedirectStandardOutput 'nazzmart_server.log' -RedirectStandardError 'nazzmart_server_err.log'
Write-Output ('New server PID: ' + $p.Id)
Start-Sleep -Seconds 3
Get-NetTCPConnection -LocalPort 8010 -ErrorAction SilentlyContinue | Select-Object LocalAddress, LocalPort, State, OwningProcess | Format-Table -AutoSize
