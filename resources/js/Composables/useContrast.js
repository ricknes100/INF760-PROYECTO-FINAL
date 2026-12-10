// Luminancia relativa WCAG de un color hexadecimal.
function luminance(hex) {
    let h = String(hex ?? '').replace('#', '');
    if (h.length === 3) h = [...h].map(c => c + c).join('');
    if (!/^[0-9a-fA-F]{6}$/.test(h)) h = '0ea5e9';

    const lin = (c) => {
        const v = c / 255;
        return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    };

    return 0.2126 * lin(parseInt(h.slice(0, 2), 16))
        + 0.7152 * lin(parseInt(h.slice(2, 4), 16))
        + 0.0722 * lin(parseInt(h.slice(4, 6), 16));
}

// Texto blanco o negro según la luminosidad del color de fondo (luminancia relativa WCAG).
export function textOn(hex) {
    const l = luminance(hex);

    return 1.05 / (l + 0.05) >= (l + 0.05) / 0.05 ? '#ffffff' : '#000000';
}

/** Fondo claro: le corresponden letra y borde oscuros. */
export const isLight = (hex) => textOn(hex) === '#000000';

/** Colores de un marcador o chip del color de la línea. */
export const markerTheme = (hex) => ({ bg: hex, ink: textOn(hex), edge: isLight(hex) ? '#0f172a' : '#ffffff' });

/** El color como texto sobre blanco; si no llega a 4.5 de contraste, gris oscuro. */
export function readableOnWhite(hex) {
    const l = luminance(hex);

    return 1.05 / (l + 0.05) >= 4.5 ? hex : '#334155';
}

/** Color del halo de un marcador: ámbar, o azul si el fondo se le parece (distancia RGB < 120). */
export function glowFor(bg) {
    let h = String(bg ?? '').replace('#', '');
    if (h.length === 3) h = [...h].map(c => c + c).join('');
    const distance = Math.hypot(...[0xf5, 0x9e, 0x0b].map((v, i) => v - parseInt(h.slice(i * 2, i * 2 + 2), 16)));

    return distance < 120 ? '#2563eb' : '#f59e0b';
}
