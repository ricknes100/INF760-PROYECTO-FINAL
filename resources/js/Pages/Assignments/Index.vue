<script setup>
import { ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';

const props = defineProps({
    date: String,
    filters: Object,
    assignments: Array,
    totalAssigned: Number,
    perLine: Array,
    unassigned: Array,
    hasDay: Boolean,
    history: Object,
    generations: Array,
    lines: Array,
    schedule: Object,
});

const { can } = useAuth();
const { formatDate } = useFormat();

const selectedDate = ref(props.date);
const regenerating = ref(false);

const search = ref(props.filters.search);
const lineFilter = ref(props.filters.line);

// Consulta al servidor con fecha, búsqueda y línea (los filtros se conservan al cambiar de fecha).
const apply = () => {
    router.get(route('assignments.index'), {
        date: selectedDate.value,
        search: search.value || undefined,
        line: lineFilter.value || undefined,
    }, { preserveScroll: true, preserveState: true, replace: true });
};

const goToDate = () => apply();

let timer = null;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 300);
});
watch(lineFilter, apply);

const clearFilters = () => {
    search.value = '';
    lineFilter.value = '';
};

const formatDateTime = (value) => {
    if (!value) return '—';
    const [d, t] = value.split(' ');
    return `${formatDate(d)} ${t}`;
};

const regenerate = () => {
    if (!confirm(`¿Regenerar la asignación del ${formatDate(props.date)}? Las asignaciones actuales de ese día quedarán canceladas y se registrará tu nombre.`)) return;
    router.post(route('assignments.regenerate'), { date: props.date }, {
        preserveScroll: true,
        onStart: () => (regenerating.value = true),
        onFinish: () => (regenerating.value = false),
    });
};

const typeLabel = (type) => (type === 'regeneracion' ? 'Regeneración' : 'Automática');
</script>

