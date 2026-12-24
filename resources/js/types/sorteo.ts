export type SorteoEstadoCode = 'pendiente' | 'hoy' | 'completado';

export type SorteoEstadoVariant = 'secondary' | 'default' | 'outline';

/** `padron`: CSV de inscriptos con cartones. `poceada`: archivos .txt con los tickets de la Poceada. */
export type Modalidad = 'padron' | 'poceada';

/** Diseño del extracto de ganadores de Estímulo Poceada, como `DisenoExtracto` en el servidor. */
export type DisenoExtracto = 'clasico' | 'navidad';

/** Solo en Poceada: una diaria por fecha de venta y una final con los tickets de todas esas fechas. */
export type TipoInstancia = 'diaria' | 'final';

export interface SorteoEstado {
    code: SorteoEstadoCode;
    label: string;
    variant: SorteoEstadoVariant;
}

export interface InstanciaSorteoItem {
    id: number;
    nombre: string;
    fecha_ejecucion: string | null;
    fecha_ejecucion_input: string | null;
    estado: string;
    /** `null` en un sorteo de padrón. */
    tipo: TipoInstancia | null;
    /** Fecha de venta de una diaria, `Y-m-d`. */
    fecha_venta: string | null;
    /** La misma fecha como d/m/Y. */
    fecha_venta_texto: string | null;
    /** Por qué no se pudo preparar la lista de Poceada; `null` si el último armado no falló. */
    lista_error: string | null;
    sorteo_id: number;
    created_at: string;
}

export type PasoInstancia =
    | 'sin_padron'
    | 'padron_procesando'
    | 'archivo_por_confirmar'
    | 'padron_incompleto'
    | 'sin_premios'
    | 'sin_lista'
    | 'sin_tickets'
    | 'lista_vieja'
    | 'sorteo_inactivo'
    | 'lista'
    | 'programada'
    | 'diarias_pendientes'
    | 'por_cerrar'
    | 'finalizada';

export interface SorteoResumen {
    paso: PasoInstancia | null;
    cantidad: number;
    proxima: string | null;
    ganadores: number;
}

export interface PadronDelSorteo {
    id: number;
    file_name: string;
    status: 'procesando' | 'completada' | 'fallida';
    total_rows: number;
    processed_rows: number;
    created_at: string | null;
}

/** Estado de una carga (padrón o archivo de Poceada), como `ImportStatus` en el servidor. */
export type EstadoDeImportacion =
    | 'procesando'
    | 'por_confirmar'
    | 'completada'
    | 'descartada'
    | 'fallida';

export type EstadoArchivoPoceada = EstadoDeImportacion;

/**
 * Qué pasa con los tickets de una fecha de venta frente a las diarias: `diaria_pendiente` juegan en
 * esa diaria (y en la final); `diaria_sorteada`, solo en la final; `final`, el día adicional de la final,
 * solo en la final; `sin_diaria` (un día sin diaria entre la primera y la última), en ningún sorteo;
 * `fuera_de_promocion` (antes de la primera diaria o después de la última), en ningún sorteo.
 */
export type AvisoFechaPoceada =
    | 'diaria_pendiente'
    | 'sin_diaria'
    | 'diaria_sorteada'
    | 'final'
    | 'fuera_de_promocion';

export interface ResumenArchivoPoceada {
    tickets: number;
    anulados: number;
    /** Incluidos en `tickets`. */
    reimpresos: number;
    vacias: number;
    /** Líneas que no se pudieron leer, sin contar los repetidos. */
    errores: number;
    repetidos: number;
    /** Por código de motivo, incluido `repetido`. Vacío llega como `[]`. */
    errores_por_motivo: Record<string, number>;
    /** Tickets por fecha de venta (`Y-m-d`). Se completa al terminar de procesar. */
    por_fecha: Record<string, number>;
}

export interface FechaDeArchivoPoceada {
    /** `Y-m-d` */
    fecha: string;
    tickets: number;
    aviso: AvisoFechaPoceada;
    /** Nombre de la diaria de esa fecha, si hay una. */
    instancia: string | null;
    /** Sus tickets se descartaron al confirmar el archivo: la diaria de ese día ya se había sorteado. */
    descartados: boolean;
}

