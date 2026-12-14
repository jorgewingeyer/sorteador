import type { WinnerResult } from '@/pages/welcome/types';
import { onScreenNudge } from '@/pages/welcome/utils/draw-sync';
import { pantalla } from '@/routes/api';
import { useEffect, useRef } from 'react';

/** Sorteo en curso o recién realizado, tal como lo ven todas las pantallas. */
export interface LiveDraw {
    id: string;
    instancia_sorteo_id: number;
    /** La instancia que se sortea, que puede no ser la que la pantalla muestra en el inicio. */
    instancia_nombre: string | null;
    transcurrido_ms: number;
    /** Duración del turno: mientras no se cumpla, nadie más puede sortear. */
    segundos: number;
    ganador: WinnerResult | null;
    cancelado: boolean;
}

export interface ScreenState {
    sorteo: {
        id: number;
        nombre: string;
        modalidad?: 'padron' | 'poceada';
    } | null;
    instancia: { id: number; nombre: string } | null;
    en_vivo: LiveDraw | null;
    /** Diseño de la pantalla y si tiene sonido: se aplican sin recargar la página. */
    pantalla?: { diseno: string; sonido: boolean };
}

const POLL_MS = 1000;

/**
 * Consulta cada segundo al servidor qué se está sorteando. Funciona entre computadoras,
 * navegadores y direcciones distintas.
 */
export function useScreenState(onState: (state: ScreenState) => void): void {
    const latestHandler = useRef(onState);

    useEffect(() => {
        latestHandler.current = onState;
    });

    useEffect(() => {
        let isActive = true;
        let isFetching = false;

        const poll = async () => {
            if (isFetching) return;

            isFetching = true;
            try {
                const response = await fetch(pantalla.url(), {
                    headers: { Accept: 'application/json' },
                    credentials: 'omit',
                    cache: 'no-store',
                });

                if (response.ok && isActive) {
                    latestHandler.current(
                        (await response.json()) as ScreenState,
                    );
                }
            } catch {
                // Sin conexión: se vuelve a intentar en la próxima consulta
            } finally {
                isFetching = false;
            }
        };

        // El navegador frena los temporizadores de una pestaña oculta: al volver a verla se consulta enseguida
        const onVisible = () => {
            if (document.visibilityState === 'visible') void poll();
        };

        void poll();
        const interval = setInterval(() => void poll(), POLL_MS);
        const stopNudges = onScreenNudge(() => void poll());
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            isActive = false;
            clearInterval(interval);
            stopNudges();
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, []);
}
