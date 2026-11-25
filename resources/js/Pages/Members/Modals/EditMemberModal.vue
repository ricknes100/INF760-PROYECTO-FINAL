<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { User, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import PhotoField from '../PhotoField.vue';

const props = defineProps({
    open: Boolean,
    member: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);

function formatDateLocal(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

// expiration_date debe ser mayor a hoy
const minExpirationDate = computed(() => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return formatDateLocal(d);
});

const form = useForm({
    phone: '',
    email: '',
    expiration_date: '',
    photo: null,            // File nuevo (opcional)
    remove_photo: false,    // true = quitar la foto actual
});

// Cada vez que se abre el modal con un member distinto, recargamos el form
// (el modal es reutilizado para distintos afiliados, no se remonta cada vez)
watch(
    () => props.member,
    (member) => {
        if (!member) return;

        form.phone = member.person?.phone ?? '';
        form.email = member.user?.email ?? '';
        form.expiration_date = member.license?.expiration_date ?? '';
        form.photo = null;
        form.remove_photo = false;
    },
    { immediate: true }
);

const hasLicense = computed(() => !!props.member?.license);

const submit = () => {
    if (!props.member) return;

    // Con archivos hay que enviar multipart; PUT no lo admite, así que se envía
    // POST con _method=put (la ruta sigue siendo PUT en Laravel).
    form.transform((data) => ({ ...data, _method: 'put' })).post(`/members/${props.member.id}`, {
        forceFormData: true,
        onSuccess: () => {
            emit('close');
        },
    });
};

const close = () => {
    form.clearErrors();
    emit('close');
};
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="close" class="relative z-10">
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
                            class="w-full max-w-lg min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all relative">

                            <DialogTitle as="h3"
                                class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <User size="sm" />
                                </div>
                                Editar Afiliado
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="close">
                                    <X />
                                </button>
                            </div>

                            <div v-if="member" class="w-full h-full flex flex-col mt-2">
                                <!-- Info de contexto, no editable -->
                                <p class="text-sm text-slate-500 mb-6">
                                    {{ member.person?.full_name }} · CI {{ member.person?.ci }}
                                </p>

                                <form autocomplete="off" @submit.prevent="submit" class="flex flex-col gap-4">
                                    <PhotoField
                                        v-model="form.photo"
                                        v-model:removed="form.remove_photo"
                                        :current-url="member.photo_url"
                                        :person="member.person"
                                        :error="form.errors.photo" />

                                    <div>
                                        <label for="phone" class="text-slate-600 mb-2">Nro. de celular</label>
                                        <input v-model="form.phone" type="text" inputmode="numeric" id="phone"
                                            class="input" required />
                                        <span v-if="form.errors.phone" class="text-error">{{ form.errors.phone }}</span>
                                    </div>

                                    <div>
                                        <label for="email" class="text-slate-600 mb-2">Correo electrónico</label>
                                        <input v-model="form.email" type="email" id="email" class="input" required />
                                        <span v-if="form.errors.email" class="text-error">{{ form.errors.email }}</span>
                                    </div>

                                    <div>
                                        <label for="expirationDate" class="text-slate-600 mb-2">
                                            Vencimiento de licencia
                                        </label>
                                        <input v-model="form.expiration_date" type="date" id="expirationDate"
                                            class="input" :min="minExpirationDate" :disabled="!hasLicense" />
                                        <span v-if="!hasLicense" class="text-slate-400 text-sm">
                                            Este afiliado no tiene una licencia registrada.
                                        </span>
                                        <span v-if="form.errors.expiration_date" class="text-error">{{
                                            form.errors.expiration_date }}</span>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300 mt-2">
                                        <button type="button" class="btn btn-light" @click="close">Cancelar</button>
                                        <button type="submit" class="btn btn-primary" :disabled="form.processing">
                                            <svg v-if="form.processing" class="spinner"
                                                xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"
                                                    class="spinner-track" />
                                                <path fill="currentColor"
                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
                                                    class="spinner-fill" />
                                            </svg>
                                            {{ form.processing ? 'Guardando...' : 'Guardar cambios' }}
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