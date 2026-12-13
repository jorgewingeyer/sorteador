import PageWrapper from '@/components/PageWrapper';
import { Button } from '@/components/ui/button';
import { useDrawTurn } from '@/hooks/useDrawTurn';
import { useScreenState } from '@/hooks/useScreenState';
import AppLayout from '@/layouts/app-layout';
import { formatFechaHora } from '@/lib/fechas';
import instancias from '@/routes/instancias';
import { BreadcrumbItem } from '@/types';
import type { PremioItem } from '@/types/premios';
import { AvanceDePremios, GanadorDeInstancia, InstanciaSorteoItem, PasoInstancia, SorteoItem } from '@/types/sorteo';
import { mostrarError } from '@/lib/mensajes';
import { router } from '@inertiajs/react';
import { Pencil, RefreshCcw } from 'lucide-react';
import { useRef, useState } from 'react';
import { COUNTDOWN_MS, sleep } from '../welcome/utils/countdown';
import EntregaPremioModal from './components/EntregaPremioModal';
import GanadoresList from './components/GanadoresList';
import InstanciaFormDialog from './components/InstanciaFormDialog';
import InstanciaPremiosForm from './components/InstanciaPremiosForm';
import SorteoActual from './components/SorteoActual';
import VerEntregaModal from './components/VerEntregaModal';
import { motivoDeEspera } from './utils/pasos';

interface InstanciaPageProps {
    instancia: InstanciaSorteoItem;
    sorteo: SorteoItem;
    participantsCount: number;
    avance: AvanceDePremios;
    paso: PasoInstancia;
    ganadores: GanadorDeInstancia[];
    premios: PremioItem[];
}

export default function InstanciaPage({ instancia, sorteo, participantsCount, avance, paso, ganadores, premios }: InstanciaPageProps) {
    const [loading, setLoading] = useState(false);
    const { isLocked, applyLive, takeTurn, draw } = useDrawTurn(instancia.id);
    const lastShownDrawId = useRef<string | null>(null);
    const isFinalizada = instancia.estado === 'finalizada';
    const [selectedGanador, setSelectedGanador] = useState<GanadorDeInstancia | null>(null);
    const [showEntregaModal, setShowEntregaModal] = useState(false);
    const [showEditModal, setShowEditModal] = useState(false);
    const [showVerEntregaModal, setShowVerEntregaModal] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sorteos', href: '/sorteo' },
        { title: sorteo.nombre, href: `/sorteo/${sorteo.id}` },
        { title: instancia.nombre, href: `/instancias/${instancia.id}` },
    ];

    const reloadWinners = () => router.reload({ only: ['instancia', 'participantsCount', 'avance', 'paso', 'ganadores'] });

    // Sigue los sorteos iniciados desde cualquier pantalla: bloquea el botón y suma al ganador sin refrescar
    useScreenState((state) => {
        if (state.sorteo?.id !== sorteo.id) return;

        applyLive(state.en_vivo);

        if (state.en_vivo?.ganador && state.en_vivo.id !== lastShownDrawId.current) {
            lastShownDrawId.current = state.en_vivo.id;
            reloadWinners();
        }
    });

    const handleClean = () => {
        if (!confirm("¿Estás seguro de limpiar y recargar participantes? Esto eliminará la lista actual de participantes habilitados para esta instancia.")) return;
        setLoading(true);
        router.post(instancias.clean.url({ instancia: instancia.id }), {}, {
            onError: (errors) => mostrarError(errors.error ?? "No se pudieron cargar los participantes."),
            onFinish: () => setLoading(false)
        });
    };

    const handleExecute = async () => {
        if (!confirm("¿Estás seguro de ejecutar el sorteo? Se seleccionarán ganadores aleatoriamente.")) return;
        setLoading(true);

        try {
            // Las pantallas empiezan la cuenta regresiva; el sorteo se realiza al terminarla
            const turn = await takeTurn();
            await sleep(COUNTDOWN_MS);
            await draw(turn.turno);
            reloadWinners();
        } catch (error) {
            const message = error instanceof Error ? error.message : "Ocurrió un error al ejecutar el sorteo.";
            alert(message);
        } finally {
            setLoading(false);
        }
    };

    const handleEntregar = (ganador: GanadorDeInstancia) => {
        setSelectedGanador(ganador);
        setShowEntregaModal(true);
    };

    const handleVerEntrega = (ganador: GanadorDeInstancia) => {
        setSelectedGanador(ganador);
        setShowVerEntregaModal(true);
    };

    const descripcion = [
        sorteo.nombre,
        instancia.fecha_ejecucion_input && formatFechaHora(instancia.fecha_ejecucion_input),
        `${participantsCount.toLocaleString('es-AR')} ${sorteo.modalidad === 'poceada' ? (participantsCount === 1 ? 'ticket' : 'tickets') : participantsCount === 1 ? 'cartón' : 'cartones'} en juego`,
    ].filter(Boolean).join(' · ');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PageWrapper
                title={instancia.nombre}
                description={descripcion}
                action={
                    !isFinalizada && (
                        <div className="mt-4 flex flex-wrap gap-2 sm:mt-0">
                            <Button variant="outline" onClick={() => setShowEditModal(true)}>
                                <Pencil />
                                Editar
                            </Button>
                            <Button variant="outline" onClick={handleClean} disabled={loading || isLocked}>
                                <RefreshCcw />
                                Limpiar y Cargar Participantes
                            </Button>
                        </div>
                    )
                }
            >
                <div className="space-y-6">
                    <SorteoActual
                        avance={avance}
                        isFinalizada={isFinalizada}
                        isLocked={isLocked}
                        disabled={loading || isLocked || participantsCount === 0}
                        motivo={motivoDeEspera(paso, instancia, sorteo.modalidad)}
                        onExecute={handleExecute}
                    />
                    <GanadoresList ganadores={ganadores} onEntregar={handleEntregar} onVerEntrega={handleVerEntrega} />
                    <InstanciaPremiosForm
                        instanciaId={instancia.id}
                        premios={avance.premios}
                        availablePremios={premios}
                        isFinalizada={isFinalizada}
                    />
                </div>

                <InstanciaFormDialog
                    key={`${instancia.nombre}-${instancia.fecha_ejecucion_input}-${instancia.tipo}-${instancia.fecha_venta}`}
                    open={showEditModal}
                    onOpenChange={setShowEditModal}
                    sorteoId={sorteo.id}
                    modalidad={sorteo.modalidad}
                    instancia={instancia}
                />

                {selectedGanador && (
                    <EntregaPremioModal
                        key={selectedGanador.id}
                        open={showEntregaModal}
                        onOpenChange={setShowEntregaModal}
                        ganador={selectedGanador}
                    />
                )}

                <VerEntregaModal
                    open={showVerEntregaModal}
                    onOpenChange={setShowVerEntregaModal}
                    entrega={selectedGanador?.entrega_premio || null}
                    ganadorNombre={selectedGanador?.ticket_poceada ? 'Portador del ticket' : selectedGanador?.inscripto?.full_name || 'Ganador'}
                />
            </PageWrapper>
        </AppLayout>
    );
}
