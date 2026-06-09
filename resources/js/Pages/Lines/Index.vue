<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Plus, Location, SchoolBus } from '@boxicons/vue';

const props = defineProps({
    lines: Object
});

</script>

<template>

    <Head title="Líneas" />

    <AuthenticatedLayout>
        <div className="flex-1 content">
            <div className="flex items-center justify-between px-8 py-6">
                <h1 className="text-2xl text-slate-700">Líneas</h1>
                <button @click="openModalCreate" class="btn btn-primary">
                    <Plus />
                    Agregar línea
                </button>
            </div>
            <div class="px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de líneas</h2>
                <div class="grid grid-cols-4 mt-4 gap-4">
                    <div class="p-4 border border-slate-400 rounded-lg cursor-pointer">
                        <div class="flex items-center gap-4">
                            <div class="p-1.5 text-white rounded-lg bg-[#FC814A]">
                                <SchoolBus/>
                            </div>
                            <span class="font-medium text-slate-700">Línea A</span>
                        </div>
                        <div class="flex items-center gap-4 mt-2 text-sm">
                            <Location class="text-slate-500"/>
                            <span class="text-slate-700">Lugar origen - Lugar destino</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
