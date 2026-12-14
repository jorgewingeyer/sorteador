import { postJson } from '@/lib/http';
import { mostrarExito } from '@/lib/mensajes';
import sorteo from '@/routes/sorteo';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface ResetWinnersResult {
    message: string;
    ganadores_reseteados: number;
    sorteo_id: number;
    registro_id?: number;
    auditorias_anuladas?: number;
    participantes_disponibles?: number;
}

export interface ResetWinnersRequest {
    sorteoId: number;
    /** El nombre del sorteo, escrito por el operador para confirmar. */
    confirmacion: string;
    motivo: string;
}

interface UseResetWinnersReturn {
    isResetting: boolean;
    error: string | null;
    success: ResetWinnersResult | null;
    resetWinners: (pedido: ResetWinnersRequest) => Promise<boolean>;
    clearError: () => void;
}

/** Resetea los ganadores de un sorteo y muestra el resultado; el servidor registra quién lo hizo y por qué. */
export function useResetWinners(): UseResetWinnersReturn {
    const [isResetting, setIsResetting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [success, setSuccess] = useState<ResetWinnersResult | null>(null);

    const resetWinners = async ({
        sorteoId,
        confirmacion,
        motivo,
    }: ResetWinnersRequest): Promise<boolean> => {
        setIsResetting(true);
        setError(null);
        setSuccess(null);

        try {
            const data = await postJson<ResetWinnersResult>(
                sorteo.resetear.url(),
                { sorteo_id: sorteoId, confirmacion, motivo },
                'No se pudieron resetear los ganadores.',
            );
            setSuccess(data);
            mostrarExito(data.message);
            router.reload();
            return true;
        } catch (err: unknown) {
            setError(
                err instanceof Error
                    ? err.message
                    : 'No se pudieron resetear los ganadores.',
            );
            return false;
        } finally {
            setIsResetting(false);
        }
    };

    return {
        isResetting,
        error,
        success,
        resetWinners,
        clearError: () => setError(null),
    };
}
