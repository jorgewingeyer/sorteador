import type {
    ArchivoPoceada,
    EstadoDeTicketsPoceada,
    FechaDeArchivoPoceada,
    InstanciaDelSorteo,
} from '@/types/sorteo';
import type { Tono } from './pasos';

const numero = (valor: number) => valor.toLocaleString('es-AR');

/** Caja de aviso en ámbar, para lo que hay que revisar antes de confirmar. */
export const CAJA_AVISO =
    'rounded-lg border border-amber-600/50 bg-amber-50 px-4 py-3 text-sm dark:bg-amber-950/30';

/** Caja de aviso en rojo, para los tickets que no van a participar en ningún sorteo. */
export const CAJA_NO_PARTICIPAN =
    'rounded-lg border border-red-600/50 bg-red-50 px-4 py-3 text-sm dark:bg-red-950/30';

/** Texto en rojo, como el tono `falta` pero para lo que queda afuera de la promoción. */
export const TONO_NO_PARTICIPAN = 'text-red-700 dark:text-red-300';

/** "1 ticket", "1.234 tickets". */
export function contar(cantidad: number, uno: string, varios: string): string {
    return `${numero(cantidad)} ${cantidad === 1 ? uno : varios}`;
}

/** Estado de una carga en palabras, con el avance mientras se procesa. */
export function estadoDeArchivo(
    archivo: Pick<ArchivoPoceada, 'status' | 'procesadas' | 'total_rows'>,
): { texto: string; tono: Tono } {
    switch (archivo.status) {
        case 'procesando':
            return {
                texto: `Procesando ${numero(archivo.procesadas)} de ${numero(archivo.total_rows)}`,
                tono: 'espera',
            };
        case 'por_confirmar':
            return { texto: 'Por confirmar', tono: 'falta' };
        case 'completada':
            return { texto: 'Confirmado', tono: 'listo' };
        case 'descartada':
            return { texto: 'Descartado', tono: 'neutro' };
        case 'fallida':
            return { texto: 'Falló', tono: 'falta' };
    }
}

/** Los primeros 12 caracteres del SHA-256: alcanzan para reconocer el archivo. */
export function shaAbreviado(sha256: string | null): string {
    return sha256 ? sha256.slice(0, 12) : '—';
}

/** `Y-m-d` como d/m/Y, sin pasar por la zona horaria. */
export function fechaDeVentaTexto(fecha: string): string {
    const [anio, mes, dia] = fecha.split('-');

    return `${dia}/${mes}/${anio}`;
}

/**
 * Qué hacer al confirmar con los tickets de una fecha cuya diaria ya se sorteó: sumarlos solo a la final o
 * descartarlos. Son los valores que espera el servidor en `tickets_de_diarias_sorteadas`.
 */
export type DestinoDeTicketsTardios = 'final' | 'descartar';

/** Si la diaria de su fecha ya se sorteó, los tickets juegan solo en la final (salvo que se hayan descartado). */
export function juegaSoloEnLaFinal(fecha: FechaDeArchivoPoceada): boolean {
    return fecha.aviso === 'diaria_sorteada' && !fecha.descartados;
}

/** Las fechas de venta (`Y-m-d`) cuya diaria ya se sorteó, tal como se muestran al confirmar. */
export function diariasSorteadas(fechas: FechaDeArchivoPoceada[]): string[] {
    return fechas.filter(juegaSoloEnLaFinal).map((fecha) => fecha.fecha);
}

/**
 * Un día sin diaria en medio de la promoción: sus tickets no participan en ningún sorteo, tampoco en la
 * final. Puede ser un olvido, por eso se avisa en rojo con el remedio.
 */
export function noParticipa(fecha: FechaDeArchivoPoceada): boolean {
    return fecha.aviso === 'sin_diaria';
}

/**
 * Ventas anteriores a la primera diaria o posteriores a la última (por ejemplo, las anticipadas que trae
 * cada archivo): no participan, y es lo esperado. Se informa sin alarma ni remedio.
 */
export function fueraDePromocion(fecha: FechaDeArchivoPoceada): boolean {
    return fecha.aviso === 'fuera_de_promocion';
}

/**
 * Qué pasa con los tickets de una fecha de venta. Mientras el archivo espera confirmación, el aviso
 * habla de lo que pasa si se confirma.
 */
