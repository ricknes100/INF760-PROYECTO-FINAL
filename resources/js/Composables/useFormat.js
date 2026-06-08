export function useFormat() {
    function formatDate(date) {
        if (!date) return "—";
        return new Date(date).toLocaleDateString("es-BO", {
            day: "2-digit",
            month: "2-digit",
            year: "numeric",
        });
    }

    return { formatDate };
}
