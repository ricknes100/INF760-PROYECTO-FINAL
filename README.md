<p align="center"><img src="public/images/logo-sindicato.svg" width="140" alt="Sindicato 16 de Noviembre"></p>

# Taller de Desarrollo de Software
## Sindicato de Colectivos y Microbuses 16 de Noviembre

## Roles, permisos y despliegue

El Gerente (Directiva) solo accede a Principal, Actas e Informes. La matriz de permisos está en
`database/seeders/RolePermissionSeeder.php`. Cuando cambie (y en cada despliegue), aplícala tanto en
desarrollo como en producción; en una base existente los permisos sobrantes se retiran:

```bash
php artisan db:seed --class=RolePermissionSeeder --force
php artisan permission:cache-reset
```

En producción, antes ejecuta `php artisan migrate --force`.

