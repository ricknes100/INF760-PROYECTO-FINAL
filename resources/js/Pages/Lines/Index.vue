<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Plus, Pencil, Group } from '@boxicons/vue';
import DetailModal from './Modals/DetailModal.vue';
import CreateModal from './Modals/CreateModal.vue';

const props = defineProps({
    lines: Object
});

const selectedLine = ref(null);
const isOpenCreateModal = ref(false);
const isOpenDetailModal = ref(false);

const openDetailModal = (line) => {
    selectedLine.value = line;
    isOpenDetailModal.value = true;
}

const openCreateModal = () => {
    isOpenCreateModal.value = true;
}

const closeAll = () => {
    isOpenCreateModal.value = false;
    isOpenDetailModal.value = false;
    selectedLine.value = null;
}

</script>

<template>
    <Head title="Líneas" />

    <AuthenticatedLayout>
        <div className="flex-1 content">
            <div className="flex items-center justify-between px-8 py-6">
                <h1 className="text-2xl text-slate-700">Líneas</h1>
                <button class="btn btn-primary" @click="openCreateModal">
                    <Plus />
                    Agregar línea
                </button>
            </div>
            <div class="px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de líneas</h2>
                <div class="grid grid-cols-4 mt-4 gap-4">
                    <!-- LineCard -->
                    <div class="p-4 border border-slate-400 rounded-lg relative" 
                        v-for="line in lines.data" 
                        :key="line.id">
                        <div class="absolute top-0 right-0 w-16 h-16 rounded-bl-full" 
                            :style="{backgroundColor: '#' + line.color + '1A'}">
                        </div>
                        <div class="flex items-start justify-between">
                           <div class="flex gap-x-4">
                                <div class="w-10 h-10 flex justify-center items-center rounded-lg text-primary"
                                    :style="{ backgroundColor: '#' + line.color + '4D', color: '#' + line.color }">
                                    <span class="font-bold text-xl">{{ line.name }}</span>
                                </div>
                                <span class="text-xl font-medium text-slate-700">Línea {{ line.name }}</span>
                           </div>
                            <span class="badge"
                                  :class="line.active ? 'badge-success': 'badge-error'">
                                {{ line.active ? 'Activo' : 'Inactivo'}}
                            </span>
                        </div>
                        <div class="space-y-3 mb-6 text-sm text-slate-700 font-medium">
                            <div class="flex items-center justify-between my-2 pb-2 border-b border-gray-300">
                                <span class="text-slate-600">RUTA</span>
                                <span class="text-md">{{ line.route.stops[0].name }} - {{ line.route.stops[1].name }}</span>
                            </div>
                            <div class="flex items-center justify-between my-2 pb-2 border-b border-gray-300">
                                <span class="text-slate-600">ASIGNADOS</span>
                                <span class="flex items-center gap-x-0.5">
                                    <Group /> 20
                                </span>
                            </div>
                        </div>
                        
                        <div class="flex gap-x-2">
                            <button class="border border-slate-500 w-full py-2.5 rounded-lg font-medium" @click="openDetailModal(line)">
                                Detalles
                            </button>
                            <button class="w-12 flex justify-center items-center border border-slate-500 rounded-lg font-medium">
                                <Pencil />
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <CreateModal 
            :open="isOpenCreateModal"
            @close="closeAll"
        />

        <DetailModal 
            :open="isOpenDetailModal"
            :line="selectedLine"
            @close="isOpenDetailModal = false"
        />
        
    </AuthenticatedLayout>
</template>
