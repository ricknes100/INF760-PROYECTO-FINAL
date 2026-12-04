<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';
import { markerTheme } from '@/Composables/useContrast';

const props = defineProps({
    // Puntos del trazo [{lat, lng}, ...] (v-model).
    modelValue: { type: Array, default: () => [] },
    // Paradas a mostrar, numeradas según su orden: [{ id, name, latitude, longitude }].
    stops: { type: Array, default: () => [] },
    color: { type: String, default: '#0ea5e9' },
    // Solo lectura: sin agregar, mover ni quitar puntos (detalle de la línea).
    readonly: { type: Boolean, default: false },
    center: { type: Array, default: () => [-65.75282, -19.58912] },
    zoom: { type: Number, default: 13 },
    // Solo en edición: paradas que se pueden agregar, ids con problemas de cobertura y su tolerancia.
    availableStops: { type: Array, default: () => [] },
    invalidStopIds: { type: Array, default: () => [] },
    routeToleranceM: { type: Number, default: null },
    // Texto del botón de una parada disponible; recibe la posición que ocuparía.
    addStopLabel: { type: Function, default: (n) => `Agregar como parada ${n}` },
});

const emit = defineEmits(['update:modelValue', 'add-stop']);

const MAX_POINTS = 500;
const MIN_POINTS = 2;
const SNAP_PX = 12;   // distancia (px) para considerar que el clic cae sobre un tramo
const SOURCE_ID = 'line-route';
const LAYER_ID = 'line-route-layer';
const AVAILABLE_ID = 'available-stops';
const HIT_ID = 'available-stops-hit';   // círculo invisible: área de clic algo mayor
const ANCHOR_M = 1;   // un vértice a <= 1 m de una parada lo fija la parada: no se edita

const token = import.meta.env.VITE_MAPBOX_TOKEN;
const tokenMissing = !token;

const mapContainer = ref(null);
const points = ref(clonePoints(props.modelValue));
const notice = ref('');
const history = ref([]);   // instantáneas anteriores para Deshacer

let map = null;
let ready = false;
let markers = [];
let stopMarkers = [];
let resizeObserver = null;
let noticeTimer = null;
let addPopup = null;

function clonePoints(list) {
    return (list ?? []).map(p => ({ lat: Number(p.lat), lng: Number(p.lng) }));
}

const sameAs = (a, b) => JSON.stringify(a) === JSON.stringify(b);

// ---------------------------------------------------------------- distancia en vivo
const EARTH_KM = 6371.0088;
function haversine(a, b) {
    const rad = d => (d * Math.PI) / 180;
    const dLat = rad(b.lat - a.lat);
    const dLng = rad(b.lng - a.lng);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;
    return 2 * EARTH_KM * Math.asin(Math.min(1, Math.sqrt(h)));
}
const distanceKm = computed(() => {
    let total = 0;
    for (let i = 1; i < points.value.length; i++) total += haversine(points.value[i - 1], points.value[i]);
    return Math.round(total * 100) / 100;
});

// ---------------------------------------------------------------- estado y emisión
function flash(text) {
    notice.value = text;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (notice.value = ''), 3000);
}

function snapshot() {
    history.value.push(clonePoints(points.value));
    if (history.value.length > 100) history.value.shift();
}

function commit() {
    emit('update:modelValue', clonePoints(points.value));
    redraw();
}

function redraw() {
    updateLine();
    rebuildMarkers();
}

function updateLine() {
    const source = map?.getSource(SOURCE_ID);
    if (!source) return;
    source.setData({
        type: 'Feature',
        geometry: { type: 'LineString', coordinates: points.value.map(p => [p.lng, p.lat]) },
    });
}

// ---------------------------------------------------------------- edición de puntos
function insertPoint(index, lng, lat) {
    if (points.value.length >= MAX_POINTS) return flash(`El trazo admite como máximo ${MAX_POINTS} puntos.`);
    snapshot();
    points.value.splice(index, 0, { lat, lng });
    commit();
}

function removePoint(index) {
    if (points.value.length <= MIN_POINTS) return flash('El trazo necesita al menos 2 puntos.');
    snapshot();
    points.value.splice(index, 1);
    commit();
}

function undo() {
    if (!history.value.length) return;
    points.value = history.value.pop();
    commit();
}

function clearRoute() {
    if (!points.value.length) return;
    if (!window.confirm('¿Quitar todos los puntos del trazo? Podrás recuperarlos con "Deshacer".')) return;
    snapshot();
    points.value = [];
    commit();
}

