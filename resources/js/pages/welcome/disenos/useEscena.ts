import {
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
    type RefObject,
} from 'react';
import type { Presentador } from '../hooks/useRaffle';
import { playCountdownSound, stopCountdownAudio } from '../utils/sounds';
import { puedeRearmarPorCifras } from './cambio';
import {
    cargarEscena,
    esEscena3D,
    moduloDeEscena,
    type DisenoId,
    type ModuloDeEscena,
} from './catalogo';
import type { Escena, FabricaDeEscena } from './escena';
import { avisoDeFalla } from './falla';
import { conLimite } from './limite';
import { debeAliviar, webgl2Disponible } from './rendimiento';
import { Sound } from './sonido';

/** Cuánto espera la revelación a una escena que todavía se está descargando. */
const ESPERA_ESCENA_MS = 2000;
/**
 * Tope para que la escena muestre el resultado, contado desde que llega. Deja margen sobre los
 * 4 s que pide la especificación para un equipo lento; si se pasa, la pantalla usa el Clásico.
 */
const LIMITE_DE_REVELACION_MS = 6000;
/** Medición del tiempo de cuadro en reposo: al menos 3 s y 60 cuadros, sin los primeros. */
const MEDICION_MS = 3000;
const MUESTRAS = 60;
const CUADROS_DESCARTADOS = 10;
/** Un cuadro más largo es una pestaña oculta o una pausa, no lentitud de la escena. */
const CUADRO_MAXIMO_MS = 250;

const sinSuscripcion = () => () => {};
/** En el servidor no hay placa de video que medir: se asume que hay, y el navegador corrige al hidratar. */
const webgl2EnServidor = () => true;

/** El presentador más lo que necesita el efecto que carga la escena. */
type Controles = Presentador & { montar(): void; desmontar(): void };

interface UseEscenaReturn {
    raizRef: RefObject<HTMLDivElement | null>;
    presentador: Presentador;
    /** `null` para el Clásico, o si la escena no existe o no pudo cargarse: entonces se muestra el Clásico. */
    modulo: ModuloDeEscena | null;
}

/**
 * Monta la escena del diseño activo y la conecta con el flujo del sorteo.
 * Si la escena falla en cualquier momento, la pantalla pasa al Clásico: el número siempre se ve.
 */
