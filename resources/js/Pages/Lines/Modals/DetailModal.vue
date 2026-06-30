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
import { X, Bus, Location, Directions, Path } from '@boxicons/vue';

defineProps({
    open: Boolean,
    line: Object
});

defineEmits(['close']);
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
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
                            class="w-full lg:w-3/4 h-[95vh] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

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
                                        <TabPanel class="flex">
                                            <div class="w-1/3 flex space-x-4 items-center">
                                                <div
                                                    class="h-24 w-24 bg-primary/20 text-primary flex flex-col items-center justify-center rounded-lg"
                                                    :style="{ backgroundColor: '#' + line.color + '4D', color: '#' + line.color }">
                                                    <span class="uppercase text-sm">Línea</span>
                                                    <span class="text-4xl font-bold">{{ line.name }}</span>
                                                </div>
                                                <div class="text-slate-700 flex flex-col space-y-2">
                                                    <div class="flex space-x-2">
                                                        <Location />
                                                        <span>24 Paradas</span>
                                                    </div>
                                                    <div class="flex space-x-2">
                                                        <Path />
                                                        <span>1.5 Km</span>
                                                    </div>
                                                    <div class="flex space-x-2">
                                                        <Directions />
                                                        <span>Sentido: {{ line.direction }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="bg-slate-100">
                                                Mapa
                                            </div>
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