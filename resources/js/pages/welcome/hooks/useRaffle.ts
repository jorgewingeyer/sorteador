import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { WinnerResult } from '../types';
import { playCountdownSound, stopCountdownAudio } from '../utils/sounds';
import { useDrawTurn } from '@/hooks/useDrawTurn';

interface UseRaffleReturn {
    isDrawing: boolean;
    isLocked: boolean;
    winner: WinnerResult | null;
    showConfetti: boolean;
    countdown: number | null;
    handleDraw: () => Promise<void>;
    handleDrawWithResult: (result: WinnerResult) => Promise<void>;
    resetRaffle: () => void;
}

const sleep = (ms: number) => new Promise<void>(resolve => setTimeout(resolve, ms));

/**
 * Custom hook para manejar la lógica del sorteo.
 * El turno se toma antes de la cuenta regresiva: si hay otro sorteo en curso no se cuenta en falso.
 * El ganador se sortea al terminar el conteo.
 */
export function useRaffle(instanciaSorteoId?: number | null): UseRaffleReturn {
    const [isDrawing, setIsDrawing] = useState(false);
    const [winner, setWinner] = useState<WinnerResult | null>(null);
    const [showConfetti, setShowConfetti] = useState(false);
    const [countdown, setCountdown] = useState<number | null>(null);
    const isBusy = useRef(false);
    const { isLocked, takeTurn, draw } = useDrawTurn(instanciaSorteoId);

    const resetRaffle = () => {
        setWinner(null);
        setShowConfetti(false);
    };

    const showError = (error: unknown) => {
        console.error('Error:', error);
        alert(error instanceof Error ? error.message : 'Hubo un error al realizar el sorteo. Por favor, intenta de nuevo.');
    };

    /** Ignora el pedido si ya hay un sorteo corriendo en esta pantalla, incluso antes de que se apague el botón. */
    const exclusively = async (task: () => Promise<void>) => {
        if (isBusy.current) return;

        isBusy.current = true;
        try {
            await task();
        } finally {
            isBusy.current = false;
        }
    };

    const runDrawAnimation = async (resolveWinner: () => Promise<WinnerResult>) => {
        setIsDrawing(true);
        setWinner(null);
        setShowConfetti(false);

        try {
            // Cuenta regresiva: 3 → 2 → 1 → 0 (¡YA!)
            for (let i = 3; i >= 0; i--) {
                setCountdown(i);
                playCountdownSound(i);
                await sleep(i === 0 ? 700 : 1000);
            }
            setCountdown(null);

            const result = await resolveWinner();

            setWinner(result);
            setShowConfetti(true);

            setTimeout(() => setShowConfetti(false), 6000);

            // La instancia pudo haber terminado: al cerrar el ganador ya se muestra la siguiente
            router.reload();
        } catch (error) {
            stopCountdownAudio();
            setCountdown(null);
            showError(error);
        } finally {
            setIsDrawing(false);
            setCountdown(null);
        }
    };

    const handleDraw = async () => {
        if (!instanciaSorteoId) {
            alert('No hay sorteo activo disponible.');
            return;
        }

        await exclusively(async () => {
            try {
                const turno = await takeTurn();
                await runDrawAnimation(() => draw(turno));
            } catch (error) {
                showError(error);
            }
        });
    };

    const handleDrawWithResult = async (result: WinnerResult) => {
        await exclusively(() => runDrawAnimation(async () => result));
    };

    return {
        isDrawing,
        isLocked,
        winner,
        showConfetti,
        countdown,
        handleDraw,
        handleDrawWithResult,
        resetRaffle,
    };
}
