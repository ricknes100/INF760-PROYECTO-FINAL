<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import { Link } from '@inertiajs/vue3';

import { Dashboard, Community, SchoolBus } from '@boxicons/vue';
</script>

<template>
    <main>
        <section class="w-full h-screen">
            <div class="flex h-[calc(100%-64px)]">
                <aside class="flex flex-col gap-y-1 h-screen border-r border-gray-200 w-[15%] px-4">
                    <div class="flex shrink-0 items-center h-20 gap-x-2">
                        <Link :href="route('dashboard')">
                            <ApplicationLogo class="block h-9 w-auto fill-current text-gray-800" />
                        </Link>
                        Logo
                    </div>
                    <NavLink :href="route('dashboard')" :active="route().current('dashboard')">
                        <Dashboard />
                        <span>Principal</span>
                    </NavLink>
                    <NavLink :href="route('members.index')" :active="route().current('members.*')">
                        <Community />
                        <span>Afiliados</span>
                    </NavLink>
                    <NavLink :href="route('lines.index')" :active="route().current('lines.*')">
                        <SchoolBus />
                        <span>Líneas</span>
                    </NavLink>
                </aside>
                <div class="w-full">
                    <nav className="w-full h-16 flex px-8 justify-end">
                        <div class="hidden sm:ms-6 sm:flex sm:items-center">
                            <!-- Settings Dropdown -->
                            <div class="relative ms-3">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <span class="inline-flex rounded-md">
                                            <button type="button"
                                                class="inline-flex items-center rounded-md border border-transparent bg-white px-3 py-2 text-sm font-medium leading-4 text-gray-500 transition duration-150 ease-in-out hover:text-gray-700 focus:outline-none">
                                                {{ $page.props.auth.user.name }}

                                                <svg class="-me-0.5 ms-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                                    viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd"
                                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                        clip-rule="evenodd" />
                                                </svg>
                                            </button>
                                        </span>
                                    </template>

                                    <template #content>
                                        <DropdownLink :href="route('profile.edit')">
                                            Mi perfil
                                        </DropdownLink>
                                        <DropdownLink :href="route('logout')" method="post" as="button">
                                            Cerrar sesión
                                        </DropdownLink>
                                    </template>
                                </Dropdown>
                            </div>
                        </div>
                    </nav>
                    <slot />
                </div>
            </div>
        </section>
    </main>

</template>
