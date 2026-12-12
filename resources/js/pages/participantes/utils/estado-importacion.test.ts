import { describe, expect, it } from 'vitest';
import { badgeDeEstado } from './estado-importacion';

describe('estado de una carga en el historial', () => {
    it('labels the roll statuses as before', () => {
        expect(badgeDeEstado('procesando')).toEqual({
            label: 'En proceso',
            variant: 'secondary',
        });
        expect(badgeDeEstado('completada')).toEqual({
            label: 'Completa',
            variant: 'default',
        });
        expect(badgeDeEstado('fallida')).toEqual({
            label: 'Incompleta',
            variant: 'destructive',
        });
    });

    it('labels the Poceada statuses like the Poceada panel', () => {
        expect(badgeDeEstado('por_confirmar').label).toBe('Por confirmar');
        expect(badgeDeEstado('descartada').label).toBe('Descartado');
    });

    it('falls back to a plain badge for an unknown status', () => {
        expect(badgeDeEstado('archivada')).toEqual({
            label: 'archivada',
            variant: 'outline',
        });
        expect(badgeDeEstado('')).toEqual({
            label: 'Desconocido',
            variant: 'outline',
        });
        expect(badgeDeEstado('constructor')).toEqual({
            label: 'constructor',
            variant: 'outline',
        });
    });
});
