<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { Pencil, XCircle, Plus, Eye } from '@boxicons/vue';
import CreateModal from './Modals/CreateModal.vue';
import DetailModal from './Modals/DetailModal.vue';
import EditModal from './Modals/EditModal.vue';

const props = defineProps({
    stops: Object
});

const { can } = useAuth();

const isOpenCreateModal = ref(false);
const isOpenDetailModal = ref(false);

const openCreateModal = () => {
    isOpenCreateModal.value = true;
}

const openDetailModal = () => {
    isOpenDetailModal.value = true;
}

const closeAll = () => {
    isOpenCreateModal.value = false;
    isOpenDetailModal.value = false;
}

const selectedStop = ref(null);

function openEditStop(stop) {
    selectedStop.value = stop;
}

function closeEditStop() {
    selectedStop.value = null;
}

</script>

<template>

    <Head title="Paradas" />

    <AuthenticatedLayout>
        <div className="flex-1 content">
            <div className="flex items-center justify-between px-8 py-6">
                <h1 className="text-2xl text-slate-700">Paradas</h1>
                <button @click="openCreateModal" class="btn btn-primary">
                    <Plus />
                    Agregar parada
                </button>
            </div>
            <div class="w-3/4 px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de paradas</h2>
                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Nombre</th>
                                <th>Ubicación(LAT/LONG)</th>
                                <th>Líneas</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="stop in stops" :key="stop.id" class="border-t border-gray-200 text-gray-600">
                                <td>{{ stop.name }}</td>
                                <td>{{ stop.latitude}}, {{ stop.longitude}}</td>
                                <td class="flex gap-x-0.5">
                                    <div class="w-8 h-8 flex justify-center items-center rounded-lg bg-primary/20 text-primary">
                                        <span class="font-bold">A</span>
                                    </div>
                                </td>
                                <td class="text-slate-500">
                                    <button v-if="can('stops.view')" class="btn-icon" @click="openDetailModal">
                                        <Eye />
                                    </button>

                                    <button 
                                        v-if="can('stops.edit')" 
                                        @click="openEditStop(stop)"
                                        class="btn-icon">
                                        <Pencil />
                                    </button>

                                    <button v-if="can('stops.delete')" class="btn-icon">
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
            :open="isOpenCreateModal"
            @close="closeAll"
        />

        <EditModal
            v-if="selectedStop"
            :open="!!selectedStop"
            :stop="selectedStop"
            @close="closeEditStop" 
        />

        <DetailModal
            :open="isOpenDetailModal"
            @close="closeAll"
        />
        
    </AuthenticatedLayout>
</template>
