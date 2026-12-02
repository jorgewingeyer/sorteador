import { useState } from 'react';
import { router } from '@inertiajs/react';
import { postJson } from '@/lib/http';
import sorteo from '@/routes/sorteo';

interface ResetWinnersResult {
    message: string;
    ganadores_reseteados: number;
    sorteo_id: number | null;
    participantes_disponibles: number;
}

interface UseResetWinnersReturn {
    isResetting: boolean;
    error: string | null;
    success: ResetWinnersResult | null;
    resetWinners: (sorteoId: number | null) => Promise<boolean>;
}

export function useResetWinners(): UseResetWinnersReturn {
    const [isResetting, setIsResetting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [success, setSuccess] = useState<ResetWinnersResult | null>(null);

    const resetWinners = async (sorteoId: number | null): Promise<boolean> => {
        setIsResetting(true);
        setError(null);
        setSuccess(null);

        try {
            const data = await postJson<ResetWinnersResult>(
                sorteo.resetear.url(),
                { sorteo_id: sorteoId },
                'Error al resetear los ganadores.',
            );
            setSuccess(data);
            router.reload();
            return true;
        } catch (err: unknown) {
            setError(err instanceof Error ? err.message : 'Hubo un error al resetear los ganadores.');
            return false;
        } finally {
            setIsResetting(false);
        }
    };

    return { isResetting, error, success, resetWinners };
}
