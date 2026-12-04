<script setup>
import { computed, ref } from 'vue';
import { X } from '@boxicons/vue';

const props = defineProps({
    modelValue: { type: [Number, String], default: '' },   // id de la parada o ''
    stops: { type: Array, required: true },
    label: { type: String, required: true },
    id: { type: String, required: true },
    placeholder: { type: String, default: 'Buscar parada...' },
});

const emit = defineEmits(['update:modelValue']);

const search = ref('');
const selected = computed(() => props.stops.find(s => s.id === Number(props.modelValue)) ?? null);
const matches = computed(() => {
    const q = search.value.trim().toLowerCase();

    return q ? props.stops.filter(s => s.name.toLowerCase().includes(q)).slice(0, 6) : [];
});

const choose = (value) => {
    search.value = '';
    emit('update:modelValue', value);
};
</script>

<template>
    <div class="relative">
        <label :for="id" class="mb-1 block text-sm text-slate-600">{{ label }}</label>
        <div v-if="selected" class="flex items-center justify-between gap-2 rounded-md border border-gray-300 px-3 py-2 text-sm text-slate-700">
            <span class="truncate">{{ selected.name }}</span>
            <button type="button" class="text-slate-500 hover:text-slate-800" :aria-label="`Quitar ${label.toLowerCase()}`" @click="choose('')">
                <X size="xs" />
            </button>
        </div>
        <template v-else>
            <input :id="id" v-model="search" type="text" class="input w-full" :placeholder="placeholder" @keydown.enter.prevent />
            <ul v-if="matches.length" class="absolute z-20 mt-1 max-h-40 w-full overflow-y-auto rounded-md border border-gray-200 bg-white text-sm shadow-lg">
                <li v-for="stop in matches" :key="stop.id">
                    <button type="button" class="block w-full px-4 py-2 text-left hover:bg-slate-100" @click="choose(stop.id)">{{ stop.name }}</button>
                </li>
            </ul>
        </template>
    </div>
</template>
