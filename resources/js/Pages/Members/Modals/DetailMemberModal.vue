<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel } from '@headlessui/vue';
import { useFormat } from '@/Composables/useFormat';
import { useAuth } from '@/Composables/useAuth';
import { DOCUMENT_RULES, DOCUMENT_TYPE_LABELS, formatSize, validateFile } from '@/Composables/useUploads';
import MemberAvatar from '@/Components/MemberAvatar.vue';
import { CalendarEvent, Envelope, Phone, User, UserIdCard, X } from '@boxicons/vue';

const { formatDate } = useFormat();
const { can } = useAuth();

const props = defineProps({
    open: Boolean,
    member: Object
});

defineEmits(['close']);

// --- Documentos -------------------------------------------------------------
const fileInput = ref(null);
const clientError = ref('');

const form = useForm({
    type: 'carnet',
    file: null,
});

const documents = computed(() => props.member?.documents ?? []);
const canSubmit = computed(() => !!form.file && !clientError.value && !form.processing);

const onFileChange = (event) => {
    const file = event.target.files?.[0] ?? null;
    form.clearErrors();
    clientError.value = '';
    form.file = null;
    if (!file) return;

    // Validación previa en el cliente (el servidor valida de nuevo el contenido real).
    const message = validateFile(file, DOCUMENT_RULES);
    if (message) {
        clientError.value = message;
        event.target.value = '';
        return;
    }
    form.file = file;
};

const resetUploader = () => {
    form.reset();
    form.clearErrors();
    clientError.value = '';
    if (fileInput.value) fileInput.value.value = '';
};

const upload = () => {
    if (!canSubmit.value) return;

    form.post(route('documents.store', props.member.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: resetUploader,
    });
};

const removeDocument = (doc) => {
    if (!confirm(`¿Eliminar el documento "${doc.name}"? El archivo se borrará de forma permanente.`)) return;
    router.delete(route('documents.destroy', doc.id), { preserveScroll: true });
};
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
                            class="relative w-full max-w-3xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <template v-if="member">
                            <div class="flex flex-col gap-2">
                                <MemberAvatar class="self-start" :person="member.person" :photo-url="member.photo_url" size="lg" />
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
                                <div v-if="can('payments.view')">
                                    <a :href="route('members.statement', member.id)"
                                        class="inline-block mt-1 px-3 py-1.5 text-sm font-medium text-white bg-primary rounded-lg hover:opacity-90">
                                        Estado de cuenta
                                    </a>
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
                                            <p>{{ member.user?.email ?? '—' }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-6">
                                <h3>Licencia de conducir</h3>
                                <div v-if="member.license" class="grid grid-cols-3 gap-x-8 gap-y-4 mt-2">
                                    <div class="flex gap-x-2 items-center">
                                        <UserIdCard class="text-slate-500" />
                                        <div>
                                            <span class="text-slate-500 text-sm font-medium">Número</span>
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
                                <p v-else class="text-sm text-slate-500 mt-2">Sin licencia registrada.</p>
                            </div>

                            <!-- Documentos -->
                            <div class="mt-6">
                                <h3>Documentos</h3>

                                <form v-if="can('members.edit')" class="mt-3 rounded-lg border border-gray-200 p-4" @submit.prevent="upload">
                                    <div class="flex flex-wrap items-end gap-3">
                                        <div>
                                            <label for="docType" class="text-slate-600 text-sm block mb-1">Tipo</label>
                                            <select id="docType" v-model="form.type" class="input w-40">
                                                <option v-for="(label, value) in DOCUMENT_TYPE_LABELS" :key="value" :value="value">
                                                    {{ label }}
                                                </option>
                                            </select>
                                        </div>
                                        <div class="flex-1 min-w-48">
                                            <label for="docFile" class="text-slate-600 text-sm block mb-1">Archivo</label>
                                            <input
                                                id="docFile" ref="fileInput" type="file" class="input"
                                                :accept="DOCUMENT_RULES.accept" @change="onFileChange" />
                                        </div>
                                        <button type="submit" class="btn btn-primary" :disabled="!canSubmit">
                                            {{ form.processing ? 'Subiendo...' : 'Subir' }}
                                        </button>
                                    </div>
                                    <p class="text-xs text-slate-500 mt-2">
                                        {{ DOCUMENT_RULES.typesLabel }}, máximo {{ DOCUMENT_RULES.maxLabel }}.
                                    </p>
                                    <p v-if="clientError || form.errors.file" class="text-error text-sm mt-1">
                                        {{ clientError || form.errors.file }}
                                    </p>
                                    <p v-if="form.errors.type" class="text-error text-sm mt-1">{{ form.errors.type }}</p>
                                </form>

                                <div class="overflow-hidden rounded-lg border border-gray-200 mt-3">
                                    <table>
                                        <thead class="text-slate-700 text-sm bg-primary/10">
                                            <tr>
                                                <th>Nombre</th>
                                                <th>Tipo</th>
                                                <th>Tamaño</th>
                                                <th>Fecha</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="doc in documents" :key="doc.id" class="border-t border-gray-200 text-gray-600 text-sm">
                                                <td class="break-all">{{ doc.name }}</td>
                                                <td>{{ DOCUMENT_TYPE_LABELS[doc.type] ?? doc.type }}</td>
                                                <td>{{ formatSize(doc.size) }}</td>
                                                <td>{{ formatDate(doc.created_at) }}</td>
                                                <td class="whitespace-nowrap">
                                                    <a :href="route('documents.show', doc.id)" target="_blank" rel="noopener"
                                                        class="text-primary mr-3">Abrir</a>
                                                    <a :href="route('documents.download', doc.id)" class="text-primary mr-3">Descargar</a>
                                                    <button v-if="can('members.edit')" type="button" class="text-red-600"
                                                        @click="removeDocument(doc)">Eliminar</button>
                                                </td>
                                            </tr>
                                            <tr v-if="!documents.length">
                                                <td colspan="5" class="text-center text-gray-500">Sin documentos.</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            </template>

                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
