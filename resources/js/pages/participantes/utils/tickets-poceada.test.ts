import { describe, expect, it } from 'vitest';
import {
    apuestasTexto,
    dondeJuegaTexto,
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

    it('writes the number of bets in words', () => {
        expect(apuestasTexto(1)).toBe('1 apuesta');
        expect(apuestasTexto(3)).toBe('3 apuestas');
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

    it('says where a ticket plays and why it plays only the final or nothing', () => {
        expect(
            dondeJuegaTexto({ tipo: 'diaria_y_final', diaria: 'Diaria 21/12' }),
        ).toEqual({
            texto: 'Diaria 21/12 y la final',
            detalle: null,
            tono: 'listo',
        });
        expect(
            dondeJuegaTexto({
                tipo: 'solo_final_por_llegar_tarde',
                diaria: 'Diaria 21/12',
            }),
        ).toEqual({
            texto: 'Solo la final',
            detalle: 'Llegó después del sorteo de su diaria',
            tono: 'listo',
        });
        expect(
            dondeJuegaTexto({ tipo: 'solo_final_dia_adicional', diaria: null })
                .detalle,
        ).toBe('Día adicional de la final');
        expect(
            dondeJuegaTexto({
                tipo: 'a_elegir_al_confirmar',
                diaria: 'Diaria 21/12',
            }),
        ).toEqual({
            texto: 'Se elige al confirmar',
            detalle: 'Diaria 21/12 ya se sorteó: solo la final o se descarta',
            tono: 'falta',
        });
        expect(dondeJuegaTexto({ tipo: 'sin_diaria', diaria: null })).toEqual({
            texto: 'En ningún sorteo',
            detalle: 'No hay diaria para ese día',
            tono: 'falta',
        });
        expect(
            dondeJuegaTexto({ tipo: 'fuera_de_promocion', diaria: null }).texto,
        ).toBe('En ningún sorteo');
    });
});
