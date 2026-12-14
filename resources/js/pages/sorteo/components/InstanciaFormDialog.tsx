import { DateTimePicker } from '@/components/DateTimePicker';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import instancias from '@/routes/instancias';
import sorteo from '@/routes/sorteo';
import type {
    InstanciaSorteoItem,
    Modalidad,
    TipoInstancia,
} from '@/types/sorteo';
import { useForm } from '@inertiajs/react';

interface InstanciaFormDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    sorteoId: number;
    /** En Poceada se pide además el tipo y, en una diaria, la fecha de venta. */
    modalidad?: Modalidad;
    /** Si se indica, se edita esa instancia; si no, se crea una nueva. */
    instancia?: InstanciaSorteoItem;
    onSaved?: () => void;
}

/**
 * El formulario toma sus valores al montarse: quien lo usa debe darle un `key` que cambie
 * con los datos de la instancia.
 */
export default function InstanciaFormDialog({
    open,
    onOpenChange,
    sorteoId,
    modalidad,
    instancia,
    onSaved,
}: InstanciaFormDialogProps) {
    const esPoceada = modalidad === 'poceada';
    const {
        data,
        setData,
        post,
        patch,
        transform,
        processing,
        errors,
        reset,
        clearErrors,
    } = useForm<{
        nombre: string;
        fecha_ejecucion: string;
        tipo: TipoInstancia;
        fecha_venta: string;
        error?: string;
    }>({
        nombre: instancia?.nombre ?? '',
        fecha_ejecucion: instancia?.fecha_ejecucion_input ?? '',
        tipo: instancia?.tipo ?? 'diaria',
        fecha_venta: instancia?.fecha_venta ?? '',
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

        // En Poceada se envían siempre el tipo y la fecha de venta (optativa en la final: su día adicional); en padrón, ninguno
        transform(({ nombre, fecha_ejecucion, tipo, fecha_venta }) =>
            esPoceada
                ? {
                      nombre,
                      fecha_ejecucion,
                      tipo,
                      fecha_venta: fecha_venta === '' ? null : fecha_venta,
                  }
                : { nombre, fecha_ejecucion },
        );

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                handleOpenChange(false);
                onSaved?.();
            },
        };

        if (instancia) {
            patch(instancias.update.url({ instancia: instancia.id }), options);
        } else {
            post(sorteo.instancias.store.url(sorteoId), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[95vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {instancia
                            ? 'Editar Instancia'
                            : 'Crear Nueva Instancia'}
                    </DialogTitle>
                    <DialogDescription>
                        {instancia
                            ? esPoceada
                                ? 'Corrige sus datos. Si cambias el tipo o la fecha de venta, su lista se vuelve a armar; los premios no cambian.'
                                : 'Corrige el nombre o la fecha. Los participantes, premios y ganadores no cambian.'
                            : esPoceada
                              ? 'Indica el nombre, cuándo se sortea y si es una diaria o la final.'
                              : 'Indica el nombre y cuándo se sortea.'}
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
                        <Label htmlFor="nombre">Nombre</Label>
                        <Input
                            id="nombre"
                            value={data.nombre}
                            onChange={(e) => setData('nombre', e.target.value)}
                            placeholder="Ej: Sorteo de Reyes"
                        />
                        {errors.nombre && (
                            <p className="text-sm text-red-700 dark:text-red-400">
                                {errors.nombre}
                            </p>
                        )}
                    </div>
                    <div
                        className="grid gap-2"
                        role="group"
                        aria-labelledby="instancia-fecha-ejecucion"
                    >
                        <Label id="instancia-fecha-ejecucion">
                            Fecha de Ejecución
                        </Label>
                        <DateTimePicker
                            value={data.fecha_ejecucion}
                            onChange={(value) =>
                                setData('fecha_ejecucion', value)
                            }
                        />
                        {errors.fecha_ejecucion && (
                            <p className="text-sm text-red-700 dark:text-red-400">
                                {errors.fecha_ejecucion}
                            </p>
                        )}
                    </div>
                    {esPoceada && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="instancia-tipo">Tipo</Label>
                                <Select
                                    value={data.tipo}
                                    onValueChange={(tipo) =>
                                        setData('tipo', tipo as TipoInstancia)
                                    }
                                >
                                    <SelectTrigger
                                        id="instancia-tipo"
                                        className="w-full"
                                        aria-invalid={Boolean(errors.tipo)}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="diaria">
                                            Diaria
                                        </SelectItem>
                                        <SelectItem value="final">
                                            Final
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                {errors.tipo && (
                                    <p className="text-sm text-red-700 dark:text-red-400">
                                        {errors.tipo}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="instancia-fecha-venta">
                                    {data.tipo === 'diaria'
                                        ? 'Fecha de venta'
                                        : 'Día adicional (optativo)'}
                                </Label>
                                <Input
                                    id="instancia-fecha-venta"
                                    type="date"
                                    value={data.fecha_venta}
                                    onChange={(e) =>
                                        setData('fecha_venta', e.target.value)
                                    }
                                    aria-invalid={Boolean(errors.fecha_venta)}
                                    aria-describedby={
                                        data.tipo === 'final'
                                            ? 'instancia-fecha-venta-ayuda'
                                            : undefined
                                    }
                                />
                                {errors.fecha_venta && (
                                    <p className="text-sm text-red-700 dark:text-red-400">
                                        {errors.fecha_venta}
                                    </p>
                                )}
                            </div>
                            {data.tipo === 'final' && (
                                <p
                                    id="instancia-fecha-venta-ayuda"
                                    className="text-sm text-muted-foreground sm:col-span-2"
                                >
                                    La final se sortea con los tickets
                                    confirmados de los días con diaria, después
                                    de las diarias. Si indicas un día adicional
                                    (por ejemplo, el mismo día de la final), sus
                                    tickets juegan solo en la final; déjalo
                                    vacío si no hace falta.
                                </p>
                            )}
                        </div>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {instancia ? 'Guardar cambios' : 'Crear'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
