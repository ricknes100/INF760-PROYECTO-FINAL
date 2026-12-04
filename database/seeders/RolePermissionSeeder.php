<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Módulos que siguen el esquema view/create/edit/delete.
     */
    private const CRUD_MODULES = [
        'users', 'members', 'vehicles', 'lines', 'stops',
        'charges', 'payments', 'minutes', 'segments',
    ];

    /**
     * Permisos fuera del esquema CRUD.
     *  - reports.view:    informes (solo la Directiva/gerente).
     *  - account.view:    el afiliado ve su propio estado de cuenta.
     *  - assignment.view: el afiliado ve su propia línea asignada.
     *  - assignments.view: secretario/admin ven la asignación del día y el historial.
     *  - assignments.edit: solo el admin regenera la asignación de un día.
     */
    private const EXTRA_PERMISSIONS = [
        'reports.view',
        'account.view',
        'assignment.view',
        'assignments.view',
        'assignments.edit',
    ];

    /**
     * Permisos que el Administrador NO tiene: son del afiliado (su cuenta y su línea) y de la
     * Directiva (informes). El admin recibe TODOS los demás, también los que se agreguen después.
     */
    public const ADMIN_EXCLUDED = ['account.view', 'assignment.view', 'reports.view'];

    /**
     * Idempotente: se ejecuta también en cada despliegue
     * (`php artisan db:seed --class=RolePermissionSeeder --force`). Los usuarios de demostración
     * solo se crean fuera de producción.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // --- PERMISOS ---
        $permissions = collect(self::CRUD_MODULES)
            ->flatMap(fn ($module) => array_map(
                fn ($action) => "$module.$action",
                ['view', 'create', 'edit', 'delete']
            ))
            ->merge(self::EXTRA_PERMISSIONS);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // --- ROLES (syncPermissions deja la matriz exacta y es idempotente) ---

        // Administrador: todo, incluida la gestión de usuarios, MENOS lo de ADMIN_EXCLUDED.
        Role::firstOrCreate(['name' => 'admin'])
            ->syncPermissions(Permission::whereNotIn('name', self::ADMIN_EXCLUDED)->get());

        // Directiva/Gerente: solo Principal, Actas (CRUD) e Informes; sin acceso a afiliados, líneas,
        // paradas, cobros, pagos, asignaciones ni usuarios.
        Role::firstOrCreate(['name' => 'manager'])->syncPermissions([
            'minutes.view', 'minutes.create', 'minutes.edit', 'minutes.delete',
            'reports.view',
        ]);

        // Secretario: afiliados y vehículos (crear/editar), cobros y pagos
        // (registrar, recibos), líneas, paradas y tramos (solo ver).
        Role::firstOrCreate(['name' => 'secretary'])->syncPermissions([
            'members.view', 'members.create', 'members.edit',
            'vehicles.view', 'vehicles.create', 'vehicles.edit',
            'charges.view', 'charges.create', 'charges.edit',
            'payments.view', 'payments.create',
            'lines.view', 'stops.view', 'segments.view',
            'assignments.view',
        ]);

        // Afiliado: solo su estado de cuenta y su línea asignada.
        Role::firstOrCreate(['name' => 'member'])->syncPermissions([
            'account.view',
            'assignment.view',
        ]);

        // Que los cambios de permisos se apliquen de inmediato (caché de Spatie).
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // --- USUARIOS DE DEMOSTRACIÓN (nunca en producción) ---
        if (app()->isProduction()) {
            return;
        }

        $demoUsers = [
            ['admin@sindicato.com',      'Administrador', 'admin123',      'admin'],
            ['gerente@sindicato.com',    'Gerente',       'gerente123',    'manager'],
            ['secretario@sindicato.com', 'Secretario',    'secretario123', 'secretary'],
            ['afiliado@sindicato.com',   'Afiliado',      'afiliado123',   'member'],
        ];

        foreach ($demoUsers as [$email, $name, $password, $role]) {
            User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make($password)]
            )->syncRoles($role);
        }
    }
}
