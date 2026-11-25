<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { X, XCircle } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { useAuth } from '@/Composables/useAuth';

const props = defineProps({
    open: Boolean,
    member: { type: Object, default: null },
});

const emit = defineEmits(['close']);

const { can } = useAuth();

const processing = ref(false);
const error = ref('');

// Con pagos registrados no se puede eliminar: solo inactivar.
const hasPayments = computed(() => (props.member?.payments_count ?? 0) > 0);
const vehiclesCount = computed(() => props.member?.vehicles?.length ?? 0);
const assignmentsCount = computed(() => props.member?.lines_count ?? 0);

watch(() => props.open, (open) => {
    if (open) error.value = '';
});

const close = () => {
    if (processing.value) return;
    emit('close');
};

const options = {
    preserveScroll: true,
    onStart: () => (processing.value = true),
    onFinish: () => (processing.value = false),
};

const destroy = () => {
    if (!props.member) return;
    router.delete(route('members.destroy', props.member.id), {
        ...options,
        onSuccess: () => emit('close'),
        onError: (errors) => (error.value = errors.member ?? 'No se pudo eliminar al afiliado.'),
    });
};

const deactivate = () => {
    if (!props.member) return;
    router.patch(route('members.deactivate', props.member.id), {}, {
        ...options,
        onSuccess: () => emit('close'),
        onError: (errors) => (error.value = Object.values(errors)[0] ?? 'No se pudo inactivar al afiliado.'),
    });
};
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="close" class="relative z-10">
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
                            class="w-full max-w-lg min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all relative">

                            <DialogTitle as="h3"
                                class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-red-600 rounded-md text-white">
                                    <XCircle size="sm" />
                                </div>
                                Eliminar afiliado
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="close">
                                    <X />
                                </button>
                            </div>

                            <div v-if="member" class="mt-4 text-slate-700">
                                <p>
                                    <span class="font-medium">{{ member.person?.full_name }}</span>
                                    · CI {{ member.person?.ci }}
                                </p>

                                <!-- Con pagos: no se puede eliminar -->
                                <div v-if="hasPayments" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm">
                                    <p class="font-medium">No se puede eliminar a este afiliado.</p>
                                    <p class="mt-1">
                                        Tiene {{ member.payments_count }}
                                        {{ member.payments_count === 1 ? 'pago registrado' : 'pagos registrados' }} y
                                        el historial de pagos no se borra. Márcalo como inactivo para conservarlo.
                                    </p>
                                </div>

                                <!-- Sin pagos: se muestra qué se elimina -->
                                <div v-else class="mt-4 text-sm">
                                    <p>Esta acción es <span class="font-medium">permanente</span> y eliminará:</p>
                                    <ul class="mt-2 list-disc pl-6 space-y-1">
                                        <li>Sus datos personales (nombre, CI y teléfono).</li>
                                        <li>Su usuario de acceso al sistema.</li>
                                        <li>Su licencia de conducir{{ member.license ? '' : ' (no tiene registrada)' }}.</li>
                                        <li>{{ vehiclesCount }} {{ vehiclesCount === 1 ? 'vehículo' : 'vehículos' }}.</li>
                                        <li>
                                            {{ assignmentsCount }}
                                            {{ assignmentsCount === 1 ? 'asignación' : 'asignaciones' }} de líneas.
                                        </li>
                                    </ul>
                                    <p class="mt-3 text-slate-500">
                                        No tiene pagos registrados. Si solo quieres que deje de operar, es mejor marcarlo como inactivo.
                                    </p>
                                </div>

                                <p v-if="error" class="mt-4 text-error text-sm">{{ error }}</p>
                            </div>

                            <div class="pt-4 flex flex-wrap gap-2 justify-end border-t border-gray-300 mt-6">
                                <button type="button" class="btn btn-light" :disabled="processing" @click="close">
                                    Cancelar
                                </button>
                                <button
                                    v-if="can('members.edit') && member?.status !== 'inactivo'"
                                    type="button" class="btn btn-light" :disabled="processing" @click="deactivate">
                                    Inactivar
                                </button>
                                <button
                                    v-if="can('members.delete') && !hasPayments"
                                    type="button" class="btn bg-red-600 text-white hover:bg-red-700"
                                    :disabled="processing" @click="destroy">
                                    {{ processing ? 'Eliminando...' : 'Eliminar definitivamente' }}
                                </button>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
