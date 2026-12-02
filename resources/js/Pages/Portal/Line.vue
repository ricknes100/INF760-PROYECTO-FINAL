<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { TabGroup, TabList, Tab, TabPanels, TabPanel } from '@headlessui/vue';
import { useFormat } from '@/Composables/useFormat';
import DirectionPanel from '@/Pages/Lines/Components/DirectionPanel.vue';

defineProps({
    hasMember: Boolean,
    line: Object,       // { label, color, active, directions: { ida, vuelta } }
    today: String,
    history: Object,    // paginador de asignaciones pasadas
});

const { formatDate } = useFormat();
</script>

<template>
    <Head title="Mi línea de hoy" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6">
                <h1 class="text-2xl text-slate-700">Mi línea de hoy</h1>
            </div>

            <div class="px-8 pb-8 text-slate-700">
                <p v-if="!hasMember" class="rounded-lg border border-amber-300 bg-amber-50 text-amber-800 px-4 py-3">
                    Tu usuario no está asociado a un afiliado, por eso no tienes líneas asignadas. Consulta con la secretaría.
                </p>

                <template v-else>
                    <p v-if="!line" class="text-gray-500">Hoy no tienes una línea asignada.</p>

                    <section v-else>
                        <div class="flex items-center gap-x-4 mb-4">
                            <div class="h-16 w-16 flex flex-col items-center justify-center rounded-lg"
                                :style="{ backgroundColor: '#' + line.color + '4D', color: '#' + line.color }">
                                <span class="uppercase text-xs">Línea</span>
                                <span class="font-bold whitespace-nowrap px-1" :class="line.label.length > 3 ? 'text-lg' : 'text-3xl'">{{ line.label }}</span>
                            </div>
                            <div>
                                <p class="text-xl font-medium">Línea {{ line.label }}</p>
                                <p class="text-sm text-gray-500">Asignación del {{ formatDate(today) }} · ida y vuelta</p>
                            </div>
                        </div>

                        <TabGroup>
                            <TabList class="flex space-x-2 mb-3">
                                <Tab v-for="dir in ['ida', 'vuelta']" :key="dir" v-slot="{ selected }" as="template">
                                    <button type="button" class="px-3 py-1 rounded-md capitalize border border-slate-300 outline-none"
                                        :class="selected ? 'bg-primary text-white' : 'bg-white text-slate-700'">
                                        {{ dir }}
                                    </button>
                                </Tab>
                            </TabList>
                            <TabPanels>
                                <TabPanel v-for="dir in ['ida', 'vuelta']" :key="dir">
                                    <DirectionPanel :direction="line.directions[dir]" :label="dir" :line-label="line.label" :color="line.color" :active="line.active" />
                                </TabPanel>
                            </TabPanels>
                        </TabGroup>
                    </section>

                    <section class="mt-8">
                        <h2 class="text-lg font-medium mb-2">Mi historial</h2>
                        <div class="overflow-hidden rounded-lg border border-gray-200">
                            <table>
                                <thead class="text-sm bg-primary/10">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Línea</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in history.data" :key="item.id" class="border-t border-gray-200 text-gray-600">
                                        <td>{{ formatDate(item.date) }}</td>
                                        <td>
                                            <span class="inline-block size-3 rounded-full align-middle mr-2" :style="{ backgroundColor: '#' + item.line.color }"></span>
                                            Línea {{ item.line.label }}
                                        </td>
                                    </tr>
                                    <tr v-if="!history.data.length">
                                        <td colspan="2" class="text-center text-gray-500">Aún no tienes asignaciones pasadas.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="history.prev_page_url || history.next_page_url" class="flex gap-4 mt-2 text-sm">
                            <Link v-if="history.prev_page_url" :href="history.prev_page_url" class="text-primary" preserve-scroll>← Más recientes</Link>
                            <Link v-if="history.next_page_url" :href="history.next_page_url" class="text-primary" preserve-scroll>Más antiguas →</Link>
                        </div>
                    </section>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
