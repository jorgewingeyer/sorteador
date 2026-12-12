import { describe, expect, it } from 'vitest';
import {
    agruparCifras,
    esAnimablePorCifra,
    renglonesDelNumero,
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

describe('renglonesDelNumero', () => {
    it('keeps up to 7 digits whole, leading zeros included', () => {
        expect(renglonesDelNumero('0', 3)).toEqual(['0']);
        expect(renglonesDelNumero('0048213', 3)).toEqual(['0048213']);
    });

    it('puts up to three groups on one line', () => {
        expect(renglonesDelNumero('48213095', 3)).toEqual(['482 130 95']);
    });

    it('splits 18 digits into two lines of three groups', () => {
        expect(renglonesDelNumero('000130957316028453', 3)).toEqual([
            '000 130 957',
            '316 028 453',
        ]);
    });

    it('keeps 18 digits on one line when six groups fit', () => {
        expect(renglonesDelNumero('482130957316028453', 6)).toEqual([
            '482 130 957 316 028 453',
        ]);
    });

    it('shows letters and symbols whole', () => {
        expect(renglonesDelNumero('AB-1234567890', 3)).toEqual([
            'AB-1234567890',
        ]);
    });

    it('splits more groups than fit evenly', () => {
        expect(renglonesDelNumero('1234567890123456789', 6)).toEqual([
            '123 456 789 012',
            '345 678 9',
        ]);
    });
});
