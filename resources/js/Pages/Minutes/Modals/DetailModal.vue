<script setup>
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { X, BookContent } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';
import { formatSize } from '@/Composables/useUploads';

const props = defineProps({
    open: Boolean,
    minute: { type: Object, default: null },
});

const emit = defineEmits(['close', 'edit']);

const { can } = useAuth();
const { formatDate } = useFormat();

const confirming = ref(false);
const deleting = ref(false);

watch(() => props.open, (isOpen) => {
    if (isOpen) confirming.value = false;
});

const remove = () => {
    router.delete(route('minutes.destroy', props.minute.id), {
        preserveScroll: true,
        onStart: () => (deleting.value = true),
        onFinish: () => (deleting.value = false),
        onSuccess: () => emit('close'),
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

                        <DialogPanel class="relative w-full max-w-xl min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <template v-if="minute">
                                <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                    <div class="p-2 bg-primary rounded-md text-white"><BookContent size="sm" /></div>
                                    Detalle del acta
                                </DialogTitle>

                                <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500" aria-label="Cerrar" @click="$emit('close')">
                                        <X />
                                    </button>
                                </div>

                                <div class="mt-4 text-slate-700 space-y-3">
                                    <h4 class="text-xl font-medium">{{ minute.title }}</h4>
                                    <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
                                        <div><dt class="text-slate-500">Fecha</dt><dd>{{ formatDate(minute.date) }}</dd></div>
                                        <div><dt class="text-slate-500">Tipo</dt><dd>{{ minute.type_label }}</dd></div>
                                        <div><dt class="text-slate-500">Archivo</dt><dd class="break-all">{{ minute.file_name }}</dd></div>
                                        <div><dt class="text-slate-500">Formato y tamaño</dt><dd class="uppercase">{{ minute.file_format }} · {{ formatSize(minute.file_size) }}</dd></div>
                                        <div><dt class="text-slate-500">Registrada por</dt><dd>{{ minute.user ?? '—' }}</dd></div>
                                        <div><dt class="text-slate-500">Registrada el</dt><dd>{{ minute.created_at }}</dd></div>
                                    </dl>
                                    <div v-if="minute.description">
                                        <p class="text-slate-500 text-sm">Descripción</p>
                                        <p class="whitespace-pre-line text-sm">{{ minute.description }}</p>
                                    </div>
                                </div>

                                <div class="mt-6 pt-4 border-t border-gray-300 flex flex-wrap gap-2 justify-end">
                                    <template v-if="!confirming">
                                        <a v-if="can('minutes.view')" :href="route('minutes.show', minute.id)" target="_blank" rel="noopener"
                                            class="px-4 py-2 rounded-md bg-blue-600 text-white">Abrir</a>
                                        <a v-if="can('minutes.view')" :href="route('minutes.download', minute.id)"
                                            class="px-4 py-2 rounded-md border border-slate-500">Descargar</a>
                                        <button v-if="can('minutes.edit')" type="button" class="px-4 py-2 rounded-md border border-slate-500"
                                            @click="$emit('edit', minute)">Editar</button>
                                        <button v-if="can('minutes.delete')" type="button" class="px-4 py-2 rounded-md border border-red-500 text-red-600"
                                            @click="confirming = true">Eliminar</button>
                                    </template>
                                    <template v-else>
                                        <p class="w-full text-sm text-red-700">
                                            ¿Eliminar el acta «{{ minute.title }}»? Se borrará también el archivo y no se puede deshacer.
                                        </p>
                                        <button type="button" class="px-4 py-2 rounded-md bg-gray-100" @click="confirming = false">Cancelar</button>
                                        <button type="button" class="px-4 py-2 rounded-md bg-red-600 text-white disabled:opacity-50"
                                            :disabled="deleting" @click="remove">Sí, eliminar</button>
                                    </template>
                                </div>
                            </template>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
