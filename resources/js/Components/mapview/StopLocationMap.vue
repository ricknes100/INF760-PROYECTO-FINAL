<script setup>
import { ref, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';

const props = defineProps({
    latitude: { type: [Number, String], default: null },
    longitude: { type: [Number, String], default: null },
    editable: { type: Boolean, default: false },
    zoom: { type: Number, default: 16 },
});

const emit = defineEmits(['update:coordinates']);

const POTOSI = [-65.75282, -19.58912];
const token = import.meta.env.VITE_MAPBOX_TOKEN;
const tokenMissing = !token;

const container = ref(null);
let map = null;
let marker = null;
let resizeObserver = null;

const toNum = (v) => (v === null || v === '' || v === undefined ? null : Number(v));
const position = () => {
    const lat = toNum(props.latitude);
    const lng = toNum(props.longitude);
    return lat === null || lng === null || Number.isNaN(lat) || Number.isNaN(lng) ? null : [lng, lat];
};

function emitCoordinates({ lng, lat }) {
    emit('update:coordinates', { latitude: Number(lat.toFixed(7)), longitude: Number(lng.toFixed(7)) });
}

function placeMarker(lngLat) {
    if (marker) {
        marker.setLngLat(lngLat);
        return;
    }
    marker = new mapboxgl.Marker({ draggable: props.editable, color: '#0ea5e9' })
        .setLngLat(lngLat)
        .addTo(map);
    if (props.editable) {
        marker.on('dragend', () => emitCoordinates(marker.getLngLat()));
    }
}

function sync(recenter = true) {
    if (!map) return;
    const pos = position();
    if (!pos) {
        marker?.remove();
        marker = null;
        return;
    }
    placeMarker(pos);
    if (recenter) map.jumpTo({ center: pos });
}

onMounted(() => {
    if (tokenMissing) return;

    mapboxgl.accessToken = token;
    map = new mapboxgl.Map({
        container: container.value,
        style: 'mapbox://styles/mapbox/streets-v12',
        center: position() ?? POTOSI,
        zoom: position() ? props.zoom : 13,
    });
    map.addControl(new mapboxgl.NavigationControl(), 'top-right');
    sync(false);

    if (props.editable) {
        map.on('click', (e) => {
            placeMarker(e.lngLat);
            emitCoordinates(e.lngLat);
        });
    }

    // Dentro de un modal animado el contenedor cambia de tamaño al terminar de abrirse.
    resizeObserver = new ResizeObserver(() => map?.resize());
    resizeObserver.observe(container.value);
    nextTick(() => map?.resize());
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    marker?.remove();
    map?.remove();
    map = null;
    marker = null;
});

watch(() => [props.latitude, props.longitude], () => {
    // Si el cambio viene de un clic o arrastre, el marcador ya está ahí: no recentra.
    const pos = position();
    if (marker && pos) {
        const cur = marker.getLngLat();
        if (Math.abs(cur.lng - pos[0]) < 1e-9 && Math.abs(cur.lat - pos[1]) < 1e-9) return;
    }
    sync(true);
});
</script>

<template>
    <div v-if="tokenMissing"
        class="min-h-[20rem] rounded-lg border border-amber-300 bg-amber-50 text-amber-800 text-sm p-4 flex items-center justify-center text-center"
        role="alert">
        No se puede mostrar el mapa: falta configurar el token de Mapbox (VITE_MAPBOX_TOKEN en el archivo .env).
    </div>
    <div v-else ref="container" class="w-full h-full min-h-[20rem] rounded-lg overflow-hidden"></div>
</template>
