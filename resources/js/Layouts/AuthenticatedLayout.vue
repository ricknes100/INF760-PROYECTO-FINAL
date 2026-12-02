<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useAuth } from '@/Composables/useAuth';
import { Popover, PopoverButton, PopoverPanel } from '@headlessui/vue';
import { Dashboard, Community, SchoolBus, Wallet, Location, ChevronDown, BookContent, BarChart, UserCircle } from '@boxicons/vue';

const { can } = useAuth();

const navLinks = [
    { label: 'Principal', routeName: 'dashboard',    activePattern: 'dashboard',   icon: Dashboard },
    { label: 'Afiliados', routeName: 'members.index', activePattern: 'members.*',  icon: Community,  permission: 'members.view' },
    { label: 'Líneas',    routeName: 'lines.index',   activePattern: 'lines.*',    icon: SchoolBus, permission: 'lines.view' },
    { label: 'Asignaciones', routeName: 'assignments.index', activePattern: 'assignments.*', icon: SchoolBus, permission: 'assignments.view' },
    { label: 'Paradas',   routeName: 'stops.index',   activePattern: 'stops.*',    icon: Location, permission: 'stops.view' },
    { label: 'Cobros',    routeName: 'charges.index',  activePattern: 'charges.*', icon: Wallet, permission: 'charges.view' },
    { label: 'Actas',     routeName: 'minutes.index',  activePattern: 'minutes.*', icon: BookContent, permission: 'minutes.view' },
    { label: 'Usuarios', routeName: 'users.index',  activePattern: 'users.*', icon: UserCircle, permission: 'users.view' },
    { label: 'Informes', routeName: 'reports.index',  activePattern: 'reports.*', icon: BarChart, permission: 'reports.view' },
    { label: 'Mi estado de cuenta', routeName: 'portal.account', activePattern: 'portal.account', icon: Wallet,    permission: 'account.view' },
    { label: 'Mi línea de hoy',            routeName: 'portal.line',    activePattern: 'portal.line',    icon: SchoolBus, permission: 'assignment.view' },
];

const visibleLinks = computed(() => {
    return navLinks.filter(link => {
        return !link.permission || can(link.permission);
    });
});

</script>

<template>
    <main>
        <section class="w-full h-screen">
            <div class="flex h-[calc(100%-64px)]">
                <aside class="flex flex-col gap-y-1 h-screen border-r border-gray-200 w-[18%] px-4">
                    <div class="flex shrink-0 items-center h-20 gap-x-2">
                        <Link :href="route('dashboard')" class="shrink-0">
                            <ApplicationLogo class="block h-12 w-12 object-contain" alt="Ir al panel" />
                        </Link>
                        <div class="min-w-0 leading-tight max-lg:hidden">
                            <p class="truncate text-sm font-semibold text-slate-700">Sindicato de Microbuses</p>
                            <p class="truncate text-xs text-slate-500">16 de Noviembre</p>
                        </div>
                    </div>
                    <NavLink 
                        v-for="link in visibleLinks"
                        :key="link.routeName"
                        :href="route(link.routeName)" 
                        :active="route().current(link.activePattern)">
                        <component :is="link.icon"/>
                        <span>{{ link.label }}</span>
                    </NavLink>
                </aside>
                <div class="w-full">
                    <nav class="w-full h-16 flex px-8 justify-end">
                        <Popover class="relative max-lg:hidden mt-1.5 w-56">
                                <PopoverButton>
                                    <div class="flex gap-4 items-center justify-end">
                                        <UserAvatar
                                            :photo-url="$page.props.auth.user.avatar_url"
                                            :name="$page.props.auth.user.name"
                                            size="sm" />
                                        <span class="font-medium text-slate-700 text-sm">{{ $page.props.auth.user.name }}</span>
                                        <div class="bg-white rounded-full fill-slate-600">
                                            <ChevronDown/>
                                        </div>
                                    </div>
                                </PopoverButton>

                                <PopoverPanel class="absolute left-1/2 z-10 w-full min-w-max -translate-x-28 transform sm:px-0 lg:max-w-3xl">
                                    <div class="overflow-hidden rounded-lg shadow-lg ring-1 ring-black ring-opacity-5 p-6 bg-white">
                                        <DropdownLink :href="route('profile.edit')">
                                            Mi perfil
                                        </DropdownLink>
                                        <DropdownLink :href="route('logout')" method="post" as="button">
                                            Cerrar sesión
                                        </DropdownLink>
                                    </div>
                                </PopoverPanel>
                        </Popover>
                    </nav>
                    <slot />
                </div>
            </div>
        </section>
    </main>

</template>
