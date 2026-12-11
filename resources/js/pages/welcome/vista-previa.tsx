import GuestLayout from '@/layouts/guest-layout';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PantallaDelSorteo } from './components/PantallaDelSorteo';
import { normalizarDiseno } from './disenos/catalogo';
import { useEscena } from './disenos/useEscena';
import { useSonidoDesbloqueado } from './disenos/useSonidoDesbloqueado';
import {
    CIFRAS_DE_MUESTRA,
    useSorteoDeMuestra,
    type Muestra,
} from './hooks/useSorteoDeMuestra';
import './welcome.css';

interface VistaPreviaProps {
    diseno: string;
    sonido: boolean;
}

const MUESTRAS: { valor: Muestra; nombre: string }[] = [
    { valor: 'corto', nombre: '5 cifras' },
    { valor: 'largo', nombre: '18 cifras' },
    { valor: 'texto', nombre: 'Con letras' },
];

const botonBarra =
    'rounded-full px-3 py-1 font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-40';

/** Ensayo de un diseño con un sorteo de muestra. No toca la pantalla al aire ni los sorteos. */
export default function VistaPrevia({
    diseno,
    sonido: sonidoInicial,
}: VistaPreviaProps) {
    const { disenosPantalla } = usePage<SharedData>().props;
    const [muestra, setMuestra] = useState<Muestra>('corto');
    const [fallar, setFallar] = useState(false);
    const [sonido, setSonido] = useState(sonidoInicial);
    const cifras = CIFRAS_DE_MUESTRA[muestra];
    const escena = useEscena(normalizarDiseno(diseno), cifras, sonido);
    const {
        isDrawing,
        winner,
        showConfetti,
        countdown,
        handleDraw,
        resetRaffle,
    } = useSorteoDeMuestra(escena.presentador, muestra, fallar);
    const nombre =
        disenosPantalla.find((opcion) => opcion.value === diseno)?.label ??
        diseno;

    useSonidoDesbloqueado();

    const cerrarGanador = () => {
        resetRaffle();
        escena.presentador.cancelar();
    };

    const elegirMuestra = (valor: Muestra) => {
        cerrarGanador();
        setMuestra(valor);
    };

    return (
        <GuestLayout>
            <Head title={`Vista previa · ${nombre}`}>
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link
                    rel="preconnect"
                    href="https://fonts.gstatic.com"
                    crossOrigin=""
                />
                <link
                    href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800;900&family=Playfair+Display:wght@700;900&display=swap"
                    rel="stylesheet"
                />
            </Head>

            <PantallaDelSorteo
                modulo={escena.modulo}
                raizRef={escena.raizRef}
                cifras={cifras}
                sorteoNombre="Sorteo de muestra"
                instanciaNombre={nombre}
                countdown={countdown}
                winner={winner}
                showConfetti={showConfetti}
                puedeSortear
                isDrawing={isDrawing}
                isLocked={false}
                isAuthenticated
                onDraw={handleDraw}
                onClose={cerrarGanador}
            />

            <div className="fixed bottom-3 left-1/2 z-[60] flex -translate-x-1/2 flex-wrap items-center justify-center gap-2 rounded-full border border-white/15 bg-black/60 px-4 py-2 text-xs text-white/80 backdrop-blur">
                <span className="font-semibold text-white">
                    Vista previa: no afecta la pantalla al aire
                </span>
                <span className="h-4 w-px bg-white/20" />
                {MUESTRAS.map((opcion) => (
                    <button
                        key={opcion.valor}
                        type="button"
                        disabled={isDrawing}
                        onClick={() => elegirMuestra(opcion.valor)}
                        className={`${botonBarra} ${muestra === opcion.valor ? 'bg-white/20 text-white' : 'hover:bg-white/10'}`}
                        aria-pressed={muestra === opcion.valor}
                    >
                        {opcion.nombre}
                    </button>
                ))}
                <span className="h-4 w-px bg-white/20" />
                <button
                    type="button"
                    disabled={isDrawing}
                    onClick={() => setFallar((valor) => !valor)}
                    className={`${botonBarra} ${fallar ? 'bg-amber-400/30 text-white' : 'hover:bg-white/10'}`}
                    aria-pressed={fallar}
                >
                    Simular que no se realiza
                </button>
                <button
                    type="button"
                    onClick={() => setSonido((valor) => !valor)}
                    className={`${botonBarra} ${sonido ? 'bg-white/20 text-white' : 'hover:bg-white/10'}`}
                    aria-pressed={sonido}
                >
                    Sonido: {sonido ? 'activado' : 'apagado'}
                </button>
            </div>
        </GuestLayout>
    );
}
