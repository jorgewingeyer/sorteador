import { useEffect, useRef, useState } from 'react';
import type { FasePantalla } from '../disenos/cambio';
import type { WinnerResult } from '../types';
import { correrCuenta, sleep } from '../utils/countdown';
import type { Presentador } from './useRaffle';

export type Muestra = 'corto' | 'largo' | 'texto';

/** Cifras de cada muestra: definen cuántas esferas o lamparitas prepara la escena. */
export const CIFRAS_DE_MUESTRA: Record<Muestra, number> = {
    corto: 5,
    largo: 18,
    texto: 7,
};

/**
 * Número de muestra para ensayar un diseño. No es el generador del sistema y nunca
 * se usa para sortear: alcanza con que cambie de un ensayo a otro.
 */
function cartonDeMuestra(muestra: Muestra): string {
    if (muestra === 'texto') return 'AB-4821';

    return Array.from({ length: CIFRAS_DE_MUESTRA[muestra] }, () =>
        Math.floor(Math.random() * 10),
    ).join('');
}

/**
 * Sorteo de muestra para la vista previa: el mismo recorrido que la pantalla real
 * (cuenta, espera y revelación) sin llamar al servidor ni tocar la pantalla al aire.
 * Con `fallar`, el resultado no llega y la pantalla vuelve al inicio.
 */
export function useSorteoDeMuestra(
    presentador: Presentador,
    muestra: Muestra,
    fallar: boolean,
) {
    const [isDrawing, setIsDrawing] = useState(false);
    const [winner, setWinner] = useState<WinnerResult | null>(null);
    const [showConfetti, setShowConfetti] = useState(false);
    const [countdown, setCountdown] = useState<number | null>(null);
    const ocupado = useRef(false);
    const vigente = useRef({ presentador, muestra, fallar });

    useEffect(() => {
        vigente.current = { presentador, muestra, fallar };
    });

    const handleDraw = async () => {
        if (ocupado.current) return;

        ocupado.current = true;
        setIsDrawing(true);
        setWinner(null);
        setShowConfetti(false);

        try {
            vigente.current.presentador.antesDeSortear();
            await correrCuenta((valor) => {
                setCountdown(valor);
                vigente.current.presentador.pasoDeCuenta(valor);
            });

            if (vigente.current.fallar) {
                await sleep(2000);
                throw new Error('El sorteo de muestra no se realizó.');
            }

            await sleep(600 + Math.random() * 600);
            const resultado: WinnerResult = {
                carton_number: cartonDeMuestra(vigente.current.muestra),
                premio: 'Premio de muestra',
                posicion_sorteo: 1,
                total_ganadores: 1,
                timestamp: new Date().toISOString(),
            };
            setCountdown(null);
            await vigente.current.presentador.revelar(resultado);
            setWinner(resultado);
            setShowConfetti(true);
            setTimeout(() => setShowConfetti(false), 6000);
        } catch {
            vigente.current.presentador.cancelar();
        } finally {
            setIsDrawing(false);
            setCountdown(null);
            ocupado.current = false;
        }
    };

    const resetRaffle = () => {
        setWinner(null);
        setShowConfetti(false);
    };

    const fase: FasePantalla = isDrawing
        ? 'sorteando'
        : winner
          ? 'ganador'
          : 'inicio';

    return {
        isDrawing,
        winner,
        showConfetti,
        countdown,
        fase,
        handleDraw,
        resetRaffle,
    };
}
