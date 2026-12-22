import type {
    ArchivoPoceada,
    FechaDeArchivoPoceada,
    InstanciaDelSorteo,
} from '@/types/sorteo';
import { describe, expect, it } from 'vitest';
import {
    avisoDeDescartadosRecortados,
    avisoDeDetallesRecortados,
    avisoDeEliminarDiaria,
    avisoDeFecha,
    avisoDeTicketsDescartadosAlConfirmar,
    avisoDeTicketsFueraDePromocion,
    avisoDeTicketsQueDejanDeParticipar,
    avisoDeTicketsQueNoParticipan,
    consecuenciaDeDescartar,
    contadoresDeArchivo,
    diariasSorteadas,
    dondeJuega,
    erroresPorMotivo,
    estadoDeArchivo,
    estadoDeSusTickets,
    faltanTickets,
    fechaDeVentaTexto,
    fueraDePromocion,
    hayArchivoSinTerminar,
    hayQueRefrescar,
    juegaSoloEnLaFinal,
    lineasConProblemas,
    motivoDelFallo,
    noParticipa,
    problemaDelArchivo,
    queHaceConfirmar,
    remedioDeDiasSinDiaria,
    shaAbreviado,
    sinTicketsHastaHoy,
    tamanoLegible,
    tamanoMaximo,
    ticketsConfirmadosDelArchivo,
    ticketsConfirmadosDelDia,
    ticketsDescartadosAlConfirmar,
    ticketsFueraDePromocion,
    ticketsQueNoParticipan,
    ticketsSoloEnLaFinal,
} from './archivos-poceada';

function archivo(cambios: Partial<ArchivoPoceada>): ArchivoPoceada {
    return {
        id: 1,
        file_name: 'poceada-21-12.txt',
        sha256: 'a'.repeat(64),
        status: 'por_confirmar',
        created_at: '2026-12-22T03:00:00.000000Z',
        usuario: 'Operador',
        total_rows: 0,
        procesadas: 0,
        resumen: {},
        errores: [],
        fechas: [],
        descartados_al_confirmar: [],
        sin_localidad: { tickets: 0, puntos: 0, detalle: [] },
        puede_confirmar: true,
        motivo_no_confirmar: null,
        puede_descartar: true,
        motivo_no_descartar: null,
        ...cambios,
    };
}

function fecha(cambios: Partial<FechaDeArchivoPoceada>): FechaDeArchivoPoceada {
    return {
        fecha: '2026-12-21',
        tickets: 10,
        aviso: 'diaria_pendiente',
        instancia: 'Diaria 21/12',
        descartados: false,
        ...cambios,
    };
}

function instancia(cambios: Partial<InstanciaDelSorteo>): InstanciaDelSorteo {
    return {
        id: 1,
        nombre: 'Diaria 21/12',
        fecha_ejecucion: '22/12/2026 21:00',
        fecha_ejecucion_input: '2026-12-22T21:00',
        estado: 'pendiente',
        tipo: 'diaria',
        fecha_venta: '2026-12-21',
        fecha_venta_texto: '21/12/2026',
        lista_error: null,
        sorteo_id: 1,
        created_at: '12/12/2026 10:00',
        paso: 'lista',
        participantes: 0,
        lista_al_dia: true,
        ganadores: 0,
        entregas_pendientes: 0,
        premios: [],
        se_puede_eliminar: false,
        ...cambios,
    };
}

describe('estado de una carga', () => {
    it('shows the progress while processing', () => {
        expect(
            estadoDeArchivo(
                archivo({
                    status: 'procesando',
                    procesadas: 10000,
                    total_rows: 25000,
                }),
            ),
        ).toEqual({ texto: 'Procesando 10.000 de 25.000', tono: 'espera' });
    });

    it('names every other status', () => {
        expect(
            estadoDeArchivo(archivo({ status: 'por_confirmar' })).texto,
        ).toBe('Por confirmar');
        expect(estadoDeArchivo(archivo({ status: 'completada' })).texto).toBe(
            'Confirmado',
        );
        expect(estadoDeArchivo(archivo({ status: 'descartada' })).texto).toBe(
            'Descartado',
        );
        expect(estadoDeArchivo(archivo({ status: 'fallida' })).texto).toBe(
            'Falló',
        );
    });
});

