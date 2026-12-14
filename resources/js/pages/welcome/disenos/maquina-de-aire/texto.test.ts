import { describe, expect, it } from 'vitest';
import { textoDeLaCapsula } from './texto';

describe('textoDeLaCapsula', () => {
    it('writes 18 digits on one line of six groups', () => {
        expect(textoDeLaCapsula('482130957316028453')).toBe(
            '482 130 957 316 028 453',
        );
    });

    it('keeps a short number whole, leading zeros included', () => {
        expect(textoDeLaCapsula('00054')).toBe('00054');
    });

    it('never drops characters from a number longer than 18 digits', () => {
        expect(textoDeLaCapsula('1234567890123456789').replace(/ /g, '')).toBe(
            '1234567890123456789',
        );
    });

    it('writes a number with letters as it comes', () => {
        expect(textoDeLaCapsula('AB-4821')).toBe('AB-4821');
    });
});
