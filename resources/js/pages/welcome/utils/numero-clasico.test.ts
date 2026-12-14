import { describe, expect, it } from 'vitest';
import { numeroClasico } from './numero-clasico';

describe('numeroClasico', () => {
    it('keeps short numbers as today', () => {
        expect(numeroClasico('48213')).toEqual({
            texto: '48213',
            fontSize: 'clamp(4rem, 22vmin, 22rem)',
        });
        expect(numeroClasico('00000').texto).toBe('00000');
    });

    it('groups an eighteen-digit number and shrinks it to fit the width', () => {
        expect(numeroClasico('482130957316028453')).toEqual({
            texto: '482 130 957 316 028 453',
            fontSize: 'min(22vmin, 5.75vw)',
        });
    });
});
