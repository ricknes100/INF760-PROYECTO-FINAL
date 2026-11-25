<script setup>
import {
    TransitionRoot,
    TransitionChild,
    Dialog,
    DialogPanel,
    DialogTitle,
    TabGroup,
    TabList,
    Tab,
    TabPanels,
    TabPanel
} from '@headlessui/vue';
import { X, Bus } from '@boxicons/vue';
import DirectionPanel from '../Components/DirectionPanel.vue';

defineProps({
    open: Boolean,
    line: Object
});

defineEmits(['close', 'edit', 'deactivate']);
</script>

<template>
    <TransitionRoot appear :show="open && !!line" as="template">
        <Dialog as="div" @close="$emit('close')" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">

                        <DialogPanel
                            class="w-full lg:w-3/4 max-h-[95vh] min-h-max transform overflow-y-auto rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <DialogTitle as="h3"
                                class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Bus size="sm" />
                                </div>
                                Detalle Línea
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div class="w-full">
                                <TabGroup>
                                    <TabList class="flex space-x-2 p-2 h-12">
                                        <Tab>
                                            Línea
                                        </Tab>
                                        <Tab>
                                            Asignados
                                        </Tab>
                                    </TabList>
                                    <TabPanels>
                                        <TabPanel>
                                            <div class="flex items-center gap-x-4 mb-4">
                                                <div class="h-16 w-16 flex flex-col items-center justify-center rounded-lg"
                                                    :style="{ backgroundColor: '#' + line.color + '4D', color: '#' + line.color }">
                                                    <span class="uppercase text-xs">Línea</span>
                                                    <span class="text-3xl font-bold">{{ line.name }}</span>
                                                </div>
                                                <span class="badge" :class="line.active ? 'badge-success' : 'badge-error'">
                                                    {{ line.active ? 'Activo' : 'Inactivo' }}
                                                </span>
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
                                                        <DirectionPanel
                                                            :direction="line.directions[dir]"
                                                            :label="dir"
                                                            :color="line.color"
                                                            :active="line.active"
                                                            @edit="$emit('edit', line)"
                                                            @deactivate="$emit('deactivate', line)" />
                                                    </TabPanel>
                                                </TabPanels>
                                            </TabGroup>
                                        </TabPanel>
                                        <TabPanel>Asignación de líneas</TabPanel>
                                    </TabPanels>
                                </TabGroup>
                            </div>

                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>