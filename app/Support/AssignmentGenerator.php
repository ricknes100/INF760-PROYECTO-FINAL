<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\Line;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asignación CÍCLICA de líneas a afiliados.
 *
 * - Una "línea" es el par de filas de `lines` enlazadas por pair_id (ida + vuelta). Se asigna la
 *   línea COMPLETA: en line_member se guarda el id de su fila "ida" como representante (si el grupo
 *   no tiene ida, la primera fila). Participa si al menos una de sus filas está activa.
 * - Elegibles: afiliados activos con al menos un vehículo disponible.
 * - Cada afiliado recibe UNA línea por día: la siguiente (en orden de representante) a la última
 *   que tuvo antes de esa fecha. Las asignaciones antiguas que apuntan a una fila "vuelta" se
 *   mapean a su pareja (pair_id), de modo que el ciclo continúa sin saltos.
 * - Idempotente: si la fecha ya tiene asignaciones aprobadas no las duplica (y un índice único
 *   parcial sobre (member_id, date) para las aprobadas lo garantiza en la base de datos).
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

    /**
     * Respaldo del scheduler: si hoy no hay ninguna asignación aprobada, genera la de hoy
     * (automática, idempotente). Nunca lanza excepciones: la página que lo usa no debe fallar.
     */
    public function ensureToday(): array
    {
        try {
            return $this->generate(today());
        } catch (\Throwable $e) {
            report($e);

            return ['created' => false, 'count' => 0];
        }
    }

    private function run(CarbonInterface $date, ?User $user, string $type): array
    {
        $day = $date->toDateString();

        try {
            return DB::transaction(fn () => $this->generateInTransaction($day, $user, $type));
        } catch (UniqueConstraintViolationException) {
            // Otra ejecución simultánea ya generó este día (el índice único parcial lo impidió).
            return ['created' => false, 'count' => 0];
        }
    }

    private function generateInTransaction(string $day, ?User $user, string $type): array
    {
        $approved = Assignment::where('date', $day)->where('status', 'aprobado');

        if ($type === 'automatica' && (clone $approved)->exists()) {
            return ['created' => false, 'count' => 0];
        }

        [$lineIds, $groupOf] = $this->lineGroups();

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

        $lastLineByMember = $this->lastLineByMember($day, $groupOf);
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

            // Con historial: siguiente a la última línea. Sin historial (o si esa línea
            // ya no participa): arranca según su posición en la lista.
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
    }

    /**
     * Agrupa las filas de `lines` por pareja (pair_id).
     *
     * @return array{0: array<int, int>, 1: array<int, int>}
     *   [representantes que participan, en orden estable; mapa de CUALQUIER fila => su representante]
     */
    public function lineGroups(): array
    {
        // Una línea = una fila y su pareja (pair_id); una fila sin pareja es su propia línea.
        /** @var Collection<int, Collection<int, Line>> $groups */
        $groups = Line::orderBy('id')->get(['id', 'name', 'direction', 'pair_id', 'active'])
            ->groupBy(fn (Line $l) => min($l->id, $l->pair_id ?? $l->id));

        $representatives = [];   // [rep_id => participa]
        $groupOf = [];

        foreach ($groups as $rows) {
            $rep = ($rows->firstWhere('direction', 'ida') ?? $rows->first())->id;

            foreach ($rows as $row) {
                $groupOf[$row->id] = $rep;
            }

            if ($rows->contains(fn ($r) => $r->active)) {
                $representatives[] = $rep;
            }
        }

        sort($representatives);

        return [array_values($representatives), $groupOf];
    }

    /**
     * Última línea (representante de su grupo) aprobada de cada afiliado anterior a $day:
     * [member_id => rep_line_id]. No reescribe el historial: solo lo interpreta por grupo.
     *
     * @param  array<int, int>  $groupOf
     */
    private function lastLineByMember(string $day, array $groupOf): array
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
            ->map(fn ($lineId) => $groupOf[$lineId] ?? $lineId)
            ->all();
    }
}
