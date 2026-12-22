<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $titulo }}</title>
    <style>
        @page {
            margin: 28px 40px 70px 40px;
        }
        body {
            font-family: Helvetica, Arial, sans-serif;
            color: #111;
            font-size: 11.5px;
            margin: 0;
        }
        .logos {
            width: 100%;
            border-collapse: collapse;
        }
        .logos td {
            vertical-align: middle;
            padding: 0;
        }
        .logo-izquierda { height: 62px; }
        .logo-centro { height: 84px; }
        .logo-derecha { height: 58px; }
        .dia {
            text-align: center;
            font-size: 21px;
            margin: 14px 0 8px;
        }
        .dia span + span {
            margin-left: 36px;
        }
        .barra {
            background: #e8a93c;
            border-radius: 10px;
            text-align: center;
            font-size: 17px;
            color: #2b1a0e;
            padding: 5px 10px;
            margin-bottom: 4px;
        }
        .ganadores {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .ganadores th {
            padding: 0 4px 3px;
            font-weight: normal;
        }
        .ganadores th span {
            display: block;
            background: #82341a;
            color: #fff;
            border-radius: 9px;
            font-size: 10.5px;
            padding: 2px 0;
            text-align: center;
        }
        .ganadores td {
            padding: 2px 4px;
        }
        .grupo {
            page-break-inside: avoid;
        }
        .parte + .parte {
            margin-top: 14px;
        }
        .seccion {
            background: #f4dcae;
            border-radius: 7px;
            text-align: center;
            font-size: 13px;
            color: #2b1a0e;
            padding: 3px 0;
            margin: 0 4px 4px;
        }
        .ganadores td.abre-zona {
            border-top: 1.5px solid #82341a;
            padding-top: 4px;
        }
        .ticket { width: 23%; }
        .zona { width: 7%; text-align: center; }
        .agencia { width: 8%; text-align: center; }
        .subagencia { width: 9%; text-align: center; }
        .localidad { width: 24%; text-align: center; }
        .premio { width: 29%; text-align: right; }
        /* Las firmas van al final de la última página, justo encima de la leyenda. El espacio en blanco, que
           sigue a los ganadores, les reserva el lugar: si no entra en la página, pasa con las firmas a una nueva */
        .firmas-espacio {
            height: 130px;
            page-break-inside: avoid;
        }
        .firmas {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 64px;
        }
        .firmas table {
            width: 100%;
            border-collapse: collapse;
        }
        .firmas td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 12px;
            line-height: 1.25;
        }
        .firmas .linea {
            width: 70%;
            margin: 0 auto 4px;
            border-top: 1px solid #111;
        }
        .pie {
            position: fixed;
            bottom: -26px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 8.5pt;
        }
    </style>
</head>
<body>
    <div class="pie">
        EL JUEGO COMPULSIVO ES PERJUDICIAL PARA LA SALUD Y PRODUCE ADICCIÓN. LEY N.º 1647-C
    </div>

    <table class="logos">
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

    @if ($dia || $fecha)
        <div class="dia">
            @if ($dia)<span>{{ $dia }}</span>@endif
            @if ($fecha)<span>{{ $fecha }}</span>@endif
        </div>
    @endif

    <div class="barra">{{ $titulo }}</div>

    {{-- Los ganadores van ordenados por zona, con una línea al empezar cada una. Cada zona se imprime con al menos sus primeros ganadores en la misma página; el título de la parte y los encabezados, con su primera zona --}}
    @foreach ($secciones as $seccion)
        <div class="parte">
            @foreach ($seccion['zonas'] as $zona)
                <div class="grupo">
                    @if ($loop->first)
                        @if ($seccion['titulo'])
                            <div class="seccion">{{ $seccion['titulo'] }}</div>
                        @endif
                        <table class="ganadores">
                            <tr>
                                <th class="ticket"><span>ID TICKET GANADOR</span></th>
                                <th class="zona"><span>ZONA</span></th>
                                <th class="agencia"><span>AG.</span></th>
                                <th class="subagencia"><span>SUBAG.</span></th>
                                <th class="localidad"><span>LOCALIDAD</span></th>
                                <th class="premio"><span>PREMIO</span></th>
                            </tr>
                        </table>
                    @endif
                    <table class="ganadores">
                        @include('pdf.partials.ganadores-poceada', ['zona' => $zona['zona'], 'ganadores' => array_slice($zona['ganadores'], 0, 3), 'abreZona' => true])
                    </table>
                </div>
                @if (count($zona['ganadores']) > 3)
                    <table class="ganadores">
                        @include('pdf.partials.ganadores-poceada', ['zona' => $zona['zona'], 'ganadores' => array_slice($zona['ganadores'], 3), 'abreZona' => false])
                    </table>
                @endif
            @endforeach
        </div>
    @endforeach

    <div class="firmas-espacio"></div>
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
