import axios from 'axios';

// Regla "el trazo pasa por todas las paradas, en orden".
// MISMO ALGORITMO que app/Support/RouteCoverage.php: si cambias uno, cambia el otro.
// La tolerancia (metros) la define el servidor (RouteCoverage::TOLERANCE_M).

function projector(path) {
    const k = Math.cos((Number(path[0]?.lat ?? 0) * Math.PI) / 180) * 111320;

    return (lat, lng) => [Number(lng) * k, Number(lat) * 110540];
}

/** Distancia de p al tramo del segmento ab comprendido entre las fracciones `from` y 1: [distancia, t]. */
function toSegment(p, a, b, from = 0) {
    const dx = b[0] - a[0];
    const dy = b[1] - a[1];
    const length = dx * dx + dy * dy;
    let t = length > 0 ? ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / length : 0;
    t = Math.max(from, Math.min(1, t));

    return [Math.hypot(p[0] - a[0] - t * dx, p[1] - a[1] - t * dy), t];
}

// Recorre las paradas con un cursor (segmento + fracción). Un problema no mueve el cursor.
function walk(path, stops, toleranceM) {
    const project = projector(path);
    const points = path.map((p) => project(p.lat, p.lng));
    const segments = points.length - 1;
    let cursor = 0;
    let cursorT = 0;

    return stops.map((stop) => {
        const p = project(stop.latitude, stop.longitude);

        for (let i = cursor; i < segments; i++) {
            const [distance, t] = toSegment(p, points[i], points[i + 1], i === cursor ? cursorT : 0);
            if (distance <= toleranceM) {
                cursor = i;
                cursorT = t;

                return { ok: true, segment: i, points, p };
            }
        }

        let min = null;
        for (let i = 0; i < segments; i++) {
            const [distance] = toSegment(p, points[i], points[i + 1]);
            min = min === null ? distance : Math.min(min, distance);
        }

        return {
            ok: false,
            kind: min !== null && min <= toleranceM ? 'orden' : 'lejos',
            distance: min === null ? null : Math.round(min),
        };
    });
}

export function checkCoverage(path, stops, toleranceM) {
    const perStop = walk(path, stops, toleranceM).map(({ ok, kind, distance }) => (ok ? { ok } : { ok, kind, distance }));
    const problems = perStop.flatMap((r, i) => (r.ok ? [] : [{
        stop_id: stops[i].id, name: stops[i].name, kind: r.kind, distance_m: r.distance,
    }]));

    return { problems, perStop };
}

/**
 * Índice del vértice-ancla de cada parada (o null si no está cubierta): el vértice más cercano a la
 * parada entre los extremos del segmento coincidente y de los siguientes que sigan dentro de la tolerancia.
 */
export function anchorIndexes(path, stops, toleranceM) {
    return walk(path, stops, toleranceM).map(({ ok, segment, points, p }) => {
        if (!ok) return null;

        const gap = (i) => Math.hypot(points[i][0] - p[0], points[i][1] - p[1]);
        let best = gap(segment) <= gap(segment + 1) ? segment : segment + 1;
        for (let i = segment + 1; i < points.length - 1 && toSegment(p, points[i], points[i + 1])[0] <= toleranceM; i++) {
            if (gap(i + 1) < gap(best)) best = i + 1;
        }

        return best;
    });
}

export const stopPoint = (stop) => ({ lat: Number(stop.latitude), lng: Number(stop.longitude) });

// Tramos registrados por par de paradas (caché en memoria; se limpia al abrir el modal de línea).
const lookupCache = new Map();

export const clearLegCache = () => lookupCache.clear();

/** Candidatos para ir de una parada a otra: exactos primero, luego invertidos. [] si falla. */
export async function fetchCandidates(from, to) {
    const key = `${from.id}-${to.id}`;
    if (!lookupCache.has(key)) {
        lookupCache.set(key, axios.get(route('segments.lookup'), { params: { from: from.id, to: to.id } })
            .then(({ data }) => (Array.isArray(data) ? data : []))
            .catch(() => {
                lookupCache.delete(key);

                return [];
            }));
    }

    return lookupCache.get(key);
}

/** Puntos de un tramo con los extremos en las coordenadas actuales de las paradas (sin candidato: recta). */
export const legPoints = (from, to, candidate = null) => [
    stopPoint(from), ...(candidate ? candidate.points.slice(1, -1) : []), stopPoint(to),
];

/**
 * Tramo entre dos paradas consecutivas: el primer tramo registrado en ese mismo sentido, o la recta.
 * Los invertidos nunca se aplican solos (quedan como sugerencia en el editor).
 */
export async function buildLeg(from, to) {
    const exact = (await fetchCandidates(from, to)).find((c) => !c.reversed) ?? null;

    return {
        points: legPoints(from, to, exact),
        segment: exact ? { id: exact.id, reversed: false, name: exact.name } : null,
    };
}

/** Mensajes iguales a los del servidor (StoreLineRequest), en un solo texto de varias líneas. */
export function coverageMessage(problems, direction, toleranceM) {
    const label = direction === 'ida' ? 'la ida' : 'la vuelta';
    const lines = problems.slice(0, 3).map((p) => (p.kind === 'orden'
        ? `El trazo de ${label} pasa por «${p.name}» fuera de orden: debe recorrer las paradas en el orden indicado.`
        : `El trazo de ${label} no pasa por la parada «${p.name}» (queda a ${p.distance_m} m del trazo; máximo ${toleranceM} m).`));
    if (problems.length > 3) lines.push(`… y ${problems.length - 3} más.`);

    return lines.join('\n');
}
