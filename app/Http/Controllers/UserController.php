<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Avatars;
use App\Support\UserGuards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestión de usuarios (solo admin). Cada ruta lleva su middleware permission:users.* y aquí se repite
 * con can() como segunda barrera (sin policies: el Gate::before de Spatie trata toda habilidad como
 * un permiso). Las contraseñas nunca se guardan en claro ni se escriben en logs; una contraseña
 * generada por el sistema se muestra UNA sola vez (flash de sesión que solo lee users.index).
 */
class UserController extends Controller
{
    /** Roles que se pueden asignar desde aquí: "member" nace al registrar un afiliado. */
    public const ASSIGNABLE_ROLES = ['admin', 'manager', 'secretary'];

    public const ROLE_LABELS = [
        'admin' => 'Administrador', 'manager' => 'Gerente (Directiva)', 'secretary' => 'Secretario', 'member' => 'Afiliado',
    ];

    /** Módulo de un permiso (la parte antes del punto) => etiqueta, en el orden en que se muestran. */
    private const MODULE_LABELS = [
        'users' => 'Usuarios', 'members' => 'Afiliados', 'vehicles' => 'Vehículos', 'lines' => 'Líneas',
        'stops' => 'Paradas', 'charges' => 'Cobros', 'payments' => 'Pagos', 'minutes' => 'Actas',
        'assignments' => 'Asignaciones', 'reports' => 'Informes', 'account' => 'Mi estado de cuenta', 'assignment' => 'Mi línea asignada',
    ];

    private const ACTION_LABELS = ['view' => 'Ver', 'create' => 'Crear', 'edit' => 'Editar', 'delete' => 'Eliminar'];

