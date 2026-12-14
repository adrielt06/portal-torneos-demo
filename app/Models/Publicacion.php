<?php

namespace App\Models;

use Database\Factories\PublicacionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nada es asignable en bloque: tipo, torneo, oculta_en, versión, clave de envío, autor y fechas
// se asignan de a una en la aplicación, nunca desde un pedido. Las reglas viven en el backend;
// la base solo guarda las restricciones duras (contrato publicaciones, 3.1).
class Publicacion extends Model
{
    /** @use HasFactory<PublicacionFactory> */
    use HasFactory;

    public const TIPO_NOTICIA = 'noticia';

    public const TIPO_EVENTO = 'evento';

    public const TIPO_AVISO = 'aviso';

    public const TIPOS = ['noticia', 'evento', 'aviso'];

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $table = 'publicaciones';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_evento' => 'datetime',
            'oculta_en' => 'datetime',
            'version' => 'integer',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /**
     * Torneo del aviso (nulo en noticias y eventos).
     *
     * @return BelongsTo<Torneo, $this>
     */
    public function torneo(): BelongsTo
    {
        return $this->belongsTo(Torneo::class);
    }

    /**
     * Cuenta administradora que la creó (constancia interna; nunca se muestra).
     *
     * @return BelongsTo<User, $this>
     */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Noticias visibles, de la más nueva a la más vieja. Repite el filtro de publicaciones_noticias_idx.
     *
     * @param  Builder<Publicacion>  $consulta
     */
    public function scopeNoticiasVisibles(Builder $consulta): void
    {
        $consulta->where('publicaciones.tipo', self::TIPO_NOTICIA)
            ->whereNull('publicaciones.oculta_en')
            ->orderByDesc('publicaciones.creado_en')
            ->orderByDesc('publicaciones.id');
    }

    /**
     * Eventos visibles por fecha. Repite el filtro de publicaciones_eventos_idx.
     *
     * @param  Builder<Publicacion>  $consulta
     */
    public function scopeEventosVisibles(Builder $consulta): void
    {
        $consulta->where('publicaciones.tipo', self::TIPO_EVENTO)
            ->whereNull('publicaciones.oculta_en');
    }

    /**
     * Avisos visibles de un torneo, del más nuevo al más viejo. Repite el filtro de publicaciones_avisos_idx.
     *
     * @param  Builder<Publicacion>  $consulta
     */
    public function scopeAvisosVisiblesDelTorneo(Builder $consulta, int $torneoId): void
    {
        $consulta->where('publicaciones.tipo', self::TIPO_AVISO)
            ->whereNull('publicaciones.oculta_en')
            ->where('publicaciones.torneo_id', $torneoId)
            ->orderByDesc('publicaciones.creado_en')
            ->orderByDesc('publicaciones.id');
    }
}
