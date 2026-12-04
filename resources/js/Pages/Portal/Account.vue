<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useFormat } from '@/Composables/useFormat';

defineProps({
    items: Array,      // cobros: monto, pagado, saldo y estado
    receipts: Array,   // recibos emitidos
    totals: Object,    // cobrado, pagado (suma de movimientos) y saldo
});

const { formatDate } = useFormat();
const money = (value) => Number(value ?? 0).toFixed(2);
// Punto de color del estado; el texto va en gris oscuro para mantener el contraste.
const statusDot = (status) => (status === 'realizado' ? 'bg-[#16a34a]' : 'bg-[#d97706]');
</script>

<template>
    <Head title="Mi estado de cuenta" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:py-6 lg:px-8">
                <h1 class="text-xl text-slate-700 sm:text-2xl">Mi estado de cuenta</h1>
                <a :href="route('portal.statement')" class="btn btn-primary w-full justify-center sm:w-auto">
                    Descargar PDF
                </a>
            </div>
            <div class="px-4 sm:px-6 lg:px-8">
                <div class="mb-4 grid grid-cols-1 gap-3 text-slate-700 min-[420px]:grid-cols-3 lg:max-w-2xl">
                    <div class="min-w-0 rounded-lg border border-gray-200 px-3 py-3 sm:px-4">
                        <p class="text-sm">Cobrado</p>
                        <p class="break-words text-lg font-medium tabular-nums sm:text-xl">Bs {{ money(totals.charged) }}</p>
                    </div>
                    <div class="min-w-0 rounded-lg border border-gray-200 px-3 py-3 sm:px-4">
                        <p class="text-sm">Pagado</p>
                        <p class="break-words text-lg font-medium tabular-nums sm:text-xl">Bs {{ money(totals.paid) }}</p>
                    </div>
                    <div class="min-w-0 rounded-lg border border-gray-200 px-3 py-3 sm:px-4">
                        <p class="text-sm">Saldo</p>
                        <p class="break-words text-lg font-medium tabular-nums sm:text-xl">Bs {{ money(totals.balance) }}</p>
                    </div>
                </div>

                <!-- Celular: tarjetas -->
                <ul class="space-y-3 md:hidden">
                    <li v-for="item in items" :key="item.id" class="rounded-xl border border-slate-200 p-4 text-slate-700">
                        <div class="flex items-start justify-between gap-3">
                            <p class="min-w-0 break-words font-semibold leading-6">{{ item.concept }}</p>
                            <span class="flex shrink-0 items-center gap-1.5 text-sm capitalize">
                                <span class="h-2.5 w-2.5 rounded-full" :class="statusDot(item.status)" aria-hidden="true"></span>{{ item.status }}
                            </span>
                        </div>
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-sm tabular-nums">
                            <div v-for="[label, value] in [['Monto', item.amount], ['Pagado', item.paid], ['Saldo', item.balance]]" :key="label" class="min-w-0">
                                <dt class="text-xs text-slate-500">{{ label }}</dt>
                                <dd class="break-words">Bs {{ money(value) }}</dd>
                            </div>
                        </dl>
                    </li>
                    <li v-if="!items.length" class="rounded-xl border border-slate-200 p-4 text-center text-slate-500">Sin cobros registrados.</li>
                </ul>

                <div class="hidden overflow-x-auto rounded-lg border border-gray-200 md:block">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Concepto</th>
                                <th>Monto (Bs)</th>
                                <th>Pagado (Bs)</th>
                                <th>Saldo (Bs)</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in items" :key="item.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ item.concept }}</td>
                                <td>{{ money(item.amount) }}</td>
                                <td>{{ money(item.paid) }}</td>
                                <td>{{ money(item.balance) }}</td>
                                <td class="capitalize">{{ item.status }}</td>
                            </tr>
                            <tr v-if="!items.length">
                                <td colspan="5" class="text-center text-gray-500">Sin cobros registrados.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h2 class="text-lg text-slate-700 mt-8 mb-2">Mis recibos</h2>
                <ul class="mb-8 space-y-3 md:hidden">
                    <li v-for="receipt in receipts" :key="receipt.id" class="rounded-xl border border-slate-200 p-4 text-slate-700">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <p class="min-w-0 break-all font-semibold">{{ receipt.receipt_number }}</p>
                            <p class="text-sm text-slate-500">{{ formatDate(receipt.date) }}</p>
                        </div>
                        <p class="break-words">{{ receipt.concept }}</p>
                        <p class="flex justify-between gap-3 text-sm">
                            <span class="capitalize text-slate-500">{{ receipt.method }}</span>
                            <span class="font-medium tabular-nums">Bs {{ money(receipt.amount) }}</span>
                        </p>
                        <a :href="route('payment-transactions.receipt', receipt.id)" target="_blank" rel="noopener"
                            class="btn btn-outline-primary mt-2 w-full justify-center" :aria-label="`Descargar recibo ${receipt.receipt_number}`">
                            Descargar
                        </a>
                    </li>
                    <li v-if="!receipts.length" class="rounded-xl border border-slate-200 p-4 text-center text-slate-500">Aún no tienes recibos emitidos.</li>
                </ul>

                <div class="mb-8 hidden overflow-x-auto rounded-lg border border-gray-200 md:block">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Recibo</th>
                                <th>Fecha</th>
                                <th>Concepto</th>
                                <th>Método</th>
                                <th>Monto (Bs)</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="receipt in receipts" :key="receipt.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ receipt.receipt_number }}</td>
                                <td>{{ formatDate(receipt.date) }}</td>
                                <td>{{ receipt.concept }}</td>
                                <td class="capitalize">{{ receipt.method }}</td>
                                <td>{{ money(receipt.amount) }}</td>
                                <td>
                                    <a :href="route('payment-transactions.receipt', receipt.id)" target="_blank" rel="noopener"
                                        class="inline-flex min-h-[44px] items-center text-primary text-sm hover:underline lg:min-h-0">
                                        Descargar
                                    </a>
                                </td>
                            </tr>
                            <tr v-if="!receipts.length">
                                <td colspan="6" class="text-center text-gray-500">Aún no tienes recibos emitidos.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
