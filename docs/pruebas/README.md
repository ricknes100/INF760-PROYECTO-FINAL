# Pruebas del sistema de información (Actividad 10)

Resultados reales en `resultados.json` (resumen por bloque) y las incidencias en `incidencias.md`.
Todo se ejecuta desde la **raíz del proyecto**. Comandos en PowerShell (Windows); en otro sistema cambian solo las rutas y las variables de entorno.

> **Aislamiento:** las pruebas E2E, de API, de carga y de normativa usan **`database/e2e.sqlite`** con `.env.e2e` y `storage-e2e/`
> (`APP_ENV=e2e`). Los seeders `E2eSeeder` y `LoadTestSeeder` se niegan a correr con otra base. Nunca se toca `database.sqlite`.
> `.tools/` (nginx, JDK, JMeter, Xdebug) y los archivos e2e están excluidos de git (`.git/info/exclude`).

## 0. Preparar el entorno E2E (una vez, y de nuevo para empezar de cero)

```powershell
npm install
npm run e2e:env      # crea .env.e2e, storage-e2e/ y database/e2e.sqlite vacía
npm run e2e:seed     # migrate:fresh + E2eSeeder (una cuenta por rol, línea, cobros, acta, asignación de hoy)
npm run perf:seed    # +500 afiliados load001..load500@load.test (solo para el bloque 5)
```

Contraseña de todas las cuentas de prueba: la constante `E2eSeeder::PASSWORD`.
Servidor «cercano a producción» (nginx + 8 php-cgi, `http://127.0.0.1:8765`; requiere `.tools/nginx`):

```powershell
powershell -File tests/performance/scripts/server.ps1 start -Workers 8 -Port 8765
powershell -File tests/performance/scripts/server.ps1 stop
```

## 1. Unitarias y caja blanca (Pest + Xdebug)

```powershell
# Pruebas unitarias con JUnit
php vendor/bin/pest tests/Unit --log-junit=docs/pruebas/junit-unit.xml

# Cobertura de líneas y RAMAS (path coverage). Xdebug se carga sin tocar php.ini (.tools/php_xdebug.dll):
$env:XDEBUG_MODE = 'coverage'
php -d zend_extension="$PWD\.tools\php_xdebug.dll" vendor/bin/pest tests/Unit --coverage-php=docs/pruebas/unit.cov --coverage-clover=docs/pruebas/clover-unit.xml --path-coverage
php docs/pruebas/scripts/coverage-report.php docs/pruebas/unit.cov all docs/pruebas/cobertura-unit.json
php docs/pruebas/scripts/coverage-table.php docs/pruebas/cobertura-unit.json     # tabla por clase
Remove-Item Env:XDEBUG_MODE

# Suite completa (todas las pruebas, ~7 min)
php artisan test --log-junit=docs/pruebas/junit-all.xml
```

`tests/Unit/Support/*Test.php`. Dos pruebas llevan `->group('incidencia')` y **fallan a propósito** (INC-01, INC-02).
Las ramas se leen del `.cov` con un script propio porque `--coverage` de Pest no las informa.
Meta: líneas > 85 % y ramas > 80 % por clase crítica (ver `resultados.json › unitarias`).

## 2. E2E del frontend (Cypress, Electron headless)

```powershell
npm run e2e:env; npm run e2e:seed                          # base limpia
powershell -File tests/performance/scripts/server.ps1 start -Workers 8 -Port 8765
npm run e2e                                                # cypress run --project tests/e2e --browser electron
powershell -File tests/performance/scripts/server.ps1 stop
```

Specs: `tests/e2e/cypress/e2e/*.cy.js` (secretaria_afiliado, gerente_informes, gerente_acceso_denegado, afiliado_portal, admin_usuarios, login_errores).
Capturas, videos y el JSON por spec quedan en `docs/pruebas/cypress/`. Los flujos que dependen del mapa están excluidos (falta el token de Mapbox).

## 3. E2E del backend (Postman + Newman)

```powershell
npm run e2e:seed
powershell -File tests/performance/scripts/server.ps1 start -Workers 8 -Port 8765
node tests/api/build-collection.mjs        # regenera SIGS_Backend.postman_collection.json y SIGS_env.json
npx newman run tests/api/SIGS_Backend.postman_collection.json -e tests/api/SIGS_env.json -n 3 --reporters cli,json --reporter-json-export docs/pruebas/newman.json
node --max-old-space-size=8192 tests/api/summarize-newman.mjs   # quita los cuerpos de respuesta (el original pesa cientos de MB) y genera newman-resumen.json
powershell -File tests/performance/scripts/server.ps1 stop
```

La app usa **sesión de Laravel con CSRF** (no JWT): el script previo lee `XSRF-TOKEN` y lo envía en `X-XSRF-TOKEN`.

## 4. Caja negra (Pest con datasets, CN-xx)

