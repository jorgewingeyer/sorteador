import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { GanadorDeInstancia } from '@/types/sorteo';
import { agruparCifras } from '../../welcome/disenos/numeros';
import { fechaDeVenta } from '../utils/ticket-poceada';

interface GanadoresListProps {
    ganadores: GanadorDeInstancia[];
    onEntregar: (ganador: GanadorDeInstancia) => void;
    onVerEntrega: (ganador: GanadorDeInstancia) => void;
}

export default function GanadoresList({
    ganadores,
    onEntregar,
    onVerEntrega,
}: GanadoresListProps) {
    // Un cartón compartido gasta un solo premio, así que se entrega a uno solo de sus titulares
    const entregadoAOtroTitular = (ganador: GanadorDeInstancia) =>
        !ganador.entrega_premio &&
        ganadores.some(
            (otro) =>
                otro.entrega_premio &&
                otro.premio_instancia_id === ganador.premio_instancia_id &&
                otro.carton_number === ganador.carton_number,
        );

    const pendientes = new Set(
        ganadores
            .filter(
                (ganador) =>
                    !ganador.entrega_premio && !entregadoAOtroTitular(ganador),
            )
            .map(
                (ganador) =>
                    `${ganador.premio_instancia_id}|${ganador.carton_number}`,
            ),
    ).size;

    return (
        <Card>
            <CardContent>
                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 pb-3">
                    <h2 className="text-lg font-semibold">Ganadores</h2>
                    {pendientes > 0 && (
                        <span className="text-sm text-muted-foreground">
                            {pendientes === 1
                                ? '1 entrega pendiente'
                                : `${pendientes} entregas pendientes`}
                        </span>
                    )}
                </div>

                {ganadores.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay ganadores.
                    </p>
                )}

                <ul>
                    {ganadores.map((ganador) => (
                        <li
                            key={ganador.id}
                            className="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 border-t py-4 lg:grid-cols-[8rem_1.2fr_1fr_9rem_7rem]"
                        >
                            {ganador.ticket_poceada ? (
                                <>
                                    <span className="text-lg font-bold break-words tabular-nums">
                                        Ticket{' '}
                                        {agruparCifras(
                                            ganador.carton_number,
                                        ).join(' ')}
                                    </span>
                                    <div className="order-3 col-span-2 min-w-0 lg:order-none lg:col-span-1">
                                        <div className="font-semibold break-words">
                                            {ganador.ticket_poceada.punto_venta}
                                        </div>
                                        {ganador.ticket_poceada.localidad && (
                                            <div className="font-medium break-words">
                                                {
                                                    ganador.ticket_poceada
                                                        .localidad
                                                }
                                            </div>
                                        )}
                                        <div className="text-sm text-muted-foreground">
                                            Vendido el{' '}
                                            {fechaDeVenta(
                                                ganador.ticket_poceada
                                                    .vendido_en,
                                            )}
                                        </div>
                                    </div>
                                </>
                            ) : (
                                <>
                                    <span className="text-2xl font-bold tabular-nums">
                                        {ganador.carton_number}
                                    </span>
                                    <div className="order-3 col-span-2 min-w-0 lg:order-none lg:col-span-1">
                                        <div className="font-semibold break-words">
                                            {ganador.inscripto?.full_name ||
                                                'Desconocido'}
                                        </div>
                                        {ganador.inscripto?.dni && (
                                            <div className="text-sm text-muted-foreground">
                                                DNI {ganador.inscripto.dni}
                                            </div>
                                        )}
                                    </div>
                                </>
                            )}
                            <span className="order-4 col-span-2 text-sm break-words lg:order-none lg:col-span-1">
                                {ganador.winning_position
                                    ? `${ganador.winning_position}.º `
                                    : ''}
                                {ganador.premio_instancia?.premio?.nombre ||
                                    'Premio'}
                            </span>
                            <span
                                className={
                                    ganador.entrega_premio
                                        ? 'text-sm text-green-700 dark:text-green-300'
                                        : entregadoAOtroTitular(ganador)
                                          ? 'text-sm text-muted-foreground'
                                          : 'text-sm text-amber-700 dark:text-amber-300'
                                }
                            >
                                {ganador.entrega_premio
                                    ? 'Entregado'
                                    : entregadoAOtroTitular(ganador)
                                      ? 'Entregado a otro titular'
                                      : 'Sin entregar'}
                            </span>
                            <div className="order-5 col-span-2 lg:order-none lg:col-span-1 lg:text-right">
                                {ganador.entrega_premio ? (
                                    <Button
                                        variant="outline"
                                        className="w-full lg:w-auto"
                                        onClick={() => onVerEntrega(ganador)}
                                    >
                                        Ver
                                    </Button>
                                ) : (
                                    !entregadoAOtroTitular(ganador) && (
                                        <Button
                                            className="w-full lg:w-auto"
                                            onClick={() => onEntregar(ganador)}
                                        >
                                            Entregar
                                        </Button>
                                    )
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}
