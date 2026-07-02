<script setup>
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { X, Bus } from '@boxicons/vue';
import MapView from '@/Components/mapview/MapView.vue';

defineProps({
    open: Boolean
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
                                Nueva Línea
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div class="w-full">
                                <form autoComplete="off" class="mt-2">
                                    <div class="flex max-sm:flex-col gap-8 mb-4">
                                        <div class="w-1/4 flex flex-col gap-4">
                                            <div>
                                                <label htmlFor="name" class="text-slate-600 mb-2">Identificador de línea</label>
                                                <input 
                                                    type="text"
                                                    id="name"
                                                    class="input"
                                                    placeholder="Ej: A"
                                                    required />
                                            </div>
                                            <div>
                                                <label htmlFor="latitude" class="text-slate-600 mb-2">Dirección</label>
                                                <input 
                                                    type="number" 
                                                    id="latitude"
                                                    class="input"/>
                                            </div>
                                            <div>
                                                <label htmlFor="longitude" class="text-slate-600 mb-2">Color</label>
                                                <div class="flex flex-wrap gap-1">
                                                    <button type="button" class="btn-color bg-[#0ea5e9] border-4 border-white shadow-sm ring-2 ring-[#0ea5e9]"></button>
                                                    <button type="button" class="btn-color bg-[#f43f5e]"></button>
                                                    <button type="button" class="btn-color bg-[#22c55e]"></button>
                                                    <button type="button" class="btn-color bg-[#eab308]"></button>
                                                    <button type="button" class="btn-color bg-[#6366f1]"></button>
                                                    <button type="button" class="btn-color bg-[#14b8a6]"></button>
                                                    <button type="button" class="btn-color bg-[#f97316]"></button>
                                                </div>
                                            </div>
                                            
                                        </div>

                                        <div class="flex flex-1 flex-col min-h-96 text-center gap-y-2">
                                            <MapView />
                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="btn btn-light"
                                            @click="$emit('close')">Cancelar</button>
                                        <button type="submit" class="btn btn-primary">Guardar</button>
                                    </div>
                                </form>
                            </div>

                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