    public function index(Request $request): Response
    {
        $this->authorizeAction($request, 'users.view');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in([...self::ASSIGNABLE_ROLES, 'member'])],
            'status' => ['nullable', Rule::in(['activo', 'inactivo'])],
        ], [
            'role.in' => 'El rol no es válido.',
            'status.in' => 'El estado debe ser activo o inactivo.',
        ]);

        $q = trim($filters['q'] ?? '');

        $users = User::query()
            // Sin N+1: roles y, para el avatar, el afiliado con la columna de la foto (la ruta interna no se envía).
            ->with(['roles:id,name', 'member:id,user_id,person_id', 'member.person:ci,photo'])
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%';
                $query->where(fn ($w) => $w
                    ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$like]));
            })
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->role($role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('active', $status === 'activo'))
            ->orderBy('name')->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $u) => $this->row($u, $request->user()));

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => ['q' => $q, 'role' => $filters['role'] ?? '', 'status' => $filters['status'] ?? ''],
            'assignableRoles' => self::ASSIGNABLE_ROLES,
            'roles' => [...self::ASSIGNABLE_ROLES, 'member'],
            // Contraseña generada por el sistema: se lee del flash, así se muestra una sola vez.
            'initialPassword' => $request->session()->get('initial_password'),
        ]);
    }

    /** Información de un usuario (JSON para el modal "Ver"). Nunca incluye contraseña, hash, tokens ni la ruta de la foto. */
    public function show(Request $request, User $user): JsonResponse
    {
        $this->authorizeAction($request, 'users.view');

        $viewer = $request->user();
        $user->load(['roles.permissions', 'member.person', 'member.license']);
        $role = $user->roles->first();

        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role?->name,
            'role_label' => $role ? (self::ROLE_LABELS[$role->name] ?? $role->name) : null,
            'active' => (bool) $user->active,
            'must_change_password' => (bool) $user->must_change_password,
            'last_login_at' => $user->last_login_at?->format('Y-m-d H:i'),
            'created_at' => $user->created_at?->format('Y-m-d H:i'),
            'avatar_url' => Avatars::urlFor($user, $viewer),
            'permissions' => $this->groupedPermissions($role?->permissions ?? collect()),
            'member' => null,
        ];

        // Los datos de afiliado solo los ve quien tiene members.view.
        if ($user->member && $viewer->can('members.view')) {
            $member = $user->member;
            $data['member'] = [
                'ci' => $member->person_id,
                'full_name' => $member->person?->full_name,
                'phone' => $member->person?->phone,
                'status' => $member->status,
                'affiliation_date' => $member->affiliation_date?->toDateString(),
                'license_number' => $member->license?->license_number,
                'license_expiration' => $member->license?->expiration_date?->toDateString(),
                'vehicles_count' => $member->vehicles()->count(),
            ];
        }

        return response()->json($data);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAction($request, 'users.create');

        $this->normalizeEmail($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(self::ASSIGNABLE_ROLES)],
            'generate' => ['sometimes', 'boolean'],
            'password' => $this->passwordRules($request),
        ], $this->messages());

        $generated = $request->boolean('generate');
        $password = $this->resolvePassword($generated, $data['password'] ?? null);

        $user = DB::transaction(function () use ($data, $password) {
            $user = User::create([
                'name' => trim($data['name']),
                'email' => Str::lower(trim($data['email'])),
                'password' => $password,   // el cast "hashed" del modelo la guarda con hash
                'active' => true,
                'must_change_password' => true,   // la contraseña inicial es temporal
            ]);
            $user->assignRole($data['role']);

            return $user;
        });

        $this->log($request, 'Usuario creado', $user, ['role' => $data['role'], 'password_generada' => $generated]);

        return redirect()->route('users.index')
            ->with('success', 'Usuario creado correctamente.')
            ->with('initial_password', $generated ? ['name' => $user->name, 'email' => $user->email, 'password' => $password] : null);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAction($request, 'users.edit');

        $isMember = $user->hasRole('member');

        $this->normalizeEmail($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => [$isMember ? 'nullable' : 'required', Rule::in(self::ASSIGNABLE_ROLES)],
        ], $this->messages());

        // El rol de un afiliado nace al registrarlo y no se cambia desde aquí.
        if ($isMember && ! empty($data['role'])) {
            return back()->withErrors(['role' => 'El rol de un afiliado no se puede cambiar.']);
        }

        $oldRole = $user->getRoleNames()->first();
        $newRole = $isMember ? 'member' : $data['role'];

        if ($newRole !== $oldRole && $user->hasRole('admin')) {
            if ($request->user()->is($user)) {
                return back()->withErrors(['role' => UserGuards::SELF_ROLE]);
            }
            if (UserGuards::isLastActiveAdmin($user)) {
                return back()->withErrors(['role' => UserGuards::LAST_ADMIN]);
            }
        }

        // Un afiliado conserva el nombre de su registro de persona (misma fórmula que en el alta).
        $name = trim($data['name']);
        if ($person = $user->member?->person) {
            $name = trim("{$person->name} {$person->first_surname}");
        }

        DB::transaction(function () use ($user, $name, $data, $newRole, $isMember) {
            $user->forceFill(['name' => $name, 'email' => Str::lower(trim($data['email']))])->save();

            if (! $isMember) {
                $user->syncRoles($newRole);
            }
        });

        $this->log($request, 'Usuario editado', $user);
        if (! $isMember && $newRole !== $oldRole) {
            $this->log($request, 'Rol de usuario cambiado', $user, ['rol_anterior' => $oldRole, 'rol_nuevo' => $newRole]);
        }

        return redirect()->route('users.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAction($request, 'users.edit');

        $data = $request->validate([
            'generate' => ['sometimes', 'boolean'],
            'password' => $this->passwordRules($request),
        ], $this->messages());

        $generated = $request->boolean('generate');
        $password = $this->resolvePassword($generated, $data['password'] ?? null);

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        // Se invalidan sus sesiones activas (si es el propio admin, se conserva la sesión actual).
        $this->forgetSessions($user, $request->user()->is($user) ? $request->session()->getId() : null);

        $this->log($request, 'Contraseña restablecida', $user, ['password_generada' => $generated]);

        return redirect()->route('users.index')
            ->with('success', 'Contraseña restablecida. El usuario deberá cambiarla al ingresar.')
            ->with('initial_password', $generated ? ['name' => $user->name, 'email' => $user->email, 'password' => $password] : null);
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAction($request, 'users.edit');

        if ($user->active) {
            if ($request->user()->is($user)) {
                return back()->withErrors(['user' => UserGuards::SELF_DEACTIVATE]);
            }
            if (UserGuards::isLastActiveAdmin($user)) {
                return back()->withErrors(['user' => UserGuards::LAST_ADMIN]);
            }
        }

        // Solo cambia la cuenta: el estado del afiliado (si lo es) no se toca.
        $user->forceFill(['active' => ! $user->active])->save();

        if (! $user->active) {
            $this->forgetSessions($user);
        }

        $this->log($request, $user->active ? 'Usuario activado' : 'Usuario desactivado', $user);

        return back()->with('success', $user->active ? 'Usuario activado.' : 'Usuario desactivado.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAction($request, 'users.delete');

        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => UserGuards::SELF_DELETE]);
        }

        if ($blocker = UserGuards::deletionBlocker($user)) {
            return back()->withErrors(['user' => $blocker]);
        }

        $context = ['target_id' => $user->id, 'target_email' => $user->email];

        DB::transaction(function () use ($user) {
            $this->forgetSessions($user);
            $user->delete();   // Spatie retira sus roles al eliminar
        });

        Log::info('Usuarios: usuario eliminado', ['actor_id' => $request->user()->id, 'actor_email' => $request->user()->email] + $context);

        return redirect()->route('users.index')->with('success', 'Usuario eliminado correctamente.');
    }

    // ------------------------------------------------------------------ utilidades

    /**
     * Permisos agrupados por módulo, con etiquetas en español: [['module', 'label', 'actions' => ['Ver', ...]]].
     *
     * @param  iterable<\Spatie\Permission\Models\Permission>  $permissions
     */
    private function groupedPermissions(iterable $permissions): array
    {
        $groups = [];
        foreach ($permissions as $permission) {
            [$module, $action] = array_pad(explode('.', $permission->name, 2), 2, 'view');
            $groups[$module][] = self::ACTION_LABELS[$action] ?? $action;
        }

        $result = [];
        foreach (array_merge(array_keys(self::MODULE_LABELS), array_diff(array_keys($groups), array_keys(self::MODULE_LABELS))) as $module) {
            if (isset($groups[$module])) {
                $actions = array_values(array_unique($groups[$module]));
                $order = array_flip(array_values(self::ACTION_LABELS));
                usort($actions, fn ($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));   // Ver, Crear, Editar, Eliminar
                $result[] = ['module' => $module, 'label' => self::MODULE_LABELS[$module] ?? $module, 'actions' => $actions];
            }
        }

        return $result;
    }

    private function authorizeAction(Request $request, string $permission): void
    {
        abort_unless($request->user()?->can($permission), 403);
    }

    /** Correo en minúsculas y sin espacios, antes de validar su unicidad. */
    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }

    /** Política de contraseñas iniciales: mínimo 10 caracteres, con letras y números. */
    public static function passwordRule(): Password
    {
        return Password::min(10)->letters()->numbers();
    }

    /** Con "Generar" no se exige escribirla; si no, es obligatoria y debe cumplir la política. */
    private function passwordRules(Request $request): array
    {
        return $request->boolean('generate') ? ['nullable'] : ['required', 'string', self::passwordRule()];
    }

    /** La contraseña escrita por el admin (ya validada), o una generada que cumple la política. */
    private function resolvePassword(bool $generated, ?string $typed): string
    {
        return $generated ? self::generatePassword() : (string) $typed;
    }

    /** 16 caracteres aleatorios con al menos una letra y un número. */
    public static function generatePassword(): string
    {
        do {
            $password = Str::password(16, true, true, true, false);
        } while (! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }

    /** Invalida las sesiones activas (driver "database"); $except conserva una sesión. */
    private function forgetSessions(User $user, ?string $except = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->delete();
    }

    private function log(Request $request, string $action, User $target, array $extra = []): void
    {
        // Nunca se registran contraseñas.
        Log::info("Usuarios: {$action}", [
            'actor_id' => $request->user()->id, 'actor_email' => $request->user()->email,
            'target_id' => $target->id, 'target_email' => $target->email,
        ] + $extra);
    }

    private function row(User $u, User $actor): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->roles->first()?->name,
            'active' => (bool) $u->active,
            'must_change_password' => (bool) $u->must_change_password,
            'last_login_at' => $u->last_login_at?->format('Y-m-d H:i'),
            'is_member' => $u->member !== null,
            'is_self' => $u->is($actor),
            // URL protegida de la foto del afiliado (o null: se muestra la silueta por defecto).
            'avatar_url' => Avatars::urlFor($u, $actor),
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Ingresa el nombre.',
            'name.max' => 'El nombre no debe superar los 255 caracteres.',
            'email.required' => 'Ingresa el correo electrónico.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.unique' => 'Ese correo ya está registrado.',
            'email.max' => 'El correo no debe superar los 255 caracteres.',
            'role.required' => 'Selecciona un rol.',
            'role.in' => 'El rol debe ser administrador, gerente o secretario (el rol de afiliado se asigna al registrar un afiliado).',
            'password.required' => 'Escribe una contraseña o usa «Generar».',
            'password.min' => 'La contraseña debe tener al menos 10 caracteres.',
            'password.letters' => 'La contraseña debe incluir letras.',
            'password.numbers' => 'La contraseña debe incluir números.',
            'password.string' => 'La contraseña no es válida.',
        ];
    }
}