describe('datos de una carga', () => {
    it('shortens the SHA-256 to 12 characters', () => {
        expect(shaAbreviado('0123456789abcdef'.repeat(4))).toBe('0123456789ab');
        expect(shaAbreviado(null)).toBe('—');
    });

    it('formats a sale date without a time zone shift', () => {
        expect(fechaDeVentaTexto('2026-12-01')).toBe('01/12/2026');
    });

    it('keeps errors and repeated tickets as separate counters', () => {
        const contadores = contadoresDeArchivo(
            archivo({
                total_rows: 120,
                resumen: {
                    tickets: 100,
                    anulados: 4,
                    reimpresos: 6,
                    vacias: 1,
                    errores: 3,
                    repetidos: 12,
                    errores_por_motivo: { incompleta: 3, repetido: 12 },
                    por_fecha: {},
                },
            }),
        );

        expect(
            Object.fromEntries(contadores.map((c) => [c.etiqueta, c.valor])),
        ).toEqual({
            'Líneas leídas': 120,
            'Tickets aceptados': 100,
            'Reimpresos aceptados': 6,
            'Anulados descartados': 4,
            'Líneas vacías': 1,
            'Líneas con error': 3,
            'Tickets repetidos': 12,
        });
        expect(
            contadores.filter((c) => c.destacado).map((c) => c.etiqueta),
        ).toEqual(['Líneas con error', 'Tickets repetidos']);
    });

    it('starts the counters at zero while the summary is empty', () => {
        expect(
            contadoresDeArchivo(archivo({ total_rows: 5 })).map((c) => c.valor),
        ).toEqual([5, 0, 0, 0, 0, 0, 0]);
    });

    it('lists the errors by reason without the repeated tickets', () => {
        expect(
            erroresPorMotivo({
                errores_por_motivo: {
                    incompleta: 2,
                    repetido: 5,
                    fecha: 1,
                    longitud: 3,
                    fin_de_linea: 1,
                    otro: 1,
                },
            }),
        ).toEqual([
            { motivo: 'Línea incompleta', cantidad: 2 },
            { motivo: 'Fecha de venta inválida', cantidad: 1 },
            { motivo: 'Línea más larga que el registro', cantidad: 3 },
            {
                motivo: 'Retorno de carro (\\r) dentro de la línea',
                cantidad: 1,
            },
            { motivo: 'otro', cantidad: 1 },
        ]);
    });

    it('accepts the empty list PHP sends for no errors', () => {
        expect(
            erroresPorMotivo({
                errores_por_motivo: [] as unknown as Record<string, number>,
            }),
        ).toEqual([]);
    });

    it('says when only part of the error details were kept', () => {
        const errores = Array.from({ length: 500 }, (_, i) => ({
            line: i + 1,
            error: 'Línea incompleta',
        }));

        expect(
            avisoDeDetallesRecortados(
                archivo({ errores, resumen: { errores: 600, repetidos: 700 } }),
            ),
        ).toBe('Se muestran las primeras 500 de 1.300 líneas con problemas.');
        expect(
            avisoDeDetallesRecortados(
                archivo({
                    errores: errores.slice(0, 2),
                    resumen: { errores: 1, repetidos: 1 },
                }),
            ),
        ).toBeNull();
    });
});