/** Segmento más cercano (en píxeles) al punto del clic: { index, lngLat, distance } o null. */
function nearestSegment(lngLat) {
    if (points.value.length < 2) return null;
    const click = map.project(lngLat);
    let best = null;

    for (let i = 1; i < points.value.length; i++) {
        const a = map.project([points.value[i - 1].lng, points.value[i - 1].lat]);
        const b = map.project([points.value[i].lng, points.value[i].lat]);
        const dx = b.x - a.x;
        const dy = b.y - a.y;
        const len2 = dx * dx + dy * dy;
        let t = len2 === 0 ? 0 : ((click.x - a.x) * dx + (click.y - a.y) * dy) / len2;
        t = Math.max(0, Math.min(1, t));
        const px = a.x + t * dx;
        const py = a.y + t * dy;
        const distance = Math.hypot(click.x - px, click.y - py);

        if (!best || distance < best.distance) {
            best = { index: i, distance, lngLat: map.unproject([px, py]) };
        }
    }

    return best;
}

// Un clic en un lugar vacío no agrega puntos: solo se insertan sobre la línea.
function onMapClick(e) {
    if (props.readonly || !ready) return;
    // Clics sobre un marcador o sobre una parada disponible tienen su propio manejo.
    if (e.originalEvent?.target?.closest?.('.mapboxgl-marker')) return;
    if (map.queryRenderedFeatures(e.point, { layers: [HIT_ID] }).length) return;

    const seg = nearestSegment(e.lngLat);
    if (seg && seg.distance <= SNAP_PX) insertPoint(seg.index, seg.lngLat.lng, seg.lngLat.lat);
}

// ---------------------------------------------------------------- paradas disponibles
function availableData() {
    return {
        type: 'FeatureCollection',
        features: props.availableStops.filter(s => s.latitude != null && s.longitude != null).map(s => ({
            type: 'Feature',
            geometry: { type: 'Point', coordinates: [Number(s.longitude), Number(s.latitude)] },
            properties: { id: s.id },
        })),
    };
}

function onAvailableClick(e) {
    const feature = e.features?.[0];
    const stop = props.availableStops.find(s => s.id === feature?.properties.id);
    if (!stop) return;

    const content = document.createElement('div');
    const name = document.createElement('p');
    name.textContent = stop.name;
    name.style.cssText = 'font-weight: 600; margin-bottom: 6px;';
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = props.addStopLabel(props.stops.length + 1);
    button.className = 'px-2 py-1 rounded bg-primary text-white text-xs';
    button.addEventListener('click', () => {
        addPopup?.remove();
        emit('add-stop', stop.id);
    });
    content.append(name, button);

    addPopup?.remove();
    addPopup = new mapboxgl.Popup({ offset: 8 }).setLngLat(feature.geometry.coordinates).setDOMContent(content).addTo(map);
}

function addAvailableLayer() {
    map.addSource(AVAILABLE_ID, { type: 'geojson', data: availableData() });
    map.addLayer({
        id: AVAILABLE_ID,
        type: 'circle',
        source: AVAILABLE_ID,
        paint: { 'circle-radius': 5, 'circle-color': '#94a3b8', 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 1.5 },
    });
    map.addLayer({
        id: HIT_ID,
        type: 'circle',
        source: AVAILABLE_ID,
        paint: { 'circle-radius': 12, 'circle-color': '#000000', 'circle-opacity': 0 },
    });
    map.on('click', HIT_ID, onAvailableClick);
    map.on('mouseenter', HIT_ID, () => { map.getCanvas().style.cursor = 'pointer'; });
    map.on('mouseleave', HIT_ID, () => { map.getCanvas().style.cursor = ''; });
}

// ---------------------------------------------------------------- marcadores
// Vértice del trazo: punto pequeño sin número, para no confundirlo con las paradas.
function pointEl(index) {
    const theme = markerTheme(props.color);
    const el = document.createElement('div');
    el.title = `Punto ${index + 1}`;
    el.style.cssText = `
        width: 12px; height: 12px; box-sizing: border-box; border-radius: 9999px; background: ${theme.bg};
        border: 2px solid ${theme.edge}; cursor: grab;
    `;
    return el;
}

function isAnchored(point) {
    return props.stops.some(s => s.latitude != null
        && haversine(point, { lat: Number(s.latitude), lng: Number(s.longitude) }) * 1000 <= ANCHOR_M);
}

