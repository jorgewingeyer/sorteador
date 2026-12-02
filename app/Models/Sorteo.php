<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Sorteo extends Model
{
    protected $fillable =
        [
            'nombre',
            'descripcion',
            'is_active',
            'instancias_por_sorteo',
            'hidden_at'];

    protected $casts = [
        'is_active' => 'boolean',
        'hidden_at' => 'datetime',
    ];

    public function instancias(): HasMany
    {
        return $this->hasMany(InstanciaSorteo::class);
    }

    public function inscriptos(): HasMany
    {
        return $this->hasMany(Inscripto::class);
    }

    public function ganadores(): HasManyThrough
    {
        return $this->hasManyThrough(Ganador::class, InstanciaSorteo::class);
    }
}
