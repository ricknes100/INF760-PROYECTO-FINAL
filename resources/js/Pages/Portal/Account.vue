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
</script>

<template>
    <Head title="Mi estado de cuenta" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6 flex items-center justify-between">
                <h1 class="text-2xl text-slate-700">Mi estado de cuenta</h1>
                <a :href="route('portal.statement')" class="btn-primary px-4 py-2 rounded-lg text-sm">
                    Descargar PDF
                </a>
            </div>
            <div class="px-8">
                <div class="flex flex-wrap gap-4 mb-4 text-slate-700">
                    <div class="rounded-lg border border-gray-200 px-4 py-3">
                        <p class="text-sm">Cobrado</p>
                        <p class="text-xl font-medium">Bs {{ money(totals.charged) }}</p>
                    </div>
                    <div class="rounded-lg border border-gray-200 px-4 py-3">
                        <p class="text-sm">Pagado</p>
                        <p class="text-xl font-medium">Bs {{ money(totals.paid) }}</p>
                    </div>
                    <div class="rounded-lg border border-gray-200 px-4 py-3">
                        <p class="text-sm">Saldo</p>
                        <p class="text-xl font-medium">Bs {{ money(totals.balance) }}</p>
                    </div>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200">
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
                <div class="overflow-hidden rounded-lg border border-gray-200 mb-8">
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
                                        class="text-primary text-sm hover:underline">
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
