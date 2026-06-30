<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';
import { Pencil, XCircle, Plus, Eye, Bus } from '@boxicons/vue';

import DetailMemberModal from './Modals/DetailMemberModal.vue';
import CreateMemberModal from './Modals/CreateMemberModal.vue';
import VehicleModal from './Modals/VehicleModal.vue';

const props = defineProps({
    members: Object
});

const { can } = useAuth();
const { formatDate } = useFormat();

const selectedMember = ref(null);

const isOpenCreateMemberModal = ref(false);
const isOpenVehicleModal = ref(false);
const isOpenDetailMemberModal = ref(false);

const openCreateMemberModal = () => {
    isOpenCreateMemberModal.value = true;
}

const openDetailMemberModal = (member) => {
    selectedMember.value = member;
    isOpenDetailMemberModal.value = true;
}

const openModalCreateVehicle = () => {
    isOpenVehicleModal.value = true;
}

const closeAll = () => {
    selectedMember.value = null;
    isOpenDetailMemberModal.value = false;
    isOpenCreateMemberModal.value = false;
    isOpenVehicleModal.value = false;
}

</script>

<template>
    <Head title="Afiliados" />

    <AuthenticatedLayout>
        <div className="flex-1 content">
            <div className="flex items-center justify-between px-8 py-6">
                <h1 className="text-2xl text-slate-700">Afiliados</h1>
                <button @click="openCreateMemberModal" class="btn btn-primary">
                    <Plus />
                    Agregar afiliado
                </button>
            </div>
            <div class="px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de afiliados</h2>
                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Nombre completo</th>
                                <th>CI</th>
                                <th>Teléfono</th>
                                <th>Fecha Afiliación</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in members.data" 
                                :key="member.id" 
                                class="border-t border-gray-200 text-gray-600">
                                <td class="flex items-center gap-4 text-gray-800 font-medium">
                                    <img src="https://img.magnific.com/foto-gratis/joven-hombre-barbudo-camisa-rayas_273609-5677.jpg?semt=ais_hybrid&w=740&q=80" 
                                        class="h-10 w-10 rounded-full object-cover object-top" />
                                    {{ member.person.full_name }}
                                </td>
                                <td>{{ member.person.ci }}</td>
                                <td>{{ member.person.phone }}</td>
                                <td>{{ formatDate(member.affiliation_date) }}</td>
                                <td>
                                    <span class="badge badge-danger capitalize">
                                        {{ member.status }}
                                    </span>
                                </td>
                                <td class="text-slate-500">
                                    <button
                                        class="btn-icon"
                                        @click="openDetailMemberModal(member)">
                                        <Eye />
                                    </button>

                                    <button v-if="can('members.edit')" class="btn-icon">
                                        <Pencil />
                                    </button>

                                    <button v-if="can('members.delete')" class="btn-icon">
                                        <XCircle />
                                    </button>

                                    <button v-if="can('members.view')" class="btn-icon" @click="openModalCreateVehicle">
                                        <Bus />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <CreateMemberModal
            :open="isOpenCreateMemberModal"
            @close="closeAll"/>

        <DetailMemberModal
            :member="selectedMember"
            :open="isOpenDetailMemberModal"
            @close="isOpenDetailMemberModal = false"/>

        <VehicleModal
            :open="isOpenVehicleModal"
            @close="closeAll"/>

    </AuthenticatedLayout>
</template>
