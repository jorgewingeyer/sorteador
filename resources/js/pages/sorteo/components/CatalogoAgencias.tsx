import { Button } from '@/components/ui/button';
import { formatFechaHora } from '@/lib/fechas';
import agenciasRoutes from '@/routes/agencias';
import type { CatalogoDeAgencias } from '@/types/sorteo';
import { router } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useState } from 'react';

interface CatalogoAgenciasProps {
    agencias: CatalogoDeAgencias | null;
}

/**
 * Estado del catálogo de agencias del que sale la localidad de cada ticket, con el botón que lo trae de
 * nuevo del servicio de la Lotería. Se actualiza solo al subir cada archivo; el botón sirve si en ese
 * momento el servicio no respondió. El resultado lo informa el servidor como mensaje.
 */
export default function CatalogoAgencias({ agencias }: CatalogoAgenciasProps) {
    const [actualizando, setActualizando] = useState(false);

    const actualizar = () => {
        setActualizando(true);
        router.post(
            agenciasRoutes.sincronizar.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setActualizando(false),
            },
        );
    };

    const hayCatalogo = agencias !== null && agencias.cantidad > 0;

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm">
            <span className="flex items-center gap-2 text-muted-foreground">
                <MapPin className="size-4 shrink-0" />
                {hayCatalogo && agencias.actualizadas_en
                    ? `Localidades de ${agencias.cantidad.toLocaleString('es-AR')} agencias y subagencias, actualizadas el ${formatFechaHora(agencias.actualizadas_en)}.`
                    : 'Todavía no se trajeron las agencias: los tickets quedan sin localidad.'}
            </span>
            <Button
                size="sm"
                variant="outline"
                disabled={actualizando}
                onClick={actualizar}
            >
                {actualizando ? 'Actualizando…' : 'Actualizar agencias'}
            </Button>
        </div>
    );
}
