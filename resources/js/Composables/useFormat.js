
export function useFormat() {
    /**
     * dd/mm/aaaa. Una fecha "AAAA-MM-DD" (o con hora, como "2026-03-10T00:00:00Z" que envía Laravel)
     * se toma como FECHA CALENDARIO: new Date("2026-03-10") se interpretaría como UTC y en
     * Bolivia (UTC-4) mostraría el día anterior.
     */
    function formatDate(date) {
        if (!date) return "—";

        const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(date));
        if (match) return `${match[3]}/${match[2]}/${match[1]}`;

        return new Date(date).toLocaleDateString("es-BO", {
            day: "2-digit",
            month: "2-digit",
            year: "numeric",
        });
    }

    /** Monto en Bs con 2 decimales. */
    function formatMoney(value) {
        return Number(value ?? 0).toLocaleString("es-BO", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    return { formatDate, formatMoney };
}
