import { cn } from '@/lib/utils';
import type { RefObject } from 'react';
import type { ControlesDelSorteo } from '../components/PantallaDelSorteo';
import type { WinnerResult } from '../types';
import { textosDelGanador } from '../utils/textos-modalidad';
import type { Tema } from './catalogo';
import './escenario-festivo.css';

interface EscenarioFestivoProps {
    tema: Tema;
    raizRef: RefObject<HTMLDivElement | null>;
    sorteoNombre?: string | null;
    instanciaNombre?: string | null;
    countdown: number | null;
    winner: WinnerResult | null;
    isDrawing: boolean;
    /** Solo en la vista previa: la pantalla al aire no muestra ningún botón. */
    controles?: ControlesDelSorteo;
}

/**
 * Pantalla de un diseño festivo: la escena animada y, encima, lo común a todos
 * (logos, nombres, cuenta y datos del ganador). El número ganador lo dibuja la escena.
 */
export function EscenarioFestivo({
    tema,
    raizRef,
    sorteoNombre,
    instanciaNombre,
    countdown,
    winner,
    isDrawing,
    controles,
}: EscenarioFestivoProps) {
    const enReposo = !isDrawing && countdown === null && !winner;
    const clases = cn(
        'escenario-festivo',
        !enReposo && 'drawing',
        winner && 'done',
    );

    return (
        <div className={clases} data-theme={tema}>
            <div className="scene" ref={raizRef} />

            <div className={cn('hud', !enReposo && 'compact')}>
                <div className="logos">
                    <img
                        src="/storage/Gobierno-del-Chaco.png"
                        alt="Gobierno del Chaco"
                    />
                    <span className="sep" />
                    <img
                        className="lot"
                        src="/storage/logoLoteria.png"
                        alt="Lotería Chaqueña"
                    />
                </div>
                <h1 className="title">{sorteoNombre || 'Sorteo Oficial'}</h1>
                <h2 className="subtitle">
                    {instanciaNombre || 'Lotería Chaqueña'}
                </h2>
                {controles && (
                    <button
                        className="draw-btn"
                        type="button"
                        onClick={controles.onDraw}
                        disabled={isDrawing}
                    >
                        {isDrawing ? 'SORTEANDO...' : 'REALIZAR SORTEO'}
                    </button>
                )}
            </div>

            {countdown !== null && (
                <div className="cd" aria-live="assertive">
                    <div className="cd-in" key={countdown}>
                        <span className={cn('cd-num', countdown === 0 && 'go')}>
                            {countdown === 0 ? '¡YA!' : countdown}
                        </span>
                        <span className="cd-sub">
                            {countdown === 0
                                ? 'Sorteo en curso'
                                : 'Preparando sorteo'}
                        </span>
                    </div>
                </div>
            )}

            {winner && (
                <div className="win" aria-live="polite">
                    <div className="win-label">
                        {textosDelGanador(winner.modalidad).titulo}
                        <span className="sr-only">
                            {' '}
                            {winner.carton_number}
                            {winner.punto_venta
                                ? `, ${winner.punto_venta}`
                                : ''}
                            {winner.localidad ? `, ${winner.localidad}` : ''}
                        </span>
                    </div>
                    <div className="win-prize">
                        <span>
                            {winner.premio}
                            <small>· {winner.posicion_sorteo}º premio</small>
                        </span>
                    </div>
                    {winner.localidad && (
                        <div className="win-localidad">
                            <span>{winner.localidad}</span>
                        </div>
                    )}
                    <div
                        className={cn(
                            'win-date',
                            winner.punto_venta && 'win-punto-venta',
                        )}
                    >
                        <span>
                            {winner.punto_venta
                                ? `${winner.punto_venta} · `
                                : ''}
                            {new Date(winner.timestamp).toLocaleDateString(
                                'es-AR',
                                {
                                    day: '2-digit',
                                    month: 'long',
                                    year: 'numeric',
                                },
                            )}
                        </span>
                    </div>
                    {winner.total_ganadores > 1 &&
                        winner.modalidad !== 'poceada' && (
                            <div className="win-shared">
                                <span>
                                    {winner.total_ganadores} personas comparten
                                    este{' '}
                                    {textosDelGanador(winner.modalidad).palabra}
                                </span>
                            </div>
                        )}
                </div>
            )}

            {controles && (
                <button
                    className="stage-new"
                    type="button"
                    onClick={controles.onClose}
                >
                    ✕ Nuevo sorteo
                </button>
            )}
        </div>
    );
}
