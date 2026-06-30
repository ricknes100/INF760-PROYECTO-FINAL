<script setup>
import { ref } from 'vue'
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle, RadioGroup, RadioGroupOption } from '@headlessui/vue';
import { X, InfoCircle, Plus, Bus, CheckCircle } from '@boxicons/vue';

defineProps({
    open: Boolean,
});

defineEmits(['close']);

const plan = ref('startup')
const brands = ['Nissan', 'Toyota', 'Mitsubishi', 'Otro'];
const showCreateForm = ref(true);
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
                                class="w-[45%] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                                <DialogTitle as="h3"
                                    class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                    <div class="p-2 bg-primary rounded-md text-white">
                                        <Bus size="sm" />
                                    </div>
                                    Vehículos
                                </DialogTitle>

                                <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500"
                                        @click="$emit('close')">
                                        <X />
                                    </button>
                                </div>

                                <div class="w-full h-full flex flex-col mt-2">
                                    <form autoComplete="off">
                                        <div class="flex max-sm:flex-col gap-12 mb-8">
                                            <div class="flex w-2/5 flex-col gap-4">
                                                <h3 class="font-semibold text-slate-700 text-base">Listado de vehículos</h3>

                                                <RadioGroup class="flex flex-col gap-2" v-model="plan">
                                                    <RadioGroupOption 
                                                        v-slot="{ checked }" 
                                                        value="business">
                                                        <div :class="['relative min-w-fit rounded-xl bg-primary/10 px-6 py-2.5 shadow-sm cursor-pointer', {'ring-primary ring-2 focus:outline-none': checked }]">
                                                            <div class="flex items-center justify-between">
                                                                <div>
                                                                    <h6 class="font-semibold text-[15px]">Nissan</h6>
                                                                    <p class="text-sm">ABC-123</p>
                                                                </div>
                                                                <img src="/images/microbus.svg" alt="Microbus"/>
                                                            </div>
                                                            <div v-show="checked" class="absolute text-primary shrink-0 top-0 right-0 m-2">
                                                                <CheckCircle />
                                                            </div>
                                                        </div>
                                                    </RadioGroupOption>
                                                </RadioGroup>

                                                <div v-if="false" class="bg-danger/20 p-2 rounded-lg fill-danger flex space-x-1 items-center text-danger">
                                                    <InfoCircle />
                                                    <span class="text-sm text-center">No hay vehículos registrados</span>
                                                </div>

                                                <button 
                                                    type="button" 
                                                    class="btn btn-outline-primary flex justify-center"
                                                    @click="showCreateForm = true">
                                                    <Plus />
                                                    Agregar vehículo
                                                </button>
                                            </div>

                                            <div v-show="showCreateForm" class="flex flex-1 flex-col gap-4">
                                                <h3 class="font-semibold text-slate-700 text-base">Nuevo vehículo
                                                </h3>
                                                <div>
                                                    <label htmlFor="plate" class="text-slate-600 mb-1">Placa</label>
                                                    <input type="text" id="plate" name="plate" class="input" />
                                                </div>
                                                <div>
                                                    <label class="text-slate-600">Marca</label>
                                                    <select name="brand"
                                                        class="w-full py-2.5 px-4 border rounded-md border-gray-400 focus:ring-primary focus:outline-none">
                                                        <option 
                                                            v-for="brand in brands"
                                                            :value="brand" 
                                                            :key="brand"
                                                        >{{ brand }}</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label htmlFor="model" class="text-slate-600">Modelo</label>
                                                    <input type="text" id="model" name="model" class="input" />
                                                </div>
                                                <div>
                                                    <label htmlFor="ruat" class="text-slate-600">RUAT</label>
                                                    <input type="text" id="ruat" name="ruat" class="input" />
                                                </div>
                                            </div>

                                            <div v-show="!showCreateForm" className="flex flex-1 flex-col gap-4">
                                                <h3 className="font-semibold text-slate-700 text-base">Detalle vehículo</h3>
                                                <div>
                                                    <label className="text-slate-600 mb-1">Placa</label>
                                                    <p className="leading-4">ABC-123</p>
                                                </div>
                                                <div>
                                                    <label className="text-slate-600">Marca</label>
                                                    <p className="leading-4">Nissan</p>
                                                </div>
                                                <div>
                                                    <label className="text-slate-600">Modelo</label>
                                                    <p className="leading-4">2000</p>
                                                </div>
                                                <div>
                                                    <label className="text-slate-600">RUAT</label>
                                                    <p className="leading-4">12345678</p>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                            <button type="button"
                                                    class="btn btn-light"
                                                    @click="$emit('close')">Cancelar
                                            </button>
                                            <button type="submit"
                                                    class="btn btn-primary">Guardar
                                            </button>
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