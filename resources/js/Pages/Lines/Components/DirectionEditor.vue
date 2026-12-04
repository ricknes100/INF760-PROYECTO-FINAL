<script setup>
import { ref, computed, watch } from 'vue';
import MapView from '@/Components/mapview/MapView.vue';
import { X } from '@boxicons/vue';
import { markerTheme } from '@/Composables/useContrast';
import { anchorIndexes, checkCoverage, fetchCandidates, legPoints } from '@/Composables/useRouteCoverage';
import { rebuildRoute } from '@/Composables/useRouteBuilder';

const props = defineProps({
    // Estado de un sentido, propiedad del formulario padre: { path: [{lat,lng}], stops: [{id,name,latitude,longitude,inBanner}] }
    dir: { type: Object, required: true },
    color: { type: String, required: true },          // con '#'
    availableStops: { type: Array, default: () => [] },
    errors: { type: Array, default: () => [] },       // mensajes de este sentido
    routeToleranceM: { type: Number, required: true },
});

const SIGN_STOPS = 5;

const search = ref('');
const localError = ref('');
const draggedIndex = ref(null);

// Paradas que aún no están en este sentido (buscador y puntos grises del mapa).
const unusedStops = computed(() => props.availableStops.filter(s => !props.dir.stops.some(x => x.id === s.id)));
const filteredStops = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return [];
    return unusedStops.value.filter(s => s.name.toLowerCase().includes(q)).slice(0, 5);
});

// --- Cobertura: ¿el trazo pasa por todas las paradas, en orden? ---
const coverage = computed(() => checkCoverage(props.dir.path, props.dir.stops, props.routeToleranceM));
const showCoverage = computed(() => props.dir.stops.length >= 2);
const coveredCount = computed(() => coverage.value.perStop.filter(r => r.ok).length);
const invalidStopIds = computed(() => (showCoverage.value ? coverage.value.problems.map(p => p.stop_id) : []));
const coverageLabel = (r) => (r.kind === 'orden' ? 'Fuera de orden' : r.distance === null ? 'Fuera del trazo' : `Fuera del trazo · ${r.distance} m`);

// --- Trazo derivado de las paradas (y de los tramos registrados) ---
const status = ref('');   // qué tramos se aplicaron solos en la última acción

async function rebuildPath(previousStops = [], fromScratch = false) {
    const applied = await rebuildRoute(props.dir, previousStops, props.routeToleranceM, fromScratch);
    if (applied) {
        status.value = applied.map(a => `Se usó el tramo «${a.name}» entre ${a.from} y ${a.to}.`).join('\n');
    }
}

function rebuildFromStops() {
    if (!window.confirm('¿Descartar el trazo actual y generarlo de nuevo desde las paradas (tramos registrados o rectas)?')) return;
    rebuildPath([], true);
}

// Candidatos de cada par de paradas consecutivas.
const candidates = ref({});
const pairKey = (i) => `${props.dir.stops[i].id}-${props.dir.stops[i + 1].id}`;

watch(() => props.dir.stops.map(s => s.id).join(), () => {
    props.dir.stops.slice(0, -1).forEach(async (from, i) => {
        const key = pairKey(i);
        const found = await fetchCandidates(from, props.dir.stops[i + 1]);
        candidates.value[key] = found;
    });
}, { immediate: true });

// Sin trazo no hay vínculos ("Limpiar").
watch(() => props.dir.path.length < 2, (empty) => {
    if (empty) props.dir.segments = [];
});

const anchors = computed(() => anchorIndexes(props.dir.path, props.dir.stops, props.routeToleranceM));
const samePoints = (a, b) => a.length === b.length
    && a.every((p, i) => Math.abs(p.lat - b[i].lat) < 1e-6 && Math.abs(p.lng - b[i].lng) < 1e-6);
const optionValue = (c) => `${c.id}:${c.reversed ? 1 : 0}`;

/** Selector de cada tramo: lo elegido se deduce del trazo; si no coincide con nada es "Personalizado". */
const legChoices = computed(() => props.dir.stops.slice(0, -1).map((from, i) => {
    const options = candidates.value[pairKey(i)] ?? [];
    const [a, b] = [anchors.value[i], anchors.value[i + 1]];
    if (!options.length || a === null || b === null || a >= b) return null;

    const inner = props.dir.path.slice(a + 1, b);
    const matches = (c) => samePoints(inner, c.points.slice(1, -1));
    const link = (props.dir.segments ?? []).find(l => l.order === i + 1);
    const linked = link && options.find(c => c.id === link.segment_id && c.reversed === link.reversed);
    const match = linked && matches(linked) ? linked : options.find(matches);

    return { options, value: match ? optionValue(match) : inner.length ? 'custom' : 'straight' };
}));

