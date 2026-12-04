<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

// Recibe el objeto del paginador de Laravel (paginate()).
// Con `perPageOptions` activa el modo completo: selector de tamaño, "Primera"/"Última" y versión móvil.
// Sin esa prop el aspecto es el de siempre.
const props = defineProps({
    paginator: { type: Object, required: true },
    label: { type: String, default: '' },   // p. ej. "líneas" -> "Mostrando 1–12 de 25 líneas"
    filtered: { type: Boolean, default: false },   // con filtros: "... de 12 resultados"
    perPage: { type: Number, default: null },
    perPageOptions: { type: Array, default: null },
    only: { type: Array, default: () => [] },   // recarga parcial de Inertia ([] = completa)
});

const emit = defineEmits(['per-page']);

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

const extended = computed(() => !!props.perPageOptions?.length);
const visible = computed(() => props.paginator.last_page > 1
    || (extended.value && props.paginator.total > Math.min(...props.perPageOptions)));
const noun = computed(() => (props.filtered ? 'resultados' : props.label));

const prevUrl = computed(() => props.paginator.prev_page_url);
const nextUrl = computed(() => props.paginator.next_page_url);
const onFirst = computed(() => props.paginator.current_page <= 1);
const onLast = computed(() => props.paginator.current_page >= props.paginator.last_page);

const box = computed(() => ['px-3 py-1 rounded border', { 'inline-flex min-h-9 items-center': extended.value }]);
const wideOnly = computed(() => ({ 'max-sm:hidden': extended.value }));
</script>

<template>
    <div v-if="visible" class="flex flex-wrap items-center justify-between gap-3 mt-4 text-sm text-slate-600">
        <p>Mostrando {{ paginator.from }}–{{ paginator.to }} de {{ paginator.total }}<template v-if="noun"> {{ noun }}</template></p>

        <label v-if="extended" class="flex items-center gap-2">
            Mostrar
            <select class="rounded-md border-gray-300 py-1 pr-8 text-sm" :value="perPage" @change="emit('per-page', Number($event.target.value))">
                <option v-for="n in perPageOptions" :key="n" :value="n">{{ n }}</option>
            </select>
            por página
        </label>

        <nav class="flex flex-wrap items-center gap-1" :class="{ 'max-sm:w-full max-sm:justify-between': extended }" aria-label="Paginación">
            <template v-if="extended">
                <Link v-if="!onFirst" :href="pageUrl(1)" :only="only" preserve-state preserve-scroll :class="box" class="border-gray-300 max-sm:!hidden">Primera</Link>
                <span v-else aria-disabled="true" :class="box" class="border-gray-200 text-gray-400 max-sm:!hidden">Primera</span>
            </template>

            <Link v-if="prevUrl" :href="prevUrl" :only="only" preserve-state preserve-scroll :class="box" class="border-gray-300"><span v-if="extended" class="sm:hidden mr-1" aria-hidden="true">‹</span>Anterior</Link>
            <span v-else aria-disabled="true" :class="box" class="border-gray-200 text-gray-400"><span v-if="extended" class="sm:hidden mr-1" aria-hidden="true">‹</span>Anterior</span>

            <span v-if="extended" class="sm:hidden">Página {{ paginator.current_page }} de {{ paginator.last_page }}</span>

            <template v-for="(p, i) in pages" :key="i">
                <span v-if="p === '…'" class="px-2 text-gray-400" :class="wideOnly">…</span>
                <Link v-else :href="pageUrl(p)" :only="only" preserve-state preserve-scroll
                    :class="['px-3 py-1 rounded border', p === paginator.current_page ? 'bg-primary text-white border-primary' : 'border-gray-300', extended ? 'min-h-9 items-center inline-flex max-sm:!hidden' : '']"
                    :aria-label="`Ir a la página ${p}`"
                    :aria-current="p === paginator.current_page ? 'page' : undefined">{{ p }}</Link>
            </template>

            <Link v-if="nextUrl" :href="nextUrl" :only="only" preserve-state preserve-scroll :class="box" class="border-gray-300">Siguiente<span v-if="extended" class="sm:hidden ml-1" aria-hidden="true">›</span></Link>
            <span v-else aria-disabled="true" :class="box" class="border-gray-200 text-gray-400">Siguiente<span v-if="extended" class="sm:hidden ml-1" aria-hidden="true">›</span></span>

            <template v-if="extended">
                <Link v-if="!onLast" :href="pageUrl(paginator.last_page)" :only="only" preserve-state preserve-scroll :class="box" class="border-gray-300 max-sm:!hidden">Última</Link>
                <span v-else aria-disabled="true" :class="box" class="border-gray-200 text-gray-400 max-sm:!hidden">Última</span>
            </template>
        </nav>
    </div>
</template>
