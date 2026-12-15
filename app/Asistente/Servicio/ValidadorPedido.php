<?php

namespace App\Asistente\Servicio;

use App\Asistente\Consulta\Modo;
use App\Asistente\Consulta\PedidoAsistente;
use App\Models\Reglamento;
use App\Models\Torneo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Validación del pedido de POST /asistente/consultas (contrato, 4.1 y 4.4).
 * Cualquier campo que no figure se ignora: nunca se toma de acá el modelo, las instrucciones,
 * el tamaño ni el reglamento.
 */
final class ValidadorPedido
{
    public const MENSAJE_PREGUNTA = 'La pregunta debe tener entre 3 y 500 caracteres.';

    public const MENSAJE_TORNEO = 'Elegí un torneo válido.';

    public const MENSAJE_CLAVE = 'Pedido inválido. Recargá la página.';

    public const MENSAJE_MODO = 'El modo tiene que ser A, B o C.';

    /**
     * @param  array<string, mixed>  $datos  Cuerpo JSON del pedido.
     */
    public static function validar(array $datos, bool $esAdministrador): PedidoValidado
    {
        $errores = [];

        // Pregunta: UTF-8 válido y sin caracteres de control (salvo tabulación y saltos de línea,
        // que pasan a espacio al normalizar); después de normalizar, de 3 a 500 caracteres.
        $pregunta = null;
        $crudo = $datos['pregunta'] ?? null;
        if (is_string($crudo)
            && mb_check_encoding($crudo, 'UTF-8')
            && preg_match('/[^\P{Cc}\t\n\r]/u', $crudo) !== 1) {
            $normalizada = PedidoAsistente::normalizarPregunta($crudo);
            $largo = mb_strlen($normalizada);
            if ($largo >= 3 && $largo <= 500) {
                $pregunta = $normalizada;
            }
        }
        if ($pregunta === null) {
            $errores['pregunta'] = self::MENSAJE_PREGUNTA;
        }

        // Torneo: slug de un torneo existente, publicado (publicado_en no nulo: un borrador, aunque tenga
        // reglamento vigente, no es público), no cancelado (aunque haya estado publicado) y con reglamento vigente.
        $reglamento = null;
        $slug = $datos['torneo'] ?? null;
        if (is_string($slug) && preg_match('/\A[a-z0-9-]{1,60}\z/', $slug) === 1) {
            $reglamento = Reglamento::query()
                ->where('vigente', true)
                ->whereHas('torneo', fn (Builder $consulta) => $consulta->where('slug', $slug)->whereNotNull('publicado_en')->where('estado', '!=', Torneo::ESTADO_CANCELADO))
                ->with(['torneo', 'articulos'])
                ->first();
        }
        if ($reglamento === null) {
            $errores['torneo'] = self::MENSAJE_TORNEO;
        }

        // Clave de idempotencia: UUID versión 4.
        $clave = $datos['clave_idempotencia'] ?? null;
        if (Claves::esUuidV4($clave)) {
            $clave = strtolower($clave);
        } else {
            $clave = null;
            $errores['clave_idempotencia'] = self::MENSAJE_CLAVE;
        }

        // Modo: solo lo usa una cuenta administrador. Para las demás se ignora, sea cual sea.
        $modoPedido = null;
        if ($esAdministrador && array_key_exists('modo', $datos)) {
            $modoPedido = Modo::desde($datos['modo']);
            if ($modoPedido === null) {
                $errores['modo'] = self::MENSAJE_MODO;
            }
        }

        return new PedidoValidado($errores, $pregunta, $reglamento, $clave, $modoPedido);
    }
}
