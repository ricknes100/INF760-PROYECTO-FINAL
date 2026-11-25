<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X, UserCircle } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

const props = defineProps({
    open: Boolean,
    // Si se recibe un usuario, el modal funciona en modo edición.
    user: { type: Object, default: null },
    roles: { type: Array, default: () => [] },   // roles asignables (el de afiliado no se asigna aquí)
});

const emit = defineEmits(['close']);

const ROLE_LABELS = { admin: 'Administrador', manager: 'Gerente (Directiva)', secretary: 'Secretario', member: 'Afiliado' };

const form = useForm({
    name: '',
    email: '',
    role: 'secretary',
    password: '',
    generate: false,
});

const showPassword = ref(false);

watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    showPassword.value = false;
    form.name = props.user?.name ?? '';
    form.email = props.user?.email ?? '';
    form.role = props.user?.is_member ? '' : (props.user?.role ?? 'secretary');
    form.password = '';
    form.generate = false;
});

const generate = () => {
    form.generate = true;
    form.password = '';
    form.clearErrors('password');
};

const typeInstead = () => {
    form.generate = false;
};

const submit = () => {
    const options = { preserveScroll: true, onSuccess: () => emit('close') };

    if (props.user) {
        form.transform((data) => ({ name: data.name, email: data.email, role: props.user.is_member ? undefined : data.role }))
            .put(route('users.update', props.user.id), options);
    } else {
        form.post(route('users.store'), options);
    }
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
                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white"><UserCircle size="sm" /></div>
                                {{ user ? 'Editar usuario' : 'Nuevo usuario' }}
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500 hover:text-slate-700" aria-label="Cerrar" @click="close">
                                    <X />
                                </button>
                            </div>

                            <form class="mt-4 space-y-4" autocomplete="off" @submit.prevent="submit">
                                <div>
                                    <label for="user-name" class="text-slate-600 mb-1 block text-sm">Nombre</label>
                                    <input id="user-name" v-model="form.name" type="text" maxlength="255" class="input w-full"
                                        :disabled="user?.is_member" required />
                                    <p v-if="user?.is_member" class="text-xs text-slate-500 mt-1">
                                        Es un afiliado: su nombre se toma de su registro de afiliado y no se edita aquí.
                                    </p>
                                    <p v-if="form.errors.name" class="text-red-500 text-xs mt-1">{{ form.errors.name }}</p>
                                </div>

                                <div>
                                    <label for="user-email" class="text-slate-600 mb-1 block text-sm">Correo electrónico</label>
                                    <input id="user-email" v-model="form.email" type="email" maxlength="255" class="input w-full" required />
                                    <p v-if="form.errors.email" class="text-red-500 text-xs mt-1">{{ form.errors.email }}</p>
                                </div>

                                <div>
                                    <label for="user-role" class="text-slate-600 mb-1 block text-sm">Rol</label>
                                    <select v-if="!user?.is_member" id="user-role" v-model="form.role" class="input w-full">
                                        <option v-for="r in roles" :key="r" :value="r">{{ ROLE_LABELS[r] ?? r }}</option>
                                    </select>
                                    <p v-else class="text-sm text-slate-700">{{ ROLE_LABELS.member }}
                                        <span class="text-xs text-slate-500">(el rol de un afiliado no se cambia desde aquí)</span>
                                    </p>
                                    <p v-if="form.errors.role" class="text-red-500 text-xs mt-1">{{ form.errors.role }}</p>
                                </div>

                                <!-- Contraseña inicial (solo al crear) -->
                                <div v-if="!user">
                                    <label for="user-password" class="text-slate-600 mb-1 block text-sm">Contraseña inicial</label>

                                    <div v-if="form.generate" class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-sm text-slate-600">
                                        Se generará una contraseña segura al guardar y se mostrará una sola vez.
                                        <button type="button" class="text-primary ml-1 hover:underline" @click="typeInstead">Escribirla yo</button>
                                    </div>
                                    <div v-else class="flex gap-2">
                                        <input id="user-password" v-model="form.password" :type="showPassword ? 'text' : 'password'"
                                            autocomplete="new-password" class="input w-full" placeholder="Mínimo 10 caracteres, con letras y números" />
                                        <button type="button" class="px-3 py-2 rounded-md border border-slate-400 text-sm whitespace-nowrap" @click="showPassword = !showPassword">
                                            {{ showPassword ? 'Ocultar' : 'Ver' }}
                                        </button>
                                        <button type="button" class="px-3 py-2 rounded-md bg-gray-100 text-sm" @click="generate">Generar</button>
                                    </div>
                                    <p v-if="form.errors.password" class="text-red-500 text-xs mt-1">{{ form.errors.password }}</p>
                                    <p class="text-xs text-slate-500 mt-1">El usuario deberá cambiarla al ingresar por primera vez.</p>
                                </div>

                                <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                    <button type="button" class="px-4 py-2 rounded-md bg-gray-100" @click="close">Cancelar</button>
                                    <button type="submit" class="px-4 py-2 rounded-md bg-blue-600 text-white disabled:opacity-50" :disabled="form.processing">
                                        {{ form.processing ? 'Guardando...' : 'Guardar' }}
                                    </button>
                                </div>
                            </form>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
