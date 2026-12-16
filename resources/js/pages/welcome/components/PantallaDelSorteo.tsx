import type { RefObject } from 'react';
import type { ModuloDeEscena } from '../disenos/catalogo';
import { temaDe } from '../disenos/catalogo';
import { EscenarioFestivo } from '../disenos/EscenarioFestivo';
import type { WinnerResult } from '../types';
import type { Modalidad } from '../utils/textos-modalidad';
import { Confetti } from './Confetti';
import { CountdownOverlay } from './CountdownOverlay';
import { DrawButton } from './DrawButton';
import { Footer } from './Footer';
import { InfoCard } from './InfoCard';
import { LotteryTitle } from './LotteryTitle';
import { WinnerCard } from './WinnerCard';

interface PantallaDelSorteoProps {
    /** Escena del diseño activo; `null` muestra el Clásico. */
    modulo: ModuloDeEscena | null;
    raizRef: RefObject<HTMLDivElement | null>;
    sorteoNombre?: string | null;
    modalidad?: Modalidad;
    instanciaNombre?: string | null;
    countdown: number | null;
    winner: WinnerResult | null;
    showConfetti: boolean;
    isDrawing: boolean;
    /** Solo en la vista previa. La pantalla al aire no muestra ningún botón: se sortea desde el panel. */
    controles?: ControlesDelSorteo;
}

/** Botones para realizar un sorteo y para cerrar al ganador. */
export interface ControlesDelSorteo {
    onDraw: () => void;
    onClose: () => void;
}

/** Lo que se ve en la pantalla del sorteo: el Clásico de siempre o el escenario de un diseño festivo. */
export function PantallaDelSorteo({
    modulo,
    raizRef,
    sorteoNombre,
    modalidad,
    instanciaNombre,
    countdown,
    winner,
    showConfetti,
    isDrawing,
    controles,
}: PantallaDelSorteoProps) {
    if (modulo) {
        return (
            <EscenarioFestivo
                tema={temaDe(modulo)}
                raizRef={raizRef}
                sorteoNombre={sorteoNombre}
                instanciaNombre={instanciaNombre}
                countdown={countdown}
                winner={winner}
                isDrawing={isDrawing}
                controles={controles}
            />
        );
    }

    return (
        <>
            {/* Confetti por encima de todo, incluyendo WinnerCard */}
            <Confetti show={showConfetti} />

            {/* Cuenta regresiva: cubre la pantalla antes del sorteo */}
            <CountdownOverlay value={countdown} />

            {/* Contenido principal — oculto cuando hay ganador para no filtrarse bajo WinnerCard */}
            {!winner && (
                <main className="relative z-0 flex flex-1 flex-col items-center justify-center px-8 py-4">
                    <LotteryTitle
                        title={sorteoNombre}
                        subtitle={instanciaNombre}
                    />
                    {controles && (
                        <DrawButton
                            onClick={controles.onDraw}
                            isDrawing={isDrawing || countdown !== null}
                        />
                    )}
                    {!isDrawing && <InfoCard modalidad={modalidad} />}
                </main>
            )}

            {/* Footer */}
            <Footer />

            {/* WinnerCard: pantalla completa sobre todo el contenido */}
            {winner && (
                <WinnerCard winner={winner} onClose={controles?.onClose} />
            )}
        </>
    );
}