export function avisoDeFecha(
    fecha: FechaDeArchivoPoceada,
    porConfirmar: boolean,
): string {
    if (fecha.descartados) {
        return 'Descartados al confirmar: la diaria de este día ya se había sorteado';
    }

    switch (fecha.aviso) {
        case 'diaria_pendiente':
            return `Juega en ${fecha.instancia ?? 'su diaria'}`;
        case 'sin_diaria':
            return porConfirmar
                ? 'No hay diaria para este día: si confirmas, estos tickets no participan en ningún sorteo'
                : 'No hay diaria para este día: no participan en ningún sorteo';
        case 'diaria_sorteada':
            return porConfirmar
                ? 'La diaria de este día ya se sorteó: al confirmar eliges si estos tickets juegan solo en la final o se descartan'
                : `${fecha.instancia ?? 'La diaria de este día'} ya se sorteó`;
        case 'final':
            return 'Día adicional de la final: juegan solo en la final';
        case 'fuera_de_promocion':
            return 'Fuera de las fechas de la promoción: no participan';
    }
}

const sumarTickets = (fechas: FechaDeArchivoPoceada[]) =>
    fechas.reduce((total, fecha) => total + fecha.tickets, 0);

/** Cuántos tickets del archivo juegan solo en la final: los de una diaria ya sorteada. */
export function ticketsSoloEnLaFinal(fechas: FechaDeArchivoPoceada[]): number {
    return sumarTickets(fechas.filter(juegaSoloEnLaFinal));
}

/** Cuántos tickets del archivo se descartaron al confirmarlo: los de diarias ya sorteadas. */
export function ticketsDescartadosAlConfirmar(
    fechas: FechaDeArchivoPoceada[],
): number {
    return sumarTickets(fechas.filter((fecha) => fecha.descartados));
}

/** "40 tickets se descartaron al confirmar: la diaria de su fecha de venta ya se había sorteado." */
export function avisoDeTicketsDescartadosAlConfirmar(cantidad: number): string {
    return cantidad === 1
        ? '1 ticket se descartó al confirmar: la diaria de su fecha de venta ya se había sorteado.'
        : `${numero(cantidad)} tickets se descartaron al confirmar: la diaria de su fecha de venta ya se había sorteado.`;
}

/**
 * Con qué estado se ven en el listado de tickets los de este archivo: los de uno confirmado, como
 * incorporados; los de uno por confirmar, como tales. Los demás no tienen tickets que mostrar.
 */
export function estadoDeSusTickets(
    archivo: Pick<ArchivoPoceada, 'status'>,
): EstadoDeTicketsPoceada | null {
    switch (archivo.status) {
        case 'completada':
            return 'incorporados';
        case 'por_confirmar':
            return 'por_confirmar';
        default:
            return null;
    }
}

/** "Se muestran los primeros 100 de 340." cuando el desglose no detalla todos los descartados. */
export function avisoDeDescartadosRecortados(
    archivo: Pick<ArchivoPoceada, 'fechas' | 'descartados_al_confirmar'>,
): string | null {
    const total = ticketsDescartadosAlConfirmar(archivo.fechas);
    const mostrados = archivo.descartados_al_confirmar.length;

    return mostrados < total
        ? `Se muestran los primeros ${numero(mostrados)} de ${numero(total)}, por línea del archivo.`
        : null;
}

/** Tickets que quedaron de un archivo confirmado: los aceptados menos los descartados al confirmar. */
export function ticketsConfirmadosDelArchivo(
    archivo: Pick<ArchivoPoceada, 'resumen' | 'fechas'>,
): number {
    return (
        (archivo.resumen.tickets ?? 0) -
        ticketsDescartadosAlConfirmar(archivo.fechas)
    );
}

/** Cuántos tickets del archivo no participan en ningún sorteo: los vendidos en días sin diaria. */
export function ticketsQueNoParticipan(
    fechas: FechaDeArchivoPoceada[],
): number {
    return sumarTickets(fechas.filter(noParticipa));
}

/** Cuántos tickets del archivo se vendieron fuera de las fechas de la promoción. */
export function ticketsFueraDePromocion(
    fechas: FechaDeArchivoPoceada[],
): number {
    return sumarTickets(fechas.filter(fueraDePromocion));
}

/** "120 tickets se vendieron fuera de las fechas de la promoción: no participan, como corresponde." */
export function avisoDeTicketsFueraDePromocion(cantidad: number): string {
    return cantidad === 1
        ? '1 ticket se vendió fuera de las fechas de la promoción (antes de la primera diaria o después de la última): no participa, como corresponde.'
        : `${numero(cantidad)} tickets se vendieron fuera de las fechas de la promoción (antes de la primera diaria o después de la última): no participan, como corresponde.`;
}

