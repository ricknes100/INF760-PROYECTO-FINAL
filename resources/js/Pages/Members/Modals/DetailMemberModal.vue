<script setup>
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { useFormat } from '@/Composables/useFormat';
import { CalendarEvent, Envelope, Phone, User, UserIdCard, X } from '@boxicons/vue';

const { formatDate } = useFormat();

defineProps({
    open: Boolean,
    member: Object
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
                            class="w-[45%] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div class="flex flex-col gap-2">
                                <img src="https://img.magnific.com/foto-gratis/joven-hombre-barbudo-camisa-rayas_273609-5677.jpg?semt=ais_hybrid&w=740&q=80"
                                    class="bg-gray-100 h-20 w-20 rounded-full object-cover object-top" />
                                <div class="flex items-center gap-x-2">
                                    <h3 class="text-slate-700 text-xl">{{ member.person.name }} {{ member.person.first_surname }}</h3>
                                    <span 
                                        class="badge capitalize"
                                        :class="(member.status == 'activo') ? 'badge-success': 'badge-danger'">
                                        {{ member.status }}
                                    </span>
                                </div>
                                <div class="text-slate-500 flex items-center gap-x-2 text-sm">
                                    <CalendarEvent size="sm" />
                                    Fecha afiliación: {{ formatDate(member.affiliation_date) }}
                                </div>
                            </div>

                            <div class="mt-6">
                                <h3>Datos personales</h3>
                                <div class="grid grid-cols-3 gap-x-8 gap-y-4 mt-2">
                                    <div class="flex gap-x-2 items-center">
                                        <User class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Nombre completo</span>
                                            <p>{{ member.person.full_name }}</p>
                                        </div>
                                    </div>
                                    <div class="flex gap-x-2 items-center">
                                        <UserIdCard class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Carnet de Identidad</span>
                                            <p>{{ member.person.ci }}</p>
                                        </div>
                                    </div>
                                    <div class="flex gap-x-2 items-center">
                                        <CalendarEvent class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Fecha nacimiento</span>
                                            <p>{{ formatDate(member.birth_date) }}</p>
                                        </div>
                                    </div>
                                    <div class="flex gap-x-2 items-center">
                                        <Phone class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Teléfono</span>
                                            <p>{{ member.person.phone }}</p>
                                        </div>
                                    </div>
                                    <div class="flex gap-x-2 items-center">
                                        <Envelope class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Correo electrónico</span>
                                            <p>juan@sindicato.com</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-6">
                                <h3>Documentos</h3>
                                <div class="grid grid-cols-3 gap-x-8 gap-y-4 mt-2">
                                    <div class="flex gap-x-2 items-center">
                                        <UserIdCard class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Licencia de conducir</span>
                                            <p>{{ member.license.license_number }}</p>
                                        </div>
                                    </div>
                                    <div class="flex gap-x-2 items-center">
                                        <CalendarEvent class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Fecha vencimiento</span>
                                            <p>{{ member.license.expiration_date }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>