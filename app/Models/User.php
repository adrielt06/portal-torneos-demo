<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

// Solo estos campos se asignan en bloque. rol, versión de reglas y confirmaciones
// de edad se asignan de forma explícita, nunca desde un pedido.
#[Fillable(['apodo', 'correo', 'password'])]
#[Hidden(['password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:sP';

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
        ];
    }
}
