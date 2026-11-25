<script setup>
import { ref, computed, watch } from 'vue';
import { User, X, Search } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import axios from 'axios';
import { useFormat } from '@/Composables/useFormat';
import { useAuth } from '@/Composables/useAuth';

const props = defineProps({
    open: Boolean,
    charge: Object // Recibe el cobro seleccionado para buscar sus pagos
});

const emit = defineEmits(['close']);
const { formatDate } = useFormat();
const { can } = useAuth();

// Estados de los datos
const payments = ref([]);
const loading = ref(false);

// Estados de los filtros
const searchQuery = ref('');
const statusFilter = ref(''); // Vacío significa "Todos"

const today = () => new Date().toLocaleDateString('en-CA'); // AAAA-MM-DD en hora local

const nombreCompleto = (person) =>
    [person?.name, person?.first_surname, person?.second_surname].filter(Boolean).join(' ');

// Mensajes y formulario de registro de pago
const flash = ref({ type: '', text: '' });
const registering = ref(null);     // pago al que se le registra el movimiento
const saving = ref(false);
const errors = ref({});
const form = ref({ amount: '', method: 'efectivo', reference: '', date: today(), observation: '' });

// Historial de movimientos (por pago)
const historyOpen = ref(null);
const history = ref({});           // { [paymentId]: movimientos }
const historyLoading = ref(false);

const loadPayments = async () => {
    loading.value = true;
    try {
        const response = await axios.get(route('charges.payments', props.charge.id));
        payments.value = response.data;
    } catch (error) {
        flash.value = { type: 'error', text: 'No se pudo cargar el listado de pagos.' };
    } finally {
        loading.value = false;
    }
};

// Cargar pagos desde el servidor cuando el modal se abra
watch(() => props.open, async (isOpen) => {
    if (isOpen && props.charge?.id) {
        searchQuery.value = '';
        statusFilter.value = '';
        flash.value = { type: '', text: '' };
        registering.value = null;
        historyOpen.value = null;
        history.value = {};
        await loadPayments();
    }
});

// No hay pagos parciales: se registra el pago completo mientras esté pendiente.
const canRegister = (payment) =>
    can('payments.create') && payment.status === 'pendiente' && Number(payment.balance) > 0;

const startRegister = (payment) => {
    registering.value = payment;
    historyOpen.value = null;
    errors.value = {};
    form.value = { amount: Number(payment.balance).toFixed(2), method: 'efectivo', reference: '', date: today(), observation: '' };
};

const submitRegister = async () => {
    if (saving.value || !registering.value) return; // evita el doble clic
    saving.value = true;
    errors.value = {};
    try {
        const { data } = await axios.post(route('payments.transactions.store', registering.value.id), {
            ...form.value,
            reference: form.value.method === 'transferencia' ? form.value.reference : null,
        });
        flash.value = { type: 'success', text: data.message };
        registering.value = null;
        await loadPayments();
    } catch (error) {
        if (error.response?.status === 422) {
            errors.value = Object.fromEntries(
                Object.entries(error.response.data.errors ?? {}).map(([k, v]) => [k, v[0]])
            );
        } else if (error.response?.status === 403) {
            flash.value = { type: 'error', text: 'No tienes permiso para registrar pagos.' };
            registering.value = null;
        } else {
            flash.value = { type: 'error', text: 'No se pudo registrar el pago. Inténtalo de nuevo.' };
        }
    } finally {
        saving.value = false;
    }
};

const toggleHistory = async (payment) => {
    if (historyOpen.value === payment.id) {
        historyOpen.value = null;
        return;
    }
    registering.value = null;
    historyOpen.value = payment.id;
    historyLoading.value = true;
    try {
        const { data } = await axios.get(route('payments.transactions.index', payment.id));
        history.value = { ...history.value, [payment.id]: data };
    } catch (error) {
        flash.value = { type: 'error', text: 'No se pudo cargar el historial del pago.' };
        historyOpen.value = null;
    } finally {
        historyLoading.value = false;
    }
};

