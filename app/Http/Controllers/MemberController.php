<?php

namespace App\Http\Controllers;

use App\Models\Member;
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
        $members = Member::with('person')->paginate(10);

        return Inertia::render('Members/Index', compact('members'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        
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
