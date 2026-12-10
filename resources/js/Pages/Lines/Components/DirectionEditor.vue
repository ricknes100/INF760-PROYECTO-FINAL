<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { useAuth } from '@/Composables/useAuth';
import { useStopLinks } from '@/Composables/useStopLinks';
import MapView from '@/Components/mapview/MapView.vue';
import { X } from '@boxicons/vue';
import { markerTheme } from '@/Composables/useContrast';
import { anchorIndexes, checkCoverage, fetchCandidates, fetchReachable, legPoints } from '@/Composables/useRouteCoverage';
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
const { can } = useAuth();

// Resaltado de las paradas con tramo en común con la seleccionada en el mapa.
const mapView = ref(null);
const { highlightIds, onSelect } = useStopLinks();
const lookupStop = (id) => [...props.dir.stops, ...props.availableStops].find(s => s.id === id);

const search = ref('');
const localError = ref('');
const draggedIndex = ref(null);

// Paradas que aún no están en este sentido. Desde la segunda, solo las que tienen tramo desde la última.
const unusedStops = computed(() => props.availableStops.filter(s => !props.dir.stops.some(x => x.id === s.id)));
const lastStop = computed(() => props.dir.stops.at(-1) ?? null);
const reachable = ref(null);   // ids con tramo desde la última parada (null: sin filtrar)
const showAll = ref(false);

async function loadReachable() {
    const from = lastStop.value;
    reachable.value = null;
    if (!from) return;
    const found = await fetchReachable(from);
    if (lastStop.value?.id === from.id) reachable.value = found;
}

watch(() => lastStop.value?.id, () => {
    showAll.value = false;
    loadReachable();
}, { immediate: true });

const selectableStops = computed(() => (showAll.value || !reachable.value
    ? unusedStops.value
    : unusedStops.value.filter(s => reachable.value.includes(s.id))));
const filteredStops = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return [];
    return selectableStops.value.filter(s => s.name.toLowerCase().includes(q)).slice(0, 5);
});

// --- Cobertura: ¿el trazo pasa por todas las paradas, en orden? ---
const coverage = computed(() => checkCoverage(props.dir.path, props.dir.stops, props.routeToleranceM));
const showCoverage = computed(() => props.dir.stops.length >= 2);
const coveredCount = computed(() => coverage.value.perStop.filter(r => r.ok).length);
const invalidStopIds = computed(() => (showCoverage.value ? coverage.value.problems.map(p => p.stop_id) : []));
const coverageLabel = (r) => (r.kind === 'orden' ? 'Fuera de orden' : r.distance === null ? 'Fuera del trazo' : `Fuera del trazo · ${r.distance} m`);

// --- El trazo sale SOLO de tramos registrados ---
const status = ref('');    // tramos que se aplicaron solos en la última acción
const warning = ref('');   // por qué no se pudo hacer la última acción
const busy = ref(false);

const describe = (applied) => applied.map(a => (a.reversed
    ? `Se usó el tramo «${a.name}» (invertido) entre ${a.from} y ${a.to}. Comprueba que la calle admita ese sentido.`
    : `Se usó el tramo «${a.name}» entre ${a.from} y ${a.to}.`)).join('\n');

/** Aplica la nueva lista de paradas si todos sus pares tienen tramo; si no, explica cuál falta. */
async function applyStops(nextStops, failure, fromScratch = false) {
    if (busy.value) return false;
    busy.value = true;
    status.value = warning.value = localError.value = '';
    try {
        const result = await rebuildRoute(props.dir, nextStops, props.routeToleranceM, fromScratch);
        if (result?.missing) warning.value = failure(result.missing);
        if (!result?.applied) return false;
        status.value = describe(result.applied);

        return true;
    } finally {
        busy.value = false;
    }
}

async function changeStops(mutate, failure) {
    const next = [...props.dir.stops];
    mutate(next);
    const done = await applyStops(next, failure);
    if (done) stopsChanged();

    return done;
}

