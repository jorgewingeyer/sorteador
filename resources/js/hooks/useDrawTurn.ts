import { useEffect, useState } from 'react';
import type { LiveDraw } from '@/hooks/useScreenState';
import { postJson } from '@/lib/http';
import type { WinnerResult } from '@/pages/welcome/types';
import { nudgeScreens } from '@/pages/welcome/utils/draw-sync';
import apiSorteo from '@/routes/api/sorteo';

interface Turn {
    turno: string;
    id: string;
    segundos: number;
}

interface DrawLock {
    id: string;
    until: number;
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
export function useDrawTurn(instanciaSorteoId?: number | null): UseDrawTurnReturn {
    const [lock, setLock] = useState<DrawLock | null>(null);

    useEffect(() => {
        if (!lock) return;

        const timeout = setTimeout(() => setLock(null), Math.max(lock.until - Date.now(), 0));
        return () => clearTimeout(timeout);
    }, [lock]);

    const applyLive = (live: LiveDraw | null) => {
        if (!live) return;

        if (live.cancelado) {
            setLock((current) => (current?.id === live.id ? null : current));
            return;
        }

        const remaining = live.segundos * 1000 - live.transcurrido_ms;
        if (remaining > 0) {
            setLock((current) => (current?.id === live.id ? current : { id: live.id, until: Date.now() + remaining }));
        }
    };

    const takeTurn = async (): Promise<Turn> => {
        if (!instanciaSorteoId) throw new Error('No hay sorteo activo disponible.');

        const turn = await postJson<Turn>(
            apiSorteo.iniciar.url(),
            { instancia_sorteo_id: instanciaSorteoId },
            'No se pudo iniciar el sorteo.',
        );
        setLock({ id: turn.id, until: Date.now() + turn.segundos * 1000 });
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
