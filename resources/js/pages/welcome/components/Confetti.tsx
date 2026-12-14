interface ConfettiProps {
    show: boolean;
}

const CONFETTI_COLORS = ['#FFD700', '#FFA500', '#FF4500', '#DC143C', '#FFFFFF'];
const CONFETTI_COUNT = 150;

// Adorno visual: se calcula una sola vez, sin relación con el azar del sorteo.
const CONFETTI_PIECES = Array.from({ length: CONFETTI_COUNT }, () => ({
    left: `${Math.random() * 100}%`,
    backgroundColor:
        CONFETTI_COLORS[Math.floor(Math.random() * CONFETTI_COLORS.length)],
    animationDelay: `${Math.random() * 2}s`,
    borderRadius: Math.random() > 0.5 ? '50%' : '2px',
}));

/**
 * Componente de confetti animado
 * Responsabilidad única: mostrar efecto visual de celebración
 */
export function Confetti({ show }: ConfettiProps) {
    if (!show) return null;

    return (
        <div className="pointer-events-none fixed inset-0 z-[60]">
            {CONFETTI_PIECES.map((style, i) => (
                <div key={i} className="confetti" style={style} />
            ))}
        </div>
    );
}
