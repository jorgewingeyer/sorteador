import { describe, expect, it } from 'vitest';
import {
    ESTADOS_DE_TICKETS,
    explicacionDelEstado,
    importeTexto,
    totalDelListado,
} from './tickets-poceada';

describe('listado de tickets de la Poceada', () => {
    it('offers the three states, incorporated first', () => {
        expect(ESTADOS_DE_TICKETS.map((estado) => estado.valor)).toEqual([
            'incorporados',
            'por_confirmar',
            'descartados',
        ]);
    });

    it('writes the amount in pesos from cents', () => {
        expect(importeTexto(150000).replace(/\s/g, ' ')).toBe('$ 1.500,00');
        expect(importeTexto(5).replace(/\s/g, ' ')).toBe('$ 0,05');
    });

    it('says how many tickets the list has, by state', () => {
        expect(totalDelListado('incorporados', 1234)).toBe(
            '1.234 tickets incorporados',
        );
        expect(totalDelListado('incorporados', 1)).toBe('1 ticket incorporado');
        expect(totalDelListado('por_confirmar', 2)).toBe(
            '2 tickets de archivos por confirmar',
        );
        expect(totalDelListado('descartados', 1)).toBe(
            '1 ticket descartado al confirmar',
        );
    });

    it('explains that discarded tickets take part in nothing', () => {
        expect(explicacionDelEstado('descartados')).toContain(
            'No participan en ningún sorteo',
        );
        expect(explicacionDelEstado('por_confirmar')).toContain(
            'no participan hasta confirmarlo',
        );
    });
});
