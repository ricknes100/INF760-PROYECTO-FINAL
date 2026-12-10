<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';
import { markerTheme, glowFor } from '@/Composables/useContrast';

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
    // Dibujo de A a B (tramos): un clic en vacío agrega un punto de paso antes del último; van numerados.
    drawBetween: { type: Boolean, default: false },
    // Solo lectura: marca los puntos de paso (todos menos los extremos).
    showPoints: { type: Boolean, default: false },
    // false: solo se ve la ruta (sin vértices ni edición de puntos); el trazo lo arma quien lo usa.
    editPoints: { type: Boolean, default: true },
    // Ids de paradas con un tramo en común con la seleccionada (null: cargando o sin selección).
    highlightIds: { type: Array, default: null },
    // Los extremos de un tramo como pines; el rol sale de `stop.role` ('origin' | 'destination').
    endsAsPins: { type: Boolean, default: false },
    addStopLabel: { type: Function, default: (n) => `Agregar como parada ${n}` },
});

const emit = defineEmits(['update:modelValue', 'add-stop', 'select-stop']);

const MAX_POINTS = 500;
const MIN_POINTS = 2;
const SNAP_PX = 12;   // distancia (px) para considerar que el clic cae sobre un tramo
const SOURCE_ID = 'line-route';
const LAYER_ID = 'line-route-layer';
const AVAILABLE_ID = 'available-stops';
const HIT_ID = 'available-stops-hit';   // círculo invisible: área de clic algo mayor
const HIGHLIGHT_ID = 'highlight-stops';
const GLOW = '#f59e0b';
const PINS = {
    origin: { label: 'Origen', color: '#15803d', glyph: '<circle cx="14" cy="14" r="5" fill="#fff"/>' },
    destination: { label: 'Destino', color: '#b91c1c', glyph: '<path d="M9 7h2v15H9z M11 7l10 4-10 4z" fill="#fff"/>' },
};
const pinSvg = (role) => '<svg width="28" height="38" viewBox="0 0 28 38" aria-hidden="true">'
    + `<path d="M14 37C14 37 1.5 22.5 1.5 13.5a12.5 12.5 0 0 1 25 0C26.5 22.5 14 37 14 37Z" fill="${PINS[role].color}" stroke="#fff" stroke-width="2"/>`
    + `${PINS[role].glyph}</svg>`;
const ANCHOR_M = 1;   // un vértice a <= 1 m de una parada lo fija la parada: no se edita

const token = import.meta.env.VITE_MAPBOX_TOKEN;
const tokenMissing = !token;

const mapContainer = ref(null);
const points = ref(clonePoints(props.modelValue));
const notice = ref('');
const history = ref([]);   // instantáneas anteriores para Deshacer
const selectedId = ref(null);   // parada con el popup abierto
const selectedName = computed(() => [...props.stops, ...props.availableStops].find(s => s.id === selectedId.value)?.name);

let map = null;
let ready = false;
let markers = [];
let stopMarkers = [];
let resizeObserver = null;
let noticeTimer = null;
let addPopup = null;
let pulseFrame = null;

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

// Sobre la línea inserta en ese tramo. En vacío solo agrega con `drawBetween` (antes del último punto).
function onMapClick(e) {
    if (props.readonly || !props.editPoints || !ready) return;
    // Clics sobre un marcador o sobre una parada disponible tienen su propio manejo.
    if (e.originalEvent?.target?.closest?.('.mapboxgl-marker, .mapboxgl-popup')) return;
    if (map.queryRenderedFeatures(e.point, { layers: [HIT_ID] }).length) return;

    if (props.drawBetween && points.value.length < 2) return flash('Elige primero el origen y el destino.');

    const seg = nearestSegment(e.lngLat);
    if (seg && seg.distance <= SNAP_PX) insertPoint(seg.index, seg.lngLat.lng, seg.lngLat.lat);
    else if (props.drawBetween) insertPoint(points.value.length - 1, e.lngLat.lng, e.lngLat.lat);
}

// ---------------------------------------------------------------- selección y resaltado
function select(id) {
    if (props.readonly) return;
    selectedId.value = id;
    emit('select-stop', id);
}

/** Al cerrar un popup solo se limpia si no se abrió ya otra parada. */
function deselect(id) {
    if (selectedId.value === id) select(null);
}

function clearSelection() {
    addPopup?.remove();
    stopMarkers.forEach(({ marker }) => marker.getPopup()?.remove());
}

function highlightData() {
    const ids = new Set(props.highlightIds ?? []);
    if (selectedId.value != null) ids.add(selectedId.value);
    const data = availableData();

    return {
        ...data,
        features: data.features.filter(f => ids.has(f.properties.id))
            .map(f => ({ ...f, properties: { ...f.properties, selected: f.properties.id === selectedId.value } })),
    };
}

