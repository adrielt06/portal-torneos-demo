<?php

namespace App\Support\Panel;

use App\Amistades\ErrorDeRegla;
use App\Asistente\Servicio\Claves;
use Illuminate\Support\Carbon;
use Normalizer;

/**
 * Forma y formato de los campos del panel (contrato panel-administrador.md, 4.1, 4.2 y 6.2).
 * No toca la base. Cualquier campo que no figure acá se ignora. El primer error que falla es el que se informa.
 */
final class ValidadorTorneo
{
    private const CONJUNTO = '/\A[\p{L}\p{N} _.\-:()]{%d,%d}\z/u';

    /**
     * @param  array<string, mixed>  $post
     * @return array{clave: ?string, nombre: string, slug: string, disciplina: string, descripcion: string, fecha_inicio: string, titulares: int, suplente: bool, cupo: ?int, cierre: ?int}
     *
     * @throws ErrorDeRegla con http 302 (el controlador redirige de vuelta)
     */
    public static function validar(array $post, bool $creando): array
    {
        $clave = null;
        if ($creando) {
            $clave = $post['clave_envio'] ?? null;
            if (! Claves::esUuidV4($clave)) {
                throw ErrorDeRegla::campo('clave_invalida', MensajesPanel::CLAVE_INVALIDA);
            }
            $clave = strtolower($clave);
        }

        $nombre = self::texto($post['nombre'] ?? null);
        $slug = $nombre === null ? '' : self::slug($nombre);
        if ($nombre === null || preg_match(sprintf(self::CONJUNTO, 3, 80), $nombre) !== 1 || $slug === '') {
            throw ErrorDeRegla::campo('nombre_invalido', MensajesPanel::NOMBRE_INVALIDO);
        }

        // El nombre llega a la IA (como "Torneo: ..."): mismos filtros que el reglamento, siempre activos.
        $filtros = FiltrosDeTexto::evaluar($nombre);
        if ($filtros['instrucciones']) {
            throw ErrorDeRegla::campo('nombre_instrucciones', MensajesPanel::NOMBRE_INSTRUCCIONES);
        }
        if ($filtros['datos_personales']) {
            throw ErrorDeRegla::campo('nombre_datos_personales', MensajesPanel::NOMBRE_DATOS);
        }

        $disciplina = self::texto($post['disciplina'] ?? null);
        if ($disciplina === null || preg_match(sprintf(self::CONJUNTO, 3, 60), $disciplina) !== 1) {
            throw ErrorDeRegla::campo('disciplina_invalida', MensajesPanel::DISCIPLINA_INVALIDA);
        }

        $descripcion = self::texto($post['descripcion'] ?? null);
        if ($descripcion === null || preg_match('/\A[^\p{Cc}]{10,300}\z/u', $descripcion) !== 1) {
            throw ErrorDeRegla::campo('descripcion_invalida', MensajesPanel::DESCRIPCION_INVALIDA);
        }

        $fecha = self::fecha($post['fecha_inicio'] ?? null);
        if ($fecha === null) {
            throw ErrorDeRegla::campo('fecha_invalida', MensajesPanel::FECHA_INVALIDA);
        }

        $titulares = $post['titulares_por_equipo'] ?? null;
        if (! is_string($titulares) || preg_match('/\A(?:[1-9]|10)\z/', $titulares) !== 1) {
            throw ErrorDeRegla::campo('titulares_invalido', MensajesPanel::TITULARES_INVALIDO);
        }
        $titulares = (int) $titulares;

        // Casilla: "1" o ausente. Cualquier otro valor equivale a ausente.
        $suplente = ($post['permite_suplente'] ?? null) === '1';
        if ($suplente && $titulares === 1) {
            throw ErrorDeRegla::campo('suplente_no_permitido', MensajesPanel::SUPLENTE_NO_PERMITIDO);
        }

        $cupo = $post['cupo_equipos'] ?? null;
        if ($cupo !== null) {
            if (! is_string($cupo) || preg_match('/\A[1-9][0-9]{0,2}\z/', $cupo) !== 1 || (int) $cupo > 256) {
                throw ErrorDeRegla::campo('cupo_invalido', MensajesPanel::CUPO_INVALIDO);
            }
            $cupo = (int) $cupo;
        }

        $cierre = $post['cierre_inscripcion'] ?? null;
        if ($cierre !== null) {
            $cierre = self::cierre($cierre);
            if ($cierre === null || ($creando && $cierre <= Carbon::now()->getTimestamp())) {
                throw ErrorDeRegla::campo('cierre_invalido', MensajesPanel::CIERRE_INVALIDO);
            }
            $inicio = Carbon::createFromFormat('!Y-m-d', $fecha, 'UTC')->getTimestamp();
            if ($cierre > $inicio) {
                throw ErrorDeRegla::campo('cierre_posterior_al_inicio', MensajesPanel::CIERRE_POSTERIOR);
            }
        }

        return [
            'clave' => $clave,
            'nombre' => $nombre,
            'slug' => $slug,
            'disciplina' => $disciplina,
            'descripcion' => $descripcion,
            'fecha_inicio' => $fecha,
            'titulares' => $titulares,
            'suplente' => $suplente,
            'cupo' => $cupo,
            'cierre' => $cierre,
        ];
    }

