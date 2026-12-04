<script setup>
import { computed } from 'vue';
import { markerTheme, readableOnWhite } from '@/Composables/useContrast';

const SIGN_STOPS = 5;

const props = defineProps({
    // { label, color (sin '#'), active, directions: { ida, vuelta } }; cada sentido trae stops y sign.
    line: { type: Object, required: true },
    // Vista previa del formulario: muestra la selección incompleta y un contador.
    preview: { type: Boolean, default: false },
});

const hex = computed(() => '#' + props.line.color);
const theme = computed(() => markerTheme(hex.value));
const ink = computed(() => theme.value.ink);

const columns = computed(() => ['ida', 'vuelta'].map((key) => {
    const dir = props.line.directions?.[key] ?? null;
    const stops = dir?.stops ?? [];
    const sign = dir?.sign ?? stops.filter(s => s.on_sign);
    const complete = stops.length > 0 && sign.length === Math.min(SIGN_STOPS, stops.length);

    const ids = props.line.identifiers;
    const name = key === 'ida' ? 'Ida' : 'Vuelta';
    const label = ids && ids.ida !== ids.vuelta ? `${name} · ${ids[key]}` : name;

    const required = Math.min(SIGN_STOPS, stops.length);
    const diff = required - sign.length;
    const count = props.preview && stops.length
        ? {
            ok: diff === 0,
            text: `${sign.length}/${required} paradas`
                + (diff > 0 ? ` · Falta${diff === 1 ? '' : 'n'} ${diff}` : diff < 0 ? ` · Sobra${diff === -1 ? '' : 'n'} ${-diff}` : ''),
        }
        : null;
    const empty = !props.preview ? 'Sin cartel definido'
        : stops.length ? 'Marca las paradas del cartel en la lista.' : 'Agrega paradas en el mapa o en el buscador.';

    return { key, label, sign: complete || props.preview ? sign : [], count, empty };}));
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
                <div class="mb-1 flex flex-wrap items-center gap-2">
                    <span class="h-2.5 w-2.5 shrink-0" :style="{ backgroundColor: hex, border: '1px solid ' + theme.edge }" aria-hidden="true"></span>
                    <h4 class="font-semibold" :style="{ color: readableOnWhite(hex) }">{{ col.label }}</h4>
                    <span v-if="col.count" class="rounded px-2 py-0.5 text-xs font-semibold"
                        :class="col.count.ok ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700'">{{ col.count.text }}</span>
                </div>
                <ol v-if="col.sign.length" class="space-y-1">
                    <li v-for="stop in col.sign" :key="stop.id" class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded text-xs font-bold flex items-center justify-center shrink-0"
                            :style="{ backgroundColor: hex, color: ink }">{{ stop.order }}</span>
                        <span class="truncate">{{ stop.name }}</span>
                        <span v-if="stop.type === 'origen'" class="badge badge-success">Origen</span>
                        <span v-else-if="stop.type === 'destino'" class="badge badge-error">Destino</span>
                    </li>
                </ol>
                <p v-else class="text-slate-400 italic">{{ col.empty }}</p>
            </div>
        </div>
    </section>
</template>
