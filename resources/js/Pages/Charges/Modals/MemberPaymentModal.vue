<script setup>
import { ref, computed, watch } from 'vue';
import { User, X, Search } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import axios from 'axios';
import { useFormat } from '@/Composables/useFormat';

const props = defineProps({
    open: Boolean,
    charge: Object // Recibe el cobro seleccionado para buscar sus pagos
});

const emit = defineEmits(['close']);
const { formatDate } = useFormat();

// Estados de los datos
const payments = ref([]);
const loading = ref(false);

// Estados de los filtros
const searchQuery = ref('');
const statusFilter = ref(''); // Vacío significa "Todos"

// Cargar pagos desde el servidor cuando el modal se abra
watch(() => props.open, async (isOpen) => {
    if (isOpen && props.charge?.id) {
        loading.value = true;
        searchQuery.value = '';
        statusFilter.value = '';
        try {
            const response = await axios.get(route('charges.payments', props.charge.id));
            payments.value = response.data;
        } catch (error) {
            console.error("Error al cargar los pagos:", error);
        } finally {
            loading.value = false;
        }
    }
});

// Lógica de Filtrado y Búsqueda Reactiva (Client-side)
const filteredPayments = computed(() => {
    return payments.value.filter(payment => {
        // 1. Filtro por Estado
        const matchesStatus = !statusFilter.value || payment.status === statusFilter.value;

        // 2. Filtro por Buscador (Nombre, CI o Licencia)
        const person = payment.member?.person;
        const member = payment.member;
        const search = searchQuery.value.toLowerCase().trim();
        
        const matchesSearch = !search || 
            (person?.name?.toLowerCase().includes(search)) || // Reemplaza 'name' por la columna real de tu tabla people
            (person?.ci?.toLowerCase().includes(search)) ||
            (member?.license_id?.toLowerCase().includes(search));

        return matchesStatus && matchesSearch;
    });
});
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="$emit('close')" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">

                        <DialogPanel
                            class="w-4/5 max-w-4xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all relative">

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white flex items-center justify-center">
                                    <User size="sm" />
                                </div>
                                Control de Pagos - <span class="text-gray-500 font-normal">{{ charge?.name }}</span>
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-6 pr-6">
                                <button type="button" class="text-gray-400 hover:text-gray-600 dynamic-transition" @click="$emit('close')">
                                    <X class="w-6 h-6" />
                                </button>
                            </div>

                            <div class="w-full flex flex-col mt-6">
                                <div class="flex flex-col sm:flex-row gap-4 mb-6">
                                    <div class="relative flex-1">
                                        <input 
                                            v-model="searchQuery"
                                            type="text" 
                                            placeholder="Buscar por afiliado, CI o nro. licencia..." 
                                            class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent outline-none text-sm"
                                        />
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                            <Search class="w-4 h-4" />
                                        </div>
                                    </div>

                                    <div class="w-full sm:w-48">
                                        <select 
                                            v-model="statusFilter"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent outline-none text-sm bg-white"
                                        >
                                            <option value="">Todos los estados</option>
                                            <option value="pendiente">Pendientes</option>
                                            <option value="realizado">Realizados</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="w-full border border-gray-200 rounded-xl overflow-hidden mb-6">
                                    <div class="max-h-96 overflow-y-auto">
                                        <table class="w-full text-left border-collapse text-sm text-gray-600">
                                            <thead class="bg-gray-50 text-gray-700 uppercase text-xs tracking-wider sticky top-0 border-b border-gray-200">
                                                <tr>
                                                    <th class="px-6 py-3 font-semibold">Afiliado / CI</th>
                                                    <th class="px-6 py-3 font-semibold">Licencia</th>
                                                    <th class="px-6 py-3 font-semibold text-right">Monto(Bs.)</th>
                                                    <th class="px-6 py-3 font-semibold text-center">Estado</th>
                                                    <th class="px-6 py-3 font-semibold">Fecha Pago</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100 bg-white">
                                                <tr v-if="loading">
                                                    <td colspan="5" class="px-6 py-10 text-center text-gray-400">
                                                        Cargando listado de pagos...
                                                    </td>
                                                </tr>

                                                <tr v-else-if="filteredPayments.length === 0">
                                                    <td colspan="5" class="px-6 py-10 text-center text-gray-400">
                                                        No se encontraron pagos con los criterios seleccionados.
                                                    </td>
                                                </tr>

                                                <tr v-else v-for="payment in filteredPayments" :key="payment.id" class="hover:bg-gray-50/70 transition-colors">
                                                    <td class="px-6 py-4">
                                                        <div class="font-medium text-gray-950">
                                                            {{ payment.member?.person?.name }} {{ payment.member?.person.first_surname }}
                                                        </div>
                                                        <div class="text-xs text-gray-400">CI: {{ payment.member?.person_id }}</div>
                                                    </td>
                                                    <td class="px-6 py-4 text-gray-500">
                                                        {{ payment.member?.license_id }}
                                                    </td>
                                                    <td class="px-6 py-4 text-right font-medium text-gray-950">
                                                        {{ Number(payment.amount).toFixed(2) }}
                                                    </td>
                                                    <td class="px-6 py-4 text-center">
                                                        <span 
                                                            class="badge py-1 capitalize"
                                                            :class="payment.status === 'realizado' ? 'badge-success' : 'badge-warning'"
                                                        >
                                                            {{ payment.status }}
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 text-gray-500 whitespace-nowrap">
                                                        {{ formatDate(payment.date) }}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="pt-4 flex gap-2 justify-end border-t border-gray-200">
                                    <button 
                                        type="button" 
                                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors"
                                        @click="$emit('close')"
                                    >
                                        Cerrar
                                    </button>
                                </div>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>