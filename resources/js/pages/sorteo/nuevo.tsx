import InputError from '@/components/input-error';
import PageWrapper from '@/components/PageWrapper';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import sorteo from '@/routes/sorteo';
import type { BreadcrumbItem } from '@/types';
import type { Modalidad, TipoInstancia } from '@/types/sorteo';
import { Link, useForm } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { Plus, X } from 'lucide-react';
import DisenoSelect from './components/DisenoSelect';
import FechaPopover from './components/FechaPopover';
import ModalidadSelect from './components/ModalidadSelect';

interface InstanciaNueva {
    nombre: string;
    fecha_ejecucion: string;
    /** Solo en Poceada. */
    tipo: TipoInstancia;
    /** Solo en las diarias de Poceada, `Y-m-d`. */
    fecha_venta: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sorteos', href: '/sorteo' },
    { title: 'Nuevo', href: '/sorteo/nuevo' },
];

/** La siguiente instancia propone el día posterior, a la misma hora, y en Poceada una diaria del día de venta siguiente. */
function siguienteInstancia(instancias: InstanciaNueva[]): InstanciaNueva {
    const diaSiguiente = (fecha: string | undefined, formato: string) =>
        fecha ? format(addDays(parseISO(fecha), 1), formato) : '';
    const ultimaDiaria = instancias
        .filter((instancia) => instancia.tipo === 'diaria')
        .at(-1);

    return {
        nombre: `Instancia ${instancias.length + 1}`,
        fecha_ejecucion: diaSiguiente(
            instancias.at(-1)?.fecha_ejecucion,
            "yyyy-MM-dd'T'HH:mm",
        ),
        tipo: 'diaria',
        fecha_venta: diaSiguiente(ultimaDiaria?.fecha_venta, 'yyyy-MM-dd'),
    };
}