function stopPulse() {
    cancelAnimationFrame(pulseFrame);
    pulseFrame = null;
}

function pulse(time) {
    if (!map?.getLayer('highlight-glow')) return;
    const t = (Math.sin(time / 300) + 1) / 2;
    map.setPaintProperty('highlight-glow', 'circle-radius', 12 + 10 * t);
    map.setPaintProperty('highlight-glow', 'circle-opacity', 0.35 + 0.35 * t);
    pulseFrame = requestAnimationFrame(pulse);
}

function refreshHighlight() {
    if (!ready || props.readonly) return;
    const data = highlightData();
    map.getSource(HIGHLIGHT_ID)?.setData(data);

    if (!data.features.length || window.matchMedia('(prefers-reduced-motion: reduce)').matches) stopPulse();
    else if (pulseFrame === null) pulseFrame = requestAnimationFrame(pulse);
}

/** Halo y contorno de los marcadores, sin recrearlos (recrearlos cerraría el popup abierto). */
function decorateStopMarkers() {
    stopMarkers.forEach(({ id, marker }) => {
        const el = marker.getElement();
        el.classList.toggle('stop-glow', !props.readonly && !!props.highlightIds?.includes(id));
        el.classList.toggle('stop-selected', !props.readonly && selectedId.value === id);
    });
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
    addPopup = new mapboxgl.Popup({ offset: 8 }).setLngLat(feature.geometry.coordinates).setDOMContent(content);
    addPopup.on('close', () => deselect(stop.id));
    addPopup.addTo(map);
    select(stop.id);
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
    // Resaltado de las paradas con tramo: debajo del área de clic.
    map.addSource(HIGHLIGHT_ID, { type: 'geojson', data: highlightData() });
    map.addLayer({
        id: 'highlight-glow',
        type: 'circle',
        source: HIGHLIGHT_ID,
        paint: {
            'circle-color': GLOW, 'circle-blur': 0.9, 'circle-radius': 16, 'circle-opacity': 0.6,
            'circle-radius-transition': { duration: 0 }, 'circle-opacity-transition': { duration: 0 },
        },
    }, HIT_ID);
    map.addLayer({
        id: 'highlight-dot',
        type: 'circle',
        source: HIGHLIGHT_ID,
        paint: { 'circle-radius': 7, 'circle-color': GLOW, 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 2 },
    }, HIT_ID);
    map.addLayer({
        id: 'selected-ring',
        type: 'circle',
        source: HIGHLIGHT_ID,
        filter: ['==', ['get', 'selected'], true],
        paint: { 'circle-radius': 9, 'circle-opacity': 0, 'circle-stroke-color': '#0f172a', 'circle-stroke-width': 2 },
    }, HIT_ID);
    map.on('click', HIT_ID, onAvailableClick);
    map.on('mouseenter', HIT_ID, () => { map.getCanvas().style.cursor = 'pointer'; });
    map.on('mouseleave', HIT_ID, () => { map.getCanvas().style.cursor = ''; });
}

