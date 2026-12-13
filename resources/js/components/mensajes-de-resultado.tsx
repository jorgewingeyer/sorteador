import {
    agregarMensaje,
    escucharMensajes,
    mensajeDeErrorHttp,
    mostrarError,
    mostrarExito,
    SIN_CONEXION,
    type Mensaje,
} from '@/lib/mensajes';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

const DURACION_MS: Record<Mensaje['tipo'], number> = {
    exito: 5000,
    error: 8000,
};

/**
 * Muestra en una esquina el resultado de cada acción del panel: el mensaje que el servidor deja en la
 * sesión (éxito o error), los errores del servidor que no son de validación y la falta de conexión.
 */
export function MensajesDeResultado() {
    const { flash } = usePage<SharedData>().props;
    const [visibles, setVisibles] = useState<Mensaje[]>([]);
    const ultimoFlash = useRef<SharedData['flash'] | null>(null);

    useEffect(
        () =>
            escucharMensajes((nuevo) =>
                setVisibles((actuales) => agregarMensaje(actuales, nuevo)),
            ),
        [],
    );

    useEffect(() => {
        if (!flash || flash === ultimoFlash.current) {
            return;
        }

        ultimoFlash.current = flash;

        if (flash.success) {
            mostrarExito(flash.success);
        }

        if (flash.error) {
            mostrarError(flash.error);
        }
    }, [flash]);

    useEffect(() => {
        const dejarRespuestasInvalidas = router.on('invalid', (event) => {
            const texto = mensajeDeErrorHttp(
                event.detail.response.status,
                import.meta.env.DEV,
            );

            if (texto !== null) {
                event.preventDefault();
                mostrarError(texto);
            }
        });

        const dejarExcepciones = router.on('exception', (event) => {
            event.preventDefault();
            mostrarError(SIN_CONEXION);
        });

        return () => {
            dejarRespuestasInvalidas();
            dejarExcepciones();
        };
    }, []);

    const cerrar = useCallback(
        (id: number) =>
            setVisibles((actuales) =>
                actuales.filter((mensaje) => mensaje.id !== id),
            ),
        [],
    );

    return (
        <div className="pointer-events-none fixed right-4 bottom-4 z-[100] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2">
            {visibles.map((mensaje) => (
                <Aviso key={mensaje.id} mensaje={mensaje} onCerrar={cerrar} />
            ))}
        </div>
    );
}

function Aviso({
    mensaje,
    onCerrar,
}: {
    mensaje: Mensaje;
    onCerrar: (id: number) => void;
}) {
    useEffect(() => {
        const temporizador = setTimeout(
            () => onCerrar(mensaje.id),
            DURACION_MS[mensaje.tipo],
        );

        return () => clearTimeout(temporizador);
    }, [mensaje.id, mensaje.tipo, onCerrar]);

    const esError = mensaje.tipo === 'error';
    const Icono = esError ? AlertCircle : CheckCircle2;

    return (
        <div
            role={esError ? 'alert' : 'status'}
            aria-live={esError ? 'assertive' : 'polite'}
            className={cn(
                'pointer-events-auto flex items-start gap-3 rounded-lg border px-4 py-3 text-sm shadow-lg',
                esError
                    ? 'border-red-500/50 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100'
                    : 'border-green-500/50 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100',
            )}
        >
            <Icono
                className={cn(
                    'mt-0.5 size-4 shrink-0',
                    esError
                        ? 'text-red-600 dark:text-red-400'
                        : 'text-green-600 dark:text-green-400',
                )}
            />
            <p className="flex-1">{mensaje.texto}</p>
            <button
                type="button"
                onClick={() => onCerrar(mensaje.id)}
                aria-label="Cerrar"
                className="shrink-0 rounded opacity-70 transition hover:opacity-100"
            >
                <X className="size-4" />
            </button>
        </div>
    );
}
