import PageWrapper from '@/components/PageWrapper';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import sorteo from '@/routes/sorteo';
import { type BreadcrumbItem } from '@/types';
import type { SorteoListResponse } from '@/types/sorteo';
import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import SorteoList from './components/sorteoList';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Sorteos',
        href: '/sorteo',
    },
];

export default function Sorteo() {
    const { listSorteos } = usePage<{
        listSorteos: SorteoListResponse | null;
    }>().props;
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title="Sorteos"
                description="Cada sorteo muestra lo que le falta. Solo puede haber uno activo a la vez."
                action={
                    <Button className="mt-4 sm:mt-0" asChild>
                        <Link href={sorteo.create.url()}>
                            <Plus />
                            Nuevo sorteo
                        </Link>
                    </Button>
                }
            >
                <SorteoList listSorteos={listSorteos} />
            </PageWrapper>
        </AppLayout>
    );
}