function rebuildMarkers() {
    markers.forEach(m => m.remove());
    markers = [];
    if (!map || props.readonly) return;

    points.value.forEach((point, index) => {
        if (isAnchored(point)) return;

        const el = pointEl(index);
        const marker = new mapboxgl.Marker({ element: el, draggable: true })
            .setLngLat([point.lng, point.lat])
            .addTo(map);

        let before = null;
        marker.on('dragstart', () => { before = clonePoints(points.value); });
        marker.on('drag', () => {
            const { lng, lat } = marker.getLngLat();
            points.value[index] = { lat, lng };
            updateLine();
        });
        marker.on('dragend', () => {
            const { lng, lat } = marker.getLngLat();
            points.value[index] = { lat, lng };
            if (before && !sameAs(before, points.value)) history.value.push(before);
            commit();
        });

        el.addEventListener('contextmenu', (e) => {
            e.preventDefault();
            removePoint(index);
        });

        markers.push(marker);
    });
}

function rebuildStopMarkers() {
    stopMarkers.forEach(m => m.remove());
    stopMarkers = [];
    if (!map) return;

    const last = props.stops.length - 1;
    const theme = markerTheme(props.color);
    props.stops.forEach((stop, i) => {
        if (stop.latitude == null || stop.longitude == null) return;

        const role = i === 0 ? 'Origen' : i === last ? 'Destino' : 'Parada';

        const el = document.createElement('div');
        el.title = `${i + 1}. ${stop.name} (${role})`;
        el.textContent = i + 1;
        const invalid = props.invalidStopIds.includes(stop.id);
        if (invalid) {
            el.title += props.routeToleranceM ? ` · fuera del trazo (más de ${props.routeToleranceM} m) o de orden` : ' · fuera del trazo';
        }
        el.style.cssText = `
            width: 28px; height: 28px; box-sizing: border-box; border-radius: 6px;
            background: ${theme.bg}; color: ${theme.ink};
            font-size: 12px; font-weight: bold; display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            box-shadow: ${invalid ? '0 0 0 2px #ffffff, 0 0 0 5px #dc2626, ' : ''}0 2px 4px rgba(0,0,0,0.35);
        `;

        // Origen y destino se distinguen con una etiqueta encima (no con otro color).
        if (last > 0 && (i === 0 || i === last)) {
            const tag = document.createElement('span');
            tag.textContent = role;
            tag.style.cssText = `
                position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%);
                padding: 0 6px; border-radius: 9999px; background: #ffffff; color: #0f172a;
                border: 1px solid ${theme.edge};
                font-size: 10px; line-height: 14px; white-space: nowrap; pointer-events: none;
            `;
            el.appendChild(tag);
        }

        const popup = new mapboxgl.Popup({ offset: 18, closeButton: false })
            .setText(`${i + 1}. ${stop.name} — ${role}`);

        stopMarkers.push(
            new mapboxgl.Marker({ element: el })
                .setLngLat([Number(stop.longitude), Number(stop.latitude)])
                .setPopup(popup)
                .addTo(map)
        );
    });
}

// ---------------------------------------------------------------- encuadre
function fit() {
    if (!map) return;
    const coords = points.value.length
        ? points.value.map(p => [p.lng, p.lat])
        : props.stops.filter(s => s.latitude != null).map(s => [Number(s.longitude), Number(s.latitude)]);
    if (!coords.length) return;

    const bounds = coords.reduce((b, c) => b.extend(c), new mapboxgl.LngLatBounds(coords[0], coords[0]));
    map.fitBounds(bounds, { padding: 50, maxZoom: 16, duration: 0 });
}

/** En edición solo se reencuadra si algo quedó fuera de la vista: no mover el mapa en cada parada. */
function fitIfHidden(coords) {
    const bounds = map.getBounds();
    if (coords.some(c => !bounds.contains(c))) fit();
}

// ---------------------------------------------------------------- ciclo de vida
onMounted(() => {
    if (tokenMissing) return;

    mapboxgl.accessToken = token;
    map = new mapboxgl.Map({
        container: mapContainer.value,
        style: 'mapbox://styles/mapbox/streets-v12',
        center: props.center,
        zoom: props.zoom,
        // Solo lectura: un dedo desplaza la página y dos mueven el mapa (no "atrapa" el scroll).
        cooperativeGestures: props.readonly,
        locale: {
            'TouchPanBlocker.Message': 'Usa dos dedos para mover el mapa',
            'ScrollZoomBlocker.CtrlMessage': 'Usa Ctrl + scroll para acercar el mapa',
            'ScrollZoomBlocker.CmdMessage': 'Usa ⌘ + scroll para acercar el mapa',
        },
    });
    map.addControl(new mapboxgl.NavigationControl(), 'top-right');

    map.on('load', () => {
        map.addSource(SOURCE_ID, {
            type: 'geojson',
            data: {
                type: 'Feature',
                geometry: { type: 'LineString', coordinates: points.value.map(p => [p.lng, p.lat]) },
            },
        });
        map.addLayer({
            id: LAYER_ID,
            type: 'line',
            source: SOURCE_ID,
            layout: { 'line-join': 'round', 'line-cap': 'round' },
            paint: { 'line-color': props.color, 'line-width': 4 },
        });
        if (!props.readonly) addAvailableLayer();
        ready = true;
        redraw();
        rebuildStopMarkers();
        fit();
    });

    map.on('click', onMapClick);

    // El mapa puede crearse dentro de un modal que aún se está animando: se reajusta al cambiar el tamaño.
    resizeObserver = new ResizeObserver(() => map?.resize());
    resizeObserver.observe(mapContainer.value);
    nextTick(() => map?.resize());
});