// Lógica de Filtrado y Búsqueda Reactiva (Client-side)
const filteredPayments = computed(() => {
    return payments.value.filter(payment => {
        // 1. Filtro por Estado
        const matchesStatus = !statusFilter.value || payment.status === statusFilter.value;

        // 2. Filtro por Buscador (nombre, apellidos, CI o licencia)
        const person = payment.member?.person;
        const member = payment.member;
        const search = searchQuery.value.toLowerCase().trim();

        const matchesSearch = !search ||
            nombreCompleto(person).toLowerCase().includes(search) ||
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
                            class="w-11/12 max-w-6xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all relative">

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

                                <div v-if="flash.text" role="status"
                                    class="mb-4 rounded-lg px-4 py-2 text-sm"
                                    :class="flash.type === 'success' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800'">
                                    {{ flash.text }}
                                </div>

                                <div class="w-full border border-gray-200 rounded-xl overflow-hidden mb-6">
                                    <div class="max-h-96 overflow-y-auto">
                                        <table class="w-full text-left border-collapse text-sm text-gray-600">
                                            <thead class="bg-gray-50 text-gray-700 uppercase text-xs tracking-wider sticky top-0 border-b border-gray-200">
                                                <tr>
                                                    <th class="px-4 py-3 font-semibold">Afiliado / CI</th>
                                                    <th class="px-4 py-3 font-semibold">Licencia</th>
                                                    <th class="px-4 py-3 font-semibold text-right">Monto (Bs.)</th>
                                                    <th class="px-4 py-3 font-semibold text-right">Pagado</th>
                                                    <th class="px-4 py-3 font-semibold text-right">Saldo</th>
                                                    <th class="px-4 py-3 font-semibold text-center">Estado</th>
                                                    <th class="px-4 py-3 font-semibold">Fecha Pago</th>
                                                    <th class="px-4 py-3 font-semibold text-right">Acciones</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100 bg-white">
                                                <tr v-if="loading">
                                                    <td colspan="8" class="px-6 py-10 text-center text-gray-400">
                                                        Cargando listado de pagos...
                                                    </td>
                                                </tr>

                                                <tr v-else-if="filteredPayments.length === 0">
                                                    <td colspan="8" class="px-6 py-10 text-center text-gray-400">
                                                        No se encontraron pagos con los criterios seleccionados.
                                                    </td>
                                                </tr>

                                                <template v-else v-for="payment in filteredPayments" :key="payment.id">
                                                    <tr class="hover:bg-gray-50/70 transition-colors">
                                                        <td class="px-4 py-4">
                                                            <div class="font-medium text-gray-950">
                                                                {{ nombreCompleto(payment.member?.person) }}
                                                            </div>
                                                            <div class="text-xs text-gray-400">CI: {{ payment.member?.person_id }}</div>
                                                        </td>
                                                        <td class="px-4 py-4 text-gray-500">{{ payment.member?.license_id }}</td>
                                                        <td class="px-4 py-4 text-right font-medium text-gray-950">
                                                            {{ Number(payment.amount).toFixed(2) }}
                                                        </td>
                                                        <td class="px-4 py-4 text-right">{{ Number(payment.paid_amount).toFixed(2) }}</td>
                                                        <td class="px-4 py-4 text-right">{{ Number(payment.balance).toFixed(2) }}</td>
                                                        <td class="px-4 py-4 text-center">
                                                            <span
                                                                class="badge py-1 capitalize"
                                                                :class="payment.status === 'realizado' ? 'badge-success' : 'badge-warning'"
                                                            >
                                                                {{ payment.status }}
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-4 text-gray-500 whitespace-nowrap">
                                                            {{ payment.status === 'realizado' ? formatDate(payment.date) : '—' }}
                                                        </td>
                                                        <td class="px-4 py-4 text-right whitespace-nowrap">
                                                            <button v-if="canRegister(payment)" type="button"
                                                                class="px-3 py-1 text-xs font-medium text-white bg-primary rounded-lg hover:opacity-90"
                                                                @click="startRegister(payment)">
                                                                Registrar pago
                                                            </button>
                                                            <button v-if="payment.status === 'realizado'" type="button"
                                                                class="px-3 py-1 text-xs font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200"
                                                                @click="toggleHistory(payment)">
                                                                {{ historyOpen === payment.id ? 'Ocultar' : 'Ver comprobante' }}
                                                            </button>
                                                        </td>
                                                    </tr>

                                                    <tr v-if="registering?.id === payment.id" class="bg-gray-50">
                                                        <td colspan="8" class="px-6 py-4">
                                                            <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="submitRegister">
                                                                <div>
                                                                    <label class="block text-xs font-medium text-gray-700 mb-1">Monto (Bs.)</label>
                                                                    <input v-model="form.amount" type="text" readonly
                                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-gray-100" />
                                                                    <p v-if="errors.amount" class="text-xs text-red-600 mt-1">{{ errors.amount }}</p>
                                                                </div>
                                                                <div>
                                                                    <label class="block text-xs font-medium text-gray-700 mb-1">Método</label>
                                                                    <select v-model="form.method"
                                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                                                                        <option value="efectivo">Efectivo</option>
                                                                        <option value="transferencia">Transferencia</option>
                                                                    </select>
                                                                    <p v-if="errors.method" class="text-xs text-red-600 mt-1">{{ errors.method }}</p>
                                                                </div>
                                                                <div v-if="form.method === 'transferencia'">
                                                                    <label class="block text-xs font-medium text-gray-700 mb-1">Nro. de comprobante</label>
                                                                    <input v-model="form.reference" type="text" maxlength="50"
                                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" />
                                                                    <p v-if="errors.reference" class="text-xs text-red-600 mt-1">{{ errors.reference }}</p>
                                                                </div>
                                                                <div>
                                                                    <label class="block text-xs font-medium text-gray-700 mb-1">Fecha</label>
                                                                    <input v-model="form.date" type="date" :max="today()"
                                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" />
                                                                    <p v-if="errors.date" class="text-xs text-red-600 mt-1">{{ errors.date }}</p>
                                                                </div>
                                                                <div class="sm:col-span-2">
                                                                    <label class="block text-xs font-medium text-gray-700 mb-1">Observación (opcional)</label>
                                                                    <input v-model="form.observation" type="text" maxlength="100"
                                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" />
                                                                    <p v-if="errors.observation" class="text-xs text-red-600 mt-1">{{ errors.observation }}</p>
                                                                </div>
                                                                <div class="sm:col-span-2 flex justify-end gap-2">
                                                                    <button type="button"
                                                                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200"
                                                                        @click="registering = null">Cancelar</button>
                                                                    <button type="submit" :disabled="saving"
                                                                        class="px-4 py-2 text-sm text-white bg-primary rounded-lg hover:opacity-90 disabled:opacity-50">
                                                                        {{ saving ? 'Guardando...' : 'Confirmar pago' }}
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </td>
                                                    </tr>

                                                    <tr v-if="historyOpen === payment.id" class="bg-gray-50">
                                                        <td colspan="8" class="px-6 py-4 text-sm">
                                                            <p v-if="historyLoading" class="text-gray-400">Cargando historial...</p>
                                                            <p v-else-if="!(history[payment.id] ?? []).length" class="text-gray-400">Sin movimientos registrados.</p>
                                                            <ul v-else class="space-y-1">
                                                                <li v-for="t in history[payment.id]" :key="t.id">
                                                                    {{ formatDate(t.date) }} · Bs. {{ Number(t.amount).toFixed(2) }} ·
                                                                    <span class="capitalize">{{ t.method }}</span>
                                                                    <span v-if="t.reference"> · Comprobante {{ t.reference }}</span>
                                                                    <span v-if="t.observation"> · {{ t.observation }}</span>
                                                                    <span class="text-gray-400"> · Registrado por {{ t.registered_by_name ?? '—' }}</span>
                                                                    · <span class="font-medium">{{ t.receipt_number }}</span>
                                                                    <a :href="route('payment-transactions.receipt', t.id)" target="_blank" rel="noopener"
                                                                        class="ml-2 px-2 py-0.5 text-xs font-medium text-white bg-primary rounded hover:opacity-90">
                                                                        Recibo
                                                                    </a>
                                                                </li>
                                                            </ul>
                                                        </td>
                                                    </tr>
                                                </template>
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
