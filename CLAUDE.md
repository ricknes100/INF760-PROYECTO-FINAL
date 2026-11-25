# Sindicato 16 de Noviembre (Potosí) – Aplicación web

Laravel 13 + Inertia 2 + Vue 3 + Tailwind, Spatie Permission, Mapbox GL JS, Pest. Scrum.
Proyecto académico UATF (INF760). Idioma de la interfaz y mensajes: español.

## Roles (4): admin, manager (Directiva/Gerente), secretary (Secretario), member (Afiliado)
- admin: todo, incluida gestión de usuarios.
- manager: ve todo, gestiona actas, ve informes. NO edita cuotas ni afiliados.
- secretary: afiliados y vehículos (crear/editar), cobros y pagos (registrar, recibos), líneas y paradas (solo ver).
- member: solo ve su propio estado de cuenta y su línea asignada.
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