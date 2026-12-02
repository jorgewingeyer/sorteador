import { useEffect, useState } from 'react';
import { postJson } from '@/lib/http';
import type { WinnerResult } from '@/pages/welcome/types';
import { broadcastDrawLock, readDrawLock, subscribeToDrawLock, type DrawLock } from '@/pages/welcome/utils/draw-sync';
import apiSorteo from '@/routes/api/sorteo';

interface TurnResponse {
    turno: string;
    segundos: number;
}

interface UseDrawTurnReturn {
    /** Hay un sorteo en curso de esta instancia, en esta u otra pestaña. */
    isLocked: boolean;
    /** Toma el turno en el servidor. Falla si hay otro sorteo en curso, aunque sea en otra computadora. */
    takeTurn: () => Promise<string>;
    /** Realiza el sorteo con el turno tomado. Si falla, el turno queda libre. */
    draw: (turno: string) => Promise<WinnerResult>;
}

/**
 * Bloqueo del sorteo mientras se está realizando.
 * El servidor es quien lo garantiza; el estado local solo apaga los botones.
 */
export function useDrawTurn(instanciaSorteoId?: number | null): UseDrawTurnReturn {
    const [lock, setLock] = useState<DrawLock | null>(readDrawLock);

    useEffect(() => subscribeToDrawLock(setLock), []);

    useEffect(() => {
        if (!lock) return;

        const timeout = setTimeout(() => setLock(null), Math.max(lock.until - Date.now(), 0));
        return () => clearTimeout(timeout);
    }, [lock]);

    const changeLock = (next: DrawLock | null) => {
        setLock(next);
        broadcastDrawLock(next);
    };

    const takeTurn = async (): Promise<string> => {
        if (!instanciaSorteoId) throw new Error('No hay sorteo activo disponible.');

        const { turno, segundos } = await postJson<TurnResponse>(
            apiSorteo.iniciar.url(),
            { instancia_sorteo_id: instanciaSorteoId },
            'No se pudo iniciar el sorteo.',
        );
        changeLock({ instanciaSorteoId, until: Date.now() + segundos * 1000 });

        return turno;
    };

    const draw = async (turno: string): Promise<WinnerResult> => {
        try {
            return await postJson<WinnerResult>(
                apiSorteo.realizar.url(),
                { instancia_sorteo_id: instanciaSorteoId, turno },
                'Error al realizar el sorteo.',
            );
        } catch (error) {
            changeLock(null);
            throw error;
        }
    };

    return { isLocked: lock !== null && lock.instanciaSorteoId === instanciaSorteoId, takeTurn, draw };
}
