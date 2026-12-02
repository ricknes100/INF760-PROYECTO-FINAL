<script setup>
import { computed, ref, watch } from 'vue';
import { avatarSizeClass } from '@/Composables/useAvatar';

// Avatar redondo de un usuario: la foto (URL protegida del afiliado) o, si no hay o no carga,
// una silueta de persona dibujada con SVG inline (sin pedir archivos externos).
const props = defineProps({
    photoUrl: { type: String, default: null },
    name: { type: String, default: '' },
    size: { type: String, default: 'md' },   // sm | md | lg
});

const failed = ref(false);
watch(() => props.photoUrl, () => (failed.value = false));

const sizeClass = computed(() => avatarSizeClass(props.size));
const label = computed(() => props.name || 'usuario');
</script>

<template>
    <img
        v-if="photoUrl && !failed"
        :src="photoUrl"
        :alt="`Foto de ${label}`"
        class="shrink-0 rounded-full object-cover object-top bg-gray-100"
        :class="sizeClass"
        @error="failed = true" />
    <span
        v-else
        class="shrink-0 rounded-full bg-slate-200 text-slate-400 overflow-hidden inline-flex items-end justify-center select-none"
        :class="sizeClass"
        role="img"
        :aria-label="`Avatar de ${label}`">
        <!-- Silueta: cabeza y hombros -->
        <svg viewBox="0 0 24 24" class="h-full w-full" fill="currentColor" aria-hidden="true" focusable="false">
            <circle cx="12" cy="9" r="4.2" />
            <path d="M3.5 24c0-5 3.8-8.2 8.5-8.2s8.5 3.2 8.5 8.2z" />
        </svg>
    </span>
</template>
