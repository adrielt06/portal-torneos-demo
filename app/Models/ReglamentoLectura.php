<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Marca "esta cuenta abrió esta versión del reglamento" (D-120). Solo guarda (usuario, versión):
// sin fecha, IP ni contador. Clave primaria compuesta, que Eloquent no maneja: se inserta con
// DB::table('reglamento_lecturas')->insertOrIgnore([...]) (ON CONFLICT DO NOTHING). Nada es asignable en bloque.
class ReglamentoLectura extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'reglamento_lecturas';

    protected $primaryKey = null;

    protected $guarded = ['*'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Reglamento, $this>
     */
    public function reglamento(): BelongsTo
    {
        return $this->belongsTo(Reglamento::class);
    }
}