/** "3 tickets no participan en ningún sorteo: se vendieron en días sin diaria." */
export function avisoDeTicketsQueNoParticipan(cantidad: number): string {
    return cantidad === 1
        ? '1 ticket no participa en ningún sorteo: se vendió en un día sin diaria.'
        : `${numero(cantidad)} tickets no participan en ningún sorteo: se vendieron en días sin diaria.`;
}

/** Cómo hacer participar a los tickets de los días sin diaria, mientras la final no se sorteó. */
export function remedioDeDiasSinDiaria(
    fechas: FechaDeArchivoPoceada[],
): string {
    return fechas.filter(noParticipa).length === 1
        ? 'Si ese día debía tener sorteo, agrega su diaria antes de sortear la final.'
        : 'Si esos días debían tener sorteo, agrega sus diarias antes de sortear la final.';
}

/**
 * Lo que pasa al confirmar, para el cierre del diálogo: con tickets que no participan (días sin diaria o
 * fuera de la promoción), solo participan los demás; si se eligió descartar los de diarias ya sorteadas,
 * se aclara que esos se borran.
 */
export function queHaceConfirmar(
    noParticipan: number,
    destino: DestinoDeTicketsTardios | null = null,
): string {
    const listas =
        'pasan a participar y las listas de las instancias afectadas se vuelven a armar solas.';

    if (destino === 'descartar') {
        const demas =
            noParticipan > 0 ? 'Los de los demás días con diaria' : 'Los demás';

        return `Al confirmar, los tickets de diarias ya sorteadas se descartan: no participan en ningún sorteo. ${demas} ${listas}`;
    }

    const quienes =
        noParticipan > 0 ? 'los tickets de los días con diaria' : 'los tickets';

    return `Al confirmar, ${quienes} ${listas}`;
}

/**
 * Dónde juegan los tickets de una fecha si se confirma el archivo, para el diálogo de confirmación. Para
 * los de una diaria ya sorteada depende de lo elegido: solo la final, o ninguno si se descartan.
 */
export function dondeJuega(
    fecha: FechaDeArchivoPoceada,
    destino: DestinoDeTicketsTardios | null = null,
): string {
    if (noParticipa(fecha)) {
        return 'En ningún sorteo';
    }

    if (fueraDePromocion(fecha)) {
        return 'En ningún sorteo: fuera de la promoción';
    }

    if (fecha.aviso === 'final') {
        return 'Solo en la final: es su día adicional';
    }

    if (!juegaSoloEnLaFinal(fecha)) {
        return `En ${fecha.instancia ?? 'su diaria'} y en la final`;
    }

    if (destino === 'descartar') {
        return 'En ningún sorteo: se descartan';
    }

    return destino === 'final'
        ? 'Solo en la final'
        : 'Su diaria ya se sorteó: elige abajo';
}

export interface Contador {
    etiqueta: string;
    valor: number;
    /** Hay algo que revisar. */
    destacado: boolean;
}

/**
 * Contadores de una carga. Los repetidos van aparte de las líneas con error: el servidor los cuenta
 * por separado.
 */
export function contadoresDeArchivo(
    archivo: Pick<ArchivoPoceada, 'total_rows' | 'resumen'> &
        Partial<Pick<ArchivoPoceada, 'fechas'>>,
): Contador[] {
    const { resumen } = archivo;
    const errores = resumen.errores ?? 0;
    const repetidos = resumen.repetidos ?? 0;
    const descartados = ticketsDescartadosAlConfirmar(archivo.fechas ?? []);

    const contadores: Contador[] = [
        {
            etiqueta: 'Líneas leídas',
            valor: archivo.total_rows,
            destacado: false,
        },
        {
            etiqueta: 'Tickets aceptados',
            valor: resumen.tickets ?? 0,
            destacado: false,
        },
        {
            etiqueta: 'Reimpresos aceptados',
            valor: resumen.reimpresos ?? 0,
            destacado: false,
        },
        {
            etiqueta: 'Anulados descartados',
            valor: resumen.anulados ?? 0,
            destacado: false,
        },
        {
            etiqueta: 'Líneas vacías',
            valor: resumen.vacias ?? 0,
            destacado: false,
        },
        {
            etiqueta: 'Líneas con error',
            valor: errores,
            destacado: errores > 0,
        },
        {
            etiqueta: 'Tickets repetidos',
            valor: repetidos,
            destacado: repetidos > 0,
        },
    ];

    if (descartados > 0) {
        contadores.push({
            etiqueta: 'Descartados al confirmar',
            valor: descartados,
            destacado: false,
        });
    }

    return contadores;
}

