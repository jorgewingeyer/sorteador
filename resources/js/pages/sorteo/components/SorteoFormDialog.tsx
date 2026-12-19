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
import sorteoRoutes from '@/routes/sorteo';
import type { DisenoExtracto, Modalidad, SorteoItem } from '@/types/sorteo';
import { useForm } from '@inertiajs/react';
import DisenoExtractoSelect from './DisenoExtractoSelect';
import DisenoSelect from './DisenoSelect';
import ModalidadSelect from './ModalidadSelect';

interface SorteoFormDialogProps {
    sorteo: SorteoItem;
    /** Con archivos cargados (salvo descartados) la modalidad ya no se puede cambiar. */
    tieneCargas: boolean;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

/** Qué les pasa a las instancias si se cambia la modalidad. */
function avisoDeCambio(actual: Modalidad, elegida: Modalidad): string | null {
    if (actual === elegida) {
        return null;
    }

    return elegida === 'poceada'
        ? 'Las instancias pasan a ser diarias, con el día en que se sortean como fecha de venta. Revísalas después.'
        : 'Las instancias pierden el tipo y la fecha de venta.';
}

/** Nombre y cargo de quienes firman el extracto de Estímulo Poceada, en el orden en que se imprimen. */
const FIRMANTES = [
    {
        nombre: 'firmante_1_nombre',
        cargo: 'firmante_1_cargo',
        cargoPorDefecto: 'ESCRIBANO/A',
    },
    {
        nombre: 'firmante_2_nombre',
        cargo: 'firmante_2_cargo',
        cargoPorDefecto: 'DIRECCIÓN DE QUINIELA',
    },
] as const;

type CampoDeFirmante = (typeof FIRMANTES)[number]['nombre' | 'cargo'];

/** El formulario toma sus valores al montarse: quien lo usa debe darle un `key` que cambie con el sorteo. */
export default function SorteoFormDialog({
    sorteo,
    tieneCargas,
    open,
    onOpenChange,
}: SorteoFormDialogProps) {
    const modalidadActual = sorteo.modalidad ?? 'padron';
    const { data, setData, patch, processing, errors, reset, clearErrors } =
        useForm<
            {
                nombre: string;
                descripcion: string;
                diseno: string | null;
                modalidad: Modalidad;
                diseno_extracto: DisenoExtracto;
            } & Record<CampoDeFirmante, string>
        >({
            nombre: sorteo.nombre,
            descripcion: sorteo.descripcion ?? '',
            diseno: sorteo.diseno,
            modalidad: modalidadActual,
            diseno_extracto: sorteo.diseno_extracto ?? 'clasico',
            firmante_1_nombre: sorteo.firmante_1_nombre ?? '',
            firmante_1_cargo: sorteo.firmante_1_cargo ?? '',
            firmante_2_nombre: sorteo.firmante_2_nombre ?? '',
            firmante_2_cargo: sorteo.firmante_2_cargo ?? '',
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
        patch(sorteoRoutes.update.url(sorteo.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Editar sorteo</DialogTitle>
                    <DialogDescription>
                        El nombre se ve en la pantalla del sorteo.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="sorteo-nombre">Nombre</Label>
                        <Input
                            id="sorteo-nombre"
                            value={data.nombre}
                            onChange={(e) => setData('nombre', e.target.value)}
                            aria-invalid={Boolean(errors.nombre)}
                        />
                        <InputError message={errors.nombre} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="sorteo-descripcion">
                            Descripción (opcional)
                        </Label>
                        <Input
                            id="sorteo-descripcion"
                            value={data.descripcion}
                            onChange={(e) =>
                                setData('descripcion', e.target.value)
                            }
                        />
                        <InputError message={errors.descripcion} />
                    </div>
                    <DisenoSelect
                        id="sorteo-diseno"
                        value={data.diseno}
                        onChange={(diseno) => setData('diseno', diseno)}
                        error={errors.diseno}
                    />
                    <ModalidadSelect
                        id="sorteo-modalidad"
                        value={data.modalidad}
                        onChange={(modalidad) =>
                            setData('modalidad', modalidad)
                        }
                        bloqueo={
                            tieneCargas
                                ? 'No se puede cambiar: el sorteo ya tiene archivos cargados.'
                                : null
                        }
                        ayuda={avisoDeCambio(modalidadActual, data.modalidad)}
                        error={errors.modalidad}
                    />
                    {data.modalidad === 'poceada' && (
                        <DisenoExtractoSelect
                            id="sorteo-diseno-extracto"
                            value={data.diseno_extracto}
                            onChange={(diseno) =>
                                setData('diseno_extracto', diseno)
                            }
                            error={errors.diseno_extracto}
                        />
                    )}
                    {data.modalidad === 'poceada' && (
                        <fieldset className="grid gap-3">
                            <legend className="text-sm font-medium">
                                Firmas del extracto (opcional)
                            </legend>
                            <p className="text-sm text-muted-foreground">
                                El extracto de ganadores lleva al pie dos
                                espacios de firma. Sin cargo, se imprime el que
                                se muestra en gris.
                            </p>
                            {FIRMANTES.map((firmante, indice) => (
                                <div
                                    key={firmante.nombre}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor={`sorteo-${firmante.nombre}`}
                                        >
                                            Nombre de quien firma {indice + 1}
                                        </Label>
                                        <Input
                                            id={`sorteo-${firmante.nombre}`}
                                            value={data[firmante.nombre]}
                                            maxLength={100}
                                            onChange={(e) =>
                                                setData(
                                                    firmante.nombre,
                                                    e.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors[firmante.nombre],
                                            )}
                                        />
                                        <InputError
                                            message={errors[firmante.nombre]}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor={`sorteo-${firmante.cargo}`}
                                        >
                                            Cargo
                                        </Label>
                                        <Input
                                            id={`sorteo-${firmante.cargo}`}
                                            value={data[firmante.cargo]}
                                            placeholder={
                                                firmante.cargoPorDefecto
                                            }
                                            maxLength={100}
                                            onChange={(e) =>
                                                setData(
                                                    firmante.cargo,
                                                    e.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors[firmante.cargo],
                                            )}
                                        />
                                        <InputError
                                            message={errors[firmante.cargo]}
                                        />
                                    </div>
                                </div>
                            ))}
                        </fieldset>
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
                            Guardar cambios
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