export default function NuevoSorteo() {
    const { data, setData, post, transform, processing, errors } = useForm<{
        nombre: string;
        descripcion: string;
        diseno: string | null;
        modalidad: Modalidad;
        instancias: InstanciaNueva[];
    }>({
        nombre: '',
        descripcion: '',
        diseno: null,
        modalidad: 'padron',
        instancias: [siguienteInstancia([])],
    });
    const errores = errors as Record<string, string | undefined>;
    const esPoceada = data.modalidad === 'poceada';

    const cambiarInstancia = (
        indice: number,
        cambio: Partial<InstanciaNueva>,
    ) =>
        setData(
            'instancias',
            data.instancias.map((instancia, i) =>
                i === indice ? { ...instancia, ...cambio } : instancia,
            ),
        );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        // El tipo y la fecha de venta solo existen en Poceada; la de una final no se usa
        transform((datos) => ({
            ...datos,
            instancias: datos.instancias.map(
                ({ nombre, fecha_ejecucion, tipo, fecha_venta }) =>
                    datos.modalidad === 'poceada'
                        ? {
                              nombre,
                              fecha_ejecucion,
                              tipo,
                              fecha_venta:
                                  tipo === 'diaria' ? fecha_venta : null,
                          }
                        : { nombre, fecha_ejecucion },
            ),
        }));
        post(sorteo.store.url());
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title="Nuevo sorteo"
                description={`Carga el nombre y sus fechas. ${esPoceada ? 'Los archivos de tickets' : 'El padrón'} y los premios se agregan después.`}
            >
                <form onSubmit={handleSubmit} className="max-w-3xl space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="nombre">Nombre</Label>
                        <Input
                            id="nombre"
                            value={data.nombre}
                            onChange={(e) => setData('nombre', e.target.value)}
                            placeholder="Ej.: Gran Sorteo Navideño"
                            aria-invalid={Boolean(errors.nombre)}
                            autoFocus
                        />
                        <InputError message={errors.nombre} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="descripcion">
                            Descripción (opcional)
                        </Label>
                        <Input
                            id="descripcion"
                            value={data.descripcion}
                            onChange={(e) =>
                                setData('descripcion', e.target.value)
                            }
                        />
                        <InputError message={errors.descripcion} />
                    </div>

                    <DisenoSelect
                        id="diseno"
                        value={data.diseno}
                        onChange={(diseno) => setData('diseno', diseno)}
                        error={errors.diseno}
                    />

                    <ModalidadSelect
                        id="modalidad"
                        value={data.modalidad}
                        onChange={(modalidad) =>
                            setData('modalidad', modalidad)
                        }
                        ayuda={
                            esPoceada
                                ? 'Se sortean tickets de la Poceada, cargados con un archivo .txt por día.'
                                : 'Se sortean cartones de un padrón de inscriptos cargado en CSV.'
                        }
                        error={errores.modalidad}
                    />

                    <section className="space-y-3">
                        <div>
                            <h2 className="text-lg font-semibold">
                                Instancias
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {esPoceada
                                    ? 'Una diaria por cada día de venta, con los tickets de ese día, y una final con los tickets de todos esos días. Puedes agregar más después.'
                                    : 'Carga una por cada fecha. Puedes agregar más después.'}
                            </p>
                        </div>

                        <InputError message={errores.instancias} />

                        <ul className="space-y-3">
                            {data.instancias.map((instancia, indice) => (
                                <li
                                    key={indice}
                                    className={cn(
                                        'grid gap-2 sm:grid-cols-[1fr_1fr_auto]',
                                        esPoceada && 'border-b pb-3',
                                    )}
                                >
                                    <div className="space-y-1">
                                        <Input
                                            aria-label={`Nombre de la instancia ${indice + 1}`}
                                            value={instancia.nombre}
                                            onChange={(e) =>
                                                cambiarInstancia(indice, {
                                                    nombre: e.target.value,
                                                })
                                            }
                                            aria-invalid={Boolean(
                                                errores[
                                                    `instancias.${indice}.nombre`
                                                ],
                                            )}
                                        />
                                        <InputError
                                            message={
                                                errores[
                                                    `instancias.${indice}.nombre`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <FechaPopover
                                            label={`Fecha de la instancia ${indice + 1}`}
                                            value={instancia.fecha_ejecucion}
                                            onChange={(fecha_ejecucion) =>
                                                cambiarInstancia(indice, {
                                                    fecha_ejecucion,
                                                })
                                            }
                                            invalid={Boolean(
                                                errores[
                                                    `instancias.${indice}.fecha_ejecucion`
                                                ],
                                            )}
                                        />
                                        <InputError
                                            message={
                                                errores[
                                                    `instancias.${indice}.fecha_ejecucion`
                                                ]
                                            }
                                        />
                                    </div>
                                    {esPoceada && (
                                        <TipoYFechaDeVenta
                                            indice={indice}
                                            instancia={instancia}
                                            errores={errores}
                                            onChange={(cambio) =>
                                                cambiarInstancia(indice, cambio)
                                            }
                                        />
                                    )}
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Quitar la instancia ${indice + 1}`}
                                        onClick={() =>
                                            setData(
                                                'instancias',
                                                data.instancias.filter(
                                                    (_, i) => i !== indice,
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                </li>
                            ))}
                        </ul>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setData('instancias', [
                                        ...data.instancias,
                                        siguienteInstancia(data.instancias),
                                    ])
                                }
                            >
                                <Plus />
                                Agregar otra
                            </Button>
                            <span className="text-sm text-muted-foreground">
                                {esPoceada
                                    ? 'Propone el día siguiente a la misma hora, con el día de venta siguiente.'
                                    : 'Propone el día siguiente a la misma hora.'}
                            </span>
                        </div>
                    </section>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            Crear y continuar
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <Link href="/sorteo">Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </PageWrapper>
        </AppLayout>
    );
}

interface TipoYFechaDeVentaProps {
    indice: number;
    instancia: InstanciaNueva;
    errores: Record<string, string | undefined>;
    onChange: (cambio: Partial<InstanciaNueva>) => void;
}

/** En Poceada: si la instancia es una diaria (con su día de venta) o la final. */
function TipoYFechaDeVenta({
    indice,
    instancia,
    errores,
    onChange,
}: TipoYFechaDeVentaProps) {
    const errorTipo = errores[`instancias.${indice}.tipo`];
    const errorFecha = errores[`instancias.${indice}.fecha_venta`];

    return (
        <div className="space-y-1 sm:order-last sm:col-span-2">
            <div className="flex flex-wrap items-center gap-2">
                <Label
                    htmlFor={`tipo-${indice}`}
                    className="font-normal text-muted-foreground"
                >
                    Tipo
                </Label>
                <Select
                    value={instancia.tipo}
                    onValueChange={(tipo) =>
                        onChange({ tipo: tipo as TipoInstancia })
                    }
                >
                    <SelectTrigger
                        id={`tipo-${indice}`}
                        className="w-32"
                        aria-label={`Tipo de la instancia ${indice + 1}`}
                        aria-invalid={Boolean(errorTipo)}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="diaria">Diaria</SelectItem>
                        <SelectItem value="final">Final</SelectItem>
                    </SelectContent>
                </Select>
                {instancia.tipo === 'diaria' ? (
                    <>
                        <Label
                            htmlFor={`fecha-venta-${indice}`}
                            className="font-normal text-muted-foreground"
                        >
                            Fecha de venta
                        </Label>
                        <Input
                            id={`fecha-venta-${indice}`}
                            type="date"
                            aria-label={`Fecha de venta de la instancia ${indice + 1}`}
                            className="w-44"
                            value={instancia.fecha_venta}
                            onChange={(e) =>
                                onChange({ fecha_venta: e.target.value })
                            }
                            aria-invalid={Boolean(errorFecha)}
                        />
                    </>
                ) : (
                    <span className="text-sm text-muted-foreground">
                        Con los tickets confirmados de los días con diaria.
                    </span>
                )}
            </div>
            <InputError message={errorTipo} />
            {instancia.tipo === 'diaria' && <InputError message={errorFecha} />}
        </div>
    );
}
