<script setup>
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import { X } from '@boxicons/vue'
import { useForm } from '@inertiajs/vue3'

defineProps({ open: Boolean })
const emit = defineEmits(['close'])

const form = useForm({
    name:        '',
    description: '',
    amount:      '',
})

function submit() {
    form.post('/charges', {
        onSuccess: () => {
            form.reset()
            emit('close')
        },
    })
}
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

                        <DialogPanel class="w-full max-w-md transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <!-- Header -->
                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900">
                                Nuevo cobro
                            </DialogTitle>
                            <div class="absolute top-0 right-0 pt-4 pr-4">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <!-- Form -->
                            <form autocomplete="off" @submit.prevent="submit" class="mt-6">
                                <div class="flex flex-col gap-4 mb-6">

                                    <div>
                                        <label for="name" class="text-slate-600 mb-2">Concepto</label>
                                        <input
                                            type="text"
                                            id="name"
                                            v-model="form.name"
                                            class="input"
                                            placeholder="Ej: Cuota mensual"
                                        />
                                        <span v-if="form.errors.name" class="text-error">{{ form.errors.name }}</span>
                                    </div>

                                    <div>
                                        <label for="description" class="text-slate-600 mb-2">Descripción</label>
                                        <textarea
                                            id="description"
                                            v-model="form.description"
                                            class="input"
                                            rows="3"
                                            placeholder="Descripción opcional"
                                        ></textarea>
                                        <span v-if="form.errors.description" class="text-error">{{ form.errors.description }}</span>
                                    </div>

                                    <div>
                                        <label for="amount" class="text-slate-600 mb-2">Monto</label>
                                        <input
                                            type="number"
                                            id="amount"
                                            v-model="form.amount"
                                            class="input"
                                            placeholder="Bs. 0.00"
                                            step="0.01"
                                            min="0.01"
                                        />
                                        <span v-if="form.errors.amount" class="text-error">{{ form.errors.amount }}</span>
                                    </div>

                                </div>

                                <!-- Footer -->
                                <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                    <button type="button" class="btn btn-light" @click="$emit('close')">
                                        Cancelar
                                    </button>
                                    <button type="submit" class="btn btn-primary" :disabled="form.processing">
                                        <svg v-if="form.processing" class="spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="spinner-track" />
                                            <path fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" class="spinner-fill" />
                                        </svg>
                                        {{ form.processing ? 'Guardando...' : 'Guardar cobro' }}
                                    </button>
                                </div>
                            </form>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>