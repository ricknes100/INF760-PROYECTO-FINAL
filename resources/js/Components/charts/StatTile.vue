<script setup>
import { Link } from '@inertiajs/vue3';
import './theme.css';

// Tarjeta KPI; con `href` toda la tarjeta es un enlace.
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    hint: { type: String, default: '' },
    delta: { type: Number, default: null },      // variación porcentual
    href: { type: String, default: null },
});
</script>

<template>
    <component :is="href ? Link : 'div'" :href="href ?? undefined"
        class="chart-focus block min-w-0 rounded-xl border border-slate-200 p-5"
        :class="{ 'hover:border-slate-400': href }">
        <p class="text-sm font-medium text-slate-700">{{ label }}</p>
        <p class="text-2xl font-semibold sm:text-3xl text-slate-800 tabular-nums break-words">{{ value }}</p>
        <p v-if="delta !== null" class="text-xs text-slate-500">
            <span aria-hidden="true">{{ delta >= 0 ? '▲' : '▼' }}</span>
            {{ delta >= 0 ? '+' : '−' }}{{ Math.abs(delta) }}% vs. mes anterior
        </p>
        <p v-if="hint" class="text-xs text-slate-500">{{ hint }}</p>
        <slot />
    </component>
</template>
