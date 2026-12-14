import { describe, expect, it } from 'vitest';
import { evitarCierreAccidental } from './ContrasenaGeneradaDialog';

describe('ContrasenaGeneradaDialog', () => {
    it('keeps the one-time password on screen when Escape or a click outside would close it', () => {
        let cancelado = false;

        evitarCierreAccidental({
            preventDefault: () => {
                cancelado = true;
            },
        });

        expect(cancelado).toBe(true);
    });
});
