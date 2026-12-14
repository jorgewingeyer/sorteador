import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { mostrarError } from '@/lib/mensajes';
import cuentas from '@/routes/cuentas';
import type { Cuenta } from '@/types/cuentas';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface CambiarEstadoDialogProps {
    /** La cuenta a desactivar o reactivar, según su estado; null cierra el diálogo. */
    cuenta: Cuenta | null;
    onClose: () => void;
}

/** Confirma la desactivación o la reactivación de una cuenta. */
export default function CambiarEstadoDialog({
    cuenta,
    onClose,
}: CambiarEstadoDialogProps) {
    const [enviando, setEnviando] = useState(false);
    const desactivar = cuenta !== null && cuenta.desactivada_en === null;

    const confirmar = () => {
        if (!cuenta) return;

        const ruta = desactivar
            ? cuentas.desactivar(cuenta.id)
            : cuentas.reactivar(cuenta.id);

        router.post(
            ruta.url,
            {},
            {
                preserveScroll: true,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
                onSuccess: onClose,
                onError: (errores) => {
                    mostrarError(
                        errores.cuenta ??
                            'No se pudo cambiar el estado de la cuenta.',
                    );
                    onClose();
                },
            },
        );
    };

    return (
        <Dialog
            open={cuenta !== null}
            onOpenChange={(abierto) => !abierto && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {desactivar ? 'Desactivar cuenta' : 'Reactivar cuenta'}
                    </DialogTitle>
                    <DialogDescription>
                        {desactivar
                            ? `${cuenta?.nombre} (${cuenta?.correo}) no podrá volver a ingresar y se cerrarán sus sesiones abiertas. La cuenta no se borra: los sorteos, entregas y registros siguen mostrando quién hizo cada cosa.`
                            : `${cuenta?.nombre} (${cuenta?.correo}) podrá volver a ingresar con su contraseña. Si no la recuerda, restablécela después.`}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant={desactivar ? 'destructive' : 'default'}
                        onClick={confirmar}
                        disabled={enviando}
                    >
                        {enviando && <Spinner />}
                        {desactivar ? 'Desactivar' : 'Reactivar'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
