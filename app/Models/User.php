<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

// Solo estos campos se asignan en bloque. rol, versión de reglas, confirmaciones
// de edad y apodo_cambiado_en se asignan de forma explícita, nunca desde un pedido.
#[Fillable(['apodo', 'correo', 'password'])]
// codigo_amigo (D-096) solo lo ve su dueño: queda fuera de cualquier serialización a arreglo o JSON
// y no es asignable en bloque (lo genera la aplicación al primer uso).
#[Hidden(['password', 'codigo_amigo'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Solicitudes de amistad que esta cuenta envió (cualquier estado).
     *
     * @return HasMany<Amistad, $this>
     */
    public function amistadesEnviadas(): HasMany
    {
        return $this->hasMany(Amistad::class, 'solicitante_id');
    }

    /**
     * Solicitudes de amistad que esta cuenta recibió (cualquier estado).
     *
     * @return HasMany<Amistad, $this>
     */
    public function amistadesRecibidas(): HasMany
    {
        return $this->hasMany(Amistad::class, 'destinatario_id');
    }

    /**
     * Bloqueos que esta cuenta hizo.
     *
     * @return HasMany<Bloqueo, $this>
     */
    public function bloqueosHechos(): HasMany
    {
        return $this->hasMany(Bloqueo::class, 'bloqueador_id');
    }

    /**
     * Bloqueos que otras cuentas le hicieron a esta.
     *
     * @return HasMany<Bloqueo, $this>
     */
    public function bloqueosRecibidos(): HasMany
    {
        return $this->hasMany(Bloqueo::class, 'bloqueado_id');
    }

    /**
     * Inscripciones de equipos que esta cuenta encabeza como capitán.
     *
     * @return HasMany<Inscripcion, $this>
     */
    public function inscripcionesComoCapitan(): HasMany
    {
        return $this->hasMany(Inscripcion::class, 'capitan_id');
    }

    /**
     * Lugares que esta cuenta ocupa en equipos (capitán, titular o suplente).
     *
     * @return HasMany<Integrante, $this>
     */
    public function integraciones(): HasMany
    {
        return $this->hasMany(Integrante::class, 'cuenta_id');
    }

    /**
     * No hay "recordarme": sin columna de token, el guardia no debe leerla ni renovarla.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'mayor_de_18_confirmado_en' => 'datetime',
            'reglas_uso_aceptadas_en' => 'datetime',
            // Último cambio de apodo; nulo si nunca se cambió. No es asignable en bloque.
            'apodo_cambiado_en' => 'datetime',
        ];
    }
}
