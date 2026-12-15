import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { ArchivoPoceada } from '@/types/sorteo';
import { AlertTriangle } from 'lucide-react';
import {
    avisoDeTicketsFueraDePromocion,
    avisoDeTicketsQueNoParticipan,
    CAJA_AVISO,
    CAJA_NO_PARTICIPAN,
    consecuenciaDeDescartar,
    contar,
    dondeJuega,
    fechaDeVentaTexto,
    juegaSoloEnLaFinal,
    noParticipa,
    queHaceConfirmar,
    remedioDeDiasSinDiaria,
    ticketsFueraDePromocion,
    ticketsQueNoParticipan,
    ticketsSoloEnLaFinal,
    TONO_NO_PARTICIPAN,
    type DestinoDeTicketsTardios,
} from '../utils/archivos-poceada';
import { TONO_CLASES } from '../utils/pasos';

export type AccionSobreArchivo = 'confirmar' | 'descartar';

interface DialogoArchivoPoceadaProps {
    accion: AccionSobreArchivo | null;
    /** La versión más reciente de la carga; `null` cierra el diálogo. */
    archivo: ArchivoPoceada | null;
    enviando: boolean;
    /** Motivo con el que el servidor rechazó la acción. */
    error: string | null;
    /** Al confirmar, qué hacer con los tickets de diarias ya sorteadas; `null` mientras no se eligió. */
    destino: DestinoDeTicketsTardios | null;
    onDestino: (destino: DestinoDeTicketsTardios) => void;
    onCancelar: () => void;
    onAceptar: () => void;
}

/**
 * Pide confirmar o descartar una carga. Como un AlertDialog: espera una respuesta, no se cierra al
 * hacer clic afuera y, si el servidor rechaza la acción, queda abierto con el motivo.
 */
