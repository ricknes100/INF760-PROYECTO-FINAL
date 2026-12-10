<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { Path, X } from '@boxicons/vue';
import MapView from '@/Components/mapview/MapView.vue';

const props = defineProps({
    open: Boolean,
    segment: { type: Object, default: null },   // fila del listado
    stops: { type: Array, required: true },
});

defineEmits(['close']);

const detail = ref(null);
const failed = ref(false);

watch(() => props.open, async (isOpen) => {
    if (!isOpen || !props.segment) return;
    const id = props.segment.id;
    detail.value = null;
    failed.value = false;
    try {
        const { data } = await axios.get(route('segments.show', id));
        if (props.segment?.id === id) detail.value = data;
    } catch {
        failed.value = true;
    }
});

const ends = () => ['origin', 'destination']
    .map((role) => {
        const stop = props.stops.find(s => s.id === detail.value[role].id);

        return stop && { ...stop, role };
    })
    .filter(Boolean);
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="$emit('close')" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">
                        <DialogPanel class="relative w-full max-w-4xl transform rounded-2xl bg-white p-4 text-left shadow-xl transition-all sm:p-8">
                            <DialogTitle as="h3" class="flex items-center gap-x-4 text-lg font-medium text-gray-900">
                                <div class="rounded-md bg-primary p-2 text-white"><Path size="sm" /></div>
                                Tramo {{ segment?.name }}
                            </DialogTitle>
                            <button type="button" class="absolute right-4 top-4 text-slate-500 hover:text-slate-700" aria-label="Cerrar" @click="$emit('close')"><X /></button>

                            <p v-if="failed" class="mt-6 text-sm text-red-600" role="alert">No se pudo cargar el tramo.</p>
                            <p v-else-if="!detail" class="mt-6 text-sm text-slate-500">Cargando…</p>
                            <div v-else class="mt-4 flex gap-6 text-sm text-slate-700 max-lg:flex-col">
                                <div class="h-80 min-w-0 flex-1">
                                    <MapView :model-value="detail.points" :stops="ends()" color="#0ea5e9" readonly show-points ends-as-pins />
                                </div>
                                <div class="flex flex-col gap-2 lg:w-64">
                                    <p><span class="text-slate-500">Origen:</span> {{ detail.origin.name }}</p>
                                    <p><span class="text-slate-500">Destino:</span> {{ detail.destination.name }}</p>
                                    <p><span class="text-slate-500">Distancia:</span> {{ detail.distance_km.toFixed(2) }} km</p>
                                    <p><span class="text-slate-500">Puntos de paso:</span> {{ detail.waypoints.length }}</p>
                                    <p><span class="text-slate-500">Estado:</span> {{ detail.available ? 'Disponible' : 'No disponible' }}<template v-if="detail.is_default"> · predeterminado</template></p>
                                    <div>
                                        <p class="font-semibold text-slate-600">Líneas que lo usan</p>
                                        <ul v-if="detail.lines.length" class="mt-1 space-y-1">
                                            <li v-for="(line, i) in detail.lines" :key="i">
                                                Línea {{ line.label }} · {{ line.direction }}<template v-if="line.reversed"> (invertido)</template>
                                            </li>
                                        </ul>
                                        <p v-else class="text-slate-500">Ninguna.</p>
                                    </div>
                                </div>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
