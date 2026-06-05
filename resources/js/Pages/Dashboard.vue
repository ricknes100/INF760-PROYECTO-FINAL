<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';

const { user, can, hasRole } = useAuth()
</script>

<template>

    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Dashboard
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <p>Bienvenido, {{ user.name }} ({{ user.role }})</p>
                        <button v-if="can('users.create')">+ Nuevo Usuario</button>
                        <button v-if="can('users.delete')">Eliminar</button>
                        <div v-if="hasRole('admin')">Panel solo para admins</div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
