<script setup>
import { ref, computed, onBeforeUnmount } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { Plus, Pencil, Group, Search, FileReport } from '@boxicons/vue';
import { Combobox, ComboboxInput, ComboboxButton, ComboboxOptions, ComboboxOption } from '@headlessui/vue';
import Pagination from '@/Components/Pagination.vue';
import DetailModal from './Modals/DetailModal.vue';
import CreateModal from './Modals/CreateModal.vue';
import PairModal from './Modals/PairModal.vue';

const props = defineProps({
    lines: Object,            // paginador: { data, from, to, total, ... }
    availableStops: Array,
    routeToleranceM: Number,
    identifiers: Object,      // identificador (clave) → { label, ids } para el formulario
    loose: Object,            // filas sin pareja { ida, vuelta } (solo con lines.edit)
    filters: Object,          // { q, status, stop, assigned, sort }
});

const isOpenPairModal = ref(false);
const looseCount = computed(() => (props.loose?.ida.length ?? 0) + (props.loose?.vuelta.length ?? 0));

// "Ida y vuelta" o "X ida · B vuelta".
const differs = (line) => line.identifiers.ida !== line.identifiers.vuelta;
const subtitle = (line) => differs(line)
    ? `${line.identifiers.ida} ida · ${line.identifiers.vuelta} vuelta`
    : 'Ida y vuelta';

const { can } = useAuth();
const page = usePage();

const selectedLine = ref(null);
const isOpenCreateModal = ref(false);
const isOpenDetailModal = ref(false);
const isOpenEditModal = ref(false);

const flashSuccess = computed(() => page.props.flash?.success);

// --- Filtros (se reflejan en la URL; preserveState mantiene abiertos los modales) ---
const q = ref(props.filters?.q ?? '');
const status = ref(props.filters?.status ?? '');
const assigned = ref(props.filters?.assigned ?? '');
const sort = ref(props.filters?.sort ?? 'name_asc');
const stopId = ref(props.filters?.stop || '');
const stopQuery = ref('');
let timer = null;

const apply = () => router.get(route('lines.index'), {
    q: q.value.trim() || undefined,
    status: status.value || undefined,
    stop: stopId.value || undefined,
    assigned: assigned.value || undefined,
    sort: sort.value !== 'name_asc' ? sort.value : undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const onSearch = () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 300);
};

const hasFilters = computed(() => q.value.trim() !== '' || status.value !== '' || assigned.value !== ''
    || stopId.value !== '' || sort.value !== 'name_asc');

const clearFilters = () => {
    clearTimeout(timer);
    q.value = '';
    status.value = '';
    assigned.value = '';
    sort.value = 'name_asc';
    stopId.value = '';
    stopQuery.value = '';
    apply();
};

onBeforeUnmount(() => clearTimeout(timer));

// Selector de parada con búsqueda dentro de la lista.
const norm = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const stopOptions = computed(() => {
    const term = norm(stopQuery.value.trim());
    const list = term ? props.availableStops.filter(s => norm(s.name).includes(term)) : props.availableStops;
    return list.slice(0, 50);
});
const selectedStop = computed({
    get: () => props.availableStops.find(s => s.id === stopId.value) ?? null,
    set: (stop) => {
        stopId.value = stop?.id ?? '';
        stopQuery.value = '';
        apply();
    },
});

// --- Acciones ---
const openEditModal = (line) => {
    selectedLine.value = line;
    isOpenDetailModal.value = false;
    isOpenEditModal.value = true;
};

const deactivateLine = (line) => {
    if (!confirm(`¿Desactivar la línea ${line.label}?`)) return;
    router.delete(route('lines.destroy', line.id), {
        preserveScroll: true,
        onSuccess: () => closeAll(),
    });
};

// "Origen - Destino" de un sentido de la línea.
const routeLabel = (direction) => {
    if (!direction?.origin || !direction?.destination) return 'Sin paradas';
    return `${direction.origin} - ${direction.destination}`;
};

const km = (direction) => direction ? `${Number(direction.distance_km ?? 0).toFixed(2)} km` : '—';

const openDetailModal = (line) => {
    selectedLine.value = line;
    isOpenDetailModal.value = true;
};

