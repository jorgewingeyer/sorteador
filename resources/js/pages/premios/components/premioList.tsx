import PageSection from "@/components/PageSection";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import type { PremioListResponse, PremioItem } from "@/types/premios";
import { Badge } from "@/components/ui/badge";
import { Pagination, PaginationContent, PaginationItem, PaginationNext, PaginationPrevious } from "@/components/ui/pagination";
import { router } from "@inertiajs/react";
import { premios as premiosRoute } from "@/routes";

export default function PremioList({ premios }: { premios?: PremioListResponse | null }) {
    const items: PremioItem[] = premios?.data ?? [];
    const hasItems = items.length > 0;
    const meta = premios?.meta;

    const goToPage = (page: number) => router.get(premiosRoute.url(), { page }, { preserveScroll: true });

    return (
        <PageSection
            title="Lista de Premios"
            description="Aquí puedes ver la lista de premios disponibles para sorteo."
            size="large"
        >
            {hasItems ? (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Premio</TableHead>
                            <TableHead>Descripción</TableHead>
                            <TableHead>Sorteos</TableHead>
                            <TableHead className="text-right">Creado</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="font-medium">{item.nombre}</TableCell>
                                <TableCell className="text-muted-foreground">{item.descripcion ?? "—"}</TableCell>
                                <TableCell>
                                    <div className="flex flex-wrap gap-2">
                                        {(item.sorteos ?? []).map((s) => (
                                            <Badge key={s.id} variant="secondary">
                                                {s.nombre} · {s.instancia} {s.posicion != null ? `#${s.posicion}` : ''}
                                            </Badge>
                                        ))}
                                        {(item.sorteos ?? []).length === 0 && (
                                            <Badge variant="outline">Sin sorteos</Badge>
                                        )}
                                    </div>
                                </TableCell>
                                <TableCell className="text-right text-muted-foreground">{item.created_at ? new Date(item.created_at).toLocaleDateString("es-AR") : "—"}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            ) : (
                <div className="text-sm text-muted-foreground">No hay premios cargados.</div>
            )}

            {meta && meta.last_page > 1 && (
                <Pagination className="mt-4">
                    <PaginationContent>
                        <PaginationItem>
                            <PaginationPrevious
                                onClick={() => meta.current_page > 1 && goToPage(meta.current_page - 1)}
                                className={meta.current_page <= 1 ? "pointer-events-none opacity-50" : "cursor-pointer"}
                            />
                        </PaginationItem>
                        <PaginationItem>
                            <span className="px-4 text-sm text-muted-foreground">
                                Página {meta.current_page} de {meta.last_page}
                            </span>
                        </PaginationItem>
                        <PaginationItem>
                            <PaginationNext
                                onClick={() => meta.current_page < meta.last_page && goToPage(meta.current_page + 1)}
                                className={meta.current_page >= meta.last_page ? "pointer-events-none opacity-50" : "cursor-pointer"}
                            />
                        </PaginationItem>
                    </PaginationContent>
                </Pagination>
            )}
        </PageSection>
    );
}
