<script setup>
import { ref, nextTick, watch, onBeforeUnmount } from 'vue';
import { useForm } from '@inertiajs/vue3';
import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';
import { Location, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

const props = defineProps({
    open: Boolean,
    stop: Object, // { id, name, latitude, longitude }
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

function setCoordinates(lngLat) {
    form.longitude = Number(lngLat.lng.toFixed(7));
    form.latitude = Number(lngLat.lat.toFixed(7));
}

function placeMarker(lngLat) {
    if (marker) {
        marker.setLngLat(lngLat);
    } else {
        marker = new mapboxgl.Marker({ draggable: true, color: '#0ea5e9' })
            .setLngLat(lngLat)
            .addTo(map);

        marker.on('dragend', () => {
            setCoordinates(marker.getLngLat());
        });
    }
}

function initMap() {
    const center = [Number(props.stop.longitude), Number(props.stop.latitude)];

    map = new mapboxgl.Map({
        container: mapContainer.value,
        style: 'mapbox://styles/mapbox/streets-v12',
        center,
        zoom: 15,
    });

    map.addControl(new mapboxgl.NavigationControl(), 'top-right');

    // Marcador inicial en la ubicación ya registrada
    placeMarker(center);

    // Permite reubicar haciendo click también
    map.on('click', (e) => {
        setCoordinates(e.lngLat);
        placeMarker(e.lngLat);
    });
}

function destroyMap() {
    if (map) {
        map.remove();
        map = null;
        marker = null;
    }
}

// Recrea el mapa cada vez que se abre el modal, centrado en el stop actual
watch(() => props.open, async (isOpen) => {
    if (isOpen && props.stop) {
        form.name = props.stop.name;
        form.latitude = Number(props.stop.latitude);
        form.longitude = Number(props.stop.longitude);
        form.clearErrors();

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
    form.put(route('stops.update', props.stop.id), {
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

                            <DialogTitle as="h3"
                                class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Location size="sm" />
                                </div>
                                Editar Parada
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
                                        </div>

                                        <div class="flex flex-1 flex-col min-h-96 text-center gap-y-2">
                                            <div ref="mapContainer" class="flex-1 rounded-lg overflow-hidden"></div>
                                            <span class="text-sm">Haz clic en el mapa o arrastra el pin para reubicar la parada</span>
                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                        <button type="button" class="btn btn-light" @click="$emit('close')">Cancelar</button>
                                        <button type="submit" class="btn btn-primary" :disabled="form.processing">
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