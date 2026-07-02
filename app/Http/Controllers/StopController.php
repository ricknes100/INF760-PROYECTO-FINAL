<?php

namespace App\Http\Controllers;

use App\Models\Stop;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StopController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $stops = Stop::all();
        return Inertia::render('Stops/Index', compact('stops'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:20|unique:stops,name',
            'latitude'  => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        Stop::create($validated);

        return redirect()
            ->route('stops.index')
            ->with('success', 'Parada registrada correctamente.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Stop $stop)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:20|unique:stops,name,' . $stop->id,
            'latitude'  => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $stop->update($validated);

        return redirect()
            ->route('stops.index')
            ->with('success', 'Parada actualizada correctamente.');
    }
}
