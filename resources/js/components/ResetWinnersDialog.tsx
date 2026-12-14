import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useResetWinners } from '@/hooks/useResetWinners';
import { AlertTriangle } from 'lucide-react';
import { useId, useState } from 'react';

interface Sorteo {
    id: number;
    nombre: string;
    modalidad?: 'padron' | 'poceada' | null;
}

interface ResetWinnersDialogProps {
    sorteos: Sorteo[];
    defaultSorteoId?: string | number | null;
}

/** Largo mínimo del motivo, el mismo que pide el servidor. */
const MINIMO_DEL_MOTIVO = 5;

/** Qué pasa después del reseteo, según la modalidad del sorteo. */
export function consecuenciaDelReseteo(modalidad: Sorteo['modalidad']): string {
    return modalidad === 'poceada'
        ? 'Sus instancias vuelven a quedar pendientes y sus listas se preparan solas con los archivos confirmados. Las auditorías de esos sorteos se conservan, marcadas como anuladas.'
        : 'Sus instancias vuelven a quedar pendientes: habrá que limpiar y cargar participantes antes de sortear de nuevo. Las auditorías de esos sorteos se conservan, marcadas como anuladas.';
}

/** Si lo escrito confirma el sorteo: el nombre exacto, sin contar espacios al principio o al final. */
export function confirmaElSorteo(escrito: string, nombre: string): boolean {
    return escrito.trim() !== '' && escrito.trim() === nombre.trim();
}

/**
 * Resetea los ganadores de un sorteo. Es una acción excepcional: pide elegir el sorteo, escribir su nombre
 * para confirmar y un motivo, que quedan registrados con el operador. No resetea varios sorteos a la vez.
 */
export function ResetWinnersDialog({
    sorteos,
    defaultSorteoId,
}: ResetWinnersDialogProps) {
    const idConfirmacion = useId();
    const idMotivo = useId();
    const inicial =
        defaultSorteoId &&
        sorteos.some((sorteo) => String(sorteo.id) === String(defaultSorteoId))
            ? String(defaultSorteoId)
            : '';
    const [isOpen, setIsOpen] = useState(false);
    const [selectedSorteoId, setSelectedSorteoId] = useState<string>(inicial);
    const [confirmacion, setConfirmacion] = useState('');
    const [motivo, setMotivo] = useState('');
    const { isResetting, error, resetWinners, clearError } = useResetWinners();

    const elegido =
        sorteos.find((sorteo) => String(sorteo.id) === selectedSorteoId) ??
        null;
    const confirmado =
        elegido !== null && confirmaElSorteo(confirmacion, elegido.nombre);
    const listo = confirmado && motivo.trim().length >= MINIMO_DEL_MOTIVO;

    const handleReset = async () => {
        if (!elegido || !listo) {
            return;
        }

        if (
            await resetWinners({
                sorteoId: elegido.id,
                confirmacion,
                motivo: motivo.trim(),
            })
        ) {
            setIsOpen(false);
            setConfirmacion('');
            setMotivo('');
        }
    };

    const handleOpenChange = (open: boolean) => {
        if (isResetting) {
            return;
        }

        setIsOpen(open);

        if (!open) {
            setConfirmacion('');
            setMotivo('');
            clearError();
        }
    };

    return (
        <Dialog open={isOpen} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button variant="destructive" size="sm">
                    Resetear Ganadores
                </Button>
            </DialogTrigger>
            <DialogContent
                role="alertdialog"
                onInteractOutside={(evento) => evento.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Resetear Ganadores</DialogTitle>
                    <DialogDescription>
                        Elimina los ganadores registrados de un sorteo para
                        volver a sortearlo. No se puede deshacer.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4 py-2">
                    <div className="space-y-2">
                        <Label>Sorteo a resetear</Label>
                        <Select
                            value={selectedSorteoId}
                            onValueChange={(valor) => {
                                setSelectedSorteoId(valor);
                                setConfirmacion('');
                                clearError();
                            }}
                            disabled={isResetting}
                        >
                            <SelectTrigger aria-label="Sorteo a resetear">
                                <SelectValue placeholder="Elige un sorteo" />
                            </SelectTrigger>
                            <SelectContent>
                                {sorteos.map((sorteo) => (
                                    <SelectItem
                                        key={sorteo.id}
                                        value={String(sorteo.id)}
                                    >
                                        {sorteo.nombre}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    {elegido && (
                        <>
                            <Alert className="border-destructive/40 bg-destructive/5 text-destructive dark:border-destructive/30 dark:bg-destructive/10">
                                <AlertTriangle className="size-4" />
                                <AlertTitle>Acción irreversible</AlertTitle>
                                <AlertDescription className="text-current">
                                    <p>
                                        Se eliminan los ganadores de{' '}
                                        <strong>{elegido.nombre}</strong>.{' '}
                                        {consecuenciaDelReseteo(
                                            elegido.modalidad,
                                        )}
                                    </p>
                                    <p>
                                        Si algún premio ya se entregó, no se
                                        resetea nada. Queda registrado quién lo
                                        hizo y el motivo.
                                    </p>
                                </AlertDescription>
                            </Alert>

                            <div className="space-y-2">
                                <Label htmlFor={idConfirmacion}>
                                    Para confirmar, escribe el nombre del
                                    sorteo:{' '}
                                    <strong className="break-all">
                                        {elegido.nombre}
                                    </strong>
                                </Label>
                                <Input
                                    id={idConfirmacion}
                                    value={confirmacion}
                                    onChange={(evento) =>
                                        setConfirmacion(evento.target.value)
                                    }
                                    autoComplete="off"
                                    disabled={isResetting}
                                    aria-invalid={
                                        confirmacion !== '' && !confirmado
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor={idMotivo}>Motivo</Label>
                                <Textarea
                                    id={idMotivo}
                                    value={motivo}
                                    onChange={(evento) =>
                                        setMotivo(evento.target.value)
                                    }
                                    placeholder="Por ejemplo: se sorteó la instancia equivocada."
                                    maxLength={500}
                                    disabled={isResetting}
                                />
                            </div>
                        </>
                    )}

                    {error && (
                        <Alert variant="destructive" role="alert">
                            <AlertTitle>
                                No se resetearon los ganadores
                            </AlertTitle>
                            <AlertDescription>{error}</AlertDescription>
                        </Alert>
                    )}
                </div>

                <DialogFooter>
                    <Button
                        variant="outline"
                        onClick={() => handleOpenChange(false)}
                        disabled={isResetting}
                    >
                        Cancelar
                    </Button>
                    <Button
                        variant="destructive"
                        onClick={handleReset}
                        disabled={isResetting || !listo}
                    >
                        {isResetting ? 'Reseteando...' : 'Resetear ganadores'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
