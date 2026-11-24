<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\Line;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Asignación CÍCLICA de líneas a afiliados.
 *
 * - Elegibles: afiliados activos con al menos un vehículo disponible.
 * - Cada afiliado recibe UNA línea por día: la siguiente (en orden de id) a la
 *   última que tuvo antes de esa fecha, de modo que el ciclo avanza una posición
 *   por día y continúa desde la última asignación (también tras días sin generar
 *   o un cambio de mes).
 * - Es idempotente: si la fecha ya tiene asignaciones aprobadas no las duplica.
 */
class AssignmentGenerator
{
    /**
     * Genera la asignación de $date. Devuelve ['created' => bool, 'count' => int].
     * 'created' es false si la fecha ya estaba generada o no hay con qué generar.
     */
    public function generate(CarbonInterface $date, ?User $user = null): array
    {
        return $this->run($date, $user, 'automatica');
    }

    /**
     * Regenera un día: cancela las asignaciones aprobadas de esa fecha (se
     * conservan como historial) y genera nuevas, registrando quién lo hizo.
     */
    public function regenerate(CarbonInterface $date, User $user): array
    {
        return $this->run($date, $user, 'regeneracion');
    }

    private function run(CarbonInterface $date, ?User $user, string $type): array
    {
        $day = $date->toDateString();

        return DB::transaction(function () use ($day, $user, $type) {
            $approved = Assignment::where('date', $day)->where('status', 'aprobado');

            if ($type === 'automatica' && (clone $approved)->exists()) {
                return ['created' => false, 'count' => 0];
            }

            $lineIds = Line::where('active', true)->orderBy('id')->pluck('id')->values()->all();
            $members = Member::where('status', 'activo')
                ->whereHas('vehicles', fn ($q) => $q->where('available', true))
                ->orderBy('id')
                ->pluck('id')
                ->values();

            // Sin líneas o sin afiliados elegibles no se toca nada (ni siquiera al regenerar).
            if (empty($lineIds) || $members->isEmpty()) {
                return ['created' => false, 'count' => 0];
            }

            if ($type === 'regeneracion') {
                $approved->update(['status' => 'cancelado']);
            }

            $lastLineByMember = $this->lastLineByMember($day);
            $total = count($lineIds);
            $now = now();

            $generation = AssignmentGeneration::create([
                'date' => $day,
                'user_id' => $user?->id,
                'type' => $type,
                'assigned_count' => $members->count(),
            ]);

            $rows = $members->map(function (int $memberId, int $position) use ($lineIds, $total, $lastLineByMember, $day, $generation, $now) {
                $lastIndex = isset($lastLineByMember[$memberId])
                    ? array_search($lastLineByMember[$memberId], $lineIds, true)
                    : false;

                // Con historial: siguiente a la última línea. Sin historial (o si esa
                // línea ya no está activa): arranca según su posición en la lista.
                $index = $lastIndex === false ? $position % $total : ($lastIndex + 1) % $total;

                return [
                    'line_id' => $lineIds[$index],
                    'member_id' => $memberId,
                    'date' => $day,
                    'status' => 'aprobado',
                    'generation_id' => $generation->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })->all();

            DB::table('line_member')->insert($rows);

            return ['created' => true, 'count' => count($rows)];
        });
    }

    /** Última línea aprobada de cada afiliado anterior a $day: [member_id => line_id]. */
    private function lastLineByMember(string $day): array
    {
        $latest = DB::table('line_member')
            ->where('status', 'aprobado')
            ->where('date', '<', $day)
            ->groupBy('member_id')
            ->selectRaw('member_id, max(date) as last_date');

        return DB::table('line_member as lm')
            ->joinSub($latest, 'l', fn ($join) => $join
                ->on('lm.member_id', '=', 'l.member_id')
                ->on('lm.date', '=', 'l.last_date'))
            ->where('lm.status', 'aprobado')
            ->orderBy('lm.id')
            ->pluck('lm.line_id', 'lm.member_id')
            ->all();
    }
}
