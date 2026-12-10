import { ref } from 'vue';
import { fetchReachable } from './useRouteCoverage';

/** Paradas con un tramo (directo o invertido) en común con la seleccionada en el mapa. */
export function useStopLinks() {
    const highlightIds = ref(null);   // null: cargando o sin selección
    let token = 0;

    async function onSelect(id, stopLookup) {
        const mine = ++token;
        highlightIds.value = null;
        if (id == null) return;

        // Una petición fallida llega como [] (no se guarda en la caché).
        const ids = await fetchReachable(stopLookup(id) ?? { id });
        if (mine === token) highlightIds.value = ids.filter((x) => x !== id);
    }

    return { highlightIds, onSelect };
}
