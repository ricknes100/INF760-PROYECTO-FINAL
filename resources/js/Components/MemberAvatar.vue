<script setup>
import { computed, ref, watch } from 'vue';

// Foto redonda del afiliado; si no tiene (o no carga), avatar con sus iniciales.
const props = defineProps({
    person: { type: Object, default: null },   // { name, first_surname, ci }
    photoUrl: { type: String, default: null },
    size: { type: String, default: 'md' },      // sm | md | lg
});

const failed = ref(false);
watch(() => props.photoUrl, () => (failed.value = false));

const initials = computed(() => {
    const first = props.person?.name?.trim()?.[0] ?? '';
    const last = props.person?.first_surname?.trim()?.[0] ?? '';
    return (first + last).toUpperCase() || '?';
});

// Color estable por CI, para distinguir avatares sin foto.
const PALETTE = ['bg-sky-600', 'bg-emerald-600', 'bg-amber-600', 'bg-rose-600', 'bg-violet-600', 'bg-teal-600', 'bg-indigo-600', 'bg-orange-600'];
const color = computed(() => {
    const key = String(props.person?.ci ?? initials.value);
    let hash = 0;
    for (const ch of key) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
    return PALETTE[hash % PALETTE.length];
});

const sizeClass = computed(() => ({
    sm: 'h-10 w-10 text-sm',
    md: 'h-14 w-14 text-lg',
    lg: 'h-20 w-20 text-2xl',
}[props.size] ?? 'h-14 w-14 text-lg'));
</script>

<template>
    <img
        v-if="photoUrl && !failed"
        :src="photoUrl"
        :alt="`Foto de ${person?.name ?? 'afiliado'}`"
        class="shrink-0 rounded-full object-cover object-top bg-gray-100"
        :class="sizeClass"
        @error="failed = true" />
    <div
        v-else
        class="shrink-0 rounded-full flex items-center justify-center font-medium text-white select-none"
        :class="[sizeClass, color]"
        role="img"
        :aria-label="`Avatar de ${person?.name ?? 'afiliado'}`">
        {{ initials }}
    </div>
</template>