function rebuildFromStops() {
    if (!window.confirm('¿Volver a armar el trazo con los tramos registrados?')) return;
    applyStops([...props.dir.stops], (missing) => 'No se puede rehacer el trazo: no hay un tramo registrado entre '
        + `${missing.map(p => `«${p.from.name}» y «${p.to.name}»`).join('; ')}. Regístralo en Tramos.`, true);
}

const failureFor = (action, name) => ([{ from, to }]) => `No se puede ${action} «${name}»: `
    + `no hay un tramo registrado entre «${from.name}» y «${to.name}». Regístralo en Tramos.`;

// Candidatos de cada par de paradas consecutivas (sin entrada: todavía consultando).
const candidates = ref({});
const pairKey = (i) => `${props.dir.stops[i].id}-${props.dir.stops[i + 1].id}`;

function loadCandidates() {
    props.dir.stops.slice(0, -1).forEach(async (from, i) => {
        const key = pairKey(i);
        candidates.value[key] = await fetchCandidates(from, props.dir.stops[i + 1]);
    });
}

watch(() => props.dir.stops.map(s => s.id).join(), loadCandidates, { immediate: true });

// Al volver de registrar un tramo en otra pestaña.
const refresh = () => {
    mapView.value?.clearSelection();
    loadCandidates();
    loadReachable();
};
onMounted(() => window.addEventListener('focus', refresh));
onBeforeUnmount(() => window.removeEventListener('focus', refresh));

const anchors = computed(() => anchorIndexes(props.dir.path, props.dir.stops, props.routeToleranceM));
const optionValue = (c) => `${c.id}:${c.reversed ? 1 : 0}`;

/** Selector bajo cada parada que tiene una siguiente. */
const legChoices = computed(() => props.dir.stops.slice(0, -1).map((from, i) => {
    const options = candidates.value[pairKey(i)];
    if (!options) return null;

    const link = (props.dir.segments ?? []).find(l => l.order === i + 1);
    const value = link ? optionValue({ id: link.segment_id, reversed: link.reversed }) : '';

    return {
        from, to: props.dir.stops[i + 1], options, value,
        stale: !!link && !options.some(c => optionValue(c) === value),   // el tramo ya no se ofrece
    };
}));

function chooseLeg(i, value) {
    const candidate = legChoices.value[i].options.find(c => optionValue(c) === value);
    const [a, b] = [anchors.value[i], anchors.value[i + 1]];
    if (!candidate) return;
    if (a === null || b === null || a >= b) {
        warning.value = 'El trazo actual no pasa por estas paradas: usa «Rehacer trazo con los tramos».';
        return;
    }
    const leg = legPoints(props.dir.stops[i], props.dir.stops[i + 1], candidate);

    props.dir.path = [...props.dir.path.slice(0, a), ...leg, ...props.dir.path.slice(b + 1)];
    props.dir.segments = [
        ...(props.dir.segments ?? []).filter(l => l.order !== i + 1),
        { order: i + 1, segment_id: candidate.id, reversed: candidate.reversed },
    ].sort((x, y) => x.order - y.order);
    status.value = warning.value = '';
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

async function addStop(stop) {
    if (!stop || props.dir.stops.some(s => s.id === stop.id)) return;
    const previous = lastStop.value;
    const added = await changeStops(
        stops => stops.push({ id: stop.id, name: stop.name, latitude: stop.latitude, longitude: stop.longitude, inBanner: false }),
        () => `No se puede agregar «${stop.name}» después de «${previous.name}»: no hay un tramo registrado entre ellas. Regístralo en Tramos.`,
    );
    if (added) search.value = '';
}

const addStopById = (id) => addStop(props.availableStops.find(s => s.id === id));

function removeStop(index) {
    changeStops(stops => stops.splice(index, 1), failureFor('quitar', props.dir.stops[index].name));
}

function move(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= props.dir.stops.length) return;
    changeStops(stops => stops.splice(target, 0, ...stops.splice(index, 1)), failureFor('mover', props.dir.stops[index].name));
}

