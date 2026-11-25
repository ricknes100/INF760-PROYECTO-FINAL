<?php

namespace App\Http\Controllers;

use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use App\Support\MemberFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Str;

class MemberController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:activo,inactivo,suspendido'],
        ]);

        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';

        $query = Member::query();

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->whereIn('id', $this->idsMatchingSearch(clone $query, $search));
        }

        $members = $query
            ->with([
                'person', 'license', 'user', 'vehicles',
                'documents' => fn ($q) => $q->latest('id'),
            ])
            ->withCount(['payments', 'lines'])
            ->orderByDesc('affiliation_date')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Members/Index', [
            'members' => $members,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    /**
     * Ids de afiliados cuyo nombre, apellidos o CI contienen TODAS las palabras
     * buscadas, sin distinguir mayúsculas ni tildes. Se normaliza en PHP para que
     * funcione igual en SQLite y PostgreSQL (sin unaccent ni funciones propias de un motor).
     *
     * @return array<int, int>
     */
    private function idsMatchingSearch($query, string $search): array
    {
        $tokens = preg_split('/\s+/', $this->normalize($search), -1, PREG_SPLIT_NO_EMPTY);

        return $query->with('person:ci,name,first_surname,second_surname')
            ->get(['id', 'person_id'])
            ->filter(function (Member $member) use ($tokens) {
                $person = $member->person;
                $haystack = $this->normalize(implode(' ', [
                    $person?->name, $person?->first_surname, $person?->second_surname, $person?->ci,
                ]));

                foreach ($tokens as $token) {
                    if (! str_contains($haystack, $token)) {
                        return false;
                    }
                }

                return true;
            })
            ->pluck('id')
            ->all();
    }

    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, MemberFiles $files): RedirectResponse
    {
        MemberFiles::failIfUploadRejected($request->file('photo'), 'photo', 'la foto', '2 MB');

        $request->validate([
            // Foto (JPG/PNG, máx. 2 MB; se guarda en el disco privado)
            'photo' => MemberFiles::photoRules(),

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
        ], MemberFiles::photoMessages());

        $photoPath = null;

        try {
            DB::transaction(function () use ($request, $files, &$photoPath) {

                // 1. Crear Person (con la ruta de la foto, nunca el archivo en la base de datos)
                if ($request->hasFile('photo')) {
                    $photoPath = $files->storePhoto($request->file('photo'));
                }

                $person = Person::create([
                    'ci'             => $request->ci,
                    'name'           => $request->name,
                    'first_surname'  => $request->first_surname,
                    'second_surname' => $request->second_surname,
                    'phone'          => $request->phone,
                    'photo'          => $photoPath,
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
        } catch (\Throwable $e) {
            $files->delete($photoPath);   // no dejar la foto suelta si falló el registro

            throw $e;
        }

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado registrado correctamente.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Member $member, MemberFiles $files)
    {
        MemberFiles::failIfUploadRejected($request->file('photo'), 'photo', 'la foto', '2 MB');

       $request->validate([
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255|unique:users,email,' . $member->user_id,
            'expiration_date' => 'nullable|date|after:today|required_with:' . ($member->license_id ? 'expiration_date' : ''),
            'photo' => MemberFiles::photoRules(),
            'remove_photo' => 'nullable|boolean',
        ], MemberFiles::photoMessages());

        $oldPhoto = $member->person->photo;
        $newPhoto = $oldPhoto;

        try {
            DB::transaction(function () use ($request, $member, $files, $oldPhoto, &$newPhoto) {

                // 0. Foto: reemplazar (archivo nuevo) o quitar; solo se guarda la ruta
                if ($request->hasFile('photo')) {
                    $newPhoto = $files->storePhoto($request->file('photo'));
                } elseif ($request->boolean('remove_photo')) {
                    $newPhoto = null;
                }

                // 1. Actualizar teléfono (y foto)
                $member->person->update([
                    'phone' => $request->phone,
                    'photo' => $newPhoto,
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
        } catch (\Throwable $e) {
            // Si falló, solo se descarta la foto nueva (la anterior sigue siendo la vigente).
            if ($newPhoto !== $oldPhoto) {
                $files->delete($newPhoto);
            }

            throw $e;
        }

        // Ya confirmado en la base de datos: se borra el archivo anterior del disco.
        if ($newPhoto !== $oldPhoto) {
            $files->delete($oldPhoto);
        }

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado actualizado correctamente.');
    }

    /**
     * Elimina un afiliado y los datos que dependen solo de él.
     *
     * Las claves foráneas con cascade van de people/users/licenses hacia members,
     * así que NO se puede borrar por ellas: se borra el afiliado primero y luego,
     * de forma explícita, lo que quede sin otro dueño. Con pagos registrados no se
     * elimina nada (el cascade de member_id los destruiría).
     */
    public function destroy(Member $member, MemberFiles $files): RedirectResponse
    {
        $member->loadMissing('person');
        $name = $member->person?->full_name ?? "#{$member->id}";

        // Archivos a borrar del disco, solo si la transacción se confirma.
        $filesToDelete = [];

        $payments = DB::transaction(function () use ($member, &$filesToDelete) {
            $payments = $member->payments()->count();
            if ($payments > 0) {
                return $payments;
            }

            $person = $member->person;
            $user = $member->user;
            $licenseId = $member->license_id;

            $filesToDelete = $member->documents()->pluck('path')->all();
            $member->documents()->delete();
            $member->vehicles()->delete();
            DB::table('line_member')->where('member_id', $member->id)->delete();
            $member->delete();

            // Licencia: solo si ningún otro afiliado la usa.
            if ($licenseId && ! Member::where('license_id', $licenseId)->exists()) {
                License::where('license_number', $licenseId)->delete();
            }

            // Usuario: solo si nadie más lo usa y es una cuenta exclusivamente de afiliado
            // (nunca se borra una cuenta admin/secretario/gerente enlazada por error).
            if ($user
                && ! Member::where('user_id', $user->id)->exists()
                && $user->roles()->where('name', '!=', 'member')->doesntExist()
            ) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->delete();
            }

            // Persona: solo si no está vinculada a otro afiliado.
            if ($person && ! Member::where('person_id', $person->ci)->exists()) {
                $filesToDelete[] = $person->photo;   // la foto se va con la persona
                $person->delete();
            }

            return 0;
        });

        if ($payments === 0) {
            $files->delete($filesToDelete);
            $files->deleteMemberDirectory($member->id);
        }

        if ($payments > 0) {
            return back()->withErrors([
                'member' => "No se puede eliminar a {$name}: tiene {$payments} "
                    .($payments === 1 ? 'pago registrado' : 'pagos registrados')
                    .'. Márcalo como inactivo para conservar su historial.',
            ]);
        }

        return redirect()
            ->route('members.index')
            ->with('success', "Afiliado {$name} eliminado correctamente.");
    }

    /** Marca al afiliado como inactivo (alternativa cuando no se puede eliminar). */
    public function deactivate(Member $member): RedirectResponse
    {
        $member->update(['status' => 'inactivo']);

        return back()->with('success', 'Afiliado marcado como inactivo.');
    }

    /** Vuelve a marcar como activo a un afiliado inactivo o suspendido. */
    public function activate(Member $member): RedirectResponse
    {
        $member->update(['status' => 'activo']);

        return back()->with('success', 'Afiliado marcado como activo.');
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
