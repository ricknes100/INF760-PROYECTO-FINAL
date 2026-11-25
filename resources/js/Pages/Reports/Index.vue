<script setup>
import { reactive, computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useFormat } from '@/Composables/useFormat';

const props = defineProps({
    tab: String,
    filters: Object,
    payments: Object,      // solo viene la pestaña activa; las demás son null
    members: Object,
    assignments: Object,
});

const { formatDate, formatMoney } = useFormat();

const tabs = [
    { key: 'payments', label: 'Pagos' },
    { key: 'members', label: 'Afiliados' },
    { key: 'assignments', label: 'Asignaciones' },
];

// Filtros editables (se envían al servidor al aplicar).
const form = reactive({
    charge_id: props.filters.charge_id ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    method: props.filters.method ?? '',
    status: props.filters.status ?? '',
    member_status: props.filters.member_status ?? '',
    line: props.filters.line ?? '',
});

const clean = (extra = {}) =>
    Object.fromEntries(Object.entries({ ...form, ...extra }).filter(([, v]) => v !== '' && v !== null && v !== undefined));

// Cada pestaña solo usa sus propios filtros.
const FILTER_KEYS = {
    payments: ['charge_id', 'date_from', 'date_to', 'method', 'status'],
    members: ['member_status'],
    assignments: ['date_from', 'date_to', 'line'],
};

const activeFilters = computed(() =>
    Object.fromEntries(Object.entries(clean()).filter(([k]) => FILTER_KEYS[props.tab].includes(k)))
);

const apply = () => router.get(route('reports.index'), { tab: props.tab, ...activeFilters.value }, { preserveScroll: true, replace: true });

const clear = () => {
    FILTER_KEYS[props.tab].forEach(k => (form[k] = ''));
    router.get(route('reports.index'), { tab: props.tab }, { preserveScroll: true, replace: true });
};

const exportUrl = computed(() => route(`reports.${props.tab}.export`, activeFilters.value));

const statusLabel = (s) => (s === 'realizado' ? 'Realizado' : 'Pendiente');
const methodLabel = (m) => ({ efectivo: 'Efectivo', transferencia: 'Transferencia' }[m] ?? '—');
const memberStatusLabel = (s) => ({ activo: 'Activo', inactivo: 'Inactivo', suspendido: 'Suspendido' }[s] ?? s);

const page = computed(() => props[props.tab]);
</script>

