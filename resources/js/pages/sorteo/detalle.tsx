import PageWrapper from '@/components/PageWrapper';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatFechaHora } from '@/lib/fechas';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import { participantes as participantesRoute } from '@/routes';
import instanciasRoutes from '@/routes/instancias';
import sorteoRoutes from '@/routes/sorteo';
import type { BreadcrumbItem } from '@/types';
import type {
    ArchivoPoceada,
    CatalogoDeAgencias,
    EstadoDeLaCola,
    InstanciaDelSorteo,
    Modalidad,
    PadronDelSorteo,
    SorteoItem,
} from '@/types/sorteo';
import { Link, router, usePoll } from '@inertiajs/react';
import { format } from 'date-fns';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import CsvImportForm from '../participantes/components/CsvImportForm';
import ArchivosPoceada from './components/ArchivosPoceada';
import DescargarExtracto, {
    tieneExtracto,
} from './components/DescargarExtracto';
import EliminarDiariaDialog from './components/EliminarDiariaDialog';
import InstanciaFormDialog from './components/InstanciaFormDialog';
import SorteoFormDialog from './components/SorteoFormDialog';
import {
    faltanTickets,
    hayQueRefrescar,
    sinTicketsHastaHoy,
    ticketsConfirmadosDelDia,
} from './utils/archivos-poceada';
import { avisoDeLaCola } from './utils/cola';
import { estaPreparando, pasoDeInstancia, TONO_CLASES } from './utils/pasos';

interface DetalleProps {
    sorteo: SorteoItem;
    /** Nombre del sorteo activo, si es otro: activar este lo desactiva. */
    otroActivo: string | null;
    /** Último padrón; `null` sin padrón y en Poceada. */
    padron: PadronDelSorteo | null;
    /** Cargas de Poceada, de la más nueva a la más vieja; `null` en padrón. */
    archivos: ArchivoPoceada[] | null;
    /** Catálogo de agencias de donde sale la localidad; `null` en padrón. */
    agencias: CatalogoDeAgencias | null;
    instancias: InstanciaDelSorteo[];
    /** Si la cola que procesa archivos y listas está trabajando. */
    cola: EstadoDeLaCola;
    maxUploadKb: number;
    maxUploadKbPoceada: number;
}

const PROPS_QUE_CAMBIAN = [
    'sorteo',
    'otroActivo',
    'padron',
    'archivos',
    'agencias',
    'instancias',
    'cola',
];

const plural = (cantidad: number, uno: string, varios: string) =>
    `${cantidad.toLocaleString('es-AR')} ${cantidad === 1 ? uno : varios}`;
const nombres = (instancias: InstanciaDelSorteo[]) =>
    instancias.map((instancia) => instancia.nombre).join(', ');
const totalPremios = (instancia: InstanciaDelSorteo) =>
    instancia.premios.reduce((total, premio) => total + premio.cantidad, 0);
const firmaPremios = (instancia: InstanciaDelSorteo) =>
    JSON.stringify(instancia.premios);

/**
 * Lo que impide sortear, en palabras. Vacío si está todo listo. `hoy` (`Y-m-d`): las diarias de días
 * de venta que todavía no llegaron no pueden tener tickets, así que no cuentan como faltantes.
 */
