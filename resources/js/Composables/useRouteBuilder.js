import { anchorIndexes, buildLeg, stopPoint } from './useRouteCoverage';

// Reconstrucciones en curso por sentido. Fuera del componente: las pestañas lo desmontan.
const pending = new WeakMap();

/**
 * Rehace el trazo de un sentido tras cambiar sus paradas. Reutiliza (con sus puntos manuales y su
 * vínculo) los tramos cuyos extremos ya eran consecutivos; los demás salen de buildLeg.
 *
 * Mientras se espera la consulta de tramos el trazo sigue siendo el anterior, así que una segunda
 * acción debe compararse con las paradas de ese trazo, no con las de la acción intermedia.
 *
 * @returns los tramos registrados que se aplicaron solos: [{ name, from, to }], o null si quedó obsoleta.
 */
export async function rebuildRoute(dir, previousStops, toleranceM, fromScratch = false) {
    const current = pending.get(dir);
    const base = fromScratch ? [] : (current?.base ?? previousStops);
    const run = (current?.run ?? 0) + 1;
    pending.set(dir, { run, base });

    const stops = [...dir.stops];
    const oldPath = [...dir.path];
    const oldLinks = dir.segments ?? [];
    const anchors = anchorIndexes(oldPath, base, toleranceM);

    const legs = await Promise.all(stops.slice(1).map(async (to, i) => {
        const from = stops[i];
        const k = base.findIndex((s, j) => s.id === from.id && base[j + 1]?.id === to.id);
        const [a, b] = k < 0 ? [null, null] : [anchors[k], anchors[k + 1]];

        if (a !== null && b !== null && a < b) {
            const link = oldLinks.find((l) => l.order === k + 1);

            return { points: [stopPoint(from), ...oldPath.slice(a + 1, b), stopPoint(to)], link };
        }

        const { points, segment } = await buildLeg(from, to);

        return {
            points,
            link: segment && { segment_id: segment.id, reversed: segment.reversed },
            applied: segment && { name: segment.name, from: from.name, to: to.name },
        };
    }));

    if (pending.get(dir)?.run !== run) return null;
    pending.delete(dir);

    dir.path = legs.flatMap((leg, i) => (i === 0 ? leg.points : leg.points.slice(1)));
    dir.segments = legs.flatMap((leg, i) => (leg.link
        ? [{ order: i + 1, segment_id: leg.link.segment_id, reversed: leg.link.reversed }]
        : []));

    return legs.flatMap((leg) => (leg.applied ? [leg.applied] : []));
}
