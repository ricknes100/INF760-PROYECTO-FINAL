<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle, TabGroup, TabList, Tab, TabPanels, TabPanel } from '@headlessui/vue';
import { X, Bus } from '@boxicons/vue';
import DirectionEditor from '../Components/DirectionEditor.vue';
import LineCartel from '../Components/LineCartel.vue';
import { checkCoverage, clearLegCache, coverageMessage, missingLinks, missingLinksMessage } from '@/Composables/useRouteCoverage';

const props = defineProps({
    open: Boolean,
    // Si se recibe una línea (tarjeta del listado), el modal funciona en modo edición.
    line: { type: Object, default: null },
    availableStops: { type: Array, default: () => [] },
    // Dueño de cada identificador ya usado: clave → { label, ids }.
    identifiers: { type: Object, default: () => ({}) },
    // Tolerancia (m) de la regla "el trazo pasa por las paradas"; la define el servidor.
    routeToleranceM: { type: Number, required: true },
});

const emit = defineEmits(['close']);

const DIRECTIONS = ['ida', 'vuelta'];
const SIGN_STOPS = 5;
const colors = ['#0ea5e9', '#f43f5e', '#22c55e', '#eab308', '#6366f1', '#14b8a6', '#f97316'];

const emptyDirection = () => ({ path: [], stops: [], segments: [] });

// Igual que el servidor: mayúsculas al guardar; se compara sin mayúsculas, tildes ni espacios.
const ACCENTS = { á: 'a', é: 'e', í: 'i', ó: 'o', ú: 'u', ü: 'u' };
const normalize = (value) => (value ?? '').trim().toUpperCase();
const keyOf = (value) => (value ?? '').replace(/\s+/g, '').toLowerCase().replace(/[áéíóúü]/g, c => ACCENTS[c]);

const formatError = (value) => {
    if (keyOf(value).includes('linea')) return 'Escribe solo el identificador, sin la palabra "línea".';
    if ([...value].length > 10) return 'El identificador no puede tener más de 10 caracteres.';
    if (!/^\p{L}+$/u.test(value)) return 'El identificador solo admite letras (sin números, espacios ni símbolos).';
    return null;
};

const takenError = (value) => {
    const owner = props.identifiers?.[keyOf(value)];
    const own = props.line ? [props.line.id, props.line.directions.ida?.id, props.line.directions.vuelta?.id] : [];
    if (!owner || owner.ids.every(id => own.includes(id))) return null;
    return keyOf(owner.label) === keyOf(value)
        ? `El identificador ${value} ya está en uso.`
        : `El identificador ${value} ya pertenece a la línea ${owner.label}; cada identificador solo puede pertenecer a una línea.`;
};

const form = useForm({
    mode: 'same',
    name: '',
    idaName: '',
    vueltaName: '',
    color: colors[0],
    active: true,
    ida: emptyDirection(),
    vuelta: emptyDirection(),
});

const isEditing = computed(() => !!props.line);

const identifierFields = computed(() => form.mode === 'same'
    ? [{ model: 'name', error: 'name', label: 'Identificador', placeholder: 'Ej: J' }]
    : [
        { model: 'idaName', error: 'ida.name', label: 'Identificador de la ida', placeholder: 'Ej: X' },
        { model: 'vueltaName', error: 'vuelta.name', label: 'Identificador de la vuelta', placeholder: 'Ej: B' },
    ]);

// Aviso inmediato (formato, repetido o ya usado por otra línea).
const identifierError = (field) => {
    const value = normalize(form[field.model]);
    if (!value) return null;
    if (field.model === 'vueltaName' && keyOf(value) === keyOf(form.idaName)) {
        return 'La ida y la vuelta deben tener identificadores distintos.';
    }
    return formatError(value) ?? takenError(value);
};

const preview = computed(() => {
    if (form.mode === 'same') return normalize(form.name) || '?';
    return `${normalize(form.idaName) || '?'}/${normalize(form.vueltaName) || '?'}`;
});

// Vista previa en vivo del cartel, con la misma forma que usa el detalle de la línea.
const cartelLine = computed(() => ({
    label: preview.value,
    color: form.color.replace('#', ''),
    active: form.active,
    identifiers: {
        ida: normalize(form.mode === 'same' ? form.name : form.idaName),
        vuelta: normalize(form.mode === 'same' ? form.name : form.vueltaName),
    },
    directions: Object.fromEntries(DIRECTIONS.map(dir => [dir, {
        stops: form[dir].stops.map((s, i, all) => ({
            id: s.id,
            name: s.name,
            order: i + 1,
            type: i === 0 ? 'origen' : i === all.length - 1 ? 'destino' : 'intermedio',
            on_sign: !!s.inBanner,
        })),
    }])),
}));

// Al cambiar de modo se conservan los valores ya escritos.
const onModeChange = () => {
    form.clearErrors();
    if (form.mode === 'different') form.idaName ||= form.name;
    else form.name ||= form.idaName;
};
const tabIndex = ref(0);
const copyNotice = ref('');

const directionFromLine = (direction) => ({
    path: (direction?.path ?? []).map(p => ({ lat: p.lat, lng: p.lng })),
    stops: (direction?.stops ?? []).map(s => ({
        id: s.id, name: s.name, latitude: s.latitude, longitude: s.longitude, inBanner: !!s.on_sign,
    })),
    segments: (direction?.segments ?? []).map(l => ({ ...l })),
});

