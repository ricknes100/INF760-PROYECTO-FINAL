<script setup>
import { computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { useRoleLabels } from '@/Composables/useRoleLabels';

defineProps({
    // true con una contraseña temporal (alta o restablecimiento por el administrador)
    mustChangePassword: {
        type: Boolean,
        default: false,
    },
});

// Datos de solo lectura: los modifican el administrador (Usuarios) o la secretaría (Afiliados).
const user = computed(() => usePage().props.auth.user);
const { roleLabel } = useRoleLabels();
const fields = computed(() => [
    ['Nombre', user.value.name],
    ['Correo electrónico', user.value.email],
    ['Rol', roleLabel(user.value.role)],
]);
</script>

<template>
    <Head title="Mi perfil" />

    <AuthenticatedLayout>
        <div class="py-6 sm:py-12">
            <div class="mx-auto w-full max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <h1 class="text-xl text-slate-700 sm:text-2xl">Mi perfil</h1>

                <div v-if="mustChangePassword" role="alert"
                    class="rounded-lg border border-[#fcd34d] bg-[#fffbeb] px-4 py-3 text-sm text-[#92400e]">
                    Debes cambiar tu contraseña temporal para continuar. Mientras no la cambies, solo puedes
                    usar esta página o cerrar sesión. La nueva contraseña debe tener al menos 10 caracteres,
                    con letras y números, y ser distinta de la temporal.
                </div>

                <div class="rounded-lg bg-white p-4 shadow sm:p-8">
                    <section class="w-full max-w-xl" aria-labelledby="account-title">
                        <h2 id="account-title" class="text-lg font-medium text-gray-900">Información de la cuenta</h2>
                        <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start sm:gap-6">
                            <UserAvatar :photo-url="user.avatar_url" :name="user.name" size="lg" />
                            <dl class="min-w-0 space-y-3">
                                <div v-for="[label, value] in fields" :key="label">
                                    <dt class="text-xs uppercase text-slate-500">{{ label }}</dt>
                                    <dd class="break-words text-slate-800">{{ value }}</dd>
                                </div>
                            </dl>
                        </div>
                        <p class="mt-4 text-sm text-slate-500">
                            Para modificar tus datos comunícate con la secretaría o con el administrador del sistema.
                        </p>
                    </section>
                </div>

                <div class="rounded-lg bg-white p-4 shadow sm:p-8">
                    <UpdatePasswordForm class="w-full max-w-xl" />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