const MOTIVOS_DE_ERROR: Record<string, string> = {
    incompleta: 'Línea incompleta',
    longitud: 'Línea más larga que el registro',
    fin_de_linea: 'Retorno de carro (\\r) dentro de la línea',
    estado: 'Estado desconocido',
    no_numerico: 'Campo con caracteres que no son dígitos',
    fecha: 'Fecha de venta inválida',
    hora: 'Hora de venta inválida',
};

/** Las líneas con error por motivo. Los repetidos no entran: tienen su propio contador. */
export function erroresPorMotivo(
    resumen: ArchivoPoceada['resumen'],
): { motivo: string; cantidad: number }[] {
    return Object.entries(resumen.errores_por_motivo ?? {})
        .filter(([codigo]) => codigo !== 'repetido')
        .map(([codigo, cantidad]) => ({
            motivo: MOTIVOS_DE_ERROR[codigo] ?? codigo,
            cantidad,
        }));
}

/** Aclara cuántos detalles se guardaron cuando hay más líneas con problemas que detalles. */
export function avisoDeDetallesRecortados(
    archivo: Pick<ArchivoPoceada, 'errores' | 'resumen'>,
): string | null {
    const total =
        (archivo.resumen.errores ?? 0) + (archivo.resumen.repetidos ?? 0);
    const mostrados = lineasConProblemas(archivo).length;

    return mostrados < total
        ? `Se muestran las primeras ${numero(mostrados)} de ${numero(total)} líneas con problemas.`
        : null;
}

const esElFallo = (detalle: ArchivoPoceada['errores'][number]) =>
    detalle.type === 'exception' || detalle.line === 0;

/** Los detalles de las líneas que no se pudieron cargar, sin el motivo de un fallo. */
export function lineasConProblemas(
    archivo: Pick<ArchivoPoceada, 'errores'>,
): ArchivoPoceada['errores'] {
    return archivo.errores.filter((detalle) => !esElFallo(detalle));
}

/** Por qué falló el procesamiento de la carga, o null si no falló. */
export function motivoDelFallo(
    archivo: Pick<ArchivoPoceada, 'status' | 'errores'>,
): string | null {
    if (archivo.status !== 'fallida') {
        return null;
    }

    return archivo.errores.findLast(esElFallo)?.error ?? null;
}

/**
 * Las instancias a las que les faltan tickets que ya deberían estar: la final y las diarias cuyo día
 * de venta es hoy (`Y-m-d`) o anterior. Una diaria de un día que todavía no llegó no puede tenerlos.
 */
export function sinTicketsHastaHoy(
    instancias: InstanciaDelSorteo[],
    hoy: string,
): InstanciaDelSorteo[] {
    return instancias.filter(
        (instancia) =>
            instancia.paso === 'sin_tickets' &&
            !(
                instancia.tipo === 'diaria' &&
                instancia.fecha_venta !== null &&
                instancia.fecha_venta > hoy
            ),
    );
}

/**
 * Qué falta en las instancias sin tickets: a una diaria, el archivo de su día; a la final, que solo
 * incluye los días con diaria, sus diarias.
 */
export function faltanTickets(sinTickets: InstanciaDelSorteo[]): string[] {
    const diarias = sinTickets.filter(
        (instancia) => instancia.tipo !== 'final',
    );
    const faltantes: string[] = [];

    if (diarias.length > 0) {
        faltantes.push(
            `Sin tickets: ${diarias.map((instancia) => instancia.nombre).join(', ')}. Sube y confirma el archivo con las ventas de su día.`,
        );
    }

    if (sinTickets.some((instancia) => instancia.tipo === 'final')) {
        faltantes.push(
            'Sin tickets: la final solo incluye los días con diaria. Agrega las diarias de la promoción.',
        );
    }

    return faltantes;
}

