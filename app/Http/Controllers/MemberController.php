<?php

namespace App\Http\Controllers;

use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Str;

class MemberController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:members.view', only: ['index']),
            new Middleware('permission:members.create', only: ['store']),
            new Middleware('permission:members.edit', only: ['update', 'addVehicle']),
            new Middleware('permission:members.delete', only: ['destroy']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $members = Member::with(['person', 'license', 'user', 'vehicles'])
            ->orderByDesc('affiliation_date')
            ->paginate(10);

        return Inertia::render('Members/Index', compact('members'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            // Person
            'ci'             => 'required|string|max:20|unique:people,ci',
            'name'           => 'required|string|max:30',
            'first_surname'  => 'required|string|max:30',
            'second_surname' => 'required|string|max:30',
            'phone'          => 'required|string|max:20',

            // User (para poder iniciar sesión)
            'email' => 'required|email|max:255|unique:users,email',

            // Member
            'birth_date'       => 'required|date',
            'affiliation_date' => 'required|date',
            'status'           => 'required|in:activo,inactivo,suspendido',

            // License
            'license_number'  => 'nullable|string|max:20|unique:licenses,license_number',
            'expiration_date' => 'nullable|date|required_with:license_number',
        ]);

        DB::transaction(function () use ($request) {

            // 1. Crear Person
            $person = Person::create([
                'ci'             => $request->ci,
                'name'           => $request->name,
                'first_surname'  => $request->first_surname,
                'second_surname' => $request->second_surname,
                'phone'          => $request->phone,
            ]);

            // 2. Crear User para que el afiliado pueda iniciar sesión
            $temporaryPassword = 'afiliado123';//Str::password(12);

            $user = User::create([
                'name'     => "{$person->name} {$person->first_surname}",
                'email'    => $request->email,
                'password' => Hash::make($temporaryPassword),
            ]);

            $user->assignRole('member');

            // TODO: enviar $temporaryPassword al correo del usuario
            // Notification / Mail para que pueda cambiarla en su primer login.

            // 3. Crear License si se envió
            $licenseNumber = null;
            if ($request->filled('license_number')) {
                $license = License::create([
                    'license_number'  => $request->license_number,
                    'expiration_date' => $request->expiration_date,
                ]);
                $licenseNumber = $license->license_number;
            }

            // 4. Crear Member
            Member::create([
                'person_id'        => $person->ci,
                'user_id'          => $user->id,
                'license_id'       => $licenseNumber,
                'birth_date'       => $request->birth_date,
                'affiliation_date' => $request->affiliation_date,
                'status'           => $request->status,
            ]);
        });

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado registrado correctamente.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Member $member)
    {
       $request->validate([
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255|unique:users,email,' . $member->user_id,
            'expiration_date' => 'nullable|date|after:today|required_with:' . ($member->license_id ? 'expiration_date' : ''),
        ]);

        DB::transaction(function () use ($request, $member) {

            // 1. Actualizar teléfono
            $member->person->update([
                'phone' => $request->phone,
            ]);

            // 2. Actualizar email del usuario asociado
            $member->user->update([
                'email' => $request->email,
            ]);

            // 3. Actualizar vencimiento de licencia (solo si ya existe una)
            if ($member->license && $request->filled('expiration_date')) {
                $member->license->update([
                    'expiration_date' => $request->expiration_date,
                ]);
            }
        });

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado actualizado correctamente.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Member $member)
    {
       $member->update(['status' => 'inactivo']);

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado desactivado correctamente.');
    }

    public function addVehicle(Request $request, Member $member): RedirectResponse
    {
       $validated = $request->validate([
            'plate'     => 'required|string|max:20|unique:vehicles,plate',
            'brand'     => 'required|string|max:50',
            'model'     => 'required|string|max:50',
            'ruat'      => 'required|string|max:50|unique:vehicles,ruat',
            'available' => 'boolean',
        ]);

        DB::transaction(function () use ($member, $validated) {
            $isFirstVehicle = $member->vehicles()->doesntExist();

            $member->vehicles()->create($validated);

            if ($isFirstVehicle && $member->status !== 'activo') {
                $member->update(['status' => 'activo']);
            }
        });

        return redirect()
            ->route('members.index')
            ->with('success', 'Vehículo registrado correctamente.');
    }
}
