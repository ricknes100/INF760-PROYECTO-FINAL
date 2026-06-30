<script setup>
import { Location, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

defineProps({
    open: Boolean,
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
                            class="w-3/5 min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Location size="sm" />
                                </div>
                                Nueva Parada
                            </DialogTitle>

                            <div className="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div className="w-full h-full flex flex-col mt-2">
                                <form autoComplete="off">
                                    <div class="flex max-sm:flex-col gap-8 mb-4">
                                        <div class="flex flex-col gap-4">
                                            <div>
                                                <label htmlFor="name" class="text-slate-600 mb-2">Nombre</label>
                                                <input 
                                                    type="text"
                                                    id="name"
                                                    class="input"
                                                    placeholder="Ej: Avenida Murillo"
                                                    required />
                                            </div>
                                            <div class="flex gap-x-2">
                                               <div class="flex-1">
                                                    <label htmlFor="latitude" class="text-slate-600 mb-2">Latitud</label>
                                                    <input 
                                                        type="number" 
                                                        id="latitude"
                                                        class="input"
                                                        value="0.123456"
                                                        disabled />
                                                </div>
                                                <div class="flex-1">
                                                    <label htmlFor="longitude" class="text-slate-600 mb-2">Longitud</label>
                                                    <input 
                                                        type="number" 
                                                        id="longitude" 
                                                        class="input"
                                                        value="0.123456"
                                                        disabled />
                                                </div>
                                            </div>
                                            
                                        </div>

                                        <div class="flex flex-1 flex-col min-h-96 text-center gap-y-2">
                                            <div class="flex-1 bg-light"></div>
                                            <span class="text-sm">Arrastra el pin para ajustar la ubicación</span>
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