import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { postJson } from '@/lib/http';
import cuentas from '@/routes/cuentas';
import type { ContrasenaGenerada, Cuenta } from '@/types/cuentas';
import { useState } from 'react';

interface RestablecerContrasenaDialogProps {
    /** La cuenta a restablecer; null cierra el diálogo. */
    cuenta: Cuenta | null;
    onClose: () => void;
    /** La contraseña nueva, que el servidor devuelve una sola vez. */
    onRestablecida: (cuenta: Cuenta, contrasena: string) => void;
}

export default function RestablecerContrasenaDialog({
    cuenta,
    onClose,
    onRestablecida,
}: RestablecerContrasenaDialogProps) {
    const [quitarDosPasos, setQuitarDosPasos] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);

    const cerrar = () => {
        setQuitarDosPasos(false);
        setError(null);
        onClose();
    };

    const restablecer = async () => {
        if (!cuenta) return;

        setEnviando(true);
        setError(null);

        try {
            const respuesta = await postJson<ContrasenaGenerada>(
                cuentas.restablecer.url(cuenta.id),
                { quitar_dos_pasos: quitarDosPasos },
                'No se pudo restablecer la contraseña.',
            );
            cerrar();
            onRestablecida(cuenta, respuesta.contrasena);
        } catch (falla: unknown) {
            setError(
                falla instanceof Error
                    ? falla.message
                    : 'No se pudo restablecer la contraseña.',
            );
        } finally {
            setEnviando(false);
        }
    };

    return (
        <Dialog
            open={cuenta !== null}
            onOpenChange={(abierto) => !abierto && cerrar()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Restablecer contraseña</DialogTitle>
                    <DialogDescription>
                        Se genera una contraseña nueva para {cuenta?.nombre} (
                        {cuenta?.correo}). La actual deja de funcionar, se
                        cierran sus sesiones abiertas y tendrá que cambiarla al
                        ingresar.
                    </DialogDescription>
                </DialogHeader>

                {cuenta?.dos_pasos && (
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="quitar-dos-pasos"
                            checked={quitarDosPasos}
                            onCheckedChange={(valor) =>
                                setQuitarDosPasos(valor === true)
                            }
                        />
                        <Label
                            htmlFor="quitar-dos-pasos"
                            className="leading-snug font-normal"
                        >
                            Quitar también la verificación en dos pasos (si
                            perdió el teléfono y sus códigos de recuperación)
                        </Label>
                    </div>
                )}

                <InputError message={error ?? undefined} />

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={cerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        onClick={restablecer}
                        disabled={enviando}
                    >
                        {enviando && <Spinner />}
                        Restablecer contraseña
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
