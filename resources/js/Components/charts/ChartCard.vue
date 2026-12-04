<script setup>
import { ref } from 'vue';
import './theme.css';

// Contenedor de un gráfico: título, rango, vista de tabla accesible, esqueleto y estado vacío.
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    description: { type: String, default: '' },           // nombre accesible del gráfico
    ranges: { type: Array, default: null },               // [{ value, label }]
    modelValue: { type: Number, default: null },
    loading: { type: Boolean, default: false },
    empty: { type: String, default: '' },                 // frase del estado vacío; '' = hay datos
    table: { type: Object, default: null },               // { columns: [], rows: [[]] }
});

defineEmits(['update:modelValue']);

const asTable = ref(false);
</script>

<template>
    <section class="rounded-xl border border-slate-200 p-3 min-w-0 sm:p-5" :aria-label="description || title" :aria-busy="loading">
        <header class="flex flex-wrap items-start justify-between gap-2 mb-4">
            <div>
                <h2 class="text-sm font-medium text-slate-700">{{ title }}</h2>
                <p v-if="subtitle" class="text-xs text-slate-500">{{ subtitle }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <slot name="actions" />
                <div v-if="ranges" class="flex flex-wrap rounded-lg border border-slate-200 p-0.5" role="group" aria-label="Rango">
                    <button v-for="r in ranges" :key="r.value" type="button" class="chart-focus min-h-[40px] rounded-md px-3 py-0.5 text-xs lg:min-h-0 lg:px-2"
                        :class="modelValue === r.value ? 'bg-slate-700 text-white' : 'text-slate-500'"
                        :aria-pressed="modelValue === r.value" @click="$emit('update:modelValue', r.value)">
                        {{ r.label }}
                    </button>
                </div>
                <button v-if="table && !empty && !loading" type="button" class="chart-focus min-h-[44px] text-xs text-slate-500 underline lg:min-h-0" @click="asTable = !asTable">
                    {{ asTable ? 'Ver gráfico' : 'Ver como tabla' }}
                </button>
            </div>
        </header>

        <div v-if="loading" class="chart-skeleton h-44 animate-pulse rounded-lg bg-slate-100" role="status" aria-label="Cargando"></div>
        <p v-else-if="empty" class="py-14 text-center text-slate-400">{{ empty }}</p>
        <div v-else-if="asTable && table" class="max-h-64 overflow-auto">
            <table class="text-slate-700">
                <caption class="sr-only">{{ description || title }}</caption>
                <thead>
                    <tr><th v-for="c in table.columns" :key="c" scope="col">{{ c }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="(row, i) in table.rows" :key="i" class="border-t border-slate-200">
                        <th scope="row" class="font-normal">{{ row[0] }}</th>
                        <td v-for="(cell, j) in row.slice(1)" :key="j" class="tabular-nums">{{ cell }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <slot v-else />
        <slot name="note" />
    </section>
</template>
