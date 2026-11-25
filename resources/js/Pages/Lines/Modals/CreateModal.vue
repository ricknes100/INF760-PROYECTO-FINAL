<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle, TabGroup, TabList, Tab, TabPanels, TabPanel } from '@headlessui/vue';
import { X, Bus } from '@boxicons/vue';
import DirectionEditor from '../Components/DirectionEditor.vue';

const props = defineProps({
    open: Boolean,
    // Si se recibe una línea (tarjeta del listado), el modal funciona en modo edición.
    line: { type: Object, default: null },
    availableStops: { type: Array, default: () => [] },
});

const emit = defineEmits(['close']);

const DIRECTIONS = ['ida', 'vuelta'];
const SIGN_STOPS = 5;
const colors = ['#0ea5e9', '#f43f5e', '#22c55e', '#eab308', '#6366f1', '#14b8a6', '#f97316'];

const emptyDirection = () => ({ path: [], stops: [] });

const form = useForm({
    name: '',
    color: colors[0],
    active: true,
    ida: emptyDirection(),
    vuelta: emptyDirection(),
});

const isEditing = computed(() => !!props.line);
const tabIndex = ref(0);
const copyNotice = ref('');

const directionFromLine = (direction) => ({
    path: (direction?.path ?? []).map(p => ({ lat: p.lat, lng: p.lng })),
    stops: (direction?.stops ?? []).map(s => ({
        id: s.id, name: s.name, latitude: s.latitude, longitude: s.longitude, inBanner: !!s.on_sign,
    })),
});

// Al abrir en modo edición se precarga la línea (los dos sentidos); al crear se limpia.
watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    tabIndex.value = 0;
    copyNotice.value = '';

    if (props.line) {
        form.name = props.line.name;
        form.color = '#' + props.line.color;
        form.active = props.line.active;
        form.ida = directionFromLine(props.line.directions.ida);
        form.vuelta = directionFromLine(props.line.directions.vuelta);
    } else {
        form.reset();
        form.ida = emptyDirection();
        form.vuelta = emptyDirection();
    }
});

// "Copiar ida invertida": la vuelta sale de la ida con trazo y paradas al revés (se puede ajustar después).
const copyReversed = () => {
    copyNotice.value = '';
    if (form.ida.path.length < 2 || form.ida.stops.length < 2) {
        copyNotice.value = 'Primero completa la ida (trazo y al menos 2 paradas).';
        return;
    }

    const vueltaHasData = form.vuelta.path.length > 0 || form.vuelta.stops.length > 0;
    if (vueltaHasData && !window.confirm('La vuelta ya tiene datos. ¿Reemplazarlos por la ida invertida?')) return;

    form.vuelta = {
        path: [...form.ida.path].reverse().map(p => ({ lat: p.lat, lng: p.lng })),
        stops: [...form.ida.stops].reverse().map(s => ({ ...s })),
    };
    form.clearErrors();
};

// Errores del servidor y del cliente agrupados por sentido ("ida.stops", "vuelta.path.0.lat", ...).
const errorsFor = (dir) => Object.entries(form.errors)
    .filter(([key]) => key === dir || key.startsWith(dir + '.'))
    .map(([, message]) => message);

const hasErrors = (dir) => errorsFor(dir).length > 0;

watch(() => form.errors, (errors) => {
    const first = DIRECTIONS.findIndex(d => Object.keys(errors).some(k => k === d || k.startsWith(d + '.')));
    if (first >= 0 && !Object.keys(errors).includes('name')) tabIndex.value = first;
}, { deep: true });

const validateClient = () => {
    form.clearErrors();
    let firstBad = -1;

    DIRECTIONS.forEach((dir, i) => {
        const d = form[dir];
        const label = dir === 'ida' ? 'la ida' : 'la vuelta';
        let bad = false;

        if (d.path.length < 2) {
            form.setError(`${dir}.path`, `Dibuja el trazo de ${label} en el mapa (mínimo 2 puntos).`);
            bad = true;
        }
        if (d.stops.length < 2) {
            form.setError(`${dir}.stops`, `${label[0].toUpperCase() + label.slice(1)} necesita al menos origen y destino.`);
            bad = true;
        } else {
            const required = Math.min(SIGN_STOPS, d.stops.length);
            const marked = d.stops.filter(s => s.inBanner).length;
            if (marked !== required) {
                form.setError(`${dir}.stops`, d.stops.length >= SIGN_STOPS
                    ? `El cartel de ${label} debe tener exactamente ${SIGN_STOPS} paradas (seleccionaste ${marked}).`
                    : `El cartel de ${label} debe incluir todas sus paradas (${d.stops.length}).`);
                bad = true;
            }
        }
        if (bad && firstBad < 0) firstBad = i;
    });

    if (firstBad >= 0) tabIndex.value = firstBad;
    return firstBad < 0;
};

