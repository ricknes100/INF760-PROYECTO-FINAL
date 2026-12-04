<script setup>
import { computed } from 'vue';

// Tooltip flotante dentro del contenedor (relative) del gráfico; nunca se sale por los lados.
const props = defineProps({
    tooltip: { type: Object, default: null },   // { x, y, width, title, rows: [{ label, value, color? }] }
});

const style = computed(() => {
    const { x, y, width } = props.tooltip;
    const align = x < 90 ? '0%' : x > width - 90 ? '-100%' : '-50%';

    return { left: `${x}px`, top: `${y - 10}px`, transform: `translate(${align}, -100%)` };
});
</script>

<template>
    <div v-if="tooltip" role="tooltip" :style="style"
        class="pointer-events-none absolute z-20 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700">
        <div class="font-medium">{{ tooltip.title }}</div>
        <div v-for="row in tooltip.rows" :key="row.label" class="flex items-center gap-2">
            <span v-if="row.color" class="h-2 w-2 rounded-full" :style="{ backgroundColor: row.color }"></span>
            <span class="text-slate-500">{{ row.label }}</span>
            <span class="ml-auto pl-3 tabular-nums">{{ row.value }}</span>
        </div>
    </div>
</template>
