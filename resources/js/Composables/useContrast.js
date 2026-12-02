// Texto blanco o negro según la luminosidad del color de fondo (luminancia relativa WCAG).
export function textOn(hex) {
    let h = String(hex ?? '').replace('#', '');
    if (h.length === 3) h = [...h].map(c => c + c).join('');
    if (!/^[0-9a-fA-F]{6}$/.test(h)) h = '0ea5e9';

    const lin = (c) => {
        const v = c / 255;
        return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    };
    const l = 0.2126 * lin(parseInt(h.slice(0, 2), 16))
        + 0.7152 * lin(parseInt(h.slice(2, 4), 16))
        + 0.0722 * lin(parseInt(h.slice(4, 6), 16));

    return 1.05 / (l + 0.05) >= (l + 0.05) / 0.05 ? '#ffffff' : '#000000';
}
