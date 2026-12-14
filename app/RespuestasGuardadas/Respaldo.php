<?php

namespace App\RespuestasGuardadas;

use App\Asistente\Consulta\ClienteAsistente;
use App\Models\Reglamento;
use App\Models\RespuestaGuardada;
use App\Models\Torneo;
use App\Support\HoraArgentina;

/**
 * Lectura de las respuestas guardadas (contrato asistente-proteccion.md, sección 4).
 *
 * Solo lee la base: no llama a la IA, no cuenta en ningún tope, no crea filas de consultas y no
 * registra cuál se mostró. Vigentes = reglamento vigente del torneo y modelo igual al del código
 * (ClienteAsistente::MODELO). Hasta 3. El texto de cada artículo citado sale de la base.
 */
final class Respaldo
{
    /** Máximo por reglamento (4.2). */
    public const MAXIMO = 3;

    /**
     * Por el slug que llegó en un pedido sin validar: slug con forma inválida o torneo inexistente
     * dan una lista vacía.
     *
     * @return list<array<string, mixed>>
     */
    public static function paraSlug(mixed $slug): array
    {
        if (! is_string($slug) || preg_match('/\A[a-z0-9-]{1,60}\z/', $slug) !== 1) {
            return [];
        }

        $torneo = Torneo::query()->where('slug', $slug)->first();

        return $torneo === null ? [] : self::paraTorneo($torneo);
    }

    /**
     * Forma de 4.3: `pregunta`, `respuesta`, `generada_en` (AAAA-MM-DD, día de Argentina), `modelo`,
     * `reglamento_version`, `torneo` (slug) y `citas` (orden por número de artículo; cada una con
     * `torneo`, `reglamento_version`, `articulo`, `titulo`, `texto_literal` y `enlace`).
     *
     * @return list<array<string, mixed>>
     */
    public static function paraTorneo(Torneo $torneo): array
    {
        $reglamento = Reglamento::query()
            ->where('torneo_id', $torneo->getKey())
            ->where('vigente', true)
            ->with('articulos')
            ->first();

        if ($reglamento === null) {
            return [];
        }

        $slug = (string) $torneo->slug;
        $version = (int) $reglamento->version;
        $porNumero = [];
        foreach ($reglamento->articulos as $articulo) {
            $porNumero[(int) $articulo->numero] = $articulo;
        }

        $filas = RespuestaGuardada::query()
            ->where('reglamento_id', $reglamento->getKey())
            ->where('modelo', ClienteAsistente::MODELO)
            ->orderBy('orden')
            ->limit(self::MAXIMO)
            ->get();

        $lista = [];
        foreach ($filas as $fila) {
            $numeros = array_values(array_unique(array_map('intval', (array) $fila->articulos)));
            sort($numeros);

            $citas = [];
            foreach ($numeros as $numero) {
                if (! isset($porNumero[$numero])) {
                    continue;
                }
                $citas[] = [
                    'torneo' => $slug,
                    'reglamento_version' => $version,
                    'articulo' => $numero,
                    'titulo' => (string) $porNumero[$numero]->titulo,
                    'texto_literal' => (string) $porNumero[$numero]->texto,
                    'enlace' => '/torneos/'.$slug.'/reglamento/'.$version.'#articulo-'.$numero,
                ];
            }

            $lista[] = [
                'pregunta' => (string) $fila->pregunta,
                'respuesta' => (string) $fila->respuesta,
                'generada_en' => HoraArgentina::dia($fila->generada_en),
                'modelo' => (string) $fila->modelo,
                'reglamento_version' => $version,
                'torneo' => $slug,
                'citas' => $citas,
            ];
        }

        return $lista;
    }
}
