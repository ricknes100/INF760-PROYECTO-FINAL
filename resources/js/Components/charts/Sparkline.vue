<script setup>
import { computed, ref } from 'vue';
import ChartTooltip from './ChartTooltip.vue';
import { useChartTooltip, useWidth, dayLabel } from './useChart';

// Línea sin ejes con área tenue y punto final.
const props = defineProps({
    points: { type: Array, required: true },                 // [{ date, total }]
    format: { type: Function, default: (v) => String(v) },
    label: { type: String, default: 'Tendencia' },
});

const HEIGHT = 36;
const { el, width } = useWidth(160);
const { tooltip, hide } = useChartTooltip();
const active = ref(null);

const coords = computed(() => {
    const max = Math.max(1, ...props.points.map(p => p.total));
    const step = (width.value - 6) / Math.max(1, props.points.length - 1);

    return props.points.map((p, i) => [3 + i * step, HEIGHT - 4 - (p.total / max) * (HEIGHT - 8)]);
});
const line = computed(() => coords.value.map(([x, y], i) => `${i ? 'L' : 'M'}${x},${y}`).join(' '));
const area = computed(() => (coords.value.length ? `${line.value} L${coords.value.at(-1)[0]},${HEIGHT} L3,${HEIGHT} Z` : ''));

const move = (event) => {
    const box = el.value.getBoundingClientRect();
    const ratio = (event.clientX - box.left - 3) / Math.max(1, width.value - 6);
    const i = Math.min(props.points.length - 1, Math.max(0, Math.round(ratio * (props.points.length - 1))));
    active.value = i;
    tooltip.value = {
        x: coords.value[i][0], y: coords.value[i][1], width: box.width,
        title: dayLabel(props.points[i].date), rows: [{ label: props.label, value: props.format(props.points[i].total) }],
    };
};
const leave = () => { active.value = null; hide(); };
</script>

<template>
    <div ref="el" class="relative w-full" @mousemove="move" @mouseleave="leave">
        <svg v-if="points.length" :viewBox="`0 0 ${width} ${HEIGHT}`" :height="HEIGHT" class="block w-full" role="img" :aria-label="label">
            <title>{{ label }}</title>
            <path :d="area" fill="var(--chart-strong)" opacity=".08" />
            <path :d="line" fill="none" stroke="var(--chart-strong)" stroke-width="2" stroke-linejoin="round" />
            <circle :cx="coords.at(-1)[0]" :cy="coords.at(-1)[1]" r="3" fill="var(--chart-strong)" />
            <circle v-if="active !== null" :cx="coords[active][0]" :cy="coords[active][1]" r="4" fill="var(--chart-hover)" />
        </svg>
        <ChartTooltip :tooltip="tooltip" />
    </div>
</template>
