<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { Path, X } from '@boxicons/vue';
import MapView from '@/Components/mapview/MapView.vue';
import { useStopLinks } from '@/Composables/useStopLinks';
import StopPicker from '../Components/StopPicker.vue';

const props = defineProps({
    open: Boolean,
    segment: { type: Object, default: null },   // null = crear
    stops: { type: Array, required: true },
    minWaypoints: { type: Number, required: true },
});

const emit = defineEmits(['close']);

const COLOR = '#0ea5e9';

const form = useForm({ name: '', origin_stop_id: '', destination_stop_id: '', available: true, is_default: false });
const path = ref([]);
const picking = ref(false);   // "Elegir en el mapa"

const stopById = (id) => props.stops.find(s => s.id === Number(id)) ?? null;
const origin = computed(() => stopById(form.origin_stop_id));
const destination = computed(() => stopById(form.destination_stop_id));
const ends = computed(() => [
    origin.value && { ...origin.value, role: 'origin' },
    destination.value && { ...destination.value, role: 'destination' },
].filter(Boolean));

// Resaltado de las paradas que ya tienen un tramo con la que se tocó en el mapa.
const { highlightIds, onSelect } = useStopLinks();
const pickable = computed(() => (picking.value
    ? props.stops.filter(s => !ends.value.some(e => e.id === s.id))
    : []));
const addStopLabel = () => (!form.origin_stop_id ? 'Elegir como origen' : 'Elegir como destino');

const point = (s) => ({ lat: Number(s.latitude), lng: Number(s.longitude) });
const straight = () => (origin.value && destination.value ? [point(origin.value), point(destination.value)] : []);

watch(() => props.open, (isOpen) => {
    onSelect(null);
    if (!isOpen) return;
    const s = props.segment;
    form.defaults({
        name: s?.name ?? '',
        origin_stop_id: s?.origin.id ?? '',
        destination_stop_id: s?.destination.id ?? '',
        available: s?.available ?? true,
        is_default: s?.is_default ?? false,
    }).reset();
    form.clearErrors();
    picking.value = false;
    path.value = s ? [point(origin.value), ...s.waypoints.map(p => ({ ...p })), point(destination.value)] : [];
}, { immediate: true });

/** Cambiar un extremo regenera la recta (con confirmación si ya había puntos). */
function setStop(field, value) {
    if (value && Number(value) === Number(form[field === 'origin_stop_id' ? 'destination_stop_id' : 'origin_stop_id'])) {
        form.setError('destination_stop_id', 'El origen y el destino deben ser distintos.');
        return;
    }
    if (path.value.length > 2 && !window.confirm('Se descartarán los puntos del trazo y se generará una recta nueva. ¿Continuar?')) return;

    form.clearErrors('origin_stop_id', 'destination_stop_id');
    form[field] = value;
    path.value = straight();
    if (form.origin_stop_id && form.destination_stop_id) picking.value = false;
}

const pickOnMap = (id) => setStop(form.origin_stop_id ? 'destination_stop_id' : 'origin_stop_id', id);

// "Limpiar" deja el mapa sin puntos: se vuelve a la recta.
watch(() => path.value.length, (length) => {
    if (!length && origin.value && destination.value) path.value = straight();
});

// Puntos de paso dibujados (el trazo sin las dos paradas).
const waypointCount = computed(() => Math.max(0, path.value.length - 2));
watch(waypointCount, (n) => {
    if (n >= props.minWaypoints) form.clearErrors('waypoints');
});

const waypointError = computed(() => Object.entries(form.errors)
    .find(([key]) => key.startsWith('waypoints'))?.[1]);

const close = () => emit('close');