<template>
    <Head title="Asignaciones" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6 flex items-center justify-between">
                <h1 class="text-2xl text-slate-700">Asignación de líneas</h1>
                <div class="flex items-center gap-2">
                    <input v-model="selectedDate" type="date" class="rounded-md border-gray-300 text-sm" @change="goToDate" />
                    <button
                        v-if="can('assignments.edit')"
                        type="button"
                        class="rounded-md bg-primary px-3 py-2 text-sm text-white disabled:opacity-50"
                        :disabled="regenerating"
                        @click="regenerate"
                    >
                        Regenerar este día
                    </button>
                </div>
            </div>

            <div class="px-8 pb-8 grid gap-6 text-slate-700">
                <div v-if="schedule.warning" role="alert"
                    class="rounded-lg border border-amber-300 bg-amber-50 text-amber-800 px-4 py-3 text-sm">
                    El programador no parece estar corriendo: ya pasó la hora programada ({{ schedule.time }}) y no hay asignación de hoy.
                </div>

                <div class="flex flex-wrap gap-6 text-sm rounded-lg border border-gray-200 px-4 py-3">
                    <p>Hora programada: <strong>{{ schedule.time }}</strong> <span class="text-gray-500">({{ schedule.timezone }})</span></p>
                    <p>
                        Última generación:
                        <strong v-if="schedule.last">{{ formatDateTime(schedule.last.created_at) }}</strong>
                        <strong v-else>—</strong>
                        <span v-if="schedule.last" class="text-gray-500">
                            · {{ typeLabel(schedule.last.type) }} · asignación del {{ formatDate(schedule.last.date) }}
                        </span>
                    </p>
                </div>

                <section>
                    <h2 class="font-medium mb-2">Asignación del {{ formatDate(date) }}</h2>

                    <div class="flex flex-wrap items-center gap-3 mb-3">
                        <input v-model="search" type="search" placeholder="Buscar por nombre o CI..."
                            class="rounded-md border-gray-300 text-sm w-64" aria-label="Buscar por nombre o CI" />
                        <select v-model="lineFilter" class="rounded-md border-gray-300 text-sm" aria-label="Filtrar por línea">
                            <option value="">Todas las líneas</option>
                            <option v-for="name in lines" :key="name" :value="name">Línea {{ name }}</option>
                        </select>
                        <button v-if="search || lineFilter" type="button" class="text-sm text-primary" @click="clearFilters">Limpiar filtros</button>
                        <span class="text-sm text-gray-500">{{ assignments.length }} de {{ totalAssigned }} afiliados</span>
                    </div>

                    <div v-if="perLine.length" class="flex flex-wrap gap-2 mb-3">
                        <button v-for="l in perLine" :key="l.name" type="button"
                            class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-sm"
                            :class="lineFilter === l.name ? 'border-primary bg-primary/10' : 'border-gray-300'"
                            @click="lineFilter = lineFilter === l.name ? '' : l.name">
                            <span class="inline-block size-3 rounded-full" :style="{ backgroundColor: '#' + l.color }"></span>
                            Línea {{ l.name }}: <strong>{{ l.total }}</strong>
                        </button>
                    </div>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Afiliado</th>
                                    <th>CI</th>
                                    <th>Placa</th>
                                    <th>Línea (ida y vuelta)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="a in assignments" :key="a.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ a.member }}</td>
                                    <td>{{ a.ci }}</td>
                                    <td>{{ a.plate ?? '—' }}</td>
                                    <td>
                                        <span class="inline-block size-3 rounded-full align-middle mr-2" :style="{ backgroundColor: '#' + a.line.color }"></span>
                                        Línea {{ a.line.name }}
                                    </td>
                                </tr>
                                <tr v-if="!assignments.length">
                                    <td colspan="4" class="text-center text-gray-500">
                                        {{ hasDay ? 'Sin resultados con esos filtros.' : 'Sin asignación para esta fecha.' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="hasDay">
                    <h2 class="font-medium mb-2">No asignados ({{ unassigned.length }})</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Afiliado</th>
                                    <th>CI</th>
                                    <th>Motivo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="u in unassigned" :key="u.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ u.member }}</td>
                                    <td>{{ u.ci }}</td>
                                    <td>{{ u.reason }}</td>
                                </tr>
                                <tr v-if="!unassigned.length">
                                    <td colspan="3" class="text-center text-gray-500">Todos los afiliados tienen línea este día.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">El motivo se calcula con el estado actual de cada afiliado.</p>
                </section>

                <section>
                    <h2 class="font-medium mb-2">Historial</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Afiliados asignados</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="day in history.data" :key="day.date" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ formatDate(day.date) }}</td>
                                    <td>{{ day.total }}</td>
                                    <td>
                                        <Link :href="route('assignments.index', { date: day.date })" class="text-primary" preserve-scroll>Ver</Link>
                                    </td>
                                </tr>
                                <tr v-if="!history.data.length">
                                    <td colspan="3" class="text-center text-gray-500">Aún no hay asignaciones generadas.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="history.prev_page_url || history.next_page_url" class="flex gap-4 mt-2 text-sm">
                        <Link v-if="history.prev_page_url" :href="history.prev_page_url" class="text-primary">← Anteriores</Link>
                        <Link v-if="history.next_page_url" :href="history.next_page_url" class="text-primary">Siguientes →</Link>
                    </div>
                </section>

                <section>
                    <h2 class="font-medium mb-2">Registro de generaciones</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Fecha asignada</th>
                                    <th>Tipo</th>
                                    <th>Afiliados</th>
                                    <th>Realizada por</th>
                                    <th>Registrada</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="g in generations" :key="g.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ formatDate(g.date) }}</td>
                                    <td>{{ typeLabel(g.type) }}</td>
                                    <td>{{ g.assigned_count }}</td>
                                    <td>{{ g.user ?? 'Sistema (programada)' }}</td>
                                    <td>{{ g.created_at }}</td>
                                </tr>
                                <tr v-if="!generations.length">
                                    <td colspan="5" class="text-center text-gray-500">Sin registros.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