// ---------------------------------------------------------------- marcadores
/** Punto de paso: círculo con su número (dibujo de tramos) o punto pequeño (solo lectura). */
function waypointEl(number) {
    const theme = markerTheme(props.color);
    const el = document.createElement('div');
    const size = number ? 18 : 8;
    el.textContent = number ?? '';
    if (number) el.title = `Punto de paso ${number}`;
    el.style.cssText = `
        width: ${size}px; height: ${size}px; box-sizing: border-box; border-radius: 9999px;
        background: ${theme.bg}; color: ${theme.ink}; border: 1px solid ${theme.edge};
        display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: bold;
        ${number ? 'cursor: grab;' : 'pointer-events: none;'}
    `;
    return el;
}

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
    if (!map) return;

    const isEnd = (index) => index === 0 || index === points.value.length - 1;

    if (props.readonly) {
        if (!props.showPoints) return;
        markers = points.value.filter((_, i) => !isEnd(i))
            .map(p => new mapboxgl.Marker({ element: waypointEl() }).setLngLat([p.lng, p.lat]).addTo(map));
        return;
    }

    if (!props.editPoints) return;

    points.value.forEach((point, index) => {
        // Al dibujar un tramo solo son fijos los extremos; en una línea, los vértices que son parada.
        if (props.drawBetween ? isEnd(index) : isAnchored(point)) return;

        const el = props.drawBetween ? waypointEl(index) : pointEl(index);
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

function removeStopMarkers() {
    stopMarkers.forEach(({ marker }) => {
        marker.getPopup()?.remove();   // emite el cierre: deselecciona
        marker.remove();
    });
    stopMarkers = [];
}

/** Etiqueta encima del marcador (origen y destino). */
function tagEl(text, border) {
    const tag = document.createElement('span');
    tag.textContent = text;
    tag.style.cssText = `
        position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%);
        padding: 0 6px; border-radius: 9999px; background: #ffffff; color: #0f172a;
        border: 1px solid ${border};
        font-size: 10px; line-height: 14px; white-space: nowrap; pointer-events: none;
    `;

    return tag;
}

function addStopMarker(stop, el, popupText, offset, anchor = 'center') {
    el.style.setProperty('--glow', glowFor(props.endsAsPins ? PINS[stop.role].color : props.color));
    // El desplazamiento del pin solo vale hacia arriba: abierto hacia abajo lo taparía.
    const popup = new mapboxgl.Popup({ offset, closeButton: false, anchor: anchor === 'bottom' ? 'bottom' : undefined }).setText(popupText);
    popup.on('open', () => select(stop.id));
    popup.on('close', () => deselect(stop.id));

    stopMarkers.push({
        id: stop.id,
        marker: new mapboxgl.Marker({ element: el, anchor })
            .setLngLat([Number(stop.longitude), Number(stop.latitude)])
            .setPopup(popup)
            .addTo(map),
    });
}

function rebuildStopMarkers() {
    removeStopMarkers();
    if (!map) return;

    const last = props.stops.length - 1;
    const theme = markerTheme(props.color);
    props.stops.forEach((stop, i) => {
        if (stop.latitude == null || stop.longitude == null) return;

        const el = document.createElement('div');

        if (props.endsAsPins) {
            const pin = PINS[stop.role];
            if (!pin) return;

            el.className = 'stop-pin';
            el.title = `${pin.label}: ${stop.name}`;
            el.style.cssText = 'width: 28px; height: 38px; cursor: pointer;';
            el.innerHTML = pinSvg(stop.role);
            el.appendChild(tagEl(pin.label, pin.color));
            addStopMarker(stop, el, el.title, [0, -34], 'bottom');

            return;
        }

        const role = i === 0 ? 'Origen' : i === last ? 'Destino' : 'Parada';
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
        if (last > 0 && (i === 0 || i === last)) el.appendChild(tagEl(role, theme.edge));

        addStopMarker(stop, el, `${i + 1}. ${stop.name} — ${role}`, 18);
    });

    decorateStopMarkers();
}

// ---------------------------------------------------------------- encuadre
function fit() {
    if (!map) return;
    const coords = points.value.length
        ? points.value.map(p => [p.lng, p.lat])
        : props.stops.filter(s => s.latitude != null).map(s => [Number(s.longitude), Number(s.latitude)]);
    if (!coords.length) return;

    const bounds = coords.reduce((b, c) => b.extend(c), new mapboxgl.LngLatBounds(coords[0], coords[0]));
    // Un pin con su etiqueta sobresale unos 60 px por encima de su coordenada.
    const padding = { top: props.endsAsPins ? 75 : 50, bottom: 50, left: 50, right: 50 };
    map.fitBounds(bounds, { padding, maxZoom: 16, duration: 0 });
}

/** En edición solo se reencuadra si algo quedó fuera de la vista: no mover el mapa en cada parada. */
function fitIfHidden(coords) {
    const bounds = map.getBounds();
    const clipped = (c) => !bounds.contains(c) || (props.endsAsPins && map.project(c).y < 60);
    if (coords.some(clipped)) fit();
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
        refreshHighlight();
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
    stopPulse();
    resizeObserver?.disconnect();
    addPopup?.remove();
    markers.forEach(m => m.remove());
    removeStopMarkers();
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

watch(() => props.drawBetween, () => {
    if (ready) rebuildMarkers();
});

watch(() => props.invalidStopIds.join(), () => {
    if (ready) rebuildStopMarkers();
});

watch(() => props.availableStops.map(s => s.id).join(), () => {
    if (!ready || props.readonly) return;
    addPopup?.remove();
    map.getSource(AVAILABLE_ID)?.setData(availableData());
    refreshHighlight();
});

watch(() => [props.highlightIds, selectedId.value], () => {
    if (!ready) return;
    refreshHighlight();
    decorateStopMarkers();
});

watch(() => props.endsAsPins, () => {
    if (ready) rebuildStopMarkers();
});

watch(() => props.color, (color) => {
    if (ready && map.getLayer(LAYER_ID)) {
        map.setPaintProperty(LAYER_ID, 'line-color', color);
        rebuildMarkers();
        rebuildStopMarkers();
    }
});

defineExpose({ undo, clearRoute, fit, clearSelection });
</script>

<template>
    <div class="flex flex-col gap-y-2 h-full">
        <div v-if="tokenMissing"
            class="flex-1 min-h-[20rem] rounded-lg border border-amber-300 bg-amber-50 text-amber-800 text-sm p-4 flex items-center justify-center text-center"
            role="alert">
            No se puede mostrar el mapa: falta configurar el token de Mapbox (VITE_MAPBOX_TOKEN en el archivo .env).
        </div>
        <div v-else ref="mapContainer" class="flex-1 w-full rounded-lg overflow-hidden" :class="readonly ? 'min-h-0' : 'min-h-[20rem]'"></div>

        <div v-if="!readonly && editPoints" class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-500">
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
        <p v-if="!readonly && !editPoints" class="text-sm text-slate-500">{{ distanceKm.toFixed(2).replace('.', ',') }} km</p>
        <div v-if="!readonly" class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
            <span class="flex items-center gap-1.5">
                <span class="inline-block h-3.5 w-3.5 rounded-full border-2 border-white bg-slate-400 shadow" aria-hidden="true"></span>
                Parada disponible (clic para agregar)
            </span>
            <template v-if="endsAsPins">
                <span v-for="(pin, role) in PINS" :key="role" class="flex items-center gap-1.5">
                    <span class="inline-block [&>svg]:h-4 [&>svg]:w-3" v-html="pinSvg(role)" aria-hidden="true"></span>
                    {{ pin.label }}
                </span>
            </template>
            <span v-else class="flex items-center gap-1.5">
                <span class="inline-block h-3.5 w-3.5 rounded-sm" :style="{ backgroundColor: color }" aria-hidden="true"></span>
                Parada de la ruta
            </span>
            <span v-if="highlightIds?.length" class="flex items-center gap-1.5">
                <span class="inline-block h-3 w-3 rounded-full bg-[#f59e0b] shadow-[0_0_6px_3px_#f59e0b]" aria-hidden="true"></span>
                Tiene un tramo con la parada elegida
            </span>
            <span v-if="drawBetween" class="flex items-center gap-1.5">
                <span class="inline-flex h-3.5 w-3.5 items-center justify-center rounded-full border text-[9px] font-bold"
                    :style="{ backgroundColor: color, color: markerTheme(color).ink, borderColor: markerTheme(color).edge }" aria-hidden="true">1</span>
                Punto de paso (no es una parada)
            </span>
        </div>
        <p v-if="!readonly && drawBetween" class="text-xs text-slate-400">
            Haz clic en el mapa para dibujar la ruta de A a B: cada clic agrega un punto de paso (no es una parada). Arrastra un punto para moverlo, clic derecho para quitarlo.
        </p>
        <p v-else-if="!readonly && !editPoints" class="text-xs text-slate-400">
            Haz clic en una parada del mapa (círculo gris) para agregarla a la ruta. La ruta se traza con los tramos registrados.
        </p>
        <p v-else-if="!readonly" class="text-xs text-slate-400">
            Haz clic en una parada del mapa (círculo gris) para agregarla a la ruta. Arrastra un punto para moverlo, clic derecho para quitarlo y clic sobre la línea para insertar uno nuevo.
        </p>
        <p v-if="notice" class="text-xs text-amber-700" role="status">{{ notice }}</p>
        <p v-if="!readonly && selectedId != null && highlightIds?.length === 0" class="text-xs text-amber-700" role="status">
            «{{ selectedName }}» no tiene tramos registrados con otras paradas.
        </p>
        <p v-if="readonly && points.length" class="text-sm text-slate-500">{{ distanceKm.toFixed(2) }} km</p>
    </div>
</template>

<!-- Sin scoped: los marcadores se crean a mano y Mapbox los coloca fuera del componente. -->
<style>
@keyframes stop-glow {
    from { box-shadow: 0 0 0 2px #fff, 0 0 6px 3px var(--glow); }
    to { box-shadow: 0 0 0 2px #fff, 0 0 18px 10px var(--glow); }
}
@keyframes stop-glow-pin {
    from { filter: drop-shadow(0 0 3px var(--glow)); }
    to { filter: drop-shadow(0 0 6px var(--glow)) drop-shadow(0 0 6px var(--glow)); }
}
.stop-pin > svg { display: block; overflow: visible; filter: drop-shadow(0 2px 2px rgba(0, 0, 0, 0.35)); }
.stop-glow:not(.stop-pin) { animation: stop-glow 0.9s ease-in-out infinite alternate; }
.stop-pin.stop-glow > svg { animation: stop-glow-pin 0.9s ease-in-out infinite alternate; }
.stop-selected:not(.stop-pin) { outline: 2px solid #0f172a; outline-offset: 2px; }
.stop-pin.stop-selected > svg > path:first-child { stroke: #0f172a; stroke-width: 3; }
@media (prefers-reduced-motion: reduce) {
    .stop-glow:not(.stop-pin) { animation: none; box-shadow: 0 0 0 2px #fff, 0 0 12px 6px var(--glow) !important; }
    .stop-pin.stop-glow > svg { animation: none; filter: drop-shadow(0 0 6px var(--glow)); }
}
</style>
