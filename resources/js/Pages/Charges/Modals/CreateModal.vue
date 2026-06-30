<script setup>
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { X } from '@boxicons/vue';

const props = defineProps({
    open: Boolean
});

defineEmits(['close']);
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="$emit('close')" class="relative z-10">

            <TransitionChild 
                as="template" 
                enter="duration-300 ease-out" 
                enter-from="opacity-0" 
                enter-to="opacity-100"
                leave="duration-200 ease-in" 
                leave-from="opacity-100" 
                leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild 
                        as="template" 
                        enter="duration-300 ease-out" 
                        enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" 
                        leave="duration-200 ease-in" 
                        leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">

                        <DialogPanel
                            class="w-1/3 min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900">
                                Nuevo Cobro
                            </DialogTitle>

                            <div className="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div className="w-full h-full flex flex-col">
                                <form autoComplete="off">
                                    <div class="flex max-sm:flex-col gap-8 mb-8">
                                        <div class="flex flex-1 flex-col gap-4">
                                            <div>
                                                <label htmlFor="name" class="text-slate-600 mb-2">Concepto</label>
                                                <input 
                                                    type="text"
                                                    id="name"
                                                    class="input" />
                                            </div>
                                            <div>
                                                <label htmlFor="description" class="text-slate-600 mb-2">Descripción</label>
                                                <textarea 
                                                    name="description" 
                                                    id="description" 
                                                    class="input"
                                                    rows="4"></textarea>
                                            </div>
                                            <div>
                                                <label htmlFor="amount" class="text-slate-600 mb-2">Monto</label>
                                                <input 
                                                    type="number" 
                                                    id="amount"
                                                    class="input"
                                                    placeholder="Bs" />
                                            </div>
                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="btn btn-light" @click="$emit('close')">Cancelar</button>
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