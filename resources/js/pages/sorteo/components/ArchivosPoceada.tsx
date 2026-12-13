import { Alert, AlertDescription } from '@/components/ui/alert';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import importacionesRoutes from '@/routes/importaciones';
import type { ArchivoPoceada, SorteoItem } from '@/types/sorteo';
import { router } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { contar, hayArchivoSinTerminar } from '../utils/archivos-poceada';
import { TONO_CLASES } from '../utils/pasos';
import CargaPoceada from './DesgloseArchivoPoceada';
import DialogoArchivoPoceada, {
    type AccionSobreArchivo,
} from './DialogosArchivoPoceada';
import SubirArchivoPoceada from './SubirArchivoPoceada';

interface ArchivosPoceadaProps {
    sorteo: SorteoItem;
    archivos: ArchivoPoceada[];
    maxUploadKb: number;
}

/** Cuánto queda a la vista el aviso de una acción que salió bien. */
const DURACION_DEL_MENSAJE_MS = 6000;

/**
 * Archivos de tickets de un sorteo Estímulo Poceada: subida, desglose de cada carga y su
 * confirmación o descarte. Los tickets de una carga participan recién cuando se confirma.
 */
export default function ArchivosPoceada({
    sorteo,
    archivos,
    maxUploadKb,
}: ArchivosPoceadaProps) {
    const [accion, setAccion] = useState<{
        tipo: AccionSobreArchivo;
        id: number;
    } | null>(null);
    const [enviando, setEnviando] = useState(false);
    const [mensaje, setMensaje] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (!mensaje) {
            return;
        }

        const temporizador = setTimeout(
            () => setMensaje(null),
            DURACION_DEL_MENSAJE_MS,
        );

        return () => clearTimeout(temporizador);
    }, [mensaje]);

    // El diálogo muestra siempre la versión más reciente de la carga
    const archivoDeLaAccion = accion
        ? (archivos.find((archivo) => archivo.id === accion.id) ?? null)
        : null;

    const confirmados = archivos
        .filter((archivo) => archivo.status === 'completada')
        .reduce((total, archivo) => total + (archivo.resumen.tickets ?? 0), 0);

    const abrir = (tipo: AccionSobreArchivo, archivo: ArchivoPoceada) => {
        setMensaje(null);
        setError(null);
        setAccion({ tipo, id: archivo.id });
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

        setEnviando(true);
        setError(null);
        router.post(
            ruta.url({ importLog: id }),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setAccion(null);
                    setMensaje(
                        tipo === 'confirmar'
                            ? 'Archivo confirmado.'
                            : 'Archivo descartado.',
                    );
                },
                // El diálogo queda abierto con el motivo
                onError: (errores) =>
                    setError(
                        errores.error ??
                            (tipo === 'confirmar'
                                ? 'No se pudo confirmar el archivo.'
                                : 'No se pudo descartar el archivo.'),
                    ),
                onFinish: () => setEnviando(false),
            },
        );
    };

    return (
        <Card>
            <CardContent className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">
                        Archivos de la Poceada
                    </h2>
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
                </div>

                {mensaje && (
                    <Alert
                        role="status"
                        className="border-green-500/50 bg-green-50 text-green-900 dark:bg-green-900/20 dark:text-green-100"
                    >
                        <CheckCircle2 className="size-4 text-green-600 dark:text-green-400" />
                        <AlertDescription className="text-current">
                            {mensaje}
                        </AlertDescription>
                    </Alert>
                )}

                <SubirArchivoPoceada
                    sorteoId={sorteo.id}
                    maxUploadKb={maxUploadKb}
                    bloqueado={hayArchivoSinTerminar(archivos)}
                    onEmpezar={() => setMensaje(null)}
                    onSubido={() =>
                        setMensaje('Archivo recibido: se está procesando.')
                    }
                />
                <p className="text-sm text-muted-foreground">
                    Sube un archivo por día. Cuando termina de procesarse,
                    revisa el desglose y confírmalo: recién entonces sus tickets
                    participan y las listas se preparan solas.
                </p>

                {archivos.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay archivos cargados.
                    </p>
                ) : (
                    <ul className="space-y-4">
                        {archivos.map((archivo) => (
                            <CargaPoceada
                                key={archivo.id}
                                archivo={archivo}
                                ocupado={enviando}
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
                onCancelar={cerrar}
                onAceptar={ejecutar}
            />
        </Card>
    );
}
