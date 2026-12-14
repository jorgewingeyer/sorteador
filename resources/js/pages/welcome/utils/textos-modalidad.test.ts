import { describe, expect, it } from 'vitest';
import { textosDelGanador } from './textos-modalidad';

describe('textosDelGanador', () => {
    it('names the winner by modality', () => {
        expect(textosDelGanador('poceada')).toEqual({
            titulo: '¡Ticket ganador!',
            etiqueta: 'Número de ticket',
            palabra: 'ticket',
            plural: 'tickets',
        });
        expect(textosDelGanador('padron').titulo).toBe('¡Cartón ganador!');
        expect(textosDelGanador().etiqueta).toBe('Número de cartón');
        expect(textosDelGanador().palabra).toBe('cartón');
        expect(textosDelGanador().plural).toBe('cartones');
    });
});
