Set-Location 'C:\xampp\htdocs\nazzmart\core'
$env:INTEGRATION_SIGNING_SECRET = 'smoke-secret-123'
php smoke_phase2.php
