<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import { Link } from '@inertiajs/vue3';
import { Popover, PopoverButton, PopoverPanel } from '@headlessui/vue';
import { Dashboard, Community, SchoolBus, Wallet, Location, ChevronDown } from '@boxicons/vue';

const navLinks = [
    { label: 'Principal', routeName: 'dashboard',    activePattern: 'dashboard',   icon: Dashboard  },
    { label: 'Afiliados', routeName: 'members.index', activePattern: 'members.*',  icon: Community  },
    { label: 'Líneas',    routeName: 'lines.index',   activePattern: 'lines.*',    icon: SchoolBus  },
    { label: 'Paradas',   routeName: 'stops.index',   activePattern: 'stops.*',    icon: Location   },
    { label: 'Cobros',    routeName: 'charges.index',  activePattern: 'charges.*', icon: Wallet     },
];

</script>

<template>
    <main>
        <section class="w-full h-screen">
            <div class="flex h-[calc(100%-64px)]">
                <aside class="flex flex-col gap-y-1 h-screen border-r border-gray-200 w-[18%] px-4">
                    <div class="flex shrink-0 items-center h-20 gap-x-2">
                        <Link :href="route('dashboard')">
                            <ApplicationLogo class="block h-9 w-auto fill-current text-gray-800" />
                        </Link>
                        Logo
                    </div>
                    <NavLink 
                        v-for="link in navLinks"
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
                                        <div
                                            src={photoURL}
                                            alt="Photo Profile"
                                            class="h-[44px] w-[44px] rounded-full object-cover object-top bg-light"/>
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
