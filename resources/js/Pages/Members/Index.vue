<script setup>
import { computed, ref, onBeforeUnmount } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';
import { Pencil, Plus, Eye, Bus, Search } from '@boxicons/vue';

import DetailMemberModal from './Modals/DetailMemberModal.vue';
import CreateMemberModal from './Modals/CreateMemberModal.vue';
import ImportMembersModal from './Modals/ImportMembersModal.vue';
import EditMemberModal from './Modals/EditMemberModal.vue';
import VehicleModal from './Modals/VehicleModal.vue';
import DeleteMemberModal from './Modals/DeleteMemberModal.vue';
import MemberActionsMenu from './MemberActionsMenu.vue';
import MemberAvatar from '@/Components/MemberAvatar.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    members: Object,
    filters: { type: Object, default: () => ({ search: '', status: '', per_page: 10 }) },
    perPageOptions: { type: Array, default: () => [10, 25, 50] },
});

const { can } = useAuth();
const { formatDate } = useFormat();

// --- Búsqueda y filtros (se envían al servidor; la paginación los conserva) ---
const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
let debounceTimer = null;

const filterParams = (perPage = props.filters.per_page) => {
    const params = {};
    if (search.value.trim() !== '') params.search = search.value.trim();
    if (status.value !== '') params.status = status.value;
    if (perPage && perPage !== props.perPageOptions[0]) params.per_page = perPage;

    return params;
};

// Sin `page`: filtrar o cambiar el tamaño de página vuelve a la primera.
const visit = (params) => router.get(route('members.index'), params, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
});

const applyFilters = () => visit(filterParams());

const changePerPage = (perPage) => {
    clearTimeout(debounceTimer);
    visit({ ...filterParams(perPage), per_page: perPage });
};
const onSearchInput = () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(applyFilters, 300);
};

const clearFilters = () => {
    clearTimeout(debounceTimer);
    search.value = '';
    status.value = '';
    applyFilters();
};

onBeforeUnmount(() => clearTimeout(debounceTimer));

const hasFilters = () => search.value.trim() !== '' || status.value !== '';

// --- Inactivar / eliminar ---
const deletingMember = ref(null);

const deactivate = (member) => {
    if (!confirm(`¿Marcar a ${member.person.full_name} como inactivo?`)) return;
    router.patch(route('members.deactivate', member.id), {}, { preserveScroll: true });
};

const activate = (member) => {
    if (!confirm(`¿Marcar a ${member.person.full_name} como activo?`)) return;
    router.patch(route('members.activate', member.id), {}, { preserveScroll: true });
};

const showCreate    = ref(false)
const showImport    = ref(false)
const editingMember = ref(null)

const openEdit = (member) => {
    editingMember.value = member
}

const closeEdit = () => {
    editingMember.value = null
}

const selectedMember = ref(null);

// El detalle lee al afiliado de las props ACTUALES (selectedMember quedaría desactualizado).
const detailMember = computed(() =>
    props.members.data.find((m) => m.id === selectedMember.value?.id) ?? selectedMember.value
);

const isOpenVehicleModal = ref(false);
const isOpenDetailMemberModal = ref(false);

const openDetailMemberModal = (member) => {
    selectedMember.value = member;
    isOpenDetailMemberModal.value = true;
}

const openModalCreateVehicle = (member) => {
    selectedMember.value = member;
    isOpenVehicleModal.value = true;
}

const closeAll = () => {
    selectedMember.value = null;
    isOpenDetailMemberModal.value = false;
    isOpenVehicleModal.value = false;
}

</script>

