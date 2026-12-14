import { textosDelGanador, type Modalidad } from '../utils/textos-modalidad';

/**
 * Mensaje de estado cuando el sistema está listo para sortear
 * Diseñado para ser legible en proyectores desde distancia
 */
interface InfoCardProps {
    modalidad?: Modalidad;
}

export function InfoCard({ modalidad }: InfoCardProps) {
    return (
        <div className="mt-4 text-center">
            <p
                className="font-medium"
                style={{
                    fontSize: 'clamp(1rem, 2vmin, 1.75rem)',
                    color: 'rgba(255,255,255,0.7)',
                }}
            >
                El sistema seleccionará un ganador de forma{' '}
                <span style={{ color: '#fde047', fontWeight: 700 }}>
                    completamente aleatoria
                </span>{' '}
                entre todos los {textosDelGanador(modalidad).plural} registrados
            </p>
        </div>
    );
}