/** Un ticket descartado al confirmar su archivo: la diaria de su fecha de venta ya se había sorteado. */
export interface TicketDescartadoAlConfirmar {
    ticket: string;
    /** `Y-m-d` */
    fecha: string;
    linea: number;
}

/** Qué tickets muestra el listado de la Poceada, como en ListarTicketsPoceada. */
export type EstadoDeTicketsPoceada =
    | 'incorporados'
    | 'por_confirmar'
    | 'descartados';

/** Dónde juega un ticket del listado, como lo calcula ListarTicketsPoceada. */
export type DondeJuegaTicket =
    | 'diaria_y_final'
    | 'solo_final_por_llegar_tarde'
    | 'solo_final_dia_adicional'
    | 'a_elegir_al_confirmar'
    | 'sin_diaria'
    | 'fuera_de_promocion';

/** Un ticket del listado de la Poceada. */
export interface TicketPoceadaListado {
    id: number;
    ticket: string;
    /** `Y-m-d` */
    fecha_venta: string;
    /** ISO 8601 */
    vendido_en: string;
    punto_venta: string;
    /** Del catálogo de agencias; `null` si el punto de venta no figura. */
    localidad: string | null;
    terminal: string;
    importe_centavos: number;
    cantidad_apuestas: number;
    reimpreso: boolean;
    archivo: string;
    linea: number;
    /** Nombres de las instancias en que ganó. */
    ganador_en: string[];
    /** Null en los descartados al confirmar, que no juegan en ningún sorteo. */
    donde_juega: { tipo: DondeJuegaTicket; diaria: string | null } | null;
}

