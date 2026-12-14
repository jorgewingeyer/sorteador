import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { mostrarError } from '@/lib/mensajes';
import instancias from '@/routes/instancias';
import type { PremioItem } from '@/types/premios';
import type { PremioConAvance } from '@/types/sorteo';
import { router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    instanciaId: number;
    premios: PremioConAvance[];
    availablePremios: PremioItem[];
    isFinalizada: boolean;
}

export default function InstanciaPremiosForm({
    instanciaId,
    premios,
    availablePremios,
    isFinalizada,
}: Props) {
    const [agregando, setAgregando] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm<{
            premio_id: string;
            posicion: string;
            cantidad: string;
            error?: string;
        }>({ premio_id: '', posicion: '', cantidad: '1' });

    const cerrar = () => {
        setAgregando(false);
        reset();
        clearErrors();
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(instancias.premios.add.url({ instancia: instanciaId }), {
            onSuccess: cerrar,
            preserveScroll: true,
        });
    };

    const handleRemove = (premio: PremioConAvance) => {
        if (!confirm('¿Estás seguro de quitar este premio?')) return;
        router.delete(
            instancias.premios.remove.url({ instancia: instanciaId }),
            {
                data: {
                    premio_id: premio.premio_id,
                    posicion: premio.posicion,
                },
                preserveScroll: true,
                onError: (errors) =>
                    mostrarError(
                        errors.error ??
                            errors.posicion ??
                            'No se pudo quitar el premio.',
                    ),
            },
        );
    };

    return (
        <Card>
            <CardContent>
                <div className="flex flex-wrap items-center justify-between gap-3 pb-3">
                    <h2 className="text-lg font-semibold">Premios</h2>
                    {!isFinalizada && !agregando && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setAgregando(true)}
                        >
                            <Plus />
                            Agregar premio
                        </Button>
                    )}
                </div>

                {agregando && (
                    <form
                        onSubmit={handleSubmit}
                        className="mb-4 grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-[1fr_7rem_7rem_auto] sm:items-start"
                    >
                        <div className="space-y-1">
                            <Label htmlFor="asignar-premio">Premio</Label>
                            <Select
                                value={data.premio_id}
                                onValueChange={(value) =>
                                    setData('premio_id', value)
                                }
                            >
                                <SelectTrigger
                                    id="asignar-premio"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Seleccionar premio" />
                                </SelectTrigger>
                                <SelectContent>
                                    {availablePremios.map((premio) => (
                                        <SelectItem
                                            key={premio.id}
                                            value={String(premio.id)}
                                        >
                                            {premio.nombre}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.premio_id} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="asignar-posicion">Puesto</Label>
                            <Input
                                id="asignar-posicion"
                                type="number"
                                min={1}
                                value={data.posicion}
                                onChange={(e) =>
                                    setData('posicion', e.target.value)
                                }
                            />
                            <InputError message={errors.posicion} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="asignar-cantidad">Cantidad</Label>
                            <Input
                                id="asignar-cantidad"
                                type="number"
                                min={1}
                                value={data.cantidad}
                                onChange={(e) =>
                                    setData('cantidad', e.target.value)
                                }
                            />
                            <InputError message={errors.cantidad} />
                        </div>
                        <div className="flex gap-2 sm:pt-6">
                            <Button type="submit" disabled={processing}>
                                Asignar
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={cerrar}
                            >
                                Cancelar
                            </Button>
                        </div>
                        <InputError
                            message={errors.error}
                            className="sm:col-span-4"
                        />
                    </form>
                )}

                {premios.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No hay premios asignados a esta instancia.
                    </p>
                )}

                <ul>
                    {premios.map((premio) => (
                        <li
                            key={premio.posicion}
                            className="grid grid-cols-[2.5rem_1fr_auto] items-center gap-x-4 gap-y-1 border-t py-3 text-sm sm:grid-cols-[3rem_1fr_9rem_6rem]"
                        >
                            <strong className="font-semibold">
                                {premio.posicion}.º
                            </strong>
                            <div className="min-w-0">
                                <div className="break-words">
                                    {premio.nombre}
                                </div>
                                {premio.descripcion && (
                                    <div className="text-xs break-words text-muted-foreground">
                                        {premio.descripcion}
                                    </div>
                                )}
                            </div>
                            <span className="order-4 col-span-2 col-start-2 text-muted-foreground sm:order-none sm:col-span-1 sm:col-start-auto">
                                {premio.sorteados} de {premio.cantidad}{' '}
                                {premio.cantidad === 1
                                    ? 'sorteado'
                                    : 'sorteados'}
                            </span>
                            <div className="text-right">
                                {!isFinalizada &&
                                    (premio.sorteados > 0 ? (
                                        <span className="text-xs text-muted-foreground">
                                            Ya empezó
                                        </span>
                                    ) : (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive hover:text-destructive dark:text-red-300"
                                            aria-label={`Quitar ${premio.nombre}`}
                                            onClick={() => handleRemove(premio)}
                                        >
                                            Quitar
                                        </Button>
                                    ))}
                            </div>
                        </li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}
