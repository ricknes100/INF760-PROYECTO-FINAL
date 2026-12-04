<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import UserMenu from '@/Components/UserMenu.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useAuth } from '@/Composables/useAuth';
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue';
import { Dashboard, Community, SchoolBus, Wallet, Location, BookContent, BarChart, UserCircle, Menu, X, Path } from '@boxicons/vue';

const { can } = useAuth();

const navLinks = [
    { label: 'Principal', routeName: 'dashboard',    activePattern: 'dashboard',   icon: Dashboard },
    { label: 'Afiliados', routeName: 'members.index', activePattern: 'members.*',  icon: Community,  permission: 'members.view' },
    { label: 'Líneas',    routeName: 'lines.index',   activePattern: 'lines.*',    icon: SchoolBus, permission: 'lines.view' },
    { label: 'Tramos',    routeName: 'segments.index', activePattern: 'segments.*', icon: Path, permission: 'segments.view' },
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

// Sección actual, para la barra superior de escritorio.
const section = computed(() => (route().current('profile.edit')
    ? 'Mi perfil'
    : navLinks.find(link => route().current(link.activePattern))?.label ?? ''));

// Panel lateral (menos de lg). Se cierra al navegar y al pasar a escritorio.
const menuOpen = ref(false);
const closeMenu = () => (menuOpen.value = false);
let stopNavigate = null;
let desktop = null;
const onDesktop = (event) => event.matches && closeMenu();

onMounted(() => {
    stopNavigate = router.on('navigate', closeMenu);
    desktop = window.matchMedia('(min-width: 1024px)');
    desktop.addEventListener('change', onDesktop);
});
onBeforeUnmount(() => {
    stopNavigate?.();
    desktop?.removeEventListener('change', onDesktop);
});
</script>

<template>
    <main class="min-h-screen lg:flex">
        <!-- Escritorio: barra lateral fija -->
        <aside class="hidden lg:flex flex-col gap-y-1 w-64 shrink-0 sticky top-0 h-screen overflow-y-auto border-r border-gray-200 px-4">
            <div class="flex shrink-0 items-center h-20 gap-x-2">
                <Link :href="route('dashboard')" class="shrink-0">
                    <ApplicationLogo class="block h-12 w-12 object-contain" alt="Ir al panel" />
                </Link>
                <div class="min-w-0 leading-tight">
                    <p class="truncate text-sm font-semibold text-slate-700">Sindicato de Microbuses</p>
                    <p class="truncate text-xs text-slate-500">16 de Noviembre</p>
                </div>
            </div>
            <NavLink v-for="link in visibleLinks" :key="link.routeName" :href="route(link.routeName)" :active="route().current(link.activePattern)">
                <component :is="link.icon"/>
                <span>{{ link.label }}</span>
            </NavLink>
        </aside>

        <div class="flex min-h-screen min-w-0 flex-1 flex-col">
            <!-- Celular y tablet: barra superior -->
            <header class="lg:hidden sticky top-0 z-[9] border-b border-gray-200 bg-white pt-[env(safe-area-inset-top)]">
                <div class="flex h-14 items-center gap-2 px-2">
                    <button type="button" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-700"
                        aria-label="Abrir menú" :aria-expanded="menuOpen" @click="menuOpen = true">
                        <Menu />
                    </button>
                    <Link :href="route('dashboard')" class="flex min-h-11 min-w-0 flex-1 items-center gap-2">
                        <ApplicationLogo class="h-9 w-9 shrink-0 object-contain" alt="" />
                        <span class="truncate text-sm font-semibold text-slate-700">16 de Noviembre</span>
                    </Link>
                    <UserMenu compact />
                </div>
            </header>

            <!-- Escritorio: sección actual y menú de usuario -->
            <header class="hidden lg:flex sticky top-0 z-[9] h-16 w-full shrink-0 items-center justify-between border-b border-slate-200 bg-white/90 px-8 backdrop-blur">
                <span class="text-sm font-medium text-slate-500">{{ section }}</span>
                <UserMenu />
            </header>

            <slot />
        </div>

        <TransitionRoot :show="menuOpen" as="template">
            <Dialog class="relative z-50 lg:hidden" @close="closeMenu">
                <TransitionChild as="template" enter="duration-200 ease-out motion-reduce:duration-0" enter-from="opacity-0" enter-to="opacity-100"
                    leave="duration-150 ease-in motion-reduce:duration-0" leave-from="opacity-100" leave-to="opacity-0">
                    <div class="fixed inset-0 bg-black/40" aria-hidden="true"></div>
                </TransitionChild>
                <div class="fixed inset-0 flex">
                    <TransitionChild as="template" enter="transition-transform duration-200 ease-out motion-reduce:transition-none" enter-from="-translate-x-full" enter-to="translate-x-0"
                        leave="transition-transform duration-150 ease-in motion-reduce:transition-none" leave-from="translate-x-0" leave-to="-translate-x-full">
                        <DialogPanel class="flex h-full w-72 max-w-[85vw] flex-col gap-y-1 overflow-y-auto bg-white px-4 pb-4 pt-[env(safe-area-inset-top)]">
                            <div class="flex shrink-0 items-center gap-2 py-3">
                                <ApplicationLogo class="h-10 w-10 shrink-0 object-contain" alt="" />
                                <DialogTitle as="div" class="min-w-0 flex-1 leading-tight">
                                    <span class="block truncate text-sm font-semibold text-slate-700">Sindicato de Microbuses</span>
                                    <span class="block truncate text-xs text-slate-500">16 de Noviembre</span>
                                </DialogTitle>
                                <button type="button" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-700" aria-label="Cerrar menú" @click="closeMenu">
                                    <X />
                                </button>
                            </div>
                            <nav class="flex flex-col gap-y-1" aria-label="Principal">
                                <NavLink v-for="link in visibleLinks" :key="link.routeName" :href="route(link.routeName)" :active="route().current(link.activePattern)" @click="closeMenu">
                                    <component :is="link.icon"/>
                                    <span>{{ link.label }}</span>
                                </NavLink>
                            </nav>
                            <div class="mt-auto border-t border-gray-200 pt-2">
                                <DropdownLink :href="route('profile.edit')" class="py-3" @click="closeMenu">Mi perfil</DropdownLink>
                                <DropdownLink :href="route('logout')" method="post" as="button" class="py-3">Cerrar sesión</DropdownLink>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </Dialog>
        </TransitionRoot>
    </main>
</template>
