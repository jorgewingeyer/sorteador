import { formatFechaHora } from '@/lib/fechas';
import type {
    InstanciaDelSorteo,
    InstanciaSorteoItem,
    Modalidad,
    PasoInstancia,
    SorteoResumen,
} from '@/types/sorteo';

export type Tono = 'listo' | 'falta' | 'espera' | 'neutro';

export const TONO_CLASES: Record<Tono, string> = {
    listo: 'text-green-700 dark:text-green-300',
    falta: 'text-amber-700 dark:text-amber-300',
    espera: 'text-blue-700 dark:text-blue-300',
    neutro: 'text-muted-foreground',
};

/** `motivo`: por qué todavía no se puede sortear, o null si se puede o ya terminó. */
interface TextoDePaso {
    texto: string;
    tono: Tono;
    motivo: string | null;
}

const PASOS: Record<PasoInstancia, TextoDePaso> = {
    sin_padron: {
        texto: 'Falta el padrón',
        tono: 'falta',
        motivo: 'Falta el padrón.',
    },
    padron_procesando: {
        texto: 'Cargando el padrón',
        tono: 'espera',
        motivo: 'El padrón se está cargando.',
    },
    archivo_por_confirmar: {
        texto: 'Hay un archivo por confirmar',
        tono: 'falta',
        motivo: 'Hay un archivo por confirmar: revísalo y confírmalo o descártalo en el detalle del sorteo.',
    },
    padron_incompleto: {
        texto: 'El padrón quedó incompleto',
        tono: 'falta',
        motivo: 'El padrón quedó incompleto. Vuelve a importar el CSV completo.',
    },
    sin_premios: {
        texto: 'Faltan premios',
        tono: 'falta',
        motivo: 'Faltan premios.',
    },
    sin_lista: {
        texto: 'Falta preparar la lista',
        tono: 'falta',
        motivo: 'Falta preparar la lista. Presiona "Limpiar y Cargar Participantes".',
    },
    sin_tickets: {
        texto: 'Faltan los tickets',
        tono: 'falta',
        motivo: 'Faltan los tickets: sube y confirma el archivo con sus ventas.',
    },
    lista_vieja: {
        texto: 'Empezó con el padrón anterior',
        tono: 'falta',
        motivo: 'La lista se armó con un padrón anterior. Presiona "Limpiar y Cargar Participantes".',
    },
    sorteo_inactivo: {
        texto: 'Lista, falta activar el sorteo',
        tono: 'falta',
        motivo: 'El sorteo está inactivo: actívalo para poder sortear.',
    },
    lista: { texto: 'Lista para sortear', tono: 'listo', motivo: null },
    programada: {
        texto: 'Preparada',
        tono: 'listo',
        motivo: 'Todavía no es el día programado.',
    },
    diarias_pendientes: {
        texto: 'Se sortea después de las diarias',
        tono: 'espera',
        motivo: 'Se sortea después de las diarias.',
    },
    por_cerrar: {
        texto: 'Sin participantes: falta cerrarla',
        tono: 'falta',
        motivo: 'No quedan participantes para los premios que faltan. Si no se van a sumar más, ciérrala con "Cerrar instancia": esos premios quedan sin ganador.',
    },
    finalizada: { texto: 'Finalizada', tono: 'neutro', motivo: null },
};

/** En Estímulo Poceada no hay padrón: lo que se procesa es el archivo de tickets. */
const PASOS_POCEADA: Partial<Record<PasoInstancia, TextoDePaso>> = {
    padron_procesando: {
        texto: 'Procesando el archivo',
        tono: 'espera',
        motivo: 'El archivo de tickets se está procesando.',
    },
    // La lista de Poceada se prepara sola en la cola; si falla, el motivo sale de lista_error
    sin_lista: {
        texto: 'Falta preparar la lista',
        tono: 'falta',
        motivo: 'La lista se está preparando: mientras tanto no se puede sortear. Esta página se actualiza sola.',
    },
};

function textoDePaso(paso: PasoInstancia, modalidad?: Modalidad): TextoDePaso {
    return (
        (modalidad === 'poceada' ? PASOS_POCEADA[paso] : undefined) ??
        PASOS[paso]
    );
}

