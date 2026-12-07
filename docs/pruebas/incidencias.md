# Incidencias de la Actividad 10 (pruebas del sistema de información)

Regla de trabajo: **no se cambió el código de la aplicación para que una prueba pase**. Cada defecto queda aquí y se corrige en otra tarea.
Todas están en estado **Abierta** salvo que se indique lo contrario. Las cifras salen de los reportes originales de `docs/pruebas/`.

| ID | Severidad | Bloque | Resumen |
|---|---|---|---|
| INC-03 | **Alta** | Caja negra | `POST /charges` acepta monto 0, negativo, con 3 decimales, fuera de `decimal(8,2)` y concepto de 51 caracteres |
| INC-08 | **Alta** | Carga | nginx + 8 php-cgi no cumple el SLA desde 50 hilos; a 500 hilos rechaza el 10,45 % |
| INC-04 | Media | Caja negra / Normativa | El cambio voluntario de contraseña no aplica la política (acepta 8 letras sin números) |
| INC-05 | Media | API / Normativa | Sin cabeceras de seguridad (X-Frame-Options, CSP, X-Content-Type-Options, HSTS, Referrer-Policy, Permissions-Policy) |
| INC-07 | Media | API | Cabeceras de respuesta de 4,2 a 5,1 KB provocan 502 con los buffers FastCGI por defecto |
| INC-10 | Media | Normativa | Pista de auditoría incompleta: no se registra quién modificó afiliados, líneas, paradas, tramos ni cobros |
| INC-12 | Media | Normativa | No hay procedimiento de respaldo (ni tarea programada ni documentación) |
| INC-09 | Media (informativa) | Carga | `php artisan serve` (monohilo) colapsa desde 200 hilos: 82,7 % de errores |
| INC-11 | Baja | Normativa | Casi todas las llaves foráneas son `ON DELETE CASCADE` (arrastra pagos y recibos si se borra a nivel de base) |
| INC-13 | Baja | Normativa | Cookie de sesión sin `Secure`, sesión sin cifrar y expiración (120 min) no comprobada en la práctica |
| INC-14 | Baja | Normativa | `APP_DEBUG=true` por defecto en `.env.example`; despliegue real no verificado |
| INC-06 | Baja | Normativa | Se exponen versiones: `Server: nginx/1.31.10` y `X-Powered-By: PHP/8.5.13` |
| INC-01 | Baja | Unitarias | `AmountInWords` imprime «Menos cinco -25/100» en montos negativos con centavos |
| INC-02 | Baja | Unitarias | La unicidad del nombre de parada no ignora la Ñ en SQLite |
| OBS-01 | Informativa | Caja negra | Se acepta un afiliado menor de 18 años (no hay regla definida) |
| OBS-02 | Informativa | Caja negra | Se acepta una licencia ya vencida (no hay regla definida) |

---

## INC-03 · Cobros sin validación de monto ni de longitud — Alta
- **Dónde:** `ChargeController::store` valida solo `name: required|string` y `amount: required|numeric`.
- **Pasos:** como secretario, `POST /charges` con `{name: "Cuota", amount: "0"}` (CN-169), `"-10"` (CN-170), `"10.005"` (CN-176), `"1000000"` (CN-177) o un concepto de 51 caracteres (CN-175).
- **Esperado:** rechazo con error en `amount` (mayor que 0, máximo 2 decimales, ≤ 999 999,99 por la columna `decimal(8,2)`) y en `name` (máximo 50 por la columna `string(50)`).
- **Obtenido:** aceptado (HTTP 302 sin errores) en los 5 casos. Al crear el cobro se genera un pago pendiente por **cada afiliado activo**, así que un monto negativo o cero se propaga a todo el padrón. En MySQL estricto el exceso de longitud/rango sería un error 500.
- **Recomendación:** `amount: required|numeric|decimal:0,2|gt:0|max:999999.99` y `name: required|string|max:50` (idéntico en `update`).
- **Evidencia:** `docs/pruebas/caja-negra.json` (CN-169, 170, 175, 176, 177), `junit-blackbox.xml`.

## INC-08 · Capacidad insuficiente con nginx + php-cgi — Alta
- **Pasos:** `tests/performance/scripts/run-all.ps1 -Server nginx` y `run-exploratorio.ps1` (JMeter, ramp-up 30 s, 5 repeticiones de 3 páginas, pausa 1 s).
- **Esperado (SLA):** promedio < 500 ms y error < 1 %.
- **Obtenido:**

