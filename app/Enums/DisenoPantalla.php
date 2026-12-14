<?php

namespace App\Enums;

/**
 * Diseños de la pantalla pública del sorteo. Solo cambian la presentación.
 */
enum DisenoPantalla: string
{
    case Clasico = 'clasico';
    case Urna = 'urna';
    case Bolillero = 'bolillero';
    case MaquinaDeAire = 'maquina-de-aire';
    case NavidadRegalo = 'navidad-regalo';
    case NavidadEsferas = 'navidad-esferas';
    case NavidadLuces = 'navidad-luces';
    case AnioNuevo = 'anio-nuevo';

    public function label(): string
    {
        return match ($this) {
            self::Clasico => 'Clásico',
            self::Urna => 'Urna de sorteo',
            self::Bolillero => 'Bolillero clásico',
            self::MaquinaDeAire => 'Máquina de aire',
            self::NavidadRegalo => 'Navidad · Regalo sorpresa',
            self::NavidadEsferas => 'Navidad · Esferas del árbol',
            self::NavidadLuces => 'Navidad · Árbol de luces',
            self::AnioNuevo => 'Año Nuevo · Reloj y fuegos artificiales',
        };
    }

    /**
     * Lista para los selectores del panel.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function opciones(): array
    {
        return array_map(
            fn (self $diseno): array => ['value' => $diseno->value, 'label' => $diseno->label()],
            self::cases(),
        );
    }
}
