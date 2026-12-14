import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useClipboard } from '@/hooks/use-clipboard';
import type { ContrasenaParaEntregar } from '@/types/cuentas';
import { Check, Copy } from 'lucide-react';

interface ContrasenaGeneradaDialogProps {
    /** La contraseña a mostrar; null cierra el diálogo. */
    entrega: ContrasenaParaEntregar | null;
    /** Al cerrar, la contraseña se descarta: no se puede volver a ver. */
    onClose: () => void;
}

/** Muestra una sola vez la contraseña que generó el servidor, para entregarla a su dueño. */
export default function ContrasenaGeneradaDialog({
    entrega,
    onClose,
}: ContrasenaGeneradaDialogProps) {
    const [copiada, copiar] = useClipboard();

    return (
        <Dialog
            open={entrega !== null}
            onOpenChange={(abierto) => !abierto && onClose()}
        >
            <DialogContent
                onInteractOutside={(evento) => evento.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>{entrega?.titulo}</DialogTitle>
                    <DialogDescription>
                        Contraseña de {entrega?.nombre} ({entrega?.correo}).
                        Entrégala por un medio seguro: al cerrar esta ventana no
                        se vuelve a mostrar. Al ingresar tendrá que cambiarla.
                    </DialogDescription>
                </DialogHeader>

                <div className="flex items-center gap-2">
                    <code
                        className="flex-1 rounded-md border bg-muted px-3 py-2 font-mono text-base break-all select-all"
                        data-test="contrasena-generada"
                    >
                        {entrega?.contrasena}
                    </code>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label="Copiar contraseña"
                        onClick={() => entrega && copiar(entrega.contrasena)}
                    >
                        {entrega && copiada === entrega.contrasena ? (
                            <Check />
                        ) : (
                            <Copy />
                        )}
                    </Button>
                </div>

                <DialogFooter>
                    <Button type="button" onClick={onClose}>
                        Listo, ya la guardé
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