| Hilos | Peticiones | Promedio | p95 | Error | Rend. | SLA |
|---|---|---|---|---|---|---|
| 25 (explor.) | 425 | 290 ms | 624 ms | 0 % | 8,9/s | **Cumple** |
| 50 (explor.) | 850 | 1 598 ms | 5 556 ms | 0 % | 11,2/s | No |
| 100 (explor.) | 1 700 | 1 578 ms | 3 822 ms | 0 % | 24,9/s | No |
| 200 (normal) | 3 400 | 3 157 ms | 5 535 ms | 0 % | 35,3/s | No |
| 300 (pico) | 5 100 | 6 514 ms | 10 410 ms | 0 % | 33,1/s | No |
| 500 (estrés) | 8 500 | 11 704 ms | 19 375 ms | **10,45 %** (`SocketException`) | 34/s | No |

- **Lectura:** la degradación empieza entre 25 y 50 usuarios concurrentes; el rendimiento se estanca en ~35 req/s (cada página tarda ~230–300 ms incluso con poca carga) y empieza a rechazar conexiones a 500 hilos. Cuello de botella de CPU: servidor y JMeter comparten una máquina de 4 núcleos, y el login usa bcrypt de 12 rondas.
- **Salvedades:** hardware de portátil, SQLite y sesiones en archivo; no representan un servidor de producción dedicado. No se perfiló la aplicación, así que la causa exacta dentro de PHP (consultas, render de Inertia, OPcache) **no está verificada**.
- **Recomendación:** perfilar `/dashboard`, `/my-line` y `/my-account` (consultas N+1, `Inertia` props), usar MySQL/PostgreSQL y sesiones/caché en memoria, `php artisan optimize` (caché de rutas/config/vistas) y repetir la prueba en el servidor real.
- **Evidencia:** `docs/pruebas/carga/nginx-*/{jmeter.jtl,report}`, `carga.json`.

## INC-04 · Política de contraseña no aplicada en el cambio voluntario — Media
- **Pasos:** usuario con `must_change_password=false`, `PUT /password` con `abcdefgh` (CN-39).
- **Esperado:** rechazo (la política del proyecto es mínimo 10, letras y números).
- **Obtenido:** aceptado. `PasswordController` aplica `Password::min(10)->letters()->numbers()` solo al cambio forzado; el voluntario usa `Password::defaults()` (mínimo 8, sin complejidad) y `AppServiceProvider` no define `Password::defaults()`.
- **Recomendación:** definir `Password::defaults(fn () => Password::min(10)->letters()->numbers())` en `AppServiceProvider` y usarlo en ambos caminos.

