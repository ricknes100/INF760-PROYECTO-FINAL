<#
  Ejecuta tests/performance/sigs.jmx en modo no gráfico y deja el resultado SIN mezclar por servidor y escenario:
    docs/pruebas/carga/<servidor>-<escenario>/jmeter.jtl  y  /report (informe HTML de JMeter)

  Uso (desde la raíz; el servidor debe estar ya levantado):
    powershell -File tests/performance/scripts/jmeter.ps1 -Server nginx -Scenario normal
    Escenarios: normal (200 hilos), pico (300), estres (500), humo (3 hilos, solo para verificar el plan).
    -Server es solo una etiqueta del directorio de resultados: nginx | serve
#>
param(
    [Parameter(Mandatory = $true)][ValidateSet('nginx', 'serve')][string]$Server,
    [Parameter(Mandatory = $true)][ValidateSet('normal', 'pico', 'estres', 'humo', 'exploratorio')][string]$Scenario,
    [int]$ExploreThreads = 0,   # solo para 'exploratorio' (cargas menores para ubicar dónde empieza a degradar)
    [int]$Port = 8765,
    [int]$Loops = 5,
    [int]$ThinkMs = 1000
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..')).Path
$jmeterHome = (Get-ChildItem (Join-Path $root '.tools\jmeter') -Directory | Select-Object -First 1).FullName
$env:JAVA_HOME = (Get-ChildItem (Join-Path $root '.tools\jdk') -Directory | Select-Object -First 1).FullName
$env:JVM_ARGS = '-Xms512m -Xmx2g'

$threads = @{ normal = 200; pico = 300; estres = 500; humo = 3 }[$Scenario]
if ($Scenario -eq 'exploratorio') { if ($ExploreThreads -lt 1) { throw 'Con -Scenario exploratorio indica -ExploreThreads N.' }; $threads = $ExploreThreads }
$ramp = if ($Scenario -eq 'humo') { 2 } else { 30 }
if ($Scenario -eq 'humo') { $Loops = 2; $ThinkMs = 200 }

$label = if ($Scenario -eq 'exploratorio') { "exploratorio-$threads" } else { $Scenario }
$out = Join-Path $root "docs\pruebas\carga\$Server-$label"
if (Test-Path $out) { Remove-Item $out -Recurse -Force }
New-Item -ItemType Directory -Path $out | Out-Null

# Se lanza el JAR directamente: jmeter.bat no reconoce el JDK cuando la ruta contiene «+» (jdk-21.0.13.1+2).
& (Join-Path $env:JAVA_HOME 'bin\java.exe') -Xms512m -Xmx2g '-Djava.awt.headless=true' -jar (Join-Path $jmeterHome 'bin\ApacheJMeter.jar') -n `
    -t (Join-Path $root 'tests\performance\sigs.jmx') `
    -l (Join-Path $out 'jmeter.jtl') -e -o (Join-Path $out 'report') `
    "-Jthreads=$threads" "-Jramp=$ramp" "-Jloops=$Loops" "-Jthink=$ThinkMs" "-Jport=$Port" `
    "-Jjmeter.save.saveservice.output_format=csv" "-Jjmeter.save.saveservice.response_data=false" `
    "-j" (Join-Path $out 'jmeter.log')
exit $LASTEXITCODE
