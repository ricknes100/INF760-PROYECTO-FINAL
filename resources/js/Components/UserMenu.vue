<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/vue';
import { ArrowOutRightSquareHalf, ChevronDown, User } from '@boxicons/vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { useRoleLabels } from '@/Composables/useRoleLabels';

// Menú de usuario de las barras superiores (escritorio y, con `compact`, celular y tablet).
defineProps({
    compact: { type: Boolean, default: false },
});

const user = computed(() => usePage().props.auth.user);
const { roleLabel } = useRoleLabels();

const itemClass = (active) => ['flex h-11 w-full items-center gap-3 px-4 text-left text-sm text-slate-700 hover:bg-slate-50 focus:outline-none', { 'bg-slate-50': active }];
</script>

<template>
    <Menu as="div" class="relative shrink-0" v-slot="{ open }">
        <MenuButton class="flex min-h-[44px] items-center rounded-lg hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            :class="compact ? 'w-11 justify-center' : 'gap-3 px-2'" :aria-label="compact ? 'Menú de usuario' : undefined">
            <UserAvatar :photo-url="user.avatar_url" :name="user.name" size="sm" />
            <template v-if="!compact">
                <span class="min-w-0 text-left leading-tight">
                    <span class="block max-w-[180px] truncate text-sm font-medium text-slate-700">{{ user.name }}</span>
                    <span class="block text-xs text-slate-500">{{ roleLabel(user.role) }}</span>
                </span>
                <ChevronDown size="sm" aria-hidden="true" class="shrink-0 text-slate-500 transition-transform motion-reduce:transition-none" :class="{ 'rotate-180': open }" />
            </template>
        </MenuButton>

        <transition enter-active-class="transition duration-100 ease-out motion-reduce:transition-none" enter-from-class="scale-95 opacity-0" enter-to-class="scale-100 opacity-100"
            leave-active-class="transition duration-100 ease-in motion-reduce:transition-none" leave-from-class="scale-100 opacity-100" leave-to-class="scale-95 opacity-0">
            <MenuItems class="absolute right-0 top-full mt-1 w-72 max-w-[calc(100vw-1rem)] origin-top-right overflow-hidden rounded-xl border border-slate-200 bg-white shadow-md focus:outline-none">
                <div class="flex items-center gap-3 border-b border-slate-200 p-4">
                    <UserAvatar :photo-url="user.avatar_url" :name="user.name" size="md" />
                    <div class="min-w-0 leading-snug">
                        <span class="block truncate text-sm font-semibold text-slate-800">{{ user.name }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ user.email }}</span>
                        <span class="block text-xs text-slate-500">{{ roleLabel(user.role) }}</span>
                    </div>
                </div>
                <div class="py-1">
                    <MenuItem v-slot="{ active }">
                        <Link :href="route('profile.edit')" :class="itemClass(active)">
                            <User size="sm" aria-hidden="true" /> Mi perfil
                        </Link>
                    </MenuItem>
                    <MenuItem v-slot="{ active }">
                        <Link :href="route('logout')" method="post" as="button" :class="itemClass(active)">
                            <ArrowOutRightSquareHalf size="sm" aria-hidden="true" /> Cerrar sesión
                        </Link>
                    </MenuItem>
                </div>
            </MenuItems>
        </transition>
    </Menu>
</template>
