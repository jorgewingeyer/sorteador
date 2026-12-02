import type { InstanciaDelSorteo, PasoInstancia, SorteoResumen } from '@/types/sorteo';
import { formatFechaHora } from '@/lib/fechas';

export type Tono = 'listo' | 'falta' | 'espera' | 'neutro';

export const TONO_CLASES: Record<Tono, string> = {
    listo: 'text-green-700 dark:text-green-300',
    falta: 'text-amber-700 dark:text-amber-300',
    espera: 'text-blue-700 dark:text-blue-300',
    neutro: 'text-muted-foreground',
};

/** `motivo`: por qué todavía no se puede sortear, o null si se puede o ya terminó. */
const PASOS: Record<PasoInstancia, { texto: string; tono: Tono; motivo: string | null }> = {
    sin_padron: { texto: 'Falta el padrón', tono: 'falta', motivo: 'Falta el padrón.' },
    padron_procesando: { texto: 'Cargando el padrón', tono: 'espera', motivo: 'El padrón se está cargando.' },
    padron_incompleto: { texto: 'El padrón quedó incompleto', tono: 'falta', motivo: 'El padrón quedó incompleto. Vuelve a importar el CSV completo.' },
    sin_premios: { texto: 'Faltan premios', tono: 'falta', motivo: 'Faltan premios.' },
    sin_lista: { texto: 'Falta preparar la lista', tono: 'falta', motivo: 'Falta preparar la lista. Presiona "Limpiar y Cargar Participantes".' },
    lista_vieja: {
        texto: 'Empezó con el padrón anterior',
        tono: 'falta',
        motivo: 'La lista se armó con un padrón anterior. Presiona "Limpiar y Cargar Participantes".',
    },
    sorteo_inactivo: { texto: 'Lista, falta activar el sorteo', tono: 'falta', motivo: 'El sorteo está inactivo: actívalo para poder sortear.' },
    lista: { texto: 'Lista para sortear', tono: 'listo', motivo: null },
    programada: { texto: 'Preparada', tono: 'listo', motivo: 'Todavía no es el día programado.' },
    finalizada: { texto: 'Finalizada', tono: 'neutro', motivo: null },
};

/** Por qué todavía no se puede sortear, o null si está lista. */
export function motivoDeEspera(paso: PasoInstancia, fecha: string | null): string | null {
    if (paso === 'programada' && fecha) {
        return `Está programada para el ${formatFechaHora(fecha)}. Se puede sortear desde ese día.`;
    }

    return PASOS[paso].motivo;
}

/** Una lista vieja sin ganadores se prepara sola: solo hay que esperar. */
export function estaPreparando(instancia: InstanciaDelSorteo): boolean {
    return instancia.paso === 'lista_vieja' && !instancia.lista_al_dia;
}

export function pasoDeInstancia(instancia: InstanciaDelSorteo): { texto: string; tono: Tono } {
    if (estaPreparando(instancia)) {
        return { texto: 'Preparando la lista', tono: 'espera' };
    }

    if (instancia.paso === 'programada' && instancia.fecha_ejecucion_input) {
        return { texto: `Preparada, se sortea el ${formatFechaHora(instancia.fecha_ejecucion_input)}`, tono: 'listo' };
    }

    return PASOS[instancia.paso];
}

export function pasoDeSorteo({ paso, cantidad, ganadores }: SorteoResumen): { texto: string; tono: Tono } {
    if (paso === null) {
        return { texto: 'Sin instancias', tono: 'falta' };
    }

    if (paso === 'finalizada') {
        return { texto: ganadores === 1 ? 'Finalizado, 1 ganador' : `Finalizado, ${ganadores} ganadores`, tono: 'neutro' };
    }

    const { texto, tono } = PASOS[paso];
    const porInstancia = paso === 'sin_premios' || paso === 'sin_lista' || paso === 'lista_vieja';

    return { texto: porInstancia ? `${texto} en ${cantidad === 1 ? '1 instancia' : `${cantidad} instancias`}` : texto, tono };
}
