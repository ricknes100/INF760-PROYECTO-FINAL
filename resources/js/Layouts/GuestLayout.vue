<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="w-full flex">
        <img src="/images/fondo.jpg" alt="" class="hidden md:block w-3/5 h-screen"/>
        <div class="flex flex-1 min-h-screen flex-col items-center bg-gray-100 pt-6 sm:justify-center sm:pt-0">
            <div class="flex flex-col items-center px-4 text-center">
                <Link href="/">
                    <ApplicationLogo class="h-28 w-28 object-contain" />
                </Link>
                <p class="mt-3 font-semibold text-slate-700">Sindicato de Colectivos y Microbuses 16 de Noviembre</p>
                <p class="text-slate-600">Ingresa tus datos para continuar</p>
            </div>

            <div class="mt-6 w-full overflow-hidden bg-white px-6 py-4 shadow-md sm:max-w-md sm:rounded-lg">
                <slot />
            </div>
        </div>
    </div>
</template>