/** Listado paginado de tickets de la Poceada, con los filtros aplicados y sus opciones. */
export interface ListadoTicketsPoceada {
    data: TicketPoceadaListado[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    filtros: {
        estado: EstadoDeTicketsPoceada;
        archivo: number | null;
        fecha: string | null;
        ticket: string | null;
    };
    archivos: { id: number; nombre: string }[];
    /** Fechas de venta con tickets en esas cargas, `Y-m-d`. */
    fechas: string[];
}

/** Una carga de Poceada con su desglose, tal como la arma ResumenImportacionPoceada. */
export interface ArchivoPoceada {
    id: number;
    file_name: string;
    sha256: string | null;
    status: EstadoArchivoPoceada;
    created_at: string;
    usuario: string | null;
    total_rows: number;
    procesadas: number;
    resumen: Partial<ResumenArchivoPoceada>;
    /**
     * Como máximo los primeros 500, incluidos los repetidos. Si la carga falló, al final va el motivo
     * con `type: 'exception'` y `line: 0`.
     */
    errores: { line: number; error: string; type?: string }[];
    fechas: FechaDeArchivoPoceada[];
    /** Los primeros tickets descartados al confirmar, por línea del archivo (hasta 100). */
    descartados_al_confirmar: TicketDescartadoAlConfirmar[];
    /** Tickets cuyo punto de venta no figura en el catálogo de agencias (detalle: los primeros 20 puntos). */
    sin_localidad: {
        tickets: number;
        puntos: number;
        detalle: { agencia: number; subagencia: number; tickets: number }[];
    };
    puede_confirmar: boolean;
    motivo_no_confirmar: string | null;
    puede_descartar: boolean;
    motivo_no_descartar: string | null;
}

/** Catálogo de agencias del que sale la localidad de cada ticket. */
export interface CatalogoDeAgencias {
    cantidad: number;
    /** ISO 8601; `null` si nunca se actualizó. */
    actualizadas_en: string | null;
}

export interface PremioAsignado {
    posicion: number;
    nombre: string;
    cantidad: number;
}

export interface InstanciaDelSorteo extends InstanciaSorteoItem {
    paso: PasoInstancia;
    participantes: number;
    lista_al_dia: boolean;
    ganadores: number;
    entregas_pendientes: number;
    premios: PremioAsignado[];
    /** Diaria de Poceada pendiente, sin ganadores ni auditoría: se puede eliminar. */
    se_puede_eliminar: boolean;
}

export interface PremioConAvance {
    premio_id: number;
    posicion: number;
    nombre: string;
    descripcion: string | null;
    cantidad: number;
    sorteados: number;
}

export interface AvanceDePremios {
    premios: PremioConAvance[];
    actual: {
        posicion: number;
        nombre: string;
        quedan: number;
        cantidad: number;
    } | null;
    siguiente: { posicion: number; nombre: string } | null;
    sorteados: number;
    total: number;
}

export interface TicketPoceada {
    id_ticket: string;
    zona: number;
    agencia: number;
    subagencia: number;
    terminal: string;
    vendido_en: string;
    importe_centavos: number;
    /** Ya formateado por el servidor, igual que en la pantalla. */
    punto_venta: string;
    /** Del catálogo de agencias; `null` si el punto de venta no figura. */
    localidad: string | null;
    /** Número de línea en el archivo de la carga, desde 1. */
    linea: number;
    /** Archivo del que salió el ticket; solo viaja en los ganadores del panel. */
    import_log?: { file_name: string; created_at: string } | null;
}

/** De dónde salió un ganador: lo que registró la auditoría de su sorteo. */
export interface DatosDelSorteo {
    /** Desde 1, en la lista tal como estaba en ese sorteo. */
    posicion: number;
    participantes: number;
    /** Id en la lista completa y su rango; `null` en padrón o si no se puede deducir. */
    lista: { id: number; desde: number; hasta: number } | null;
}

export interface GanadorDeInstancia {
    id: number;
    premio_instancia_id: number;
    carton_number: string;
    winning_position?: number;
    inscripto?: { full_name: string; dni: string };
    ticket_poceada?: TicketPoceada | null;
    premio_instancia?: { premio: { nombre: string } };
    datos_del_sorteo?: DatosDelSorteo | null;
    entrega_premio?: {
        id: number;
        fecha_entrega: string;
        dni_receptor: string | null;
        nombre_receptor: string;
        observaciones: string | null;
        foto_evidencia_path: string | null;
    } | null;
}

export interface SorteoItem {
    id: number;
    nombre: string;
    descripcion: string | null;
    /** Diseño propio de la pantalla; `null` usa el general. */
    diseno: string | null;
    modalidad?: Modalidad;
    instancias_por_sorteo: number;
    is_active: boolean;
    is_hidden: boolean;
    created_at: string | null;
    instancias?: InstanciaSorteoItem[];
    resumen?: SorteoResumen;
    diseno_extracto?: DisenoExtracto;
    /** Quienes firman el extracto de Estímulo Poceada. */
    firmante_1_nombre?: string | null;
    firmante_1_cargo?: string | null;
    firmante_2_nombre?: string | null;
    firmante_2_cargo?: string | null;
}

export interface SorteoQueryParams {
    page?: number;
    per_page?: number;
    sort?: 'nombre' | 'created_at';
    direction?: 'asc' | 'desc';
    nombre?: string;
}

export type SortDirection = 'asc' | 'desc';
export type SorteoSortKey = 'nombre' | 'created_at';
export interface SorteoMeta {
    sort: SorteoSortKey;
    direction: SortDirection;
    per_page: number;
}

export interface PaginationLinks {
    first?: string | null;
    last?: string | null;
    prev?: string | null;
    next?: string | null;
}

export interface PaginationMeta {
    current_page: number;
    from: number | null;
    last_page: number;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
    path: string;
    per_page: number;
    to: number | null;
    total: number;
}

export interface SorteoListResponse {
    data: SorteoItem[];
    links?: PaginationLinks;
    meta?: PaginationMeta;
    total_ocultos?: number;
    status?: 'ok' | 'error';
    error?: { message: string };
}

export interface SorteoListProps {
    listSorteos?: SorteoListResponse | null;
}

/** Estado de la cola de trabajos (EstadoDeLaCola). */
export interface EstadoDeLaCola {
    pendientes: number;
    /** Desde cuándo espera el trabajo disponible más antiguo (ISO-8601), o `null`. */
    mas_antiguo_desde: string | null;
    /** Ese trabajo espera hace más de 3 minutos. */
    demorada: boolean;
    fallidos_ultimas_24h: number;
}