```powershell
$env:BLACKBOX_LOG = "$env:TEMP\bb.jsonl"; Remove-Item $env:BLACKBOX_LOG -ErrorAction SilentlyContinue
php vendor/bin/pest tests/Feature/BlackBox --log-junit=docs/pruebas/junit-blackbox.xml
php docs/pruebas/scripts/blackbox-summary.php $env:BLACKBOX_LOG   # → docs/pruebas/caja-negra.json (casos + resumen por módulo)
Remove-Item Env:BLACKBOX_LOG
```

Sin `BLACKBOX_LOG` las pruebas corren igual y no escriben el registro. `tests/Feature/BlackBox/` tiene un archivo por pantalla; `tests/Helpers/blackbox.php` los ayudantes.
CN-78 y CN-80 documentan comportamiento donde no hay regla (OBS-01/OBS-02).

## 5. Carga y estrés (Apache JMeter)

Requiere `.tools/jdk` y `.tools/jmeter` (JMeter 5.6.3; se lanza el JAR con `java` porque `jmeter.bat` no reconoce un JDK cuya ruta contiene «+»).

```powershell
npm run e2e:env; npm run e2e:seed; npm run perf:seed
# Los tres escenarios (normal 200 / pico 300 / estrés 500 hilos, ramp-up 30 s) contra UN servidor; resultados separados:
powershell -File tests/performance/scripts/run-all.ps1 -Server nginx   # nginx + 8 php-cgi
powershell -File tests/performance/scripts/run-all.ps1 -Server serve   # php artisan serve (monohilo)
# Cargas menores para ubicar dónde empieza la degradación (25, 50, 100 hilos; solo nginx):
powershell -File tests/performance/scripts/run-exploratorio.ps1
node tests/performance/scripts/summarize-jtl.mjs                        # → docs/pruebas/carga.json
```

Comando equivalente de un escenario (el que ejecuta `jmeter.ps1`), con el servidor ya levantado:

```powershell
java -jar .tools\jmeter\apache-jmeter-5.6.3\bin\ApacheJMeter.jar -n -t tests/performance/sigs.jmx -l docs/pruebas/carga/nginx-normal/jmeter.jtl -e -o docs/pruebas/carga/nginx-normal/report -Jthreads=200 -Jramp=30 -Jloops=5 -Jthink=1000 -Jport=8765
```

Cada ejecución deja `docs/pruebas/carga/<servidor>-<escenario>/jmeter.jtl` y `report/index.html` (en lugar de un único `jmeter.jtl`, para **no mezclar** los dos servidores ni los escenarios).
Plan: cada hilo toma su cuenta de `tests/performance/users.csv`, abre `/login` (extrae `XSRF-TOKEN` con regex), inicia sesión una vez y repite 5 veces `GET /dashboard`, `/my-line`, `/my-account` con 1 s de pausa. SLA: promedio < 500 ms y error < 1 %.

## 6. Verificación de normativa (ISO/IEC 27001, OWASP)

```powershell
powershell -File tests/performance/scripts/server.ps1 start -Workers 8 -Port 8765
node docs/pruebas/scripts/normativa-http.mjs      # RBAC, /register, bloqueo de login, CSRF, logout, usuario inactivo, SQLi, XSS, cabeceras → normativa-http.json
powershell -File tests/performance/scripts/server.ps1 stop
php docs/pruebas/scripts/normativa-db.php         # hashes, únicos y FK (violaciones revertidas), auditoría, respaldo, configuración → normativa-db.json
# Contra otro servidor (p. ej. el de despliegue):  $env:BASE_URL = 'https://tu-dominio'; node docs/pruebas/scripts/normativa-http.mjs
```

El resultado «Sí / No / Parcial» por control está en `resultados.json › normativa`. `normativa-http.mjs` crea una parada de prueba con `<script>` en el nombre
en la base e2e y desactiva/reactiva a `load497@load.test`; `normativa-db.php` se niega a correr si la base no es la e2e.

## Regenerar `resultados.json`

```powershell
node docs/pruebas/scripts/build-resultados.mjs
```

Las cifras salen de los reportes originales; el script no inventa ni redondea resultados.

## Archivos

| Archivo | Contenido |
|---|---|
| `resultados.json`, `incidencias.md` | Entregables de síntesis |
| `clover-unit.xml`, `cobertura-unit.json`, `junit-unit.xml`, `junit-all.xml` | Bloque 1 (la cobertura es de `tests/Unit`) |
| `cypress/` | Bloque 2: capturas, videos, JSON por spec, Excel descargado |
| `newman.json` (sin cuerpos), `newman-resumen.json` | Bloque 3 |
| `junit-blackbox.xml`, `caja-negra.json` | Bloque 4 |
| `carga/<servidor>-<escenario>/`, `carga.json` | Bloque 5 |
| `normativa-http.json`, `normativa-db.json` | Bloque 6 |
