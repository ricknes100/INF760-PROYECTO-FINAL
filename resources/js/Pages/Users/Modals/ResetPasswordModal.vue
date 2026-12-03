<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X, UserCircle } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

const props = defineProps({
    open: Boolean,
    user: { type: Object, default: null },
});

const emit = defineEmits(['close']);

const form = useForm({ password: '', generate: true });
const showPassword = ref(false);

watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    form.password = '';
    form.generate = true;   // por defecto el sistema la genera
    showPassword.value = false;
});

const submit = () => {
    if (!props.user) return;
    form.post(route('users.reset-password', props.user.id), { preserveScroll: true, onSuccess: () => emit('close') });
};

const close = () => {
    form.clearErrors();
    emit('close');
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

                        <DialogPanel class="relative w-full max-w-lg min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <template v-if="user">
                                <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                    <div class="p-2 bg-primary rounded-md text-white"><UserCircle size="sm" /></div>
                                    Restablecer contraseña
                                </DialogTitle>

                                <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500 hover:text-slate-700" aria-label="Cerrar" @click="close">
                                        <X />
                                    </button>
                                </div>

                                <form class="mt-4 space-y-4" autocomplete="off" @submit.prevent="submit">
                                    <p class="text-sm text-slate-600">
                                        Nueva contraseña temporal para <strong>{{ user.name }}</strong> ({{ user.email }}).
                                        Se cerrarán sus sesiones abiertas y deberá cambiarla al ingresar.
                                    </p>

                                    <label class="flex items-center gap-2 text-sm text-slate-700">
                                        <input v-model="form.generate" type="checkbox" class="rounded border-gray-300" />
                                        Generar una contraseña segura (se muestra una sola vez)
                                    </label>

                                    <div v-if="!form.generate">
                                        <label for="reset-password" class="text-slate-600 mb-1 block text-sm">Nueva contraseña</label>
                                        <div class="flex gap-2">
                                            <input id="reset-password" v-model="form.password" :type="showPassword ? 'text' : 'password'"
                                                autocomplete="new-password" class="input w-full" placeholder="Mínimo 10 caracteres, con letras y números" />
                                            <button type="button" class="px-3 py-2 rounded-md border border-slate-400 text-sm" @click="showPassword = !showPassword">
                                                {{ showPassword ? 'Ocultar' : 'Ver' }}
                                            </button>
                                        </div>
                                        <p v-if="form.errors.password" class="text-red-500 text-xs mt-1">{{ form.errors.password }}</p>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="px-4 py-2 rounded-md bg-gray-100" @click="close">Cancelar</button>
                                        <button type="submit" class="px-4 py-2 rounded-md bg-blue-600 text-white disabled:opacity-50" :disabled="form.processing">
                                            {{ form.processing ? 'Guardando...' : 'Restablecer' }}
                                        </button>
                                    </div>
                                </form>
                            </template>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