function loQueFalta(
    sorteo: SorteoItem,
    padron: PadronDelSorteo | null,
    archivos: ArchivoPoceada[] | null,
    pendientes: InstanciaDelSorteo[],
    hoy: string,
): string[] {
    const modalidad = sorteo.modalidad;
    const con = (paso: InstanciaDelSorteo['paso']) =>
        pendientes.filter((instancia) => instancia.paso === paso);
    const sinTickets = sinTicketsHastaHoy(pendientes, hoy);
    const sinLista = con('sin_lista').filter(
        (instancia) => !estaPreparando(instancia, modalidad),
    );
    const empezadas = con('lista_vieja').filter(
        (instancia) => !estaPreparando(instancia, modalidad),
    );
    const faltantes: string[] = [];

    if (modalidad === 'poceada') {
        if (archivos?.some((archivo) => archivo.status === 'por_confirmar')) {
            faltantes.push(
                'Hay un archivo por confirmar: revisa su desglose y confírmalo o descártalo.',
            );
        } else if (archivos?.[0]?.status === 'fallida') {
            faltantes.push(
                'El último archivo falló al procesarse: vuelve a subirlo.',
            );
        }
    } else if (padron === null) {
        faltantes.push('Carga el padrón.');
    } else if (padron.status === 'fallida') {
        faltantes.push(
            'La última importación quedó incompleta: vuelve a importar el CSV completo.',
        );
    }
    if (con('sin_premios').length > 0) {
        faltantes.push(`Sin premios: ${nombres(con('sin_premios'))}.`);
    }
    faltantes.push(...faltanTickets(sinTickets));
    if (sinLista.length > 0) {
        faltantes.push(`Sin lista preparada: ${nombres(sinLista)}.`);
    }
    if (empezadas.length > 0) {
        faltantes.push(
            `${nombres(empezadas)} ya empezó con el padrón anterior. Para usar el nuevo, ábrela y presiona "Limpiar y Cargar Participantes".`,
        );
    }
    if (pendientes.length > 0 && !sorteo.is_active) {
        faltantes.push(
            sorteo.is_hidden
                ? 'El sorteo está oculto: muéstralo para poder activarlo.'
                : 'El sorteo está inactivo: actívalo para poder sortear.',
        );
    }

    return faltantes;
}

/** Diaria con su día de venta, o final. Vacío en padrón. */
function tipoDeInstancia(instancia: InstanciaDelSorteo): string | null {
    if (instancia.tipo === 'final') {
        return instancia.fecha_venta_texto
            ? `Final, con los tickets de los días con diaria y del ${instancia.fecha_venta_texto}`
            : 'Final, con los tickets de los días con diaria';
    }

    return instancia.tipo === 'diaria' && instancia.fecha_venta_texto
        ? `Diaria, ventas del ${instancia.fecha_venta_texto}`
        : null;
}

