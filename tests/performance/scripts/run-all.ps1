<#
  Corre los tres escenarios (normal 200, pico 300, estrés 500) contra UN servidor y deja los resultados en
  docs/pruebas/carga/<servidor>-<escenario>/. Levanta y detiene el servidor él mismo.

    powershell -File tests/performance/scripts/run-all.ps1 -Server nginx   # nginx + 8 php-cgi (más cercano a producción)
    powershell -File tests/performance/scripts/run-all.ps1 -Server serve   # php artisan serve (monohilo en Windows)
  Antes: npm run e2e:env && npm run e2e:seed && npm run perf:seed
#>
param([Parameter(Mandatory = $true)][ValidateSet('nginx', 'serve')][string]$Server, [int]$Port = 8765)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..')).Path
Set-Location $root
$srv = Join-Path $PSScriptRoot 'server.ps1'
$serveProc = $null

function Start-Server {
    if ($Server -eq 'nginx') {
        & powershell -NoProfile -File $srv start -Workers 8 -Port $Port | Out-Host
    } else {
        $script:serveProc = Start-Process -FilePath php -ArgumentList 'artisan', 'serve', '--host=127.0.0.1', "--port=$Port", '--env=e2e' -PassThru -WindowStyle Hidden `
            -RedirectStandardOutput (Join-Path $root 'storage-e2e\logs\serve.out.log') -RedirectStandardError (Join-Path $root 'storage-e2e\logs\serve.err.log')
    }
    for ($i = 0; $i -lt 40; $i++) {
        try { if ((Invoke-WebRequest "http://127.0.0.1:$Port/login" -UseBasicParsing -TimeoutSec 5).StatusCode -eq 200) { return } } catch { Start-Sleep 1 }
    }
    throw "El servidor $Server no respondió en el puerto $Port."
}

function Stop-Server {
    if ($Server -eq 'nginx') { & powershell -NoProfile -File $srv stop | Out-Host; return }
    # php artisan serve lanza un php -S hijo: se detienen ambos por el puerto.
    Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue }
    if ($serveProc) { Stop-Process -Id $serveProc.Id -Force -ErrorAction SilentlyContinue }
}

try {
    foreach ($scenario in 'normal', 'pico', 'estres') {
        Start-Server   # servidor limpio en cada escenario: un escenario no hereda la memoria del anterior
        Write-Host "=== $Server / $scenario ==="
        & powershell -NoProfile -File (Join-Path $PSScriptRoot 'jmeter.ps1') -Server $Server -Scenario $scenario -Port $Port | Select-Object -Last 6 | Out-Host
        Stop-Server
        Start-Sleep 5
    }
} finally {
    Stop-Server
}
