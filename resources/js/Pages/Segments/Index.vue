<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Search, Trash } from '@boxicons/vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { useAuth } from '@/Composables/useAuth';
import FormModal from './Modals/FormModal.vue';
import DetailModal from './Modals/DetailModal.vue';

const props = defineProps({
    segments: Object,   // paginador
    stops: Array,
    minWaypoints: Number,
    filters: Object,    // { q, origin, destination, status }
});

const { can } = useAuth();
const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);

const filters = reactive({ ...props.filters });
const hasFilters = computed(() => Object.values(filters).some(v => v !== ''));
let timer = null;

const apply = () => router.get(route('segments.index'),
    Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '')),
    { preserveState: true, preserveScroll: true, replace: true });

const onSearch = () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 300);
};

const clearFilters = () => {
    clearTimeout(timer);
    Object.assign(filters, { q: '', origin: '', destination: '', status: '' });
    apply();
};

onBeforeUnmount(() => clearTimeout(timer));

// Modales: `open` separado del dato para que se conserve durante el cierre.
const formOpen = ref(false);
const editing = ref(null);
const detailOpen = ref(false);
const viewing = ref(null);

const openForm = (segment = null) => {
    editing.value = segment;
    formOpen.value = true;
};
const openDetail = (segment) => {
    viewing.value = segment;
    detailOpen.value = true;
};

const remove = (segment) => {
    const uses = segment.uses ? ` Lo usan ${segment.uses} ruta(s), que no cambiarán.` : '';
    if (window.confirm(`¿Eliminar el tramo «${segment.name}»?${uses}`)) {
        router.delete(route('segments.destroy', segment.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Tramos" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8 sm:py-6">
                <h1 class="text-xl text-slate-700 sm:text-2xl">Tramos</h1>
                <button v-if="can('segments.create')" type="button" class="btn btn-primary" @click="openForm()">
                    <Plus />
                    Nuevo tramo
                </button>
            </div>

            <div class="px-4 pb-8 sm:px-8">
                <p v-if="flashSuccess" class="mb-4 rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ flashSuccess }}</p>
                <p class="text-sm text-slate-500">
                    Caminos registrados entre dos paradas. Las líneas guardan una copia: editar o eliminar un tramo no cambia las ya guardadas.
                </p>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <div class="relative w-full sm:w-72">
                        <input v-model="filters.q" type="search" class="input w-full pl-10" placeholder="Buscar por nombre o parada..."
                            aria-label="Buscar tramo" @input="onSearch" />
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400"><Search class="h-4 w-4" /></div>
                    </div>
                    <select v-model="filters.origin" class="input w-full sm:w-48" aria-label="Filtrar por origen" @change="apply">
                        <option value="">Todo origen</option>
                        <option v-for="stop in stops" :key="stop.id" :value="stop.id">{{ stop.name }}</option>
                    </select>
                    <select v-model="filters.destination" class="input w-full sm:w-48" aria-label="Filtrar por destino" @change="apply">
                        <option value="">Todo destino</option>
                        <option v-for="stop in stops" :key="stop.id" :value="stop.id">{{ stop.name }}</option>
                    </select>
                    <select v-model="filters.status" class="input w-full sm:w-44" aria-label="Filtrar por estado" @change="apply">
                        <option value="">Todos los estados</option>
                        <option value="disponible">Disponible</option>
                        <option value="no_disponible">No disponible</option>
                    </select>
                    <button v-if="hasFilters" type="button" class="text-sm text-primary" @click="clearFilters">Limpiar</button>
                </div>

                <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200">
                    <table class="w-full">
                        <thead class="bg-primary/10 text-sm text-slate-700">
                            <tr>
                                <th>Nombre</th>
                                <th>Origen → Destino</th>
                                <th>Distancia (km)</th>
                                <th>Puntos de paso</th>
                                <th>Predeterminado</th>
                                <th>Estado</th>
                                <th>Usos</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="segment in segments.data" :key="segment.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ segment.name }}</td>
                                <td>{{ segment.origin.name }} → {{ segment.destination.name }}</td>
                                <td>{{ segment.distance_km.toFixed(2) }}</td>
                                <td class="whitespace-nowrap">
                                    {{ segment.waypoints.length }}
                                    <span v-if="segment.waypoints.length < minWaypoints" class="ml-1 rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
                                        :title="`Edítalo para llegar al mínimo de ${minWaypoints} puntos de paso`">Pocos puntos</span>
                                </td>
                                <td><span v-if="segment.is_default" class="badge badge-success">Predeterminado</span><span v-else>—</span></td>
                                <td><span class="badge" :class="segment.available ? 'badge-success' : 'badge-error'">{{ segment.available ? 'Disponible' : 'No disponible' }}</span></td>
                                <td class="whitespace-nowrap">{{ segment.uses }} {{ segment.uses === 1 ? 'ruta' : 'rutas' }}</td>
                                <td class="whitespace-nowrap text-slate-500">
                                    <button type="button" class="btn-icon" title="Ver" aria-label="Ver" @click="openDetail(segment)"><Eye /></button>
                                    <button v-if="can('segments.edit')" type="button" class="btn-icon" title="Editar" aria-label="Editar" @click="openForm(segment)"><Pencil /></button>
                                    <button v-if="can('segments.delete')" type="button" class="btn-icon" title="Eliminar" aria-label="Eliminar" @click="remove(segment)"><Trash /></button>
                                </td>
                            </tr>
                            <tr v-if="!segments.data.length">
                                <td colspan="8" class="text-center text-gray-500">
                                    {{ hasFilters ? 'Sin resultados para esos filtros.' : 'No hay tramos registrados.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination :paginator="segments" />
            </div>
        </div>

        <FormModal :open="formOpen" :segment="editing" :stops="stops" :min-waypoints="minWaypoints" @close="formOpen = false" />
        <DetailModal :open="detailOpen" :segment="viewing" :stops="stops" @close="detailOpen = false" />
    </AuthenticatedLayout>
</template>
