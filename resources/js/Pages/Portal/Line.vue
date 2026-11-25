<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useFormat } from '@/Composables/useFormat';

defineProps({
    line: Object,
    today: String,
});

const { formatDate } = useFormat();
</script>

<template>
    <Head title="Mi línea de hoy" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6">
                <h1 class="text-2xl text-slate-700">Mi línea de hoy</h1>
            </div>
            <div class="px-8 text-slate-700">
                <p v-if="!line" class="text-gray-500">Hoy no tienes una línea asignada.</p>
                <template v-else>
                    <p class="text-xl font-medium">
                        {{ line.name }}
                        <span class="text-sm capitalize text-gray-500">({{ line.direction }})</span>
                    </p>
                    <p class="text-sm mb-4">Asignación del {{ formatDate(today) }}</p>
                    <h2 class="font-medium mb-2">Paradas</h2>
                    <ol class="list-decimal pl-6">
                        <li v-for="stop in line.route?.stops ?? []" :key="stop.id">
                            {{ stop.name }}
                            <span class="text-xs text-gray-500 capitalize">· {{ stop.pivot.stop_type }}</span>
                        </li>
                    </ol>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
