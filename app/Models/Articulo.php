<?php

namespace App\Models;

use Database\Factories\ArticuloFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// El texto es plano y se muestra siempre escapado. La base no deja modificar ni borrar artículos.
#[Fillable(['numero', 'titulo', 'texto'])]
class Articulo extends Model
{
    /** @use HasFactory<ArticuloFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'articulos';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Reglamento, $this>
     */
    public function reglamento(): BelongsTo
    {
        return $this->belongsTo(Reglamento::class);
    }
}
