<?php

namespace App\Http\Resources\Premios;

use App\Models\PremioInstancia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Premio asignado a una instancia, con su posición y cantidad.
 *
 * @mixin PremioInstancia
 */
class PremioInstanciaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new PremioResource($this->premio))->resolve($request),
            'posicion' => $this->posicion,
            'cantidad' => $this->cantidad,
        ];
    }
}