describe('fechas de venta', () => {
    it('warns, before confirming, which tickets play only in the final or in nothing', () => {
        expect(avisoDeFecha(fecha({}), true)).toBe('Juega en Diaria 21/12');
        expect(
            avisoDeFecha(fecha({ aviso: 'sin_diaria', instancia: null }), true),
        ).toBe(
            'No hay diaria para este día: si confirmas, estos tickets no participan en ningún sorteo',
        );
        expect(avisoDeFecha(fecha({ aviso: 'diaria_sorteada' }), true)).toBe(
            'La diaria de este día ya se sorteó: al confirmar eliges si estos tickets juegan solo en la final o se descartan',
        );
    });

    it('describes the dates of a confirmed file without asking to confirm', () => {
        expect(avisoDeFecha(fecha({}), false)).toBe('Juega en Diaria 21/12');
        expect(
            avisoDeFecha(
                fecha({ aviso: 'sin_diaria', instancia: null }),
                false,
            ),
        ).toBe('No hay diaria para este día: no participan en ningún sorteo');
        expect(avisoDeFecha(fecha({ aviso: 'diaria_sorteada' }), false)).toBe(
            'Diaria 21/12 ya se sorteó',
        );
        expect(
            avisoDeFecha(
                fecha({ aviso: 'diaria_sorteada', descartados: true }),
                false,
            ),
        ).toBe(
            'Descartados al confirmar: la diaria de este día ya se había sorteado',
        );
    });

    it('says where each date plays for the confirmation dialog', () => {
        expect(dondeJuega(fecha({}))).toBe('En Diaria 21/12 y en la final');
        expect(
            dondeJuega(fecha({ aviso: 'sin_diaria', instancia: null })),
        ).toBe('En ningún sorteo');
        expect(dondeJuega(fecha({ aviso: 'diaria_sorteada' }))).toBe(
            'Su diaria ya se sorteó: elige abajo',
        );
        expect(dondeJuega(fecha({ aviso: 'diaria_sorteada' }), 'final')).toBe(
            'Solo en la final',
        );
        expect(
            dondeJuega(fecha({ aviso: 'diaria_sorteada' }), 'descartar'),
        ).toBe('En ningún sorteo: se descartan');
        expect(dondeJuega(fecha({}), 'descartar')).toBe(
            'En Diaria 21/12 y en la final',
        );
    });

    it('lists the dates shown with a drawn daily, to send them when confirming', () => {
        expect(
            diariasSorteadas([
                fecha({ fecha: '2026-12-20', aviso: 'diaria_sorteada' }),
                fecha({ fecha: '2026-12-21' }),
                fecha({ fecha: '2026-12-19', aviso: 'sin_diaria' }),
            ]),
        ).toEqual(['2026-12-20']);
        expect(diariasSorteadas([fecha({})])).toEqual([]);
    });

    it('details the tickets discarded on confirmation in the breakdown', () => {
        const descartada = fecha({
            aviso: 'diaria_sorteada',
            tickets: 340,
            descartados: true,
        });
        const detalle = Array.from({ length: 100 }, (_, indice) => ({
            ticket: String(indice).padStart(18, '0'),
            fecha: '2026-12-21',
            linea: indice + 1,
        }));

        expect(
            contadoresDeArchivo(
                archivo({
                    status: 'completada',
                    resumen: { tickets: 350 },
                    fechas: [descartada, fecha({})],
                }),
            ).at(-1),
        ).toEqual({
            etiqueta: 'Descartados al confirmar',
            valor: 340,
            destacado: false,
        });
        expect(
            contadoresDeArchivo(archivo({ fechas: [fecha({})] })).map(
                (contador) => contador.etiqueta,
            ),
        ).not.toContain('Descartados al confirmar');
        expect(
            avisoDeDescartadosRecortados(
                archivo({
                    fechas: [descartada],
                    descartados_al_confirmar: detalle,
                }),
            ),
        ).toBe('Se muestran los primeros 100 de 340, por línea del archivo.');
        expect(
            avisoDeDescartadosRecortados(
                archivo({
                    fechas: [{ ...descartada, tickets: 100 }],
                    descartados_al_confirmar: detalle,
                }),
            ),
        ).toBeNull();
    });

    it('links each file to its tickets with the right state', () => {
        expect(estadoDeSusTickets({ status: 'completada' })).toBe(
            'incorporados',
        );
        expect(estadoDeSusTickets({ status: 'por_confirmar' })).toBe(
            'por_confirmar',
        );
        expect(estadoDeSusTickets({ status: 'descartada' })).toBeNull();
        expect(estadoDeSusTickets({ status: 'procesando' })).toBeNull();
    });

    it('stops counting as playing in the final the tickets discarded on confirmation', () => {
        const descartada = fecha({
            aviso: 'diaria_sorteada',
            tickets: 40,
            descartados: true,
        });

        expect(juegaSoloEnLaFinal(descartada)).toBe(false);
        expect(diariasSorteadas([descartada])).toEqual([]);
        expect(ticketsDescartadosAlConfirmar([descartada, fecha({})])).toBe(40);
        expect(
            ticketsConfirmadosDelArchivo(
                archivo({
                    status: 'completada',
                    resumen: { tickets: 50 },
                    fechas: [descartada, fecha({})],
                }),
            ),
        ).toBe(10);
        expect(avisoDeTicketsDescartadosAlConfirmar(40)).toBe(
            '40 tickets se descartaron al confirmar: la diaria de su fecha de venta ya se había sorteado.',
        );
        expect(avisoDeTicketsDescartadosAlConfirmar(1)).toBe(
            '1 ticket se descartó al confirmar: la diaria de su fecha de venta ya se había sorteado.',
        );
    });

    it('tells apart the dates without a daily', () => {
        expect(noParticipa(fecha({ aviso: 'sin_diaria' }))).toBe(true);
        expect(noParticipa(fecha({ aviso: 'diaria_sorteada' }))).toBe(false);
        expect(noParticipa(fecha({}))).toBe(false);
    });

    const fechas = [
        fecha({ tickets: 100 }),
        fecha({ fecha: '2026-12-25', tickets: 7, aviso: 'sin_diaria' }),
        fecha({ fecha: '2026-12-19', tickets: 1500, aviso: 'sin_diaria' }),
        fecha({
            fecha: '2026-12-20',
            tickets: 3,
            aviso: 'diaria_sorteada',
        }),
    ];

    it('adds up only the tickets of a drawn daily as playing only in the final', () => {
        expect(ticketsSoloEnLaFinal(fechas)).toBe(3);
        expect(ticketsSoloEnLaFinal([fecha({})])).toBe(0);
    });

    it('adds up the tickets that take part in nothing', () => {
        expect(ticketsQueNoParticipan(fechas)).toBe(1507);
        expect(ticketsQueNoParticipan([fecha({})])).toBe(0);
    });

    it('warns how many tickets take part in nothing', () => {
        expect(avisoDeTicketsQueNoParticipan(1507)).toBe(
            '1.507 tickets no participan en ningún sorteo: se vendieron en días sin diaria.',
        );
        expect(avisoDeTicketsQueNoParticipan(1)).toBe(
            '1 ticket no participa en ningún sorteo: se vendió en un día sin diaria.',
        );
    });

    it('tells how to make the days without a daily take part', () => {
        expect(remedioDeDiasSinDiaria(fechas)).toBe(
            'Si esos días debían tener sorteo, agrega sus diarias antes de sortear la final.',
        );
        expect(
            remedioDeDiasSinDiaria([fecha({ aviso: 'sin_diaria' }), fecha({})]),
        ).toBe(
            'Si ese día debía tener sorteo, agrega su diaria antes de sortear la final.',
        );
    });

    it('says who takes part when the file is confirmed', () => {
        expect(queHaceConfirmar(0)).toBe(
            'Al confirmar, los tickets pasan a participar y las listas de las instancias afectadas se vuelven a armar solas.',
        );
        expect(queHaceConfirmar(7)).toBe(
            'Al confirmar, los tickets de los días con diaria pasan a participar y las listas de las instancias afectadas se vuelven a armar solas.',
        );
        expect(queHaceConfirmar(0, 'final')).toBe(
            'Al confirmar, los tickets pasan a participar y las listas de las instancias afectadas se vuelven a armar solas.',
        );
        expect(queHaceConfirmar(0, 'descartar')).toBe(
            'Al confirmar, los tickets de diarias ya sorteadas se descartan: no participan en ningún sorteo. Los demás pasan a participar y las listas de las instancias afectadas se vuelven a armar solas.',
        );
        expect(queHaceConfirmar(7, 'descartar')).toBe(
            'Al confirmar, los tickets de diarias ya sorteadas se descartan: no participan en ningún sorteo. Los de los demás días con diaria pasan a participar y las listas de las instancias afectadas se vuelven a armar solas.',
        );
    });
});