/** Por qué todavía no se puede sortear, o null si está lista. */
export function motivoDeEspera(
    paso: PasoInstancia,
    instancia: Pick<
        InstanciaSorteoItem,
        'fecha_ejecucion_input' | 'fecha_venta_texto' | 'tipo'
    > &
        Partial<Pick<InstanciaSorteoItem, 'lista_error'>>,
    modalidad?: Modalidad,
): string | null {
    if (
        paso === 'sin_lista' &&
        modalidad === 'poceada' &&
        instancia.lista_error
    ) {
        return instancia.lista_error;
    }

    if (paso === 'programada' && instancia.fecha_ejecucion_input) {
        return `Está programada para el ${formatFechaHora(instancia.fecha_ejecucion_input)}. Se puede sortear desde ese día.`;
    }

    // La final solo incluye los días con diaria (y su día adicional, si lo tiene).
    if (
        paso === 'sin_tickets' &&
        modalidad === 'poceada' &&
        instancia.tipo === 'final'
    ) {
        return 'Faltan los tickets: la final solo incluye los días con diaria y su día adicional. Agrega las diarias de la promoción y confirma los archivos de esos días.';
    }

    if (paso === 'sin_tickets' && instancia.fecha_venta_texto) {
        return `Faltan los tickets del ${instancia.fecha_venta_texto}: sube y confirma el archivo con las ventas de ese día.`;
    }

    if (paso === 'sin_tickets' && modalidad === 'poceada') {
        return 'Faltan los tickets: la final solo incluye los días con diaria. Agrega las diarias de la promoción y confirma los archivos de esos días.';
    }

    return textoDePaso(paso, modalidad).motivo;
}

/**
 * En Poceada, por qué no se pudo preparar la lista que falta, o null si no falló. Una lista que falló no
 * se vuelve a armar sola: espera el botón "Preparar lista".
 */
export function errorDeLista(
    instancia: InstanciaDelSorteo,
    modalidad?: Modalidad,
): string | null {
    return modalidad === 'poceada' && instancia.paso === 'sin_lista'
        ? (instancia.lista_error ?? null)
        : null;
}

/**
 * Una lista desactualizada sin ganadores se prepara sola: solo hay que esperar. En padrón es la
 * armada con un padrón anterior; en Poceada, la que quedó sin armar al confirmar o descartar un archivo,
 * salvo que su armado haya fallado.
 */
export function estaPreparando(
    instancia: InstanciaDelSorteo,
    modalidad?: Modalidad,
): boolean {
    return (
        instancia.paso ===
            (modalidad === 'poceada' ? 'sin_lista' : 'lista_vieja') &&
        !instancia.lista_al_dia &&
        errorDeLista(instancia, modalidad) === null
    );
}

export function pasoDeInstancia(
    instancia: InstanciaDelSorteo,
    modalidad?: Modalidad,
): { texto: string; tono: Tono } {
    const error = errorDeLista(instancia, modalidad);

    if (error !== null) {
        return { texto: error, tono: 'falta' };
    }

    if (estaPreparando(instancia, modalidad)) {
        return { texto: 'Preparando la lista', tono: 'espera' };
    }

    if (instancia.paso === 'programada' && instancia.fecha_ejecucion_input) {
        return {
            texto: `Preparada, se sortea el ${formatFechaHora(instancia.fecha_ejecucion_input)}`,
            tono: 'listo',
        };
    }

    if (
        instancia.paso === 'sin_tickets' &&
        instancia.fecha_venta_texto &&
        instancia.tipo !== 'final'
    ) {
        return {
            texto: `Faltan los tickets del ${instancia.fecha_venta_texto}`,
            tono: 'falta',
        };
    }

    const { texto, tono } = textoDePaso(instancia.paso, modalidad);

    return { texto, tono };
}

export function pasoDeSorteo(
    { paso, cantidad, ganadores }: SorteoResumen,
    modalidad?: Modalidad,
): { texto: string; tono: Tono } {
    if (paso === null) {
        return { texto: 'Sin instancias', tono: 'falta' };
    }

    if (paso === 'finalizada') {
        return {
            texto:
                ganadores === 1
                    ? 'Finalizado, 1 ganador'
                    : `Finalizado, ${ganadores} ganadores`,
            tono: 'neutro',
        };
    }

    const { texto, tono } = textoDePaso(paso, modalidad);
    const porInstancia =
        paso === 'sin_premios' ||
        paso === 'sin_lista' ||
        paso === 'sin_tickets' ||
        paso === 'lista_vieja';

    return {
        texto: porInstancia
            ? `${texto} en ${cantidad === 1 ? '1 instancia' : `${cantidad} instancias`}`
            : texto,
        tono,
    };
}
