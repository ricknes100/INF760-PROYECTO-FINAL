<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3'
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle, RadioGroup, RadioGroupOption } from '@headlessui/vue';
import { X, InfoCircle, Plus, Bus, CheckCircle } from '@boxicons/vue';

const props = defineProps({
    open: Boolean,
    member: { type: Object, required: true }, // debe incluir member.vehicles
});

const emit = defineEmits(['close']);

const brands = ['Nissan', 'Toyota', 'Mitsubishi', 'Otro'];

const selectedVehicle = ref(null);   // vehículo elegido del listado
const showCreateForm = ref(props.member.vehicles?.length === 0);

const form = useForm({
    plate: '',
    brand: '',
    model: '',
    ruat: '',
    available: true,
});

function selectVehicle(vehicle) {
    selectedVehicle.value = vehicle;
    showCreateForm.value = false;
}

function openCreateForm() {
    selectedVehicle.value = null;
    showCreateForm.value = true;
    form.reset();
}

function submit() {
    form.post(route('members.vehicles.store', props.member.id), {
        onSuccess: () => {
            form.reset();
            emit('close');
        },
    });
}
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="$emit('close')" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0"
                enter-to="opacity-100" leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">

                        <DialogPanel class="w-[45%] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Bus size="sm" />
                                </div>
                                Vehículos
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div class="w-full h-full flex flex-col mt-2">
                                <form autocomplete="off" @submit.prevent="submit">
                                    <div class="flex max-sm:flex-col gap-12 mb-8">
                                        <div class="flex w-2/5 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Listado de vehículos</h3>

                                            <RadioGroup class="flex flex-col gap-2" v-model="selectedVehicle">
                                                <RadioGroupOption
                                                    v-for="vehicle in member.vehicles"
                                                    :key="vehicle.id"
                                                    v-slot="{ checked }"
                                                    :value="vehicle"
                                                    @click="selectVehicle(vehicle)">
                                                    <div :class="['relative min-w-fit rounded-xl bg-primary/10 px-6 py-2.5 shadow-sm cursor-pointer', { 'ring-primary ring-2 focus:outline-none': checked }]">
                                                        <div class="flex items-center justify-between">
                                                            <div>
                                                                <h6 class="font-semibold text-[15px]">{{ vehicle.brand }}</h6>
                                                                <p class="text-sm">{{ vehicle.plate }}</p>
                                                            </div>
                                                            <img src="/images/microbus.svg" alt="Microbus" />
                                                        </div>
                                                        <div v-show="checked" class="absolute text-primary shrink-0 top-0 right-0 m-2">
                                                            <CheckCircle />
                                                        </div>
                                                    </div>
                                                </RadioGroupOption>
                                            </RadioGroup>

                                            <div v-if="!member.vehicles?.length" class="bg-danger/20 p-2 rounded-lg fill-danger flex space-x-1 items-center text-danger">
                                                <InfoCircle />
                                                <span class="text-sm text-center">No hay vehículos registrados</span>
                                            </div>

                                            <button type="button" class="btn btn-outline-primary flex justify-center" @click="openCreateForm">
                                                <Plus />
                                                Agregar vehículo
                                            </button>
                                        </div>

                                        <div v-show="showCreateForm" class="flex flex-1 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Nuevo vehículo</h3>
                                            <div>
                                                <label for="plate" class="text-slate-600 mb-1">Placa</label>
                                                <input type="text" id="plate" v-model="form.plate" class="input" />
                                                <p v-if="form.errors.plate" class="text-danger text-sm">{{ form.errors.plate }}</p>
                                            </div>
                                            <div>
                                                <label class="text-slate-600">Marca</label>
                                                <select v-model="form.brand" class="w-full py-2.5 px-4 border rounded-md border-gray-400 focus:ring-primary focus:outline-none">
                                                    <option v-for="brand in brands" :value="brand" :key="brand">{{ brand }}</option>
                                                </select>
                                                <p v-if="form.errors.brand" class="text-danger text-sm">{{ form.errors.brand }}</p>
                                            </div>
                                            <div>
                                                <label for="model" class="text-slate-600">Modelo</label>
                                                <input type="text" id="model" v-model="form.model" class="input" />
                                                <p v-if="form.errors.model" class="text-danger text-sm">{{ form.errors.model }}</p>
                                            </div>
                                            <div>
                                                <label for="ruat" class="text-slate-600">RUAT</label>
                                                <input type="text" id="ruat" v-model="form.ruat" class="input" />
                                                <p v-if="form.errors.ruat" class="text-danger text-sm">{{ form.errors.ruat }}</p>
                                            </div>
                                        </div>

                                        <div v-show="!showCreateForm && selectedVehicle" class="flex flex-1 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Detalle vehículo</h3>
                                            <div>
                                                <label class="text-slate-600 mb-1">Placa</label>
                                                <p class="leading-4">{{ selectedVehicle?.plate }}</p>
                                            </div>
                                            <div>
                                                <label class="text-slate-600">Marca</label>
                                                <p class="leading-4">{{ selectedVehicle?.brand }}</p>
                                            </div>
                                            <div>
                                                <label class="text-slate-600">Modelo</label>
                                                <p class="leading-4">{{ selectedVehicle?.model }}</p>
                                            </div>
                                            <div>
                                                <label class="text-slate-600">RUAT</label>
                                                <p class="leading-4">{{ selectedVehicle?.ruat }}</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="btn btn-light" @click="$emit('close')">Cancelar</button>
                                        <button v-if="showCreateForm" type="submit" class="btn btn-primary" :disabled="form.processing">Guardar</button>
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