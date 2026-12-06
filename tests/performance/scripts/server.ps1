<#
  Servidor "cercano a producción" SOLO para pruebas E2E / API / carga en Windows:
  nginx (1 proceso) + N procesos php-cgi (FastCGI) con OPcache, contra database/e2e.sqlite y storage-e2e/.

  Uso (desde la raíz del proyecto):
    powershell -File tests/performance/scripts/server.ps1 start [-Workers 8] [-Port 8765]
    powershell -File tests/performance/scripts/server.ps1 stop
  Requiere: .tools/nginx (descargado) y haber ejecutado `npm run e2e:env` y `npm run e2e:seed`.
#>
param(
    [Parameter(Mandatory = $true)][ValidateSet('start', 'stop')][string]$Action,
    [int]$Workers = 8,
    [int]$Port = 8765,
    [int]$FcgiBasePort = 9100
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..')).Path
$nginxDir = (Get-ChildItem (Join-Path $root '.tools\nginx') -Directory | Select-Object -First 1).FullName
$run = Join-Path $root '.tools\nginx-run'
$phpCgi = Join-Path (Split-Path (Get-Process -Id $PID).Path) 'php-cgi.exe'
$herdCgi = Join-Path $env:USERPROFILE '.config\herd\bin\php85\php-cgi.exe'
if (Test-Path $herdCgi) { $phpCgi = $herdCgi }
$pidFile = Join-Path $run 'php-cgi.pids'

function Stop-All {
    if (Test-Path $pidFile) {
        Get-Content $pidFile | ForEach-Object { Stop-Process -Id ([int]$_) -Force -ErrorAction SilentlyContinue }
        Remove-Item $pidFile -Force
    }
    if (Test-Path (Join-Path $run 'logs\nginx.pid')) {
        $id = [int](Get-Content (Join-Path $run 'logs\nginx.pid'))
        Get-CimInstance Win32_Process -Filter "Name='nginx.exe'" | Where-Object { $_.ParentProcessId -eq $id -or $_.ProcessId -eq $id } |
            ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
        Remove-Item (Join-Path $run 'logs\nginx.pid') -Force -ErrorAction SilentlyContinue
    }
}

if ($Action -eq 'stop') { Stop-All; Write-Host 'Servidor detenido.'; return }

Stop-All
foreach ($d in 'conf', 'logs', 'temp') { New-Item -ItemType Directory -Force (Join-Path $run $d) | Out-Null }
Copy-Item (Join-Path $nginxDir 'conf\mime.types') (Join-Path $run 'conf\mime.types') -Force
Copy-Item (Join-Path $nginxDir 'conf\fastcgi_params') (Join-Path $run 'conf\fastcgi_params') -Force

$slash = { param($p) $p.Replace('\', '/') }
$upstreams = (0..($Workers - 1) | ForEach-Object { "        server 127.0.0.1:$($FcgiBasePort + $_);" }) -join "`n"
$conf = @"
worker_processes 1;
pid logs/nginx.pid;
error_log logs/error.log warn;
events { worker_connections 1024; }
http {
    include mime.types;
    default_type application/octet-stream;
    access_log off;
    sendfile off;
    client_max_body_size 20m;
    upstream php {
        least_conn;
$upstreams
    }
    server {
        listen 127.0.0.1:$Port;
        root $(& $slash (Join-Path $root 'public'));
        index index.php;
        location / { try_files `$uri `$uri/ /index.php?`$query_string; }
        location ~ \.php`$ {
            include fastcgi_params;
            fastcgi_param SCRIPT_FILENAME `$document_root`$fastcgi_script_name;
            fastcgi_pass php;
            fastcgi_read_timeout 120s;
            # El encabezado Link de precarga de Vite supera los 8 KB por defecto (ver incidencias.md).
            fastcgi_buffer_size 32k;
            fastcgi_buffers 16 16k;
            fastcgi_busy_buffers_size 32k;
        }
        location ~ /\.(?!well-known) { deny all; }
    }
}
"@
[IO.File]::WriteAllText((Join-Path $run 'conf\nginx.conf'), $conf, (New-Object Text.UTF8Encoding $false))

# php-cgi: un proceso por "worker"; cada uno atiende una petición a la vez.
$env:APP_ENV = 'e2e'
$env:PHP_FCGI_MAX_REQUESTS = '0'
$pids = @()
foreach ($i in 0..($Workers - 1)) {
    $p = Start-Process $phpCgi -ArgumentList '-b', "127.0.0.1:$($FcgiBasePort + $i)" -PassThru -WindowStyle Hidden
    $pids += $p.Id
}
$pids | Set-Content $pidFile

Start-Process (Join-Path $nginxDir 'nginx.exe') -ArgumentList '-p', "`"$run`"", '-c', 'conf/nginx.conf' -WindowStyle Hidden | Out-Null
Start-Sleep -Seconds 2
Write-Host "nginx + $Workers php-cgi en http://127.0.0.1:$Port (php-cgi: $phpCgi)"

