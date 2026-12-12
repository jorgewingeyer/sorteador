<?php

namespace App\Models;

use App\Enums\DisenoPantalla;
use App\Enums\ModalidadSorteo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sorteo extends Model
{
    protected $fillable =
        [
            'nombre',
            'descripcion',
            'is_active',
            'instancias_por_sorteo',
            'hidden_at',
            'diseno',
            'modalidad'];

    protected $casts = [
        'is_active' => 'boolean',
        'hidden_at' => 'datetime',
        'diseno' => DisenoPantalla::class,
        'modalidad' => ModalidadSorteo::class,
    ];

    public function instancias(): HasMany
    {
        return $this->hasMany(InstanciaSorteo::class);
    }

    public function inscriptos(): HasMany
    {
        return $this->hasMany(Inscripto::class);
    }

    public function ultimoImport(): HasOne
    {
        return $this->hasOne(ImportLog::class)->latestOfMany();
    }

    public function importaciones(): HasMany
    {
        return $this->hasMany(ImportLog::class);
    }

    public function esPoceada(): bool
    {
        return $this->modalidad === ModalidadSorteo::Poceada;
    }

    public function ganadores(): HasManyThrough
    {
        return $this->hasManyThrough(Ganador::class, InstanciaSorteo::class);
    }
}