function submit() {
    if (waypointCount.value < props.minWaypoints) {
        form.setError('waypoints', `Un tramo necesita al menos ${props.minWaypoints} puntos de paso entre las paradas. Dibuja la ruta en el mapa.`);
        return;
    }
    form.transform((data) => ({ ...data, waypoints: path.value.slice(1, -1) }));
    const options = { preserveScroll: true, preserveState: true, onSuccess: close };
    if (props.segment) form.put(route('segments.update', props.segment.id), options);
    else form.post(route('segments.store'), options);
}
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="close" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">
                        <DialogPanel class="relative w-full max-w-5xl transform rounded-2xl bg-white p-4 text-left shadow-xl transition-all sm:p-8">
                            <DialogTitle as="h3" class="flex items-center gap-x-4 text-lg font-medium text-gray-900">
                                <div class="rounded-md bg-primary p-2 text-white"><Path size="sm" /></div>
                                {{ segment ? 'Editar tramo' : 'Nuevo tramo' }}
                            </DialogTitle>
                            <button type="button" class="absolute right-4 top-4 text-slate-500 hover:text-slate-700" aria-label="Cerrar" @click="close"><X /></button>

                            <p class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                                Las líneas guardan una copia del trazo: los cambios de este tramo no afectan a las líneas ya guardadas.
                            </p>

                            <form autocomplete="off" class="mt-4" @submit.prevent="submit">
                                <div class="flex gap-6 max-lg:flex-col">
                                    <div class="flex flex-col gap-4 lg:w-72">
                                        <div>
                                            <label for="segment-name" class="mb-1 block text-sm text-slate-600">Nombre</label>
                                            <input id="segment-name" v-model="form.name" type="text" class="input w-full" maxlength="60" required />
                                            <p v-if="form.errors.name" class="text-sm text-danger">{{ form.errors.name }}</p>
                                        </div>
                                        <div>
                                            <StopPicker id="segment-origin" label="Origen" :stops="stops" :model-value="form.origin_stop_id"
                                                @update:model-value="setStop('origin_stop_id', $event)" />
                                            <p v-if="form.errors.origin_stop_id" class="text-sm text-danger">{{ form.errors.origin_stop_id }}</p>
                                        </div>
                                        <div>
                                            <StopPicker id="segment-destination" label="Destino" :stops="stops" :model-value="form.destination_stop_id"
                                                @update:model-value="setStop('destination_stop_id', $event)" />
                                            <p v-if="form.errors.destination_stop_id" class="text-sm text-danger">{{ form.errors.destination_stop_id }}</p>
                                        </div>
                                        <button type="button" class="self-start text-sm text-primary hover:underline disabled:opacity-50"
                                            :disabled="!!(origin && destination)" @click="picking = !picking">
                                            {{ picking ? 'Dejar de elegir en el mapa' : 'Elegir en el mapa' }}
                                        </button>
                                        <label class="flex items-center gap-2 text-sm text-slate-600">
                                            <input v-model="form.available" type="checkbox" class="rounded border-gray-300" />
                                            Disponible
                                        </label>
                                        <label class="flex items-center gap-2 text-sm text-slate-600">
                                            <input v-model="form.is_default" type="checkbox" class="rounded border-gray-300" />
                                            Predeterminado para este par
                                        </label>
                                        <p v-if="form.errors.is_default" class="text-sm text-danger">{{ form.errors.is_default }}</p>
                                    </div>

                                    <div class="flex min-h-[26rem] min-w-0 flex-1 flex-col">
                                        <p class="mb-1 text-sm text-slate-600">
                                            1. Elige origen y destino (en los selectores o «Elegir en el mapa»). 2. Dibuja la ruta con clics en el mapa. 3. Guarda.
                                        </p>
                                        <p class="mb-2">
                                            <span class="rounded px-2 py-0.5 text-xs font-semibold" role="status"
                                                :class="waypointCount >= minWaypoints ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800'">
                                                Puntos de paso: {{ waypointCount }} (mínimo {{ minWaypoints }})
                                            </span>
                                        </p>
                                        <MapView v-model="path" draw-between ends-as-pins :highlight-ids="highlightIds" @select-stop="id => onSelect(id, stopById)" :stops="ends" :color="COLOR" :available-stops="pickable"
                                            :add-stop-label="addStopLabel" @add-stop="pickOnMap" />
                                        <p v-if="waypointError" class="mt-2 text-sm text-danger" role="alert">{{ waypointError }}</p>
                                    </div>
                                </div>

                                <div class="mt-4 flex justify-end gap-2 border-t border-gray-300 pt-4">
                                    <button type="button" class="btn btn-light" @click="close">Cancelar</button>
                                    <button type="submit" class="btn btn-primary" :disabled="form.processing">Guardar</button>
                                </div>
                            </form>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
