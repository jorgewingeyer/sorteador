import PageSection from '@/components/PageSection';
import { ResetWinnersDialog } from '@/components/ResetWinnersDialog';
import { WinnerBadge } from '@/components/WinnerBadge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { participantes } from '@/routes';
import { SorteoItem } from '@/types/sorteo';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useCallback, useState } from 'react';

interface ParticipanteItem {
    id: number;
    sorteo_id: number;
    sorteo_nombre?: string;
    full_name: string;
    dni: string;
    phone: string;
    location: string;
    province: string;
    carton_number: string;
    ganador_en: number | null;
    created_at: string | null;
}

interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
}

export interface ParticipanteListResponse {
    data: ParticipanteItem[];
    meta?: PaginationMeta;
    status?: 'ok' | 'error';
    error?: { message: string };
}

interface SortableHeadProps {
    column: string;
    label: string;
    sort: string;
    direction: string;
    onSort: (column: string) => void;
}

/** Encabezado que ordena la tabla: el botón se usa con teclado y aria-sort anuncia el orden actual. */
function SortableHead({
    column,
    label,
    sort,
    direction,
    onSort,
}: SortableHeadProps) {
    const isActive = sort === column;
    const Icon = !isActive
        ? ArrowUpDown
        : direction === 'asc'
          ? ArrowUp
          : ArrowDown;

    return (
        <TableHead
            aria-sort={
                isActive
                    ? direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
        >
            <Button
                variant="ghost"
                size="sm"
                className="-ml-3 h-8"
                onClick={() => onSort(column)}
            >
                {label}
                <Icon
                    className={isActive ? 'size-4' : 'size-4 opacity-50'}
                    aria-hidden="true"
                />
            </Button>
        </TableHead>
    );
}

interface Props {
    initialSorteoId?: string | number | null;
    initialData?: ParticipanteListResponse;
    sorteos: SorteoItem[];
}

export default function ParticipantesList({
    initialSorteoId,
    initialData,
    sorteos,
}: Props) {
    // Extract query params from URL
    const searchParams = new URLSearchParams(window.location.search);
    const [q, setQ] = useState(searchParams.get('q') || '');
    const [sorteoId] = useState(
        initialSorteoId
            ? String(initialSorteoId)
            : searchParams.get('sorteo_id') || '',
    );
    const [ganadorStatus, setGanadorStatus] = useState(
        searchParams.get('ganador_status') || '',
    );
    const [sort, setSort] = useState(searchParams.get('sort') || 'created_at');
    const [direction, setDirection] = useState(
        searchParams.get('direction') || 'desc',
    );

    // Debounce search input
    const [qInput, setQInput] = useState(q);

    const applyFilters = useCallback(
        (newParams: Record<string, string | number | null | undefined>) => {
            router.get(
                participantes.url(),
                {
                    sorteo_id: sorteoId,
                    q: qInput,
                    ganador_status: ganadorStatus,
                    sort,
                    direction,
                    ...newParams,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        },
        [sorteoId, qInput, ganadorStatus, sort, direction],
    );

    const handlePageChange = (page: number) => {
        applyFilters({ page });
    };

    const handleSort = (column: string) => {
        const newDirection =
            sort === column && direction === 'asc' ? 'desc' : 'asc';
        setSort(column);
        setDirection(newDirection);
        applyFilters({ sort: column, direction: newDirection });
    };

    const handleSearch = () => {
        setQ(qInput);
        applyFilters({ q: qInput, page: 1 });
    };

    const items = initialData?.data || [];
    const meta = initialData?.meta;

    return (
        <PageSection
            title="Listado de Inscriptos"
            description="Listado completo de personas inscriptas al sorteo."
            size="full"
        >
            <div className="space-y-4">
                <div className="flex flex-col justify-between gap-4 md:flex-row">
                    <div className="flex flex-1 flex-col gap-2 md:flex-row">
                        <div className="flex w-full gap-2 md:w-auto">
                            <Input
                                aria-label="Buscar inscriptos"
                                placeholder="Buscar por nombre, DNI o cartón..."
                                value={qInput}
                                onChange={(e) => setQInput(e.target.value)}
                                onKeyDown={(e) =>
                                    e.key === 'Enter' && handleSearch()
                                }
                                className="w-full md:w-64"
                            />
                            <Button variant="secondary" onClick={handleSearch}>
                                Buscar
                            </Button>
                        </div>

                        <Select
                            value={ganadorStatus}
                            onValueChange={(v) => {
                                setGanadorStatus(v === 'all' ? '' : v);
                                applyFilters({
                                    ganador_status: v === 'all' ? '' : v,
                                    page: 1,
                                });
                            }}
                        >
                            <SelectTrigger
                                className="w-full md:w-48"
                                aria-label="Filtrar por estado"
                            >
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="ganador">
                                    Ganadores
                                </SelectItem>
                                <SelectItem value="no_ganador">
                                    No ganadores
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="flex items-center gap-2">
                        <ResetWinnersDialog
                            sorteos={sorteos}
                            defaultSorteoId={sorteoId}
                        />
                    </div>
                </div>

                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead
                                    column="full_name"
                                    label="Nombre"
                                    sort={sort}
                                    direction={direction}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="dni"
                                    label="DNI"
                                    sort={sort}
                                    direction={direction}
                                    onSort={handleSort}
                                />
                                <TableHead>Teléfono</TableHead>
                                <TableHead>Ubicación</TableHead>
                                <SortableHead
                                    column="carton_number"
                                    label="Nº Cartón"
                                    sort={sort}
                                    direction={direction}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="created_at"
                                    label="Fecha"
                                    sort={sort}
                                    direction={direction}
                                    onSort={handleSort}
                                />
                                <TableHead>Estado</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {items.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={7}
                                        className="h-24 text-center"
                                    >
                                        No se encontraron inscriptos.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                items.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="font-medium">
                                            {item.full_name}
                                        </TableCell>
                                        <TableCell>{item.dni}</TableCell>
                                        <TableCell>{item.phone}</TableCell>
                                        <TableCell>
                                            {item.location && item.province
                                                ? `${item.location}, ${item.province}`
                                                : item.location ||
                                                  item.province ||
                                                  '-'}
                                        </TableCell>
                                        <TableCell>
                                            {item.carton_number}
                                        </TableCell>
                                        <TableCell>
                                            {item.created_at
                                                ? new Date(
                                                      item.created_at,
                                                  ).toLocaleDateString()
                                                : '-'}
                                        </TableCell>
                                        <TableCell>
                                            <WinnerBadge
                                                ganadorEn={item.ganador_en}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>

                {meta && meta.last_page > 1 && (
                    <Pagination>
                        <PaginationContent>
                            <PaginationItem>
                                <PaginationPrevious
                                    disabled={meta.current_page <= 1}
                                    onClick={() =>
                                        handlePageChange(meta.current_page - 1)
                                    }
                                />
                            </PaginationItem>

                            <PaginationItem>
                                <span className="px-4 text-sm text-muted-foreground">
                                    Página {meta.current_page} de{' '}
                                    {meta.last_page}
                                </span>
                            </PaginationItem>

                            <PaginationItem>
                                <PaginationNext
                                    disabled={
                                        meta.current_page >= meta.last_page
                                    }
                                    onClick={() =>
                                        handlePageChange(meta.current_page + 1)
                                    }
                                />
                            </PaginationItem>
                        </PaginationContent>
                    </Pagination>
                )}
            </div>
        </PageSection>
    );
}