function chooseLeg(i, value) {
    const [a, b] = [anchors.value[i], anchors.value[i + 1]];
    const candidate = legChoices.value[i].options.find(c => optionValue(c) === value) ?? null;
    const leg = legPoints(props.dir.stops[i], props.dir.stops[i + 1], candidate);

    props.dir.path = [...props.dir.path.slice(0, a), ...leg, ...props.dir.path.slice(b + 1)];
    props.dir.segments = [
        ...(props.dir.segments ?? []).filter(l => l.order !== i + 1),
        ...(candidate ? [{ order: i + 1, segment_id: candidate.id, reversed: candidate.reversed }] : []),
    ].sort((x, y) => x.order - y.order);
    status.value = '';
}

const km = (value) => Number(value).toFixed(1).replace('.', ',');

// Cartel: exactamente 5 paradas si la ruta tiene 5 o más; si tiene menos, todas.
const required = computed(() => Math.min(SIGN_STOPS, props.dir.stops.length));
const signCount = computed(() => props.dir.stops.filter(s => s.inBanner).length);
const signOk = computed(() => props.dir.stops.length < 2 || signCount.value === required.value);

/** Por defecto: origen, destino y 3 intermedias repartidas (o todas si son 5 o menos). */
function applyDefaultSign() {
    const stops = props.dir.stops;
    const n = stops.length;
    const marked = new Set();

    if (n <= SIGN_STOPS) {
        stops.forEach((_, i) => marked.add(i));
    } else {
        marked.add(0);
        marked.add(n - 1);
        const slots = SIGN_STOPS - 2;   // intermedias: repartidas entre origen y destino
        for (let k = 1; k <= slots; k++) marked.add(Math.round((k * (n - 1)) / (slots + 1)));
    }
    stops.forEach((s, i) => { s.inBanner = marked.has(i); });
    localError.value = '';
}

// Mientras el usuario no toque el cartel a mano, se recalcula solo al cambiar las paradas.
const signTouched = ref(props.dir.stops.some(s => s.inBanner));

function stopsChanged() {
    if (!signTouched.value) applyDefaultSign();
}

/** Aplica un cambio a la lista de paradas y recalcula el trazo una sola vez. */
function changeStops(mutate) {
    const previous = [...props.dir.stops];
    mutate(props.dir.stops);
    stopsChanged();
    rebuildPath(previous);
}

function addStop(stop) {
    if (!stop || props.dir.stops.some(s => s.id === stop.id)) return;
    changeStops(stops => stops.push({ id: stop.id, name: stop.name, latitude: stop.latitude, longitude: stop.longitude, inBanner: false }));
    search.value = '';
}

const addStopById = (id) => addStop(props.availableStops.find(s => s.id === id));

function removeStop(index) {
    changeStops(stops => stops.splice(index, 1));
}

function move(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= props.dir.stops.length) return;
    changeStops(stops => stops.splice(target, 0, ...stops.splice(index, 1)));
}

function onDrop(target) {
    const from = draggedIndex.value;
    draggedIndex.value = null;
    if (from === null || from === target) return;
    changeStops(stops => stops.splice(target, 0, ...stops.splice(from, 1)));
}

function toggleSign(stop, event) {
    signTouched.value = true;
    if (event.target.checked && signCount.value > SIGN_STOPS) {
        stop.inBanner = false;
        localError.value = `No puedes seleccionar más de ${SIGN_STOPS} paradas para el cartel.`;
        return;
    }
    localError.value = '';
}

function resetSign() {
    signTouched.value = false;
    applyDefaultSign();
}
</script>

