// Utilidades comunes de los gráficos: ancho responsivo, tooltip y etiquetas.
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import './theme.css';

/** Ancho real del contenedor (ResizeObserver). */
export function useWidth(initial = 300) {
    const el = ref(null);
    const width = ref(initial);
    let observer = null;

    const observe = (node) => {
        observer?.disconnect();
        if (!node) return;
        observer = new ResizeObserver(([entry]) => {
            width.value = Math.max(80, Math.floor(entry.contentRect.width));
        });
        observer.observe(node);
    };

    onMounted(() => observe(el.value));
    watch(el, observe);
    onBeforeUnmount(() => observer?.disconnect());

    return { el, width };
}

/** Estado del tooltip. `show` recibe el elemento marcado para colocarlo encima, dentro del contenedor. */
export function useChartTooltip() {
    const tooltip = ref(null);   // { x, y, width, title, rows }

    const show = (event, container, title, rows) => {
        if (!container) return;
        const box = container.getBoundingClientRect();
        const target = event.currentTarget.getBoundingClientRect();
        // El mouse manda; con teclado se usa el centro de la marca.
        const x = event.clientX ? event.clientX - box.left : target.left - box.left + target.width / 2;
        const y = event.clientY ? event.clientY - box.top : target.top - box.top;
        tooltip.value = { x, y, width: box.width, title, rows };
        owner = container;
    };
    const hide = () => (tooltip.value = null);

    let owner = null;
    const outside = (event) => { if (owner && !owner.contains(event.target)) hide(); };
    onMounted(() => document.addEventListener('pointerdown', outside));
    onBeforeUnmount(() => document.removeEventListener('pointerdown', outside));

    return { tooltip, show, hide };
}

/** Flechas mueven el foco entre las marcas de un mismo gráfico; Esc oculta el tooltip. */
export function moveFocus(event, hide) {
    if (event.key === 'Escape') return hide();
    const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
    if (!step) return;
    event.preventDefault();
    const marks = [...event.currentTarget.closest('[data-chart]').querySelectorAll('[data-mark]')];
    marks[marks.indexOf(event.currentTarget) + step]?.focus();
}

const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

export const monthLabel = (month) => MONTHS[Number(month.slice(5, 7)) - 1];
export const monthLong = (month) => `${monthLabel(month)} ${month.slice(0, 4)}`;
export const dayLabel = (date) => `${date.slice(8, 10)}/${date.slice(5, 7)}`;

/** 1200 -> "1.2k". */
export const short = (value) => (value >= 1000 ? `${Math.round(value / 100) / 10}k` : String(Math.round(value * 10) / 10));
