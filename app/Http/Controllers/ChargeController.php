<?php

namespace App\Http\Controllers;

use App\Models\Charge;
use App\Models\Member;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ChargeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        /*$charges = Charge::withCount('payments')
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();*/
        $charges = Charge::all();
        return Inertia::render('Charges/Index',compact('charges'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'        => 'required|string',
            'description' => 'nullable|string',
            'amount'      => 'required|numeric',
        ]);

        DB::transaction(function () use ($validated) {

            $charge = Charge::create($validated);
            
            $activeMembers = Member::where('status', 'activo')->get();

            $payments = $activeMembers->map(fn($member) => [
                'member_id'      => $member->id,
                'charge_id'      => $charge->id,
                'amount'         => $charge->amount,
                'payment_method' => 'efectivo',   // valor por defecto
                'date'           => now()->toDateString(),
                'observation'    => null,
                'status'         => 'pendiente',
                'created_at'     => now(),
                'updated_at'     => now(),
            ])->toArray();

            // Insert masivo para no hacer N queries individuales
            Payment::insert($payments);
        });

        return redirect()
            ->route('charges.index')
            ->with('success', 'Cobro registrado y pagos generados para todos los afiliados activos.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Charge $charge)
    {
        $validated = $request->validate([
            'name'        => 'required|string',
            'description' => 'nullable|string',
            'amount'      => 'required|numeric',
        ]);

        // Si el monto cambia, actualizar solo los payments pendientes
        DB::transaction(function () use ($charge, $validated) {

            $oldAmount = $charge->amount;

            $charge->update($validated);

            if ($oldAmount != $validated['amount']) {
                $charge->payments()
                    ->where('status', 'pendiente')
                    ->update(['amount' => $validated['amount']]);
            }

        });

        return redirect()
            ->route('charges.index')
            ->with('success', 'Cobro actualizado correctamente.');
    }

    public function getPayments(Charge $charge)
{
    // Eager load para traer el miembro y los datos de la persona asociada
    $payments = $charge->payments()
        ->with(['member.person'])
        ->withSum('transactions as paid_amount', 'amount')
        ->get();

    return response()->json($payments);
}
}
