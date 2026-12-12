<?php

namespace App\Models;

use Database\Factories\ReglamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Una versión publicada no se edita (la base lo impide). torneo_id y vigente se asignan
// de forma explícita, nunca en bloque.
#[Fillable(['version', 'palabras'])]
class Reglamento extends Model
{
    /** @use HasFactory<ReglamentoFactory> */
    use HasFactory;

    // La fecha de publicación la pone la base; no hay columnas created_at ni updated_at.
    public $timestamps = false;

    protected $table = 'reglamentos';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'vigente' => 'boolean',
            'palabras' => 'integer',
            'publicado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Torneo, $this>
     */
    public function torneo(): BelongsTo
    {
        return $this->belongsTo(Torneo::class);
    }

    /**
     * Cuentas que abrieron esta versión (D-120).
     *
     * @return HasMany<ReglamentoLectura, $this>
     */
    public function lecturas(): HasMany
    {
        return $this->hasMany(ReglamentoLectura::class);
    }

    /**
     * Artículos en orden por número.
     *
     * @return HasMany<Articulo, $this>
     */
    public function articulos(): HasMany
    {
        return $this->hasMany(Articulo::class)->orderBy('numero');
    }
}
