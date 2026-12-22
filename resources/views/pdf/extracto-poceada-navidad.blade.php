<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $titulo }}</title>
    <style>
        /* Los márgenes dejan libres las ondas del fondo, que se repite en todas las páginas, y abajo también el
           lugar de las firmas: así entran siempre en la última, debajo de los ganadores */
        @page {
            margin: 128pt 29pt 168pt 29pt;
        }
        body {
            font-family: Montserrat, Helvetica, sans-serif;
            color: #111;
            font-size: 9pt;
            margin: 0;
        }
        .fondo {
            position: fixed;
            top: -128pt;
            left: -29pt;
            width: 595.28pt;
            height: 841.89pt;
            z-index: -1;
        }
        .pie {
            position: fixed;
            bottom: -157.5pt;
            left: 0;
            right: 0;
            text-align: center;
            font-family: Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #fff;
        }
        .logos {
            position: absolute;
            top: -26pt;
            left: 22pt;
            right: 22pt;
        }
        .logos table {
            width: 100%;
            border-collapse: collapse;
        }
        .logos td {
            vertical-align: middle;
            padding: 0;
        }
        .logo-izquierda { height: 48pt; }
        .logo-centro { height: 66pt; }
        .logo-derecha { height: 47pt; }
        .titulo {
            margin: 60pt 20pt 14pt;
            padding: 2.6pt;
            background: #cda43b;
            border-radius: 22pt;
        }
        .titulo div {
            padding: 7pt 14pt 10pt;
            background: #14572d;
            border-radius: 19.4pt;
            text-align: center;
            font-weight: bold;
            color: #fff;
        }
        .datos {
            margin: 0 auto 14pt;
            border-collapse: separate;
            border-spacing: 0;
        }
        .datos td {
            padding: 0;
            font-size: 11pt;
            font-weight: bold;
            white-space: nowrap;
            vertical-align: middle;
        }
        .datos .rotulo {
            padding: 0 5pt;
        }
        .datos .separado {
            padding-left: 14pt;
        }
        .casillero {
            border: 1.8pt solid #cda43b;
        }
        .casillero div {
            border: 1.5pt solid #14572d;
            background: #fff;
            padding: 5pt 10pt 6pt;
            text-align: center;
        }
        .ganadores {
            width: 100%;
            border: 2.2pt solid #cda43b;
            border-collapse: separate;
            border-spacing: 3pt;
            margin-bottom: 10pt;
        }
        .ganadores th {
            background: #c82426;
            border: 1.6pt solid #cda43b;
            color: #fff;
            font-weight: bold;
            font-size: 8.5pt;
            line-height: 1.1;
            padding: 5pt 2pt 6pt;
            text-align: center;
            vertical-align: middle;
        }
        .ganadores th.parte {
            background: #14572d;
            font-size: 10pt;
            padding: 4pt 2pt 5pt;
        }
        .ganadores td {
            border: 1.5pt solid #14572d;
            background: #fff;
            line-height: 1.05;
            padding: 3pt 3pt 4.5pt;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
        }
        /* Con pocos ganadores, filas altas y letra más grande */
        .amplia td {
            font-size: 10pt;
            padding: 8pt 3pt 10pt;
        }
        /* Los encabezados van siempre con las dos primeras filas */
        .ganadores thead tr, .ganadores .primera {
            page-break-after: avoid;
        }
        .ganadores td.premio, .ganadores td.localidad {
            white-space: normal;
        }
        .ticket { width: 24%; }
        .zona { width: 6%; }
        .agencia { width: 6%; }
        .subagencia { width: 7%; }
        .localidad { width: 19%; }
        .venta { width: 15%; }
        .premio { width: 23%; }
        .firmas {
            position: absolute;
            bottom: -80pt;
            left: 43pt;
            right: 43pt;
            height: 46pt;
        }
        .firmas table {
            width: 100%;
            border-collapse: collapse;
        }
        .firmas td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-family: Helvetica, sans-serif;
            font-size: 9.5pt;
            line-height: 1.25;
        }
        .firmas .linea {
            width: 82%;
            margin: 0 auto 4pt;
            border-top: 1pt solid #111;
        }
    </style>
