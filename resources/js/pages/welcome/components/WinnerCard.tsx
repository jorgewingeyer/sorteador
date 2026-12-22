import type { WinnerResult } from '../types';
import { numeroClasico } from '../utils/numero-clasico';
import { textosDelGanador } from '../utils/textos-modalidad';

interface WinnerCardProps {
    winner: WinnerResult;
    /** Sin ella no hay botón: el ganador queda hasta el sorteo siguiente. */
    onClose?: () => void;
}

/**
 * Pantalla completa de ganador — optimizada para proyectores y pantallas LED.
 * Ocupa el 100% del viewport con el mismo gradiente de la página para una
 * transición fluida. Toda la tipografía usa unidades vmin para escalar
 * correctamente en cualquier resolución de pantalla.
 */
export function WinnerCard({ winner, onClose }: WinnerCardProps) {
    const textos = textosDelGanador(winner.modalidad);
    const numero = numeroClasico(winner.carton_number);
    const fechaFormateada = new Date(winner.timestamp).toLocaleDateString(
        'es-AR',
        {
            day: '2-digit',
            month: 'long',
            year: 'numeric',
        },
    );

    return (
        <div
            className="fixed inset-0 z-50 flex animate-in flex-col items-center justify-center overflow-hidden duration-700 fade-in"
            style={{
                background:
                    'linear-gradient(135deg, #063565 0%, #084B8A 25%, #042242 50%, #084B8A 75%, #063565 100%)',
            }}
        >
            {/* Barra dorada superior */}
            <div className="absolute top-0 left-0 h-2 w-full bg-gradient-to-r from-yellow-300 via-yellow-500 to-yellow-300" />

            {/* Botón cerrar */}
            {onClose && (
                <button
                    onClick={onClose}
                    className="absolute top-6 right-8 z-10 flex items-center gap-2 text-sm font-medium text-white/60 transition-colors duration-200 hover:text-white"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        fill="none"
                        viewBox="0 0 24 24"
                        strokeWidth={2}
                        stroke="currentColor"
                        style={{ width: '3vmin', height: '3vmin' }}
                    >
                        <path
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            d="M6 18L18 6M6 6l12 12"
                        />
                    </svg>
                    <span
                        style={{ fontSize: 'clamp(0.75rem, 1.5vmin, 1.25rem)' }}
                    >
                        Nuevo sorteo
                    </span>
                </button>
            )}

            {/* Contenido principal */}
            <div className="flex w-full flex-col items-center justify-center px-8 text-center">
                {/* Trofeo + título */}
                <div className="mb-4 animate-bounce">
                    <span
                        style={{
                            fontSize: 'clamp(3rem, 10vmin, 10rem)',
                            lineHeight: 1,
                        }}
                    >
                        🏆
                    </span>
                </div>

                <h2
                    className="mb-6 leading-none font-black tracking-widest uppercase"
                    style={{
                        fontSize: 'clamp(1.5rem, 6vmin, 6rem)',
                        background:
                            'linear-gradient(135deg, #FDE68A, #FFD700, #FDE68A)',
                        WebkitBackgroundClip: 'text',
                        WebkitTextFillColor: 'transparent',
                        fontFamily: 'Playfair Display, serif',
                        textShadow: 'none',
                    }}
                >
                    {textos.titulo}
                </h2>

                {/* Número de cartón — elemento principal */}
                <div className="mb-6">
                    <p
                        className="mb-1 font-bold tracking-[0.4em] text-white/50 uppercase"
                        style={{ fontSize: 'clamp(0.75rem, 2vmin, 2rem)' }}
                    >
                        {textos.etiqueta}
                    </p>
                    <p
                        className="leading-none font-black text-white"
                        style={{
                            fontSize: numero.fontSize,
                            whiteSpace: 'nowrap',
                            textShadow:
                                '0 0 60px rgba(255,215,0,0.4), 0 0 120px rgba(255,215,0,0.2)',
                        }}
                    >
                        {numero.texto}
                    </p>
                    {winner.localidad && (
                        <p
                            className="mt-3 font-bold text-white"
                            style={{
                                fontSize: 'clamp(1rem, 3.5vmin, 3.5rem)',
                            }}
                        >
                            {winner.localidad}
                        </p>
                    )}
                    {winner.punto_venta && (
                        <p
                            className={`${winner.localidad ? 'mt-1' : 'mt-3'} font-semibold text-white/70`}
                            style={{
                                fontSize: 'clamp(0.875rem, 2.5vmin, 2.5rem)',
                            }}
                        >
                            {winner.punto_venta}
                        </p>
                    )}
                </div>

                {/* Nombre del ganador y premio */}
                {winner.winner && (
                    <div className="mb-4 space-y-1">
                        <p
                            className="leading-tight font-bold text-white"
                            style={{
                                fontSize: 'clamp(1.25rem, 4.5vmin, 5rem)',
                            }}
                        >
                            {winner.winner.full_name}
                        </p>
                        {winner.winner.location && (
                            <p
                                className="font-medium text-white/60"
                                style={{
                                    fontSize: 'clamp(0.875rem, 2vmin, 2rem)',
                                }}
                            >
                                {winner.winner.location}
                                {winner.winner.province
                                    ? `, ${winner.winner.province}`
                                    : ''}
                            </p>
                        )}
                    </div>
                )}

                {/* Premio */}
                <p
                    className="mb-6 font-bold text-yellow-300"
                    style={{ fontSize: 'clamp(1rem, 3.5vmin, 4rem)' }}
                >
                    {winner.premio}
                    <span
                        className="ml-3 font-normal text-white/50"
                        style={{ fontSize: '0.6em' }}
                    >
                        · {winner.posicion_sorteo}º premio
                    </span>
                </p>

                {/* Advertencia múltiples ganadores */}
                {winner.total_ganadores > 1 &&
                    winner.modalidad !== 'poceada' && (
                        <div className="mb-4 animate-pulse rounded-full border border-yellow-400/40 bg-yellow-400/20 px-6 py-2">
                            <span
                                className="font-bold text-yellow-300"
                                style={{
                                    fontSize: 'clamp(0.75rem, 1.8vmin, 1.5rem)',
                                }}
                            >
                                ⚠️ {winner.total_ganadores} personas comparten
                                este {textos.palabra}
                            </span>
                        </div>
                    )}

                {/* Fecha */}
                <p
                    className="font-medium text-white/40"
                    style={{ fontSize: 'clamp(0.75rem, 1.5vmin, 1.25rem)' }}
                >
                    📅 {fechaFormateada}
                </p>
            </div>

            {/* Barra dorada inferior */}
            <div className="absolute bottom-0 left-0 h-2 w-full bg-gradient-to-r from-yellow-300 via-yellow-500 to-yellow-300" />
        </div>
    );
}
