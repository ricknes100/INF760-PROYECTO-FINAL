<script setup>
defineProps({
    // En blanco, para fondos oscuros (el logo original es #334155).
    light: { type: Boolean, default: false },
});
</script>

<template>
    <img src="/images/logo-sindicato.svg" alt="Sindicato 16 de Noviembre" draggable="false"
        :class="{ 'brightness-0 invert': light }">
</template>
