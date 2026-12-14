import type { AvanceDePremios, PremioConAvance } from '@/types/sorteo';
import { describe, expect, it } from 'vitest';
import { premiosQueQuedanSinGanador } from './CerrarInstanciaDialog';

function premio(cambios: Partial<PremioConAvance>): PremioConAvance {
    return {
        premio_id: 1,
        posicion: 1,
        nombre: 'Moto',
        descripcion: null,
        cantidad: 1,
        sorteados: 0,
        ...cambios,
    };
}

function avance(premios: PremioConAvance[]): AvanceDePremios {
    return {
        premios,
        actual: null,
        siguiente: null,
        sorteados: 0,
        total: premios.length,
    };
}

describe('premiosQueQuedanSinGanador', () => {
    it('says nothing when every prize has its winners', () => {
        expect(
            premiosQueQuedanSinGanador(avance([premio({ sorteados: 1 })])),
        ).toBeNull();
    });

    it('lists the prizes that are left without a winner', () => {
        expect(premiosQueQuedanSinGanador(avance([premio({})]))).toBe(
            '1 premio queda sin ganador: 1.º Moto (1).',
        );
        expect(
            premiosQueQuedanSinGanador(
                avance([
                    premio({ posicion: 1, nombre: 'Moto' }),
                    premio({
                        premio_id: 2,
                        posicion: 2,
                        nombre: 'Bicicleta',
                        cantidad: 3,
                        sorteados: 1,
                    }),
                    premio({
                        premio_id: 3,
                        posicion: 3,
                        nombre: 'Orden de compra',
                        cantidad: 2,
                        sorteados: 2,
                    }),
                ]),
            ),
        ).toBe(
            '3 premios quedan sin ganador: 1.º Moto (1) y 2.º Bicicleta (2).',
        );
    });
});