describe('cargas en curso', () => {
    it('blocks a new upload while one is processing or waiting', () => {
        expect(hayArchivoSinTerminar([archivo({ status: 'procesando' })])).toBe(
            true,
        );
        expect(
            hayArchivoSinTerminar([archivo({ status: 'por_confirmar' })]),
        ).toBe(true);
        expect(
            hayArchivoSinTerminar([
                archivo({ status: 'completada' }),
                archivo({ status: 'descartada' }),
                archivo({ status: 'fallida' }),
            ]),
        ).toBe(false);
    });

    it('refreshes while a file is processed', () => {
        expect(hayQueRefrescar([archivo({ status: 'procesando' })], [])).toBe(
            true,
        );
    });

    it('refreshes while a list will be built by itself', () => {
        expect(
            hayQueRefrescar(
                [archivo({ status: 'completada' })],
                [instancia({ paso: 'sin_lista', lista_al_dia: false })],
            ),
        ).toBe(true);
        expect(
            hayQueRefrescar(
                [],
                [
                    instancia({
                        tipo: 'final',
                        paso: 'sin_lista',
                        lista_al_dia: false,
                    }),
                ],
            ),
        ).toBe(true);
    });

    it('stops refreshing when nothing will change by itself', () => {
        const desactualizada = instancia({
            paso: 'sin_lista',
            lista_al_dia: false,
        });

        expect(
            hayQueRefrescar(
                [archivo({ status: 'por_confirmar' })],
                [desactualizada],
            ),
        ).toBe(false);
        expect(
            hayQueRefrescar(
                [],
                [
                    instancia({ lista_al_dia: true }),
                    instancia({
                        id: 2,
                        tipo: 'final',
                        paso: 'diarias_pendientes',
                        lista_al_dia: false,
                    }),
                ],
            ),
        ).toBe(false);
        expect(hayQueRefrescar([archivo({ status: 'completada' })], [])).toBe(
            false,
        );
    });

    it('stops refreshing for a list whose preparation failed', () => {
        const fallida = instancia({
            paso: 'sin_lista',
            lista_al_dia: false,
            lista_error: 'No se pudo preparar la lista.',
        });

        expect(
            hayQueRefrescar([archivo({ status: 'completada' })], [fallida]),
        ).toBe(false);
        expect(
            hayQueRefrescar(
                [archivo({ status: 'completada' })],
                [
                    fallida,
                    instancia({
                        id: 2,
                        paso: 'sin_lista',
                        lista_al_dia: false,
                    }),
                ],
            ),
        ).toBe(true);
    });
});

