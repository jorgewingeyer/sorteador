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
import instanciasRoutes from '@/routes/instancias';
import type { InstanciaDelSorteo } from '@/types/sorteo';
import { router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import {
    avisoDeEliminarDiaria,
    avisoDeTicketsQueDejanDeParticipar,
} from '../utils/archivos-poceada';

interface EliminarDiariaDialogProps {
    diaria: InstanciaDelSorteo;
    /** Tickets ya confirmados de su fecha de venta. */
    ticketsConfirmados: number;
    onClose: () => void;
}

/**
 * Pide confirmar la eliminación de una diaria. Como un AlertDialog: espera una respuesta, no se
 * cierra al hacer clic afuera y, si el servidor la rechaza, queda abierto con el motivo.
 */
export default function EliminarDiariaDialog({
    diaria,
    ticketsConfirmados,
    onClose,
}: EliminarDiariaDialogProps) {
    const [enviando, setEnviando] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const eliminar = () => {
        setEnviando(true);
        setError(null);
        router.delete(instanciasRoutes.destroy.url({ instancia: diaria.id }), {
            preserveScroll: true,
            onSuccess: onClose,
            onError: (errores) =>
                setError(errores.error ?? 'No se pudo eliminar la diaria.'),
            onFinish: () => setEnviando(false),
        });
    };

    return (
        <Dialog
            open
            onOpenChange={(sigueAbierto) =>
                !sigueAbierto && !enviando && onClose()
            }
        >
            <DialogContent
                role="alertdialog"
                onInteractOutside={(evento) => evento.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Eliminar diaria</DialogTitle>
                    <DialogDescription>
                        {diaria.nombre}, con las ventas del{' '}
                        {diaria.fecha_venta_texto}.
                    </DialogDescription>
                </DialogHeader>

                <Alert className="border-destructive/40 bg-destructive/5 text-destructive dark:border-destructive/30 dark:bg-destructive/10">
                    <AlertTriangle className="size-4" />
                    <AlertTitle>Acción irreversible</AlertTitle>
                    <AlertDescription className="text-current">
                        {ticketsConfirmados > 0 && (
                            <p className="font-semibold">
                                {avisoDeTicketsQueDejanDeParticipar(
                                    ticketsConfirmados,
                                )}
                            </p>
                        )}
                        {diaria.fecha_venta && (
                            <p>{avisoDeEliminarDiaria(diaria.fecha_venta)}</p>
                        )}
                    </AlertDescription>
                </Alert>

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
                        onClick={onClose}
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={enviando}
                        onClick={eliminar}
                    >
                        {enviando ? 'Eliminando...' : 'Eliminar diaria'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
