<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';

// El servidor solo envía los bloques que el rol puede ver: aquí se muestra lo que llegue.
defineProps({
    blocks: Object,
    today: String,
});

const { user } = useAuth();
const { formatDate, formatMoney } = useFormat();

const roleLabels = {
    admin: 'Administrador',
    manager: 'Directiva (Gerente)',
    secretary: 'Secretario',
    member: 'Afiliado',
};
</script>

<template>
    <Head title="Principal" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6">
                <h1 class="text-2xl text-slate-700">Bienvenido, {{ user.name }}</h1>
                <p class="text-sm text-slate-500">{{ roleLabels[user.role] ?? user.role }} · {{ formatDate(today) }}</p>
            </div>

            <div class="px-8 pb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 text-slate-700">
                <!-- Afiliados -->
                <Link v-if="blocks.members" :href="route('members.index')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Afiliados activos</p>
                    <p class="text-3xl font-semibold">{{ blocks.members.active }}</p>
                    <p v-if="blocks.members.inactive !== undefined" class="text-sm text-slate-500 mt-1">
                        Inactivos: {{ blocks.members.inactive }} · Suspendidos: {{ blocks.members.suspended }}
                    </p>
                </Link>

                <!-- Cobros pendientes (secretario y admin) -->
                <Link v-if="blocks.pending_charges" :href="route('charges.index')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Cobros con saldo pendiente</p>
                    <p class="text-3xl font-semibold">Bs {{ formatMoney(blocks.pending_charges.amount) }}</p>
                    <p class="text-sm text-slate-500 mt-1">{{ blocks.pending_charges.count }} cobros por pagar</p>
                </Link>

                <Link v-if="blocks.payments_today" :href="route('charges.index')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Pagos registrados hoy</p>
                    <p class="text-3xl font-semibold">{{ blocks.payments_today.count }}</p>
                    <p class="text-sm text-slate-500 mt-1">Bs {{ formatMoney(blocks.payments_today.amount) }}</p>
                </Link>

                <!-- Recaudación y morosidad (gerente y admin) -->
                <Link v-if="blocks.month_collection" :href="route('reports.index', { tab: 'payments' })" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Recaudado del mes</p>
                    <p class="text-3xl font-semibold">Bs {{ formatMoney(blocks.month_collection.amount) }}</p>
                    <p class="text-sm text-slate-500 mt-1">{{ blocks.month_collection.count }} pagos</p>
                </Link>

                <Link v-if="blocks.delinquency" :href="route('reports.index', { tab: 'payments', status: 'pendiente' })" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Morosidad</p>
                    <p class="text-3xl font-semibold">{{ blocks.delinquency.percent }}%</p>
                    <p class="text-sm text-slate-500 mt-1">
                        Saldo Bs {{ formatMoney(blocks.delinquency.balance) }} de Bs {{ formatMoney(blocks.delinquency.charged) }}
                        · {{ blocks.delinquency.members }} afiliados con saldo
                    </p>
                </Link>

                <!-- Asignaciones -->
                <Link v-if="blocks.assignments_today" :href="route('assignments.index')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Asignaciones de hoy</p>
                    <p class="text-3xl font-semibold">{{ blocks.assignments_today.count }}</p>
                    <p v-if="!blocks.assignments_today.count" class="text-sm text-slate-500 mt-1">Aún no hay asignación para hoy.</p>
                </Link>

                <!-- Usuarios (admin) -->
                <Link v-if="blocks.users" :href="route('users.index')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Usuarios activos</p>
                    <p class="text-3xl font-semibold">{{ blocks.users.active }}</p>
                    <p class="text-sm text-slate-500 mt-1">
                        <template v-for="(total, role) in blocks.users.by_role" :key="role">{{ roleLabels[role] ?? role }}: {{ total }} · </template>
                        Inactivos: {{ blocks.users.inactive }}
                    </p>
                </Link>

                <!-- Actas recientes (gerente y admin) -->
                <div v-if="blocks.minutes_recent" class="rounded-lg border border-gray-200 p-4 sm:col-span-2 xl:col-span-1">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-slate-500">Últimas actas</p>
                        <Link :href="route('minutes.index')" class="text-sm text-primary">Ver todas</Link>
                    </div>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li v-for="m in blocks.minutes_recent" :key="m.id" class="flex justify-between gap-2">
                            <span class="truncate">{{ m.title }}</span>
                            <span class="text-slate-500 whitespace-nowrap">{{ formatDate(m.date) }}</span>
                        </li>
                        <li v-if="!blocks.minutes_recent.length" class="text-slate-500">Sin actas registradas.</li>
                    </ul>
                </div>

                <!-- Accesos directos a Informes (gerente y admin) -->
                <div v-if="blocks.shortcuts" class="rounded-lg border border-gray-200 p-4">
                    <p class="text-sm text-slate-500">Informes</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li v-for="s in blocks.shortcuts" :key="s.tab">
                            <Link :href="route('reports.index', { tab: s.tab })" class="text-primary hover:underline">{{ s.label }}</Link>
                        </li>
                    </ul>
                </div>

                <!-- Afiliado: solo lo suyo -->
                <Link v-if="blocks.account" :href="route('portal.account')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Mi saldo pendiente</p>
                    <p class="text-3xl font-semibold">Bs {{ formatMoney(blocks.account.balance) }}</p>
                    <p class="text-sm text-slate-500 mt-1">Pagado Bs {{ formatMoney(blocks.account.paid) }} de Bs {{ formatMoney(blocks.account.charged) }}</p>
                </Link>

                <Link v-if="'my_line' in blocks" :href="route('portal.line')" class="rounded-lg border border-gray-200 p-4 hover:border-primary">
                    <p class="text-sm text-slate-500">Mi línea de hoy</p>
                    <template v-if="blocks.my_line">
                        <p class="text-3xl font-semibold" :style="{ color: '#' + blocks.my_line.color }">Línea {{ blocks.my_line.label }}</p>
                        <p class="text-sm text-slate-500 mt-1">Ida y vuelta</p>
                    </template>
                    <p v-else class="text-sm text-slate-500 mt-1">Hoy no tienes una línea asignada.</p>
                </Link>

                <div v-if="blocks.my_receipts" class="rounded-lg border border-gray-200 p-4 sm:col-span-2 xl:col-span-1">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-slate-500">Mis últimos recibos</p>
                        <Link :href="route('portal.account')" class="text-sm text-primary">Ver todos</Link>
                    </div>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li v-for="r in blocks.my_receipts" :key="r.id" class="flex justify-between gap-2">
                            <a :href="route('payment-transactions.receipt', r.id)" target="_blank" rel="noopener" class="text-primary hover:underline">{{ r.receipt_number }}</a>
                            <span class="text-slate-500">{{ formatDate(r.date) }} · Bs {{ formatMoney(r.amount) }}</span>
                        </li>
                        <li v-if="!blocks.my_receipts.length" class="text-slate-500">Aún no tienes recibos.</li>
                    </ul>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
