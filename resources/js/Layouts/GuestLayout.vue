<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="w-full flex">
        <img src="/images/fondo.jpg" alt="" class="hidden md:block w-3/5 h-screen"/>
        <div class="flex min-w-0 flex-1 min-h-screen flex-col items-center justify-center bg-gray-100 px-4 py-6">
            <div class="flex flex-col items-center px-4 text-center">
                <Link href="/">
                    <ApplicationLogo class="h-20 w-20 object-contain sm:h-28 sm:w-28" />
                </Link>
                <p class="mt-3 font-semibold text-slate-700">Sindicato de Colectivos y Microbuses 16 de Noviembre</p>
                <p class="text-slate-600">Ingresa tus datos para continuar</p>
            </div>

            <div class="mt-6 w-full overflow-hidden rounded-lg bg-white px-4 py-4 shadow-md sm:max-w-md sm:px-6">
                <slot />
            </div>
        </div>
    </div>
</template>
