<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Location, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import StopLocationMap from '@/Components/mapview/StopLocationMap.vue';

const NAME_MAX = 60;

const props = defineProps({
    open: Boolean,
    stop: { type: Object, default: null },   // null = crear; parada = editar
});

const emit = defineEmits(['close']);

const form = useForm({ name: '', latitude: null, longitude: null });

const isEdit = computed(() => !!props.stop);

// Se reinicia al abrir y al cambiar de parada (immediate: también cuando nace ya abierto).
watch([() => props.open, () => props.stop], () => {
    if (!props.open) return;
    form.defaults({
        name: props.stop?.name ?? '',
        latitude: props.stop ? Number(props.stop.latitude) : null,
        longitude: props.stop ? Number(props.stop.longitude) : null,
    }).reset();
    form.clearErrors();
}, { immediate: true });

const usedBy = computed(() => (props.stop?.lines ?? []).map(l =>
    `Línea ${l.label} (${l.directions.map(d => d.direction).join(' y ')})`));

const setCoordinates = ({ latitude, longitude }) => {
    form.latitude = latitude;
    form.longitude = longitude;
};

const close = () => emit('close');

function submit() {
    const options = { preserveScroll: true, onSuccess: close };
    if (isEdit.value) form.put(route('stops.update', props.stop.id), options);
    else form.post(route('stops.store'), options);
}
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
                        <DialogPanel class="relative w-3/5 min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white"><Location size="sm" /></div>
                                {{ isEdit ? 'Editar parada' : 'Agregar parada' }}
                            </DialogTitle>

                            <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" aria-label="Cerrar" @click="close"><X /></button>
                            </div>

                            <p v-if="isEdit && usedBy.length" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900" role="alert">
                                Esta parada se usa en: {{ usedBy.join(', ') }}. Al moverla, revisa el trazo de esas líneas: el trazo guardado no se modifica automáticamente.
                            </p>

                            <form autocomplete="off" class="mt-2" @submit.prevent="submit">
                                <div class="flex max-sm:flex-col gap-8 mb-4">
                                    <div class="flex flex-col gap-4 sm:w-2/5">
                                        <div>
                                            <label for="stop-name" class="text-slate-600 mb-2">Nombre</label>
                                            <input id="stop-name" v-model="form.name" type="text" class="input" :maxlength="NAME_MAX"
                                                placeholder="Ej: Avenida Murillo" required />
                                            <p v-if="form.errors.name" class="text-danger text-sm">{{ form.errors.name }}</p>
                                        </div>
                                        <div class="flex gap-x-2">
                                            <div class="flex-1">
                                                <label for="stop-lat" class="text-slate-600 mb-2">Latitud</label>
                                                <input id="stop-lat" type="number" class="input" :value="form.latitude" disabled />
                                            </div>
                                            <div class="flex-1">
                                                <label for="stop-lng" class="text-slate-600 mb-2">Longitud</label>
                                                <input id="stop-lng" type="number" class="input" :value="form.longitude" disabled />
                                            </div>
                                        </div>
                                        <p v-if="form.errors.latitude || form.errors.longitude" class="text-danger text-sm">
                                            {{ form.errors.latitude || form.errors.longitude }}
                                        </p>
                                    </div>

                                    <div class="flex flex-1 flex-col min-h-96 text-center gap-y-2">
                                        <div class="flex-1">
                                            <StopLocationMap editable :latitude="form.latitude" :longitude="form.longitude"
                                                @update:coordinates="setCoordinates" />
                                        </div>
                                        <span class="text-sm">Haz clic en el mapa o arrastra el pin para ubicar la parada</span>
                                    </div>
                                </div>

                                <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                    <button type="button" class="btn btn-light" @click="close">Cancelar</button>
                                    <button type="submit" class="btn btn-primary" :disabled="form.processing">
                                        {{ form.processing ? 'Guardando…' : 'Guardar' }}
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
