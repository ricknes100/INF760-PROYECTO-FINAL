<script setup>
import { useForm } from '@inertiajs/vue3';
import { User, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

const props = defineProps({
    open: Boolean
});

const form = useForm({
    // Person
    ci: '',
    name: '',
    first_surname: '',
    second_surname: '',
    phone: '',
    // License
    license_number: '',
    expiration_date: '',
    // Member
    birth_date: '',
    affiliation_date: '',
    status: 'inactivo',
});

const submit = () => {
    form.post('/members', { forceFormData: true });
    emit('close');
}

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

                            <DialogTitle as="h3"
                                class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <User size="sm" />
                                </div>
                                Nuevo Afiliado
                            </DialogTitle>

                            <div className="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div className="w-full h-full flex flex-col mt-2">
                                <form autoComplete="off" @submit.prevent="submit">
                                    <div class="flex max-sm:flex-col gap-8 mb-8">
                                        <div class="flex flex-1 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Datos personales</h3>
                                            <div>
                                                <label htmlFor="firstName" class="text-slate-600 mb-2">Nombres</label>
                                                <input v-model="form.name" type="text" id="firstName" class="input"
                                                    required />
                                                <span v-if="form.errors.name" class="text-error">{{ form.errors.name
                                                }}</span>
                                            </div>
                                            <div>
                                                <label htmlFor="lastName" class="text-slate-600 mb-2">Apellido
                                                    Paterno</label>
                                                <input v-model="form.first_surname" type="text" id="lastName"
                                                    class="input" required />
                                                <span v-if="form.errors.first_surname" class="text-error">{{
                                                    form.errors.first_surname }}</span>
                                            </div>
                                            <div>
                                                <label htmlFor="lastName" class="text-slate-600 mb-2">Apellido
                                                    Materno</label>
                                                <input v-model="form.second_surname" type="text" id="lastName"
                                                    class="input" required />
                                                <span v-if="form.errors.second_surname" class="text-error">{{
                                                    form.errors.second_surname }}</span>
                                            </div>
                                            <div>
                                                <label htmlFor="ci" class="text-slate-600 mb-2">Carnet de
                                                    Identidad</label>
                                                <input v-model="form.ci" type="number" id="ci" class="input" required />
                                                <span v-if="form.errors.ci" class="text-error">{{ form.errors.ci
                                                }}</span>
                                            </div>
                                            <div class="flex gap-4">
                                                <div class="flex-1">
                                                    <label htmlFor="birthDate" class="text-slate-600 mb-2">Fecha
                                                        nacimiento</label>
                                                    <input v-model="form.birth_date" type="date" id="birthDate"
                                                        class="input" />
                                                </div>
                                                <div class="flex-1">
                                                    <label htmlFor="phone" class="text-slate-600 mb-2">Nro. de
                                                        celular</label>
                                                    <input v-model="form.phone" type="number" id="phone" class="input"
                                                        required />
                                                    <span v-if="form.errors.phone" class="text-error">{{
                                                        form.errors.phone }}</span>
                                                </div>
                                            </div>
                                            <!-- <div>
                                                    <label htmlFor="photo"
                                                        class="text-slate-600 mb-2">Fotografía</label>
                                                    <input type="file" id="photo" name="photo" />
                                                </div> -->

                                        </div>
                                        <div class="flex flex-1 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Documentos</h3>
                                            <div>
                                                <label htmlFor="nroLicense" class="text-slate-600 mb-2">Nro. de
                                                    licencia</label>
                                                <input v-model="form.license_number" type="number" id="nroLicense"
                                                    class="input" required />
                                                <span v-if="form.errors.license_number" class="text-error">{{
                                                    form.errors.license_number }}</span>
                                            </div>
                                            <div>
                                                <label htmlFor="expirationDate"
                                                    class="text-slate-600 mb-2">Vencimiento</label>
                                                <input v-model="form.expiration_date" type="date" id="expirationDate"
                                                    class="input" />
                                            </div>

                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="btn btn-light"
                                            @click="$emit('close')">Cancelar</button>
                                        <button type="submit" class="btn btn-primary" :disabled="form.processing">
                                            <svg v-if="form.processing" class="spinner"
                                                xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"
                                                    class="spinner-track" />
                                                <path fill="currentColor"
                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
                                                    class="spinner-fill" />
                                            </svg>
                                            {{ form.processing ? 'Guardando...' : 'Guardar afiliado' }}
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