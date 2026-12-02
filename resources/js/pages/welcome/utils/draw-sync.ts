import type { WinnerResult } from '../types';

const DRAW_EXECUTED_STORAGE_KEY = 'sorteador:draw-executed';

export interface DrawExecutedPayload {
    instanciaSorteoId: number;
    winner: WinnerResult;
    triggeredAt: string;
}

export const broadcastDrawExecuted = (payload: DrawExecutedPayload): void => {
    if (typeof window === 'undefined') return;

    const serializedPayload = JSON.stringify(payload);
    window.localStorage.setItem(DRAW_EXECUTED_STORAGE_KEY, serializedPayload);
    window.localStorage.removeItem(DRAW_EXECUTED_STORAGE_KEY);
};

export const subscribeToDrawExecuted = (handler: (payload: DrawExecutedPayload) => void): (() => void) => {
    if (typeof window === 'undefined') {
        return () => undefined;
    }

    const onStorage = (event: StorageEvent) => {
        if (event.key !== DRAW_EXECUTED_STORAGE_KEY || !event.newValue) return;

        try {
            const parsedPayload = JSON.parse(event.newValue) as DrawExecutedPayload;
            handler(parsedPayload);
        } catch (error) {
            console.error('Invalid draw sync payload:', error);
        }
    };

    window.addEventListener('storage', onStorage);

    return () => {
        window.removeEventListener('storage', onStorage);
    };
};

const DRAW_LOCK_STORAGE_KEY = 'sorteador:draw-lock';

/** Sorteo en curso: hasta `until` (ms) nadie más puede sortear esa instancia. */
export interface DrawLock {
    instanciaSorteoId: number;
    until: number;
}

const parseDrawLock = (value: string | null): DrawLock | null => {
    if (!value) return null;

    try {
        return JSON.parse(value) as DrawLock;
    } catch {
        return null;
    }
};

export const readDrawLock = (): DrawLock | null => {
    if (typeof window === 'undefined') return null;

    const lock = parseDrawLock(window.localStorage.getItem(DRAW_LOCK_STORAGE_KEY));
    return lock && lock.until > Date.now() ? lock : null;
};

export const broadcastDrawLock = (lock: DrawLock | null): void => {
    if (lock) {
        window.localStorage.setItem(DRAW_LOCK_STORAGE_KEY, JSON.stringify(lock));
    } else {
        window.localStorage.removeItem(DRAW_LOCK_STORAGE_KEY);
    }
};

export const subscribeToDrawLock = (handler: (lock: DrawLock | null) => void): (() => void) => {
    const onStorage = (event: StorageEvent) => {
        if (event.key === DRAW_LOCK_STORAGE_KEY) handler(parseDrawLock(event.newValue));
    };

    window.addEventListener('storage', onStorage);

    return () => window.removeEventListener('storage', onStorage);
};
