$base = 'http://localhost/GrowthBoost'
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

# 1. Get login page (CSRF token + session cookie)
$loginPage = Invoke-WebRequest -Uri "$base/auth/login" -WebSession $session -UseBasicParsing
if ($loginPage.Content -match 'name="_token"\s+value="([^"]+)"') {
    $token = $Matches[1]
}
elseif ($loginPage.Content -match 'csrf-token" content="([^"]+)"') {
    $token = $Matches[1]
}
else {
    Write-Output 'CSRF token not found'
    exit 1
}

# 2. Authenticate (ignore redirect errors)
try {
    Invoke-WebRequest -Uri "$base/auth/authenticate" -Method Post -WebSession $session -UseBasicParsing `
        -Body @{ '_token' = $token; 'login_data' = 'tenant@demo.com'; 'password' = '123123' } `
        -MaximumRedirection 5 -ErrorAction SilentlyContinue | Out-Null
}
catch { }

# 3. Test pages
$pages = @(
    '/user/dashboard',
    '/user/ai/content',
    '/user/ai/content/create',
    '/user/post/create',
    '/user/posts',
    '/user/social/accounts',
    '/user/tickets',
    '/user/plans',
    '/user/growth-network',
    '/user/communities'
)

foreach ($p in $pages) {
    try {
        $r = Invoke-WebRequest -Uri "$base$p" -WebSession $session -UseBasicParsing -MaximumRedirection 0 -ErrorAction SilentlyContinue
        Write-Output ("{0} -> {1}" -f $p, $r.StatusCode)
    }
    catch {
        Write-Output ("{0} -> {1}" -f $p, $_.Exception.Response.StatusCode.value__)
    }
}