<template>
    <Head title="Informes" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex items-center justify-between px-8 py-6">
                <h1 class="text-2xl text-slate-700">Informes</h1>
                <a :href="exportUrl" class="btn btn-primary">Exportar a Excel</a>
            </div>

            <div class="px-8 pb-8 text-slate-700">
                <!-- Pestañas -->
                <nav class="flex gap-2 border-b border-gray-200 mb-4" aria-label="Informes">
                    <Link v-for="t in tabs" :key="t.key" :href="route('reports.index', { tab: t.key })"
                        class="px-4 py-2 -mb-px border-b-2"
                        :class="tab === t.key ? 'border-primary text-primary font-medium' : 'border-transparent text-slate-500 hover:text-slate-700'">
                        {{ t.label }}
                    </Link>
                </nav>

                <!-- Filtros -->
                <form class="flex flex-wrap items-end gap-3 mb-4" @submit.prevent="apply">
                    <template v-if="tab === 'payments'">
                        <div>
                            <label for="r-charge" class="block text-xs text-slate-500 mb-1">Cobro</label>
                            <select id="r-charge" v-model="form.charge_id" class="rounded-md border-gray-300 text-sm">
                                <option value="">Todos los cobros</option>
                                <option v-for="c in payments.charges" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="r-method" class="block text-xs text-slate-500 mb-1">Método</label>
                            <select id="r-method" v-model="form.method" class="rounded-md border-gray-300 text-sm">
                                <option value="">Todos</option>
                                <option value="efectivo">Efectivo</option>
                                <option value="transferencia">Transferencia</option>
                            </select>
                        </div>
                        <div>
                            <label for="r-status" class="block text-xs text-slate-500 mb-1">Estado</label>
                            <select id="r-status" v-model="form.status" class="rounded-md border-gray-300 text-sm">
                                <option value="">Todos</option>
                                <option value="pendiente">Pendiente</option>
                                <option value="realizado">Realizado</option>
                            </select>
                        </div>
                    </template>

                    <div v-if="tab === 'members'">
                        <label for="r-mstatus" class="block text-xs text-slate-500 mb-1">Estado del afiliado</label>
                        <select id="r-mstatus" v-model="form.member_status" class="rounded-md border-gray-300 text-sm">
                            <option value="">Activos (por defecto)</option>
                            <option value="inactivo">Inactivos</option>
                            <option value="suspendido">Suspendidos</option>
                            <option value="todos">Todos</option>
                        </select>
                    </div>

                    <template v-if="tab === 'payments' || tab === 'assignments'">
                        <div>
                            <label for="r-from" class="block text-xs text-slate-500 mb-1">Desde</label>
                            <input id="r-from" v-model="form.date_from" type="date" class="rounded-md border-gray-300 text-sm" />
                        </div>
                        <div>
                            <label for="r-to" class="block text-xs text-slate-500 mb-1">Hasta</label>
                            <input id="r-to" v-model="form.date_to" type="date" class="rounded-md border-gray-300 text-sm" />
                        </div>
                    </template>

                    <div v-if="tab === 'assignments'">
                        <label for="r-line" class="block text-xs text-slate-500 mb-1">Línea</label>
                        <select id="r-line" v-model="form.line" class="rounded-md border-gray-300 text-sm">
                            <option value="">Todas</option>
                            <option v-for="name in assignments.lines" :key="name" :value="name">Línea {{ name }}</option>
                        </select>
                    </div>

                    <button type="submit" class="px-4 py-2 rounded-md bg-blue-600 text-white text-sm">Aplicar</button>
                    <button type="button" class="px-4 py-2 rounded-md bg-gray-100 text-sm" @click="clear">Limpiar</button>
                </form>

                <p v-if="$page.props.errors && Object.keys($page.props.errors).length" class="text-red-500 text-sm mb-3">
                    {{ Object.values($page.props.errors)[0] }}
                </p>

                <!-- ================= PAGOS ================= -->
                <section v-if="tab === 'payments'">
                    <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5 mb-4">
                        <div class="rounded-lg border border-gray-200 px-4 py-3">
                            <p class="text-xs text-slate-500">Cobrado</p><p class="text-xl font-medium">Bs {{ formatMoney(payments.totals.charged) }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 px-4 py-3">
                            <p class="text-xs text-slate-500">Pagado</p><p class="text-xl font-medium">Bs {{ formatMoney(payments.totals.paid) }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 px-4 py-3">
                            <p class="text-xs text-slate-500">Saldo</p><p class="text-xl font-medium">Bs {{ formatMoney(payments.totals.balance) }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 px-4 py-3">
                            <p class="text-xs text-slate-500">Efectivo ({{ payments.by_method.efectivo.count }})</p>
                            <p class="text-xl font-medium">Bs {{ formatMoney(payments.by_method.efectivo.total) }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 px-4 py-3">
                            <p class="text-xs text-slate-500">Transferencia ({{ payments.by_method.transferencia.count }})</p>
                            <p class="text-xl font-medium">Bs {{ formatMoney(payments.by_method.transferencia.total) }}</p>
                        </div>
                    </div>
                    <p class="text-xs text-slate-500 mb-2">
                        Los totales son de los {{ payments.totals.count }} pagos que cumplen los filtros (no solo de esta página).
                        La fecha es la del pago registrado (realizados) o la del cobro (pendientes).
                    </p>

                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Afiliado</th><th>CI</th><th>Cobro</th>
                                    <th class="text-right">Monto (Bs)</th><th class="text-right">Pagado (Bs)</th><th class="text-right">Saldo (Bs)</th>
                                    <th>Estado</th><th>Método</th><th>Fecha</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in payments.rows.data" :key="r.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ r.member }}</td><td>{{ r.ci }}</td><td>{{ r.charge }}</td>
                                    <td class="text-right">{{ formatMoney(r.amount) }}</td>
                                    <td class="text-right">{{ formatMoney(r.paid) }}</td>
                                    <td class="text-right">{{ formatMoney(r.balance) }}</td>
                                    <td>{{ statusLabel(r.status) }}</td><td>{{ methodLabel(r.method) }}</td>
                                    <td class="whitespace-nowrap">{{ formatDate(r.date) }}</td>
                                </tr>
                                <tr v-if="!payments.rows.data.length">
                                    <td colspan="9" class="text-center text-gray-500">Sin resultados con esos filtros.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- ================= AFILIADOS ================= -->
                <section v-if="tab === 'members'">
                    <p class="text-sm mb-3">
                        Total: <strong>{{ members.totals.members }}</strong> afiliados ({{ members.status === 'todos' ? 'todos los estados' : memberStatusLabel(members.status).toLowerCase() + 's' }})
                        · <strong>{{ members.totals.vehicles }}</strong> vehículos
                    </p>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>CI</th><th>Afiliado</th><th>Teléfono</th><th>Estado</th><th>Afiliación</th>
                                    <th>Licencia</th><th>Vencimiento</th><th class="text-right">Vehículos</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in members.rows.data" :key="r.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ r.ci }}</td><td>{{ r.member }}</td><td>{{ r.phone }}</td><td>{{ memberStatusLabel(r.status) }}</td>
                                    <td class="whitespace-nowrap">{{ formatDate(r.affiliation_date) }}</td>
                                    <td>{{ r.license ?? '—' }}</td>
                                    <td class="whitespace-nowrap">{{ formatDate(r.license_expiration) }}</td>
                                    <td class="text-right">{{ r.vehicles }}</td>
                                </tr>
                                <tr v-if="!members.rows.data.length">
                                    <td colspan="8" class="text-center text-gray-500">Sin resultados.</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-gray-300 font-medium">
                                    <td colspan="7">Total: {{ members.totals.members }} afiliados</td>
                                    <td class="text-right">{{ members.totals.vehicles }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>

                <!-- ================= ASIGNACIONES ================= -->
                <section v-if="tab === 'assignments'">
                    <p class="text-sm mb-3">
                        Del {{ formatDate(assignments.from) }} al {{ formatDate(assignments.to) }}:
                        <strong>{{ assignments.totals.assignments }}</strong> asignaciones a
                        <strong>{{ assignments.totals.members }}</strong> afiliados en <strong>{{ assignments.totals.days }}</strong> días.
                        Cada asignación es una línea completa (ida y vuelta).
                    </p>

                    <div class="grid gap-4 lg:grid-cols-2 mb-4">
                        <div class="overflow-hidden rounded-lg border border-gray-200">
                            <table>
                                <thead class="text-sm bg-primary/10"><tr><th>Línea</th><th class="text-right">Asignaciones</th></tr></thead>
                                <tbody>
                                    <tr v-for="l in assignments.by_line" :key="l.name" class="border-t border-gray-200 text-gray-600">
                                        <td><span class="inline-block size-3 rounded-full align-middle mr-2" :style="{ backgroundColor: '#' + l.color }"></span>Línea {{ l.name }}</td>
                                        <td class="text-right">{{ l.total }}</td>
                                    </tr>
                                    <tr v-if="!assignments.by_line.length"><td colspan="2" class="text-center text-gray-500">Sin asignaciones en el rango.</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="overflow-hidden rounded-lg border border-gray-200 max-h-64 overflow-y-auto">
                            <table>
                                <thead class="text-sm bg-primary/10 sticky top-0"><tr><th>Día</th><th class="text-right">Asignaciones</th></tr></thead>
                                <tbody>
                                    <tr v-for="d in assignments.by_day" :key="d.date" class="border-t border-gray-200 text-gray-600">
                                        <td>{{ formatDate(d.date) }}</td><td class="text-right">{{ d.total }}</td>
                                    </tr>
                                    <tr v-if="!assignments.by_day.length"><td colspan="2" class="text-center text-gray-500">Sin asignaciones en el rango.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <h2 class="font-medium mb-2">Detalle por afiliado</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10"><tr><th>Fecha</th><th>CI</th><th>Afiliado</th><th>Línea</th></tr></thead>
                            <tbody>
                                <tr v-for="r in assignments.rows.data" :key="r.id" class="border-t border-gray-200 text-gray-600">
                                    <td class="whitespace-nowrap">{{ formatDate(r.date) }}</td><td>{{ r.ci }}</td><td>{{ r.member }}</td><td>Línea {{ r.line }}</td>
                                </tr>
                                <tr v-if="!assignments.rows.data.length"><td colspan="4" class="text-center text-gray-500">Sin resultados.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Paginación (conserva los filtros) -->
                <div v-if="page.rows.last_page > 1" class="flex flex-wrap gap-1 mt-4 text-sm">
                    <template v-for="(link, i) in page.rows.links" :key="i">
                        <Link v-if="link.url" :href="link.url" preserve-scroll
                            class="px-3 py-1 rounded border" :class="link.active ? 'bg-primary text-white border-primary' : 'border-gray-300'"
                            v-html="link.label" />
                        <span v-else class="px-3 py-1 rounded border border-gray-200 text-gray-400" v-html="link.label" />
                    </template>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
