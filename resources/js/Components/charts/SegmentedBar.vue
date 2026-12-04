<script setup>
import { computed, ref } from 'vue';
import ChartTooltip from './ChartTooltip.vue';
import { useChartTooltip, moveFocus } from './useChart';

// Una barra horizontal segmentada (hasta 6 partes) con su leyenda.
const props = defineProps({
    segments: { type: Array, required: true },   // [{ key, label, value, color, ink? }]
});

const el = ref(null);
const { tooltip, show, hide } = useChartTooltip();
const total = computed(() => props.segments.reduce((s, x) => s + x.value, 0));
const share = (s) => (total.value ? Math.round((s.value / total.value) * 1000) / 10 : 0);
const enter = (event, s) => show(event, el.value, s.label, [{ label: `${share(s)}%`, value: s.value, color: s.color }]);
</script>

<template>
    <div ref="el" class="relative" data-chart>
        <div class="flex h-8 gap-0.5">
            <div v-for="s in segments.filter(x => x.value > 0)" :key="s.key" tabindex="0" data-mark role="img"
                class="chart-focus chart-grow-x flex min-w-1 items-center justify-center overflow-hidden rounded-sm text-xs font-medium"
                :style="{ flexGrow: s.value, flexBasis: 0, backgroundColor: s.color, color: s.ink ?? '#fff' }"
                :aria-label="`${s.label}: ${s.value} (${share(s)}%)`"
                @pointermove="enter($event, s)" @pointerleave="hide" @focus="enter($event, s)" @blur="hide" @keydown="moveFocus($event, hide)">
                <span v-if="share(s) >= 8">{{ s.value }}</span>
            </div>
        </div>
        <ul class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
            <li v-for="s in segments" :key="s.key" class="flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: s.color }"></span>{{ s.label }}: {{ s.value }}
            </li>
        </ul>
        <ChartTooltip :tooltip="tooltip" />
    </div>
</template>
