# Sindicato 16 de Noviembre (Potosí) – Aplicación web

Laravel 13 + Inertia 2 + Vue 3 + Tailwind, Spatie Permission, Mapbox GL JS, Pest. Scrum.
Proyecto académico UATF (INF760). Idioma de la interfaz y mensajes: español.

## Roles (4): admin, manager (Directiva/Gerente), secretary (Secretario), member (Afiliado)
- admin: todos los permisos EXCEPTO account.view, assignment.view y reports.view (RolePermissionSeeder::ADMIN_EXCLUDED): esos son del afiliado (su cuenta y su línea) y de la Directiva (informes). No ve informes ni el portal del afiliado; los permisos nuevos que se agreguen llegan solos al admin. Gestiona usuarios (users.*).
- manager (Directiva): ve pagos, paradas y líneas (solo lectura, incluido el reporte PDF de línea), gestiona actas y es el ÚNICO rol (junto a quien tenga reports.view) con informes y exportación a Excel. NO ve ni edita afiliados, cobros ni asignaciones, ni edita líneas ni paradas (permisos reales en RolePermissionSeeder).
- secretary: afiliados y vehículos (crear/editar), cobros y pagos (registrar, recibos), líneas y paradas (solo ver).
- member: solo ve su propio estado de cuenta y su línea asignada.
- Actas (minutes): solo para la Directiva (gerente/manager) y admin. El secretario y el afiliado NO las ven, listan ni descargan. Los archivos van en el disco privado (nunca en /storage público) y se sirven solo por rutas con permiso minutes.*.
Cada ruta debe protegerse con un permiso por acción (view/create/edit/delete), nunca con el de ver.

## Reglas del negocio
- La asignación de líneas es CÍCLICA y automática (comando programado diario), sin horarios ni solicitudes a la Directiva.
- Las actas las ve y gestiona solo la Directiva; las elabora el secretario de actas; se firman impresas y se archivan.
- Pagos en efectivo o transferencia; sin lista de morosos pública.
- Los afiliados se cargan desde el Excel actual (importación inicial).

## Nombres (código en inglés; la Actividad 7 usa español)
Persona=people, Afiliado=members, Licencia=licenses, Vehiculo=vehicles, Cobro=charges, Pago=payments,
Linea=lines, Ruta=routes, Parada=stops, RutaParada=route_stop, Asignacion=line_member,
Rol=Spatie roles. El código manda; el diagrama se actualizará al final.

## Convenciones
- Un commit por parte, mensajes en español. Pruebas con Pest para cada flujo crítico.
- No usar contraseñas de prueba en producción; /register debe estar deshabilitado.
- Ejecutar `php artisan test` antes de cada commit.
## Asignación de líneas, zona horaria y scheduler
- Una "línea" son dos filas de `lines` (ida y vuelta) enlazadas de forma cruzada por `lines.pair_id` (FK a sí misma, restrictOnDelete, índice único). `name` es el IDENTIFICADOR de ese sentido: igual en ambos ("J") o distinto ("X/B"). Para mostrar una línea se usa SIEMPRE `Line::label` (ninguna pantalla arma el suyo). Nunca se agrupa por nombre: se usa `pair()`/`counterpart()` y `Line::representatives()`. `pair_id` se escribe solo con `App\Support\LinePairing` y la app no puede quitarlo ni enlazar dos filas del mismo sentido. La asignación es de la línea COMPLETA: `line_member.line_id` guarda la fila "ida" como representante; las pantallas muestran siempre los dos sentidos. Color y estado se aplican a las dos filas.
- Regla 1:1: cada identificador pertenece a una sola línea (`App\Support\LineIdentifier`: formato de 1 a 10 LETRAS, sin números ni símbolos y sin la palabra "línea", guardado en mayúsculas; comparación sin mayúsculas, tildes ni espacios). Se valida en el request, se repite dentro de la transacción tras `LineIdentifier::lock()` y el guard del modelo `Line` impide mover un identificador a otra línea. Formulario/payload: `mode` = same (`name`) o different (`ida.name`, `vuelta.name`).
- `php artisan lines:pair [--dry-run] [--complete]`: enlaza las líneas existentes (la migración ya enlaza las seguras), reporta las sin pareja y con `--complete` crea la dirección faltante como copia invertida. Revisar su informe tras desplegar. Unión manual de filas sueltas: `lines:pair --ida=X --vuelta=B` (identificador o `#id`) o el botón "Unificar" de la pantalla (`POST /lines/pair`, lines.edit), ambos vía `App\Support\LineUnifier`. `php artisan lines:check` (solo lectura) verifica parejas, formato e identificadores repetidos.
- Buscador de líneas (`App\Support\LineSearch`): `q` busca SOLO identificadores (igual o prefijo; una palabra no continúa en otra: "A" no halla "ALTO"), ignora "línea"/"l."; las paradas se filtran con su propio filtro.
- Reporte PDF de línea: `GET /lines/{line}/report` (lines.view, `?download=1` descarga); el esquema del recorrido es un SVG propio (`App\Support\RouteDiagram`), sin mapas remotos. Listado de líneas: 12 por página con filtros q, status, stop, assigned y sort en la URL.
- Zona horaria: `APP_TIMEZONE=America/La_Paz` (el "hoy" de la app es el de Bolivia). Hora de la asignación: `ASSIGNMENT_TIME` (HH:MM, por defecto 00:05).
- El scheduler debe estar corriendo: en local `php artisan schedule:work`; en producción cron cada minuto `* * * * * cd /ruta && php artisan schedule:run >> /dev/null 2>&1`. Verificar con `php artisan schedule:list`.
- Respaldo: si no hay asignación aprobada de hoy, "Mi línea" y Asignaciones la generan (idempotente).

