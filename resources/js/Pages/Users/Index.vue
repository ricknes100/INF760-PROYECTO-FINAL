<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { Plus, Pencil, Eye, Search } from '@boxicons/vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import UserActionsMenu from './UserActionsMenu.vue';
import UserFormModal from './Modals/UserFormModal.vue';
import ResetPasswordModal from './Modals/ResetPasswordModal.vue';
import DetailModal from './Modals/DetailModal.vue';

const props = defineProps({
    users: Object,
    filters: Object,
    assignableRoles: Array,
    roles: Array,
    initialPassword: Object,   // { name, email, password } solo justo después de generarla; null si no
});

const { can } = useAuth();
const page = usePage();

const ROLE_LABELS = { admin: 'Administrador', manager: 'Gerente (Directiva)', secretary: 'Secretario', member: 'Afiliado' };

const formatLastLogin = (value) => {
    if (!value) return 'Nunca';
    const [d, t] = value.split(' ');
    const [y, m, day] = d.split('-');
    return `${day}/${m}/${y} ${t}`;
};

// --- Filtros ---
const q = ref(props.filters.q);
const role = ref(props.filters.role);
const status = ref(props.filters.status);
let timer = null;

const apply = () => router.get(route('users.index'), {
    q: q.value.trim() || undefined,
    role: role.value || undefined,
    status: status.value || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const onSearch = () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 300);
};

const clearFilters = () => {
    clearTimeout(timer);
    q.value = '';
    role.value = '';
    status.value = '';
    apply();
};

const hasFilters = computed(() => q.value.trim() !== '' || role.value !== '' || status.value !== '');
onBeforeUnmount(() => clearTimeout(timer));

// --- Mensajes ---
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.user);

// --- Contraseña mostrada una sola vez ---
const shownPassword = ref(props.initialPassword ?? null);
const copied = ref(false);

watch(() => props.initialPassword, (value) => {
    shownPassword.value = value ?? null;
    copied.value = false;
});

const copyPassword = async () => {
    try {
        await navigator.clipboard.writeText(shownPassword.value.password);
        copied.value = true;
    } catch {
        copied.value = false;
        window.prompt('Copia la contraseña (Ctrl+C):', shownPassword.value.password);
    }
};

const dismissPassword = () => {
    shownPassword.value = null;
};

// --- Modales y acciones ---
const showForm = ref(false);
const editing = ref(null);
const resetting = ref(null);
const resettingOpen = ref(false);   // separado del dato: se conserva durante la animación de cierre
const viewing = ref(null);

const openCreate = () => {
    editing.value = null;
    showForm.value = true;
};

const openEdit = (user) => {
    viewing.value = null;
    editing.value = user;
    showForm.value = true;
};

const toggleActive = (user) => {
    const text = user.active
        ? `¿Desactivar a ${user.name}? No podrá iniciar sesión y se cerrarán sus sesiones abiertas.`
        : `¿Activar a ${user.name}?`;
    if (!confirm(text)) return;
    router.patch(route('users.toggle-active', user.id), {}, { preserveScroll: true });
};

const remove = (user) => {
    if (!confirm(`¿Eliminar definitivamente a ${user.name}? Esta acción no se puede deshacer.`)) return;
    router.delete(route('users.destroy', user.id), { preserveScroll: true });
};
</script>

