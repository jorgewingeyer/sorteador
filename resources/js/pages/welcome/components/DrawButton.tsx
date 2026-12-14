interface DrawButtonProps {
    onClick: () => void;
    isDrawing: boolean;
    isLocked: boolean;
    isAuthenticated?: boolean;
}

/**
 * Botón principal de sorteo — optimizado para proyectores (unidades vmin)
 */
export function DrawButton({
    onClick,
    isDrawing,
    isLocked,
    isAuthenticated,
}: DrawButtonProps) {
    if (!isAuthenticated) return null;

    const isDisabled = isDrawing || isLocked;

    return (
        <div className="mb-8 flex justify-center">
            <button
                onClick={onClick}
                disabled={isDisabled}
                className={`group shine-effect relative transform rounded-2xl font-black transition-all duration-300 hover:scale-105 active:scale-95 ${
                    isDisabled
                        ? 'cursor-not-allowed bg-gray-500 opacity-70'
                        : 'gold-gradient pulse-gold hover:shadow-2xl'
                } text-gray-900 disabled:opacity-70`}
                style={{
                    fontSize: 'clamp(1.5rem, 4vmin, 4rem)',
                    padding:
                        'clamp(1rem, 3vmin, 3rem) clamp(2rem, 8vmin, 8rem)',
                    border: '0.4vmin solid #ca8a04',
                    fontFamily: 'Montserrat, sans-serif',
                }}
            >
                {isDisabled ? (
                    <span className="flex items-center gap-4">
                        <svg
                            className="animate-spin"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            style={{ width: '5vmin', height: '5vmin' }}
                        >
                            <circle
                                className="opacity-25"
                                cx="12"
                                cy="12"
                                r="10"
                                stroke="currentColor"
                                strokeWidth="4"
                            />
                            <path
                                className="opacity-75"
                                fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                            />
                        </svg>
                        {isDrawing ? 'SORTEANDO...' : 'ESPERE...'}
                    </span>
                ) : (
                    <span>REALIZAR SORTEO</span>
                )}
            </button>
        </div>
    );
}
