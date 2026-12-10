import { anchorIndexes, buildLeg, stopPoint } from './useRouteCoverage';

const ids = (stops) => stops.map((s) => s.id).join();

/**
 * Arma el trazo para la nueva lista de paradas y solo entonces aplica paradas, trazo y vínculos.
 * Los pares que ya eran consecutivos conservan su geometría y su vínculo (salvo `fromScratch`);
 * los demás salen de un tramo registrado.
 *
 * @returns {missing: [{from, to}]} si algún par no tiene tramo (no cambia nada);
 *          {applied: [{name, from, to, reversed}]} si se aplicó; null si las paradas cambiaron entretanto.
 */
export async function rebuildRoute(dir, nextStops, toleranceM, fromScratch = false) {
    const previous = [...dir.stops];
    const base = fromScratch ? [] : previous;
    const oldPath = [...dir.path];
    const oldLinks = dir.segments ?? [];
    const anchors = anchorIndexes(oldPath, base, toleranceM);

    const legs = await Promise.all(nextStops.slice(1).map(async (to, i) => {
        const from = nextStops[i];
        const k = base.findIndex((s, j) => s.id === from.id && base[j + 1]?.id === to.id);
        const [a, b] = k < 0 ? [null, null] : [anchors[k], anchors[k + 1]];

        if (a !== null && b !== null && a < b) {
            const link = oldLinks.find((l) => l.order === k + 1);

            return { points: [stopPoint(from), ...oldPath.slice(a + 1, b), stopPoint(to)], link };
        }

        const leg = await buildLeg(from, to);

        return leg
            ? {
                points: leg.points,
                link: { segment_id: leg.segment.id, reversed: leg.segment.reversed },
                applied: { name: leg.segment.name, reversed: leg.segment.reversed, from: from.name, to: to.name },
            }
            : { missing: { from, to } };
    }));

    if (ids(dir.stops) !== ids(previous)) return null;

    const missing = legs.flatMap((leg) => (leg.missing ? [leg.missing] : []));
    if (missing.length) return { missing };

    dir.stops.splice(0, dir.stops.length, ...nextStops);
    dir.path = legs.flatMap((leg, i) => (i === 0 ? leg.points : leg.points.slice(1)));
    dir.segments = legs.flatMap((leg, i) => (leg.link
        ? [{ order: i + 1, segment_id: leg.link.segment_id, reversed: leg.link.reversed }]
        : []));

    return { applied: legs.flatMap((leg) => (leg.applied ? [leg.applied] : [])) };
}
