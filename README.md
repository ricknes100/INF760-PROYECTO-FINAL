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
