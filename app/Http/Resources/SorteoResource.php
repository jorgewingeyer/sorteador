<?php

namespace App\Http\Resources;

use App\Actions\Sorteo\ResumenSorteo;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SorteoResource
 *
 * Formats sorteos for frontend consumption.
 */
class SorteoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'modalidad' => $this->modalidad?->value,
            'diseno' => $this->diseno?->value,
            'diseno_extracto' => $this->diseno_extracto?->value,
            'firmante_1_nombre' => $this->firmante_1_nombre,
            'firmante_1_cargo' => $this->firmante_1_cargo,
            'firmante_2_nombre' => $this->firmante_2_nombre,
            'firmante_2_cargo' => $this->firmante_2_cargo,
            'instancias_por_sorteo' => $this->instancias_por_sorteo,
            'is_active' => (bool) $this->is_active,
            'is_hidden' => $this->hidden_at !== null,
            'created_at' => optional($this->created_at)->toISOString(),
            'resumen' => $this->when(
                $this->resource->relationLoaded('instancias') && $this->resource->relationLoaded('ultimoImport'),
                fn (): array => ResumenSorteo::execute($this->resource)
            ),
            // Remove 'premios' if prizes are now on instances, or keep it if we want to show all prizes across all instances?
            // The plan says prizes are on instances. But maybe we want to show them?
            // For now, let's remove it to avoid errors if the relation doesn't exist.
            'instancias' => $this->whenLoaded('instancias', function () {
                return InstanciaSorteoResource::collection($this->instancias)->resolve();
            }),
        ];
    }
}