    /**
     * Motivo de cancelación o descalificación (4.2 y RN-PA-10). Una sola línea de 10 a 300 caracteres,
     * sin datos personales evidentes. Devuelve null solo si es opcional y viene vacío.
     *
     * @throws ErrorDeRegla con http 302
     */
    public static function motivo(mixed $crudo, bool $opcional, string $mensajeInvalido): ?string
    {
        $motivo = null;
        if (is_string($crudo)) {
            // Saltos de línea y tabulaciones pasan a un espacio; los espacios repetidos se reducen a uno.
            $motivo = preg_replace('/[\r\n\t ]+/', ' ', mb_trim($crudo));
        }

        if ($motivo === null || $motivo === '') {
            if ($opcional && ($crudo === null || (is_string($crudo) && mb_trim($crudo) === ''))) {
                return null;
            }
            throw ErrorDeRegla::campo('motivo_invalido', $mensajeInvalido);
        }

        if (preg_match('/\A[^\p{Cc}]{10,300}\z/u', $motivo) !== 1) {
            throw ErrorDeRegla::campo('motivo_invalido', $mensajeInvalido);
        }

        if (FiltrosDeTexto::tieneDatosPersonales($motivo)) {
            throw ErrorDeRegla::campo('motivo_con_datos_personales', MensajesPanel::MOTIVO_CON_DATOS);
        }

        return $motivo;
    }

    /** Texto recortado y con los espacios repetidos reducidos a uno; null si no es texto. */
    private static function texto(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        return preg_replace('/ {2,}/', ' ', mb_trim($valor));
    }

    /** `AAAA-MM-DD`, fecha real, posterior a hoy (UTC) y a no más de 730 días. */
    private static function fecha(mixed $valor): ?string
    {
        if (! is_string($valor) || preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $valor, $m) !== 1
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1) {
            return null;
        }

        $hoy = Carbon::now()->utc()->startOfDay();
        $fecha = Carbon::createFromFormat('!Y-m-d', $valor, 'UTC');

        return $fecha->greaterThan($hoy) && $fecha->lessThanOrEqualTo($hoy->copy()->addDays(730)) ? $valor : null;
    }

    /** `AAAA-MM-DDTHH:MM` en UTC a marca de tiempo; null si no es real. */
    private static function cierre(mixed $valor): ?int
    {
        if (! is_string($valor) || preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})T([0-9]{2}):([0-9]{2})\z/', $valor, $m) !== 1
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1 || (int) $m[4] > 23 || (int) $m[5] > 59) {
            return null;
        }

        return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], 0, 'UTC')->getTimestamp();
    }

    /** Minúsculas, sin tildes, todo lo que no sea letra o número pasa a "-", hasta 60 caracteres. */
    public static function slug(string $nombre): string
    {
        $texto = $nombre;
        if (class_exists(Normalizer::class)) {
            $texto = Normalizer::normalize($texto, Normalizer::FORM_D) ?: $texto;
        }
        $texto = preg_replace('/\p{Mn}+/u', '', $texto) ?? '';
        $texto = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $texto) ?? '');
        $texto = trim($texto, '-');

        return rtrim(substr($texto, 0, 60), '-');
    }
}
