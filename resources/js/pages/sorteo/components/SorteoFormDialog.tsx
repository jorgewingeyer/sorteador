import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import sorteoRoutes from '@/routes/sorteo';
import type { SorteoItem } from '@/types/sorteo';
import { useForm } from '@inertiajs/react';
import DisenoSelect from './DisenoSelect';

interface SorteoFormDialogProps {
    sorteo: SorteoItem;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

/** El formulario toma sus valores al montarse: quien lo usa debe darle un `key` que cambie con el sorteo. */
export default function SorteoFormDialog({ sorteo, open, onOpenChange }: SorteoFormDialogProps) {
    const { data, setData, patch, processing, errors, reset, clearErrors } = useForm<{ nombre: string; descripcion: string; diseno: string | null }>({
        nombre: sorteo.nombre,
        descripcion: sorteo.descripcion ?? '',
        diseno: sorteo.diseno,
    });

    const handleOpenChange = (next: boolean) => {
        if (!next) {
            reset();
            clearErrors();
        }
        onOpenChange(next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        patch(sorteoRoutes.update.url(sorteo.id), { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Editar sorteo</DialogTitle>
                    <DialogDescription>El nombre se ve en la pantalla principal.</DialogDescription>
                </DialogHeader>
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="sorteo-nombre">Nombre</Label>
                        <Input id="sorteo-nombre" value={data.nombre} onChange={(e) => setData('nombre', e.target.value)} aria-invalid={Boolean(errors.nombre)} />
                        <InputError message={errors.nombre} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="sorteo-descripcion">Descripción (opcional)</Label>
                        <Input id="sorteo-descripcion" value={data.descripcion} onChange={(e) => setData('descripcion', e.target.value)} />
                        <InputError message={errors.descripcion} />
                    </div>
                    <DisenoSelect id="sorteo-diseno" value={data.diseno} onChange={(diseno) => setData('diseno', diseno)} error={errors.diseno} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => handleOpenChange(false)}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Guardar cambios
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
