import InputError from '@/components/input-error';
import PageWrapper from '@/components/PageWrapper';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import sorteoRoutes from '@/routes/sorteo';
import type { BreadcrumbItem } from '@/types';
import type { SorteoItem } from '@/types/sorteo';
import { Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface PremioElegido {
    premio_id: number | null;
    nombre: string;
    cantidad: number | string;
}

interface InstanciaConPremios {
    id: number;
    nombre: string;
    editable: boolean;
    premios: PremioElegido[];
}

interface PremiosProps {
    sorteo: SorteoItem;
    instancias: InstanciaConPremios[];
    catalogo: Array<{ id: number; nombre: string }>;
    instanciaId: number | null;
}

const MAX_SUGERENCIAS = 6;
const normalizar = (texto: string) => texto.trim().toLocaleLowerCase('es');
const mismosPremios = (a: InstanciaConPremios, b: InstanciaConPremios) =>
    JSON.stringify(a.premios) === JSON.stringify(b.premios);

/**
 * Parte de los premios ya cargados. Se marcan las instancias que los comparten y las que no tienen,
 * para no pisar sin querer las que tienen otros.
 */
function valoresIniciales(
    instancias: InstanciaConPremios[],
    instanciaId: number | null,
) {
    const editables = instancias.filter((instancia) => instancia.editable);
    const pedida = editables.find((instancia) => instancia.id === instanciaId);
    const base =
        (pedida && pedida.premios.length > 0 ? pedida : undefined) ??
        editables.find((instancia) => instancia.premios.length > 0) ??
        instancias.find((instancia) => instancia.premios.length > 0);
    const marcadas = pedida
        ? [pedida]
        : editables.filter(
              (instancia) =>
                  instancia.premios.length === 0 ||
                  (base && mismosPremios(instancia, base)),
          );

    return {
        instancias: marcadas.map((instancia) => instancia.id),
        premios: base?.premios ?? [],
    };
}

export default function PremiosDelSorteo({
    sorteo,
    instancias,
    catalogo,
    instanciaId,
}: PremiosProps) {
    const { data, setData, put, processing, errors } = useForm<{
        instancias: number[];
        premios: PremioElegido[];
    }>(valoresIniciales(instancias, instanciaId));
    const errores = errors as Record<string, string | undefined>;
    const [texto, setTexto] = useState('');

    const buscado = normalizar(texto);
    const exacto = catalogo.find(
        (premio) => normalizar(premio.nombre) === buscado,
    );
    const sugerencias =
        buscado === ''
            ? []
            : catalogo
                  .filter((premio) =>
                      normalizar(premio.nombre).includes(buscado),
                  )
                  .slice(0, MAX_SUGERENCIAS);
    const quedanSinMarcar = instancias.filter(
        (instancia) =>
            instancia.editable &&
            instancia.premios.length > 0 &&
            !data.instancias.includes(instancia.id),
    );

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sorteos', href: '/sorteo' },
        { title: sorteo.nombre, href: `/sorteo/${sorteo.id}` },
        { title: 'Premios', href: `/sorteo/${sorteo.id}/premios` },
    ];

    const agregar = (premio_id: number | null, nombre: string) => {
        if (nombre.trim() === '') return;
        setData('premios', [
            ...data.premios,
            { premio_id, nombre: nombre.trim(), cantidad: 1 },
        ]);
        setTexto('');
    };

    const mover = (indice: number, destino: number) => {
        const premios = [...data.premios];
        [premios[indice], premios[destino]] = [
            premios[destino],
            premios[indice],
        ];
        setData('premios', premios);
    };

    const marcar = (id: number, marcada: boolean) =>
        setData(
            'instancias',
            marcada
                ? [...data.instancias, id]
                : data.instancias.filter((otra) => otra !== id),
        );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(sorteoRoutes.premios.update.url(sorteo.id), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper title="Premios" description={sorteo.nombre}>
                <form onSubmit={handleSubmit} className="max-w-4xl space-y-6">
                    {errores.error && (
                        <Alert variant="destructive">
                            <AlertDescription>{errores.error}</AlertDescription>
                        </Alert>
                    )}

                    <fieldset className="space-y-2">
                        <legend className="font-medium">Aplicar a</legend>
                        <div className="flex flex-wrap gap-x-6 gap-y-2">
                            {instancias.map((instancia) => (
                                <Label
                                    key={instancia.id}
                                    className="flex items-center gap-2 py-1 font-normal"
                                >
                                    <Checkbox
                                        checked={data.instancias.includes(
                                            instancia.id,
                                        )}
                                        disabled={!instancia.editable}
                                        onCheckedChange={(marcada) =>
                                            marcar(
                                                instancia.id,
                                                marcada === true,
                                            )
                                        }
                                    />
                                    <span
                                        className={
                                            instancia.editable
                                                ? undefined
                                                : 'text-muted-foreground'
                                        }
                                    >
                                        {instancia.nombre}
                                    </span>
                                </Label>
                            ))}
                        </div>
                        {instancias.some(
                            (instancia) => !instancia.editable,
                        ) && (
                            <p className="text-sm text-muted-foreground">
                                Las instancias que ya tienen ganadores no se
                                pueden elegir.
                            </p>
                        )}
                        {quedanSinMarcar.length > 0 && (
                            <p className="text-sm text-muted-foreground">
                                Conservan sus premios:{' '}
                                {quedanSinMarcar
                                    .map((instancia) => instancia.nombre)
                                    .join(', ')}
                                .
                            </p>
                        )}
                        <InputError
                            message={
                                errores.instancias ?? errores['instancias.0']
                            }
                        />
                    </fieldset>

                    <section
                        aria-label="Premios a sortear"
                        className="rounded-xl border"
                    >
                        {data.premios.length === 0 && (
                            <p className="px-5 py-4 text-sm text-muted-foreground">
                                Todavía no hay premios.
                            </p>
                        )}
                        <ol>
                            {data.premios.map((premio, indice) => (
                                <li
                                    key={`${premio.premio_id ?? premio.nombre}-${indice}`}
                                    className="border-b px-5 py-3"
                                >
                                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                                        <strong className="w-10 text-lg font-semibold">
                                            {indice + 1}.º
                                        </strong>
                                        <span className="min-w-40 flex-1 font-medium">
                                            {premio.nombre}
                                        </span>
                                        <Label className="flex items-center gap-2 font-normal">
                                            <span className="text-sm text-muted-foreground">
                                                Cantidad
                                            </span>
                                            <Input
                                                type="number"
                                                min={1}
                                                className="w-20"
                                                aria-label={`Cantidad de ${premio.nombre}`}
                                                value={premio.cantidad}
                                                onChange={(e) =>
                                                    setData(
                                                        'premios',
                                                        data.premios.map(
                                                            (otro, i) =>
                                                                i === indice
                                                                    ? {
                                                                          ...otro,
                                                                          cantidad:
                                                                              e
                                                                                  .target
                                                                                  .value,
                                                                      }
                                                                    : otro,
                                                        ),
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    errores[
                                                        `premios.${indice}.cantidad`
                                                    ],
                                                )}
                                            />
                                        </Label>
                                        <div className="flex">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Subir ${premio.nombre}`}
                                                disabled={indice === 0}
                                                onClick={() =>
                                                    mover(indice, indice - 1)
                                                }
                                            >
                                                <ArrowUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Bajar ${premio.nombre}`}
                                                disabled={
                                                    indice ===
                                                    data.premios.length - 1
                                                }
                                                onClick={() =>
                                                    mover(indice, indice + 1)
                                                }
                                            >
                                                <ArrowDown />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Quitar ${premio.nombre}`}
                                                onClick={() =>
                                                    setData(
                                                        'premios',
                                                        data.premios.filter(
                                                            (_, i) =>
                                                                i !== indice,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    </div>
                                    <InputError
                                        message={
                                            errores[
                                                `premios.${indice}.cantidad`
                                            ] ??
                                            errores[
                                                `premios.${indice}.nombre`
                                            ] ??
                                            errores[
                                                `premios.${indice}.premio_id`
                                            ]
                                        }
                                    />
                                </li>
                            ))}
                        </ol>
                        <div className="space-y-2 px-5 py-4">
                            <Label
                                htmlFor="agregar-premio"
                                className="font-normal text-muted-foreground"
                            >
                                Agregar premio: escribe para buscarlo en el
                                catálogo o crear uno nuevo
                            </Label>
                            <Input
                                id="agregar-premio"
                                value={texto}
                                autoComplete="off"
                                onChange={(e) => setTexto(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key !== 'Enter') return;
                                    e.preventDefault();
                                    agregar(
                                        exacto?.id ?? null,
                                        exacto?.nombre ?? texto,
                                    );
                                }}
                            />
                            {buscado !== '' && (
                                <ul className="divide-y rounded-lg border bg-muted/40">
                                    {sugerencias.map((premio) => (
                                        <li key={premio.id}>
                                            <button
                                                type="button"
                                                className="w-full px-3 py-2 text-left text-sm hover:bg-accent"
                                                onClick={() =>
                                                    agregar(
                                                        premio.id,
                                                        premio.nombre,
                                                    )
                                                }
                                            >
                                                {premio.nombre}
                                            </button>
                                        </li>
                                    ))}
                                    {!exacto && (
                                        <li>
                                            <button
                                                type="button"
                                                className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-accent"
                                                onClick={() =>
                                                    agregar(null, texto)
                                                }
                                            >
                                                <Plus className="size-4" />
                                                Crear “{texto.trim()}”
                                            </button>
                                        </li>
                                    )}
                                </ul>
                            )}
                            <InputError message={errores.premios} />
                        </div>
                    </section>

                    <p className="text-sm text-muted-foreground">
                        Se sortea del último puesto al primero.
                    </p>

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                data.instancias.length === 0 ||
                                data.premios.length === 0
                            }
                        >
                            {data.instancias.length === 1
                                ? 'Guardar en 1 instancia'
                                : `Guardar en ${data.instancias.length} instancias`}
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <Link href={sorteoRoutes.show.url(sorteo.id)}>
                                Cancelar
                            </Link>
                        </Button>
                    </div>
                </form>
            </PageWrapper>
        </AppLayout>
    );
}
