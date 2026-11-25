<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { X, Community } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { formatSize } from '@/Composables/useUploads';

const props = defineProps({
    open: Boolean,
});

const emit = defineEmits(['close']);

const MAX_BYTES = 5 * 1024 * 1024;

const fileInput = ref(null);
const file = ref(null);
const clientError = ref('');
const uploading = ref(false);
const result = ref(null);       // { type: 'success' | 'error', message, summary?, errors?, truncated? }

watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    file.value = null;
    clientError.value = '';
    result.value = null;
    if (fileInput.value) fileInput.value.value = '';
});

const onFileChange = (event) => {
    const selected = event.target.files?.[0] ?? null;
    clientError.value = '';
    result.value = null;

    if (selected) {
        if (!selected.name.toLowerCase().endsWith('.xlsx')) {
            clientError.value = 'El archivo debe ser un Excel .xlsx.';
            event.target.value = '';
            file.value = null;
            return;
        }
        if (selected.size > MAX_BYTES) {
            clientError.value = `El archivo pesa ${formatSize(selected.size)} y no debe superar los 5 MB.`;
            event.target.value = '';
            file.value = null;
            return;
        }
    }
    file.value = selected;
};

const submit = async () => {
    if (!file.value) {
        clientError.value = 'Selecciona el archivo .xlsx del padrón.';
        return;
    }
    if (uploading.value) return;

    uploading.value = true;
    result.value = null;

    const form = new FormData();
    form.append('file', file.value);

    try {
        const { data } = await axios.post(route('members.import'), form);
        result.value = { type: 'success', message: data.message, summary: data.summary };
        router.reload({ only: ['members'] });   // refresca el listado de afiliados
    } catch (error) {
        const data = error.response?.data ?? {};
        if (error.response?.status === 422 && data.import_errors) {
            result.value = { type: 'error', message: data.message, errors: data.import_errors, truncated: data.truncated, total: data.error_count };
        } else if (error.response?.status === 422) {
            result.value = { type: 'error', message: data.errors?.file?.[0] ?? data.message ?? 'El archivo no es válido.' };
        } else if (error.response?.status === 403) {
            result.value = { type: 'error', message: 'No tienes permiso para importar afiliados.' };
        } else {
            result.value = { type: 'error', message: data.message ?? 'No se pudo importar el padrón. Inténtalo de nuevo.' };
        }
    } finally {
        uploading.value = false;
    }
};

const close = () => emit('close');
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

                        <DialogPanel class="relative w-full max-w-3xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white"><Community size="sm" /></div>
                                Importar padrón desde Excel
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500 hover:text-slate-700" aria-label="Cerrar" @click="close">
                                    <X />
                                </button>
                            </div>

                            <div class="mt-4 text-sm text-slate-600 space-y-2">
                                <p>
                                    Descarga la plantilla, llénala (una fila por afiliado con hasta un vehículo) y súbela.
                                    <strong>Si hay un solo error no se importa nada</strong> y se te indica la fila y la columna.
                                </p>
                                <ul class="list-disc pl-5 text-xs text-slate-500">
                                    <li>Para agregar más vehículos a un afiliado, repite su CI en la fila siguiente y llena solo los datos del vehículo.</li>
                                    <li>Un CI, placa, RUAT, licencia o correo que ya exista es un error (nunca se duplica ni se sobrescribe).</li>
                                    <li>Las contraseñas no se importan: cada afiliado la define con «Olvidé mi contraseña».</li>
                                </ul>
                                <a :href="route('members.import.template')" class="inline-block text-primary hover:underline">Descargar plantilla (.xlsx)</a>
                            </div>

                            <form class="mt-4" @submit.prevent="submit">
                                <label for="padron-file" class="text-slate-600 mb-1 block text-sm">Archivo del padrón (.xlsx, máximo 5 MB y 2000 filas)</label>
                                <input id="padron-file" ref="fileInput" type="file"
                                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                    class="block w-full text-sm" @change="onFileChange" />
                                <p v-if="file" class="text-xs text-slate-500 mt-1">{{ file.name }} ({{ formatSize(file.size) }})</p>
                                <p v-if="clientError" class="text-red-500 text-xs mt-1" role="alert">{{ clientError }}</p>

                                <div class="mt-4 flex justify-end gap-2">
                                    <button type="button" class="px-4 py-2 rounded-md bg-gray-100" @click="close">Cerrar</button>
                                    <button type="submit" class="px-4 py-2 rounded-md bg-blue-600 text-white disabled:opacity-50" :disabled="uploading || !file">
                                        {{ uploading ? 'Importando...' : 'Importar' }}
                                    </button>
                                </div>
                            </form>

                            <!-- Resultado -->
                            <div v-if="result?.type === 'success'" class="mt-4 rounded-lg bg-green-50 text-green-800 px-4 py-3 text-sm" role="status">
                                <p class="font-medium">{{ result.message }}</p>
                                <p>Afiliados creados: {{ result.summary.members }} · Vehículos creados: {{ result.summary.vehicles }}</p>
                            </div>

                            <div v-if="result?.type === 'error'" class="mt-4" role="alert">
                                <p class="rounded-lg bg-red-50 text-red-800 px-4 py-3 text-sm font-medium">{{ result.message }}</p>

                                <div v-if="result.errors?.length" class="mt-3 max-h-72 overflow-auto rounded-lg border border-gray-200">
                                    <table class="text-sm">
                                        <thead class="bg-primary/10 text-slate-700 sticky top-0">
                                            <tr><th>Fila</th><th>Columna</th><th>Valor</th><th>Error</th></tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="(e, i) in result.errors" :key="i" class="border-t border-gray-200 text-gray-600">
                                                <td class="whitespace-nowrap">{{ e.row }}</td>
                                                <td class="whitespace-nowrap">{{ e.column }}</td>
                                                <td class="break-all">{{ e.value || '—' }}</td>
                                                <td>{{ e.message }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <p v-if="result.truncated" class="text-xs text-slate-500 mt-1">
                                    Se muestran los primeros {{ result.errors.length }} de {{ result.total }} errores. Corrígelos y vuelve a subir el archivo.
                                </p>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
