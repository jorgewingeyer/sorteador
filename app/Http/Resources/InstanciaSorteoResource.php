<?php

namespace App\Http\Resources;

use App\Http\Resources\Premios\PremioInstanciaResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstanciaSorteoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'fecha_ejecucion' => $this->fecha_ejecucion ? $this->fecha_ejecucion->format('d/m/Y H:i') : null,
            'fecha_ejecucion_input' => $this->fecha_ejecucion?->format('Y-m-d\TH:i'),
            'estado' => $this->estado,
            'tipo' => $this->tipo?->value,
            'fecha_venta' => $this->fecha_venta?->format('Y-m-d'),
            'fecha_venta_texto' => $this->fecha_venta?->format('d/m/Y'),
            'lista_error' => $this->lista_error,
            'sorteo_id' => $this->sorteo_id,
            'created_at' => $this->created_at->format('d/m/Y H:i'),
            'premios' => PremioInstanciaResource::collection($this->whenLoaded('premiosInstancia')),
        ];
    }
}
