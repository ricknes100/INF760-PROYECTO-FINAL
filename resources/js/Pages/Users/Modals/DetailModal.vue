<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { X, UserCircle } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';

const props = defineProps({
    open: Boolean,
    user: { type: Object, default: null },   // fila de la lista (solo se usa su id)
});

const emit = defineEmits(['close', 'edit']);

const { can } = useAuth();
const { formatDate } = useFormat();

const data = ref(null);
const loading = ref(false);
const error = ref('');

const MEMBER_STATUS = { activo: 'Activo', inactivo: 'Inactivo', suspendido: 'Suspendido' };

// Los datos se piden al abrir (así no viajan en la lista ni quedan desactualizados).
watch(() => [props.open, props.user?.id], async ([isOpen, id]) => {
    if (!isOpen || !id) return;
    data.value = null;
    error.value = '';
    loading.value = true;
    try {
        const response = await axios.get(route('users.show', id));
        data.value = response.data;
    } catch (e) {
        error.value = e.response?.status === 403
            ? 'No tienes permiso para ver este usuario.'
            : 'No se pudo cargar la información del usuario. Inténtalo de nuevo.';
    } finally {
        loading.value = false;
    }
}, { immediate: true });

const formatDateTime = (value) => {
    if (!value) return '—';
    const [d, t] = value.split(' ');
    return `${formatDate(d)} ${t}`;
};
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

                        <DialogPanel class="relative w-full max-w-2xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white"><UserCircle size="sm" /></div>
                                Información del usuario
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" aria-label="Cerrar" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <p v-if="loading" class="mt-6 text-sm text-slate-500" role="status">Cargando información...</p>
                            <p v-else-if="error" class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ error }}</p>

                            <div v-else-if="data" class="mt-4 text-slate-700">
                                <div class="flex items-center gap-4">
                                    <UserAvatar :photo-url="data.avatar_url" :name="data.name" size="lg" />
                                    <div>
                                        <h4 class="text-xl font-medium">{{ data.name }}</h4>
                                        <p class="text-sm text-slate-500">{{ data.email }}</p>
                                        <span class="badge mt-1" :class="data.active ? 'badge-success' : 'badge-danger'">{{ data.active ? 'Activo' : 'Inactivo' }}</span>
                                    </div>
                                </div>

                                <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                                    <div><dt class="text-slate-500">Rol</dt><dd>{{ data.role_label ?? '—' }}</dd></div>
                                    <div><dt class="text-slate-500">Último ingreso</dt><dd>{{ data.last_login_at ? formatDateTime(data.last_login_at) : 'Nunca' }}</dd></div>
                                    <div><dt class="text-slate-500">Creado el</dt><dd>{{ formatDateTime(data.created_at) }}</dd></div>
                                    <div>
                                        <dt class="text-slate-500">Contraseña</dt>
                                        <dd>{{ data.must_change_password ? 'Temporal: debe cambiarla al ingresar' : 'Definida por el usuario' }}</dd>
                                    </div>
                                </dl>

                                <!-- Datos de afiliado (solo con members.view) -->
                                <section v-if="data.member" class="mt-5">
                                    <h5 class="font-medium">Datos de afiliado</h5>
                                    <dl class="mt-2 grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                                        <div><dt class="text-slate-500">CI</dt><dd>{{ data.member.ci }}</dd></div>
                                        <div><dt class="text-slate-500">Nombre completo</dt><dd>{{ data.member.full_name }}</dd></div>
                                        <div><dt class="text-slate-500">Teléfono</dt><dd>{{ data.member.phone }}</dd></div>
                                        <div><dt class="text-slate-500">Estado de afiliado</dt><dd>{{ MEMBER_STATUS[data.member.status] ?? data.member.status }}</dd></div>
                                        <div><dt class="text-slate-500">Fecha de afiliación</dt><dd>{{ formatDate(data.member.affiliation_date) }}</dd></div>
                                        <div><dt class="text-slate-500">Vehículos</dt><dd>{{ data.member.vehicles_count }}</dd></div>
                                        <div><dt class="text-slate-500">Licencia</dt><dd>{{ data.member.license_number ?? '—' }}</dd></div>
                                        <div><dt class="text-slate-500">Vencimiento de licencia</dt><dd>{{ formatDate(data.member.license_expiration) }}</dd></div>
                                    </dl>
                                </section>

                                <!-- Permisos del rol (solo lectura) -->
                                <section class="mt-5">
                                    <h5 class="font-medium">Permisos del rol</h5>
                                    <ul v-if="data.permissions.length" class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 text-sm">
                                        <li v-for="group in data.permissions" :key="group.module" class="flex justify-between gap-2 border-b border-gray-100 py-1">
                                            <span class="font-medium">{{ group.label }}</span>
                                            <span class="text-slate-500 text-right">{{ group.actions.join(', ') }}</span>
                                        </li>
                                    </ul>
                                    <p v-else class="mt-2 text-sm text-slate-500">Este usuario no tiene permisos por su rol.</p>
                                </section>
                            </div>

                            <div class="mt-6 pt-4 border-t border-gray-300 flex justify-end gap-2">
                                <button v-if="can('users.edit') && data" type="button" class="px-4 py-2 rounded-md border border-slate-500"
                                    @click="$emit('edit', user)">Editar</button>
                                <button type="button" class="px-4 py-2 rounded-md bg-gray-100" @click="$emit('close')">Cerrar</button>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