<template>
    <Head title="Afiliados" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="flex items-center justify-between px-8 py-6">
                <h1 class="text-2xl text-slate-700">Afiliados</h1>
                <div class="flex gap-2">
                    <button v-if="can('members.create')" type="button" class="btn" @click="showImport = true">
                        Importar padrón
                    </button>
                    <button @click="showCreate = true" class="btn btn-primary">
                        <Plus />
                        Agregar afiliado
                    </button>
                </div>
            </div>
            <div class="px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de afiliados</h2>

                <p v-if="$page.props.flash?.success" class="mt-3 rounded-lg bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ $page.props.flash.success }}</p>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <div class="relative">
                        <Search class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" size="sm" />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Buscar por nombre, apellido o CI"
                            class="input w-80 pl-10"
                            autocomplete="off"
                            @input="onSearchInput" />
                    </div>
                    <select v-model="status" class="input w-44" @change="applyFilters">
                        <option value="">Todos los estados</option>
                        <option value="activo">Activo</option>
                        <option value="inactivo">Inactivo</option>
                        <option value="suspendido">Suspendido</option>
                    </select>
                    <button v-if="hasFilters()" type="button" class="btn btn-light" @click="clearFilters">
                        Limpiar filtros
                    </button>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Nombre completo</th>
                                <th>CI</th>
                                <th>Teléfono</th>
                                <th>Fecha Afiliación</th>
                                <th>Estado</th>
                                <th>Vehículos</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in members.data"
                                :key="member.id"
                                class="border-t border-gray-200 text-gray-600">
                                <td class="flex items-center gap-4 text-gray-800 font-medium">
                                    <MemberAvatar :person="member.person" :photo-url="member.photo_url" size="sm" />
                                    {{ member.person.full_name }}
                                </td>
                                <td>{{ member.person.ci }}</td>
                                <td>{{ member.person.phone }}</td>
                                <td>{{ formatDate(member.affiliation_date) }}</td>
                                <td>
                                    <span 
                                        class="badge capitalize"
                                        :class="(member.status == 'activo') ? 'badge-success': 'badge-danger'">
                                        {{ member.status }}
                                    </span>
                                </td>
                                <td>
                                    {{ member.vehicles?.length ?? 0 }}
                                </td>
                                <td class="text-slate-500">
                                    <button
                                        class="btn-icon"
                                        @click="openDetailMemberModal(member)">
                                        <Eye />
                                    </button>

                                    <button
                                        v-if="can('members.edit')"
                                        class="btn-icon"
                                        @click="openEdit(member)">
                                        <Pencil />
                                    </button>


                                    <button
                                        v-if="can('members.view')"
                                        class="btn-icon"
                                        @click="openModalCreateVehicle(member)">
                                        <Bus />
                                    </button>

                                    <MemberActionsMenu
                                        :member="member"
                                        @activate="activate(member)"
                                        @deactivate="deactivate(member)"
                                        @delete="deletingMember = member" />
                                </td>
                            </tr>
                            <tr v-if="!members.data.length">
                                <td colspan="7" class="text-center text-gray-500 py-6">
                                    Sin resultados
                                    <button v-if="hasFilters()" type="button" class="text-primary ml-2" @click="clearFilters">
                                        Limpiar filtros
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    :paginator="members"
                    label="afiliados"
                    :per-page="filters.per_page"
                    :per-page-options="perPageOptions"
                    :filtered="hasFilters()"
                    :only="['members', 'filters', 'flash']"
                    @per-page="changePerPage" />
            </div>
        </div>

        <CreateMemberModal
            :open="showCreate"
            @close="showCreate = false"
        />

        <ImportMembersModal
            v-if="can('members.create')"
            :open="showImport"
            @close="showImport = false"
        />

        <EditMemberModal
            :open="!!editingMember"
            :member="editingMember"
            @close="closeEdit"
        />

        <DetailMemberModal
            :member="detailMember"
            :open="isOpenDetailMemberModal"
            @close="isOpenDetailMemberModal = false"/>

        <DeleteMemberModal
            :open="!!deletingMember"
            :member="deletingMember"
            @close="deletingMember = null"/>

        <VehicleModal
            v-if="selectedMember"
            :open="isOpenVehicleModal"
            :member="selectedMember"
            @close="closeAll"/>

    </AuthenticatedLayout>
</template>