<script setup>
import { computed } from 'vue';
import MapView from '@/Components/mapview/MapView.vue';
import { Location, Directions, Path } from '@boxicons/vue';
import { useAuth } from '@/Composables/useAuth';

const props = defineProps({
    // Un sentido de la línea: { distance_km, path, stops: [{ id, name, latitude, longitude, order, on_sign }] }
    direction: { type: Object, default: null },
    label: { type: String, required: true },       // 'ida' | 'vuelta'
    color: { type: String, required: true },       // sin '#', como se guarda
    active: { type: Boolean, default: true },
});

defineEmits(['edit', 'deactivate']);

const { can } = useAuth();

const hex = computed(() => '#' + props.color);
const stops = computed(() => props.direction?.stops ?? []);
const sign = computed(() => stops.value.filter(s => s.on_sign));
const origin = computed(() => stops.value[0]?.name ?? '—');
const destination = computed(() => (stops.value.length > 1 ? stops.value[stops.value.length - 1].name : '—'));
</script>

<template>
    <div v-if="!direction" class="text-sm text-slate-500 py-8 text-center">
        Esta línea todavía no tiene el sentido de {{ label }}.
    </div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 h-[26rem]">
            <MapView :model-value="direction.path" :stops="stops" :color="hex" readonly />
        </div>

        <div class="flex flex-col gap-4 text-slate-700 text-sm">
            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <span class="flex items-center gap-1"><Directions size="sm" /> Sentido: <strong class="capitalize">{{ label }}</strong></span>
                <span class="flex items-center gap-1"><Path size="sm" /> {{ Number(direction.distance_km ?? 0).toFixed(2) }} km</span>
                <span class="flex items-center gap-1"><Location size="sm" /> {{ stops.length }} paradas</span>
            </div>
            <p><span class="text-slate-500">Origen:</span> {{ origin }} · <span class="text-slate-500">Destino:</span> {{ destination }}</p>

            <div class="rounded-lg border p-3" :style="{ borderColor: hex, backgroundColor: hex + '14' }">
                <p class="font-semibold mb-1" :style="{ color: hex }">Cartel</p>
                <ol v-if="sign.length" class="space-y-0.5">
                    <li v-for="stop in sign" :key="stop.id" class="truncate">
                        <span class="text-slate-500">{{ stop.order }}.</span> {{ stop.name }}
                    </li>
                </ol>
                <p v-else class="text-slate-400 italic">Sin paradas en el cartel.</p>
            </div>

            <div>
                <p class="font-semibold text-slate-600 mb-1">Paradas en orden</p>
                <ol class="space-y-1 max-h-48 overflow-y-auto pr-1">
                    <li v-for="(stop, i) in stops" :key="stop.id" class="flex items-center gap-2">
                        <span class="w-5 h-5 text-white text-xs font-bold rounded flex items-center justify-center flex-shrink-0"
                            :class="i === 0 ? 'bg-green-600' : i === stops.length - 1 ? 'bg-red-600' : 'bg-slate-600'">{{ stop.order }}</span>
                        <span class="truncate">{{ stop.name }}</span>
                        <span v-if="stop.on_sign" class="badge badge-success">Cartel</span>
                    </li>
                </ol>
            </div>

            <div class="flex gap-2">
                <button v-if="can('lines.edit')" type="button"
                    class="px-4 py-2 rounded-md border border-slate-500" @click="$emit('edit')">Editar</button>
                <button v-if="can('lines.delete') && active" type="button"
                    class="px-4 py-2 rounded-md border border-red-500 text-red-600" @click="$emit('deactivate')">Desactivar</button>
            </div>
        </div>
    </div>
</template>
