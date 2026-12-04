<script setup>
import { reactive, computed, watch } from 'vue';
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

// Filtros editables, precargados con los que el servidor aplicó (incluidos los valores por defecto).
const form = reactive({
    charge_id: props.filters.charge_id ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    method: props.filters.method ?? '',
    status: props.filters.status ?? '',
    member_status: props.filters.member_status ?? '',
    line: props.filters.line ?? '',
});

// Cada pestaña solo usa sus propios filtros.
const FILTER_KEYS = {
    payments: ['charge_id', 'date_from', 'date_to', 'method', 'status'],
    members: ['member_status'],
    assignments: ['date_from', 'date_to', 'line'],
};

// Valores no vacíos de los filtros de la pestaña actual.
const only = (source) => Object.fromEntries(
    FILTER_KEYS[props.tab].map(k => [k, source[k]]).filter(([, v]) => v !== '' && v !== null && v !== undefined)
);

const dirty = computed(() => FILTER_KEYS[props.tab].some(k => String(form[k] ?? '') !== String(props.filters[k] ?? '')));
// Las fechas AAAA-MM-DD se comparan como texto.
const rangeInvalid = computed(() => props.tab !== 'members' && !!form.date_from && !!form.date_to && form.date_to < form.date_from);

// Los pendientes no tienen método de pago.
watch(() => form.status, (status) => { if (status === 'pendiente') form.method = ''; }, { immediate: true });

// Aplicar y Limpiar no envían `page`: siempre vuelven a la página 1.
const apply = () => {
    if (rangeInvalid.value) return;
    // Si el servidor rechaza los filtros, se conserva lo escrito.
    router.get(route('reports.index'), { tab: props.tab, ...only(form) }, { preserveScroll: true, preserveState: 'errors', replace: true });
};
// Sin filtros, el servidor devuelve los valores por defecto.
const clear = () => router.get(route('reports.index'), { tab: props.tab }, { preserveScroll: true, replace: true });

// La exportación usa lo APLICADO (lo que muestra la pantalla), no lo que se está escribiendo.
const exportUrl = computed(() => route(`reports.${props.tab}.export`, only(props.filters)));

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
                            <select id="r-method" v-model="form.method" class="rounded-md border-gray-300 text-sm disabled:bg-gray-100"
                                :disabled="form.status === 'pendiente'" :aria-describedby="form.status === 'pendiente' ? 'r-method-help' : undefined">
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
                            <option value="activo">Activos</option>
                            <option value="inactivo">Inactivos</option>
                            <option value="suspendido">Suspendidos</option>
                            <option value="todos">Todos</option>
                        </select>
                    </div>

                    <fieldset v-if="tab === 'payments' || tab === 'assignments'" class="flex flex-wrap items-end gap-3">
                        <legend class="text-xs text-slate-500 mb-1">{{ tab === 'payments' ? 'Fecha del pago o del cobro' : 'Fecha de la asignación' }}</legend>
                        <div>
                            <label for="r-from" class="block text-xs text-slate-500 mb-1">Desde</label>
                            <input id="r-from" v-model="form.date_from" type="date" :max="form.date_to || undefined" :aria-invalid="rangeInvalid" class="rounded-md border-gray-300 text-sm" />
                        </div>
                        <div>
                            <label for="r-to" class="block text-xs text-slate-500 mb-1">Hasta</label>
                            <input id="r-to" v-model="form.date_to" type="date" :min="form.date_from || undefined" :aria-invalid="rangeInvalid" class="rounded-md border-gray-300 text-sm" />
                        </div>
                    </fieldset>

                    <div v-if="tab === 'assignments'">
                        <label for="r-line" class="block text-xs text-slate-500 mb-1">Línea</label>
                        <select id="r-line" v-model="form.line" class="rounded-md border-gray-300 text-sm">
                            <option value="">Todas</option>
                            <option v-for="l in assignments.lines" :key="l.id" :value="l.id">Línea {{ l.label }}</option>
                        </select>
                    </div>

                    <button type="submit" class="px-4 py-2 rounded-md bg-primary text-white text-sm disabled:opacity-50"
                        :class="{ 'ring-2 ring-offset-2 ring-primary font-semibold': dirty && !rangeInvalid }"
                        :disabled="rangeInvalid" :aria-describedby="rangeInvalid ? 'r-range-error' : undefined">Aplicar</button>
                    <button type="button" class="px-4 py-2 rounded-md bg-gray-100 text-sm" @click="clear">Limpiar</button>
                    <span v-if="dirty" role="status" class="self-center text-xs text-slate-500">Hay filtros sin aplicar</span>
                </form>

                <p v-if="tab === 'payments' && form.status === 'pendiente'" id="r-method-help" class="text-xs text-slate-500 mb-2">
                    Los pendientes aún no tienen método de pago.
                </p>
                <p v-if="rangeInvalid" id="r-range-error" class="text-danger text-sm mb-3">
                    La fecha «hasta» no puede ser anterior a «desde».
                </p>
                <p v-else-if="$page.props.errors && Object.keys($page.props.errors).length" role="alert" class="text-danger text-sm mb-3">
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
                                    <tr v-for="l in assignments.by_line" :key="l.id" class="border-t border-gray-200 text-gray-600">
                                        <td><span class="inline-block size-3 rounded-full align-middle mr-2" :style="{ backgroundColor: '#' + l.color }"></span>Línea {{ l.label }}</td>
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
