<script setup>
import { computed } from 'vue';
import MapView from '@/Components/mapview/MapView.vue';
import { Location, Directions, Path, FileReport } from '@boxicons/vue';
import { useAuth } from '@/Composables/useAuth';
import { markerTheme } from '@/Composables/useContrast';

const props = defineProps({
    // Un sentido de la línea: { distance_km, path, stops: [{ id, name, latitude, longitude, order, on_sign }] }
    direction: { type: Object, default: null },
    label: { type: String, required: true },       // 'ida' | 'vuelta'
    lineLabel: { type: String, default: null },    // etiqueta de la línea: "J" o "X/B"
    color: { type: String, required: true },       // sin '#', como se guarda
    active: { type: Boolean, default: true },
    reportUrl: { type: String, default: null },   // reporte PDF de la línea (lines.view)
});

defineEmits(['edit', 'deactivate']);

const { can } = useAuth();

const hex = computed(() => '#' + props.color);
const stops = computed(() => props.direction?.stops ?? []);
const origin = computed(() => stops.value[0]?.name ?? '—');
const destination = computed(() => (stops.value.length > 1 ? stops.value[stops.value.length - 1].name : '—'));
</script>

<template>
    <div v-if="!direction" class="text-sm text-slate-500 py-8 text-center">
        Esta línea todavía no tiene el sentido de {{ label }}.
    </div>

    <div v-else class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 h-72 sm:h-96 lg:col-span-2 lg:h-[26rem]">
            <MapView :model-value="direction.path" :stops="stops" :color="hex" readonly />
        </div>

        <div class="flex min-w-0 flex-col gap-4 text-slate-700 text-sm">
            <p v-if="lineLabel" class="font-semibold">Línea {{ lineLabel }}</p>
            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <span class="flex items-center gap-1"><Directions size="sm" /> Sentido: <strong class="capitalize">{{ label }}</strong></span>
                <span class="flex items-center gap-1"><Path size="sm" /> {{ Number(direction.distance_km ?? 0).toFixed(2) }} km</span>
                <span class="flex items-center gap-1"><Location size="sm" /> {{ stops.length }} paradas</span>
            </div>
            <p><span class="text-slate-500">Origen:</span> {{ origin }} · <span class="text-slate-500">Destino:</span> {{ destination }}</p>

            <div>
                <p class="font-semibold text-slate-600 mb-1">Paradas en orden</p>
                <ol class="space-y-1 pr-1 lg:max-h-48 lg:overflow-y-auto">
                    <li v-for="(stop, i) in stops" :key="stop.id" class="flex items-center gap-2">
                        <span class="w-5 h-5 text-xs font-bold rounded flex items-center justify-center flex-shrink-0"
                            :style="{ backgroundColor: hex, color: markerTheme(hex).ink }">{{ stop.order }}</span>
                        <span class="min-w-0 break-words lg:truncate">{{ stop.name }}</span>
                        <span v-if="stops.length >= 2 && (i === 0 || i === stops.length - 1)"
                            class="shrink-0 text-[10px] text-slate-500">{{ i === 0 ? 'Origen' : 'Destino' }}</span>
                        <span v-if="stop.on_sign" class="badge badge-success">Cartel</span>
                    </li>
                </ol>
            </div>

            <div class="flex flex-wrap gap-2">
                <a v-if="reportUrl && can('lines.view')" :href="reportUrl" target="_blank" rel="noopener"
                    class="px-4 py-2 rounded-md border border-slate-500 inline-flex items-center gap-1" aria-label="Reporte PDF">
                    <FileReport size="sm" /> Reporte PDF
                </a>
                <button v-if="can('lines.edit')" type="button"
                    class="px-4 py-2 rounded-md border border-slate-500" @click="$emit('edit')">Editar</button>
                <button v-if="can('lines.delete') && active" type="button"
                    class="px-4 py-2 rounded-md border border-red-500 text-red-600" @click="$emit('deactivate')">Desactivar</button>
            </div>
        </div>
    </div>
</template>