function onDrop(target) {
    const from = draggedIndex.value;
    draggedIndex.value = null;
    if (from === null || from === target) return;
    changeStops(stops => stops.splice(target, 0, ...stops.splice(from, 1)), failureFor('mover', props.dir.stops[from].name));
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
            <MapView ref="mapView" :highlight-ids="highlightIds" @select-stop="id => onSelect(id, lookupStop)" v-model="dir.path" :stops="dir.stops" :color="color" :available-stops="selectableStops" :edit-points="false"
                :invalid-stop-ids="invalidStopIds" :route-tolerance-m="routeToleranceM" @add-stop="addStopById" />
            <button v-if="dir.stops.length >= 2" type="button" class="mt-2 self-start text-xs text-primary hover:underline" @click="rebuildFromStops">
                Rehacer trazo con los tramos
            </button>
        </div>

        <div class="lg:w-80 flex-shrink-0">
            <label class="text-slate-600 mb-1 block text-sm font-semibold">Paradas</label>
            <div class="relative">
                <input type="text" v-model="search" class="input w-full" placeholder="Buscar y agregar parada..." :disabled="busy" />
                <ul v-if="filteredStops.length" class="absolute z-20 w-full bg-white border border-gray-200 mt-1 rounded-md shadow-lg max-h-40 overflow-y-auto text-sm">
                    <li v-for="stop in filteredStops" :key="stop.id" @click="addStop(stop)"
                        class="px-4 py-2 hover:bg-slate-100 cursor-pointer">{{ stop.name }}</li>
                </ul>
            </div>

            <p v-if="lastStop && reachable" class="mt-1 text-xs text-slate-500">
                {{ showAll ? 'Se muestran todas las paradas.' : `Solo paradas con tramo desde «${lastStop.name}».` }}
                <button type="button" class="text-primary hover:underline" @click="showAll = !showAll">
                    {{ showAll ? 'Ver solo las alcanzables' : 'Ver todas' }}
                </button>
            </p>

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
                                :disabled="busy || index === 0" :aria-label="`Subir ${stop.name}`" @click="move(index, -1)">▲</button>
                            <button type="button" class="text-slate-500 hover:text-slate-800 disabled:opacity-30 px-0.5"
                                :disabled="busy || index === dir.stops.length - 1" :aria-label="`Bajar ${stop.name}`" @click="move(index, 1)">▼</button>
                            <button type="button" class="text-red-500 hover:text-red-700 disabled:opacity-30" :disabled="busy" :aria-label="`Quitar ${stop.name}`" @click="removeStop(index)">
                                <X size="xs" />
                            </button>
                        </div>
                    </li>
                    <li v-if="legChoices[index]" class="pl-7 text-xs text-slate-500">
                        <div v-if="legChoices[index].options.length" class="flex items-center gap-2">
                            <label :for="`leg-${index}`">Tramo:</label>
                            <select :id="`leg-${index}`" class="min-w-0 flex-1 rounded border-gray-300 py-0.5 pl-2 pr-7 text-xs"
                                :value="legChoices[index].value" @change="chooseLeg(index, $event.target.value)">
                                <option v-if="!legChoices[index].value" value="" disabled>Elige un tramo…</option>
                                <option v-if="legChoices[index].stale" :value="legChoices[index].value" disabled>Tramo actual (no disponible)</option>
                                <option v-for="c in legChoices[index].options" :key="optionValue(c)" :value="optionValue(c)">
                                    {{ c.name }}{{ c.reversed ? ' (invertido)' : '' }} ({{ km(c.distance_km) }} km)
                                </option>
                            </select>
                        </div>
                        <p v-else-if="legChoices[index].stale">Usa un tramo que ya no está disponible.</p>
                        <p v-else class="text-red-600">
                            No hay un tramo registrado entre «{{ legChoices[index].from.name }}» y «{{ legChoices[index].to.name }}».
                            <a v-if="can('segments.create')" :href="route('segments.index')" target="_blank" rel="noopener" class="text-primary underline">Registrar tramo</a>
                        </p>
                    </li>
                    </template>
                </ul>

                <p v-if="warning" class="mt-2 rounded border border-red-200 bg-red-50 p-2 text-xs font-semibold text-red-600" role="alert">{{ warning }}</p>

                <button type="button" class="mt-2 text-xs text-primary hover:underline" @click="resetSign">
                    Marcar cartel por defecto
                </button>
            </div>
        </div>
    </div>
</template>
