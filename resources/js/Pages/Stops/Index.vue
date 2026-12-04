<script setup>
import { markerTheme } from '@/Composables/useContrast';
import { ref, computed, onBeforeUnmount } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { Pencil, Plus, Eye, Search } from '@boxicons/vue';
import Pagination from '@/Components/Pagination.vue';
import StopFormModal from './Modals/StopFormModal.vue';
import DetailModal from './Modals/DetailModal.vue';

const props = defineProps({
    stops: Object,     // paginador: { data, ... }
    filters: Object,   // { q }
});

const { can } = useAuth();
const page = usePage();

const MAX_CHIPS = 4;   // con más líneas: 3 chips y "+N"

// --- Búsqueda ---
const q = ref(props.filters?.q ?? '');
let timer = null;

const apply = () => router.get(route('stops.index'), { q: q.value.trim() || undefined },
    { preserveState: true, preserveScroll: true, replace: true });

const onSearch = () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 300);
};

const clearSearch = () => {
    clearTimeout(timer);
    q.value = '';
    apply();
};

onBeforeUnmount(() => clearTimeout(timer));

const hasFilter = computed(() => q.value.trim() !== '');
const flashSuccess = computed(() => page.props.flash?.success);

// --- Modales ---
const showForm = ref(false);
const editing = ref(null);
const viewing = ref(null);
const viewingOpen = ref(false);   // separado del dato: se conserva durante la animación de cierre

const openCreate = () => {
    editing.value = null;
    showForm.value = true;
};

const openEdit = (stop) => {
    viewingOpen.value = false;
    editing.value = stop;
    showForm.value = true;
};

// --- Chips de líneas ---
const visibleLines = (lines) => (lines.length > MAX_CHIPS ? lines.slice(0, 3) : lines);
const hiddenLines = (lines) => (lines.length > MAX_CHIPS ? lines.slice(3) : []);

const directionText = (d) => {
    const extra = [`parada ${d.stop_order}`, d.on_sign ? 'en cartel' : null].filter(Boolean).join(', ');
    return `${d.direction} (${extra})`;
};
const lineTitle = (line) => `Línea ${line.label}: ${line.directions.map(directionText).join(', ')}`
    + (line.active ? '' : ' [inactiva]');
const hiddenTitle = (lines) => lines.map(l => `Línea ${l.label}`).join(', ');
</script>

<template>
    <Head title="Paradas" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex items-center justify-between px-8 py-6">
                <h1 class="text-2xl text-slate-700">Paradas</h1>
                <button v-if="can('stops.create')" type="button" class="btn btn-primary" @click="openCreate">
                    <Plus />
                    Agregar parada
                </button>
            </div>

            <div class="w-3/4 px-8 pb-8">
                <p v-if="flashSuccess" class="mb-4 rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ flashSuccess }}</p>

                <h2 class="text-xl text-slate-700 font-medium">Listado de paradas</h2>

                <div class="flex items-end gap-3 mt-4">
                    <div class="relative">
                        <input v-model="q" type="search" placeholder="Buscar por nombre..." class="input w-80 pl-10"
                            aria-label="Buscar parada por nombre" @input="onSearch" />
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400"><Search class="w-4 h-4" /></div>
                    </div>
                    <button v-if="hasFilter" type="button" class="text-sm text-primary pb-2" @click="clearSearch">Limpiar</button>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Nombre</th>
                                <th>Ubicación (LAT/LONG)</th>
                                <th>Líneas</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="stop in stops.data" :key="stop.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ stop.name }}</td>
                                <td>{{ stop.latitude }}, {{ stop.longitude }}</td>
                                <td>
                                    <div class="flex flex-wrap gap-1">
                                        <span v-if="!stop.lines.length" class="text-sm text-slate-400">Sin líneas</span>
                                        <span v-for="line in visibleLines(stop.lines)" :key="line.id"
                                            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium border"
                                            :class="{ 'opacity-50': !line.active }"
                                            :style="{ backgroundColor: '#' + line.color, color: markerTheme('#' + line.color).ink, borderColor: markerTheme('#' + line.color).edge }"
                                            :title="lineTitle(line)">{{ line.label }}</span>
                                        <span v-if="hiddenLines(stop.lines).length"
                                            class="inline-flex items-center rounded-lg bg-gray-100 px-2 py-1 text-xs font-medium text-slate-600"
                                            :title="hiddenTitle(hiddenLines(stop.lines))">+{{ hiddenLines(stop.lines).length }}</span>
                                    </div>
                                </td>
                                <td class="text-slate-500 whitespace-nowrap">
                                    <button v-if="can('stops.view')" type="button" class="btn-icon" title="Ver" aria-label="Ver" @click="viewing = stop; viewingOpen = true">
                                        <Eye />
                                    </button>
                                    <button v-if="can('stops.edit')" type="button" class="btn-icon" title="Editar" aria-label="Editar" @click="openEdit(stop)">
                                        <Pencil />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!stops.data.length">
                                <td colspan="4" class="text-center text-gray-500">
                                    {{ hasFilter ? 'Sin resultados para esa búsqueda.' : 'No hay paradas registradas.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination :paginator="stops" />
            </div>
        </div>

        <StopFormModal :key="editing?.id ?? 'new'" :open="showForm" :stop="editing" @close="showForm = false" />
        <DetailModal :open="viewingOpen" :stop="viewing" @close="viewingOpen = false" @edit="openEdit" />
    </AuthenticatedLayout>
</template>