export function useEscena(
    diseno: DisenoId,
    cifras: number,
    sonido: boolean,
): UseEscenaReturn {
    const raizRef = useRef<HTMLDivElement | null>(null);
    const webgl2 = useSyncExternalStore(
        sinSuscripcion,
        webgl2Disponible,
        webgl2EnServidor,
    );
    const [fallido, setFallido] = useState<ModuloDeEscena | null>(null);

    const candidato =
        diseno === 'clasico' ? null : moduloDeEscena(diseno, webgl2);
    const modulo = candidato !== fallido ? candidato : null;

    const escenaRef = useRef<Escena | null>(null);
    const fabricaRef = useRef<FabricaDeEscena | null>(null);
    const moduloRef = useRef(modulo);
    const cifrasRef = useRef(cifras);
    /** Cifras con que se armó la escena montada. */
    const cifrasMontadasRef = useRef<number | null>(null);
    const sonidoRef = useRef(sonido);
    /** Último paso de la cuenta del sorteo en curso; `null` en reposo. */
    const ultimoPasoRef = useRef<number | null>(null);
    const reveladaRef = useRef(false);
    const aliviadaRef = useRef(false);

    useEffect(() => {
        moduloRef.current = modulo;
        cifrasRef.current = cifras;
        sonidoRef.current = sonido;
    });

    const [controles] = useState<Controles>(() => {
        const marcarFallo = (error?: unknown) => {
            if (error) console.error(error);
            setFallido(moduloRef.current);
        };

        const desmontar = () => {
            const escena = escenaRef.current;
            escenaRef.current = null;
            try {
                escena?.desmontar();
            } catch (error) {
                console.error(error);
            }
            raizRef.current?.replaceChildren();
        };

        const montar = () => {
            const raiz = raizRef.current;
            const fabrica = fabricaRef.current;
            if (!raiz || !fabrica) return;

            try {
                const escena = fabrica();
                escena.montar(raiz, {
                    cifras: cifrasRef.current,
                    alFallar: avisoDeFalla(
                        escena,
                        () => escenaRef.current,
                        (error) => {
                            desmontar();
                            marcarFallo(error);
                        },
                    ),
                });
                escenaRef.current = escena;
                cifrasMontadasRef.current = cifrasRef.current;
                reveladaRef.current = false;
                if (aliviadaRef.current) escena.aliviar?.();
                // Una escena que termina de cargar en medio de la cuenta se suma en el paso actual
                if (ultimoPasoRef.current !== null)
                    escena.cuenta(ultimoPasoRef.current);
            } catch (error) {
                desmontar();
                marcarFallo(error);
            }
        };

        const esperarEscena = async (): Promise<Escena | null> => {
            const limite = Date.now() + ESPERA_ESCENA_MS;
            while (!escenaRef.current && Date.now() < limite) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }

            return escenaRef.current;
        };

        return {
            montar,
            desmontar,
            antesDeSortear() {
                if (moduloRef.current && reveladaRef.current) {
                    desmontar();
                    montar();
                }
            },
            pasoDeCuenta(valor) {
                ultimoPasoRef.current = valor;
                if (!moduloRef.current) {
                    if (sonidoRef.current) playCountdownSound(valor);
                    return;
                }
                try {
                    escenaRef.current?.cuenta(valor);
                } catch (error) {
                    console.error(error);
                }
            },
            async revelar(resultado) {
                if (!moduloRef.current) {
                    ultimoPasoRef.current = null;
                    return;
                }
                const inicio = Date.now();
                try {
                    const escena = await esperarEscena();
                    if (!escena) {
                        marcarFallo(
                            new Error(
                                'La escena no terminó de cargar a tiempo.',
                            ),
                        );
                        return;
                    }
                    await conLimite(
                        escena.revelar(resultado.carton_number),
                        LIMITE_DE_REVELACION_MS - (Date.now() - inicio),
                        'La escena no mostró el resultado a tiempo.',
                    );
                    reveladaRef.current = true;
                } catch (error) {
                    marcarFallo(error);
                } finally {
                    ultimoPasoRef.current = null;
                }
            },
            cancelar() {
                ultimoPasoRef.current = null;
                stopCountdownAudio();
                if (!moduloRef.current) return;
                Sound.cut();
                desmontar();
                montar();
            },
        };
    });

    useEffect(() => {
        stopCountdownAudio();
        Sound.cut();
        aliviadaRef.current = false;
        if (!modulo) return;

        let activa = true;
        let cuadro = 0;

        const medirEnReposo = () => {
            const tiempos: number[] = [];
            let anterior = performance.now();
            const fin = anterior + MEDICION_MS;
            let vistos = 0;

            const medir = (ahora: number) => {
                // Nunca durante un sorteo
                if (
                    !activa ||
                    ultimoPasoRef.current !== null ||
                    reveladaRef.current
                )
                    return;

                const duracion = ahora - anterior;
                anterior = ahora;
                if (
                    ++vistos > CUADROS_DESCARTADOS &&
                    duracion < CUADRO_MAXIMO_MS
                )
                    tiempos.push(duracion);

                if (ahora < fin || tiempos.length < MUESTRAS) {
                    cuadro = requestAnimationFrame(medir);
                    return;
                }
                if (debeAliviar(tiempos)) {
                    aliviadaRef.current = true;
                    escenaRef.current?.aliviar?.();
                }
            };
            cuadro = requestAnimationFrame(medir);
        };

        void cargarEscena(modulo).then((fabrica) => {
            if (!activa) return;
            if (!fabrica) {
                setFallido(modulo);
                return;
            }
            fabricaRef.current = fabrica;
            controles.montar();
            if (esEscena3D(modulo)) medirEnReposo();
        });

        return () => {
            activa = false;
            cancelAnimationFrame(cuadro);
            controles.desmontar();
            fabricaRef.current = null;
        };
    }, [modulo, controles]);

    // Otro largo de cartones rearma la escena solo en reposo; si no, se aplica en el montaje siguiente
    useEffect(() => {
        if (!escenaRef.current || cifrasMontadasRef.current === cifras) return;
        if (
            !puedeRearmarPorCifras({
                enSorteo: ultimoPasoRef.current !== null,
                revelada: reveladaRef.current,
            })
        )
            return;
        controles.desmontar();
        controles.montar();
    }, [cifras, controles]);

    useEffect(() => {
        Sound.setEnabled(sonido);
        if (!sonido) stopCountdownAudio();
    }, [sonido]);

    return { raizRef, presentador: controles, modulo };
}
