<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { RefreshCw } from '@boxicons/vue';
import { useAuth } from '@/Composables/useAuth';
import { useRoleLabels } from '@/Composables/useRoleLabels';
import { useFormat } from '@/Composables/useFormat';
import BarChart from '@/Components/charts/BarChart.vue';
import ChartCard from '@/Components/charts/ChartCard.vue';
import HBarList from '@/Components/charts/HBarList.vue';
import SegmentedBar from '@/Components/charts/SegmentedBar.vue';
import Sparkline from '@/Components/charts/Sparkline.vue';
import StatTile from '@/Components/charts/StatTile.vue';
import { dayLabel, monthLabel, monthLong } from '@/Components/charts/useChart';

// El servidor solo envía lo que el rol puede ver: aquí se dibuja lo que llegue.
const props = defineProps({
    blocks: Object,
    today: String,
    ranges: Object,                                  // { collection, days }
    charts: { type: Object, default: undefined },    // diferida: undefined mientras carga
});

const { user, can } = useAuth();
const { formatDate, formatMoney } = useFormat();
const money = (v) => `Bs ${formatMoney(v)}`;

const { roleLabel } = useRoleLabels();

// --- Actualización ---
const updatedAt = ref(Date.now());
const now = ref(Date.now());
const timer = setInterval(() => (now.value = Date.now()), 30000);
onBeforeUnmount(() => clearInterval(timer));
const updatedText = computed(() => {
    const minutes = Math.floor((now.value - updatedAt.value) / 60000);

    return minutes < 1 ? 'Actualizado hace un momento' : `Actualizado hace ${minutes} min`;
});
const refreshing = ref(false);
const refresh = () => router.reload({
    only: ['blocks', 'charts'],
    preserveScroll: true,
    onStart: () => (refreshing.value = true),
    onSuccess: () => { updatedAt.value = now.value = Date.now(); },
    onFinish: () => (refreshing.value = false),
});

// --- Rangos: recargan solo `charts` y quedan en la URL ---
const pending = ref(null);   // 'days' | 'collection'
const setRange = (key, value) => {
    const next = { ...props.ranges, [key]: value };
    router.get(route('dashboard'), { range_collection: next.collection, range_days: next.days }, {
        only: ['charts', 'ranges'], preserveScroll: true, preserveState: true, replace: true,
        onStart: () => (pending.value = key),
        onFinish: () => (pending.value = null),
    });
};
const DAY_RANGES = [7, 14, 30].map(v => ({ value: v, label: `${v} días` }));
const MONTH_RANGES = [3, 6, 12].map(v => ({ value: v, label: `${v} meses` }));

// --- Orden por rol ---
const ORDER = {
    manager: {
        tiles: ['month', 'delinquency', 'members', 'assignments'],
        cards: ['collection_monthly', 'charge_progress', 'assignments_by_line', 'minutes', 'shortcuts'],
    },
    secretary: {
        tiles: ['pending', 'paymentsToday', 'members', 'assignments'],
        cards: ['payments_daily', 'charge_progress', 'assignments_by_line'],
    },
    admin: {
        tiles: ['members', 'pending', 'paymentsToday', 'users', 'assignments'],
        cards: ['payments_daily', 'charge_progress', 'members_by_status', 'users_by_role', 'minutes', 'assignments_by_line'],
    },
    member: { tiles: ['account', 'myLine'], cards: ['my_payments_monthly', 'receipts'] },
};
// Lo que no esté en el orden del rol (permisos especiales) se agrega al final.
const ordered = (list, preferred) => [...preferred.filter(k => list.includes(k)), ...list.filter(k => !preferred.includes(k))];
const order = computed(() => ORDER[user.value.role] ?? { tiles: [], cards: [] });

const tiles = computed(() => {
    const b = props.blocks;

    return ordered([
        b.members && 'members', b.pending_charges && 'pending', b.payments_today && 'paymentsToday',
        b.month_collection && 'month', b.delinquency && 'delinquency', b.assignments_today && 'assignments',
        b.users && 'users', b.account && 'account', 'my_line' in b && 'myLine',
    ].filter(Boolean), order.value.tiles);
});

