import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { useDrawTurn } from '@/hooks/useDrawTurn';
import { useScreenState, type LiveDraw, type ScreenState } from '@/hooks/useScreenState';
import type { FasePantalla } from '../disenos/cambio';
import { normalizarDiseno, type DisenoId } from '../disenos/catalogo';
import type { WinnerResult } from '../types';
import { correrCuenta, sleep } from '../utils/countdown';
import type { Modalidad } from '../utils/textos-modalidad';

/**
 * Parte visual del sorteo: el diseño activo. El flujo le avisa cada momento y espera
 * a que termine la revelación antes de mostrar al ganador.
 */
export interface Presentador {
    antesDeSortear(): void;
    pasoDeCuenta(valor: number): void;
    revelar(resultado: WinnerResult): Promise<void>;
    /** El sorteo no se realizó: vuelve al inicio sin mostrar ningún número. */
    cancelar(): void;
}

/** Diseño y sonido que manda el servidor en cada consulta. */
export interface PantallaRecibida {
    diseno: DisenoId;
    sonido: boolean;
}

interface UseRaffleProps {
    instanciaSorteoId?: number | null;
    sorteoNombre?: string | null;
    instanciaNombre?: string | null;
    presentador: Presentador;
}

interface UseRaffleReturn {
    isDrawing: boolean;
    isLocked: boolean;
    winner: WinnerResult | null;
    showConfetti: boolean;
    countdown: number | null;
    fase: FasePantalla;
    pantallaRecibida: PantallaRecibida | null;
    /** Modalidad del sorteo activo según la última consulta; `null` hasta recibirla. */
    modalidadRecibida: Modalidad | null;
    handleDraw: () => Promise<void>;
    resetRaffle: () => void;
}

/** Cuánto se espera el resultado de un sorteo iniciado en otro lado antes de volver al inicio. */
const RESULT_TIMEOUT_MS = 15000;

/** El turno venció: quien inició el sorteo ya no puede realizarlo. */
const isTurnOver = (draw: LiveDraw) => draw.transcurrido_ms >= draw.segundos * 1000;

/**
 * Pantalla principal del sorteo. Muestra los sorteos iniciados acá y también los que se inician
 * desde la administración, en cualquier computadora.
 *
 * El turno se toma antes de la cuenta regresiva y el ganador se sortea al terminarla.
 */
export function useRaffle({ instanciaSorteoId, sorteoNombre, instanciaNombre, presentador }: UseRaffleProps): UseRaffleReturn {
    const [isDrawing, setIsDrawing] = useState(false);
    const [winner, setWinner] = useState<WinnerResult | null>(null);
    const [showConfetti, setShowConfetti] = useState(false);
    const [countdown, setCountdown] = useState<number | null>(null);
    const [pantallaRecibida, setPantallaRecibida] = useState<PantallaRecibida | null>(null);
    const [modalidadRecibida, setModalidadRecibida] = useState<Modalidad | null>(null);
    const { isLocked, applyLive, takeTurn, draw } = useDrawTurn(instanciaSorteoId);

    // El diseño puede cambiar justo antes de la cuenta: cada paso usa el presentador vigente
    const presentadorRef = useRef(presentador);
    useEffect(() => {
        presentadorRef.current = presentador;
    });

    const isBusy = useRef(false);
    const live = useRef<LiveDraw | null>(null);
    const startedDrawId = useRef<string | null>(null);
    const shownDrawId = useRef<string | null>(null);
    const isFirstState = useRef(true);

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

    /** Lanza el error de `resolveWinner` después de dejar la pantalla en su estado inicial. */
    const runDrawAnimation = async (id: string, resolveWinner: () => Promise<WinnerResult>) => {
        startedDrawId.current = id;
        setIsDrawing(true);
        setWinner(null);
        setShowConfetti(false);

        try {
            presentadorRef.current.antesDeSortear();
            await correrCuenta((valor) => {
                setCountdown(valor);
                presentadorRef.current.pasoDeCuenta(valor);
            });

            // "¡YA!" queda en pantalla hasta tener el resultado: no se ve el inicio en el medio
            const result = await resolveWinner();
            shownDrawId.current = id;
            setCountdown(null);
            await presentadorRef.current.revelar(result);
            setWinner(result);
            setShowConfetti(true);
            setTimeout(() => setShowConfetti(false), 6000);
        } catch (error) {
            presentadorRef.current.cancelar();
            throw error;
        } finally {
            setIsDrawing(false);
            setCountdown(null);
        }
    };

    const handleDraw = () =>
        exclusively(async () => {
            try {
                const turn = await takeTurn();
                await runDrawAnimation(turn.id, () => draw(turn.turno));
            } catch (error) {
                showError(error);
            }
        });

    const waitForResult = async (id: string): Promise<WinnerResult> => {
        const deadline = Date.now() + RESULT_TIMEOUT_MS;

        while (Date.now() < deadline) {
            if (live.current?.id === id) {
                if (live.current.ganador) return live.current.ganador;
                if (live.current.cancelado || isTurnOver(live.current)) break;
            }
            await sleep(100);
        }

        throw new Error('El sorteo no se realizó.');
    };

    /** Muestra un sorteo iniciado en otro lado. Si no se realiza, vuelve al inicio sin avisos: puede estar al aire. */
    const follow = (id: string) =>
        exclusively(async () => {
            try {
                await runDrawAnimation(id, () => waitForResult(id));
            } catch (error) {
                console.error('Error:', error);
            }
        });

    useScreenState((state: ScreenState) => {
        const draw = state.en_vivo;
        const isFirst = isFirstState.current;

        isFirstState.current = false;
        live.current = draw;
        applyLive(draw);

        // Si se cambia la modalidad del sorteo activo, los textos previos al sorteo la siguen sin recargar
        if (state.sorteo?.modalidad) {
            setModalidadRecibida(state.sorteo.modalidad);
        }

        if (state.pantalla) {
            const recibida = { diseno: normalizarDiseno(state.pantalla.diseno), sonido: state.pantalla.sonido };
            setPantallaRecibida((anterior) =>
                anterior?.diseno === recibida.diseno && anterior.sonido === recibida.sonido ? anterior : recibida,
            );
        }

        if (isBusy.current) return;

        if (draw && !draw.cancelado) {
            // Al abrir la pantalla no se repite un sorteo que ya se mostró
            if (isFirst && draw.ganador) shownDrawId.current = draw.id;

            // Un ganador se muestra siempre, aunque el resultado llegue tarde
            const shouldFollow = draw.ganador
                ? draw.id !== shownDrawId.current
                : draw.id !== startedDrawId.current && !isTurnOver(draw);

            if (shouldFollow) {
                void follow(draw.id);
                return;
            }
        }

        const isOutdated =
            (state.instancia?.id ?? null) !== (instanciaSorteoId ?? null) ||
            (state.instancia?.nombre ?? null) !== (instanciaNombre ?? null) ||
            (state.sorteo?.nombre ?? null) !== (sorteoNombre ?? null);

        if (isOutdated) router.reload();
    });

    const fase: FasePantalla = isDrawing ? 'sorteando' : winner ? 'ganador' : 'inicio';

    return { isDrawing, isLocked, winner, showConfetti, countdown, fase, pantallaRecibida, modalidadRecibida, handleDraw, resetRaffle };
}
