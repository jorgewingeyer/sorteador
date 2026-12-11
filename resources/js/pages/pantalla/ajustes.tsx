import InputError from '@/components/input-error';
import PageWrapper from '@/components/PageWrapper';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { update, vistaPrevia } from '@/routes/pantalla';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pantalla', href: '/pantalla' },
];

interface AjustesProps {
    ajustes: { diseno: string; sonido: boolean };
    enPantalla: {
        sorteo: string | null;
        diseno: string;
        origen: 'sorteo' | 'general';
    };
}

/** Diseño general y sonido de la pantalla pública. */
export default function Ajustes({ ajustes, enPantalla }: AjustesProps) {
    const { disenosPantalla } = usePage<SharedData>().props;
    const { data, setData, put, processing, errors, recentlySuccessful } =
        useForm(ajustes);

    const nombreDe = (valor: string) =>
        disenosPantalla.find((diseno) => diseno.value === valor)?.label ??
        valor;

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(update.url(), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title="Pantalla"
                description="Cómo se ve la pantalla pública del sorteo."
            >
                <Card className="max-w-2xl">
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="diseno-general">
                                    Diseño general
                                </Label>
                                <Select
                                    value={data.diseno}
                                    onValueChange={(valor) =>
                                        setData('diseno', valor)
                                    }
                                >
                                    <SelectTrigger
                                        id="diseno-general"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {disenosPantalla.map((diseno) => (
                                            <SelectItem
                                                key={diseno.value}
                                                value={diseno.value}
                                            >
                                                {diseno.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    Se usa cuando el sorteo activo no tiene uno
                                    propio.
                                </p>
                                <InputError message={errors.diseno} />
                            </div>

                            <div className="flex items-center justify-between gap-4">
                                <div className="grid gap-1">
                                    <Label htmlFor="sonido">
                                        Sonido de la pantalla
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        Vale para todas las pantallas y todos
                                        los diseños.
                                    </p>
                                </div>
                                <Switch
                                    id="sonido"
                                    checked={data.sonido}
                                    onCheckedChange={(valor) =>
                                        setData('sonido', valor)
                                    }
                                />
                            </div>
                            <InputError message={errors.sonido} />

                            <p className="rounded-md bg-muted px-4 py-3 text-sm">
                                {enPantalla.sorteo ? (
                                    <>
                                        Ahora en pantalla:{' '}
                                        <strong>{enPantalla.sorteo}</strong> con
                                        «{nombreDe(enPantalla.diseno)}» (
                                        {enPantalla.origen === 'sorteo'
                                            ? 'diseño del sorteo'
                                            : 'diseño general'}
                                        ).
                                    </>
                                ) : (
                                    <>
                                        No hay sorteo activo. La pantalla
                                        muestra «{nombreDe(enPantalla.diseno)}».
                                    </>
                                )}
                            </p>

                            <div className="grid gap-2">
                                <Label>Vista previa</Label>
                                <p className="text-sm text-muted-foreground">
                                    Abre el diseño en una pestaña nueva con un
                                    sorteo de muestra. No afecta la pantalla al
                                    aire.
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {disenosPantalla.map((diseno) => (
                                        <Button
                                            key={diseno.value}
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={vistaPrevia.url(
                                                    diseno.value,
                                                )}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {diseno.label}
                                            </a>
                                        </Button>
                                    ))}
                                </div>
                            </div>

                            <div className="flex items-center justify-end gap-4">
                                {recentlySuccessful && (
                                    <p className="text-sm text-muted-foreground">
                                        Guardado.
                                    </p>
                                )}
                                <Button type="submit" disabled={processing}>
                                    Guardar
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </PageWrapper>
        </AppLayout>
    );
}
