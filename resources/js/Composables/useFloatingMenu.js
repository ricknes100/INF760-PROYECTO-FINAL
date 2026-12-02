import { nextTick, onBeforeUnmount, ref } from 'vue';

/**
 * Posición de un menú desplegable teletransportado al <body> con posición fija: así no lo recorta un
 * contenedor con overflow-hidden (la tabla), ni siquiera en las últimas filas. Si no cabe debajo del
 * botón se abre hacia arriba. Se reposiciona con scroll/resize mientras está abierto.
 *
 * Uso: const { position, onToggle, stopListening } = useFloatingMenu(buttonRef, optionCount, 176)
 */
export function useFloatingMenu(buttonRef, optionCount, width = 176) {
    const position = ref({ top: 0, left: 0 });
    let listening = false;

    const reposition = () => {
        const el = buttonRef.value?.$el;
        if (!el) return;
        const rect = el.getBoundingClientRect();
        const height = optionCount.value * 40 + 16;
        const fitsBelow = rect.bottom + height + 8 <= window.innerHeight;

        position.value = {
            top: fitsBelow ? rect.bottom + 4 : Math.max(8, rect.top - height - 4),
            left: Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8)),
        };
    };

    const startListening = () => {
        if (listening) return;
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);
        listening = true;
    };

    const stopListening = () => {
        if (!listening) return;
        window.removeEventListener('scroll', reposition, true);
        window.removeEventListener('resize', reposition);
        listening = false;
    };

    const onToggle = async () => {
        reposition();
        startListening();
        await nextTick();
        reposition();
    };

    onBeforeUnmount(stopListening);

    return { position, onToggle, stopListening };
}
