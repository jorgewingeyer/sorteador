import { Button } from '@/components/ui/button';
import type { AvanceDePremios } from '@/types/sorteo';

interface SorteoActualProps {
    avance: AvanceDePremios;
    isFinalizada: boolean;
    isLocked: boolean;
    disabled: boolean;
    /** Por qué todavía no se puede sortear. */
    motivo: string | null;
    onExecute: () => void;
}

/** Qué premio se sortea ahora y el botón para hacerlo. */
export default function SorteoActual({
    avance,
    isFinalizada,
    isLocked,
    disabled,
    motivo,
    onExecute,
}: SorteoActualProps) {
    const { actual, siguiente, sorteados, total } = avance;
    const porcentaje = total > 0 ? Math.round((sorteados / total) * 100) : 0;
    const premiosSorteados = `${sorteados} de ${total} ${total === 1 ? 'premio sorteado' : 'premios sorteados'}`;

    return (
        <section
            aria-label="Sorteo"
            className="flex flex-col gap-5 rounded-xl border bg-muted/40 p-5 sm:p-7"
        >
            <div className="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                <div className="min-w-0 space-y-1">
                    {isFinalizada ? (
                        <>
                            <p className="text-sm text-muted-foreground">
                                Instancia finalizada
                            </p>
                            <p className="text-2xl font-bold sm:text-3xl">
                                Se sortearon todos los premios
                            </p>
                        </>
                    ) : actual ? (
                        <>
                            <p className="text-sm text-muted-foreground">
                                Se sortea ahora
                            </p>
                            <p className="text-2xl leading-tight font-bold break-words sm:text-3xl">
                                {actual.posicion}.º {actual.nombre}
                            </p>
                            <p className="text-muted-foreground">
                                {actual.quedan === 1 ? 'Queda' : 'Quedan'}{' '}
                                {actual.quedan} de {actual.cantidad}.
                                {siguiente &&
                                    ` Después sigue el ${siguiente.posicion}.º, ${siguiente.nombre}.`}
                            </p>
                        </>
                    ) : (
                        <p className="text-2xl font-bold">
                            No hay premios para sortear
                        </p>
                    )}
                </div>

                {!isFinalizada && (
                    <Button
                        className="h-16 w-full text-lg font-bold md:h-20 md:w-72 md:text-xl"
                        disabled={disabled}
                        onClick={onExecute}
                    >
                        {isLocked ? 'Sorteo en curso…' : 'Ejecutar Sorteo'}
                    </Button>
                )}
            </div>

            {motivo && !isFinalizada && (
                <p className="text-sm text-amber-700 dark:text-amber-300">
                    {motivo}
                </p>
            )}

            {total > 0 && (
                <div className="space-y-2">
                    <div
                        role="progressbar"
                        aria-label="Premios sorteados"
                        aria-valuenow={sorteados}
                        aria-valuemin={0}
                        aria-valuemax={total}
                        className="h-2 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            className="h-full bg-green-600 transition-all dark:bg-green-400"
                            style={{ width: `${porcentaje}%` }}
                        />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {premiosSorteados}
                    </p>
                </div>
            )}
        </section>
    );
}
