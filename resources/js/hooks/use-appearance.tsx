import { useSyncExternalStore } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

/** El tema de quien todavía no eligió uno. Debe coincidir con HandleAppearance.php. */
export const DEFAULT_APPEARANCE: Appearance = 'dark';

const STORAGE_KEY = 'appearance';

/** Clave del sistema de tema anterior; se copia una vez a STORAGE_KEY. */
const LEGACY_STORAGE_KEY = 'vite-ui-theme';

const isAppearance = (value: unknown): value is Appearance =>
    value === 'light' || value === 'dark' || value === 'system';

const prefersDark = () => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const applyTheme = (appearance: Appearance) => {
    const isDark =
        appearance === 'dark' || (appearance === 'system' && prefersDark());

    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

/**
 * La elección guardada, o null si no hay ninguna. Si solo existe la del sistema anterior, la copia.
 */
const readSavedAppearance = (): Appearance | null => {
    const saved = localStorage.getItem(STORAGE_KEY);

    if (isAppearance(saved)) {
        return saved;
    }

    const legacy = localStorage.getItem(LEGACY_STORAGE_KEY);

    if (saved === null && isAppearance(legacy)) {
        localStorage.setItem(STORAGE_KEY, legacy);

        return legacy;
    }

    return null;
};

let currentAppearance: Appearance = DEFAULT_APPEARANCE;

const listeners = new Set<() => void>();

const subscribe = (listener: () => void) => {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

const getSnapshot = () => currentAppearance;

const getServerSnapshot = () => DEFAULT_APPEARANCE;

const handleSystemThemeChange = () => applyTheme(currentAppearance);

export function initializeTheme() {
    const saved = readSavedAppearance();

    currentAppearance = saved ?? DEFAULT_APPEARANCE;

    // La cookie hace que el servidor pinte el mismo tema y no haya parpadeo en la próxima carga.
    if (saved !== null) {
        setCookie(STORAGE_KEY, saved);
    }

    applyTheme(currentAppearance);

    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

/** Guarda la elección (localStorage para el cliente, cookie para el servidor) y la aplica. */
const updateAppearance = (mode: Appearance) => {
    currentAppearance = mode;
    localStorage.setItem(STORAGE_KEY, mode);
    setCookie(STORAGE_KEY, mode);
    applyTheme(mode);
    listeners.forEach((listener) => listener());
};

/** El único sistema de tema del panel: Ajustes > Apariencia y el botón del encabezado lo comparten. */
export function useAppearance() {
    const appearance = useSyncExternalStore(
        subscribe,
        getSnapshot,
        getServerSnapshot,
    );

    return { appearance, updateAppearance } as const;
}