describe('subida', () => {
    it('shows the maximum size in MB, or in KB below 1 MB', () => {
        expect(tamanoMaximo(102400)).toBe('100 MB');
        expect(tamanoMaximo(512)).toBe('512 KB');
    });

    it('accepts only text files within the size limit', () => {
        expect(
            problemaDelArchivo(
                { name: 'ventas.TXT', type: '', size: 1024 },
                102400,
            ),
        ).toBeNull();
        expect(
            problemaDelArchivo(
                { name: 'ventas', type: 'text/plain', size: 1024 },
                102400,
            ),
        ).toBeNull();
        expect(
            problemaDelArchivo(
                { name: 'padron.csv', type: 'text/csv', size: 1024 },
                102400,
            ),
        ).toBe('El archivo debe ser de texto (.txt).');
        expect(
            problemaDelArchivo(
                {
                    name: 'ventas.txt',
                    type: 'text/plain',
                    size: 2 * 1024 * 1024,
                },
                1024,
            ),
        ).toBe('El archivo no debe superar los 1 MB.');
    });
});

describe('descarte', () => {
    it('explains what happens to the tickets', () => {
        expect(
            consecuenciaDeDescartar(
                archivo({ status: 'completada', resumen: { tickets: 1234 } }),
            ),
        ).toBe(
            'Se borran sus tickets (1.234): dejan de participar y las listas de las instancias afectadas se vuelven a armar.',
        );
        expect(
            consecuenciaDeDescartar(
                archivo({ status: 'por_confirmar', resumen: { tickets: 1 } }),
            ),
        ).toBe('Se borran sus tickets (1): no van a participar.');
        expect(
            consecuenciaDeDescartar(
                archivo({
                    status: 'completada',
                    resumen: { tickets: 50 },
                    fechas: [
                        fecha({ tickets: 10 }),
                        fecha({
                            fecha: '2026-12-20',
                            tickets: 40,
                            aviso: 'diaria_sorteada',
                            descartados: true,
                        }),
                    ],
                }),
            ),
        ).toBe(
            'Se borran sus tickets (10): dejan de participar y las listas de las instancias afectadas se vuelven a armar.',
        );
        expect(consecuenciaDeDescartar(archivo({ status: 'procesando' }))).toBe(
            'Se detiene el procesamiento y se borran los tickets ya leídos.',
        );
        expect(consecuenciaDeDescartar(archivo({ status: 'fallida' }))).toBe(
            'Sus tickets ya se borraron: solo queda registrado como descartado.',
        );
    });
});

