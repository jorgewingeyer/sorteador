import type { LiveDraw } from '@/hooks/useScreenState';
import { postJson } from '@/lib/http';
import type { WinnerResult } from '@/pages/welcome/types';
import { nudgeScreens } from '@/pages/welcome/utils/draw-sync';
import apiSorteo from '@/routes/api/sorteo';
import { useEffect, useState } from 'react';

interface Turn {
    turno: string;
    id: string;
    segundos: number;
}

interface DrawLock {
    id: string;
    until: number;
}

/**
 * Cuánto se mantiene el bloqueo de un sorteo que pasó la cuenta regresiva sin resultado: el servidor
 * conserva el turno mientras lo realiza (puede tardar más que la cuenta) y, si el sorteo no se realizó,
 * lo informa como cancelado. Pasado este tiempo, el botón se vuelve a habilitar y decide el servidor.
 */
export const MAX_DRAW_MS = 60_000;

/** Hasta cuándo bloquear según lo que informa el servidor: con ganador, hasta el fin de la cuenta; sin él, más. */
export function lockWindowMs(
    live: Pick<LiveDraw, 'segundos' | 'ganador'>,
): number {
    return live.ganador
        ? live.segundos * 1000
        : Math.max(live.segundos * 1000, MAX_DRAW_MS);
}

interface UseDrawTurnReturn {
    /** Hay un sorteo en curso, iniciado en esta u otra computadora. */
    isLocked: boolean;
    /** Actualiza el bloqueo con lo que informa el servidor. */
    applyLive: (live: LiveDraw | null) => void;
    /** Toma el turno en el servidor, que avisa a las pantallas. Falla si no se puede sortear ahora. */
    takeTurn: () => Promise<Turn>;
    /** Realiza el sorteo con el turno tomado. Si falla, el turno queda libre. */
    draw: (turno: string) => Promise<WinnerResult>;
}

/**
 * Bloqueo del sorteo mientras se está realizando.
 * El servidor es quien lo garantiza; el estado local solo apaga los botones.
 */
export function useDrawTurn(
    instanciaSorteoId?: number | null,
): UseDrawTurnReturn {
    const [lock, setLock] = useState<DrawLock | null>(null);

    useEffect(() => {
        if (!lock) return;

        const timeout = setTimeout(
            () => setLock(null),
            Math.max(lock.until - Date.now(), 0),
        );
        return () => clearTimeout(timeout);
    }, [lock]);

    const applyLive = (live: LiveDraw | null) => {
        if (!live) return;

        if (live.cancelado) {
            setLock((current) => (current?.id === live.id ? null : current));
            return;
        }

        const remaining = lockWindowMs(live) - live.transcurrido_ms;

        if (remaining <= 0) {
            setLock((current) => (current?.id === live.id ? null : current));
            return;
        }

        const until = Date.now() + remaining;
        // Se recalcula cuando cambia el plazo (llegó el ganador); una consulta más no mueve el bloqueo
        setLock((current) =>
            current?.id === live.id && Math.abs(current.until - until) < 2000
                ? current
                : { id: live.id, until },
        );
    };

    const takeTurn = async (): Promise<Turn> => {
        if (!instanciaSorteoId)
            throw new Error('No hay sorteo activo disponible.');

        const turn = await postJson<Turn>(
            apiSorteo.iniciar.url(),
            { instancia_sorteo_id: instanciaSorteoId },
            'No se pudo iniciar el sorteo.',
        );
        setLock({
            id: turn.id,
            until: Date.now() + Math.max(turn.segundos * 1000, MAX_DRAW_MS),
        });
        nudgeScreens();

        return turn;
    };

    const draw = async (turno: string): Promise<WinnerResult> => {
        try {
            return await postJson<WinnerResult>(
                apiSorteo.realizar.url(),
                { instancia_sorteo_id: instanciaSorteoId, turno },
                'Error al realizar el sorteo.',
            );
        } catch (error) {
            setLock(null);
            throw error;
        } finally {
            nudgeScreens();
        }
    };

    return { isLocked: lock !== null, applyLive, takeTurn, draw };
}