<template>
    <Head title="Usuarios" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex items-center justify-between px-8 py-6">
                <h1 class="text-2xl text-slate-700">Usuarios</h1>
                <button v-if="can('users.create')" type="button" class="btn btn-primary" @click="openCreate">
                    <Plus />
                    Agregar usuario
                </button>
            </div>

            <div class="px-8 pb-8">
                <!-- Contraseña generada: se muestra UNA sola vez -->
                <div v-if="shownPassword" role="alert" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="font-medium">Contraseña temporal de {{ shownPassword.name }} ({{ shownPassword.email }})</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <code class="rounded bg-white px-3 py-1 text-base border border-amber-200 select-all">{{ shownPassword.password }}</code>
                        <button type="button" class="px-3 py-1 rounded-md bg-blue-600 text-white" @click="copyPassword">
                            {{ copied ? 'Copiada' : 'Copiar' }}
                        </button>
                        <button type="button" class="px-3 py-1 rounded-md bg-gray-100 text-slate-700" @click="dismissPassword">Cerrar aviso</button>
                    </div>
                    <p class="mt-2 text-xs">Se muestra una sola vez y no se puede volver a consultar. El usuario deberá cambiarla al ingresar.</p>
                </div>

                <p v-if="flashSuccess" class="mb-4 rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ flashSuccess }}</p>
                <p v-if="flashError" class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ flashError }}</p>

                <h2 class="text-xl text-slate-700 font-medium">Listado de usuarios</h2>

                <div class="flex flex-wrap items-end gap-3 mt-4">
                    <div class="relative">
                        <input v-model="q" type="search" placeholder="Buscar por nombre o correo..." class="input w-80 pl-10"
                            aria-label="Buscar por nombre o correo" @input="onSearch" />
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400"><Search class="w-4 h-4" /></div>
                    </div>
                    <select v-model="role" class="input w-48" aria-label="Filtrar por rol" @change="apply">
                        <option value="">Todos los roles</option>
                        <option v-for="r in roles" :key="r" :value="r">{{ ROLE_LABELS[r] ?? r }}</option>
                    </select>
                    <select v-model="status" class="input w-40" aria-label="Filtrar por estado" @change="apply">
                        <option value="">Todos</option>
                        <option value="activo">Activos</option>
                        <option value="inactivo">Inactivos</option>
                    </select>
                    <button v-if="hasFilters" type="button" class="text-sm text-primary pb-2" @click="clearFilters">Limpiar</button>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Nombre</th>
                                <th>Correo</th>
                                <th>Rol</th>
                                <th>Estado</th>
                                <th>Último ingreso</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="user in users.data" :key="user.id" class="border-t border-gray-200 text-gray-600">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <UserAvatar :photo-url="user.avatar_url" :name="user.name" size="sm" />
                                        <div>
                                            {{ user.name }}
                                            <span v-if="user.is_self" class="text-xs text-slate-400">(tú)</span>
                                            <span v-if="user.must_change_password" class="badge badge-warning ml-1" title="Debe cambiar su contraseña temporal">Contraseña temporal</span>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ user.email }}</td>
                                <td>{{ ROLE_LABELS[user.role] ?? user.role ?? '—' }}</td>
                                <td>
                                    <span class="badge" :class="user.active ? 'badge-success' : 'badge-danger'">{{ user.active ? 'Activo' : 'Inactivo' }}</span>
                                </td>
                                <td class="whitespace-nowrap">{{ formatLastLogin(user.last_login_at) }}</td>
                                <td class="text-slate-500 whitespace-nowrap">
                                    <button type="button" class="btn-icon" title="Ver" aria-label="Ver" @click="viewing = user">
                                        <Eye />
                                    </button>
                                    <button v-if="can('users.edit')" type="button" class="btn-icon" title="Editar" aria-label="Editar" @click="openEdit(user)">
                                        <Pencil />
                                    </button>
                                    <UserActionsMenu
                                        :user="user"
                                        @reset-password="resetting = user; resettingOpen = true"
                                        @toggle-active="toggleActive(user)"
                                        @delete="remove(user)" />
                                </td>
                            </tr>
                            <tr v-if="!users.data.length">
                                <td colspan="6" class="text-center text-gray-500">
                                    {{ hasFilters ? 'Sin resultados con esos filtros.' : 'No hay usuarios.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="users.last_page > 1" class="flex flex-wrap gap-1 mt-4 text-sm">
                    <template v-for="(link, i) in users.links" :key="i">
                        <Link v-if="link.url" :href="link.url" preserve-state preserve-scroll
                            class="px-3 py-1 rounded border" :class="link.active ? 'bg-primary text-white border-primary' : 'border-gray-300'"
                            v-html="link.label" />
                        <span v-else class="px-3 py-1 rounded border border-gray-200 text-gray-400" v-html="link.label" />
                    </template>
                </div>
            </div>
        </div>

        <UserFormModal :open="showForm" :user="editing" :roles="assignableRoles" @close="showForm = false" />
        <ResetPasswordModal :open="resettingOpen" :user="resetting" @close="resettingOpen = false" />
        <DetailModal :open="!!viewing" :user="viewing" @close="viewing = null" @edit="openEdit" />
    </AuthenticatedLayout>
</template>
