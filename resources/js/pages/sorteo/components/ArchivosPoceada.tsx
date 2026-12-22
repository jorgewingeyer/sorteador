import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { participantes } from '@/routes';
import importacionesRoutes from '@/routes/importaciones';
import type {
    ArchivoPoceada,
    CatalogoDeAgencias,
    SorteoItem,
} from '@/types/sorteo';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    contar,
    diariasSorteadas,
    hayArchivoSinTerminar,
    ticketsConfirmadosDelArchivo,
    type DestinoDeTicketsTardios,
} from '../utils/archivos-poceada';
import { TONO_CLASES } from '../utils/pasos';
import CatalogoAgencias from './CatalogoAgencias';
import CargaPoceada from './DesgloseArchivoPoceada';
import DialogoArchivoPoceada, {
    type AccionSobreArchivo,
} from './DialogosArchivoPoceada';
import SubirArchivoPoceada from './SubirArchivoPoceada';

interface ArchivosPoceadaProps {
    sorteo: SorteoItem;
    archivos: ArchivoPoceada[];
    agencias: CatalogoDeAgencias | null;
    maxUploadKb: number;
}

/**
 * Archivos de tickets de un sorteo Estímulo Poceada: subida, desglose de cada carga y su
 * confirmación o descarte. Los tickets de una carga participan recién cuando se confirma.
 */
export default function ArchivosPoceada({
    sorteo,
    archivos,
    agencias,
    maxUploadKb,
}: ArchivosPoceadaProps) {
    const [accion, setAccion] = useState<{
        tipo: AccionSobreArchivo;
        id: number;
    } | null>(null);
    const [enviando, setEnviando] = useState(false);
    const [recargando, setRecargando] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [destino, setDestino] = useState<DestinoDeTicketsTardios | null>(
        null,
    );

    // El diálogo muestra siempre la versión más reciente de la carga
    const archivoDeLaAccion = accion
        ? (archivos.find((archivo) => archivo.id === accion.id) ?? null)
        : null;

    const confirmados = archivos
        .filter((archivo) => archivo.status === 'completada')
        .reduce(
            (total, archivo) => total + ticketsConfirmadosDelArchivo(archivo),
            0,
        );

    const abrir = (tipo: AccionSobreArchivo, archivo: ArchivoPoceada) => {
        setError(null);
        setDestino(null);

        if (tipo !== 'confirmar') {
            setAccion({ tipo, id: archivo.id });

            return;
        }

        // Mientras un archivo espera confirmación el detalle no se consulta solo: antes de mostrar dónde
        // juega cada día se traen las diarias y el desglose actuales (otro operador pudo cambiarlos)
        setRecargando(true);
        router.reload({
            only: ['archivos', 'instancias'],
            onFinish: () => {
                setRecargando(false);
                setAccion({ tipo, id: archivo.id });
            },
        });
    };

    const cerrar = () => {
        if (!enviando) {
            setAccion(null);
            setError(null);
        }
    };

    const ejecutar = () => {
        if (!accion) {
            return;
        }

        const { tipo, id } = accion;
        const ruta =
            tipo === 'confirmar'
                ? importacionesRoutes.confirmar
                : importacionesRoutes.descartar;
        // Al confirmar viajan las fechas que el diálogo mostró con la diaria ya sorteada: si cambiaron, el
        // servidor rechaza la confirmación y el diálogo se actualiza
        const datos =
            tipo === 'confirmar' && archivoDeLaAccion
                ? {
                      diarias_sorteadas: diariasSorteadas(
                          archivoDeLaAccion.fechas,
                      ),
                      tickets_de_diarias_sorteadas: destino,
                  }
                : {};

        setEnviando(true);
        setError(null);
        router.post(ruta.url({ importLog: id }), datos, {
            preserveScroll: true,
            // El aviso de que salió bien lo deja el servidor en la sesión
            onSuccess: () => setAccion(null),
            // El diálogo queda abierto con el motivo
            onError: (errores) =>
                setError(
                    errores.error ??
                        Object.values(errores)[0] ??
                        (tipo === 'confirmar'
                            ? 'No se pudo confirmar el archivo.'
                            : 'No se pudo descartar el archivo.'),
                ),
            onFinish: () => setEnviando(false),
        });
    };

    return (
        <Card>
            <CardContent className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">
                        Archivos de la Poceada
                    </h2>
                    {archivos.length > 0 && (
                        <div className="flex flex-wrap items-center gap-3">
                            {confirmados > 0 && (
                                <span
                                    className={cn(
                                        'text-sm font-medium',
                                        TONO_CLASES.listo,
                                    )}
                                >
                                    {contar(
                                        confirmados,
                                        'ticket confirmado',
                                        'tickets confirmados',
                                    )}
                                </span>
                            )}
                            <Button size="sm" variant="outline" asChild>
                                <Link
                                    href={participantes.url({
                                        query: { sorteo_id: sorteo.id },
                                    })}
                                >
                                    Ver los tickets
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <SubirArchivoPoceada
                    sorteoId={sorteo.id}
                    maxUploadKb={maxUploadKb}
                    bloqueado={hayArchivoSinTerminar(archivos)}
                />
                <p className="text-sm text-muted-foreground">
                    Sube un archivo por día. Cuando termina de procesarse,
                    revisa el desglose y confírmalo: recién entonces sus tickets
                    participan y las listas se preparan solas.
                </p>

                <CatalogoAgencias agencias={agencias} />

                {archivos.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay archivos cargados.
                    </p>
                ) : (
                    <ul className="space-y-4">
                        {archivos.map((archivo) => (
                            <CargaPoceada
                                key={archivo.id}
                                sorteoId={sorteo.id}
                                archivo={archivo}
                                ocupado={enviando || recargando}
                                onConfirmar={() => abrir('confirmar', archivo)}
                                onDescartar={() => abrir('descartar', archivo)}
                            />
                        ))}
                    </ul>
                )}
            </CardContent>

            <DialogoArchivoPoceada
                accion={accion?.tipo ?? null}
                archivo={archivoDeLaAccion}
                enviando={enviando}
                error={error}
                destino={destino}
                onDestino={setDestino}
                onCancelar={cerrar}
                onAceptar={ejecutar}
            />
        </Card>
    );
}
