<?php

namespace App\Publicaciones;

use App\Amistades\ErrorDeRegla;
use App\Asistente\Servicio\Claves;
use App\Models\Publicacion;
use App\Support\HoraArgentina;
use App\Support\Panel\FiltrosDeTexto;
use Illuminate\Support\Carbon;

/**
 * Forma y formato de los campos (contrato publicaciones.md, sección 5). No toca la base. Se ignora todo campo
 * que no figure acá. Orden del primer error: clave o versión, tipo, título, texto, fecha, torneo, datos personales.
 */
final class ValidadorPublicacion
{
    /**
     * @param  array<string, mixed>  $post
     * @param  string|null  $tipoGuardado  null al crear; el tipo de la fila al editar (el tipo y el torneo no se editan)
     * @return array{clave: ?string, version_base: ?int, tipo: string, titulo: string, texto: string, fecha: ?Carbon, torneo: ?string}
     *
     * @throws ErrorDeRegla con http 302
     */
    public static function validar(array $post, ?string $tipoGuardado): array
    {
        $creando = $tipoGuardado === null;
        $clave = null;
        $versionBase = null;

        if ($creando) {
            $clave = $post['clave_envio'] ?? null;
            if (! Claves::esUuidV4($clave)) {
                throw ErrorDeRegla::campo('clave_invalida', MensajesPublicaciones::CLAVE_INVALIDA);
            }
            $clave = strtolower($clave);

            $tipo = $post['tipo'] ?? null;
            if (! is_string($tipo) || ! in_array($tipo, Publicacion::TIPOS, true)) {
                throw ErrorDeRegla::campo('tipo_invalido', MensajesPublicaciones::TIPO_INVALIDO);
            }
        } else {
            $version = $post['version_base'] ?? null;
            if (! is_string($version) || preg_match('/\A[1-9][0-9]{0,8}\z/', $version) !== 1) {
                throw ErrorDeRegla::campo('version_invalida', MensajesPublicaciones::VERSION_INVALIDA);
            }
            $versionBase = (int) $version;
            $tipo = $tipoGuardado;
        }

        $titulo = self::titulo($post['titulo'] ?? null);
        if ($titulo === null) {
            throw ErrorDeRegla::campo('titulo_invalido', MensajesPublicaciones::TITULO_INVALIDO);
        }

        $texto = self::texto($post['texto'] ?? null);
        if ($texto === null) {
            throw ErrorDeRegla::campo('texto_invalido', MensajesPublicaciones::TEXTO_INVALIDO);
        }

        $fecha = null;
        if ($tipo === Publicacion::TIPO_EVENTO) {
            $fecha = self::fecha($post['fecha_evento'] ?? null);
            if ($fecha === null) {
                throw ErrorDeRegla::campo('fecha_invalida', MensajesPublicaciones::FECHA_INVALIDA);
            }
        }

        $torneo = null;
        if ($creando && $tipo === Publicacion::TIPO_AVISO) {
            $torneo = $post['torneo'] ?? null;
            if (! is_string($torneo) || preg_match('/\A[a-z0-9-]{1,60}\z/', $torneo) !== 1) {
                throw ErrorDeRegla::campo('torneo_invalido', MensajesPublicaciones::TORNEO_FORMATO);
            }
        }

        // Solo la categoría datos_personales: estos textos no llegan nunca a la IA.
        if (FiltrosDeTexto::tieneDatosPersonales($titulo) || FiltrosDeTexto::tieneDatosPersonales($texto)) {
            throw ErrorDeRegla::campo('publicacion_con_datos_personales', MensajesPublicaciones::DATOS_PERSONALES);
        }

        return [
            'clave' => $clave,
            'version_base' => $versionBase,
            'tipo' => $tipo,
            'titulo' => $titulo,
            'texto' => $texto,
            'fecha' => $fecha,
            'torneo' => $torneo,
        ];
    }

    /** Una sola línea de 3 a 100 caracteres, sin caracteres de control. */
    private static function titulo(mixed $valor): ?string
    {
        if (! is_string($valor) || ! mb_check_encoding($valor, 'UTF-8')) {
            return null;
        }

        $titulo = preg_replace('/[\r\n\t ]+/', ' ', mb_trim($valor));
        if ($titulo === null || preg_match('/\p{Cc}/u', $titulo) === 1) {
            return null;
        }

        $largo = mb_strlen($titulo);

        return $largo >= 3 && $largo <= 100 ? $titulo : null;
    }

    /** Texto plano de 10 a 2.000 caracteres; saltos de línea permitidos (\r\n pasa a \n; más de 2 seguidos, a 2). */
    private static function texto(mixed $valor): ?string
    {
        if (! is_string($valor) || ! mb_check_encoding($valor, 'UTF-8')) {
            return null;
        }

        $texto = str_replace("\r\n", "\n", mb_trim($valor));
        // Cualquier otro carácter de control (incluidos \r sueltos y tabulaciones) se rechaza.
        if (preg_match('/(?!\n)\p{Cc}/u', $texto) === 1) {
            return null;
        }
        $texto = preg_replace('/\n{3,}/', "\n\n", $texto);
        if ($texto === null) {
            return null;
        }

        $largo = mb_strlen($texto);

        return $largo >= 10 && $largo <= 2000 ? $texto : null;
    }

    /** `AAAA-MM-DDTHH:MM` en hora de Argentina; hasta 365 días atrás y hasta 730 días adelante. */
    private static function fecha(mixed $valor): ?Carbon
    {
        $instante = HoraArgentina::interpretar($valor);
        if ($instante === null) {
            return null;
        }

        $ahora = Carbon::now();

        return $instante->greaterThanOrEqualTo($ahora->copy()->subDays(365)) && $instante->lessThanOrEqualTo($ahora->copy()->addDays(730))
            ? $instante
            : null;
    }
}
