import { describe, expect, it } from 'vitest';
import { hayQueRearmar } from './disposicion';

describe('hayQueRearmar', () => {
    it('keeps the garlands when the carton has the prepared length', () => {
        expect(hayQueRearmar(5, 5)).toBe(false);
        expect(hayQueRearmar(18, 18)).toBe(false);
    });

    it('lets the extra ornaments fly away when the rest keeps its rows', () => {
        expect(hayQueRearmar(5, 3)).toBe(false);
        expect(hayQueRearmar(18, 15)).toBe(false);
        expect(hayQueRearmar(18, 9)).toBe(false);
    });

    it('rebuilds them for a carton longer than prepared', () => {
        expect(hayQueRearmar(5, 18)).toBe(true);
        expect(hayQueRearmar(5, 6)).toBe(true);
    });

    it('rebuilds them when the rows would come out uneven', () => {
        expect(hayQueRearmar(18, 12)).toBe(true);
        expect(hayQueRearmar(18, 10)).toBe(true);
    });
});