// Al abrir en modo edición se precarga la línea (los dos sentidos); al crear se limpia.
watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    clearLegCache();
    form.clearErrors();
    tabIndex.value = 0;
    copyNotice.value = '';

    if (props.line) {
        const { ida, vuelta } = props.line.identifiers;
        form.mode = keyOf(ida) === keyOf(vuelta) ? 'same' : 'different';
        form.name = form.mode === 'same' ? ida : '';
        form.idaName = ida;
        form.vueltaName = form.mode === 'same' ? '' : vuelta;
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
        copyNotice.value = 'Primero completa la ida (al menos 2 paradas).';
        return;
    }
    if (missingLinks(form.ida).length) {
        copyNotice.value = 'Primero elige un tramo registrado para cada par de paradas de la ida.';
        return;
    }

    const vueltaHasData = form.vuelta.path.length > 0 || form.vuelta.stops.length > 0;
    if (vueltaHasData && !window.confirm('La vuelta ya tiene datos. ¿Reemplazarlos por la ida invertida?')) return;

    form.vuelta = {
        path: [...form.ida.path].reverse().map(p => ({ lat: p.lat, lng: p.lng })),
        stops: [...form.ida.stops].reverse().map(s => ({ ...s })),
        // Los tramos quedan en sentido contrario, numerados desde el otro extremo.
        segments: (form.ida.segments ?? []).map(l => ({
            order: form.ida.stops.length - l.order,
            segment_id: l.segment_id,
            reversed: !l.reversed,
        })).sort((a, b) => a.order - b.order),
    };
    form.clearErrors();
};

// Errores del servidor y del cliente agrupados por sentido ("ida.stops", "vuelta.path.0.lat", ...).
// Los del identificador se muestran junto a su campo.
const isDirectionError = (key, dir) => (key === dir || key.startsWith(dir + '.')) && key !== `${dir}.name`;
const errorsFor = (dir) => Object.entries(form.errors)
    .filter(([key]) => isDirectionError(key, dir))
    .map(([, message]) => message);

const hasErrors = (dir) => errorsFor(dir).length > 0;

watch(() => form.errors, (errors) => {
    const keys = Object.keys(errors);
    const first = DIRECTIONS.findIndex(d => keys.some(k => isDirectionError(k, d)));
    if (first >= 0 && !keys.some(k => k.endsWith('name'))) tabIndex.value = first;
}, { deep: true });

const validateClient = () => {
    form.clearErrors();
    let firstBad = -1;
    let badIdentifier = false;

    identifierFields.value.forEach((field) => {
        const error = normalize(form[field.model]) ? identifierError(field) : 'El identificador es obligatorio.';
        if (error) {
            form.setError(field.error, error);
            badIdentifier = true;
        }
    });

    DIRECTIONS.forEach((dir, i) => {
        const d = form[dir];
        const label = dir === 'ida' ? 'la ida' : 'la vuelta';
        let bad = false;

        if (d.path.length < 2) {
            form.setError(`${dir}.path`, `Arma el trazo de ${label} agregando paradas con tramos registrados.`);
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
        if (d.path.length > 500) {
            form.setError(`${dir}.path`, `El trazo de ${label} no puede tener más de 500 puntos.`);
            bad = true;
        } else if (d.path.length >= 2 && d.stops.length >= 2) {
            const { problems } = checkCoverage(d.path, d.stops, props.routeToleranceM);
            if (problems.length) {
                form.setError(`${dir}.path`, coverageMessage(problems, dir, props.routeToleranceM));
                bad = true;
            }
        }
        const missing = missingLinks(d);
        if (missing.length) {
            form.setError(`${dir}.segments`, missingLinksMessage(missing, dir));
            bad = true;
        }
        if (bad && firstBad < 0) firstBad = i;
    });

    if (firstBad >= 0) tabIndex.value = firstBad;
    return firstBad < 0 && !badIdentifier;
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
        mode: data.mode,
        ...(data.mode === 'same' ? { name: data.name } : {}),
        color: data.color,
        active: data.active,
        ...Object.fromEntries(DIRECTIONS.map(dir => [dir, {
            ...(data.mode === 'different' ? { name: data[`${dir}Name`] } : {}),
            path: data[dir].path,
            stops: data[dir].stops.map(s => ({ id: s.id, inBanner: s.inBanner })),
            segments: data[dir].segments ?? [],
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
                                    <fieldset class="w-full flex flex-wrap gap-x-6 gap-y-1 text-sm text-slate-600">
                                        <legend class="mb-1">Identificador</legend>
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="same" v-model="form.mode" @change="onModeChange" />
                                            Mismo para ida y vuelta
                                        </label>
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="different" v-model="form.mode" @change="onModeChange" />
                                            Distinto para cada sentido
                                        </label>
                                    </fieldset>

                                    <div v-for="field in identifierFields" :key="field.model" class="w-52">
                                        <label :for="field.model" class="text-slate-600 mb-1 block text-sm">{{ field.label }}</label>
                                        <input type="text" :id="field.model" v-model="form[field.model]" class="input w-full uppercase"
                                            :placeholder="field.placeholder" maxlength="10" required
                                            @input="form.clearErrors(field.error)" />
                                        <p v-if="form.errors[field.error] || identifierError(field)" class="text-red-500 text-xs mt-1" role="alert">
                                            {{ form.errors[field.error] || identifierError(field) }}
                                        </p>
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
                                        <span class="text-xs text-slate-600">Se mostrará como:</span>
                                        <span class="text-2xl font-black select-none" :style="{ color: '#0f172a' }">{{ preview }}</span>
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
                                                :errors="errorsFor(dir)"
                                                :route-tolerance-m="routeToleranceM" />
                                        </TabPanel>
                                    </TabPanels>
                                </TabGroup>

                                <section aria-labelledby="cartel-preview-title">
                                    <h4 id="cartel-preview-title" class="mb-2 text-sm font-semibold text-slate-600">Vista previa del cartel</h4>
                                    <LineCartel :line="cartelLine" preview />
                                </section>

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
