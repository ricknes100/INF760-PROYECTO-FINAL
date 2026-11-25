<script setup>
import { ref, computed } from 'vue';
import MapView from '@/Components/mapview/MapView.vue';
import { X } from '@boxicons/vue';

const props = defineProps({
    // Estado de un sentido, propiedad del formulario padre: { path: [{lat,lng}], stops: [{id,name,latitude,longitude,inBanner}] }
    dir: { type: Object, required: true },
    color: { type: String, required: true },          // con '#'
    availableStops: { type: Array, default: () => [] },
    errors: { type: Array, default: () => [] },       // mensajes de este sentido
});

const SIGN_STOPS = 5;

const search = ref('');
const localError = ref('');
const draggedIndex = ref(null);

const filteredStops = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return [];
    return props.availableStops
        .filter(s => s.name.toLowerCase().includes(q) && !props.dir.stops.some(x => x.id === s.id))
        .slice(0, 5);
});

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

function addStop(stop) {
    props.dir.stops.push({ id: stop.id, name: stop.name, latitude: stop.latitude, longitude: stop.longitude, inBanner: false });
    search.value = '';
    stopsChanged();
}

function removeStop(index) {
    props.dir.stops.splice(index, 1);
    stopsChanged();
}

function move(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= props.dir.stops.length) return;
    const [item] = props.dir.stops.splice(index, 1);
    props.dir.stops.splice(target, 0, item);
    stopsChanged();
}

function onDrop(target) {
    if (draggedIndex.value === null || draggedIndex.value === target) return;
    const [item] = props.dir.stops.splice(draggedIndex.value, 1);
    props.dir.stops.splice(target, 0, item);
    draggedIndex.value = null;
    stopsChanged();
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
            <MapView v-model="dir.path" :stops="dir.stops" :color="color" />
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
                <p v-for="(e, i) in errors" :key="i">{{ e }}</p>
                <p v-if="localError">{{ localError }}</p>
            </div>

            <div v-if="dir.stops.length" class="mt-3">
                <div class="flex justify-between items-center mb-2">
                    <p class="text-xs text-slate-500">La primera es el origen y la última el destino.</p>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded"
                        :class="signOk ? 'bg-slate-100 text-slate-600' : 'bg-red-100 text-red-700'">
                        Cartel: {{ signCount }}/{{ required }}
                    </span>
                </div>

                <ul class="flex flex-col gap-2 max-h-72 overflow-y-auto p-1">
                    <li v-for="(stop, index) in dir.stops" :key="stop.id"
                        draggable="true"
                        @dragstart="draggedIndex = index"
                        @dragover.prevent
                        @drop="onDrop(index)"
                        class="flex justify-between items-center bg-slate-50 p-2 rounded border border-slate-200 text-sm cursor-move hover:bg-slate-100 select-none">
                        <div class="flex items-center gap-2 truncate">
                            <span class="w-5 h-5 text-white text-xs font-bold rounded flex items-center justify-center flex-shrink-0"
                                :class="index === 0 ? 'bg-green-600' : index === dir.stops.length - 1 ? 'bg-red-600' : 'bg-slate-600'">
                                {{ index + 1 }}
                            </span>
                            <span class="font-medium text-slate-700 truncate" :title="stop.name">{{ stop.name }}</span>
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
                </ul>

                <button type="button" class="mt-2 text-xs text-primary hover:underline" @click="resetSign">
                    Marcar cartel por defecto
                </button>
            </div>
        </div>
    </div>
</template>
