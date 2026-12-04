<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import ChartTooltip from './ChartTooltip.vue';
import { useChartTooltip, useWidth, moveFocus, short } from './useChart';

// Columnas verticales; con dos series se apilan y la leyenda permite ocultar una.
const props = defineProps({
    labels: { type: Array, required: true },
    titles: { type: Array, default: null },                   // título largo de cada columna (tooltip)
    series: { type: Array, required: true },                  // [{ name, values, color? }] (1 o 2)
    extra: { type: Function, default: null },                 // (i) => filas extra del tooltip
    format: { type: Function, default: (v) => String(v) },
    highlightLast: { type: Boolean, default: false },
    hrefBuilder: { type: Function, default: null },
    description: { type: String, required: true },
});

const HEIGHT = 200;
const TOP = 16;
const BOTTOM = 22;
const LEFT = 32;

const { el, width } = useWidth(400);
const { tooltip, show, hide } = useChartTooltip();
const hidden = ref([]);
const active = ref(null);

const visible = computed(() => props.series.filter(s => !hidden.value.includes(s.name)));
const toggle = (name) => {
    if (hidden.value.includes(name)) hidden.value = hidden.value.filter(n => n !== name);
    else if (visible.value.length > 1) hidden.value = [...hidden.value, name];   // siempre queda una
};

const totals = computed(() => props.labels.map((_, i) => visible.value.reduce((sum, s) => sum + s.values[i], 0)));

// Máximo "redondo" para 4 guías.
const max = computed(() => {
    const raw = Math.max(1, ...totals.value);
    const unit = 10 ** Math.floor(Math.log10(raw));

    return [1, 2, 4, 5, 10].map(m => m * unit).find(v => v >= raw);
});
const plot = HEIGHT - TOP - BOTTOM;
const y = (v) => TOP + plot - (v / max.value) * plot;
const guides = computed(() => [0.25, 0.5, 0.75, 1].map(f => f * max.value));

const slot = computed(() => (width.value - LEFT) / Math.max(1, props.labels.length));
const barWidth = computed(() => Math.max(2, Math.min(32, slot.value - Math.max(2, slot.value * 0.3))));
const barX = (i) => LEFT + i * slot.value + (slot.value - barWidth.value) / 2;
const every = computed(() => Math.ceil(34 / Math.max(1, slot.value)));   // etiquetas X sin amontonarse
const maxIndex = computed(() => totals.value.indexOf(Math.max(...totals.value)));

// Rectángulo con las esquinas superiores redondeadas.
const path = (x, top, w, h, round) => {
    const r = round ? Math.min(4, h, w / 2) : 0;

    return `M${x},${top + h} V${top + r} Q${x},${top} ${x + r},${top} H${x + w - r} Q${x + w},${top} ${x + w},${top + r} V${top + h} Z`;
};

const columns = computed(() => props.labels.map((label, i) => {
    let base = TOP + plot;
    const parts = visible.value.filter(s => s.values[i] > 0);
    const segments = parts.map((s, k) => {
        const h = Math.max(1, (s.values[i] / max.value) * plot);
        const gap = k > 0 ? 2 : 0;
        base -= h;

        return { name: s.name, color: s.color, d: path(barX(i), base, barWidth.value, Math.max(1, h - gap), k === parts.length - 1) };
    });

    return { label, segments, href: props.hrefBuilder?.(i) ?? null };
}));

const fill = (segment, i) => {
    if (active.value === i && props.series.length === 1) return 'var(--chart-hover)';
    if (segment.color) return segment.color;

    return props.highlightLast && i === props.labels.length - 1 ? 'var(--chart-strong)' : 'var(--chart-context)';
};

const rows = (i) => [
    ...visible.value.map(s => ({ label: s.name, value: props.format(s.values[i]), color: s.color })),
    ...(props.extra?.(i) ?? []),
];
const title = (i) => props.titles?.[i] ?? props.labels[i];
const ariaLabel = (i) => `${title(i)}: ${rows(i).map(r => `${r.label} ${r.value}`).join(', ')}`;

const enter = (event, i) => { active.value = i; show(event, el.value, title(i), rows(i)); };
const leave = () => { active.value = null; hide(); };
const go = (href) => href && router.visit(href);
</script>

<template>
    <div>
        <div v-if="series.length > 1" class="mb-2 flex gap-4 text-xs text-slate-500">
            <button v-for="s in series" :key="s.name" type="button" class="chart-focus flex items-center gap-1.5"
                :class="{ 'line-through opacity-50': hidden.includes(s.name) }" :aria-pressed="!hidden.includes(s.name)" @click="toggle(s.name)">
                <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: s.color }"></span>{{ s.name }}
            </button>
        </div>

        <div ref="el" class="relative w-full touch-pan-y" data-chart>
            <svg :viewBox="`0 0 ${width} ${HEIGHT}`" :height="HEIGHT" class="block w-full" role="group" :aria-label="description">
                <title>{{ description }}</title>
                <g v-for="g in guides" :key="g">
                    <line :x1="LEFT" :x2="width" :y1="y(g)" :y2="y(g)" stroke="var(--chart-grid)" />
                    <text :x="LEFT - 6" :y="y(g) + 4" text-anchor="end" class="chart-axis">{{ short(g) }}</text>
                </g>
                <line :x1="LEFT" :x2="width" :y1="y(0)" :y2="y(0)" stroke="var(--chart-grid)" />

                <g v-for="(column, i) in columns" :key="i">
                    <path v-for="s in column.segments" :key="s.name" :d="s.d" :fill="fill(s, i)" class="chart-grow"
                        :opacity="active === null || active === i ? 1 : 0.55" />
                    <text v-if="series.length === 1 && i === maxIndex && totals[i] > 0" :x="barX(i) + barWidth / 2" :y="y(totals[i]) - 4"
                        text-anchor="middle" class="chart-axis">{{ short(totals[i]) }}</text>
                    <text v-if="(columns.length - 1 - i) % every === 0" :x="barX(i) + barWidth / 2" :y="HEIGHT - 6"
                        text-anchor="middle" class="chart-axis">{{ column.label }}</text>
                    <!-- Área de impacto: toda la franja de la columna. -->
                    <rect :x="LEFT + i * slot" :y="0" :width="slot" :height="HEIGHT - BOTTOM" fill="transparent" tabindex="0" data-mark
                        class="chart-focus" :class="{ 'cursor-pointer': column.href }" :role="column.href ? 'link' : 'img'" :aria-label="ariaLabel(i)"
                        @pointerdown="enter($event, i)" @pointermove="enter($event, i)" @pointerleave="$event.pointerType === 'mouse' && leave()" @focus="enter($event, i)" @blur="leave"
                        @click="go(column.href)" @keydown.enter="go(column.href)" @keydown="moveFocus($event, leave)" />
                </g>
            </svg>
            <ChartTooltip :tooltip="tooltip" />
        </div>
    </div>
</template>
