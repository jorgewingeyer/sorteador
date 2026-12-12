export type SorteoEstadoCode = 'pendiente' | 'hoy' | 'completado'

export type SorteoEstadoVariant = 'secondary' | 'default' | 'outline'

export interface SorteoEstado {
  code: SorteoEstadoCode
  label: string
  variant: SorteoEstadoVariant
}

export interface InstanciaSorteoItem {
  id: number
  nombre: string
  fecha_ejecucion: string | null
  fecha_ejecucion_input: string | null
  estado: string
  sorteo_id: number
  created_at: string
}

export type PasoInstancia =
  | 'sin_padron'
  | 'padron_procesando'
  | 'padron_incompleto'
  | 'sin_premios'
  | 'sin_lista'
  | 'lista_vieja'
  | 'sorteo_inactivo'
  | 'lista'
  | 'programada'
  | 'finalizada'

export interface SorteoResumen {
  paso: PasoInstancia | null
  cantidad: number
  proxima: string | null
  ganadores: number
}

export interface PadronDelSorteo {
  id: number
  file_name: string
  status: 'procesando' | 'completada' | 'fallida'
  total_rows: number
  processed_rows: number
  created_at: string | null
}

export interface PremioAsignado {
  posicion: number
  nombre: string
  cantidad: number
}

export interface InstanciaDelSorteo extends InstanciaSorteoItem {
  paso: PasoInstancia
  participantes: number
  lista_al_dia: boolean
  ganadores: number
  entregas_pendientes: number
  premios: PremioAsignado[]
}

export interface PremioConAvance {
  premio_id: number
  posicion: number
  nombre: string
  descripcion: string | null
  cantidad: number
  sorteados: number
}

export interface AvanceDePremios {
  premios: PremioConAvance[]
  actual: { posicion: number; nombre: string; quedan: number; cantidad: number } | null
  siguiente: { posicion: number; nombre: string } | null
  sorteados: number
  total: number
}

export interface TicketPoceada {
  id_ticket: string
  zona: number
  agencia: number
  subagencia: number
  terminal: string
  vendido_en: string
  importe_centavos: number
  /** Ya formateado por el servidor, igual que en la pantalla. */
  punto_venta: string
}

export interface GanadorDeInstancia {
  id: number
  premio_instancia_id: number
  carton_number: string
  winning_position?: number
  inscripto?: { full_name: string; dni: string }
  ticket_poceada?: TicketPoceada | null
  premio_instancia?: { premio: { nombre: string } }
  entrega_premio?: {
    id: number
    fecha_entrega: string
    dni_receptor: string | null
    nombre_receptor: string
    observaciones: string | null
    foto_evidencia_path: string | null
  } | null
}

export interface SorteoItem {
  id: number
  nombre: string
  descripcion: string | null
  /** Diseño propio de la pantalla; `null` usa el general. */
  diseno: string | null
  modalidad?: 'padron' | 'poceada'
  instancias_por_sorteo: number
  is_active: boolean
  is_hidden: boolean
  created_at: string | null
  instancias?: InstanciaSorteoItem[]
  resumen?: SorteoResumen
}

export interface SorteoQueryParams {
  page?: number
  per_page?: number
  sort?: 'nombre' | 'created_at'
  direction?: 'asc' | 'desc'
  nombre?: string
}

export type SortDirection = 'asc' | 'desc'
export type SorteoSortKey = 'nombre' | 'created_at'
export interface SorteoMeta {
  sort: SorteoSortKey
  direction: SortDirection
  per_page: number
}

export interface PaginationLinks {
  first?: string | null
  last?: string | null
  prev?: string | null
  next?: string | null
}

export interface PaginationMeta {
  current_page: number
  from: number | null
  last_page: number
  links: Array<{
    url: string | null
    label: string
    active: boolean
  }>
  path: string
  per_page: number
  to: number | null
  total: number
}

export interface SorteoListResponse {
  data: SorteoItem[]
  links?: PaginationLinks
  meta?: PaginationMeta
  total_ocultos?: number
  status?: 'ok' | 'error'
  error?: { message: string }
}

export interface SorteoListProps {
  listSorteos?: SorteoListResponse | null
}
