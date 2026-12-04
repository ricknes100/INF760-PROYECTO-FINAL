<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
});

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <input
        class="min-h-[44px] rounded-md border-gray-300 text-base shadow-sm focus:border-primary focus:ring-primary md:text-sm lg:min-h-0"
        v-model="model"
        ref="input"
    />
</template>