const submit = () => {
    if (!validateClient()) return;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.ida = emptyDirection();
            form.vuelta = emptyDirection();
            emit('close');
        },
    };

    // Solo se envían id e inBanner de cada parada; el servidor define orden, tipo y distancia.
    form.transform((data) => ({
        name: data.name,
        color: data.color,
        active: data.active,
        ...Object.fromEntries(DIRECTIONS.map(dir => [dir, {
            path: data[dir].path,
            stops: data[dir].stops.map(s => ({ id: s.id, inBanner: s.inBanner })),
        }])),
    }));

    if (isEditing.value) {
        form.put(route('lines.update', props.line.id), options);
    } else {
        form.post(route('lines.store'), options);
    }
};

const close = () => {
    form.clearErrors();
    emit('close');
};
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="close" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">

                        <DialogPanel class="relative w-full max-w-7xl min-h-max transform rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Bus size="sm" />
                                </div>
                                {{ isEditing ? 'Editar Línea' : 'Nueva Línea' }}
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500 hover:text-slate-700" @click="close">
                                    <X />
                                </button>
                            </div>

                            <form autocomplete="off" class="mt-4 flex flex-col gap-4" @submit.prevent="submit">
                                <!-- Datos comunes a ida y vuelta -->
                                <div class="flex flex-wrap items-end gap-6">
                                    <div class="w-40">
                                        <label for="name" class="text-slate-600 mb-1 block text-sm">Identificador</label>
                                        <input type="text" id="name" v-model="form.name" class="input w-full" placeholder="Ej: A" required />
                                        <p v-if="form.errors.name" class="text-red-500 text-xs mt-1">{{ form.errors.name }}</p>
                                    </div>

                                    <div>
                                        <label class="text-slate-600 mb-1 block text-sm">Color</label>
                                        <div class="flex flex-wrap gap-2 ml-1">
                                            <button v-for="c in colors" :key="c" type="button"
                                                class="w-6 h-6 rounded-full border-2 border-white shadow-sm transition-transform hover:scale-110"
                                                :class="{ 'ring-2 ring-offset-1': form.color === c }"
                                                :style="{ backgroundColor: c, '--tw-ring-color': c }"
                                                @click="form.color = c" :aria-label="c"></button>
                                        </div>
                                    </div>

                                    <label v-if="isEditing" class="flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" v-model="form.active" class="rounded border-gray-300" />
                                        Línea activa (ida y vuelta)
                                    </label>

                                    <div class="px-4 py-2 rounded-lg flex items-center gap-3 border"
                                        :style="{ backgroundColor: form.color + '22', borderColor: form.color }">
                                        <span class="text-3xl font-black uppercase select-none" :style="{ color: form.color }">{{ form.name || '?' }}</span>
                                        <span class="text-xs text-slate-600">Vista previa</span>
                                    </div>
                                </div>

                                <TabGroup :selected-index="tabIndex" @change="tabIndex = $event">
                                    <TabList class="flex gap-2">
                                        <Tab v-for="dir in DIRECTIONS" :key="dir" v-slot="{ selected }" as="template">
                                            <button type="button" class="px-4 py-1.5 rounded-md capitalize border outline-none"
                                                :class="[selected ? 'bg-primary text-white border-primary' : 'bg-white text-slate-700 border-slate-300',
                                                         hasErrors(dir) && !selected ? 'border-red-500 text-red-600' : '']">
                                                {{ dir }}
                                                <span v-if="hasErrors(dir)" aria-hidden="true"> •</span>
                                            </button>
                                        </Tab>
                                        <div class="flex-1"></div>
                                        <div v-if="tabIndex === 1" class="flex items-center gap-2">
                                            <span v-if="copyNotice" class="text-xs text-amber-700">{{ copyNotice }}</span>
                                            <button type="button" class="px-3 py-1.5 text-sm rounded-md border border-slate-400 hover:bg-slate-50" @click="copyReversed">
                                                Copiar ida invertida
                                            </button>
                                        </div>
                                    </TabList>

                                    <TabPanels class="mt-3">
                                        <TabPanel v-for="dir in DIRECTIONS" :key="dir">
                                            <DirectionEditor
                                                :dir="form[dir]"
                                                :color="form.color"
                                                :available-stops="availableStops"
                                                :errors="errorsFor(dir)" />
                                        </TabPanel>
                                    </TabPanels>
                                </TabGroup>

                                <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                    <button type="button" class="btn btn-light px-4 py-2 rounded-md bg-gray-100" @click="close">Cancelar</button>
                                    <button type="submit" class="btn btn-primary px-4 py-2 rounded-md bg-blue-600 text-white" :disabled="form.processing">
                                        Guardar
                                    </button>
                                </div>
                            </form>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
