import PageSection from '@/components/PageSection';
import PageWrapper from '@/components/PageWrapper';
import { ResetWinnersDialog } from '@/components/ResetWinnersDialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import sorteoRoutes from '@/routes/sorteo';
import { BreadcrumbItem } from '@/types';
import type { ListadoTicketsPoceada, SorteoItem } from '@/types/sorteo';
import { Link } from '@inertiajs/react';
import ImportCSV from './components/importcsv';
import ImportLogsList from './components/ImportLogsList';
import ParticipantesList, {
    ParticipanteListResponse,
} from './components/participantesList';
import SelectSorteo from './components/SelectSorteo';
import TicketsPoceadaList from './components/TicketsPoceadaList';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Participantes',
        href: '/participantes',
    },
];

interface Props {
    sorteoId?: string | number | null;
    sorteo?: SorteoItem;
    sorteos: SorteoItem[];
    participantes?: ParticipanteListResponse;
    /** Solo en un sorteo Estímulo Poceada. */
    ticketsPoceada?: ListadoTicketsPoceada | null;
    maxUploadKb: number;
}

export default function Participantes({
    sorteoId,
    sorteo,
    sorteos,
    participantes,
    ticketsPoceada,
    maxUploadKb,
}: Props) {
    if (!sorteoId) {
        return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <SelectSorteo sorteos={sorteos} />
            </AppLayout>
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title={
                    sorteo?.nombre
                        ? `Participantes: ${sorteo.nombre}`
                        : 'Participantes'
                }
                description="Mantén un registro de todos los participantes en tu sorteo."
            >
                {sorteo?.modalidad === 'poceada' ? (
                    <>
                        <PageSection
                            title="Archivos de la Poceada"
                            description="Este sorteo es de modalidad Estímulo Poceada."
                            size="large"
                        >
                            <div className="space-y-3 text-sm">
                                <p className="text-muted-foreground">
                                    No tiene padrón: sus archivos de tickets se
                                    suben, se revisan y se confirman desde la
                                    página del sorteo. Debajo se pueden
                                    consultar sus tickets.
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={sorteoRoutes.show.url(
                                                sorteo.id,
                                            )}
                                        >
                                            Ir a la página del sorteo
                                        </Link>
                                    </Button>
                                    <ResetWinnersDialog
                                        sorteos={sorteos}
                                        defaultSorteoId={sorteo.id}
                                    />
                                </div>
                            </div>
                        </PageSection>
                        {ticketsPoceada && (
                            <TicketsPoceadaList
                                sorteoId={sorteo.id}
                                listado={ticketsPoceada}
                            />
                        )}
                    </>
                ) : (
                    <>
                        <ImportCSV
                            initialSorteoId={sorteoId}
                            maxUploadKb={maxUploadKb}
                        />
                        <ImportLogsList sorteoId={sorteoId} />
                        <ParticipantesList
                            initialSorteoId={sorteoId}
                            initialData={participantes}
                            sorteos={sorteos}
                        />
                    </>
                )}
            </PageWrapper>
        </AppLayout>
    );
}