describe('carga fallida', () => {
    const fallida = archivo({
        status: 'fallida',
        resumen: { errores: 1, repetidos: 0 },
        errores: [
            { line: 7, error: 'Línea incompleta: tiene 40 caracteres.' },
            {
                type: 'exception',
                line: 0,
                error: 'No se pudo abrir el archivo de la carga.',
            },
        ],
    });

    it('shows why the processing failed', () => {
        expect(motivoDelFallo(fallida)).toBe(
            'No se pudo abrir el archivo de la carga.',
        );
        expect(motivoDelFallo({ ...fallida, status: 'descartada' })).toBeNull();
        expect(motivoDelFallo({ ...fallida, errores: [] })).toBeNull();
    });

    it('keeps the failure out of the list of lines', () => {
        expect(lineasConProblemas(fallida)).toEqual([
            { line: 7, error: 'Línea incompleta: tiene 40 caracteres.' },
        ]);
        expect(avisoDeDetallesRecortados(fallida)).toBeNull();
    });
});

describe('instancias sin tickets', () => {
    const hoy = '2026-12-22';
    const diaria = (fecha_venta: string, id: number) =>
        instancia({
            id,
            paso: 'sin_tickets',
            fecha_venta,
            nombre: fecha_venta,
        });

    it('lists only the dailies whose sale day already arrived', () => {
        const pendientes = [
            diaria('2026-12-21', 1),
            diaria('2026-12-22', 2),
            diaria('2026-12-23', 3),
            instancia({ id: 4, paso: 'lista', fecha_venta: '2026-12-20' }),
        ];

        expect(
            sinTicketsHastaHoy(pendientes, hoy).map((i) => i.fecha_venta),
        ).toEqual(['2026-12-21', '2026-12-22']);
    });

    it('always lists a final without tickets', () => {
        const final = instancia({
            id: 5,
            paso: 'sin_tickets',
            tipo: 'final',
            fecha_venta: null,
            fecha_venta_texto: null,
        });

        expect(sinTicketsHastaHoy([final], hoy)).toEqual([final]);
    });

    it('asks for the file of each daily and for the dailies of the final', () => {
        const final = instancia({ id: 5, tipo: 'final', fecha_venta: null });

        expect(
            faltanTickets([diaria('2026-12-21', 1), diaria('2026-12-22', 2)]),
        ).toEqual([
            'Sin tickets: 2026-12-21, 2026-12-22. Sube y confirma el archivo con las ventas de su día.',
        ]);
        expect(faltanTickets([diaria('2026-12-21', 1), final])).toEqual([
            'Sin tickets: 2026-12-21. Sube y confirma el archivo con las ventas de su día.',
            'Sin tickets: la final solo incluye los días con diaria. Agrega las diarias de la promoción.',
        ]);
        expect(faltanTickets([final])).toEqual([
            'Sin tickets: la final solo incluye los días con diaria. Agrega las diarias de la promoción.',
        ]);
        expect(faltanTickets([])).toEqual([]);
    });
});

