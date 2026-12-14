import { MensajesDeResultado } from '@/components/mensajes-de-resultado';
import GuestLayout from '@/layouts/guest-layout';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { PantallaDelSorteo } from './components/PantallaDelSorteo';
import { puedeCambiarDiseno, type FasePantalla } from './disenos/cambio';
import {
    cargarEscena,
    moduloDeEscena,
    normalizarDiseno,
    type DisenoId,
} from './disenos/catalogo';
import { webgl2Disponible } from './disenos/rendimiento';
import { useEscena } from './disenos/useEscena';
import { useSonidoDesbloqueado } from './disenos/useSonidoDesbloqueado';
import { useRaffle, type Presentador } from './hooks/useRaffle';
import type { Modalidad } from './utils/textos-modalidad';
import './welcome.css';

interface WelcomeProps {
    instanciaSorteoId?: number | null;
    sorteoNombre?: string | null;
    instanciaNombre?: string | null;
    /** Diseño de la pantalla al abrirla. Después lo actualiza cada consulta al servidor. */
    diseno?: string | null;
    sonido?: boolean;
    /** Modalidad al abrir la página. Después la actualiza cada consulta al servidor. */
    modalidad?: Modalidad;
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

export default function Welcome({
    instanciaSorteoId,
    sorteoNombre,
    instanciaNombre,
    diseno,
    sonido = true,
    modalidad,
    cifras = 5,
}: WelcomeProps) {
    const { auth } = usePage<SharedData>().props;
    const [disenoActivo, setDisenoActivo] = useState<DisenoId>(() =>
        normalizarDiseno(diseno),
    );
    const vigente = useRef<Vigente>({
        disenoActivo,
        disenoRecibido: disenoActivo,
        fase: 'inicio',
        escena: null,
    });

    // Un cambio de diseño que llega con un ganador en pantalla se aplica justo antes de la cuenta siguiente
    const [presentador] = useState<Presentador>(() => ({
        antesDeSortear() {
            const { disenoActivo, disenoRecibido, fase } = vigente.current;
            if (
                disenoRecibido !== disenoActivo &&
                puedeCambiarDiseno(fase, 'antes-de-sortear')
            ) {
                flushSync(() => setDisenoActivo(disenoRecibido));
            }
            vigente.current.escena?.antesDeSortear();
        },
        pasoDeCuenta: (valor) => vigente.current.escena?.pasoDeCuenta(valor),
        revelar: async (resultado) =>
            vigente.current.escena?.revelar(resultado),
        cancelar: () => vigente.current.escena?.cancelar(),
    }));

    const {
        isDrawing,
        isLocked,
        winner,
        showConfetti,
        countdown,
        fase,
        pantallaRecibida,
        modalidadRecibida,
        instanciaEnPantalla,
        handleDraw,
        resetRaffle,
    } = useRaffle({
        instanciaSorteoId,
        sorteoNombre,
        instanciaNombre,
        presentador,
    });

    const disenoRecibido = pantallaRecibida?.diseno ?? disenoActivo;
    const escena = useEscena(
        disenoActivo,
        cifras,
        pantallaRecibida?.sonido ?? sonido,
    );

    // En el inicio, un cambio hecho en el panel se aplica enseguida, sin recargar la página
    if (
        disenoRecibido !== disenoActivo &&
        puedeCambiarDiseno(fase, 'consulta')
    ) {
        setDisenoActivo(disenoRecibido);
    }

    useEffect(() => {
        vigente.current = {
            disenoActivo,
            disenoRecibido,
            fase,
            escena: escena.presentador,
        };
    });

    // El diseño nuevo se descarga apenas se conoce, para que el cambio antes de la cuenta sea inmediato
    useEffect(() => {
        if (disenoRecibido === 'clasico') return;
        const modulo = moduloDeEscena(disenoRecibido, webgl2Disponible());
        if (modulo) void cargarEscena(modulo);
    }, [disenoRecibido]);

    useSonidoDesbloqueado();

    const cerrarGanador = () => {
        resetRaffle();
        escena.presentador.cancelar();
    };

    return (
        <GuestLayout>
            {auth.user && <MensajesDeResultado />}
            <Head title={sorteoNombre || 'Sorteo Lotería Chaqueña'}>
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
                sorteoNombre={sorteoNombre}
                modalidad={modalidadRecibida ?? modalidad}
                instanciaNombre={instanciaEnPantalla ?? instanciaNombre}
                countdown={countdown}
                winner={winner}
                showConfetti={showConfetti}
                puedeSortear={Boolean(instanciaSorteoId)}
                isDrawing={isDrawing}
                isLocked={isLocked}
                isAuthenticated={!!auth.user}
                onDraw={handleDraw}
                onClose={cerrarGanador}
            />
        </GuestLayout>
    );
}
