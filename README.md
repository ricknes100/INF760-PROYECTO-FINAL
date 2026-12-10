<p align="center"><img src="public/images/logo-sindicato.svg" width="140" alt="Sindicato 16 de Noviembre"></p>

# Sindicato de Colectivos y Microbuses 16 de Noviembre – Potosí


## Sindicato 16 de Noviembre: asignación cíclica de líneas

La asignación de líneas es automática: `php artisan assignments:generate` asigna a cada afiliado activo
(con un vehículo disponible) la **línea completa** (ida y vuelta) siguiente a la que tuvo el día anterior.
Es idempotente: si el día ya tiene asignación, no duplica.

### Zona horaria y hora de ejecución

Variables de `.env` (ver `.env.example`):

| Variable | Valor por defecto | Descripción |
|---|---|---|
| `APP_TIMEZONE` | `America/La_Paz` | Zona horaria de la aplicación (UTC-4). Define el "hoy" de las asignaciones. |
| `ASSIGNMENT_TIME` | `00:05` | Hora diaria (HH:MM, en `APP_TIMEZONE`) a la que corre el comando. Si el formato es inválido se usa `00:05`. |

### Cómo se ejecuta el scheduler

- **Local (desarrollo):** deja corriendo en una terminal `php artisan schedule:work`.
- **Producción:** una sola entrada de cron que se ejecuta cada minuto:

```
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

Verifica la programación con `php artisan schedule:list` (debe aparecer `assignments:generate` a la hora configurada).

Respaldo: si el scheduler no corrió y alguien abre «Mi línea de hoy» o la pantalla de Asignaciones sin que exista
ninguna asignación aprobada de hoy, se genera automáticamente (queda registrada como automática).

## Roles, permisos y despliegue

El Gerente (Directiva) solo accede a Principal, Actas e Informes. La matriz de permisos está en
`database/seeders/RolePermissionSeeder.php`. Cuando cambie (y en cada despliegue), aplícala tanto en
desarrollo como en producción; en una base existente los permisos sobrantes se retiran:

```bash
php artisan db:seed --class=RolePermissionSeeder --force
php artisan permission:cache-reset
```

En producción, antes ejecuta `php artisan migrate --force`.

### Límites de subida (despliegue)

El alta de un afiliado puede enviar una foto (2 MB) y hasta 5 documentos (5 MB c/u): unos 27 MB. El servidor debe tener:

- PHP (`php.ini`): `upload_max_filesize >= 5M` (las actas necesitan `>= 10M`), `post_max_size >= 32M` y `max_file_uploads >= 6`.
- Nginx: `client_max_body_size 32m;`

Comprueba los valores con `php -i | findstr /i "post_max_size upload_max_filesize max_file_uploads"` (en Linux, `grep -E`).

## Tramos

Un **tramo** (menú «Tramos») es un camino registrado de una parada A a una parada B: `[A, puntos de paso, B]`.
Los extremos salen siempre de las coordenadas actuales de las paradas. Los puntos de paso (mínimo 3) se dibujan
con clics en el mapa y no son paradas. En el editor de líneas, al elegir A y luego B
se usa el tramo A→B registrado (el predeterminado primero); los de sentido contrario solo se ofrecen como sugerencia.

**Las líneas solo se trazan con tramos registrados** (no hay rectas ni trazos a mano): cada par de paradas
consecutivas de un sentido necesita un tramo, directo o invertido. Registra los tramos antes de crear la línea.
`php artisan lines:check-routes` informa los pares de líneas antiguas que aún no tienen tramo.

En los mapas, al seleccionar una parada se iluminan las que tienen tramo con ella. En Tramos, el origen y el
destino se muestran como pines (círculo verde y banderita roja), sin números.

**Las líneas guardan una copia del trazo:** editar o eliminar un tramo después no cambia ninguna línea ya guardada.
`route_segment` solo registra de qué tramo salió cada parte de la ruta.

Al actualizar una instalación existente:

```bash
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan permission:cache-reset
```

Para aprovechar trazos ya dibujados: `php artisan segments:extract --dry-run` (solo lista) y `php artisan segments:extract`.

## Datos de demostración del panel (solo desarrollo)

Para que los gráficos no estén vacíos al probar (requiere afiliados y líneas, p. ej. de `TestDataSeeder`):

```bash
php artisan db:seed --class=DemoDashboardSeeder
```

Solo corre en el entorno `local` y no forma parte de `DatabaseSeeder`. Se puede repetir: borra y recrea únicamente lo marcado como demo (avanza el correlativo de recibos).