## Informes y dashboard
- Informes (pagos, afiliados, asignaciones) y su exportación a Excel (.xlsx): solo con reports.view (gerente y admin). Los saldos salen SIEMPRE de PaymentBalances (suma de payment_transactions); los totales se calculan en la base de datos.
- Todo texto exportado a Excel pasa por ExcelSafe (sin inyección de fórmulas).
- Dashboard (DashboardController): el servidor solo calcula y envía los bloques para los que el usuario tiene permiso; nunca datos de otro rol.

## Padrón: importación y cuentas de afiliados
- Importación desde Excel (.xlsx) con members.create (secretario y admin): todo o nada, se valida el archivo completo antes de escribir; un CI, placa, RUAT, licencia o correo existente es error (nunca se duplica ni sobrescribe). Plantilla descargable en Afiliados > Importar padrón; fixtures en tests/Fixtures (regenerar con `php tests/Fixtures/make-padron-fixtures.php`).
- Las reglas de validación de afiliado, licencia y vehículo viven en App\Support\MemberRules (formulario e importación); los máximos coinciden con el tamaño de las columnas.
- NO existen contraseñas fijas para afiliados: MemberAccounts::createUser crea una contraseña aleatoria que no se guarda ni se muestra; el afiliado la define con "Olvidé mi contraseña".

## Usuarios y despliegue
- Gestión de usuarios (users.*, solo admin): crear (roles admin, manager o secretary; "member" nace al registrar un afiliado), editar, restablecer contraseña, activar/desactivar y eliminar. La contraseña inicial (escrita o generada) es temporal: `must_change_password` obliga a cambiarla al ingresar (política: mínimo 10, letras y números, distinta de la temporal). Una contraseña generada se muestra UNA sola vez y nunca se guarda en claro ni en logs. Un usuario inactivo no inicia sesión y se desconecta en su siguiente solicitud (EnsureUserIsActive).
- Protecciones: nadie se elimina, desactiva ni se quita su rol admin a sí mismo; nunca se desactiva, elimina ni degrada al ÚLTIMO administrador activo; no se elimina a un usuario con afiliado o actividad registrada (se desactiva).
- Despliegue: el seeder de roles se ejecuta en CADA despliegue (idempotente; no crea usuarios demo en producción): `php artisan migrate --force && php artisan db:seed --class=RolePermissionSeeder --force && php artisan permission:cache-reset`. Así los cambios de permisos (p. ej. ADMIN_EXCLUDED) llegan a una base ya existente.
