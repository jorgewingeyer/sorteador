import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import instanciasRoutes from '@/routes/instancias';
import type { AvanceDePremios } from '@/types/sorteo';
import { useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useId } from 'react';

interface CerrarInstanciaDialogProps {
    instanciaId: number;
    instanciaNombre: string;
    avance: AvanceDePremios;
    onClose: () => void;
}

/** "2 premios quedan sin ganador: 1.º Moto (1) y 3.º Bicicleta (1)." */
export function premiosQueQuedanSinGanador(
    avance: AvanceDePremios,
): string | null {
    const pendientes = avance.premios.filter(
        (premio) => premio.sorteados < premio.cantidad,
    );
    const total = pendientes.reduce(
        (suma, premio) => suma + premio.cantidad - premio.sorteados,
        0,
    );

    if (total === 0) {
        return null;
    }

    const detalle = pendientes.map(
        (premio) =>
            `${premio.posicion}.º ${premio.nombre} (${premio.cantidad - premio.sorteados})`,
    );
    const lista =
        detalle.length === 1
            ? detalle[0]
            : `${detalle.slice(0, -1).join(', ')} y ${detalle[detalle.length - 1]}`;

    return `${total === 1 ? '1 premio queda' : `${total} premios quedan`} sin ganador: ${lista}.`;
}

/**
 * Pide el motivo para cerrar a mano una instancia que ya no puede seguir sorteando. Como un AlertDialog:
 * no se cierra al hacer clic afuera y, si el servidor la rechaza, queda abierto con el motivo.
 */
export default function CerrarInstanciaDialog({
    instanciaId,
    instanciaNombre,
    avance,
    onClose,
}: CerrarInstanciaDialogProps) {
    const campo = useId();
    const {
        data,
        setData,
        post,
        processing,
        errors: erroresDelFormulario,
    } = useForm({ motivo: '' });
    // El rechazo del servidor (por ejemplo, un sorteo en curso) llega en `error`, fuera de los campos
    const errors = erroresDelFormulario as Partial<
        Record<'motivo' | 'error', string>
    >;
    const sinGanador = premiosQueQuedanSinGanador(avance);

    const cerrar = () => {
        post(instanciasRoutes.cerrar.url({ instancia: instanciaId }), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog
            open
            onOpenChange={(sigueAbierto) =>
                !sigueAbierto && !processing && onClose()
            }
        >
            <DialogContent
                role="alertdialog"
                onInteractOutside={(evento) => evento.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Cerrar instancia</DialogTitle>
                    <DialogDescription>{instanciaNombre}</DialogDescription>
                </DialogHeader>

                <Alert className="border-amber-600/50 bg-amber-50 text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                    <AlertTriangle className="size-4" />
                    <AlertTitle>La instancia queda finalizada</AlertTitle>
                    <AlertDescription className="text-current">
                        <p>Ya no se puede sortear en ella. {sinGanador}</p>
                        <p>Queda registrado quién la cerró y el motivo.</p>
                    </AlertDescription>
                </Alert>

                <div className="grid gap-2">
                    <Label htmlFor={campo}>Motivo</Label>
                    <Textarea
                        id={campo}
                        value={data.motivo}
                        onChange={(evento) =>
                            setData('motivo', evento.target.value)
                        }
                        placeholder="Por ejemplo: la diaria tuvo menos tickets que premios."
                        maxLength={500}
                        aria-invalid={Boolean(errors.motivo)}
                        aria-describedby={
                            errors.motivo ? `${campo}-error` : undefined
                        }
                    />
                    {errors.motivo && (
                        <p
                            id={`${campo}-error`}
                            className="text-sm text-red-700 dark:text-red-400"
                        >
                            {errors.motivo}
                        </p>
                    )}
                </div>

                {errors.error && (
                    <p
                        role="alert"
                        className="text-sm text-red-700 dark:text-red-400"
                    >
                        {errors.error}
                    </p>
                )}

                <DialogFooter>
                    <Button
                        variant="outline"
                        onClick={onClose}
                        disabled={processing}
                    >
                        Volver
                    </Button>
                    <Button
                        onClick={cerrar}
                        disabled={processing || data.motivo.trim().length < 5}
                    >
                        {processing ? 'Cerrando…' : 'Cerrar instancia'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