export default function DialogoArchivoPoceada({
    accion,
    archivo,
    enviando,
    error,
    destino,
    onDestino,
    onCancelar,
    onAceptar,
}: DialogoArchivoPoceadaProps) {
    const abierto = accion !== null && archivo !== null;
    // Con tickets de diarias ya sorteadas no se confirma hasta elegir qué hacer con ellos
    const faltaElegir =
        accion === 'confirmar' &&
        archivo !== null &&
        ticketsSoloEnLaFinal(archivo.fechas) > 0 &&
        destino === null;

    return (
        <Dialog
            open={abierto}
            onOpenChange={(sigueAbierto) => !sigueAbierto && onCancelar()}
        >
            <DialogContent
                role="alertdialog"
                onInteractOutside={(evento) => evento.preventDefault()}
                className="max-h-[95vh] overflow-y-auto"
            >
                {abierto && accion === 'confirmar' && (
                    <ConfirmarArchivo
                        archivo={archivo}
                        destino={destino}
                        enviando={enviando}
                        onDestino={onDestino}
                    />
                )}
                {abierto && accion === 'descartar' && (
                    <DescartarArchivo archivo={archivo} />
                )}

                {error && (
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={enviando}
                        onClick={onCancelar}
                    >
                        Cancelar
                    </Button>
                    {accion === 'descartar' ? (
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={enviando}
                            onClick={onAceptar}
                        >
                            {enviando ? 'Descartando...' : 'Descartar archivo'}
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            disabled={enviando || faltaElegir}
                            onClick={onAceptar}
                        >
                            {enviando ? 'Confirmando...' : 'Confirmar archivo'}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

interface ConfirmarArchivoProps {
    archivo: ArchivoPoceada;
    destino: DestinoDeTicketsTardios | null;
    enviando: boolean;
    onDestino: (destino: DestinoDeTicketsTardios) => void;
}

/**
 * Repite lo esencial del desglose, para confirmar con eso a la vista. Si hay tickets de diarias ya
 * sorteadas, pide elegir si se suman solo a la final o se descartan.
 */
function ConfirmarArchivo({
    archivo,
    destino,
    enviando,
    onDestino,
}: ConfirmarArchivoProps) {
    const soloEnLaFinal = ticketsSoloEnLaFinal(archivo.fechas);
    const noParticipan = ticketsQueNoParticipan(archivo.fechas);
    const fuera = ticketsFueraDePromocion(archivo.fechas);

    return (
        <>
            <DialogHeader>
                <DialogTitle>¿Confirmar el archivo?</DialogTitle>
                <DialogDescription className="break-all">
                    {archivo.file_name}:{' '}
                    {contar(archivo.resumen.tickets ?? 0, 'ticket', 'tickets')}{' '}
                    en total.
                </DialogDescription>
            </DialogHeader>

            {archivo.fechas.length > 0 && (
                <ul className="divide-y rounded-md border text-sm">
                    {archivo.fechas.map((fecha) => {
                        const afuera =
                            noParticipa(fecha) ||
                            (juegaSoloEnLaFinal(fecha) &&
                                destino === 'descartar');
                        const alerta = afuera || juegaSoloEnLaFinal(fecha);

                        return (
                            <li
                                key={fecha.fecha}
                                className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-3 py-2"
                            >
                                <span>
                                    <span className="font-medium tabular-nums">
                                        {fechaDeVentaTexto(fecha.fecha)}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {', '}
                                        {contar(
                                            fecha.tickets,
                                            'ticket',
                                            'tickets',
                                        )}
                                    </span>
                                </span>
                                <span
                                    className={cn(
                                        alerta && 'font-semibold',
                                        alerta &&
                                            (afuera
                                                ? TONO_NO_PARTICIPAN
                                                : TONO_CLASES.falta),
                                    )}
                                >
                                    {dondeJuega(fecha, destino)}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}

            {noParticipan > 0 && (
                <div
                    className={cn(CAJA_NO_PARTICIPAN, 'flex gap-3')}
                    role="note"
                >
                    <AlertTriangle
                        className={cn(
                            'mt-0.5 size-4 shrink-0',
                            TONO_NO_PARTICIPAN,
                        )}
                    />
                    <span>
                        <strong className={TONO_NO_PARTICIPAN}>
                            {avisoDeTicketsQueNoParticipan(noParticipan)}
                        </strong>{' '}
                        {remedioDeDiasSinDiaria(archivo.fechas)}
                    </span>
                </div>
            )}

            {soloEnLaFinal > 0 && (
                <fieldset className={cn(CAJA_AVISO, 'space-y-3')}>
                    <legend className="sr-only">
                        Tickets de diarias ya sorteadas
                    </legend>
                    <div className="flex gap-3">
                        <AlertTriangle
                            className={cn(
                                'mt-0.5 size-4 shrink-0',
                                TONO_CLASES.falta,
                            )}
                        />
                        <span>
                            <strong className={TONO_CLASES.falta}>
                                {contar(
                                    soloEnLaFinal,
                                    'ticket es',
                                    'tickets son',
                                )}{' '}
                                de diarias ya sorteadas:
                            </strong>{' '}
                            no pueden jugar su diaria. Elige qué hacer con{' '}
                            {soloEnLaFinal === 1 ? 'él' : 'ellos'}.
                        </span>
                    </div>
                    <div className="space-y-2 pl-7">
                        <OpcionDeTicketsTardios
                            valor="final"
                            elegido={destino}
                            enviando={enviando}
                            onElegir={onDestino}
                            titulo="Sumarlos a la final"
                            detalle="Juegan solo en la final."
                        />
                        <OpcionDeTicketsTardios
                            valor="descartar"
                            elegido={destino}
                            enviando={enviando}
                            onElegir={onDestino}
                            titulo="Descartarlos"
                            detalle="No participan en ningún sorteo. El resto del archivo se confirma igual."
                        />
                    </div>
                </fieldset>
            )}

            {fuera > 0 && (
                <p className="text-sm text-muted-foreground">
                    {avisoDeTicketsFueraDePromocion(fuera)}
                </p>
            )}

            <p className="text-sm text-muted-foreground">
                {queHaceConfirmar(
                    noParticipan + fuera,
                    soloEnLaFinal > 0 ? destino : null,
                )}
            </p>
        </>
    );
}

interface OpcionDeTicketsTardiosProps {
    valor: DestinoDeTicketsTardios;
    elegido: DestinoDeTicketsTardios | null;
    enviando: boolean;
    onElegir: (destino: DestinoDeTicketsTardios) => void;
    titulo: string;
    detalle: string;
}

function OpcionDeTicketsTardios({
    valor,
    elegido,
    enviando,
    onElegir,
    titulo,
    detalle,
}: OpcionDeTicketsTardiosProps) {
    return (
        <label className="flex cursor-pointer items-start gap-2">
            <input
                type="radio"
                name="tickets-de-diarias-sorteadas"
                value={valor}
                checked={elegido === valor}
                disabled={enviando}
                onChange={() => onElegir(valor)}
                className="mt-0.5 size-4 shrink-0 accent-primary"
            />
            <span>
                <span className="font-medium">{titulo}</span>
                <span className="block text-muted-foreground">{detalle}</span>
            </span>
        </label>
    );
}

function DescartarArchivo({ archivo }: { archivo: ArchivoPoceada }) {
    return (
        <>
            <DialogHeader>
                <DialogTitle>¿Descartar el archivo?</DialogTitle>
                <DialogDescription className="break-all">
                    {archivo.file_name}
                </DialogDescription>
            </DialogHeader>

            <Alert className="border-destructive/40 bg-destructive/5 text-destructive dark:border-destructive/30 dark:bg-destructive/10">
                <AlertTriangle className="size-4" />
                <AlertDescription className="text-current">
                    {consecuenciaDeDescartar(archivo)} El registro del archivo y
                    su SHA-256 quedan guardados, y después puedes volver a
                    subirlo corregido.
                </AlertDescription>
            </Alert>
        </>
    );
}