<template>
    <div class="flex max-lg:flex-col gap-6 h-full">
        <div class="flex flex-1 flex-col min-h-[24rem]">
            <MapView v-model="dir.path" :stops="dir.stops" :color="color" :available-stops="unusedStops"
                :invalid-stop-ids="invalidStopIds" :route-tolerance-m="routeToleranceM" @add-stop="addStopById" />
            <button v-if="dir.stops.length >= 2" type="button" class="mt-2 self-start text-xs text-primary hover:underline" @click="rebuildFromStops">
                Reconstruir trazo desde las paradas
            </button>
        </div>

        <div class="lg:w-80 flex-shrink-0">
            <label class="text-slate-600 mb-1 block text-sm font-semibold">Paradas</label>
            <div class="relative">
                <input type="text" v-model="search" class="input w-full" placeholder="Buscar y agregar parada..." />
                <ul v-if="filteredStops.length" class="absolute z-20 w-full bg-white border border-gray-200 mt-1 rounded-md shadow-lg max-h-40 overflow-y-auto text-sm">
                    <li v-for="stop in filteredStops" :key="stop.id" @click="addStop(stop)"
                        class="px-4 py-2 hover:bg-slate-100 cursor-pointer">{{ stop.name }}</li>
                </ul>
            </div>

            <div v-if="errors.length || localError" class="mt-2 text-red-600 text-xs font-semibold bg-red-50 p-2 rounded border border-red-200 space-y-1" role="alert">
                <p v-for="(e, i) in errors" :key="i" class="whitespace-pre-line">{{ e }}</p>
                <p v-if="localError">{{ localError }}</p>
            </div>

            <div v-if="dir.stops.length" class="mt-3">
                <p v-if="showCoverage" class="mb-2">
                    <span class="text-xs font-semibold px-2 py-0.5 rounded" role="status"
                        :class="coveredCount === dir.stops.length ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700'">
                        Ruta: {{ coveredCount }}/{{ dir.stops.length }} paradas
                    </span>
                </p>
                <div class="flex justify-between items-center mb-2">
                    <p class="text-xs text-slate-500">La primera es el origen y la última el destino.</p>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded"
                        :class="signOk ? 'bg-slate-100 text-slate-600' : 'bg-red-100 text-red-700'">
                        Cartel: {{ signCount }}/{{ required }}
                    </span>
                </div>

                <p v-if="status" class="mb-2 whitespace-pre-line text-xs text-slate-600" role="status">{{ status }}</p>

                <ul class="flex flex-col gap-2 max-h-72 overflow-y-auto p-1">
                    <template v-for="(stop, index) in dir.stops" :key="stop.id">
                    <li
                        draggable="true"
                        @dragstart="draggedIndex = index"
                        @dragover.prevent
                        @drop="onDrop(index)"
                        class="flex justify-between items-center bg-slate-50 p-2 rounded border border-slate-200 text-sm cursor-move hover:bg-slate-100 select-none">
                        <div class="flex items-center gap-2 truncate">
                            <span class="w-5 h-5 text-xs font-bold rounded flex items-center justify-center flex-shrink-0"
                                :style="{ backgroundColor: color, color: markerTheme(color).ink }">
                                {{ index + 1 }}
                            </span>
                            <span class="min-w-0">
                                <span class="flex items-baseline gap-1">
                                    <span class="font-medium text-slate-700 truncate" :title="stop.name">{{ stop.name }}</span>
                                    <span v-if="dir.stops.length >= 2 && (index === 0 || index === dir.stops.length - 1)"
                                        class="shrink-0 text-[10px] text-slate-500">{{ index === 0 ? 'Origen' : 'Destino' }}</span>
                                </span>
                                <span v-if="showCoverage && !coverage.perStop[index].ok" class="block text-xs text-red-600">{{ coverageLabel(coverage.perStop[index]) }}</span>
                            </span>
                            <span v-if="showCoverage && coverage.perStop[index].ok" class="text-green-600" title="En el trazo" aria-label="En el trazo">✓</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1 text-xs text-slate-500 cursor-pointer">
                                <input type="checkbox" v-model="stop.inBanner" @change="toggleSign(stop, $event)"
                                    class="rounded border-gray-300 h-3.5 w-3.5" />
                                <span>Cartel</span>
                            </label>
                            <button type="button" class="text-slate-500 hover:text-slate-800 disabled:opacity-30 px-0.5"
                                :disabled="index === 0" :aria-label="`Subir ${stop.name}`" @click="move(index, -1)">▲</button>
                            <button type="button" class="text-slate-500 hover:text-slate-800 disabled:opacity-30 px-0.5"
                                :disabled="index === dir.stops.length - 1" :aria-label="`Bajar ${stop.name}`" @click="move(index, 1)">▼</button>
                            <button type="button" class="text-red-500 hover:text-red-700" :aria-label="`Quitar ${stop.name}`" @click="removeStop(index)">
                                <X size="xs" />
                            </button>
                        </div>
                    </li>
                    <li v-if="legChoices[index]" class="flex items-center gap-2 pl-7 text-xs text-slate-500">
                        <label :for="`leg-${index}`">Tramo:</label>
                        <select :id="`leg-${index}`" class="min-w-0 flex-1 rounded border-gray-300 py-0.5 pl-2 pr-7 text-xs"
                            :value="legChoices[index].value" @change="chooseLeg(index, $event.target.value)">
                            <option v-if="legChoices[index].value === 'custom'" value="custom" disabled>Personalizado</option>
                            <option v-for="c in legChoices[index].options" :key="optionValue(c)" :value="optionValue(c)">
                                {{ c.name }}{{ c.reversed ? ' (invertido)' : '' }} ({{ km(c.distance_km) }} km)
                            </option>
                            <option value="straight">Recta</option>
                        </select>
                    </li>
                    </template>
                </ul>

                <button type="button" class="mt-2 text-xs text-primary hover:underline" @click="resetSign">
                    Marcar cartel por defecto
                </button>
            </div>
        </div>
    </div>
</template>