</head>
<body>
    @if (file_exists(public_path('extracto-navidad-fondo.jpg')))
        <img src="{{ public_path('extracto-navidad-fondo.jpg') }}" class="fondo" alt="">
    @endif
    <div class="pie">
        EL JUEGO COMPULSIVO ES PERJUDICIAL PARA LA SALUD Y PRODUCE ADICCIÓN. LEY N.º 1647-C
    </div>

    <div class="logos">
        <table>
            <tr>
                @foreach (['izquierda', 'centro', 'derecha'] as $indice => $lugar)
                    <td style="width: {{ ['28%', '44%', '28%'][$indice] }}; text-align: {{ ['left', 'center', 'right'][$indice] }}">
                        @if (isset($logos[$indice]) && file_exists($logos[$indice]))
                            <img src="{{ $logos[$indice] }}" class="logo-{{ $lugar }}" alt="">
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
    </div>

    {{-- El título se achica con su largo para que entre en la barra --}}
    @php($largo = mb_strlen($titulo))
    <div class="titulo">
        <div style="font-size: {{ $largo <= 34 ? 20 : ($largo <= 46 ? 15.5 : ($largo <= 56 ? 12.5 : 11.5)) }}pt">{{ $titulo }}</div>
    </div>

    <table class="datos">
        <tr>
            @foreach (['FECHA:' => $fecha, 'HORA:' => $hora, 'SORTEO N.º:' => $numero] as $rotulo => $dato)
                @if ($dato !== null)
                    <td class="rotulo{{ $loop->first ? '' : ' separado' }}">{{ $rotulo }}</td>
                    <td class="casillero"><div>{{ $dato }}</div></td>
                @endif
            @endforeach
        </tr>
    </table>

    @php($amplia = collect($secciones)->flatMap(fn (array $seccion): array => $seccion['zonas'])->sum(fn (array $zona): int => count($zona['ganadores'])) <= 8)

    {{-- Los encabezados, con el título de la parte en el extracto final, se repiten en cada página --}}
    @foreach ($secciones as $seccion)
        <table class="ganadores{{ $amplia ? ' amplia' : '' }}">
            <thead>
                @if ($seccion['titulo'])
                    <tr>
                        <th class="parte" colspan="7">{{ $seccion['titulo'] }}{{ $seccion['numero'] !== null ? " - SORTEO N.º {$seccion['numero']}" : '' }}</th>
                    </tr>
                @endif
                <tr>
                    <th class="ticket">ID TICKET GANADOR</th>
                    <th class="zona">ZONA</th>
                    <th class="agencia">AG.</th>
                    <th class="subagencia">SUBAG.</th>
                    <th class="localidad">LOCALIDAD</th>
                    <th class="venta">FECHA Y HORA DE VENTA</th>
                    <th class="premio">PREMIO</th>
                </tr>
            </thead>
            <tbody>
                @foreach (collect($seccion['zonas'])->flatMap(fn (array $zona): array => array_map(fn (array $ganador): array => [...$ganador, 'zona' => $zona['zona']], $zona['ganadores'])) as $ganador)
                    <tr class="{{ $loop->first ? 'primera' : '' }}">
                        <td class="ticket">{{ $ganador['ticket'] }}</td>
                        <td class="zona">{{ $ganador['zona'] }}</td>
                        <td class="agencia">{{ $ganador['agencia'] }}</td>
                        <td class="subagencia">{{ $ganador['subagencia'] }}</td>
                        <td class="localidad">{{ $ganador['localidad'] }}</td>
                        <td class="venta">{{ $ganador['venta'] }}</td>
                        <td class="premio">{{ $ganador['premio'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <div class="firmas">
        <table>
            <tr>
                @foreach ($firmantes as $firmante)
                    <td class="firmante">
                        <div class="linea"></div>
                        @if ($firmante['nombre'] !== '')
                            <div>{{ $firmante['nombre'] }}</div>
                        @endif
                        <div>{{ $firmante['cargo'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    </div>
</body>
</html>
