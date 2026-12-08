$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath('C:\eightracer')
$backendRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot 'eightracer'))
$frontendRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot 'frontend'))

function Get-ListeningProcessIds([int]$Port) {
    try {
        $owners = Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction Stop |
            Select-Object -ExpandProperty OwningProcess -Unique
        if ($owners) { return @($owners | ForEach-Object { [int]$_ }) }
    } catch { }

    $pattern = [regex]::Escape([string]$Port)
    $owners = netstat.exe -ano -p tcp 2>$null | ForEach-Object {
        if ($_ -match "^\s*TCP\s+\S+:$pattern\s+\S+\s+LISTENING\s+(\d+)\s*$") { [int]$Matches[1] }
    }
    return @($owners | Select-Object -Unique)
}

$targets = @{}
foreach ($port in @(3000, 8000)) {
    foreach ($pidValue in (Get-ListeningProcessIds $port)) {
        if ($pidValue -eq $PID -or $pidValue -le 4) { continue }
        if (-not $targets.ContainsKey($pidValue)) { $targets[$pidValue] = [Collections.Generic.List[int]]::new() }
        $targets[$pidValue].Add($port)
    }
}

foreach ($entry in $targets.GetEnumerator()) {
    $processInfo = Get-CimInstance Win32_Process -Filter "ProcessId = $($entry.Key)" -ErrorAction Stop
    $commandLine = [string]$processInfo.CommandLine
    $isProjectServer = $commandLine.IndexOf($frontendRoot, [StringComparison]::OrdinalIgnoreCase) -ge 0 -or
        $commandLine.IndexOf($backendRoot, [StringComparison]::OrdinalIgnoreCase) -ge 0
    if (-not $isProjectServer) {
        $ports = ($entry.Value | Sort-Object -Unique) -join ', '
        throw "Port $ports dipakai proses lain (PID $($entry.Key)); proses itu tidak dihentikan. Tutup aplikasi pemilik port secara manual."
    }
}

foreach ($entry in $targets.GetEnumerator()) {
    $ports = ($entry.Value | Sort-Object -Unique) -join ', '
    Write-Host "Menghentikan server Eightracer PID $($entry.Key) pada port $ports."
    Stop-Process -Id $entry.Key -Force -ErrorAction Stop
}

$waitUntil = [DateTime]::UtcNow.AddSeconds(8)
do {
    $remaining = @((Get-ListeningProcessIds 3000) + (Get-ListeningProcessIds 8000))
    if (-not $remaining) { break }
    Start-Sleep -Milliseconds 250
} while ([DateTime]::UtcNow -lt $waitUntil)

if ($remaining) { throw 'Port 3000 atau 8000 masih digunakan. Server baru tidak dijalankan.' }
& (Join-Path $projectRoot 'Start_Fullstack_Lokal.ps1')