onBeforeUnmount(() => {
    clearTimeout(noticeTimer);
    resizeObserver?.disconnect();
    addPopup?.remove();
    markers.forEach(m => m.remove());
    stopMarkers.forEach(m => m.remove());
    map?.remove();
});

// Cambios de los puntos desde fuera (abrir otra línea, "Copiar ida invertida", etc.).
watch(() => props.modelValue, (value) => {
    if (sameAs(clonePoints(value), points.value)) return;   // eco de nuestro propio emit
    points.value = clonePoints(value);
    history.value = [];
    if (ready) {
        redraw();
        if (props.readonly) fit();
        else fitIfHidden(points.value.map(p => [p.lng, p.lat]));
    }
}, { deep: true });

watch(() => props.stops, () => {
    if (!ready) return;
    rebuildStopMarkers();
    rebuildMarkers();   // qué vértices están fijados depende de las paradas
    if (points.value.length) return;
    if (props.readonly) fit();
    else fitIfHidden(props.stops.filter(s => s.latitude != null).map(s => [Number(s.longitude), Number(s.latitude)]));
}, { deep: true });

watch(() => props.invalidStopIds.join(), () => {
    if (ready) rebuildStopMarkers();
});

watch(() => props.availableStops.map(s => s.id).join(), () => {
    if (!ready || props.readonly) return;
    addPopup?.remove();
    map.getSource(AVAILABLE_ID)?.setData(availableData());
});

watch(() => props.color, (color) => {
    if (ready && map.getLayer(LAYER_ID)) {
        map.setPaintProperty(LAYER_ID, 'line-color', color);
        rebuildMarkers();
        rebuildStopMarkers();
    }
});

defineExpose({ undo, clearRoute, fit });
</script>

<template>
    <div class="flex flex-col gap-y-2 h-full">
        <div v-if="tokenMissing"
            class="flex-1 min-h-[20rem] rounded-lg border border-amber-300 bg-amber-50 text-amber-800 text-sm p-4 flex items-center justify-center text-center"
            role="alert">
            No se puede mostrar el mapa: falta configurar el token de Mapbox (VITE_MAPBOX_TOKEN en el archivo .env).
        </div>
        <div v-else ref="mapContainer" class="flex-1 w-full rounded-lg overflow-hidden" :class="readonly ? 'min-h-0' : 'min-h-[20rem]'"></div>

        <div v-if="!readonly" class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-500">
            <div class="flex items-center gap-2">
                <span>{{ points.length }} punto(s) · {{ distanceKm.toFixed(2) }} km</span>
            </div>
            <div class="flex gap-2">
                <button type="button" class="px-2 py-1 bg-gray-100 rounded disabled:opacity-50"
                    :disabled="!history.length" @click="undo">Deshacer</button>
                <button type="button" class="px-2 py-1 bg-gray-100 rounded disabled:opacity-50"
                    :disabled="!points.length" @click="clearRoute">Limpiar</button>
            </div>
        </div>
        <div v-if="!readonly" class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
            <span class="flex items-center gap-1.5">
                <span class="inline-block h-3.5 w-3.5 rounded-full border-2 border-white bg-slate-400 shadow" aria-hidden="true"></span>
                Parada disponible (clic para agregar)
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-block h-3.5 w-3.5 rounded-sm" :style="{ backgroundColor: color }" aria-hidden="true"></span>
                Parada de la ruta
            </span>
        </div>
        <p v-if="!readonly" class="text-xs text-slate-400">
            Haz clic en una parada del mapa (círculo gris) para agregarla a la ruta. Arrastra un punto para moverlo, clic derecho para quitarlo y clic sobre la línea para insertar uno nuevo.
        </p>
        <p v-if="notice" class="text-xs text-amber-700" role="status">{{ notice }}</p>
        <p v-if="readonly && points.length" class="text-sm text-slate-500">{{ distanceKm.toFixed(2) }} km</p>
    </div>
</template>
