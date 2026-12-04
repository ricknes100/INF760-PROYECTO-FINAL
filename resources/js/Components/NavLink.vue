<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: {
        type: String,
        required: true,
    },
    active: {
        type: Boolean,
    },
});

const classes = computed(() =>
    props.active
        ? 'bg-primary rounded-2xl inline-flex min-h-11 min-w-0 shrink-0 gap-x-4 items-center px-4 py-3 leading-5 text-white transition duration-150 ease-in-out'
        : 'inline-flex min-h-11 min-w-0 shrink-0 rounded-2xl gap-x-4 items-center px-4 py-3 leading-5 text-gray-600 hover:bg-primary/20 hover:text-primary transition duration-150 ease-in-out',
);
</script>

<template>
    <Link :href="href" :class="[classes, '[&>span]:truncate [&>svg]:shrink-0']" :aria-current="active ? 'page' : undefined">
        <slot />
    </Link>
</template>
