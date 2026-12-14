import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { postJson } from '@/lib/http';
import cuentas from '@/routes/cuentas';
import type { ContrasenaGenerada, Cuenta } from '@/types/cuentas';
import { useState } from 'react';

interface NuevaCuentaDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** La cuenta creada y su contraseña, que el servidor devuelve una sola vez. */
    onCreada: (cuenta: Cuenta, contrasena: string) => void;
}

export default function NuevaCuentaDialog({
    open,
    onOpenChange,
    onCreada,
}: NuevaCuentaDialogProps) {
    const [nombre, setNombre] = useState('');
    const [correo, setCorreo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);

    const cerrar = (abierto: boolean) => {
        if (!abierto) {
            setNombre('');
            setCorreo('');
            setError(null);
        }
        onOpenChange(abierto);
    };

    const crear = async (evento: React.FormEvent) => {
        evento.preventDefault();
        setEnviando(true);
        setError(null);

        try {
            const respuesta = await postJson<
                ContrasenaGenerada & { cuenta: Cuenta }
            >(
                cuentas.store.url(),
                { nombre, email: correo },
                'No se pudo crear la cuenta.',
            );
            cerrar(false);
            onCreada(respuesta.cuenta, respuesta.contrasena);
        } catch (falla: unknown) {
            setError(
                falla instanceof Error
                    ? falla.message
                    : 'No se pudo crear la cuenta.',
            );
        } finally {
            setEnviando(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={cerrar}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nueva cuenta</DialogTitle>
                    <DialogDescription>
                        El sistema genera la contraseña y la muestra una sola
                        vez. La persona la cambia en su primer ingreso.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={crear} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="cuenta-nombre">Nombre y apellido</Label>
                        <Input
                            id="cuenta-nombre"
                            value={nombre}
                            onChange={(e) => setNombre(e.target.value)}
                            required
                            maxLength={255}
                            autoComplete="off"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="cuenta-correo">
                            Correo electrónico
                        </Label>
                        <Input
                            id="cuenta-correo"
                            type="email"
                            value={correo}
                            onChange={(e) => setCorreo(e.target.value)}
                            required
                            maxLength={255}
                            autoComplete="off"
                            placeholder="nombre@ejemplo.com"
                        />
                    </div>
                    <InputError message={error ?? undefined} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => cerrar(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={enviando}>
                            {enviando && <Spinner />}
                            Crear cuenta
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