export default function DetalleSorteo({
    sorteo,
    otroActivo,
    padron,
    archivos,
    agencias,
    instancias,
    cola,
    maxUploadKb,
    maxUploadKbPoceada,
}: DetalleProps) {
    const [editando, setEditando] = useState(false);
    const [creandoInstancia, setCreandoInstancia] = useState(false);
    const [instanciaEditada, setInstanciaEditada] =
        useState<InstanciaDelSorteo | null>(null);
    const [diariaAEliminar, setDiariaAEliminar] =
        useState<InstanciaDelSorteo | null>(null);
    const [guardando, setGuardando] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const modalidad: Modalidad = sorteo.modalidad ?? 'padron';
    const esPoceada = modalidad === 'poceada';
    const pendientes = instancias.filter(
        (instancia) => instancia.estado !== 'finalizada',
    );
    const lista = pendientes.find((instancia) => instancia.paso === 'lista');
    const cargando = esPoceada
        ? Boolean(archivos?.some((archivo) => archivo.status === 'procesando'))
        : padron?.status === 'procesando';
    const esperando =
        cargando ||
        pendientes.some((instancia) => estaPreparando(instancia, modalidad));
    const actualizar = esPoceada
        ? hayQueRefrescar(archivos ?? [], pendientes)
        : cargando ||
          (padron?.status === 'completada' &&
              pendientes.some((instancia) => !instancia.lista_al_dia));
    const faltantes = loQueFalta(
        sorteo,
        padron,
        archivos,
        pendientes,
        format(new Date(), 'yyyy-MM-dd'),
    );
    // Con archivos cargados (salvo descartados) ya no se puede cambiar la modalidad
    const tieneCargas = esPoceada
        ? Boolean(archivos?.some((archivo) => archivo.status !== 'descartada'))
        : padron !== null;

    const base =
        pendientes.find((instancia) => instancia.premios.length > 0) ??
        instancias.find((instancia) => instancia.premios.length > 0);
    const distintas = base
        ? pendientes.filter(
              (instancia) => firmaPremios(instancia) !== firmaPremios(base),
          )
        : [];

    const { start, stop } = usePoll(
        3000,
        { only: PROPS_QUE_CAMBIAN },
        { autoStart: false },
    );

    useEffect(() => {
        if (!actualizar) return;
        start();
        return stop;
        // start y stop cambian en cada render
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [actualizar]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sorteos', href: '/sorteo' },
        { title: sorteo.nombre, href: `/sorteo/${sorteo.id}` },
    ];

    const guardar = async (accion: () => Promise<unknown>) => {
        setGuardando(true);
        setError(null);
        try {
            await accion();
        } catch (e) {
            setError(
                e instanceof Error
                    ? e.message
                    : 'No se pudo guardar el cambio.',
            );
        } finally {
            setGuardando(false);
            router.reload({ only: PROPS_QUE_CAMBIAN });
        }
    };

    const cambiarActivo = () =>
        guardar(() =>
            postJson(
                sorteoRoutes.toggleStatus.url(sorteo.id),
                { is_active: !sorteo.is_active },
                'No se pudo cambiar el estado del sorteo.',
            ),
        );

    const cambiarVisibilidad = () =>
        guardar(() =>
            postJson(
                sorteoRoutes.toggleVisibility.url(sorteo.id),
                { is_hidden: !sorteo.is_hidden },
                'No se pudo cambiar la visibilidad del sorteo.',
            ),
        );

    const prepararLista = (instancia: InstanciaDelSorteo) => {
        setGuardando(true);
        setError(null);
        router.post(
            instanciasRoutes.clean.url({ instancia: instancia.id }),
            {},
            {
                preserveScroll: true,
                onError: (errors) =>
                    setError(errors.error ?? 'No se pudo preparar la lista.'),
                onFinish: () => setGuardando(false),
            },
        );
    };

    const acciones = (instancia: InstanciaDelSorteo) => {
        const abrir = (
            texto: string,
            variant: 'default' | 'outline' = 'outline',
        ) => (
            <Button size="sm" variant={variant} asChild>
                <Link
                    href={instanciasRoutes.show.url({
                        instancia: instancia.id,
                    })}
                >
                    {texto}
                </Link>
            </Button>
        );

        if (instancia.paso === 'finalizada') {
            return (
                <>
                    {tieneExtracto(
                        modalidad,
                        instancia.estado,
                        instancia.ganadores,
                    ) && (
                        <DescargarExtracto
                            href={instanciasRoutes.extracto.url({
                                instancia: instancia.id,
                            })}
                            final={instancia.tipo === 'final'}
                            size="sm"
                        />
                    )}
                    {abrir('Ver ganadores')}
                </>
            );
        }
        if (instancia.paso === 'lista') return abrir('Ir a sortear', 'default');

        const preparando = estaPreparando(instancia, modalidad);

        // En Poceada la lista se prepara sola: el botón aparece solo si su armado falló
        if (esPoceada && preparando) {
            return (
                <Button size="sm" variant="outline" disabled>
                    Preparando la lista…
                </Button>
            );
        }

        if (instancia.paso === 'sin_lista' || preparando) {
            return (
                <Button
                    size="sm"
                    variant="outline"
                    disabled={guardando}
                    onClick={() => prepararLista(instancia)}
                >
                    Preparar lista
                </Button>
            );
        }

        return (
            <>
                {instancia.premios.length === 0 && (
                    <Button size="sm" asChild>
                        <Link
                            href={sorteoRoutes.premios.edit.url(sorteo.id, {
                                query: { instancia: String(instancia.id) },
                            })}
                        >
                            Agregar premios
                        </Link>
                    </Button>
                )}
                {abrir('Abrir')}
            </>
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title={sorteo.nombre}
                description={sorteo.descripcion ?? undefined}
                action={
                    <div className="mt-4 flex flex-wrap items-center gap-2 sm:mt-0">
                        <Badge
                            variant={sorteo.is_active ? 'default' : 'secondary'}
                        >
                            {sorteo.is_active ? 'Activo' : 'Inactivo'}
                        </Badge>
                        <Button
                            variant="outline"
                            onClick={() => setEditando(true)}
                        >
                            <Pencil />
                            Editar nombre
                        </Button>
                        {!sorteo.is_active && (
                            <Button
                                variant="outline"
                                disabled={guardando}
                                onClick={cambiarVisibilidad}
                            >
                                {sorteo.is_hidden ? 'Mostrar' : 'Ocultar'}
                            </Button>
                        )}
                        <Button
                            variant={sorteo.is_active ? 'outline' : 'default'}
                            disabled={guardando || sorteo.is_hidden}
                            onClick={cambiarActivo}
                        >
                            {sorteo.is_active
                                ? 'Desactivar sorteo'
                                : 'Activar sorteo'}
                        </Button>
                    </div>
                }
            >
                <div className="space-y-6">
                    <p className="text-sm text-muted-foreground">
                        Solo puede haber un sorteo activo a la vez
                        {sorteo.is_active
                            ? ': este es el que se muestra en la pantalla del sorteo.'
                            : otroActivo
                              ? `. Ahora es “${otroActivo}”: si activas este, el otro se desactiva.`
                              : '. Ahora no hay ninguno.'}
                    </p>

                    {error && (
                        <Alert variant="destructive">
                            <AlertDescription>{error}</AlertDescription>
                        </Alert>
                    )}

                    {avisoDeLaCola(cola) && (
                        <Alert
                            variant={cola.demorada ? 'destructive' : 'default'}
                            role="alert"
                        >
                            <AlertDescription>
                                {avisoDeLaCola(cola)}
                            </AlertDescription>
                        </Alert>
                    )}

                    <Aviso
                        esperando={esperando}
                        cargando={cargando}
                        modalidad={modalidad}
                        faltantes={faltantes}
                        sinInstancias={instancias.length === 0}
                        finalizado={
                            instancias.length > 0 && pendientes.length === 0
                        }
                        lista={lista}
                        proxima={pendientes[0]}
                        extractoFinal={
                            esPoceada &&
                            instancias.some(
                                (instancia) => instancia.ganadores > 0,
                            )
                                ? sorteoRoutes.extractoFinal.url(sorteo.id)
                                : undefined
                        }
                    />

                    {esPoceada ? (
                        <ArchivosPoceada
                            sorteo={sorteo}
                            archivos={archivos ?? []}
                            agencias={agencias}
                            maxUploadKb={maxUploadKbPoceada}
                        />
                    ) : (
                        <Card>
                            <CardContent className="space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <h2 className="text-lg font-semibold">
                                        Padrón
                                    </h2>
                                    {padron && (
                                        <span
                                            className={cn(
                                                'text-sm font-medium',
                                                TONO_CLASES[
                                                    padron.status ===
                                                    'completada'
                                                        ? 'listo'
                                                        : padron.status ===
                                                            'procesando'
                                                          ? 'espera'
                                                          : 'falta'
                                                ],
                                            )}
                                        >
                                            {padron.status === 'completada'
                                                ? 'Completo'
                                                : padron.status === 'procesando'
                                                  ? 'Cargando'
                                                  : 'Incompleto'}
                                        </span>
                                    )}
                                </div>
                                {padron && <DatosPadron padron={padron} />}
                                <CsvImportForm
                                    initialSorteoId={sorteo.id}
                                    maxUploadKb={maxUploadKb}
                                    compact
                                />
                                <div className="flex flex-wrap justify-between gap-x-6 gap-y-1 text-sm text-muted-foreground">
                                    <span>
                                        Al terminar la carga, las listas de las
                                        instancias que aún no empezaron se
                                        preparan solas.
                                    </span>
                                    <Link
                                        href={participantesRoute.url({
                                            query: {
                                                sorteo_id: String(sorteo.id),
                                            },
                                        })}
                                        className="underline underline-offset-4"
                                    >
                                        Ver inscriptos e historial
                                    </Link>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardContent className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="text-lg font-semibold">
                                    Premios
                                </h2>
                                {pendientes.some(
                                    (instancia) => instancia.ganadores === 0,
                                ) && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={sorteoRoutes.premios.edit.url(
                                                sorteo.id,
                                            )}
                                        >
                                            {base
                                                ? 'Editar premios'
                                                : 'Agregar premios'}
                                        </Link>
                                    </Button>
                                )}
                            </div>
                            {base ? (
                                <>
                                    <ul className="flex flex-wrap gap-x-8 gap-y-2 text-sm">
                                        {base.premios.map((premio) => (
                                            <li key={premio.posicion}>
                                                <strong className="font-semibold">
                                                    {premio.posicion}.º
                                                </strong>{' '}
                                                {premio.nombre},{' '}
                                                {plural(
                                                    premio.cantidad,
                                                    'unidad',
                                                    'unidades',
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                    <p className="text-sm text-muted-foreground">
                                        {distintas.length === 0
                                            ? pendientes.length > 1
                                                ? 'Iguales en las instancias pendientes.'
                                                : `De ${base.nombre}.`
                                            : `De ${base.nombre}. Son distintos o faltan en: ${nombres(distintas)}.`}
                                    </p>
                                </>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Todavía no hay premios. Se cargan una vez
                                    para todas las instancias que elijas.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="space-y-1">
                            <div className="flex flex-wrap items-center justify-between gap-3 pb-2">
                                <h2 className="text-lg font-semibold">
                                    Instancias
                                </h2>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setCreandoInstancia(true)}
                                >
                                    <Plus />
                                    Agregar instancia
                                </Button>
                            </div>
                            {instancias.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    No hay instancias. Agrega una por cada
                                    fecha.
                                </p>
                            )}
                            <ul>
                                {instancias.map((instancia) => {
                                    const { texto, tono } = pasoDeInstancia(
                                        instancia,
                                        modalidad,
                                    );
                                    const tipo = tipoDeInstancia(instancia);

                                    return (
                                        <li
                                            key={instancia.id}
                                            className="grid items-center gap-x-4 gap-y-2 border-t py-3 text-sm sm:grid-cols-2 xl:grid-cols-[1.2fr_1.4fr_1.2fr_19rem]"
                                        >
                                            <div>
                                                <div className="font-semibold">
                                                    {instancia.nombre}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {instancia.fecha_ejecucion_input &&
                                                        formatFechaHora(
                                                            instancia.fecha_ejecucion_input,
                                                        )}
                                                </div>
                                                {tipo && (
                                                    <div className="text-muted-foreground">
                                                        {tipo}
                                                    </div>
                                                )}
                                            </div>
                                            <div className={TONO_CLASES[tono]}>
                                                {texto}
                                            </div>
                                            <div className="text-muted-foreground">
                                                {instancia.ganadores > 0
                                                    ? `${instancia.ganadores} de ${plural(totalPremios(instancia), 'premio sorteado', 'premios sorteados')}${instancia.entregas_pendientes > 0 ? `, ${plural(instancia.entregas_pendientes, 'entrega pendiente', 'entregas pendientes')}` : ''}`
                                                    : `${esPoceada ? plural(instancia.participantes, 'ticket', 'tickets') : plural(instancia.participantes, 'cartón', 'cartones')}, ${plural(totalPremios(instancia), 'premio', 'premios')}`}
                                            </div>
                                            <div className="flex flex-wrap gap-2 xl:justify-end">
                                                {instancia.estado !==
                                                    'finalizada' && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            setInstanciaEditada(
                                                                instancia,
                                                            )
                                                        }
                                                    >
                                                        Editar
                                                    </Button>
                                                )}
                                                {instancia.se_puede_eliminar && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-destructive hover:bg-destructive/10 hover:text-destructive dark:hover:bg-destructive/20"
                                                        onClick={() =>
                                                            setDiariaAEliminar(
                                                                instancia,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                        Eliminar
                                                    </Button>
                                                )}
                                                {acciones(instancia)}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        </CardContent>
                    </Card>
                </div>

                <SorteoFormDialog
                    key={[
                        sorteo.nombre,
                        sorteo.descripcion,
                        sorteo.diseno,
                        modalidad,
                        sorteo.diseno_extracto,
                        sorteo.firmante_1_nombre,
                        sorteo.firmante_1_cargo,
                        sorteo.firmante_2_nombre,
                        sorteo.firmante_2_cargo,
                    ].join('|')}
                    sorteo={sorteo}
                    tieneCargas={tieneCargas}
                    open={editando}
                    onOpenChange={setEditando}
                />
                <InstanciaFormDialog
                    key={`nueva-${modalidad}`}
                    open={creandoInstancia}
                    onOpenChange={setCreandoInstancia}
                    sorteoId={sorteo.id}
                    modalidad={modalidad}
                />
                {instanciaEditada && (
                    <InstanciaFormDialog
                        key={instanciaEditada.id}
                        open
                        onOpenChange={() => setInstanciaEditada(null)}
                        sorteoId={sorteo.id}
                        modalidad={modalidad}
                        instancia={instanciaEditada}
                    />
                )}
                {diariaAEliminar && (
                    <EliminarDiariaDialog
                        key={diariaAEliminar.id}
                        diaria={diariaAEliminar}
                        ticketsConfirmados={
                            diariaAEliminar.fecha_venta
                                ? ticketsConfirmadosDelDia(
                                      archivos ?? [],
                                      diariaAEliminar.fecha_venta,
                                  )
                                : 0
                        }
                        onClose={() => setDiariaAEliminar(null)}
                    />
                )}
            </PageWrapper>
        </AppLayout>
    );
}

interface AvisoProps {
    esperando: boolean;
    cargando: boolean;
    modalidad: Modalidad;
    faltantes: string[];
    sinInstancias: boolean;
    finalizado: boolean;
    lista?: InstanciaDelSorteo;
    proxima?: InstanciaDelSorteo;
    /** Dirección del extracto final, en Estímulo Poceada con ganadores. */
    extractoFinal?: string;
}

function Aviso({
    esperando,
    cargando,
    modalidad,
    faltantes,
    sinInstancias,
    finalizado,
    lista,
    proxima,
    extractoFinal,
}: AvisoProps) {
    const caja =
        'flex flex-wrap items-center gap-x-8 gap-y-3 rounded-lg border px-5 py-4 text-sm';

    if (finalizado) {
        return (
            <div className={cn(caja, 'justify-between bg-muted/40')}>
                Todas las instancias finalizaron.
                {extractoFinal && (
                    <DescargarExtracto href={extractoFinal} final size="sm" />
                )}
            </div>
        );
    }

    if (sinInstancias || faltantes.length > 0) {
        const pasos = [
            ...faltantes,
            ...(sinInstancias ? ['Agrega al menos una instancia.'] : []),
        ];

        return (
            <div
                className={cn(
                    caja,
                    'border-amber-600/50 bg-amber-50 dark:bg-amber-950/30',
                )}
            >
                <strong className={TONO_CLASES.falta}>
                    {pasos.length === 1
                        ? 'Falta 1 paso'
                        : `Faltan ${pasos.length} pasos`}
                </strong>
                <ul className="min-w-0 flex-1 space-y-1">
                    {pasos.map((paso) => (
                        <li key={paso}>{paso}</li>
                    ))}
                </ul>
            </div>
        );
    }

    if (esperando) {
        return (
            <div
                className={cn(
                    caja,
                    'border-blue-600/50 bg-blue-50 dark:bg-blue-950/30',
                )}
                role="status"
            >
                <strong className={TONO_CLASES.espera}>
                    {cargando
                        ? modalidad === 'poceada'
                            ? 'Procesando el archivo'
                            : 'Cargando el padrón'
                        : 'Preparando las listas'}
                </strong>
                <span>
                    Mientras tanto no se puede sortear. Esta página se actualiza
                    sola.
                </span>
            </div>
        );
    }

    return (
        <div
            className={cn(
                caja,
                'border-green-600/50 bg-green-50 dark:bg-green-950/30',
            )}
        >
            <strong className={TONO_CLASES.listo}>Todo listo</strong>
            <span className="flex-1">
                {proxima?.fecha_ejecucion_input &&
                    `Sigue ${(lista ?? proxima).nombre}, ${formatFechaHora((lista ?? proxima).fecha_ejecucion_input ?? proxima.fecha_ejecucion_input)}.`}
            </span>
            {lista && (
                <Button asChild>
                    <Link
                        href={instanciasRoutes.show.url({
                            instancia: lista.id,
                        })}
                    >
                        Ir a sortear
                    </Link>
                </Button>
            )}
        </div>
    );
}

function DatosPadron({ padron }: { padron: PadronDelSorteo }) {
    const avance =
        padron.total_rows > 0
            ? Math.floor((padron.processed_rows / padron.total_rows) * 100)
            : 0;

    return (
        <div className="space-y-2 text-sm">
            <div className="flex flex-wrap gap-x-6 gap-y-1">
                <span className="font-medium break-all">
                    {padron.file_name}
                </span>
                <span className="text-muted-foreground">
                    {padron.status === 'procesando'
                        ? `${padron.processed_rows.toLocaleString('es-AR')} de ${padron.total_rows.toLocaleString('es-AR')} filas`
                        : plural(padron.total_rows, 'fila', 'filas')}
                    {padron.created_at &&
                        `, ${new Date(padron.created_at).toLocaleString('es-AR', { dateStyle: 'short', timeStyle: 'short' })}`}
                </span>
            </div>
            {padron.status === 'procesando' && (
                <div
                    role="progressbar"
                    aria-label="Carga del padrón"
                    aria-valuenow={avance}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    className="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full bg-blue-500 transition-all"
                        style={{ width: `${avance}%` }}
                    />
                </div>
            )}
        </div>
    );
}
