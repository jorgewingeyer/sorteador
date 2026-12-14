import { describe, expect, it } from 'vitest';
import { avisoDeLaCola } from './cola';

const ahora = new Date('2026-12-21T10:10:00-03:00');
const normal = {
    pendientes: 0,
    mas_antiguo_desde: null,
    demorada: false,
    fallidos_ultimas_24h: 0,
};

describe('avisoDeLaCola', () => {
    it('no avisa nada con la cola al día', () => {
        expect(avisoDeLaCola(normal, ahora)).toBeNull();
        expect(
            avisoDeLaCola(
                {
                    ...normal,
                    pendientes: 3,
                    mas_antiguo_desde: '2026-12-21T10:09:00-03:00',
                },
                ahora,
            ),
        ).toBeNull();
    });

    it('avisa cuántos minutos lleva esperando un trabajo de una cola demorada', () => {
        expect(
            avisoDeLaCola(
                {
                    ...normal,
                    pendientes: 2,
                    mas_antiguo_desde: '2026-12-21T10:02:00-03:00',
                    demorada: true,
                },
                ahora,
            ),
        ).toBe(
            'La cola de trabajos no avanza: hay un trabajo esperando hace 8 min. Los archivos y las listas no se van a procesar hasta que se resuelva: avisa al administrador.',
        );
    });

    it('avisa los trabajos que fallaron', () => {
        expect(
            avisoDeLaCola({ ...normal, fallidos_ultimas_24h: 1 }, ahora),
        ).toBe(
            'Un trabajo de la cola falló en las últimas 24 horas. Si algo quedó sin procesar, avisa al administrador.',
        );
        expect(
            avisoDeLaCola({ ...normal, fallidos_ultimas_24h: 4 }, ahora),
        ).toContain('4 trabajos de la cola fallaron');
    });

    it('prefiere la demora a las fallas', () => {
        expect(
            avisoDeLaCola(
                {
                    ...normal,
                    mas_antiguo_desde: '2026-12-21T10:00:00-03:00',
                    demorada: true,
                    fallidos_ultimas_24h: 2,
                },
                ahora,
            ),
        ).toContain('no avanza');
    });
});
