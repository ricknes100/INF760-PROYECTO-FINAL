<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Pencil, X, XCircle, Plus, User } from '@boxicons/vue';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';
import CreateModal from './Modals/CreateModal.vue';
import EditModal from './Modals/EditModal.vue';
import MemberPaymentModal from './Modals/MemberPaymentModal.vue';

const props = defineProps({
    charges: Object
});

const { can } = useAuth();
const { formatDate } = useFormat();

const showCreate    = ref(false)
const showPayments    = ref(false)

const editingCharge = ref(null);
const selectedCharge = ref(null);

const openEdit = (charge) => {
    editingCharge.value = charge
}

const closeEdit = () => {
    editingCharge.value = null
}

const openPayments = (charge) => {
    selectedCharge.value = charge;
    showPayments.value = true;
}
</script>

<template>

    <Head title="Cobros" />

    <AuthenticatedLayout>
        <div className="flex-1 content">
            <div className="flex items-center justify-between px-8 py-6">
                <h1 className="text-2xl text-slate-700">Cobros</h1>
                <button 
                    v-if="can('charges.create')"
                    @click="showCreate = true" 
                    class="btn btn-primary"
                >
                    <Plus />
                    Agregar cobro
                </button>
            </div>
            <div class="px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de cobros</h2>
                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Concepto</th>
                                <th>Descripción</th>
                                <th>Monto(Bs)</th>
                                <th>Fecha Registro</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="charge in charges" :key="charge.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ charge.name }}</td>
                                <td>{{ charge.description}}</td>
                                <td>{{ charge.amount}}</td>
                                <td>{{ formatDate(charge.created_at) }}</td>
                                <td class="text-slate-500">
                                    <button 
                                        v-if="can('charges.edit')"
                                        @click="openEdit(charge)"
                                        class="btn-icon">
                                        <Pencil />
                                    </button>

                                    <button
                                        v-if="can('payments.view')"
                                        @click="openPayments(charge)"
                                        class="btn-icon"
                                    >
                                        <User />
                                    </button>

                                    <button v-if="can('charges.delete')" class="btn-icon">
                                        <XCircle />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <CreateModal 
            :open="showCreate"
            @close="showCreate = false"
        />

        <MemberPaymentModal
            :open="showPayments"
            :charge="selectedCharge"
            @close="showPayments = false"
        />

        <EditModal
            :open="!!editingCharge"
            :charge="editingCharge"
            @close="closeEdit"
        />
        
    </AuthenticatedLayout>
</template>
