<?php

namespace App\Support;

use App\Models\Line;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Enlace 1:1 entre la ida y la vuelta de una línea (lines.pair_id, cruzado).
 * Escribe con DB::table para no pasar por los guardas del modelo Line, que impiden
 * a la aplicación cambiar o quitar un pair_id ya puesto.
 */
class LinePairing
{
    /** Enlaza las dos filas entre sí (deben ser de sentidos opuestos). */
    public static function link(Line $a, Line $b): void
    {
        if ($a->id === $b->id || $a->direction === $b->direction) {
            throw new InvalidArgumentException('Una pareja necesita una ida y una vuelta.');
        }

        DB::transaction(function () use ($a, $b) {
            DB::table('lines')->where('id', $a->id)->update(['pair_id' => $b->id]);
            DB::table('lines')->where('id', $b->id)->update(['pair_id' => $a->id]);
        });

        $a->forceFill(['pair_id' => $b->id])->syncOriginal();
        $b->forceFill(['pair_id' => $a->id])->syncOriginal();
    }

    /**
     * Une por nombre las filas SIN pareja: grupos con exactamente una ida y una vuelta (idempotente).
     * Las parejas ya enlazadas no se tocan: sus identificadores pueden ser distintos (X/B).
     *
     * @return array{linked: string[], already: int, unpaired: array<int, array{name: string, direction: string}>,
     *               duplicates: string[], same_direction: string[]}
     */
    public static function backfill(bool $dry = false): array
    {
        $report = ['linked' => [], 'already' => 0, 'unpaired' => [], 'duplicates' => [], 'same_direction' => []];

        $all = DB::table('lines')->orderBy('id')->get(['id', 'name', 'direction', 'pair_id']);
        $byId = $all->keyBy('id');
        [$paired, $loose] = $all->partition(fn ($r) => $r->pair_id !== null && ($byId[$r->pair_id]->pair_id ?? null) === $r->id);

        $report['already'] = intdiv($paired->count(), 2);
        $used = $paired->map(fn ($r) => LineIdentifier::key($r->name))->flip();
        $groups = $loose->groupBy('name');

        DB::transaction(function () use ($groups, $used, $dry, &$report) {
            foreach ($groups as $name => $rows) {
                // El identificador ya es de otra línea: no se puede completar automáticamente.
                if ($used->has(LineIdentifier::key((string) $name))) {
                    $report['duplicates'][] = $name;
                    continue;
                }

                $ida = $rows->where('direction', 'ida');
                $vuelta = $rows->where('direction', 'vuelta');

                if ($ida->count() === 1 && $vuelta->count() === 1) {
                    $a = $ida->first();
                    $b = $vuelta->first();

                    $report['linked'][] = $name;
                    if (! $dry) {
                        DB::table('lines')->whereIn('id', [$a->id, $b->id])->update(['pair_id' => null]);
                        DB::table('lines')->where('id', $a->id)->update(['pair_id' => $b->id]);
                        DB::table('lines')->where('id', $b->id)->update(['pair_id' => $a->id]);
                    }
                } elseif ($rows->count() === 1) {
                    $report['unpaired'][] = ['name' => $name, 'direction' => $rows->first()->direction];
                } else {
                    $report['duplicates'][] = $name;
                }
            }
        });

        // Parejas ya enlazadas cuyas dos filas tienen el mismo sentido.
        $report['same_direction'] = DB::table('lines as a')
            ->join('lines as b', 'b.id', '=', 'a.pair_id')
            ->whereColumn('a.direction', 'b.direction')
            ->pluck('a.name')->unique()->values()->all();

        return $report;
    }
}
