import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

let almacenado: Map<string, string>;
let documento: {
    cookie: string;
    documentElement: {
        classList: { toggle: ReturnType<typeof vi.fn> };
        style: { colorScheme?: string };
    };
};

function prepararNavegador(sistemaOscuro = false): void {
    almacenado = new Map();
    documento = {
        cookie: '',
        documentElement: { classList: { toggle: vi.fn() }, style: {} },
    };

    vi.stubGlobal('localStorage', {
        getItem: (clave: string) => almacenado.get(clave) ?? null,
        setItem: (clave: string, valor: string) => almacenado.set(clave, valor),
    });
    vi.stubGlobal('document', documento);
    vi.stubGlobal('window', {
        matchMedia: () => ({
            matches: sistemaOscuro,
            addEventListener: vi.fn(),
        }),
    });
}

async function iniciarTema(): Promise<void> {
    const { initializeTheme } = await import('./use-appearance');

    initializeTheme();
}

function temaAplicado(): string | undefined {
    return documento.documentElement.style.colorScheme;
}

beforeEach(() => {
    vi.resetModules();
    prepararNavegador();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('initializeTheme', () => {
    it('usa oscuro para quien no eligió un tema, sin guardar nada', async () => {
        await iniciarTema();

        expect(temaAplicado()).toBe('dark');
        expect(documento.documentElement.classList.toggle).toHaveBeenCalledWith(
            'dark',
            true,
        );
        expect(almacenado.size).toBe(0);
        expect(documento.cookie).toBe('');
    });

    it('copia la elección del sistema de tema anterior', async () => {
        almacenado.set('vite-ui-theme', 'light');

        await iniciarTema();

        expect(temaAplicado()).toBe('light');
        expect(almacenado.get('appearance')).toBe('light');
        expect(documento.cookie).toContain('appearance=light;');
    });

    it('respeta la elección de Apariencia aunque exista la anterior', async () => {
        almacenado.set('appearance', 'light');
        almacenado.set('vite-ui-theme', 'dark');

        await iniciarTema();

        expect(temaAplicado()).toBe('light');
        expect(almacenado.get('appearance')).toBe('light');
        expect(documento.cookie).toContain('appearance=light;');
    });

    it('ignora un valor guardado que no es un tema', async () => {
        almacenado.set('appearance', 'azul');
        almacenado.set('vite-ui-theme', 'light');

        await iniciarTema();

        expect(temaAplicado()).toBe('dark');
        expect(documento.cookie).toBe('');
    });

    it('con "system" sigue al sistema operativo', async () => {
        prepararNavegador(true);
        almacenado.set('appearance', 'system');

        await iniciarTema();

        expect(temaAplicado()).toBe('dark');
    });
});
