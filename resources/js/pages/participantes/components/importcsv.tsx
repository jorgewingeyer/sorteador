import PageSection from '@/components/PageSection';
import CsvImportForm from './CsvImportForm';

export default function ImportCSV({
    initialSorteoId,
    maxUploadKb,
}: {
    initialSorteoId?: string | number | null;
    maxUploadKb: number;
}) {
    return (
        <PageSection
            title="Importar Inscriptos"
            description="Sube un archivo CSV con la lista de personas que compraron cartones."
            size="large"
        >
            <CsvImportForm
                initialSorteoId={initialSorteoId}
                maxUploadKb={maxUploadKb}
            />
        </PageSection>
    );
}
