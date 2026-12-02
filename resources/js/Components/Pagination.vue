<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

// Recibe el objeto del paginador de Laravel (paginate()).
const props = defineProps({
    paginator: { type: Object, required: true },
    label: { type: String, default: '' },   // p. ej. "líneas" -> "Mostrando 1–12 de 25 líneas"
});

const pageUrl = (page) => {
    const base = props.paginator.path;
    const url = new URL(props.paginator.first_page_url ?? base, window.location.origin);
    url.searchParams.set('page', page);
    return url.pathname + url.search;
};

// Números visibles: primera, última y las vecinas de la actual, con "…" en los huecos.
const pages = computed(() => {
    const { current_page: cur, last_page: last } = props.paginator;
    const set = new Set([1, last, cur - 1, cur, cur + 1]);
    const list = [...set].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
    const out = [];
    list.forEach((p, i) => {
        if (i && p - list[i - 1] > 1) out.push('…');
        out.push(p);
    });
    return out;
});

const prevUrl = computed(() => props.paginator.prev_page_url);
const nextUrl = computed(() => props.paginator.next_page_url);
</script>

<template>
    <div v-if="paginator.last_page > 1" class="flex flex-wrap items-center justify-between gap-3 mt-4 text-sm text-slate-600">
        <p>Mostrando {{ paginator.from }}–{{ paginator.to }} de {{ paginator.total }}<template v-if="label"> {{ label }}</template></p>

        <nav class="flex flex-wrap items-center gap-1" aria-label="Paginación">
            <Link v-if="prevUrl" :href="prevUrl" preserve-state preserve-scroll class="px-3 py-1 rounded border border-gray-300">Anterior</Link>
            <span v-else class="px-3 py-1 rounded border border-gray-200 text-gray-400">Anterior</span>

            <template v-for="(p, i) in pages" :key="i">
                <span v-if="p === '…'" class="px-2 text-gray-400">…</span>
                <Link v-else :href="pageUrl(p)" preserve-state preserve-scroll
                    class="px-3 py-1 rounded border"
                    :class="p === paginator.current_page ? 'bg-primary text-white border-primary' : 'border-gray-300'"
                    :aria-current="p === paginator.current_page ? 'page' : undefined">{{ p }}</Link>
            </template>

            <Link v-if="nextUrl" :href="nextUrl" preserve-state preserve-scroll class="px-3 py-1 rounded border border-gray-300">Siguiente</Link>
            <span v-else class="px-3 py-1 rounded border border-gray-200 text-gray-400">Siguiente</span>
        </nav>
    </div>
</template>