/** Tickets confirmados de una fecha de venta (`Y-m-d`), sumando los archivos confirmados. */
export function ticketsConfirmadosDelDia(
    archivos: ArchivoPoceada[],
    fecha: string,
): number {
    return archivos
        .filter((archivo) => archivo.status === 'completada')
        .flatMap((archivo) => archivo.fechas)
        .filter(
            (deLaFecha) => deLaFecha.fecha === fecha && !deLaFecha.descartados,
        )
        .reduce((total, deLaFecha) => total + deLaFecha.tickets, 0);
}

/** Qué pasa al eliminar una diaria: `fecha` es su fecha de venta, `Y-m-d`. */
export function avisoDeEliminarDiaria(fecha: string): string {
    return `Se eliminan la diaria y sus premios asignados. Los tickets vendidos el ${fechaDeVentaTexto(fecha)} dejan de participar: no juegan ninguna diaria ni la final. Esta acción no se puede deshacer.`;
}

/** Cuántos tickets ya confirmados quedan afuera al eliminar la diaria de su día. */
export function avisoDeTicketsQueDejanDeParticipar(cantidad: number): string {
    return cantidad === 1
        ? '1 ticket confirmado de ese día deja de participar.'
        : `${numero(cantidad)} tickets confirmados de ese día dejan de participar.`;
}

/** Mientras uno está en proceso o por confirmar no se puede subir otro. */
export function hayArchivoSinTerminar(archivos: ArchivoPoceada[]): boolean {
    return archivos.some(
        (archivo) =>
            archivo.status === 'procesando' ||
            archivo.status === 'por_confirmar',
    );
}

/**
 * Si el panel tiene que seguir consultando al servidor: mientras se procesa un archivo o mientras una
 * lista se va a armar sola. Con un archivo por confirmar no se arma ninguna, la final no se arma
 * mientras queden diarias pendientes y una lista cuyo armado falló espera el botón "Preparar lista".
 */
export function hayQueRefrescar(
    archivos: ArchivoPoceada[],
    pendientes: InstanciaDelSorteo[],
): boolean {
    if (archivos.some((archivo) => archivo.status === 'procesando')) {
        return true;
    }

    if (archivos.some((archivo) => archivo.status === 'por_confirmar')) {
        return false;
    }

    const quedanDiarias = pendientes.some(
        (instancia) => instancia.tipo === 'diaria',
    );

    return pendientes.some(
        (instancia) =>
            !instancia.lista_al_dia &&
            !instancia.lista_error &&
            !(instancia.tipo === 'final' && quedanDiarias),
    );
}

/** "100 MB", o en KB si el límite de PHP es menor que 1 MB. */
export function tamanoMaximo(maxUploadKb: number): string {
    return maxUploadKb >= 1024
        ? `${Math.floor(maxUploadKb / 1024)} MB`
        : `${maxUploadKb} KB`;
}

/** Revisa el archivo antes de subirlo: de texto y dentro del tamaño máximo. */
export function problemaDelArchivo(
    archivo: Pick<File, 'name' | 'type' | 'size'>,
    maxUploadKb: number,
): string | null {
    const esTexto =
        archivo.name.toLowerCase().endsWith('.txt') ||
        archivo.type === 'text/plain';

    if (!esTexto) {
        return 'El archivo debe ser de texto (.txt).';
    }

    if (archivo.size > maxUploadKb * 1024) {
        return `El archivo no debe superar los ${tamanoMaximo(maxUploadKb)}.`;
    }

    return null;
}

/**
 * Qué pasa con los tickets al descartar la carga, según su estado. De una carga confirmada no se cuentan
 * los tickets que ya se descartaron al confirmarla.
 */
export function consecuenciaDeDescartar(
    archivo: Pick<ArchivoPoceada, 'status' | 'resumen' | 'fechas'>,
): string {
    const tickets = `Se borran sus tickets (${numero(ticketsConfirmadosDelArchivo(archivo))})`;

    switch (archivo.status) {
        case 'procesando':
            return 'Se detiene el procesamiento y se borran los tickets ya leídos.';
        case 'por_confirmar':
            return `${tickets}: no van a participar.`;
        case 'completada':
            return `${tickets}: dejan de participar y las listas de las instancias afectadas se vuelven a armar.`;
        default:
            return 'Sus tickets ya se borraron: solo queda registrado como descartado.';
    }
}

/** "33 KB" por debajo de 1 MB; con 1 MB o más, "1,5 MB". */
export function tamanoLegible(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024)).toLocaleString('es-AR')} KB`;
    }

    return `${(bytes / 1024 / 1024).toLocaleString('es-AR', { maximumFractionDigits: 1 })} MB`;
}
