<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una cuenta en la sección Cuentas del administrador. Sin contraseña ni datos de la verificación en dos pasos.
 *
 * @mixin User
 */
class CuentaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->name,
            'correo' => $this->email,
            'es_administrador' => $this->es_administrador,
            'debe_cambiar_contrasena' => $this->debe_cambiar_contrasena,
            'desactivada_en' => $this->desactivada_en?->format('d/m/Y H:i'),
            'dos_pasos' => $this->two_factor_confirmed_at !== null,
            'creada_en' => $this->created_at?->format('d/m/Y'),
        ];
    }
}
