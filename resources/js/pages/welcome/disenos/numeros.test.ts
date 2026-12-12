import { describe, expect, it } from 'vitest';
import {
    agruparCifras,
    esAnimablePorCifra,
    repartirEnRenglones,
} from './numeros';

describe('agruparCifras', () => {
    it('keeps numbers of up to seven digits whole', () => {
        expect(agruparCifras('48213')).toEqual(['48213']);
        expect(agruparCifras('1234567')).toEqual(['1234567']);
        expect(agruparCifras('00000')).toEqual(['00000']);
    });

    it('splits longer numbers in groups of three from the left', () => {
        expect(agruparCifras('12345678')).toEqual(['123', '456', '78']);
        expect(agruparCifras('482130957316028453')).toEqual([
            '482',
            '130',
            '957',
            '316',
            '028',
            '453',
        ]);
    });

    it('does not group text that is not only digits', () => {
        expect(agruparCifras('AB12345678')).toEqual(['AB12345678']);
    });
});

describe('repartirEnRenglones', () => {
    it('puts up to three groups in one line', () => {
        expect(repartirEnRenglones(['482', '130', '957'])).toEqual([
            ['482', '130', '957'],
        ]);
    });

    it('spreads more groups evenly in lines of up to three', () => {
        expect(
            repartirEnRenglones(['482', '130', '957', '316', '028', '453']),
        ).toEqual([
            ['482', '130', '957'],
            ['316', '028', '453'],
        ]);
        expect(repartirEnRenglones(['123', '456', '789', '01'])).toEqual([
            ['123', '456'],
            ['789', '01'],
        ]);
        expect(
            repartirEnRenglones(['1', '2', '3', '4', '5', '6', '7']),
        ).toEqual([['1', '2', '3'], ['4', '5', '6'], ['7']]);
    });
});

describe('esAnimablePorCifra', () => {
    it('accepts from one to eighteen digits, leading zeros included', () => {
        for (const carton of ['0', '00000', '482130957316028453'])
            expect(esAnimablePorCifra(carton)).toBe(true);
    });

    it('rejects empty, lettered or longer numbers', () => {
        for (const carton of ['', '12A', '4821309573160284531', 'AB-4821'])
            expect(esAnimablePorCifra(carton)).toBe(false);
    });
});
