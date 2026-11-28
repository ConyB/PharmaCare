<#
.SYNOPSIS
  Runs ALL the Laravel Playwright specs (every module) against a throw-away server and the pharmacare_test database only.
  Specs that create or change records run only through this script.

.DESCRIPTION
  Safe by construction:
   * It sets DB_DATABASE=pharmacare_test (and testing/sessions/cache settings) for its OWN process only. It never reads .env.
   * It asks the database server what it is connected to and stops unless it is MySQL, pharmacare_test, APP_ENV=testing.
   * It refuses to run if a configuration cache exists, if the port is already in use, or if migrate would touch another database.
   * It generates new random passwords for every run, seeds them into pharmacare_test, and signs in once as the
     Administrator before the specs start. The passwords exist only in this process; none is printed or saved.
     That sign-in only succeeds against the freshly seeded test database, so a server that fell back to another
     database stops the run.
   * It starts its own server with --no-reload (so it keeps this environment), never reuses one, and in `finally`
     stops it and restores every environment variable.

  Never run it at the same time as `php artisan test`: both migrate pharmacare_test.

.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\e2e-isolated.ps1
  powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\e2e-isolated.ps1 -Specs tests/e2e-laravel/branches.spec.cjs
#>
param(
    [string[]]$Specs = @(),
    [int]$Port = 8001
)

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

# Every variable this script sets, with its earlier value (null = it was not set) so `finally` can restore it.
$names = @('APP_ENV', 'DB_CONNECTION', 'DB_DATABASE', 'DB_URL', 'SESSION_DRIVER', 'CACHE_STORE', 'QUEUE_CONNECTION',
    'SEED_ADMIN_PASSWORD', 'SEED_PHARMACIST_PASSWORD', 'SEED_CASHIER_PASSWORD',
    'E2E_ADMIN_PASSWORD', 'E2E_PHARMACIST_PASSWORD', 'E2E_CASHIER_PASSWORD', 'E2E_ISOLATED', 'E2E_BASE_URL')
