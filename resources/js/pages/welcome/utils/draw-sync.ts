const SCREEN_NUDGE_STORAGE_KEY = 'sorteador:screen-nudge';

/**
 * Avisa a las otras pestañas de este navegador que consulten ya el estado del sorteo.
 * Solo adelanta la consulta: la sincronización pasa por el servidor y alcanza a cualquier computadora.
 */
export const nudgeScreens = (): void => {
    window.localStorage.setItem(SCREEN_NUDGE_STORAGE_KEY, String(Date.now()));
};

export const onScreenNudge = (handler: () => void): (() => void) => {
    const onStorage = (event: StorageEvent) => {
        if (event.key === SCREEN_NUDGE_STORAGE_KEY) handler();
    };

    window.addEventListener('storage', onStorage);

    return () => window.removeEventListener('storage', onStorage);
};
