import { Badge } from '@/components/ui/badge';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { premios as premiosRoute } from '@/routes';
import type { PremioItem, PremioListResponse } from '@/types/premios';
import { router } from '@inertiajs/react';

/** Un premio puede estar en varias instancias del mismo sorteo, e incluso en varios puestos de una. */
function agruparPorSorteo(premio: PremioItem) {
    const grupos = new Map<
        number,
        { nombre: string; instancias: Set<number>; puestos: string[] }
    >();

    for (const asignado of premio.sorteos ?? []) {
        const grupo = grupos.get(asignado.sorteo_id) ?? {
            nombre: asignado.nombre,
            instancias: new Set<number>(),
            puestos: [],
        };
        grupo.instancias.add(asignado.instancia_id);
        grupo.puestos.push(
            asignado.posicion === null
                ? asignado.instancia
                : `${asignado.instancia}, ${asignado.posicion}.º puesto`,
        );
        grupos.set(asignado.sorteo_id, grupo);
    }

    return [...grupos].map(([sorteoId, { nombre, instancias, puestos }]) => ({
        sorteoId,
        nombre,
        instancias: instancias.size,
        detalle: puestos.join(' · '),
    }));
}

export default function PremioList({
    premios,
}: {
    premios?: PremioListResponse | null;
}) {
    const items: PremioItem[] = premios?.data ?? [];
    const hasItems = items.length > 0;
    const meta = premios?.meta;

    const goToPage = (page: number) =>
        router.get(premiosRoute.url(), { page }, { preserveScroll: true });

    return (
        <section aria-label="Lista de premios">
            {hasItems ? (
                <div className="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="px-4">Premio</TableHead>
                                <TableHead>Descripción</TableHead>
                                <TableHead>Sorteos</TableHead>
                                <TableHead className="px-4 text-right">
                                    Creado
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {items.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell className="px-4 py-3 font-medium">
                                        {item.nombre}
                                    </TableCell>
                                    <TableCell className="whitespace-normal text-muted-foreground">
                                        {item.descripcion ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-2">
                                            {agruparPorSorteo(item).map(
                                                (grupo) => (
                                                    <Badge
                                                        key={grupo.sorteoId}
                                                        variant="secondary"
                                                        title={grupo.detalle}
                                                    >
                                                        {grupo.nombre}:{' '}
                                                        {grupo.instancias === 1
                                                            ? '1 instancia'
                                                            : `${grupo.instancias} instancias`}
                                                    </Badge>
                                                ),
                                            )}
                                            {(item.sorteos ?? []).length ===
                                                0 && (
                                                <span className="text-muted-foreground">
                                                    Sin usar
                                                </span>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell className="px-4 text-right text-muted-foreground">
                                        {item.created_at
                                            ? new Date(
                                                  item.created_at,
                                              ).toLocaleDateString('es-AR')
                                            : '—'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">
                    No hay premios cargados.
                </p>
            )}

            {meta && meta.last_page > 1 && (
                <Pagination className="mt-4">
                    <PaginationContent>
                        <PaginationItem>
                            <PaginationPrevious
                                disabled={meta.current_page <= 1}
                                onClick={() => goToPage(meta.current_page - 1)}
                            />
                        </PaginationItem>
                        <PaginationItem>
                            <span className="px-4 text-sm text-muted-foreground">
                                Página {meta.current_page} de {meta.last_page}
                            </span>
                        </PaginationItem>
                        <PaginationItem>
                            <PaginationNext
                                disabled={meta.current_page >= meta.last_page}
                                onClick={() => goToPage(meta.current_page + 1)}
                            />
                        </PaginationItem>
                    </PaginationContent>
                </Pagination>
            )}
        </section>
    );
}
