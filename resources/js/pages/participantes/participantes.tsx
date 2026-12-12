import AppLayout from "@/layouts/app-layout";
import PageSection from "@/components/PageSection";
import PageWrapper from "@/components/PageWrapper";
import { Button } from "@/components/ui/button";
import sorteoRoutes from "@/routes/sorteo";
import { BreadcrumbItem } from "@/types";
import { Link } from "@inertiajs/react";
import ImportCSV from "./components/importcsv";
import ParticipantesList, { ParticipanteListResponse } from "./components/participantesList";
import ImportLogsList from "./components/ImportLogsList";
import SelectSorteo from "./components/SelectSorteo";
import { SorteoItem } from "@/types/sorteo";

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
    maxUploadKb: number;
}

export default function Participantes({ sorteoId, sorteo, sorteos, participantes, maxUploadKb }: Props) {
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
                title={sorteo?.nombre ? `Participantes: ${sorteo.nombre}` : "Participantes"}
                description="Mantén un registro de todos los participantes en tu sorteo."
            >
                {sorteo?.modalidad === "poceada" ? (
                    <PageSection
                        title="Archivos de la Poceada"
                        description="Este sorteo es de modalidad Estímulo Poceada."
                        size="large"
                    >
                        <div className="space-y-3 text-sm">
                            <p className="text-muted-foreground">
                                Sus archivos de tickets no se cargan aquí: se suben, se revisan y se confirman desde la página del sorteo.
                            </p>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={sorteoRoutes.show.url(sorteo.id)}>Ir a la página del sorteo</Link>
                            </Button>
                        </div>
                    </PageSection>
                ) : (
                    <ImportCSV initialSorteoId={sorteoId} maxUploadKb={maxUploadKb} />
                )}
                <ImportLogsList sorteoId={sorteoId} />
                <ParticipantesList initialSorteoId={sorteoId} initialData={participantes} sorteos={sorteos} />
            </PageWrapper>
        </AppLayout>
    )
}
