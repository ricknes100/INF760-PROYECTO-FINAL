<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use App\Support\MemberAccounts;
use App\Support\MemberFiles;
use App\Support\MemberRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Str;

class MemberController extends Controller
{
    /** Tamaños de página permitidos en el listado; el primero es el predeterminado. */
    public const PER_PAGE_OPTIONS = [10, 25, 50];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:activo,inactivo,suspendido'],
        ]);

        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';
        // Un valor no permitido cae al predeterminado, sin error.
        $perPage = in_array($request->query('per_page'), array_map('strval', self::PER_PAGE_OPTIONS), true)
            ? (int) $request->query('per_page')
            : self::PER_PAGE_OPTIONS[0];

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
            ->orderByDesc('id')   // desempate: sin él un afiliado puede repetirse o saltarse entre páginas
            ->paginate($perPage)
            ->withQueryString();

        // Página fuera de rango (p. ej. se eliminó el último de la última página).
        if ($members->isEmpty() && $members->currentPage() > 1) {
            $request->session()->reflash();   // no perder el mensaje de la acción anterior

            return redirect()->route('members.index', array_filter([
                'search' => $search,
                'status' => $status,
                'per_page' => $perPage === self::PER_PAGE_OPTIONS[0] ? null : $perPage,
                'page' => $members->lastPage(),
            ]));
        }

        return Inertia::render('Members/Index', [
            'members' => $members,
            'filters' => ['search' => $search, 'status' => $status, 'per_page' => $perPage],
            'perPageOptions' => self::PER_PAGE_OPTIONS,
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

        foreach ((array) $request->file('documents', []) as $i => $item) {
            $file = is_array($item) ? ($item['file'] ?? null) : null;
            MemberFiles::failIfUploadRejected($file, "documents.$i.file", 'el documento '.((int) $i + 1), '5 MB');
        }

        $request->validate(
            [
                'photo' => MemberFiles::photoRules(),
                'documents' => ['nullable', 'array', 'max:'.MemberFiles::DOCUMENTS_MAX_COUNT],
                'documents.*.type' => ['required', Rule::in(Document::TYPES)],
                'documents.*.file' => MemberFiles::documentRules(),
            ] + MemberRules::form(),
            [
                'documents.max' => 'Máximo '.MemberFiles::DOCUMENTS_MAX_COUNT.' documentos por afiliado.',
                'documents.*.type.required' => 'Selecciona el tipo de documento.',
                'documents.*.type.in' => 'El tipo de documento no es válido.',
            ] + MemberFiles::documentMessages('documents.*.file') + MemberFiles::photoMessages() + MemberRules::messages(),
            MemberRules::attributes() + ['documents.*.file' => 'documento', 'documents.*.type' => 'tipo de documento']
        );

        $documents = $request->input('documents', []);
        $photoPath = null;
        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $files, $documents, &$photoPath, &$storedPaths) {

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

                // 2. Crear User para que el afiliado pueda iniciar sesión. La contraseña es aleatoria
                //    y no se guarda ni se muestra: el afiliado la define con "Olvidé mi contraseña".
                $user = MemberAccounts::createUser("{$person->name} {$person->first_surname}", $request->email);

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
                $member = Member::create([
                    'person_id'        => $person->ci,
                    'user_id'          => $user->id,
                    'license_id'       => $licenseNumber,
                    'birth_date'       => $request->birth_date,
                    'affiliation_date' => $request->affiliation_date,
                    'status'           => $request->status,
                ]);

                // 5. Documentos adjuntos (opcionales)
                foreach ($documents as $i => $document) {
                    $storedPaths[] = $files->storeDocument($member, $request->file("documents.$i.file"), $document['type'])->path;
                }
            });
        } catch (\Throwable $e) {
            // No dejar archivos sueltos si falló el registro.
            $files->delete($photoPath);
            $files->delete($storedPaths);

            throw $e;
        }

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado registrado correctamente.'
                .($storedPaths ? ' Documentos adjuntos: '.count($storedPaths).'.' : ''));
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

        return back()->with('success', 'Afiliado actualizado correctamente.');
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

        return back()->with('success', "Afiliado {$name} eliminado correctamente.");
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
        $validated = $request->validate(
            MemberRules::vehicle() + ['available' => 'boolean'],
            MemberRules::messages(),
            MemberRules::attributes()
        );

        DB::transaction(function () use ($member, $validated) {
            $isFirstVehicle = $member->vehicles()->doesntExist();

            $member->vehicles()->create($validated);

            if ($isFirstVehicle && $member->status !== 'activo') {
                $member->update(['status' => 'activo']);
            }
        });

        return back()->with('success', 'Vehículo registrado correctamente.');
    }
}