const openCreateModal = () => {
    isOpenCreateModal.value = true;
};

const closeAll = () => {
    isOpenCreateModal.value = false;
    isOpenDetailModal.value = false;
    isOpenEditModal.value = false;
    selectedLine.value = null;
};
</script>

<template>
    <Head title="Líneas" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex items-center justify-between px-8 py-6">
                <h1 class="text-2xl text-slate-700">Líneas</h1>
                <button class="btn btn-primary" @click="openCreateModal" v-if="can('lines.create')">
                    <Plus />
                    Agregar línea
                </button>
            </div>

            <div class="px-8 pb-8">
                <p v-if="flashSuccess" class="mb-4 rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ flashSuccess }}</p>

                <div v-if="looseCount" class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
                    <span>Hay {{ looseCount }} {{ looseCount === 1 ? 'línea' : 'líneas' }} sin pareja.</span>
                    <button type="button" class="rounded-md border border-amber-500 px-3 py-1 font-medium" @click="isOpenPairModal = true">Unificar</button>
                </div>

                <h2 class="text-xl text-slate-700 font-medium">Listado de líneas</h2>

                <!-- Buscador y filtros -->
                <div class="flex flex-wrap items-end gap-3 mt-4">
                    <div class="relative">
                        <input v-model="q" type="search" placeholder="Buscar por identificador (ej. A, X/B)" class="input w-80 pl-10"
                            aria-label="Buscar por identificador" @input="onSearch" />
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400"><Search class="w-4 h-4" /></div>
                    </div>

                    <select v-model="status" class="input w-40" aria-label="Filtrar por estado" @change="apply">
                        <option value="">Todas</option>
                        <option value="activa">Activas</option>
                        <option value="inactiva">Inactivas</option>
                    </select>

                    <Combobox v-model="selectedStop" nullable>
                        <div class="relative">
                            <ComboboxInput class="input w-56 pr-8" placeholder="Todas las paradas" aria-label="Filtrar por parada"
                                :display-value="(s) => s?.name ?? ''" @change="stopQuery = $event.target.value" />
                            <ComboboxButton class="absolute inset-y-0 right-0 px-2 text-gray-400" aria-label="Mostrar paradas">▾</ComboboxButton>
                            <ComboboxOptions class="absolute z-20 mt-1 max-h-60 w-72 overflow-auto rounded-lg border border-gray-200 bg-white py-1 text-sm shadow-lg">
                                <ComboboxOption :value="null" v-slot="{ active }">
                                    <div class="px-3 py-1.5 cursor-pointer text-slate-500" :class="{ 'bg-primary/10': active }">Todas las paradas</div>
                                </ComboboxOption>
                                <ComboboxOption v-for="s in stopOptions" :key="s.id" :value="s" v-slot="{ active, selected }">
                                    <div class="px-3 py-1.5 cursor-pointer" :class="{ 'bg-primary/10': active, 'font-medium': selected }">{{ s.name }}</div>
                                </ComboboxOption>
                                <div v-if="!stopOptions.length" class="px-3 py-1.5 text-slate-400">Sin coincidencias</div>
                            </ComboboxOptions>
                        </div>
                    </Combobox>

                    <select v-model="assigned" class="input w-44" aria-label="Filtrar por asignados hoy" @change="apply">
                        <option value="">Asignados: todos</option>
                        <option value="con">Con asignados hoy</option>
                        <option value="sin">Sin asignados hoy</option>
                    </select>

                    <select v-model="sort" class="input w-48" aria-label="Ordenar" @change="apply">
                        <option value="name_asc">Nombre (A–Z)</option>
                        <option value="name_desc">Nombre (Z–A)</option>
                        <option value="assigned_desc">Más asignados</option>
                    </select>

                    <button v-if="hasFilters" type="button" class="text-sm text-primary pb-2" @click="clearFilters">Limpiar filtros</button>
                </div>

                <p class="mt-3 text-sm text-slate-500" role="status">
                    <template v-if="lines.total">Mostrando {{ lines.from }}–{{ lines.to }} de {{ lines.total }} líneas</template>
                    <template v-else>0 líneas</template>
                </p>

                <div v-if="!lines.data.length" class="mt-6 rounded-lg border border-dashed border-gray-300 p-8 text-center text-slate-500">
                    {{ hasFilters ? 'Sin resultados con esos filtros.' : 'No hay líneas registradas.' }}
                    <button v-if="hasFilters" type="button" class="ml-1 text-primary underline" @click="clearFilters">Limpiar</button>
                </div>

                <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 mt-4 gap-4">
                    <!-- LineCard -->
                    <div class="p-4 border border-slate-400 rounded-lg relative" v-for="line in lines.data" :key="line.id">
                        <div class="absolute top-0 right-0 w-16 h-16 rounded-bl-full"
                            :style="{ backgroundColor: '#' + line.color + '1A' }">
                        </div>
                        <div class="flex items-start justify-between">
                            <div class="flex gap-x-4">
                                <div class="min-w-10 h-10 px-1 flex justify-center items-center rounded-lg text-primary"
                                    :style="{ backgroundColor: '#' + line.color + '4D', color: '#' + line.color }">
                                    <span class="font-bold whitespace-nowrap" :class="line.label.length > 3 ? 'text-sm' : 'text-xl'">{{ line.label }}</span>
                                </div>
                                <span>
                                    <span class="block text-xl font-medium text-slate-700">Línea {{ line.label }}</span>
                                    <span class="block text-xs text-slate-500">{{ subtitle(line) }}</span>
                                </span>
                            </div>
                            <span class="badge" :class="line.active ? 'badge-success' : 'badge-error'">
                                {{ line.active ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                        <div class="space-y-3 mb-6 text-sm text-slate-700 font-medium">
                            <div v-for="dir in ['ida', 'vuelta']" :key="dir"
                                class="flex items-start justify-between gap-2 my-2 pb-2 border-b border-gray-300">
                                <span class="text-slate-600 uppercase">{{ dir }}<template v-if="differs(line)"> · {{ line.identifiers[dir] }}</template></span>
                                <span class="text-right">
                                    <span class="block">{{ routeLabel(line.directions[dir]) }}</span>
                                    <span class="block text-xs text-slate-500">{{ km(line.directions[dir]) }}</span>
                                </span>
                            </div>
                            <div class="flex items-center justify-between my-2 pb-2 border-b border-gray-300">
                                <span class="text-slate-600">ASIGNADOS HOY</span>
                                <span class="flex items-center gap-x-0.5">
                                    <Group /> {{ line.assigned ?? '—' }}
                                </span>
                            </div>
                        </div>

                        <div class="flex gap-x-2">
                            <button class="border border-slate-500 w-full py-2.5 rounded-lg font-medium" @click="openDetailModal(line)">
                                Detalles
                            </button>
                            <a v-if="can('lines.view')" :href="route('lines.report', line.id)" target="_blank" rel="noopener"
                                class="w-12 flex justify-center items-center border border-slate-500 rounded-lg font-medium"
                                title="Reporte PDF" aria-label="Reporte PDF">
                                <FileReport />
                            </a>
                            <button v-if="can('lines.edit')" @click="openEditModal(line)" title="Editar" aria-label="Editar"
                                class="w-12 flex justify-center items-center border border-slate-500 rounded-lg font-medium">
                                <Pencil />
                            </button>
                        </div>
                    </div>
                </div>

                <Pagination :paginator="lines" />
            </div>
        </div>

        <CreateModal
            :open="isOpenCreateModal"
            :available-stops="availableStops"
            :identifiers="identifiers"
            :route-tolerance-m="routeToleranceM"
            @close="closeAll"
        />

        <CreateModal
            :open="isOpenEditModal"
            :line="selectedLine"
            :available-stops="availableStops"
            :identifiers="identifiers"
            :route-tolerance-m="routeToleranceM"
            @close="closeAll"
        />

        <PairModal :open="isOpenPairModal" :loose="loose" @close="isOpenPairModal = false" />

        <DetailModal
            :open="isOpenDetailModal"
            :line="selectedLine"
            @close="isOpenDetailModal = false"
            @edit="openEditModal"
            @deactivate="deactivateLine"
        />
    </AuthenticatedLayout>
</template>