## INC-05 · Sin cabeceras de seguridad — Media
- **Pasos:** `GET /login` (también `GET /dashboard` en Newman, API-49).
- **Esperado:** `X-Frame-Options`, `X-Content-Type-Options`, `Content-Security-Policy`, `Strict-Transport-Security` (con HTTPS), `Referrer-Policy`, `Permissions-Policy`.
- **Obtenido:** las seis **ausentes**. Solo las descargas de archivos (recibos, fotos, informes) llevan `X-Content-Type-Options: nosniff`.
- **Recomendación:** middleware global (o `add_header` en nginx) con `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, CSP compatible con Vite/Mapbox y HSTS en producción.

## INC-06 · Exposición de versiones — Baja
- **Obtenido:** `Server: nginx/1.31.10` y `X-Powered-By: PHP/8.5.13`.
- **Recomendación:** `server_tokens off;` en nginx y `expose_php=Off` en `php.ini`.

## INC-07 · Cabeceras de respuesta demasiado grandes — Media
- **Pasos:** `GET /members`, `/lines`, `/stops` con nginx + php-cgi y buffers FastCGI por defecto (Newman API-46…48).
- **Esperado:** cabeceras < 4 096 bytes.
- **Obtenido:** 5 105, 4 958 y 4 219 bytes; nginx respondía **502** («upstream sent too big header») hasta ampliar `fastcgi_buffer_size` en la configuración de prueba.
- **Causa:** **no investigada** (probablemente cabeceras `Link` de precarga de assets de Vite por `Vite::prefetch`; sin verificar).
- **Recomendación:** identificar qué cabecera crece y reducirla, o dimensionar `fastcgi_buffer_size 32k` en el despliegue.

## INC-09 · `php artisan serve` no sirve para carga — Media (informativa)
- **Obtenido:** monohilo en Windows. 200 hilos: 82,68 % de error (conexiones rechazadas y timeouts de 30 s); 300 hilos: 83,29 %; 500 hilos: 92,93 %. Sin errores de aplicación: son rechazos del servidor integrado.
- **Recomendación:** no usarlo fuera de desarrollo; el despliegue debe usar nginx/Apache con PHP-FPM.

## INC-10 · Pista de auditoría incompleta — Media
- **Obtenido:** sin paquete ni tabla de auditoría. Autoría solo en `payment_transactions.registered_by`, `assignment_generations.user_id` y `minutes.user_id`; 3 llamadas a `Log::` en toda la app, todas en `UserController`.
- **Esperado (ISO 27001 A.8.15):** saber quién creó, editó o eliminó afiliados, vehículos, líneas, paradas, tramos y cobros, y cuándo.
- **Recomendación:** `spatie/laravel-activitylog` u observadores de modelo con usuario, acción y valores anterior/nuevo.

## INC-11 · Llaves foráneas con `CASCADE` — Baja
- **Obtenido:** `members.person_id/user_id/license_id`, `payments.member_id/charge_id`, `vehicles.member_id` y `payment_transactions.payment_id` son `ON DELETE CASCADE` (borrar una persona dentro de una transacción fue aceptado y arrastra al afiliado). La aplicación lo compensa (`MemberController::destroy` rechaza borrar afiliados con pagos; no existe ruta para borrar cobros), por eso es defensa en profundidad y no un defecto explotable hoy.
- **Recomendación:** `restrictOnDelete` en las FK de datos financieros.

## INC-12 · Sin procedimiento de respaldo — Media
- **Obtenido:** existe una copia manual (`database/backups/database-20261202-235252.sqlite`, ignorada por git). No hay paquete de respaldo, comando, tarea programada ni procedimiento en el README (la palabra «Respaldo» del README trata de la asignación de líneas, no de la base).
- **Recomendación:** tarea programada diaria (`sqlite3 .backup` o `spatie/laravel-backup`), copia fuera del servidor, retención y prueba de restauración documentadas.

## INC-13 · Cookies y expiración de sesión — Baja
- **Obtenido:** `sindicato-e2e-session` con `HttpOnly` y `SameSite=Lax` (bien), pero sin `Secure` (la prueba fue por HTTP; `SESSION_SECURE_COOKIE` no está definido), `SESSION_ENCRYPT=false` y vida de 120 min que **no se comprobó esperando** su expiración.
- **Recomendación:** `SESSION_SECURE_COOKIE=true` con HTTPS y verificar la expiración efectiva en el despliegue.

## INC-14 · Depuración y archivos sensibles en el despliegue — Baja
- **Obtenido:** el entorno de pruebas tiene `APP_DEBUG=false`, 404 sin traza y `/.env` = 403, `/.git/config` = 403 (reglas de **mi** nginx de prueba), pero `.env.example` trae `APP_DEBUG=true` y no se pudo comprobar el servidor de despliegue real.
- **Recomendación:** `APP_DEBUG=false` en producción, `root` apuntando a `public/` y bloqueo de archivos ocultos; repetir `docs/pruebas/scripts/normativa-http.mjs` contra la URL real (`BASE_URL=…`).

## INC-01 · `AmountInWords` con monto negativo y centavos — Baja
- **Pasos:** `AmountInWordsTest` («un monto negativo con centavos no muestra el signo en los centavos»): `AmountInWords::bolivianos(-5.25)`.
- **Esperado:** `Menos cinco 25/100 bolivianos`. **Obtenido:** `Menos cinco -25/100 bolivianos`.
- **Nota:** un recibo nunca debería tener monto negativo; con INC-03 corregido deja de alcanzarse.

## INC-02 · Unicidad de parada con la Ñ — Baja
- **Pasos:** `StopRulesTest` («la unicidad ignora mayúsculas también con la Ñ»): con la parada «Plaza Ñandú» creada, validar el nombre «plaza ñandú».
- **Esperado:** error en `name`. **Obtenido:** se acepta; `lower()` de SQLite no pliega la Ñ.
- **Recomendación:** normalizar con `Fold::name` también en la consulta de unicidad (o comparar en PHP).

## OBS-01 · Sin edad mínima de afiliación — Informativa
- `MemberRules` solo exige que `birth_date` sea una fecha: se acepta un afiliado de 17 años (CN-78). Si el estatuto exige mayoría de edad, falta la regla.

## OBS-02 · Licencia vencida aceptada — Informativa
- `expiration_date` solo debe ser fecha (CN-80: vencida ayer, aceptada). Si debe estar vigente al afiliar o asignar línea, falta la regla.

---

### Herramientas y alcances que no se ejecutaron o quedaron acotados
- **Cobertura de la suite completa (`clover.xml`):** no se midió. La cobertura de líneas y ramas se midió sobre `tests/Unit` (`clover-unit.xml`), que es donde se evalúan las clases críticas.
- **Laragon/Apache:** no usados; la configuración «cercana a producción» es nginx 1.31.10 + 8 php-cgi.
- **Entorno de despliegue real:** no disponible; `APP_DEBUG`, `.env` por HTTP y HTTPS/HSTS quedan «Parcial» (INC-13, INC-14).
- **Pruebas de mapa:** excluidas de Cypress (falta el token de Mapbox).
