<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ChartTooltip from './ChartTooltip.vue';
import { useChartTooltip, moveFocus } from './useChart';

// Barras horizontales de mayor a menor (máx. 6 + "Otros"). En modo meter muestran pagado/cobrado.
const props = defineProps({
    // [{ key, label, value, paid?, color?, href? }]; en modo meter `value` es lo cobrado.
    items: { type: Array, required: true },
    format: { type: Function, default: (v) => String(v) },
    meter: { type: Boolean, default: false },
    valueLabel: { type: String, default: 'Total' },
});

const MAX = 6;
const el = ref(null);
const { tooltip, show, hide } = useChartTooltip();

const rows = computed(() => {
    const sorted = [...props.items].sort((a, b) => b.value - a.value);
    if (sorted.length <= MAX) return sorted;

    const rest = sorted.slice(MAX);

    return [...sorted.slice(0, MAX), {
        key: 'otros', label: `Otros (${rest.length})`,
        value: rest.reduce((s, r) => s + r.value, 0), paid: rest.reduce((s, r) => s + (r.paid ?? 0), 0),
    }];
});
const max = computed(() => Math.max(1, ...rows.value.map(r => r.value)));
const percent = (r) => (r.value > 0 ? Math.min(100, Math.round((r.paid / r.value) * 1000) / 10) : 0);
const widthOf = (r) => (props.meter ? percent(r) : (r.value / max.value) * 100);
const figure = (r) => (props.meter ? `${percent(r)}%` : props.format(r.value));

const details = (r) => (props.meter
    ? [{ label: 'Cobrado', value: props.format(r.value) }, { label: 'Pagado', value: props.format(r.paid) },
        { label: 'Saldo', value: props.format(Math.max(0, r.value - r.paid)) }]
    : [{ label: props.valueLabel, value: props.format(r.value) }]);
const ariaLabel = (r) => `${r.label}: ${details(r).map(d => `${d.label} ${d.value}`).join(', ')}`;
const enter = (event, r) => show(event, el.value, r.label, details(r));
</script>

<template>
    <div ref="el" class="relative" data-chart>
        <component :is="r.href ? Link : 'div'" v-for="r in rows" :key="r.key" :href="r.href ?? undefined" tabindex="0" data-mark
            class="chart-focus group flex items-center gap-3 rounded-md py-2 text-sm" :aria-label="ariaLabel(r)"
            @pointermove="enter($event, r)" @pointerleave="hide" @focus="enter($event, r)" @blur="hide" @keydown="moveFocus($event, hide)">
            <span class="flex w-2/5 min-w-0 items-center gap-2 text-slate-700">
                <span v-if="r.color" class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: r.color }"></span>
                <span class="truncate">{{ r.label }}</span>
            </span>
            <span class="h-2 flex-1 overflow-hidden rounded-r" :class="{ 'bg-slate-100': meter }">
                <span class="chart-grow-x block h-full rounded-r bg-[var(--chart-context)] group-hover:bg-[var(--chart-hover)] group-focus:bg-[var(--chart-hover)]"
                    :style="{ width: widthOf(r) + '%' }"></span>
            </span>
            <span class="w-16 shrink-0 text-right text-slate-500 tabular-nums">{{ figure(r) }}</span>
        </component>
        <ChartTooltip :tooltip="tooltip" />
    </div>
</template>
