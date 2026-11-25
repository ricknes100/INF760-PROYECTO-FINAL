<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X, BookContent } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { MINUTE_RULES, formatSize, validateFile } from '@/Composables/useUploads';

const props = defineProps({
    open: Boolean,
    // Si se recibe un acta, el modal funciona en modo edición.
    minute: { type: Object, default: null },
    types: { type: Array, default: () => [] },
});

const emit = defineEmits(['close']);

const today = () => new Date().toLocaleDateString('en-CA');   // AAAA-MM-DD en hora local

const form = useForm({
    date: today(),
    type: 'ordinaria',
    title: '',
    description: '',
    file: null,
});

const fileInput = ref(null);
const clientError = ref('');

// El modal se reutiliza: al abrirlo se precarga el acta (edición) o se limpia (creación).
watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    clientError.value = '';
    if (fileInput.value) fileInput.value.value = '';

    form.date = props.minute?.date ?? today();
    form.type = props.minute?.type ?? 'ordinaria';
    form.title = props.minute?.title ?? '';
    form.description = props.minute?.description ?? '';
    form.file = null;
});

const onFileChange = (event) => {
    const file = event.target.files?.[0] ?? null;
    clientError.value = '';
    form.clearErrors('file');

    if (file) {
        const error = validateFile(file, MINUTE_RULES);
        if (error) {
            clientError.value = error;
            event.target.value = '';
            form.file = null;
            return;
        }
    }
    form.file = file;
};

const submit = () => {
    if (!props.minute && !form.file) {
        clientError.value = 'Selecciona el archivo del acta.';
        return;
    }

    const options = { forceFormData: true, preserveScroll: true, onSuccess: () => emit('close') };

    if (props.minute) {
        // Con archivo hay que enviar multipart: POST con _method=put.
        form.transform((data) => ({ ...data, _method: 'put' })).post(route('minutes.update', props.minute.id), options);
    } else {
        form.post(route('minutes.store'), options);
    }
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

                        <DialogPanel class="relative w-full max-w-xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white"><BookContent size="sm" /></div>
                                {{ minute ? 'Editar acta' : 'Nueva acta' }}
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500 hover:text-slate-700" aria-label="Cerrar" @click="close">
                                    <X />
                                </button>
                            </div>

                            <form class="mt-4 space-y-4" @submit.prevent="submit">
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label for="minute-date" class="text-slate-600 mb-1 block text-sm">Fecha del acta</label>
                                        <input id="minute-date" v-model="form.date" type="date" :max="today()" class="input w-full" required />
                                        <p v-if="form.errors.date" class="text-red-500 text-xs mt-1">{{ form.errors.date }}</p>
                                    </div>
                                    <div>
                                        <label for="minute-type" class="text-slate-600 mb-1 block text-sm">Tipo</label>
                                        <select id="minute-type" v-model="form.type" class="input w-full">
                                            <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                                        </select>
                                        <p v-if="form.errors.type" class="text-red-500 text-xs mt-1">{{ form.errors.type }}</p>
                                    </div>
                                </div>

                                <div>
                                    <label for="minute-title" class="text-slate-600 mb-1 block text-sm">Título</label>
                                    <input id="minute-title" v-model="form.title" type="text" maxlength="150" class="input w-full" required />
                                    <p v-if="form.errors.title" class="text-red-500 text-xs mt-1">{{ form.errors.title }}</p>
                                </div>

                                <div>
                                    <label for="minute-description" class="text-slate-600 mb-1 block text-sm">Descripción (opcional)</label>
                                    <textarea id="minute-description" v-model="form.description" rows="3" class="input w-full"></textarea>
                                    <p v-if="form.errors.description" class="text-red-500 text-xs mt-1">{{ form.errors.description }}</p>
                                </div>

                                <div>
                                    <label for="minute-file" class="text-slate-600 mb-1 block text-sm">
                                        Archivo del acta ({{ MINUTE_RULES.typesLabel }}, máximo {{ MINUTE_RULES.maxLabel }})
                                    </label>
                                    <p v-if="minute" class="text-xs text-slate-500 mb-1">
                                        Archivo actual: <strong>{{ minute.file_name }}</strong> ({{ formatSize(minute.file_size) }}).
                                        Selecciona otro solo si quieres reemplazarlo.
                                    </p>
                                    <input id="minute-file" ref="fileInput" type="file" :accept="MINUTE_RULES.accept"
                                        class="block w-full text-sm" @change="onFileChange" />
                                    <p v-if="form.file" class="text-xs text-slate-500 mt-1">
                                        Nuevo archivo: {{ form.file.name }} ({{ formatSize(form.file.size) }})
                                    </p>
                                    <p v-if="clientError || form.errors.file" class="text-red-500 text-xs mt-1" role="alert">
                                        {{ clientError || form.errors.file }}
                                    </p>
                                </div>

                                <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                    <button type="button" class="px-4 py-2 rounded-md bg-gray-100" @click="close">Cancelar</button>
                                    <button type="submit" class="px-4 py-2 rounded-md bg-blue-600 text-white disabled:opacity-50" :disabled="form.processing">
                                        {{ form.processing ? 'Guardando...' : 'Guardar' }}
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