$saved = @{}
foreach ($name in $names) { $saved[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }

function New-RandomPassword {
    $bytes = New-Object byte[] 24
    $rng = New-Object System.Security.Cryptography.RNGCryptoServiceProvider
    $rng.GetBytes($bytes)
    $rng.Dispose()
    return (-join ($bytes | ForEach-Object { $_.ToString('x2') })) + 'Aa1'
}

# One request without following redirects, keeping cookies (Windows PowerShell 5.1 Invoke-WebRequest cannot return a 302).
function Send-Web {
    param([string]$Url, [string]$Method, [System.Net.CookieContainer]$Cookies, [hashtable]$Fields = @{})
    $request = [System.Net.HttpWebRequest]::Create($Url)
    $request.Method = $Method
    $request.AllowAutoRedirect = $false
    $request.CookieContainer = $Cookies
    $request.Timeout = 15000
    if ($Method -eq 'POST') {
        $body = ($Fields.GetEnumerator() | ForEach-Object { [uri]::EscapeDataString($_.Key) + '=' + [uri]::EscapeDataString([string]$_.Value) }) -join '&'
        $bytes = [Text.Encoding]::UTF8.GetBytes($body)
        $request.ContentType = 'application/x-www-form-urlencoded'
        $request.ContentLength = $bytes.Length
        $stream = $request.GetRequestStream(); $stream.Write($bytes, 0, $bytes.Length); $stream.Close()
    }
    try { $response = $request.GetResponse() } catch [System.Net.WebException] {
        $response = $_.Exception.Response
        if ($null -eq $response) { throw }
    }
    $reader = New-Object System.IO.StreamReader($response.GetResponseStream())
    $content = $reader.ReadToEnd(); $reader.Close()
    $result = @{ Status = [int]$response.StatusCode; Location = [string]$response.Headers['Location']; Body = $content }
    $response.Close()
    return $result
}

$server = $null
$exitCode = 1

try {
    if (Test-Path 'bootstrap/cache/config.php') {
        throw 'bootstrap/cache/config.php exists: Laravel would ignore this script''s environment. Run "php artisan config:clear" and try again.'
    }

    if (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue) {
        throw "Port $Port is already in use. This script never reuses a running server."
    }

    # --- environment for this process only ---------------------------------------------------
    $env:APP_ENV = 'testing'
    $env:DB_CONNECTION = 'mysql'
    $env:DB_DATABASE = 'pharmacare_test'
    $env:DB_URL = ''
    $env:SESSION_DRIVER = 'database'
    $env:CACHE_STORE = 'database'
    $env:QUEUE_CONNECTION = 'sync'

    $adminPassword = New-RandomPassword
    $env:SEED_ADMIN_PASSWORD = $adminPassword
    $env:SEED_PHARMACIST_PASSWORD = New-RandomPassword
    $env:SEED_CASHIER_PASSWORD = New-RandomPassword
    $env:E2E_ADMIN_PASSWORD = $env:SEED_ADMIN_PASSWORD
    $env:E2E_PHARMACIST_PASSWORD = $env:SEED_PHARMACIST_PASSWORD
    $env:E2E_CASHIER_PASSWORD = $env:SEED_CASHIER_PASSWORD
    $env:E2E_ISOLATED = '1'
    $env:E2E_BASE_URL = "http://127.0.0.1:$Port"

    # --- 1. ask the database server where we are, BEFORE anything is migrated -----------------------
    Write-Host '1/5 Checking the database connection...'
    & php scripts/e2e-db-check.php
    if ($LASTEXITCODE -ne 0) { throw 'The database check failed: this is not MySQL pharmacare_test in the testing environment. Nothing was changed.' }

    # --- 2. fresh test database with the seeded users ------------------------------------------------
    Write-Host '2/5 Migrating and seeding pharmacare_test...'
    & php artisan migrate:fresh --seed --force --no-interaction | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'migrate:fresh --seed failed.' }

    # --- 3. our own server ------------------------------------------------------------------------
    Write-Host "3/5 Starting the server on port $Port..."
    $server = Start-Process -FilePath 'php' -ArgumentList @('artisan', 'serve', '--no-reload', '--host=127.0.0.1', "--port=$Port") `
        -PassThru -WindowStyle Hidden
    $ready = $false
    for ($i = 0; $i -lt 40 -and -not $ready; $i++) {
        Start-Sleep -Milliseconds 500
        try { $ready = (Invoke-WebRequest -Uri "http://127.0.0.1:$Port/up" -UseBasicParsing -TimeoutSec 3).StatusCode -eq 200 } catch { $ready = $false }
    }
    if (-not $ready) { throw 'The server did not start.' }

    # --- 4. prove the SERVER uses the freshly seeded test database --------------------------------
    # The random administrator password exists only in pharmacare_test, so this sign-in can only succeed there.
    Write-Host '4/5 Signing in once as the Administrator to prove the server uses the seeded test database...'
    $cookies = New-Object System.Net.CookieContainer
    $form = Send-Web -Url "http://127.0.0.1:$Port/login" -Method GET -Cookies $cookies
    if ($form.Body -notmatch 'name="_token" value="([^"]+)"') { throw 'Could not read the sign-in form.' }
    $fields = @{ _token = $Matches[1]; identity = 'admin@jocina.test'; password = $adminPassword }
    $login = Send-Web -Url "http://127.0.0.1:$Port/login" -Method POST -Cookies $cookies -Fields $fields
    $location = $login.Location
    if ($null -eq $location -or $location -notmatch '/dashboard$') {
        throw 'The test sign-in was refused: the server is NOT using the freshly seeded pharmacare_test. The whole run is stopped.'
    }
    Write-Host '    Sign-in worked: the server uses the freshly seeded pharmacare_test.'

    # --- 5. the specs -------------------------------------------------------------------------------
    Write-Host '5/5 Running Playwright...'
    & npx.cmd playwright test @Specs
    $exitCode = $LASTEXITCODE
}
catch {
    Write-Host "STOPPED: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host $_.InvocationInfo.PositionMessage -ForegroundColor DarkGray
    $exitCode = 1
}
finally {
    if ($null -ne $server -and -not $server.HasExited) {
        & taskkill.exe /PID $server.Id /T /F | Out-Null   # the server and the php process it started
    }
    foreach ($name in $names) { [Environment]::SetEnvironmentVariable($name, $saved[$name], 'Process') }
}

exit $exitCode
