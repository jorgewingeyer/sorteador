<?php

namespace App\Http\Resources\Premios;

use App\Models\PremioInstancia;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PremioResource extends JsonResource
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
            'descripcion' => $this->descripcion,
            'sorteos' => $this->whenLoaded('instancias', fn () => $this->instancias->map(fn (PremioInstancia $asignacion): array => [
                'id' => $asignacion->id,
                'sorteo_id' => $asignacion->instanciaSorteo->sorteo_id,
                'nombre' => $asignacion->instanciaSorteo->sorteo->nombre,
                'instancia_id' => $asignacion->instancia_sorteo_id,
                'instancia' => $asignacion->instanciaSorteo->nombre,
                'posicion' => $asignacion->posicion,
            ])->values()),
            'created_at' => $this->created_at instanceof Carbon ? $this->created_at->toIso8601String() : null,
            'updated_at' => $this->updated_at instanceof Carbon ? $this->updated_at->toIso8601String() : null,
        ];
    }
}
