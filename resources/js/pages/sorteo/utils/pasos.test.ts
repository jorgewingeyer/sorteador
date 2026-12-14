import type { InstanciaDelSorteo, PasoInstancia } from '@/types/sorteo';
import { describe, expect, it } from 'vitest';
import {
    errorDeLista,
    estaPreparando,
    motivoDeEspera,
    pasoDeInstancia,
    pasoDeSorteo,
} from './pasos';

function instancia(cambios: Partial<InstanciaDelSorteo>): InstanciaDelSorteo {
    return {
        id: 1,
        nombre: 'Diaria 21/12',
        fecha_ejecucion: '22/12/2026 21:00',
        fecha_ejecucion_input: '2026-12-22T21:00',
        estado: 'pendiente',
        tipo: 'diaria',
        fecha_venta: '2026-12-21',
        fecha_venta_texto: '21/12/2026',
        lista_error: null,
        sorteo_id: 1,
        created_at: '12/12/2026 10:00',
        paso: 'lista',
        participantes: 0,
        lista_al_dia: true,
        ganadores: 0,
        entregas_pendientes: 0,
        premios: [],
        se_puede_eliminar: false,
        ...cambios,
    };
}

const TODOS_LOS_PASOS: PasoInstancia[] = [
    'sin_padron',
    'padron_procesando',
    'archivo_por_confirmar',
    'padron_incompleto',
    'sin_premios',
    'sin_lista',
    'sin_tickets',
    'lista_vieja',
    'sorteo_inactivo',
    'lista',
    'programada',
    'diarias_pendientes',
    'por_cerrar',
    'finalizada',
];

describe('pasos de una instancia', () => {
    it('describes the Poceada steps', () => {
        expect(
            pasoDeInstancia(
                instancia({ paso: 'archivo_por_confirmar' }),
                'poceada',
            ),
        ).toEqual({ texto: 'Hay un archivo por confirmar', tono: 'falta' });
        expect(
            pasoDeInstancia(instancia({ paso: 'sin_tickets' }), 'poceada'),
        ).toEqual({
            texto: 'Faltan los tickets del 21/12/2026',
            tono: 'falta',
        });
        expect(
            pasoDeInstancia(
                instancia({
                    paso: 'diarias_pendientes',
                    tipo: 'final',
                    fecha_venta: null,
                    fecha_venta_texto: null,
                }),
                'poceada',
            ),
        ).toEqual({
            texto: 'Se sortea después de las diarias',
            tono: 'espera',
        });
    });

    it('omits the sale date of a final without tickets', () => {
        expect(
            pasoDeInstancia(
                instancia({
                    paso: 'sin_tickets',
                    tipo: 'final',
                    fecha_venta: null,
                    fecha_venta_texto: null,
                }),
                'poceada',
            ).texto,
        ).toBe('Faltan los tickets');
    });

    it('talks about the file instead of the roll while processing in Poceada', () => {
        const procesando = instancia({ paso: 'padron_procesando' });

        expect(pasoDeInstancia(procesando, 'poceada').texto).toBe(
            'Procesando el archivo',
        );
        expect(pasoDeInstancia(procesando, 'padron').texto).toBe(
            'Cargando el padrón',
        );
        expect(pasoDeInstancia(procesando).texto).toBe('Cargando el padrón');
    });

    it('treats an outdated Poceada list as being prepared', () => {
        const sinLista = instancia({ paso: 'sin_lista', lista_al_dia: false });

        expect(estaPreparando(sinLista, 'poceada')).toBe(true);
        expect(pasoDeInstancia(sinLista, 'poceada')).toEqual({
            texto: 'Preparando la lista',
            tono: 'espera',
        });
        expect(estaPreparando(sinLista, 'padron')).toBe(false);
        expect(pasoDeInstancia(sinLista).texto).toBe('Falta preparar la lista');
    });

    it('shows why a Poceada list failed instead of preparing it', () => {
        const fallida = instancia({
            paso: 'sin_lista',
            lista_al_dia: false,
            lista_error:
                'No se pudo preparar la lista. Vuelve a intentarlo con "Preparar lista".',
        });

        expect(errorDeLista(fallida, 'poceada')).toBe(
            'No se pudo preparar la lista. Vuelve a intentarlo con "Preparar lista".',
        );
        expect(estaPreparando(fallida, 'poceada')).toBe(false);
        expect(pasoDeInstancia(fallida, 'poceada')).toEqual({
            texto: 'No se pudo preparar la lista. Vuelve a intentarlo con "Preparar lista".',
            tono: 'falta',
        });
    });

    it('lets an earlier step win over a failed list', () => {
        const porConfirmar = instancia({
            paso: 'archivo_por_confirmar',
            lista_al_dia: false,
            lista_error: 'No se pudo preparar la lista.',
        });

        expect(errorDeLista(porConfirmar, 'poceada')).toBeNull();
        expect(pasoDeInstancia(porConfirmar, 'poceada').texto).toBe(
            'Hay un archivo por confirmar',
        );
    });

    it('keeps the roll behaviour for an old list', () => {
        const vieja = instancia({ paso: 'lista_vieja', lista_al_dia: false });

        expect(estaPreparando(vieja)).toBe(true);
        expect(estaPreparando(vieja, 'poceada')).toBe(false);
    });
});

