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
import { Textarea } from '@/components/ui/textarea';
import entregas from '@/routes/entregas';
import type { TicketPoceada } from '@/types/sorteo';
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';

interface EntregaPremioModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    ganador: {
        id: number;
        inscripto?: {
            full_name: string;
            dni: string;
        };
        ticket_poceada?: TicketPoceada | null;
    };
}

export default function EntregaPremioModal({
    open,
    onOpenChange,
    ganador,
}: EntregaPremioModalProps) {
    // Un ticket no tiene titular conocido: quien retira se registra desde cero y es obligatorio.
    const esTicket = Boolean(ganador.ticket_poceada);

    // El padre monta un modal por ganador (key), así que el formulario siempre arranca con sus datos.
    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm<{
            ganador_id: number;
            dni_receptor: string;
            nombre_receptor: string;
            observaciones: string;
            foto_evidencia: File | null;
            error?: string;
        }>({
            ganador_id: ganador.id,
            dni_receptor: ganador.inscripto?.dni || '',
            nombre_receptor: ganador.inscripto?.full_name || '',
            observaciones: '',
            foto_evidencia: null,
        });

    // Al cerrar se descarta lo cargado: el campo de archivo se vacía y la foto no debe quedar en memoria.
    const handleOpenChange = (next: boolean) => {
        if (!next) {
            reset();
            clearErrors();
        }
        onOpenChange(next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(entregas.store.url(), {
            onSuccess: () => handleOpenChange(false),
            forceFormData: true,
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-[500px]">
                <DialogHeader>
                    <DialogTitle>Registrar Entrega de Premio</DialogTitle>
                    <DialogDescription>
                        Complete los datos de la persona que recibe el premio.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4">
                    {errors.error && (
                        <div
                            role="alert"
                            className="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-400"
                        >
                            {errors.error}
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="nombre_receptor">
                            Nombre quien retira{esTicket && ' *'}
                        </Label>
                        <Input
                            id="nombre_receptor"
                            required={esTicket}
                            value={data.nombre_receptor}
                            onChange={(e) =>
                                setData('nombre_receptor', e.target.value)
                            }
                            placeholder="Nombre completo"
                        />
                        {errors.nombre_receptor && (
                            <p className="text-sm text-red-700 dark:text-red-400">
                                {errors.nombre_receptor}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="dni_receptor">
                            DNI quien retira{esTicket && ' *'}
                        </Label>
                        <Input
                            id="dni_receptor"
                            required={esTicket}
                            value={data.dni_receptor}
                            onChange={(e) =>
                                setData('dni_receptor', e.target.value)
                            }
                            placeholder="Número de documento"
                        />
                        {errors.dni_receptor && (
                            <p className="text-sm text-red-700 dark:text-red-400">
                                {errors.dni_receptor}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="foto_evidencia">
                            Foto Evidencia (Opcional)
                        </Label>
                        <Input
                            id="foto_evidencia"
                            type="file"
                            accept="image/*"
                            onChange={(e) =>
                                setData(
                                    'foto_evidencia',
                                    e.target.files ? e.target.files[0] : null,
                                )
                            }
                        />
                        {errors.foto_evidencia && (
                            <p className="text-sm text-red-700 dark:text-red-400">
                                {errors.foto_evidencia}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="observaciones">Observaciones</Label>
                        <Textarea
                            id="observaciones"
                            value={data.observaciones}
                            onChange={(e) =>
                                setData('observaciones', e.target.value)
                            }
                            placeholder="Detalles adicionales..."
                        />
                        {errors.observaciones && (
                            <p className="text-sm text-red-700 dark:text-red-400">
                                {errors.observaciones}
                            </p>
                        )}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && (
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            )}
                            Registrar Entrega
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
