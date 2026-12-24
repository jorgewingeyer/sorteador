import type { TicketPoceada } from '@/types/sorteo';
import { describe, expect, it } from 'vitest';
import { datosDelGanador } from './datos-del-ganador';

describe('datosDelGanador', () => {
    it('ubica un ticket en la lista y en el archivo', () => {
        expect(
            datosDelGanador({
                datos_del_sorteo: {
                    posicion: 84441,
                    participantes: 151519,
                    lista: { id: 190051, desde: 105611, hasta: 257129 },
                },
                ticket_poceada: {
                    linea: 1488,
                    import_log: {
                        file_name: 'AQP.txt',
                        created_at: '2026-12-23T00:40:00.000000Z',
                    },
                } as TicketPoceada,
            }),
        ).toEqual([
            { nombre: 'Posición sorteada', valor: '84.441 de 151.519' },
            { nombre: 'Id en la lista', valor: '190.051' },
            { nombre: 'Rango de la lista', valor: '105.611 a 257.129' },
            {
                nombre: 'Línea en el archivo',
                valor: '1.488 (AQP.txt, cargado el 22/12/2026 21:40)',
            },
        ]);
    });

    it('omite lo que no se conoce', () => {
        expect(datosDelGanador({ datos_del_sorteo: null })).toEqual([]);
    });
});