describe('motivo de espera', () => {
    it('has a text for every step in both modalities', () => {
        for (const paso of TODOS_LOS_PASOS) {
            expect(() =>
                motivoDeEspera(paso, instancia({ paso }), 'poceada'),
            ).not.toThrow();
            expect(() =>
                motivoDeEspera(paso, instancia({ paso })),
            ).not.toThrow();
        }
    });

    it('explains the Poceada steps', () => {
        expect(motivoDeEspera('sin_tickets', instancia({}), 'poceada')).toBe(
            'Faltan los tickets del 21/12/2026: sube y confirma el archivo con las ventas de ese día.',
        );
        expect(
            motivoDeEspera(
                'sin_tickets',
                instancia({ fecha_venta_texto: null }),
                'poceada',
            ),
        ).toBe(
            'Faltan los tickets: la final solo incluye los días con diaria. Agrega las diarias de la promoción y confirma los archivos de esos días.',
        );
        expect(
            motivoDeEspera('archivo_por_confirmar', instancia({}), 'poceada'),
        ).toBe(
            'Hay un archivo por confirmar: revísalo y confírmalo o descártalo en el detalle del sorteo.',
        );
        expect(
            motivoDeEspera('padron_procesando', instancia({}), 'poceada'),
        ).toBe('El archivo de tickets se está procesando.');
        expect(
            motivoDeEspera('diarias_pendientes', instancia({}), 'poceada'),
        ).toBe('Se sortea después de las diarias.');
    });

    it('still mentions the scheduled date', () => {
        expect(motivoDeEspera('programada', instancia({}))).toBe(
            'Está programada para el mar 22/12, 21:00. Se puede sortear desde ese día.',
        );
    });
});

describe('paso de un sorteo', () => {
    it('counts the instances without tickets', () => {
        expect(
            pasoDeSorteo(
                {
                    paso: 'sin_tickets',
                    cantidad: 2,
                    proxima: null,
                    ganadores: 0,
                },
                'poceada',
            ),
        ).toEqual({
            texto: 'Faltan los tickets en 2 instancias',
            tono: 'falta',
        });
    });

    it('uses the Poceada wording while a file is processed', () => {
        const resumen = {
            paso: 'padron_procesando' as const,
            cantidad: 3,
            proxima: null,
            ganadores: 0,
        };

        expect(pasoDeSorteo(resumen, 'poceada').texto).toBe(
            'Procesando el archivo',
        );
        expect(pasoDeSorteo(resumen).texto).toBe('Cargando el padrón');
    });

    it('describes a sorteo waiting for a file confirmation', () => {
        expect(
            pasoDeSorteo(
                {
                    paso: 'archivo_por_confirmar',
                    cantidad: 1,
                    proxima: null,
                    ganadores: 0,
                },
                'poceada',
            ).texto,
        ).toBe('Hay un archivo por confirmar');
    });
});

describe('instancias sin participantes y listas con error', () => {
    it('asks to close an instance left without participants', () => {
        expect(pasoDeInstancia(instancia({ paso: 'por_cerrar' }))).toEqual({
            texto: 'Sin participantes: falta cerrarla',
            tono: 'falta',
        });
        expect(motivoDeEspera('por_cerrar', instancia({}))).toContain(
            'Cerrar instancia',
        );
    });

    it('shows why a Poceada list could not be prepared', () => {
        expect(
            motivoDeEspera(
                'sin_lista',
                instancia({ lista_error: 'No hay tickets para el 21/12.' }),
                'poceada',
            ),
        ).toBe('No hay tickets para el 21/12.');
        expect(motivoDeEspera('sin_lista', instancia({}), 'poceada')).toBe(
            'La lista se está preparando: mientras tanto no se puede sortear. Esta página se actualiza sola.',
        );
    });

    it('explains the tickets of the final with its extra day', () => {
        expect(
            motivoDeEspera(
                'sin_tickets',
                instancia({
                    tipo: 'final',
                    fecha_venta: '2026-12-26',
                    fecha_venta_texto: '26/12/2026',
                }),
                'poceada',
            ),
        ).toBe(
            'Faltan los tickets: la final solo incluye los días con diaria y su día adicional. Agrega las diarias de la promoción y confirma los archivos de esos días.',
        );
    });
});
