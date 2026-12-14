import type { EstadoDeLaCola } from '@/types/sorteo';

/**
 * Aviso para el operador cuando la cola no procesa (el worker puede estar detenido) o tuvo fallas: los
 * archivos y las listas quedarían "procesando" o "preparándose" sin avanzar.
 */
export function avisoDeLaCola(
    cola: EstadoDeLaCola,
    ahora: Date = new Date(),
): string | null {
    if (cola.demorada && cola.mas_antiguo_desde) {
        const minutos = Math.max(
            1,
            Math.round(
                (ahora.getTime() - new Date(cola.mas_antiguo_desde).getTime()) /
                    60000,
            ),
        );

        return `La cola de trabajos no avanza: hay un trabajo esperando hace ${minutos} min. Los archivos y las listas no se van a procesar hasta que se resuelva: avisa al administrador.`;
    }

    if (cola.fallidos_ultimas_24h > 0) {
        return cola.fallidos_ultimas_24h === 1
            ? 'Un trabajo de la cola falló en las últimas 24 horas. Si algo quedó sin procesar, avisa al administrador.'
            : `${cola.fallidos_ultimas_24h} trabajos de la cola fallaron en las últimas 24 horas. Si algo quedó sin procesar, avisa al administrador.`;
    }

    return null;
}
