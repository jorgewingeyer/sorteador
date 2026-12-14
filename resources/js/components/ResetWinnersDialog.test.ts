import { describe, expect, it } from 'vitest';
import { confirmaElSorteo, consecuenciaDelReseteo } from './ResetWinnersDialog';

describe('ResetWinnersDialog', () => {
    it('accepts only the exact name of the sorteo, ignoring surrounding spaces', () => {
        expect(confirmaElSorteo('Estímulo Poceada', 'Estímulo Poceada')).toBe(
            true,
        );
        expect(
            confirmaElSorteo('  Estímulo Poceada ', 'Estímulo Poceada'),
        ).toBe(true);
        expect(confirmaElSorteo('estímulo poceada', 'Estímulo Poceada')).toBe(
            false,
        );
        expect(confirmaElSorteo('', 'Estímulo Poceada')).toBe(false);
        expect(confirmaElSorteo('   ', '   ')).toBe(false);
    });

    it('explains what happens next according to the modality', () => {
        expect(consecuenciaDelReseteo('poceada')).toContain(
            'sus listas se preparan solas',
        );
        expect(consecuenciaDelReseteo('padron')).toContain(
            'limpiar y cargar participantes',
        );
        expect(consecuenciaDelReseteo(null)).toContain(
            'limpiar y cargar participantes',
        );
    });
});
