<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';
import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    // Nueva prop: Paradas seleccionadas
    stops: {
        type: Array,
        default: () => []
    },
    // Color de la ruta para reaccionar al selector
    color: {
        type: String,
        default: '#0ea5e9'
    },
    center: {
        type: Array,
        default: () => [-65.75282, -19.58912],
    },
    zoom: {
        type: Number,
        default: 13,
    },
});

const emit = defineEmits(['update:modelValue']);

const mapContainer = ref(null);
let map = null;
let markers = [];
let stopMarkers = []; // Array separado para los marcadores de las paradas
const points = ref([...props.modelValue]);

const ROUTE_SOURCE_ID = 'line-route';
const ROUTE_LAYER_ID = 'line-route-layer';

function emitPoints() {
    emit('update:modelValue', points.value.map(p => ({ ...p })));
}

function updateRouteLine() {
    if (!map || !map.getSource(ROUTE_SOURCE_ID)) return;
    map.getSource(ROUTE_SOURCE_ID).setData({
        type: 'Feature',
        geometry: {
            type: 'LineString',
            coordinates: points.value.map(p => [p.lng, p.lat]),
        },
    });
}

function createMarkerEl(index) {
    const el = document.createElement('div');
    el.className = 'route-point-marker';
    el.textContent = index + 1;
    el.style.cssText = `
        width: 20px; height: 20px; border-radius: 9999px; background: ${props.color};
        color: white; font-size: 10px; font-weight: bold; display: flex;
        align-items: center; justify-content: center; border: 2px solid white;
        box-shadow: 0 1px 4px rgba(0,0,0,0.4); cursor: pointer;
    `;
    return el;
}

function rebuildMarkers() {
    markers.forEach(m => m.remove());
    markers = [];
    points.value.forEach((point, index) => {
        const el = createMarkerEl(index);
        const marker = new mapboxgl.Marker({ element: el, draggable: true })
            .setLngLat([point.lng, point.lat])
            .addTo(map);

        marker.on('dragend', () => {
            const { lng, lat } = marker.getLngLat();
            points.value[index] = { lat, lng };
            emitPoints();
            updateRouteLine();
        });

        el.addEventListener('contextmenu', (e) => {
            e.preventDefault();
            removePoint(index);
        });
        markers.push(marker);
    });
}

// Nueva función: Reconstruir los marcadores de las Paradas (Stops)
function rebuildStopMarkers() {
    if (!map) return;
    
    // Limpiar marcadores antiguos
    stopMarkers.forEach(m => m.remove());
    stopMarkers = [];

    props.stops.forEach((stop) => {
        // Elemento visual para la parada
        const el = document.createElement('div');
        el.innerHTML = `
            <div style="background-color: white; border: 2px solid #ef4444; border-radius: 50%; width: 24px; height: 24px; display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 4px rgba(0,0,0,0.3);">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
            </div>
        `;

        // Tooltip (Popup de Mapbox)
        const popup = new mapboxgl.Popup({ offset: 25, closeButton: false })
            .setHTML(`<strong style="color:#333; font-family:sans-serif;">${stop.name}</strong>`);

        const marker = new mapboxgl.Marker({ element: el })
            // Nota: Mapbox usa [Longitud, Latitud]
            .setLngLat([stop.longitude, stop.latitude])
            .setPopup(popup)
            .addTo(map);

        stopMarkers.push(marker);
    });
}

function addPoint(lng, lat) {
    points.value.push({ lat, lng });
    emitPoints();
    rebuildMarkers();
    updateRouteLine();
}

function removePoint(index) {
    points.value.splice(index, 1);
    emitPoints();
    rebuildMarkers();
    updateRouteLine();
}

function undoLastPoint() {
    if (points.value.length === 0) return;
    removePoint(points.value.length - 1);
}

function clearRoute() {
    points.value = [];
    emitPoints();
    rebuildMarkers();
    updateRouteLine();
}

defineExpose({ undoLastPoint, clearRoute });

onMounted(() => {
    mapboxgl.accessToken = import.meta.env.VITE_MAPBOX_TOKEN;

    map = new mapboxgl.Map({
        container: mapContainer.value,
        style: 'mapbox://styles/mapbox/streets-v12',
        center: props.center,
        zoom: props.zoom,
    });

    map.addControl(new mapboxgl.NavigationControl(), 'top-right');

    map.on('load', () => {
        map.addSource(ROUTE_SOURCE_ID, {
            type: 'geojson',
            data: {
                type: 'Feature',
                geometry: {
                    type: 'LineString',
                    coordinates: points.value.map(p => [p.lng, p.lat]),
                },
            },
        });

        map.addLayer({
            id: ROUTE_LAYER_ID,
            type: 'line',
            source: ROUTE_SOURCE_ID,
            layout: { 'line-join': 'round', 'line-cap': 'round' },
            paint: { 'line-color': props.color, 'line-width': 4 },
        });

        rebuildMarkers();
        rebuildStopMarkers(); // Pintar paradas iniciales si las hay
    });

    map.on('click', (e) => {
        addPoint(e.lngLat.lng, e.lngLat.lat);
    });
});

onBeforeUnmount(() => {
    markers.forEach(m => m.remove());
    stopMarkers.forEach(m => m.remove());
    if (map) map.remove();
});

watch(() => props.modelValue, (newVal) => {
    if (newVal.length === 0 && points.value.length > 0) {
        points.value = [];
        rebuildMarkers();
        updateRouteLine();
    }
});

// Vigilar cambios en las paradas seleccionadas
watch(() => props.stops, () => {
    rebuildStopMarkers();
}, { deep: true });

// (Opcional) Vigilar el color para que la línea se actualice al instante si cambian el color en el form
watch(() => props.color, (newColor) => {
    if (map && map.getLayer(ROUTE_LAYER_ID)) {
        map.setPaintProperty(ROUTE_LAYER_ID, 'line-color', newColor);
        rebuildMarkers();
    }
});
</script>

<template>
    <div class="flex flex-col gap-y-2 h-full">
        <div ref="mapContainer" class="flex-1 w-full rounded-lg overflow-hidden min-h-[20rem]"></div>
        <div class="flex items-center justify-between text-sm text-slate-500">
            <span>{{ points.length }} punto(s) · clic izquierdo para agregar, derecho para quitar.</span>
            <div class="flex gap-2">
                <button type="button" class="btn btn-light btn-sm px-2 py-1 bg-gray-100 rounded" @click="undoLastPoint">Deshacer</button>
                <button type="button" class="btn btn-light btn-sm px-2 py-1 bg-gray-100 rounded" @click="clearRoute">Limpiar</button>
            </div>
        </div>
    </div>
</template>