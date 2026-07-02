<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // --- PERMISOS ---
        $permissions = [
            'users.view',
            'users.create',
            'users.edit',
            'users.delete',
            'members.view',
            'members.create',
            'members.edit',
            'members.delete',
            'lines.view',
            'lines.create',
            'lines.edit',
            'lines.delete',
            'charges.view',
            'charges.create',
            'charges.edit',
            'charges.delete',
            'stops.view',
            'stops.create',
            'stops.edit',
            'stops.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // --- ROLES ---
        // Admin: acceso total
        $admin = Role::firstOrCreate(['name' => 'admin']);
        $admin->givePermissionTo(Permission::all());

        // Manager: ver, crear y editar (sin eliminar ni gestionar usuarios)
        $manager = Role::firstOrCreate(['name' => 'manager']);
        $manager->givePermissionTo([
            'users.create'
        ]);

        $member = Role::firstOrCreate(['name' => 'member']);
        $member->givePermissionTo([
            'lines.view',
            'charges.view'
        ]);

        $adminUser = User::firstOrCreate(
            ['email' => 'admin@sindicato.com'],
            [
                'name'     => 'Administrador',
                'password' => Hash::make('admin123'),
            ]
        );
        $adminUser->assignRole('admin');

        $managerUser = User::firstOrCreate(
            ['email' => 'gerente@sindicato.com'],
            [
                'name'     => 'Gerente',
                'password' => Hash::make('gerente123'),
            ]
        );
        $managerUser->assignRole('manager');

        $memberUser = User::firstOrCreate(
            ['email' => 'afiliado@sindicato.com'],
            [
                'name'     => 'Afiliado',
                'password' => Hash::make('afiliado123'),
            ]
        );
        $memberUser->assignRole('member');
    }
}
