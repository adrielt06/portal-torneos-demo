<?php

namespace App\Asistente\Servicio;

use App\Models\ConsultaAsistente;
use Illuminate\Http\JsonResponse;

/**
 * Cuerpos JSON de POST /asistente/consultas, exactamente como el contrato (4.3 y 4.4).
 * Una respuesta se arma SIEMPRE desde la fila guardada: la primera respuesta y la repetición
 * de una consulta (misma clave) salen del mismo código y dan el mismo cuerpo.
 * Nunca se muestra el mensaje de Cloudflare ni de excepciones.
 */
final class RespuestaAsistente
{
    public const TEXTO_NO_SE = 'No encontré la respuesta en el reglamento de este torneo. Leé el reglamento completo o consultá a la organización.';

    public const TEXTO_NO_VERIFICADA = 'No pude comprobar la respuesta del asistente con el reglamento, así que no te la muestro. Leé el reglamento completo.';

    public const MENSAJE_CSRF = 'La página caducó. Volvé a cargar la página.';

    public const MENSAJE_SIN_SESION = 'Ingresá a tu cuenta para usar el asistente.';

    public const MENSAJE_APAGADO = 'El asistente no está habilitado por ahora. Podés leer el reglamento.';

    public const MENSAJE_NO_CONFIGURADO = 'La conexión con la IA no está configurada.';

    public const MENSAJE_NO_DISPONIBLE = 'El asistente no está disponible ahora. Podés leer el reglamento.';

    public const MENSAJE_CONSENTIMIENTO = 'Para usar el asistente tenés que aceptar cómo se envía tu pregunta.';

    public const MENSAJE_PEDIDO = 'Pedido inválido.';

    public const MENSAJE_CLAVE_REUTILIZADA = 'Pedido inválido. Recargá la página.';

    public const MENSAJE_OCUPADO = 'El asistente está atendiendo otra consulta. Probá de nuevo en unos segundos.';

    public const MENSAJE_EN_CURSO = 'Tu consulta anterior sigue en curso. Esperá unos segundos.';

    public const MENSAJE_INTERRUMPIDA = 'La consulta anterior quedó interrumpida y se contó como un intento. Probá de nuevo.';

    public const MENSAJE_BASE = 'El servicio no está disponible en este momento. Probá de nuevo en un minuto.';

    /** Segundos de Retry-After en `ocupado` y `en_curso`. */
    public const REINTENTO_OCUPADO = 5;

    /**
     * Categoría de error del proveedor => [HTTP, código, mensaje] (contrato, 8.4 y 4.4).
     * Todos cuentan en el límite por hora y en el del sitio.
     */
    private const ERRORES_PROVEEDOR = [
        'timeout' => [504, 'tiempo_agotado', 'El asistente tardó más de 20 segundos y no respondió. Este intento se contó en el límite por hora y en el del sitio.'],
        'conexion' => [502, 'proveedor_error', 'El asistente no pudo responder ahora. Este intento se contó en el límite por hora y en el del sitio. Probá de nuevo más tarde.'],
        'clave' => [502, 'proveedor_error', 'El asistente no pudo responder ahora. Este intento se contó en el límite por hora y en el del sitio. Probá de nuevo más tarde.'],
        'http_4xx' => [502, 'proveedor_error', 'El asistente no pudo responder ahora. Este intento se contó en el límite por hora y en el del sitio. Probá de nuevo más tarde.'],
        'http_5xx' => [502, 'proveedor_error', 'El asistente no pudo responder ahora. Este intento se contó en el límite por hora y en el del sitio. Probá de nuevo más tarde.'],
        'limite_cloudflare' => [503, 'cupo_proveedor', 'El servicio de IA no tiene cupo por ahora. El cupo diario se renueva a las 21:00 (hora de Argentina).'],
        'json_mode_no_cumplido' => [502, 'respuesta_invalida', 'El asistente respondió en un formato que no pude verificar, así que no te lo muestro. Este intento se contó en el límite por hora y en el del sitio.'],
        'respuesta_invalida' => [502, 'respuesta_invalida', 'El asistente respondió en un formato que no pude verificar, así que no te lo muestro. Este intento se contó en el límite por hora y en el del sitio.'],
    ];