// Mientras carga se reservan las tarjetas según los permisos; luego, según las claves recibidas.
const chartKeys = computed(() => {
    if (props.charts) {
        return ['members_by_status', 'payments_daily', 'charge_progress', 'collection_monthly', 'assignments_by_line', 'users_by_role', 'my_payments_monthly']
            .filter(k => k in props.charts);
    }

    return [
        can('members.view') && can('users.view') && 'members_by_status',
        can('payments.create') && 'payments_daily',
        (can('payments.create') || can('reports.view')) && 'charge_progress',
        can('reports.view') && 'collection_monthly',
        can('assignments.view') && 'assignments_by_line',
        can('users.view') && 'users_by_role',
        can('account.view') && 'account' in props.blocks && 'my_payments_monthly',
    ].filter(Boolean);
});

const cards = computed(() => ordered([
    ...chartKeys.value,
    props.blocks.minutes_recent && 'minutes', props.blocks.shortcuts && 'shortcuts', props.blocks.my_receipts && 'receipts',
].filter(Boolean), order.value.cards));

const WIDE = ['my_payments_monthly', 'receipts'];
const span = (key) => (WIDE.includes(key) ? 'col-span-12' : 'col-span-12 lg:col-span-6');
const loading = (range) => !props.charts || (range !== undefined && pending.value === range);

// --- Datos de cada gráfico ---
const data = computed(() => props.charts ?? {});

const daily = computed(() => data.value.payments_daily ?? []);
const dailyHref = () => (can('charges.view') ? route('charges.index') : null);

const monthly = computed(() => data.value.collection_monthly ?? []);
const monthlySeries = computed(() => [
    { name: 'Efectivo', values: monthly.value.map(m => m.efectivo), color: 'var(--chart-cash)' },
    { name: 'Transferencia', values: monthly.value.map(m => m.transferencia), color: 'var(--chart-transfer)' },
]);
const monthlyHref = (i) => route('reports.index', { tab: 'payments', date_from: monthly.value[i].from, date_to: monthly.value[i].to });

const charges = computed(() => (data.value.charge_progress ?? []).map(c => ({
    key: c.id, label: c.label, value: c.charged, paid: c.paid,
    href: can('reports.view') ? route('reports.index', { tab: 'payments', charge_id: c.id })
        : can('charges.view') ? route('charges.index') : null,
})));

const byLine = computed(() => (data.value.assignments_by_line ?? []).map(l => ({
    key: l.id, label: `Línea ${l.label}`, value: l.total, color: '#' + l.color,
    href: can('assignments.view') ? route('assignments.index', { line: l.id }) : null,
})));

const byRole = computed(() => Object.entries(data.value.users_by_role?.by_role ?? {})
    .map(([role, total]) => ({ key: role, label: roleLabel(role), value: total, href: can('users.view') ? route('users.index') : null })));

const statusSegments = computed(() => {
    const s = data.value.members_by_status ?? {};

    return [
        { key: 'activo', label: 'Activos', value: s.activo ?? 0, color: 'var(--chart-strong)' },
        { key: 'inactivo', label: 'Inactivos', value: s.inactivo ?? 0, color: 'var(--chart-context)', ink: '#0f172a' },
        { key: 'suspendido', label: 'Suspendidos', value: s.suspendido ?? 0, color: 'var(--chart-soft)', ink: '#0f172a' },
    ];
});

const mine = computed(() => data.value.my_payments_monthly ?? []);

const accountPercent = computed(() => {
    const a = props.blocks.account;

    return a?.charged > 0 ? Math.min(100, Math.round((a.paid / a.charged) * 100)) : 0;
});
</script>

