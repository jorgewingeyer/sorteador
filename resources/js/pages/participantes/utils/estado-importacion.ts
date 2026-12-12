import type { EstadoDeImportacion } from '@/types/sorteo';

export interface BadgeDeEstado {
    label: string;
    variant: 'default' | 'secondary' | 'destructive' | 'outline';
}

const BADGES: Record<EstadoDeImportacion, BadgeDeEstado> = {
    procesando: { label: 'En proceso', variant: 'secondary' },
    completada: { label: 'Completa', variant: 'default' },
    fallida: { label: 'Incompleta', variant: 'destructive' },
    por_confirmar: { label: 'Por confirmar', variant: 'outline' },
    descartada: { label: 'Descartado', variant: 'outline' },
};

const esEstadoConocido = (estado: string): estado is EstadoDeImportacion =>
    Object.hasOwn(BADGES, estado);

/**
 * Etiqueta y variante del estado de una carga. Un estado que la página no conoce se muestra tal cual,
 * en vez de dejar la página en blanco.
 */
export function badgeDeEstado(estado: string): BadgeDeEstado {
    if (esEstadoConocido(estado)) {
        return BADGES[estado];
    }

    return { label: estado || 'Desconocido', variant: 'outline' };
}
