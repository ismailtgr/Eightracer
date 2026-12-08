$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath('C:\eightracer')
$backendRoot = Join-Path $projectRoot 'eightracer'
$frontendRoot = Join-Path $projectRoot 'frontend'
$stateRoot = Join-Path $projectRoot '.local\fullstack-local'
$phpBinary = Join-Path $backendRoot '.tools\php84\php.exe'
$routerFile = Join-Path $backendRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$nextCli = Join-Path $frontendRoot 'node_modules\next\dist\bin\next'

foreach ($required in @($phpBinary, $routerFile, $nextCli, (Join-Path $frontendRoot '.env.local'), (Join-Path $backendRoot '.env'))) {
    if (-not (Test-Path -LiteralPath $required)) { throw "Berkas yang diperlukan belum tersedia: $required" }
}
$nodeBinary = (Get-Command node.exe -ErrorAction Stop).Source
New-Item -ItemType Directory -Path $stateRoot -Force | Out-Null

function Test-LocalPort([int]$Port) {
    # Prefer the OS listener table over a TCP connect probe. A probe can report
    # false negatives under restricted/firewalled loopback conditions even
    # though a server already owns the port, causing a duplicate launch.
    try {
        $listeners = Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction Stop
        if ($listeners) { return $true }
    } catch { }

    # Fallback for systems where Get-NetTCPConnection is unavailable.
    try {
        $portPattern = [regex]::Escape([string]$Port)
        $listeners = netstat.exe -ano -p tcp 2>$null | Where-Object {
            $_ -match "^\s*TCP\s+\S+:$portPattern\s+\S+\s+LISTENING\s+"
        }
        if ($listeners) { return $true }
    } catch { }

    $client = New-Object Net.Sockets.TcpClient
    try {
        $attempt = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $attempt.AsyncWaitHandle.WaitOne(500)) { return $false }
        $client.EndConnect($attempt)
        return $true
    } catch { return $false } finally { $client.Close() }
}

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$savedAppUrl = [Environment]::GetEnvironmentVariable('APP_URL', 'Process')
$savedApiUrl = [Environment]::GetEnvironmentVariable('API_BASE_URL', 'Process')
$savedPublicApiUrl = [Environment]::GetEnvironmentVariable('NEXT_PUBLIC_API_BASE_URL', 'Process')
try {
    if (-not (Test-LocalPort 8000)) {
        # Per-process local URL only: preserve the actual .env and Supabase settings.
        $env:APP_URL = 'http://127.0.0.1:8000'
        $backendProcess = Start-Process -FilePath $phpBinary -ArgumentList @('-d', 'display_errors=0', '-d', 'log_errors=1', '-S', '127.0.0.1:8000', '-t', (Join-Path $backendRoot 'public'), $routerFile) -WorkingDirectory (Join-Path $backendRoot 'public') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $stateRoot "backend-$stamp.out.log") -RedirectStandardError (Join-Path $stateRoot "backend-$stamp.err.log")
        Write-Host "BE dijalankan, PID $($backendProcess.Id)."
    } else { Write-Host 'Port 8000 sudah aktif; proses yang ada dipertahankan.' }

    if (-not (Test-LocalPort 3000)) {
        $env:API_BASE_URL = 'http://127.0.0.1:8000/api'
        $env:NEXT_PUBLIC_API_BASE_URL = 'http://127.0.0.1:8000/api'
        $frontendProcess = Start-Process -FilePath $nodeBinary -ArgumentList @($nextCli, 'dev', '--hostname', '127.0.0.1', '--port', '3000') -WorkingDirectory $frontendRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $stateRoot "frontend-$stamp.out.log") -RedirectStandardError (Join-Path $stateRoot "frontend-$stamp.err.log")
        Write-Host "FE dijalankan, PID $($frontendProcess.Id)."
    } else { Write-Host 'Port 3000 sudah aktif; proses yang ada dipertahankan.' }
} finally {
    [Environment]::SetEnvironmentVariable('APP_URL', $savedAppUrl, 'Process')
    [Environment]::SetEnvironmentVariable('API_BASE_URL', $savedApiUrl, 'Process')
    [Environment]::SetEnvironmentVariable('NEXT_PUBLIC_API_BASE_URL', $savedPublicApiUrl, 'Process')
}

$deadline = [DateTime]::UtcNow.AddSeconds(25)
while ([DateTime]::UtcNow -lt $deadline -and (-not (Test-LocalPort 3000) -or -not (Test-LocalPort 8000))) { Start-Sleep -Milliseconds 500 }
if (-not (Test-LocalPort 8000)) { throw "BE belum berjalan. Periksa log di $stateRoot" }
if (-not (Test-LocalPort 3000)) { throw "FE belum berjalan. Periksa log di $stateRoot" }

try {
    # Use a direct loopback client instead of Invoke-WebRequest: Windows PowerShell
    # 5.1 has no -NoProxy switch and may send local requests through the system proxy.
    Add-Type -AssemblyName System.Net.Http -ErrorAction SilentlyContinue
    $handler = New-Object -TypeName System.Net.Http.HttpClientHandler
    $handler.UseProxy = $false
    $http = New-Object -TypeName System.Net.Http.HttpClient -ArgumentList (,$handler)
    $http.Timeout = [TimeSpan]::FromSeconds(15)
    $response = $http.GetAsync('http://127.0.0.1:8000/api/faq').GetAwaiter().GetResult()
    $body = $response.Content.ReadAsStringAsync().GetAwaiter().GetResult()
    if (-not $response.IsSuccessStatusCode) { throw "FAQ mengembalikan HTTP $([int]$response.StatusCode)." }
    $null = $body | ConvertFrom-Json
    Write-Host "BE FAQ: HTTP $([int]$response.StatusCode), JSON valid."
} catch { Write-Warning "Port BE aktif, tetapi FAQ tidak merespons langsung: $($_.Exception.Message). Periksa log di $stateRoot." }
finally {
    if ($http) { $http.Dispose() }
    if ($handler) { $handler.Dispose() }
}

Write-Host ''
Write-Host 'Buka FE: http://127.0.0.1:3000/login'
Write-Host 'API BE: http://127.0.0.1:8000/api'
Write-Host 'Database: Supabase; internet tetap diperlukan untuk Supabase dan Gemini.'
Write-Host 'Tailscale dan XAMPP tidak diperlukan untuk akses lokal ini.'
Write-Host "Log proses: $stateRoot"
Write-Host 'PENGINGAT GIT: cek status kedua repo sebelum mengedit; amankan perubahan lokal sebelum pull.'
Write-Host 'Jangan commit .env, token, node_modules, vendor, atau hasil build.'
