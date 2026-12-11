<?php

namespace App\Enums;

/**
 * Diseños de la pantalla pública del sorteo. Solo cambian la presentación.
 */
enum DisenoPantalla: string
{
    case Clasico = 'clasico';
    case NavidadRegalo = 'navidad-regalo';
    case NavidadEsferas = 'navidad-esferas';
    case NavidadLuces = 'navidad-luces';

    public function label(): string
    {
        return match ($this) {
            self::Clasico => 'Clásico',
            self::NavidadRegalo => 'Navidad · Regalo sorpresa',
            self::NavidadEsferas => 'Navidad · Esferas del árbol',
            self::NavidadLuces => 'Navidad · Árbol de luces',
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
