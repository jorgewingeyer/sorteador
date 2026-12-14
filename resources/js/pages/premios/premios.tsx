import PageWrapper from '@/components/PageWrapper';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import type { PremioListResponse } from '@/types/premios';
import { usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import PremioFormDialog from './components/PremioFormDialog';
import PremioList from './components/premioList';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Premios',
        href: '/premios',
    },
];

export default function Premios() {
    const { premios } = usePage<{ premios: PremioListResponse | null }>().props;
    const [creando, setCreando] = useState(false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title="Premios"
                description="Catálogo de premios. Se asignan desde la página de cada sorteo."
                action={
                    <Button
                        className="mt-4 sm:mt-0"
                        onClick={() => setCreando(true)}
                    >
                        <Plus />
                        Nuevo premio
                    </Button>
                }
            >
                <PremioList premios={premios} />
                <PremioFormDialog open={creando} onOpenChange={setCreando} />
            </PageWrapper>
        </AppLayout>
    );
}
