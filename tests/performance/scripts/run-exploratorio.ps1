<#
  Corridas EXPLORATORIAS (25, 50 y 100 hilos) contra nginx + php-cgi para ubicar dónde empieza la degradación.
  No sustituyen a los escenarios oficiales (normal 200 / pico 300 / estrés 500): quedan en carpetas aparte.
    powershell -File tests/performance/scripts/run-exploratorio.ps1
#>
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..')).Path
Set-Location $root
try {
    foreach ($n in 25, 50, 100) {
        & powershell -NoProfile -File (Join-Path $PSScriptRoot 'server.ps1') start -Workers 8 -Port 8765 | Out-Host
        Write-Host "=== nginx / exploratorio-$n ==="
        & powershell -NoProfile -File (Join-Path $PSScriptRoot 'jmeter.ps1') -Server nginx -Scenario exploratorio -ExploreThreads $n | Select-Object -Last 4 | Out-Host
        & powershell -NoProfile -File (Join-Path $PSScriptRoot 'server.ps1') stop | Out-Host
        Start-Sleep 5
    }
} finally {
    & powershell -NoProfile -File (Join-Path $PSScriptRoot 'server.ps1') stop | Out-Host
}
