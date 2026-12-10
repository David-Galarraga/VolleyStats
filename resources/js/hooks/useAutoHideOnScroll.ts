import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

type UseAutoHideOnScrollOptions = {
    /** Distancia desde el tope en la que el navbar siempre se muestra. */
    topOffset?: number;
    /** Desplazamiento acumulado hacia abajo necesario para ocultarlo. */
    hideThreshold?: number;
    /** Desplazamiento acumulado hacia arriba necesario para mostrarlo. */
    showThreshold?: number;
    /** Fuerza el navbar visible (por ejemplo, mientras un menú está abierto). */
    disabled?: boolean;
};

/**
 * Oculta un navbar sticky al scrollear hacia abajo y lo vuelve a mostrar ante
 * cualquier scroll hacia arriba, sin importar la posición de la página.
 */
export default function useAutoHideOnScroll({
    topOffset = 72,
    hideThreshold = 8,
    showThreshold = 2,
    disabled = false,
}: UseAutoHideOnScrollOptions = {}) {
    const { url } = usePage();
    const [hidden, setHidden] = useState(false);
    const lastY = useRef(0);
    const accumulated = useRef(0);
    const frame = useRef<number | null>(null);

    const show = useCallback(() => {
        accumulated.current = 0;
        setHidden(false);
    }, []);

    // Al navegar con Inertia, el navbar debe empezar visible en la nueva página.
    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }

        lastY.current = Math.max(0, window.scrollY);
        accumulated.current = 0;
        setHidden(false);
    }, [url]);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }

        lastY.current = Math.max(0, window.scrollY);
        accumulated.current = 0;

        if (disabled) {
            setHidden(false);
            return;
        }

        const update = () => {
            const y = Math.max(0, window.scrollY);
            const delta = y - lastY.current;
            lastY.current = y;

            if (y <= topOffset) {
                accumulated.current = 0;
                setHidden(false);
                return;
            }

            accumulated.current += delta;

            if (accumulated.current > hideThreshold) {
                accumulated.current = 0;
                setHidden(true);
            } else if (accumulated.current < -showThreshold) {
                accumulated.current = 0;
                setHidden(false);
            }
        };

        const onScroll = () => {
            if (frame.current !== null) {
                return;
            }

            frame.current = window.requestAnimationFrame(() => {
                frame.current = null;
                update();
            });
        };

        window.addEventListener('scroll', onScroll, { passive: true });

        return () => {
            window.removeEventListener('scroll', onScroll);

            if (frame.current !== null) {
                window.cancelAnimationFrame(frame.current);
                frame.current = null;
            }
        };
    }, [disabled, hideThreshold, showThreshold, topOffset]);

    return { hidden, show };
}
