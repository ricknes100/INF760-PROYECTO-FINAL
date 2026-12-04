<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { File as FileIcon, Image as ImageIcon, Paperclip, User, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import PhotoField from '../PhotoField.vue';
import { DOCUMENT_LIMITS, DOCUMENT_RULES, DOCUMENT_TYPE_LABELS, formatSize, validateFile } from '@/Composables/useUploads';

const props = defineProps({
    open: Boolean
});

const emit = defineEmits(['close']);

// Formatea a YYYY-MM-DD usando componentes locales (evita el bug de toISOString con UTC)
function formatDateLocal(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

const todayStr = formatDateLocal(new Date());

// birth_date: debe tener al menos 18 años -> la fecha máxima seleccionable es hoy - 18 años
const maxBirthDate = computed(() => {
    const d = new Date();
    d.setFullYear(d.getFullYear() - 18);
    return formatDateLocal(d);
});

// expiration_date: debe ser mayor a hoy (no incluye hoy) -> mínimo seleccionable es mañana
const minExpirationDate = computed(() => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return formatDateLocal(d);
});

const form = useForm({
    // Foto (File | null): se envía como multipart; el servidor guarda solo la ruta
    photo: null,
    // Person
    ci: '',
    name: '',
    first_surname: '',
    second_surname: '',
    phone: '',
    // User (para login)
    email: '',
    // License
    license_number: '',
    expiration_date: '',
    // Member
    birth_date: '',
    affiliation_date: todayStr, // siempre hoy
    status: 'inactivo',
});

// --- Documentos (opcionales) ----------------------------------------------
const docs = ref([]);          // { uid, type, file }
const docErrors = ref([]);     // rechazos en el cliente (el servidor valida de nuevo)
const docInput = ref(null);
let nextUid = 0;
const DEFAULT_TYPES = ['carnet', 'licencia'];
const docsFull = computed(() => docs.value.length >= DOCUMENT_LIMITS.maxFiles);

// Los errores del servidor van por posición: al cambiar la lista dejan de corresponder.
const clearDocumentErrors = () => {
    docErrors.value = [];
    const keys = Object.keys(form.errors).filter((key) => key.startsWith('documents'));
    if (keys.length) form.clearErrors(...keys);
};

const addDocuments = (event) => {
    clearDocumentErrors();
    let total = (form.photo?.size ?? 0) + docs.value.reduce((sum, d) => sum + d.file.size, 0);

    for (const file of event.target.files ?? []) {
        let message = validateFile(file, DOCUMENT_RULES);
        if (!message && docsFull.value) message = `Máximo ${DOCUMENT_LIMITS.maxFiles} documentos.`;
        if (!message && total + file.size > DOCUMENT_LIMITS.maxTotalBytes) {
            message = `La foto y los documentos no deben superar los ${formatSize(DOCUMENT_LIMITS.maxTotalBytes)} en total.`;
        }
        if (message) {
            docErrors.value.push(`${file.name}: ${message}`);
            continue;
        }
        total += file.size;
        docs.value.push({ uid: ++nextUid, type: DEFAULT_TYPES[docs.value.length] ?? 'otro', file });
    }

    event.target.value = '';   // permite elegir el mismo archivo otra vez
};

const removeDocument = (uid) => {
    clearDocumentErrors();
    docs.value = docs.value.filter((d) => d.uid !== uid);
};

const isImage = (file) => /\.(jpe?g|png)$/i.test(file.name);

const submit = () => {
    form.transform((data) => ({ ...data, documents: docs.value.map(({ type, file }) => ({ type, file })) }));
    form.post('/members', {
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            form.affiliation_date = todayStr; // reset() la vacía, la volvemos a fijar
            docs.value = [];
            docErrors.value = [];
            emit('close');
        },
    });
};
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
                            class="w-full max-w-4xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all relative">

                            <DialogTitle as="h3"
                                class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <User size="sm" />
                                </div>
                                Nuevo Afiliado
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div class="w-full h-full flex flex-col mt-2">
                                <form autocomplete="off" @submit.prevent="submit">
                                    <div class="mb-6">
                                        <PhotoField
                                            v-model="form.photo"
                                            :person="{ name: form.name, first_surname: form.first_surname, ci: form.ci }"
                                            :error="form.errors.photo" />
                                    </div>

                                    <div class="flex max-sm:flex-col gap-8 mb-8">
                                        <div class="flex flex-1 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Datos personales</h3>
                                            <div>
                                                <label for="firstName" class="text-slate-600 mb-2">Nombres</label>
                                                <input v-model="form.name" type="text" id="firstName" class="input"
                                                    required />
                                                <span v-if="form.errors.name" class="text-error">{{ form.errors.name
                                                }}</span>
                                            </div>
                                            <div>
                                                <label for="firstSurname" class="text-slate-600 mb-2">Apellido
                                                    Paterno</label>
                                                <input v-model="form.first_surname" type="text" id="firstSurname"
                                                    class="input" required />
                                                <span v-if="form.errors.first_surname" class="text-error">{{
                                                    form.errors.first_surname }}</span>
                                            </div>
                                            <div>
                                                <label for="secondSurname" class="text-slate-600 mb-2">Apellido
                                                    Materno</label>
                                                <input v-model="form.second_surname" type="text" id="secondSurname"
                                                    class="input" required />
                                                <span v-if="form.errors.second_surname" class="text-error">{{
                                                    form.errors.second_surname }}</span>
                                            </div>
                                            <div>
                                                <label for="ci" class="text-slate-600 mb-2">Carnet de
                                                    Identidad</label>
                                                <input v-model="form.ci" type="text" inputmode="numeric" id="ci"
                                                    class="input" required />
                                                <span v-if="form.errors.ci" class="text-error">{{ form.errors.ci
                                                }}</span>
                                            </div>
                                            <div class="flex gap-4">
                                                <div class="flex-1">
                                                    <label for="birthDate" class="text-slate-600 mb-2">Fecha
                                                        nacimiento</label>
                                                    <input v-model="form.birth_date" type="date" id="birthDate"
                                                        class="input" :max="maxBirthDate" required />
                                                    <span v-if="form.errors.birth_date" class="text-error">{{
                                                        form.errors.birth_date }}</span>
                                                </div>
                                                <div class="flex-1">
                                                    <label for="phone" class="text-slate-600 mb-2">Nro. de
                                                        celular</label>
                                                    <input v-model="form.phone" type="text" inputmode="numeric"
                                                        id="phone" class="input" required />
                                                    <span v-if="form.errors.phone" class="text-error">{{
                                                        form.errors.phone }}</span>
                                                </div>
                                            </div>
                                            <div>
                                                <label for="email" class="text-slate-600 mb-2">Correo
                                                    electrónico</label>
                                                <input v-model="form.email" type="email" id="email" class="input"
                                                    required />
                                                <span v-if="form.errors.email" class="text-error">{{
                                                    form.errors.email }}</span>
                                            </div>
                                        </div>
                                        <div class="flex flex-1 flex-col gap-4">
                                            <h3 class="font-semibold text-slate-700 text-base">Licencia y afiliación</h3>
                                            <div>
                                                <label for="nroLicense" class="text-slate-600 mb-2">Nro. de
                                                    licencia</label>
                                                <input v-model="form.license_number" type="text" inputmode="numeric"
                                                    id="nroLicense" class="input" />
                                                <span v-if="form.errors.license_number" class="text-error">{{
                                                    form.errors.license_number }}</span>
                                            </div>
                                            <div>
                                                <label for="expirationDate"
                                                    class="text-slate-600 mb-2">Vencimiento</label>
                                                <input v-model="form.expiration_date" type="date" id="expirationDate"
                                                    class="input" :min="minExpirationDate" />
                                                <span v-if="form.errors.expiration_date" class="text-error">{{
                                                    form.errors.expiration_date }}</span>
                                            </div>
                                            <div>
                                                <label for="affiliationDate" class="text-slate-600 mb-2">Fecha de
                                                    afiliación</label>
                                                <input v-model="form.affiliation_date" type="date" id="affiliationDate"
                                                    class="input bg-gray-100 cursor-not-allowed" :min="todayStr"
                                                    :max="todayStr" readonly required />
                                                <span v-if="form.errors.affiliation_date" class="text-error">{{
                                                    form.errors.affiliation_date }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <section class="mb-8" aria-labelledby="member-docs-title">
                                        <h3 id="member-docs-title" class="font-semibold text-slate-700 text-base">Documentos del afiliado (opcional)</h3>

                                        <div class="mt-3 flex flex-wrap items-center gap-3">
                                            <button type="button" class="btn btn-light" :disabled="docsFull || form.processing" @click="docInput.click()">
                                                <Paperclip size="sm" aria-hidden="true" />
                                                Adjuntar documentos
                                            </button>
                                            <input ref="docInput" type="file" multiple class="hidden" :accept="DOCUMENT_RULES.accept" @change="addDocuments" />
                                            <span v-if="docsFull" class="text-sm text-slate-600">Máximo {{ DOCUMENT_LIMITS.maxFiles }} documentos</span>
                                            <span class="text-xs text-slate-500">{{ DOCUMENT_RULES.typesLabel }}, máximo {{ DOCUMENT_RULES.maxLabel }} por archivo.</span>
                                        </div>

                                        <p v-for="(message, i) in docErrors" :key="i" class="text-error text-sm mt-2 break-all" role="alert">{{ message }}</p>

                                        <ul v-if="docs.length" class="mt-3 divide-y divide-gray-200 rounded-lg border border-gray-200">
                                            <li v-for="(doc, i) in docs" :key="doc.uid" class="px-3 py-2">
                                                <div class="flex flex-wrap items-center gap-3">
                                                    <component :is="isImage(doc.file) ? ImageIcon : FileIcon" class="shrink-0 text-slate-500" aria-hidden="true" />
                                                    <span class="min-w-0 flex-1 truncate text-sm text-slate-700" :title="doc.file.name">{{ doc.file.name }}</span>
                                                    <span class="text-xs text-slate-500 whitespace-nowrap">{{ formatSize(doc.file.size) }}</span>
                                                    <select v-model="doc.type" class="input w-36" :aria-label="`Tipo de ${doc.file.name}`">
                                                        <option v-for="(label, value) in DOCUMENT_TYPE_LABELS" :key="value" :value="value">{{ label }}</option>
                                                    </select>
                                                    <button type="button" class="btn-icon" :disabled="form.processing" :aria-label="`Quitar ${doc.file.name}`"
                                                        @click="removeDocument(doc.uid)">
                                                        <X size="sm" />
                                                    </button>
                                                </div>
                                                <p v-if="form.errors[`documents.${i}.file`]" class="text-error text-sm mt-1">{{ form.errors[`documents.${i}.file`] }}</p>
                                                <p v-if="form.errors[`documents.${i}.type`]" class="text-error text-sm mt-1">{{ form.errors[`documents.${i}.type`] }}</p>
                                            </li>
                                        </ul>
                                        <p v-else class="mt-3 text-sm text-slate-500">Sin documentos adjuntos. Puedes agregarlos ahora o más tarde desde el padrón.</p>

                                        <p v-if="form.errors.documents" class="text-error text-sm mt-2" role="alert">{{ form.errors.documents }}</p>
                                    </section>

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