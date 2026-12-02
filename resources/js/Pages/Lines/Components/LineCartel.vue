<script setup>
import { computed } from 'vue';
import { textOn } from '@/Composables/useContrast';

const SIGN_STOPS = 5;

const props = defineProps({
    // { label, color (sin '#'), active, directions: { ida, vuelta } }; cada sentido trae stops y sign.
    line: { type: Object, required: true },
});

const hex = computed(() => '#' + props.line.color);
const ink = computed(() => textOn(props.line.color));

const columns = computed(() => ['ida', 'vuelta'].map((key) => {
    const dir = props.line.directions?.[key] ?? null;
    const stops = dir?.stops ?? [];
    const sign = dir?.sign ?? stops.filter(s => s.on_sign);
    const complete = stops.length > 0 && sign.length === Math.min(SIGN_STOPS, stops.length);

    const ids = props.line.identifiers;
    const name = key === 'ida' ? 'Ida' : 'Vuelta';
    const label = ids && ids.ida !== ids.vuelta ? `${name} · ${ids[key]}` : name;

    return { key, label, sign: complete ? sign : [], last: stops.at(-1)?.order };
}));
</script>

<template>
    <section class="flex flex-col sm:flex-row overflow-hidden rounded-xl border-2 bg-white mb-4"
        :style="{ borderColor: hex }" aria-label="Cartel de la línea">
        <div class="sm:w-44 shrink-0 flex flex-col items-center justify-center gap-1 p-4 text-center"
            :style="{ backgroundColor: hex, color: ink }">
            <span class="font-bold leading-none break-all" :class="line.label.length > 4 ? 'text-2xl' : 'text-5xl'">{{ line.label }}</span>
            <span class="font-medium">Línea {{ line.label }}</span>
            <span class="text-xs px-2 py-0.5 rounded-full border" :style="{ borderColor: ink }">
                {{ line.active ? 'Activa' : 'Inactiva' }}
            </span>
        </div>

        <div class="flex-1 grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 text-sm text-slate-700">
            <div v-for="col in columns" :key="col.key">
                <h4 class="font-semibold mb-1" :style="{ color: hex === '#ffffff' ? undefined : hex }">{{ col.label }}</h4>
                <ol v-if="col.sign.length" class="space-y-1">
                    <li v-for="stop in col.sign" :key="stop.id" class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded text-xs font-bold flex items-center justify-center shrink-0 bg-slate-600 text-white">{{ stop.order }}</span>
                        <span class="truncate">{{ stop.name }}</span>
                        <span v-if="stop.type === 'origen'" class="badge badge-success">Origen</span>
                        <span v-else-if="stop.type === 'destino'" class="badge badge-error">Destino</span>
                    </li>
                </ol>
                <p v-else class="text-slate-400 italic">Sin cartel definido</p>
            </div>
        </div>
    </section>
</template>
