<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useFormat } from '@/Composables/useFormat';

defineProps({
    payments: Array,
    totalPending: Number,
    totalPaid: Number,
});

const { formatDate } = useFormat();
</script>

<template>
    <Head title="Mi estado de cuenta" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6">
                <h1 class="text-2xl text-slate-700">Mi estado de cuenta</h1>
            </div>
            <div class="px-8">
                <div class="flex gap-4 mb-4 text-slate-700">
                    <div class="rounded-lg border border-gray-200 px-4 py-3">
                        <p class="text-sm">Pendiente</p>
                        <p class="text-xl font-medium">Bs {{ totalPending.toFixed(2) }}</p>
                    </div>
                    <div class="rounded-lg border border-gray-200 px-4 py-3">
                        <p class="text-sm">Pagado</p>
                        <p class="text-xl font-medium">Bs {{ totalPaid.toFixed(2) }}</p>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Concepto</th>
                                <th>Monto (Bs)</th>
                                <th>Método</th>
                                <th>Fecha</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="payment in payments" :key="payment.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ payment.charge?.name }}</td>
                                <td>{{ payment.amount }}</td>
                                <td class="capitalize">{{ payment.payment_method }}</td>
                                <td>{{ formatDate(payment.date) }}</td>
                                <td class="capitalize">{{ payment.status }}</td>
                            </tr>
                            <tr v-if="!payments.length">
                                <td colspan="5" class="text-center text-gray-500">Sin cobros registrados.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
