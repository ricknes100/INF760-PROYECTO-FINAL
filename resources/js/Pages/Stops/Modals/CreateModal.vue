<script setup>
import { ref, onMounted, onBeforeUnmount, nextTick, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';
import { Location, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

const props = defineProps({
    open: Boolean,
});

const emit = defineEmits(['close']);

mapboxgl.accessToken = import.meta.env.VITE_MAPBOX_TOKEN;

const form = useForm({
    name: '',
    latitude: null,
    longitude: null,
});

const mapContainer = ref(null);
let map = null;
let marker = null;

// Ubicación por defecto si el usuario aún no eligió nada (ajusta a tu ciudad)
const DEFAULT_CENTER = [-65.7532, -19.5836]; // La Paz/Potosí de ejemplo, ajusta

function setCoordinates(lngLat) {
    form.longitude = Number(lngLat.lng.toFixed(7));
    form.latitude = Number(lngLat.lat.toFixed(7));
}

function initMap() {
    map = new mapboxgl.Map({
        container: mapContainer.value,
        style: 'mapbox://styles/mapbox/streets-v12',
        center: DEFAULT_CENTER,
        zoom: 12,
    });

    map.addControl(new mapboxgl.NavigationControl(), 'top-right');

    // Click en el mapa: mueve o crea el marcador ahí
    map.on('click', (e) => {
        setCoordinates(e.lngLat);

        if (marker) {
            marker.setLngLat(e.lngLat);
        } else {
            marker = new mapboxgl.Marker({ draggable: true, color: '#0ea5e9' })
                .setLngLat(e.lngLat)
                .addTo(map);

            marker.on('dragend', () => {
                setCoordinates(marker.getLngLat());
            });
        }
    });
}

function destroyMap() {
    if (map) {
        map.remove();
        map = null;
        marker = null;
    }
}

// El mapa solo se crea cuando el modal realmente se abre y el <div> ya existe en el DOM
watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        form.reset();
        await nextTick();
        initMap();
    } else {
        destroyMap();
    }
});

onBeforeUnmount(() => {
    destroyMap();
});

function submit() {
    form.post(route('stops.store'), {
        onSuccess: () => {
            emit('close');
        },
    });
}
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

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Location size="sm" />
                                </div>
                                Nueva Parada
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500" @click="$emit('close')">
                                    <X />
                                </button>
                            </div>

                            <div class="w-full h-full flex flex-col mt-2">
                                <form autocomplete="off" @submit.prevent="submit">
                                    <div class="flex max-sm:flex-col gap-8 mb-4">
                                        <div class="flex flex-col gap-4 sm:w-2/5">
                                            <div>
                                                <label for="name" class="text-slate-600 mb-2">Nombre</label>
                                                <input
                                                    type="text"
                                                    id="name"
                                                    v-model="form.name"
                                                    class="input"
                                                    placeholder="Ej: Avenida Murillo"
                                                    required />
                                                <p v-if="form.errors.name" class="text-danger text-sm">{{ form.errors.name }}</p>
                                            </div>
                                            <div class="flex gap-x-2">
                                                <div class="flex-1">
                                                    <label for="latitude" class="text-slate-600 mb-2">Latitud</label>
                                                    <input
                                                        type="number"
                                                        id="latitude"
                                                        class="input"
                                                        :value="form.latitude"
                                                        disabled />
                                                </div>
                                                <div class="flex-1">
                                                    <label for="longitude" class="text-slate-600 mb-2">Longitud</label>
                                                    <input
                                                        type="number"
                                                        id="longitude"
                                                        class="input"
                                                        :value="form.longitude"
                                                        disabled />
                                                </div>
                                            </div>
                                            <p v-if="form.errors.latitude || form.errors.longitude" class="text-danger text-sm">
                                                Selecciona una ubicación en el mapa.
                                            </p>
                                        </div>

                                        <div class="flex flex-1 flex-col min-h-96 text-center gap-y-2">
                                            <div ref="mapContainer" class="flex-1 rounded-lg overflow-hidden"></div>
                                            <span class="text-sm">Haz clic en el mapa para ubicar la parada, luego arrastra el pin para ajustar</span>
                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="btn btn-light" @click="$emit('close')">Cancelar</button>
                                        <button type="submit" class="btn btn-primary" :disabled="form.processing || !form.latitude">
                                            Guardar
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