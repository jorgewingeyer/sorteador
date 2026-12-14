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
import { Textarea } from '@/components/ui/textarea';
import premios from '@/routes/premios';
import { useForm } from '@inertiajs/react';

interface PremioFormDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export default function PremioFormDialog({
    open,
    onOpenChange,
}: PremioFormDialogProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm({ nombre: '', descripcion: '' });

    const handleOpenChange = (next: boolean) => {
        if (!next) {
            reset();
            clearErrors();
        }
        onOpenChange(next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(premios.store.url(), {
            preserveScroll: true,
            onSuccess: () => handleOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nuevo premio</DialogTitle>
                    <DialogDescription>
                        Queda en el catálogo para usarlo en cualquier sorteo.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="premio-nombre">Nombre</Label>
                        <Input
                            id="premio-nombre"
                            value={data.nombre}
                            onChange={(e) => setData('nombre', e.target.value)}
                            placeholder="Ej.: Televisor 42 pulgadas"
                            aria-invalid={Boolean(errors.nombre)}
                        />
                        <InputError message={errors.nombre} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="premio-descripcion">
                            Descripción (opcional)
                        </Label>
                        <Textarea
                            id="premio-descripcion"
                            value={data.descripcion}
                            onChange={(e) =>
                                setData('descripcion', e.target.value)
                            }
                            aria-invalid={Boolean(errors.descripcion)}
                        />
                        <InputError message={errors.descripcion} />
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
                            Guardar premio
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
