<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * Los mismos valores por defecto que la base, para que una cuenta recién creada los tenga sin releerla.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'es_administrador' => false,
        'debe_cambiar_contrasena' => false,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'es_administrador' => 'boolean',
            'debe_cambiar_contrasena' => 'boolean',
            'desactivada_en' => 'datetime',
        ];
    }

    /**
     * Una cuenta desactivada no puede ingresar; se conserva porque ganadores, entregas y registros
     * guardan quién hizo cada cosa.
     */
    public function estaDesactivada(): bool
    {
        return $this->desactivada_en !== null;
    }
}
