import { type SharedData } from '@/types';
import GuestLayout from '@/layouts/guest-layout';
import { Head, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { useRaffle, type Presentador } from './hooks/useRaffle';
import {
    Confetti,
    CountdownOverlay,
    DrawButton,
    WinnerCard,
    InfoCard,
    Header,
    LotteryTitle,
    Footer,
} from './components';
import { puedeCambiarDiseno, type FasePantalla } from './disenos/cambio';
import { cargarEscena, moduloDeEscena, normalizarDiseno, temaDe, type DisenoId } from './disenos/catalogo';
import { EscenarioFestivo } from './disenos/EscenarioFestivo';
import { webgl2Disponible } from './disenos/rendimiento';
import { Sound } from './disenos/sonido';
import { useEscena } from './disenos/useEscena';
import './welcome.css';

interface WelcomeProps {
    instanciaSorteoId?: number | null;
    sorteoNombre?: string | null;
    instanciaNombre?: string | null;
    /** Diseño de la pantalla al abrirla. Después lo actualiza cada consulta al servidor. */
    diseno?: string | null;
    sonido?: boolean;
    /** Cifras del cartón más largo del sorteo activo. */
    cifras?: number;
}

/** Lo que el presentador necesita saber del render más reciente para cambiar de diseño antes de la cuenta. */
interface Vigente {
    disenoActivo: DisenoId;
    disenoRecibido: DisenoId;
    fase: FasePantalla;
    escena: Presentador | null;
}

export default function Welcome({ instanciaSorteoId, sorteoNombre, instanciaNombre, diseno, sonido = true, cifras = 5 }: WelcomeProps) {
    const { auth } = usePage<SharedData>().props;
    const [disenoActivo, setDisenoActivo] = useState<DisenoId>(() => normalizarDiseno(diseno));
    const vigente = useRef<Vigente>({ disenoActivo, disenoRecibido: disenoActivo, fase: 'inicio', escena: null });

    // Un cambio de diseño que llega con un ganador en pantalla se aplica justo antes de la cuenta siguiente
    const [presentador] = useState<Presentador>(() => ({
        antesDeSortear() {
            const { disenoActivo, disenoRecibido, fase } = vigente.current;
            if (disenoRecibido !== disenoActivo && puedeCambiarDiseno(fase, 'antes-de-sortear')) {
                flushSync(() => setDisenoActivo(disenoRecibido));
            }
            vigente.current.escena?.antesDeSortear();
        },
        pasoDeCuenta: (valor) => vigente.current.escena?.pasoDeCuenta(valor),
        revelar: async (resultado) => vigente.current.escena?.revelar(resultado),
        cancelar: () => vigente.current.escena?.cancelar(),
    }));

    const { isDrawing, isLocked, winner, showConfetti, countdown, fase, pantallaRecibida, handleDraw, resetRaffle } = useRaffle({
        instanciaSorteoId,
        sorteoNombre,
        instanciaNombre,
        presentador,
    });

    const disenoRecibido = pantallaRecibida?.diseno ?? disenoActivo;
    const escena = useEscena(disenoActivo, cifras, pantallaRecibida?.sonido ?? sonido);

    // En el inicio, un cambio hecho en el panel se aplica enseguida, sin recargar la página
    if (disenoRecibido !== disenoActivo && puedeCambiarDiseno(fase, 'consulta')) {
        setDisenoActivo(disenoRecibido);
    }

    useEffect(() => {
        vigente.current = { disenoActivo, disenoRecibido, fase, escena: escena.presentador };
    });

    // El diseño nuevo se descarga apenas se conoce, para que el cambio antes de la cuenta sea inmediato
    useEffect(() => {
        if (disenoRecibido !== 'clasico') void cargarEscena(moduloDeEscena(disenoRecibido, webgl2Disponible()));
    }, [disenoRecibido]);

    // El navegador solo permite sonido después de un clic o una tecla en la página
    useEffect(() => {
        const habilitarSonido = () => Sound.unlock();
        window.addEventListener('pointerdown', habilitarSonido);
        window.addEventListener('keydown', habilitarSonido);

        return () => {
            window.removeEventListener('pointerdown', habilitarSonido);
            window.removeEventListener('keydown', habilitarSonido);
        };
    }, []);

    const cerrarGanador = () => {
        resetRaffle();
        escena.presentador.cancelar();
    };

    return (
        <GuestLayout>
            <Head title={sorteoNombre || 'Sorteo Lotería Chaqueña'}>
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="" />
                <link
                    href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800;900&family=Playfair+Display:wght@700;900&display=swap"
                    rel="stylesheet"
                />
            </Head>

            {escena.modulo ? (
                <EscenarioFestivo
                    tema={temaDe(escena.modulo)}
                    raizRef={escena.raizRef}
                    largo={cifras > 9}
                    sorteoNombre={sorteoNombre}
                    instanciaNombre={instanciaNombre}
                    countdown={countdown}
                    winner={winner}
                    puedeSortear={Boolean(instanciaSorteoId)}
                    isDrawing={isDrawing}
                    isLocked={isLocked}
                    isAuthenticated={!!auth.user}
                    onDraw={handleDraw}
                    onClose={cerrarGanador}
                />
            ) : (
                <>
                    {/* Confetti por encima de todo, incluyendo WinnerCard */}
                    <Confetti show={showConfetti} />

                    {/* Cuenta regresiva: cubre la pantalla antes del sorteo */}
                    <CountdownOverlay value={countdown} />

                    {/* Header de navegación */}
                    <Header isAuthenticated={!!auth.user} />

                    {/* Contenido principal — oculto cuando hay ganador para no filtrarse bajo WinnerCard */}
                    {!winner && (
                        <main className="flex-1 flex flex-col items-center justify-center px-8 py-4 relative z-0">
                            <LotteryTitle title={sorteoNombre} subtitle={instanciaNombre} />
                            {instanciaSorteoId && (
                                <DrawButton
                                    onClick={handleDraw}
                                    isDrawing={isDrawing || countdown !== null}
                                    isLocked={isLocked}
                                    isAuthenticated={!!auth.user}
                                />
                            )}
                            {!isDrawing && <InfoCard />}
                        </main>
                    )}

                    {/* Footer */}
                    <Footer />

                    {/* WinnerCard: pantalla completa sobre todo el contenido */}
                    {winner && <WinnerCard winner={winner} onClose={cerrarGanador} />}
                </>
            )}
        </GuestLayout>
    );
}
