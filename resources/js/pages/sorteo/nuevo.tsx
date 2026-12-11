import InputError from '@/components/input-error';
import PageWrapper from '@/components/PageWrapper';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import sorteo from '@/routes/sorteo';
import type { BreadcrumbItem } from '@/types';
import { Link, useForm } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { Plus, X } from 'lucide-react';
import DisenoSelect from './components/DisenoSelect';
import FechaPopover from './components/FechaPopover';

interface InstanciaNueva {
    nombre: string;
    fecha_ejecucion: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sorteos', href: '/sorteo' },
    { title: 'Nuevo', href: '/sorteo/nuevo' },
];

/** La siguiente instancia propone el día posterior, a la misma hora. */
function siguienteInstancia(instancias: InstanciaNueva[]): InstanciaNueva {
    const anterior = instancias.at(-1)?.fecha_ejecucion;

    return {
        nombre: `Instancia ${instancias.length + 1}`,
        fecha_ejecucion: anterior ? format(addDays(parseISO(anterior), 1), "yyyy-MM-dd'T'HH:mm") : '',
    };
}

export default function NuevoSorteo() {
    const { data, setData, post, processing, errors } = useForm<{ nombre: string; descripcion: string; diseno: string | null; instancias: InstanciaNueva[] }>({
        nombre: '',
        descripcion: '',
        diseno: null,
        instancias: [siguienteInstancia([])],
    });
    const errores = errors as Record<string, string | undefined>;

    const cambiarInstancia = (indice: number, cambio: Partial<InstanciaNueva>) =>
        setData(
            'instancias',
            data.instancias.map((instancia, i) => (i === indice ? { ...instancia, ...cambio } : instancia)),
        );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(sorteo.store.url());
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper title="Nuevo sorteo" description="Carga el nombre y sus fechas. El padrón y los premios se agregan después.">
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
                        <Label htmlFor="descripcion">Descripción (opcional)</Label>
                        <Input id="descripcion" value={data.descripcion} onChange={(e) => setData('descripcion', e.target.value)} />
                        <InputError message={errors.descripcion} />
                    </div>

                    <DisenoSelect id="diseno" value={data.diseno} onChange={(diseno) => setData('diseno', diseno)} error={errors.diseno} />

                    <section className="space-y-3">
                        <div>
                            <h2 className="text-lg font-semibold">Instancias</h2>
                            <p className="text-sm text-muted-foreground">Carga una por cada fecha. Puedes agregar más después.</p>
                        </div>

                        <ul className="space-y-3">
                            {data.instancias.map((instancia, indice) => (
                                <li key={indice} className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                    <div className="space-y-1">
                                        <Input
                                            aria-label={`Nombre de la instancia ${indice + 1}`}
                                            value={instancia.nombre}
                                            onChange={(e) => cambiarInstancia(indice, { nombre: e.target.value })}
                                            aria-invalid={Boolean(errores[`instancias.${indice}.nombre`])}
                                        />
                                        <InputError message={errores[`instancias.${indice}.nombre`]} />
                                    </div>
                                    <div className="space-y-1">
                                        <FechaPopover
                                            label={`Fecha de la instancia ${indice + 1}`}
                                            value={instancia.fecha_ejecucion}
                                            onChange={(fecha_ejecucion) => cambiarInstancia(indice, { fecha_ejecucion })}
                                            invalid={Boolean(errores[`instancias.${indice}.fecha_ejecucion`])}
                                        />
                                        <InputError message={errores[`instancias.${indice}.fecha_ejecucion`]} />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Quitar la instancia ${indice + 1}`}
                                        onClick={() => setData('instancias', data.instancias.filter((_, i) => i !== indice))}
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
                                onClick={() => setData('instancias', [...data.instancias, siguienteInstancia(data.instancias)])}
                            >
                                <Plus />
                                Agregar otra
                            </Button>
                            <span className="text-sm text-muted-foreground">Propone el día siguiente a la misma hora.</span>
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
