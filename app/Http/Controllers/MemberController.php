<?php

namespace App\Http\Controllers;

use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:members.view', only: ['index']),
            new Middleware('permission:members.create', only: ['store']),
            new Middleware('permission:members.edit', only: ['update']),
            new Middleware('permission:members.delete', only: ['destroy']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $members = Member::with(['person', 'license'])->paginate(10);

        return Inertia::render('Members/Index', compact('members'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // Campos de Person
            'ci' => 'required|integer|min:8|unique:people,ci',
            'name' => 'required|string|max:30',
            'first_surname' => 'required|string|max:30',
            'second_surname' => 'required|string|max:30',
            'phone' => 'required|integer|min:8',
            'photo' => 'nullable|image',

            'birth_date'       => 'required|date',
            'affiliation_date' => 'nullable|date',
            'status'           => 'required|in:activo,inactivo,suspendido',

            'license_number'  => 'required|integer|min:8|unique:licenses,license_number',
            'expiration_date' => 'nullable|date|required_with:license_number',
        ]);

        $person = Person::create([
            'ci'             => $request->ci,
            'name'           => $request->name,
            'first_surname'  => $request->first_surname,
            'second_surname' => $request->second_surname,
            'phone'          => $request->phone
        ]);

        $licenseNumber = null;
        if ($request->filled('license_number')) {
            $license = License::create([
                'license_number'  => $request->license_number,
                'expiration_date' => $request->expiration_date,
            ]);
            $licenseNumber = $license->license_number;
        }

        Member::create([
            'person_id'        => $person->ci,
            'user_id'          => 1,
            'license_id'       => $licenseNumber,
            'birth_date'       => $request->birth_date,
            'affiliation_date' => $person->created_at,
            'status'           => $request->status,
        ]);

        return redirect()
            ->route('members.index')
            ->with('success', 'Afiliado registrado correctamente.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Member $member)
    {
       
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Member $member)
    {
       
    }
}