<template>
    <Head title="Principal" />

    <AuthenticatedLayout>
        <div class="flex-1 content min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3 px-4 py-4 sm:px-6 sm:py-6 lg:px-8">
                <div>
                    <h1 class="break-words text-xl text-slate-700 sm:text-2xl">Bienvenido, {{ user.name }}</h1>
                    <p class="text-xs text-slate-500">{{ roleLabel(user.role) }} · {{ formatDate(today) }}</p>
                </div>
                <div class="flex items-center gap-2 text-xs text-slate-500">
                    <span role="status">{{ refreshing ? 'Actualizando…' : updatedText }}</span>
                    <button type="button" class="chart-focus flex min-h-[44px] min-w-[44px] items-center justify-center rounded-md border border-slate-200 p-1.5 lg:min-h-0 lg:min-w-0" :disabled="refreshing"
                        aria-label="Actualizar el panel" title="Actualizar" @click="refresh">
                        <RefreshCw size="sm" :class="{ 'animate-spin motion-reduce:animate-none': refreshing }" />
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-12 gap-5 px-4 pb-8 text-slate-700 sm:px-6 lg:px-8">
                <!-- Indicadores: en su propia fila, para que ningún gráfico suba a ella -->
                <div class="col-span-12 grid grid-cols-12 gap-5">
                <div v-for="key in tiles" :key="key" class="col-span-12 grid min-w-0 sm:col-span-6 xl:col-span-3">
                    <StatTile v-if="key === 'members'" label="Afiliados activos" :value="blocks.members.active" :href="route('members.index')" />

                    <StatTile v-else-if="key === 'pending'" label="Cobros con saldo pendiente" :value="money(blocks.pending_charges.amount)"
                        :hint="`${blocks.pending_charges.count} cobros por pagar`" :href="can('charges.view') ? route('charges.index') : null" />

                    <StatTile v-else-if="key === 'paymentsToday'" label="Pagos registrados hoy" :value="blocks.payments_today.count"
                        :hint="money(blocks.payments_today.amount)" :href="can('charges.view') ? route('charges.index') : null" />

                    <StatTile v-else-if="key === 'month'" label="Recaudado del mes" :value="money(blocks.month_collection.amount)"
                        :delta="charts?.month_trend?.change_percent ?? null" :hint="`${blocks.month_collection.count} pagos`"
                        :href="route('reports.index', { tab: 'payments' })">
                        <Sparkline v-if="charts?.month_trend" class="mt-2" :points="charts.month_trend.daily" :format="money" label="Recaudación diaria del mes" />
                    </StatTile>

                    <StatTile v-else-if="key === 'delinquency'" label="Morosidad" :value="`${blocks.delinquency.percent}%`"
                        :hint="`Saldo ${money(blocks.delinquency.balance)} · ${blocks.delinquency.members} afiliados`"
                        :href="route('reports.index', { tab: 'payments', status: 'pendiente' })" />

                    <StatTile v-else-if="key === 'assignments'" label="Asignaciones de hoy" :value="blocks.assignments_today.count"
                        :hint="blocks.assignments_today.count ? '' : 'Aún no hay asignación para hoy.'" :href="route('assignments.index')">
                        <Sparkline v-if="charts?.assignments_trend" class="mt-2" :points="charts.assignments_trend" label="Asignaciones, últimos 14 días" />
                    </StatTile>

                    <StatTile v-else-if="key === 'users'" label="Usuarios activos" :value="blocks.users.active"
                        :hint="`Inactivos: ${blocks.users.inactive}`" :href="route('users.index')" />

                    <StatTile v-else-if="key === 'account'" label="Mi saldo pendiente" :value="money(blocks.account.balance)"
                        :hint="`Pagado ${money(blocks.account.paid)} de ${money(blocks.account.charged)} (${accountPercent}%)`" :href="route('portal.account')">
                        <div class="mt-2 h-2 overflow-hidden rounded bg-slate-100" role="progressbar" :aria-valuenow="accountPercent"
                            aria-valuemin="0" aria-valuemax="100" aria-label="Avance de pago">
                            <div class="h-full rounded-r bg-slate-700" :style="{ width: accountPercent + '%' }"></div>
                        </div>
                    </StatTile>

                    <StatTile v-else-if="key === 'myLine'" label="Mi línea de hoy" :value="blocks.my_line ? `Línea ${blocks.my_line.label}` : '—'"
                        :hint="blocks.my_line ? 'Ida y vuelta' : 'Hoy no tienes una línea asignada.'" :href="route('portal.line')">
                        <span v-if="blocks.my_line" class="mt-2 inline-block h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: '#' + blocks.my_line.color }"></span>
                    </StatTile>
                </div>
                </div>

                <!-- Gráficos y listas -->
                <div v-for="key in cards" :key="key" class="grid min-w-0" :class="span(key)">
                    <ChartCard v-if="key === 'collection_monthly'" title="Recaudación mensual" subtitle="En bolivianos, por método"
                        :description="`Recaudación mensual, últimos ${ranges.collection} meses`" :ranges="MONTH_RANGES"
                        :model-value="ranges.collection" @update:model-value="setRange('collection', $event)" :loading="loading('collection')"
                        :empty="monthly.some(m => m.efectivo || m.transferencia) ? '' : 'Aún no hay pagos en este periodo'"
                        :table="{ columns: ['Mes', 'Efectivo', 'Transferencia'], rows: monthly.map(m => [monthLong(m.month), money(m.efectivo), money(m.transferencia)]) }">
                        <BarChart :labels="monthly.map(m => monthLabel(m.month))" :titles="monthly.map(m => monthLong(m.month))" :series="monthlySeries"
                            :format="money" :href-builder="monthlyHref" :description="`Recaudación mensual, últimos ${ranges.collection} meses`" />
                    </ChartCard>

                    <ChartCard v-else-if="key === 'payments_daily'" title="Pagos registrados por día" subtitle="Monto en bolivianos"
                        :description="`Pagos registrados por día, últimos ${ranges.days} días`" :ranges="DAY_RANGES"
                        :model-value="ranges.days" @update:model-value="setRange('days', $event)" :loading="loading('days')"
                        :empty="daily.some(d => d.count) ? '' : 'Aún no hay pagos en este periodo'"
                        :table="{ columns: ['Día', 'Pagos', 'Monto'], rows: daily.map(d => [formatDate(d.date), d.count, money(d.amount)]) }">
                        <BarChart :labels="daily.map(d => dayLabel(d.date))" :series="[{ name: 'Monto', values: daily.map(d => d.amount) }]"
                            :extra="(i) => [{ label: 'Pagos', value: daily[i].count }]" :format="money" highlight-last
                            :href-builder="dailyHref" :description="`Pagos registrados por día, últimos ${ranges.days} días`" />
                    </ChartCard>

                    <ChartCard v-else-if="key === 'charge_progress'" title="Avance de cobro por concepto" subtitle="Porcentaje pagado de lo cobrado"
                        :loading="loading()" :empty="charges.length ? '' : 'Aún no hay cobros registrados'"
                        :table="{ columns: ['Concepto', 'Cobrado', 'Pagado', 'Saldo', '%'], rows: (data.charge_progress ?? []).map(c => [c.label, money(c.charged), money(c.paid), money(c.balance), `${c.percent}%`]) }">
                        <HBarList :items="charges" :format="money" meter />
                    </ChartCard>

                    <ChartCard v-else-if="key === 'assignments_by_line'" title="Asignaciones por línea" subtitle="Aprobadas, línea completa"
                        :description="`Asignaciones por línea, últimos ${ranges.days} días`" :ranges="DAY_RANGES"
                        :model-value="ranges.days" @update:model-value="setRange('days', $event)" :loading="loading('days')"
                        :empty="byLine.length ? '' : 'Aún no hay asignaciones en este periodo'"
                        :table="{ columns: ['Línea', 'Asignaciones'], rows: byLine.map(l => [l.label, l.value]) }">
                        <HBarList :items="byLine" value-label="Asignaciones" />
                    </ChartCard>

                    <ChartCard v-else-if="key === 'members_by_status'" title="Afiliados por estado" :loading="loading()"
                        :empty="statusSegments.some(s => s.value) ? '' : 'Aún no hay afiliados registrados'"
                        :table="{ columns: ['Estado', 'Afiliados'], rows: statusSegments.map(s => [s.label, s.value]) }">
                        <SegmentedBar :segments="statusSegments" />
                    </ChartCard>

                    <ChartCard v-else-if="key === 'users_by_role'" title="Usuarios activos por rol" :loading="loading()"
                        :empty="byRole.some(r => r.value) ? '' : 'Aún no hay usuarios activos'"
                        :table="{ columns: ['Rol', 'Usuarios'], rows: byRole.map(r => [r.label, r.value]) }">
                        <HBarList :items="byRole" value-label="Usuarios" />
                        <template #note>
                            <p v-if="charts" class="text-xs text-slate-500">Inactivos: {{ charts.users_by_role.inactive }}</p>
                        </template>
                    </ChartCard>

                    <ChartCard v-else-if="key === 'my_payments_monthly'" title="Mis pagos por mes" subtitle="Últimos 12 meses, en bolivianos"
                        :loading="loading()" :empty="mine.some(m => m.total) ? '' : 'Aún no hay pagos en este periodo'"
                        :table="{ columns: ['Mes', 'Pagado'], rows: mine.map(m => [monthLong(m.month), money(m.total)]) }">
                        <BarChart :labels="mine.map(m => monthLabel(m.month))" :titles="mine.map(m => monthLong(m.month))"
                            :series="[{ name: 'Pagado', values: mine.map(m => m.total) }]" :format="money" highlight-last
                            description="Mis pagos por mes, últimos 12 meses" />
                    </ChartCard>

                    <ChartCard v-else-if="key === 'minutes'" title="Últimas actas">
                        <template #actions><Link :href="route('minutes.index')" class="text-xs text-primary">Ver todas</Link></template>
                        <ul class="space-y-2 text-sm">
                            <li v-for="m in blocks.minutes_recent" :key="m.id" class="flex justify-between gap-2">
                                <span class="truncate">{{ m.title }}</span>
                                <span class="whitespace-nowrap text-slate-500">{{ formatDate(m.date) }}</span>
                            </li>
                            <li v-if="!blocks.minutes_recent.length" class="text-slate-400">Sin actas registradas.</li>
                        </ul>
                    </ChartCard>

                    <ChartCard v-else-if="key === 'shortcuts'" title="Informes">
                        <ul class="space-y-2 text-sm">
                            <li v-for="s in blocks.shortcuts" :key="s.tab">
                                <Link :href="route('reports.index', { tab: s.tab })" class="text-primary hover:underline">{{ s.label }}</Link>
                            </li>
                        </ul>
                    </ChartCard>

                    <ChartCard v-else-if="key === 'receipts'" title="Mis últimos recibos">
                        <template #actions><Link :href="route('portal.account')" class="inline-flex min-h-[44px] items-center text-xs text-primary lg:min-h-0">Ver todos</Link></template>
                        <ul class="space-y-2 text-sm">
                            <li v-for="r in blocks.my_receipts" :key="r.id" class="flex min-w-0 flex-col sm:flex-row sm:justify-between sm:gap-2">
                                <a :href="route('payment-transactions.receipt', r.id)" target="_blank" rel="noopener"
                                    class="inline-flex min-h-[44px] min-w-0 items-center break-all text-primary hover:underline lg:min-h-0">{{ r.receipt_number }}</a>
                                <span class="break-words text-slate-500">{{ formatDate(r.date) }} · {{ money(r.amount) }}</span>
                            </li>
                            <li v-if="!blocks.my_receipts.length" class="text-slate-400">Aún no tienes recibos.</li>
                        </ul>
                    </ChartCard>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