    /**
     * Error con el formato del contrato: `codigo`, `mensaje` y, según el caso, `campos`, `motivo`,
     * `clave_siguiente` y `repetida`.
     *
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $cabeceras
     */
    public static function error(int $http, string $codigo, string $mensaje, array $extra = [], array $cabeceras = []): JsonResponse
    {
        return self::json(['codigo' => $codigo, 'mensaje' => $mensaje] + $extra, $http, $cabeceras);
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     * @param  array<string, string>  $cabeceras
     */
    public static function json(array $cuerpo, int $http = 200, array $cabeceras = []): JsonResponse
    {
        $respuesta = new JsonResponse($cuerpo, $http, $cabeceras + ['Cache-Control' => 'no-store']);
        $respuesta->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $respuesta;
    }

    /**
     * Código y mensaje de un tope alcanzado (429).
     *
     * @return array{0: string, 1: string}
     */
    public static function limite(string $codigo, int $segundos, bool $esAdministrador = false): array
    {
        $minutos = max(1, (int) ceil($segundos / 60));

        return [$codigo, match ($codigo) {
            'limite_cuenta_hora' => "Hiciste demasiados intentos en esta hora (se cuentan también los que fallaron). Probá de nuevo en {$minutos} minutos.",
            'limite_cuenta_dia' => 'Ya recibiste tus '.ConfigAsistente::topeCuentaDia($esAdministrador).' respuestas de hoy. Se renuevan a las 21:00 (hora de Argentina).',
            'limite_sitio_dia' => 'El asistente alcanzó su límite de hoy para todo el sitio. Vuelve a las 21:00 (hora de Argentina). Podés leer el reglamento.',
            default => 'El asistente alcanzó su límite de este mes. Vuelve el primer día del mes próximo. Podés leer el reglamento.',
        }];
    }

    /**
     * Respuesta de una consulta ya terminada, armada desde la fila guardada.
     * El texto literal de cada cita sale de los artículos de la base, nunca de lo que devolvió el modelo.
     *
     * @param  iterable<\App\Models\Articulo>  $articulos  Artículos del reglamento de la fila.
     * @param  int|null  $restantesHoy  Respondidas que le quedan hoy a la cuenta (también para administrador).
     */
    public static function desdeFila(
        ConsultaAsistente $fila,
        string $slug,
        int $version,
        iterable $articulos,
        ?int $restantesHoy,
        bool $repetida,
    ): JsonResponse {
        $clave = Claves::siguiente((string) $fila->clave_idempotencia);

        if ($fila->estado === ConsultaAsistente::ESTADO_ERROR) {
            [$http, $codigo, $mensaje] = self::ERRORES_PROVEEDOR[$fila->categoria_error] ?? self::ERRORES_PROVEEDOR['respuesta_invalida'];

            return self::error($http, $codigo, $mensaje, ['clave_siguiente' => $clave, 'repetida' => $repetida]);
        }

        $cierre = ['restantes_hoy' => $restantesHoy, 'clave_siguiente' => $clave, 'repetida' => $repetida];

        if ($fila->estado === ConsultaAsistente::ESTADO_RESPUESTA_CON_CITA) {
            $numeros = array_map('intval', (array) $fila->articulos_citados);
            sort($numeros);

            $citas = [];
            foreach ($articulos as $articulo) {
                if (in_array((int) $articulo->numero, $numeros, true)) {
                    $citas[(int) $articulo->numero] = [
                        'torneo' => $slug,
                        'reglamento_version' => $version,
                        'articulo' => (int) $articulo->numero,
                        'titulo' => (string) $articulo->titulo,
                        'texto_literal' => (string) $articulo->texto,
                        'enlace' => '/torneos/'.$slug.'/reglamento/'.$version.'#articulo-'.(int) $articulo->numero,
                    ];
                }
            }
            ksort($citas);

            return self::json(['tipo' => 'respuesta_con_cita', 'texto' => (string) $fila->respuesta_texto, 'citas' => array_values($citas)] + $cierre);
        }

        if ($fila->estado === ConsultaAsistente::ESTADO_NO_SE) {
            return self::json(['tipo' => 'no_se', 'texto' => self::TEXTO_NO_SE] + $cierre);
        }

        return self::json(['tipo' => 'no_verificada', 'texto' => self::TEXTO_NO_VERIFICADA] + $cierre);
    }

    /**
     * Respuesta cuando la consulta ya se envió a Cloudflare pero el resultado no se pudo guardar
     * como vino: se cerró como error `respuesta_invalida` (cuenta en la hora y en el sitio).
     */
    public static function respuestaInvalida(string $claveConsulta, bool $repetida = false): JsonResponse
    {
        [$http, $codigo, $mensaje] = self::ERRORES_PROVEEDOR['respuesta_invalida'];

        return self::error($http, $codigo, $mensaje, ['clave_siguiente' => Claves::siguiente($claveConsulta), 'repetida' => $repetida]);
    }
}
