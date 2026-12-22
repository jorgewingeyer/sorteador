{{-- Filas de ganadores de una zona; con abreZona, la primera lleva la línea que separa la zona de la anterior --}}
@foreach ($ganadores as $ganador)
    @php($clase = $abreZona && $loop->first ? ' abre-zona' : '')
    <tr>
        <td class="ticket{{ $clase }}">{{ $ganador['ticket'] }}</td>
        <td class="zona{{ $clase }}">{{ $zona }}</td>
        <td class="agencia{{ $clase }}">{{ $ganador['agencia'] }}</td>
        <td class="subagencia{{ $clase }}">{{ $ganador['subagencia'] }}</td>
        <td class="localidad{{ $clase }}">{{ $ganador['localidad'] }}</td>
        <td class="premio{{ $clase }}">{{ $ganador['premio'] }}</td>
    </tr>
@endforeach
