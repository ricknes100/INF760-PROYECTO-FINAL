<script setup>
import { ref, onBeforeUnmount } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';
import { formatSize } from '@/Composables/useUploads';
import { Plus, Eye, Pencil } from '@boxicons/vue';
import FormModal from './Modals/FormModal.vue';
import DetailModal from './Modals/DetailModal.vue';

const props = defineProps({
    minutes: Object,   // paginador; ninguna fila incluye la ruta del archivo
    filters: Object,
    types: Array,
});

const { can } = useAuth();
const { formatDate } = useFormat();

// --- Filtros (rango de fechas, tipo y texto) ---
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const type = ref(props.filters.type);
const q = ref(props.filters.q);
let timer = null;

const apply = () => {
    router.get(route('minutes.index'), {
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
        type: type.value || undefined,
        q: q.value.trim() || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
};

const onSearchInput = () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 300);
};

const clearFilters = () => {
    clearTimeout(timer);
    dateFrom.value = '';
    dateTo.value = '';
    type.value = '';
    q.value = '';
    apply();
};

const hasFilters = () => dateFrom.value || dateTo.value || type.value || q.value.trim() !== '';

onBeforeUnmount(() => clearTimeout(timer));

// --- Modales ---
const showForm = ref(false);
const editing = ref(null);
const detail = ref(null);
const detailOpen = ref(false);   // separado del dato: se conserva durante la animación de cierre

const openCreate = () => {
    editing.value = null;
    showForm.value = true;
};

const openEdit = (minute) => {
    detailOpen.value = false;
    editing.value = minute;
    showForm.value = true;
};

const closeForm = () => {
    showForm.value = false;
    editing.value = null;
};
</script>

<template>
    <Head title="Actas" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex items-center justify-between px-8 py-6">
                <h1 class="text-2xl text-slate-700">Actas</h1>
                <button v-if="can('minutes.create')" type="button" class="btn btn-primary" @click="openCreate">
                    <Plus />
                    Agregar acta
                </button>
            </div>

            <div class="px-8 pb-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de actas</h2>

                <div class="flex flex-wrap items-end gap-3 mt-4">
                    <div>
                        <label for="f-from" class="block text-xs text-slate-500 mb-1">Desde</label>
                        <input id="f-from" v-model="dateFrom" type="date" class="rounded-md border-gray-300 text-sm" @change="apply" />
                    </div>
                    <div>
                        <label for="f-to" class="block text-xs text-slate-500 mb-1">Hasta</label>
                        <input id="f-to" v-model="dateTo" type="date" class="rounded-md border-gray-300 text-sm" @change="apply" />
                    </div>
                    <div>
                        <label for="f-type" class="block text-xs text-slate-500 mb-1">Tipo</label>
                        <select id="f-type" v-model="type" class="rounded-md border-gray-300 text-sm" @change="apply">
                            <option value="">Todos los tipos</option>
                            <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="f-q" class="block text-xs text-slate-500 mb-1">Título</label>
                        <input id="f-q" v-model="q" type="search" placeholder="Buscar por título..." class="rounded-md border-gray-300 text-sm w-64" @input="onSearchInput" />
                    </div>
                    <button v-if="hasFilters()" type="button" class="text-sm text-primary pb-2" @click="clearFilters">Limpiar</button>
                </div>

                <p v-if="$page.props.errors.date_to || $page.props.errors.date_from" class="text-red-500 text-sm mt-2">
                    {{ $page.props.errors.date_to || $page.props.errors.date_from }}
                </p>

                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Fecha</th>
                                <th>Tipo</th>
                                <th>Título</th>
                                <th>Formato / tamaño</th>
                                <th>Registrada por</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="minute in minutes.data" :key="minute.id" class="border-t border-gray-200 text-gray-600">
                                <td class="whitespace-nowrap">{{ formatDate(minute.date) }}</td>
                                <td>{{ minute.type_label }}</td>
                                <td>{{ minute.title }}</td>
                                <td class="uppercase whitespace-nowrap">{{ minute.file_format }} · {{ formatSize(minute.file_size) }}</td>
                                <td>{{ minute.user ?? '—' }}</td>
                                <td class="text-slate-500 whitespace-nowrap">
                                    <button v-if="can('minutes.view')" type="button" class="btn-icon" aria-label="Ver detalle" @click="detail = minute; detailOpen = true">
                                        <Eye />
                                    </button>
                                    <button v-if="can('minutes.edit')" type="button" class="btn-icon" aria-label="Editar" @click="openEdit(minute)">
                                        <Pencil />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!minutes.data.length">
                                <td colspan="6" class="text-center text-gray-500">
                                    {{ hasFilters() ? 'Sin resultados con esos filtros.' : 'Aún no hay actas registradas.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="minutes.last_page > 1" class="flex flex-wrap gap-1 mt-4 text-sm">
                    <template v-for="(link, i) in minutes.links" :key="i">
                        <Link v-if="link.url" :href="link.url" preserve-state preserve-scroll
                            class="px-3 py-1 rounded border" :class="link.active ? 'bg-primary text-white border-primary' : 'border-gray-300'"
                            v-html="link.label" />
                        <span v-else class="px-3 py-1 rounded border border-gray-200 text-gray-400" v-html="link.label" />
                    </template>
                </div>
            </div>
        </div>

        <FormModal :open="showForm" :minute="editing" :types="types" @close="closeForm" />
        <DetailModal :open="detailOpen" :minute="detail" @close="detailOpen = false" @edit="openEdit" />
    </AuthenticatedLayout>
</template>