describe('eliminar una diaria', () => {
    it('adds up the confirmed tickets of a sale date', () => {
        const archivos = [
            archivo({
                status: 'completada',
                fechas: [
                    fecha({ fecha: '2026-12-21', tickets: 1200 }),
                    fecha({ fecha: '2026-12-22', tickets: 5 }),
                ],
            }),
            archivo({
                status: 'completada',
                fechas: [
                    fecha({ fecha: '2026-12-21', tickets: 34 }),
                    fecha({
                        fecha: '2026-12-21',
                        tickets: 9,
                        descartados: true,
                    }),
                ],
            }),
            archivo({
                status: 'por_confirmar',
                fechas: [fecha({ fecha: '2026-12-21', tickets: 100 })],
            }),
            archivo({
                status: 'descartada',
                fechas: [fecha({ fecha: '2026-12-21', tickets: 7 })],
            }),
        ];

        expect(ticketsConfirmadosDelDia(archivos, '2026-12-21')).toBe(1234);
        expect(ticketsConfirmadosDelDia(archivos, '2026-12-23')).toBe(0);
        expect(ticketsConfirmadosDelDia([], '2026-12-21')).toBe(0);
    });

    it('warns what deleting a daily does', () => {
        expect(avisoDeEliminarDiaria('2026-12-04')).toBe(
            'Se eliminan la diaria y sus premios asignados. Los tickets vendidos el 04/12/2026 dejan de participar: no juegan ninguna diaria ni la final. Esta acción no se puede deshacer.',
        );
    });

    it('says how many confirmed tickets stop taking part', () => {
        expect(avisoDeTicketsQueDejanDeParticipar(1234)).toBe(
            '1.234 tickets confirmados de ese día dejan de participar.',
        );
        expect(avisoDeTicketsQueDejanDeParticipar(1)).toBe(
            '1 ticket confirmado de ese día deja de participar.',
        );
    });
});

describe('tamanoLegible', () => {
    it('shows KB under 1 MB and MB with one decimal otherwise', () => {
        expect(tamanoLegible(33 * 1024)).toBe('33 KB');
        expect(tamanoLegible(10)).toBe('1 KB');
        expect(tamanoLegible(1024 * 1024)).toBe('1 MB');
        expect(tamanoLegible(1.5 * 1024 * 1024)).toBe('1,5 MB');
    });
});

describe('día adicional de la final y ventas fuera de la promoción', () => {
    const final = fecha({
        fecha: '2026-12-26',
        aviso: 'final',
        instancia: 'Final',
    });
    const anticipada = fecha({
        fecha: '2026-12-28',
        tickets: 7,
        aviso: 'fuera_de_promocion',
        instancia: null,
    });
    const hueco = fecha({
        fecha: '2026-12-23',
        tickets: 4,
        aviso: 'sin_diaria',
        instancia: null,
    });

    it('says that the extra day of the final plays only in the final', () => {
        expect(avisoDeFecha(final, true)).toBe(
            'Día adicional de la final: juegan solo en la final',
        );
        expect(dondeJuega(final)).toBe('Solo en la final: es su día adicional');
        // No es una advertencia: el día adicional lo eligió el operador, la diaria no se perdió
        expect(juegaSoloEnLaFinal(final)).toBe(false);
        expect(ticketsSoloEnLaFinal([final, fecha({})])).toBe(0);
        expect(noParticipa(final)).toBe(false);
    });

    it('tells apart the sales outside the promotion from a missing daily', () => {
        expect(fueraDePromocion(anticipada)).toBe(true);
        expect(noParticipa(anticipada)).toBe(false);
        expect(avisoDeFecha(anticipada, true)).toBe(
            'Fuera de las fechas de la promoción: no participan',
        );
        expect(dondeJuega(anticipada)).toBe(
            'En ningún sorteo: fuera de la promoción',
        );
        expect(ticketsFueraDePromocion([anticipada, hueco, fecha({})])).toBe(7);
        expect(ticketsQueNoParticipan([anticipada, hueco, fecha({})])).toBe(4);
    });

    it('offers the remedy only for the days without a daily', () => {
        expect(remedioDeDiasSinDiaria([anticipada])).toBe(
            remedioDeDiasSinDiaria([]),
        );
        expect(remedioDeDiasSinDiaria([anticipada, hueco])).toBe(
            remedioDeDiasSinDiaria([hueco]),
        );
    });

    it('describes the sales outside the promotion without alarm', () => {
        expect(avisoDeTicketsFueraDePromocion(1)).toBe(
            '1 ticket se vendió fuera de las fechas de la promoción (antes de la primera diaria o después de la última): no participa, como corresponde.',
        );
        expect(avisoDeTicketsFueraDePromocion(1200)).toContain(
            '1.200 tickets se vendieron',
        );
    });
});
