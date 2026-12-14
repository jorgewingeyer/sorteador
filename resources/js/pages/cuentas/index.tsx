import PageWrapper from '@/components/PageWrapper';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import cuentasRoutes from '@/routes/cuentas';
import { type BreadcrumbItem } from '@/types';
import type { ContrasenaParaEntregar, Cuenta } from '@/types/cuentas';
import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import CambiarEstadoDialog from './components/CambiarEstadoDialog';
import ContrasenaGeneradaDialog from './components/ContrasenaGeneradaDialog';
import NuevaCuentaDialog from './components/NuevaCuentaDialog';
import RestablecerContrasenaDialog from './components/RestablecerContrasenaDialog';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Cuentas',
        href: cuentasRoutes.index().url,
    },
];

interface CuentasProps {
    cuentas: Cuenta[];
}

function EstadoDeLaCuenta({ cuenta }: { cuenta: Cuenta }) {
    return (
        <div className="flex flex-wrap gap-2">
            {cuenta.desactivada_en ? (
                <Badge
                    variant="destructive"
                    title={`Desde el ${cuenta.desactivada_en}`}
                >
                    Desactivada
                </Badge>
            ) : (
                <Badge variant="secondary">Activa</Badge>
            )}
            {cuenta.debe_cambiar_contrasena && (
                <Badge variant="outline">Debe cambiar la contraseña</Badge>
            )}
        </div>
    );
}

export default function Cuentas({ cuentas }: CuentasProps) {
    const [creando, setCreando] = useState(false);
    const [aRestablecer, setARestablecer] = useState<Cuenta | null>(null);
    const [aCambiarEstado, setACambiarEstado] = useState<Cuenta | null>(null);
    const [entrega, setEntrega] = useState<ContrasenaParaEntregar | null>(null);

    const mostrarContrasena = (
        titulo: string,
        cuenta: Cuenta,
        contrasena: string,
    ) => {
        setEntrega({
            titulo,
            nombre: cuenta.nombre,
            correo: cuenta.correo,
            contrasena,
        });
        router.reload({ only: ['cuentas'] });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Cuentas" />
            <PageWrapper
                title="Cuentas"
                description="Quiénes pueden ingresar al panel. Cada alta, restablecimiento, desactivación y reactivación queda registrada con quién la hizo."
                action={
                    <Button
                        className="mt-4 sm:mt-0"
                        onClick={() => setCreando(true)}
                    >
                        <Plus />
                        Nueva cuenta
                    </Button>
                }
            >
                <section aria-label="Lista de cuentas">
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="px-4">
                                        Nombre
                                    </TableHead>
                                    <TableHead>Correo</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Dos pasos</TableHead>
                                    <TableHead>Alta</TableHead>
                                    <TableHead className="px-4 text-right">
                                        Acciones
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {cuentas.map((cuenta) => (
                                    <TableRow key={cuenta.id}>
                                        <TableCell className="px-4 py-3 font-medium">
                                            <div className="flex flex-wrap items-center gap-2">
                                                {cuenta.nombre}
                                                {cuenta.es_administrador && (
                                                    <Badge>Administrador</Badge>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {cuenta.correo}
                                        </TableCell>
                                        <TableCell>
                                            <EstadoDeLaCuenta cuenta={cuenta} />
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {cuenta.dos_pasos ? 'Sí' : 'No'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {cuenta.creada_en ?? '—'}
                                        </TableCell>
                                        <TableCell className="px-4 text-right">
                                            {cuenta.es_administrador ? (
                                                <span className="text-sm text-muted-foreground">
                                                    Usa Ajustes
                                                </span>
                                            ) : (
                                                <div className="flex justify-end gap-2">
                                                    {cuenta.desactivada_en ===
                                                        null && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setARestablecer(
                                                                    cuenta,
                                                                )
                                                            }
                                                        >
                                                            Restablecer
                                                            contraseña
                                                        </Button>
                                                    )}
                                                    <Button
                                                        size="sm"
                                                        variant={
                                                            cuenta.desactivada_en
                                                                ? 'outline'
                                                                : 'ghost'
                                                        }
                                                        onClick={() =>
                                                            setACambiarEstado(
                                                                cuenta,
                                                            )
                                                        }
                                                    >
                                                        {cuenta.desactivada_en
                                                            ? 'Reactivar'
                                                            : 'Desactivar'}
                                                    </Button>
                                                </div>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </section>

                <NuevaCuentaDialog
                    open={creando}
                    onOpenChange={setCreando}
                    onCreada={(cuenta, contrasena) =>
                        mostrarContrasena('Cuenta creada', cuenta, contrasena)
                    }
                />
                <RestablecerContrasenaDialog
                    cuenta={aRestablecer}
                    onClose={() => setARestablecer(null)}
                    onRestablecida={(cuenta, contrasena) =>
                        mostrarContrasena(
                            'Contraseña restablecida',
                            cuenta,
                            contrasena,
                        )
                    }
                />
                <CambiarEstadoDialog
                    cuenta={aCambiarEstado}
                    onClose={() => setACambiarEstado(null)}
                />
                <ContrasenaGeneradaDialog
                    entrega={entrega}
                    onClose={() => setEntrega(null)}
                />
            </PageWrapper>
        </AppLayout>
    );
}
