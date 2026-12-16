<?php

namespace App\Http\Controllers;

use App\Asistente\Consulta\ClienteAsistente;
use App\Asistente\Consulta\ReglamentoEnviado;
use App\Asistente\Consulta\ResultadoConsulta;
use App\Asistente\Servicio\Claves;
use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Contadores;
use App\Asistente\Servicio\Estado\EntradaAlAsistente;
use App\Asistente\Servicio\Puntos\EstadoAsistente;
use App\Asistente\Servicio\Puntos\FiltroEntrada;
use App\Asistente\Servicio\Puntos\ResultadoParaDisyuntor;
use App\Asistente\Servicio\RespuestaAsistente;
use App\Asistente\Servicio\Reserva;
use App\Asistente\Servicio\ReservadorConsulta;
use App\Asistente\Servicio\ValidadorPedido;
use App\Asistente\Servicio\Ventanas;
use App\Excepciones\FallaDeBase;
use App\Limites\LimiteIp;
use App\Logging\Registro;
use App\Models\ConsentimientoAsistente;
use App\Models\ConsultaAsistente;
use App\Models\Reglamento;
use App\Models\Torneo;
use App\Models\User;
use App\RespuestasGuardadas\Respaldo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * POST /asistente/consultas (JSON). Orden de los pasos del contrato reglamentos-y-asistente.md, 4.2:
 *
 *  1. CSRF (middleware del grupo web; la respuesta JSON 419 sale de bootstrap/app.php).
 *  2. Sesión: sin usuario, 401 JSON.
 *  3. Configuración (interruptor y variables de la IA).
 *  4. Estado del asistente (punto de conexión del jueves 3).
 *  5. Consentimiento vigente.
 *  6. Validar el pedido y resolver el modo.
 *  7. Filtros de entrada y límite por IP (puntos de conexión del jueves 3).
 *  8. Transacción corta de reserva, con el cerrojo (ReservadorConsulta).
 *  9. COMMIT: al volver de la reserva no hay transacción abierta ni bloqueos.
 * 10. Llamada a Cloudflare por el cliente de ia (con el único reintento de conexión del 9.2).
 * 11. Validación de la respuesta (la hace el cliente de ia).
 * 12. Guardado del resultado en la misma fila (otra transacción breve).
 * 13. Log y respuesta.
 * 14. Resultado para el disyuntor (punto de conexión del jueves 3).
 *
 * Principio del cupo: toda llamada a Cloudflare se reserva antes en el tope del sitio. Esta clase
 * no llama al cliente de ia en ningún camino que no haya pasado por la reserva (o por el
 * reintento reservado con el mismo cerrojo).
 */
class ConsultaAsistenteController extends Controller
{
    /** Espera total en el servidor de toda la operación, con el posible reintento (9.1). */
    private const TIEMPO_TOTAL = 20.0;

    /** Pausa antes del único reintento de conexión (9.2). */
    private const PAUSA_REINTENTO = 1.0;

    public function crear(Request $request, ReservadorConsulta $reservador): JsonResponse
    {
        // Se completa apenas la consulta queda reservada: desde ahí, toda respuesta trae clave_siguiente.
        $claveSiguiente = null;
        // Marca de la prueba de reapertura (3.6) y si la consulta llegó a llamar a Cloudflare.
        $marcaPrueba = null;
        $llamo = false;

        try {
            return $this->procesar($request, $reservador, $claveSiguiente, $marcaPrueba, $llamo);
        } catch (Throwable $e) {
            if (! FallaDeBase::es($e)) {
                throw $e;
            }

            // Sin detalle técnico: solo clase, archivo y línea en el log.
            Registro::excepcion($e);
            Registro::asistenteRechazada('base_no_disponible', 503);

            return RespuestaAsistente::error(
                503,
                'base_no_disponible',
                RespuestaAsistente::MENSAJE_BASE,
                $claveSiguiente === null ? [] : ['clave_siguiente' => $claveSiguiente],
            );
        } finally {
            // Todo final que no llegó a Cloudflare (rechazos, repeticiones, excepciones) libera la
            // prueba de reapertura. Corre después de COMMIT: no hay transacción abierta.
            if ($marcaPrueba !== null && ! $llamo) {
                $this->liberarPrueba($marcaPrueba);
            }
        }
    }

    /** Devuelve la prueba a `abierto`. Nunca rompe la respuesta: si falla, la reserva vence sola a los 60 s. */
    private function liberarPrueba(string $marca): void
    {
        try {
            app(EstadoAsistente::class)->liberarPrueba($marca);
        } catch (Throwable $e) {
            Registro::excepcion($e);
        }
    }

    /**
     * 503 asistente_no_disponible. El motivo público disfraza el apagado por clave; la causa real
     * solo va al log. Retry-After solo con disyuntor_abierto.
     */
    private function noDisponible(Request $request, EntradaAlAsistente $entrada): JsonResponse
    {
        return $this->rechazo(
            'no_disponible',
            503,
            'asistente_no_disponible',
            RespuestaAsistente::MENSAJE_NO_DISPONIBLE,
            ['motivo' => $entrada->motivoPublico, 'respuestas_guardadas' => $this->respuestasGuardadas($request)],
            $entrada->retryAfter === null ? [] : ['Retry-After' => (string) $entrada->retryAfter],
            $entrada->causa,
        );
    }

    /**
     * Hubo una llamada real a Cloudflare: se envió el pedido y el problema no fue local. Un resultado
     * sin llamada o con causa local no cuenta para el disyuntor (3.2, aclaración 1).
     */
    private function huboLlamada(ResultadoConsulta $resultado): bool
    {
        return $resultado->llamadasEnviadas >= 1 && $resultado->causaLocal === null;
    }

    /**
     * Respuestas guardadas para los 503 de apagado y de no disponible (4.3). El torneo sale del
     * campo `torneo` del pedido todavía sin validar; si no sirve, la lista va vacía. Nunca rompe el 503.
     *
     * @return list<array<string, mixed>>
     */
    private function respuestasGuardadas(Request $request): array
    {
        try {
            $cuerpo = $request->isJson() ? json_decode($request->getContent(), true) : null;

            return Respaldo::paraSlug(is_array($cuerpo) ? ($cuerpo['torneo'] ?? null) : null);
        } catch (Throwable $e) {
            Registro::excepcion($e);

            return [];
        }
    }

    /**
     * Errores del proveedor (4.5, D-150): suman `respuestas_guardadas` solo al armar el cuerpo, con
     * la consulta ya cerrada y registrada. No cambian código, mensaje, cabeceras ni contadores. Si la
     * lectura falla, el error sale igual (respuestasGuardadas() devuelve lista vacía).
     */
    private function conRespaldo(JsonResponse $respuesta, Request $request): JsonResponse
    {
        try {
            $datos = $respuesta->getData(true);
            if (! is_array($datos)
                || ! in_array($datos['codigo'] ?? null, ['tiempo_agotado', 'proveedor_error', 'cupo_proveedor', 'respuesta_invalida'], true)) {
                return $respuesta;
            }
            $datos['respuestas_guardadas'] = $this->respuestasGuardadas($request);
            $respuesta->setData($datos);
        } catch (Throwable $e) {
            Registro::excepcion($e);
        }

        return $respuesta;
    }

    private function procesar(Request $request, ReservadorConsulta $reservador, ?string &$claveSiguiente, ?string &$marcaPrueba, bool &$llamo): JsonResponse
    {
        // 2. Sesión. El rol sale de la sesión, nunca del pedido.
        $usuario = $request->user();
        if (! $usuario instanceof User) {
            return RespuestaAsistente::error(401, 'sin_sesion', RespuestaAsistente::MENSAJE_SIN_SESION);
        }
        $usuarioId = (int) $usuario->getKey();
        $esAdministrador = $usuario->rol === 'administrador';

        // 3. Configuración. Nada se reserva si falta.
        if (! ConfigAsistente::habilitado()) {
            return $this->rechazo('apagado', 503, 'asistente_apagado', RespuestaAsistente::MENSAJE_APAGADO, [
                'respuestas_guardadas' => $this->respuestasGuardadas($request),
            ]);
        }
        if (! ConfigAsistente::iaConfigurada()) {
            return $this->rechazo('no_configurado', 503, 'no_configurado', RespuestaAsistente::MENSAJE_NO_CONFIGURADO);
        }

        // 4. Estado del asistente (3.1 a 3.7). Si el disyuntor está abierto y la espera terminó, esta
        // consulta puede ganar la prueba de reapertura: lleva la marca hasta el final.
        // Solo lee: la prueba de reapertura se reserva en el paso 7 bis, después de los filtros.
        $entrada = app(EstadoAsistente::class)->leerEntrada();
        if (! $entrada->permitida) {
            return $this->noDisponible($request, $entrada);
        }

        // 5. Consentimiento vigente.
        $consiente = ConsentimientoAsistente::query()
            ->where('usuario_id', $usuarioId)
            ->where('version', ConfigAsistente::versionConsentimiento())
            ->exists();
        if (! $consiente) {
            return $this->rechazo('consentimiento', 403, 'consentimiento_requerido', RespuestaAsistente::MENSAJE_CONSENTIMIENTO);
        }

        // 6. Validar el pedido y resolver el modo.
        // Solo se lee el cuerpo JSON: cualquier otro formato equivale a un pedido sin campos.
        $cuerpo = $request->isJson() ? json_decode($request->getContent(), true) : null;

        // Un torneo en borrador no existe para el público (RN-PA-03): se valida como un slug inexistente, así la
        // respuesta (422 pedido_invalido) es idéntica y no deja descubrir borradores. Sin reservar ni contar nada.
        $slugPedido = is_array($cuerpo) ? ($cuerpo['torneo'] ?? null) : null;
        if (is_string($slugPedido) && preg_match('/\A[a-z0-9-]{1,60}\z/', $slugPedido) === 1
            && Torneo::query()->where('slug', $slugPedido)->whereNull('publicado_en')->exists()) {
            $cuerpo['torneo'] = str_repeat('x', 61); // formato inválido: el validador lo trata como inexistente
        }

        $pedido = ValidadorPedido::validar(is_array($cuerpo) ? $cuerpo : [], $esAdministrador);
        if ($pedido->errores !== []) {
            return $this->rechazo('pedido_invalido', 422, 'pedido_invalido', RespuestaAsistente::MENSAJE_PEDIDO, ['campos' => $pedido->errores]);
        }

        // Administrador con modo válido: ese modo (no depende de la variable). Si no, la variable.
        $modo = $pedido->modoPedido ?? ConfigAsistente::modoDeConfiguracion();
        if ($modo === null) {
            return $this->rechazo('no_configurado', 503, 'no_configurado', RespuestaAsistente::MENSAJE_NO_CONFIGURADO);
        }

        /** @var Reglamento $reglamento */
        $reglamento = $pedido->reglamento;
        /** @var Torneo $torneo */
        $torneo = $reglamento->torneo;
        $pregunta = (string) $pedido->pregunta;
        $clave = (string) $pedido->clave;

        // 7. Límite por IP (D-080), antes de los filtros: cuenta el pedido (también una repetición de
        // clave) en el contador de la IP. Si lo supera, 429 `limite_ip` sin filtros, sin reservar, sin
        // llamada, sin tocar topes de cuenta ni del sitio y sin clave_siguiente. La IP no se registra.
        $porIp = app(LimiteIp::class)->contarAsistente($request);
        if ($porIp !== null) {
            return $this->rechazo(
                'limite_ip',
                429,
                'limite_ip',
                LimiteIp::mensajeAsistente($porIp->segundos),
                [],
                ['Retry-After' => (string) max(1, $porIp->segundos)],
            );
        }

        // Filtro de entrada. Un desvío no reserva, no crea fila, no llama,
        // no cuenta y no trae clave_siguiente. En el log solo va el motivo (nunca la pregunta).
        $desvio = app(FiltroEntrada::class)->evaluar($pregunta, $torneo);
        if ($desvio !== null) {
            $motivoFiltro = $desvio->getData(true)['motivo'] ?? null;
            $motivoFiltro = in_array($motivoFiltro, [
                FiltroEntrada::MOTIVO_DATOS_PERSONALES,
                FiltroEntrada::MOTIVO_INSTRUCCIONES,
                FiltroEntrada::MOTIVO_FUERA_DE_ALCANCE,
            ], true) ? $motivoFiltro : 'desconocido';
            Registro::asistenteRechazada('filtro_'.$motivoFiltro, $desvio->getStatusCode());

            return $desvio;
        }

        // 7 bis. Prueba de reapertura (3.6): siempre se llama; solo una consulta gana. Perder es un 503
        // sin reservar topes ni crear fila. La marca se libera en crear() si termina sin llamar a Cloudflare.
        $entrada = app(EstadoAsistente::class)->reservarPrueba();
        if (! $entrada->permitida) {
            return $this->noDisponible($request, $entrada);
        }
        $marcaPrueba = $entrada->marcaPrueba;

        // 8 y 9. Reserva en una transacción corta; al volver ya hubo COMMIT y el cerrojo está suelto.
        $reserva = $reservador->reservar(
            $clave,
            $usuarioId,
            $esAdministrador,
            (int) $torneo->getKey(),
            (int) $reglamento->getKey(),
            Claves::hmacPregunta($pregunta, (int) $torneo->getKey()),
            mb_strlen($pregunta),
            $modo->value,
        );

        switch ($reserva->tipo) {
            case Reserva::EXISTENTE:
                return $this->repeticion($request, $reserva->fila, $usuarioId, $esAdministrador, $pregunta, (int) $torneo->getKey());
            case Reserva::OCUPADO:
                return $this->rechazo('ocupado', 409, 'ocupado', RespuestaAsistente::MENSAJE_OCUPADO, [], ['Retry-After' => (string) RespuestaAsistente::REINTENTO_OCUPADO]);
            case Reserva::TOPE:
                [$codigo, $mensaje] = RespuestaAsistente::limite((string) $reserva->limite, $reserva->segundos, $esAdministrador);

                return $this->rechazo($codigo, 429, $codigo, $mensaje, [], ['Retry-After' => (string) $reserva->segundos]);
        }

        /** @var ConsultaAsistente $fila */
        $fila = $reserva->fila;
        $claveSiguiente = Claves::siguiente($clave);

        // 10 y 11. Llamada al cliente de ia, sin transacción ni bloqueos abiertos.
        $inicio = hrtime(true);
        $enviado = ReglamentoEnviado::desdeModelo($reglamento);
        $cliente = app(ClienteAsistente::class);

        $llamadas = 1;
        $reintento = false;
        // Desde acá puede haber salido una llamada: si el cliente lanzara, no se libera la prueba.
        $llamo = true;
        $resultado = $cliente->consultar($modo, $enviado, $pregunta, self::TIEMPO_TOTAL);
        $llamo = $this->huboLlamada($resultado);
        // Resultado que cuenta para el disyuntor: una vez por consulta, aunque haya un reintento (3.2).
        $paraDisyuntor = $resultado;

        // Un solo reintento, solo si la conexión falló enseguida (9.2): sin respuesta HTTP, categoría
        // `conexion`, en menos de 2 s, con tiempo para la pausa y sin superar el tope del sitio.
        if ($resultado instanceof ResultadoConsulta && $resultado->conexionRapida()) {
            $transcurrido = (hrtime(true) - $inicio) / 1e9;
            $quedan = self::TIEMPO_TOTAL - $transcurrido - self::PAUSA_REINTENTO;

            if ($quedan > 0 && $this->reservarReintento($reservador, $fila)) {
                Sleep::for(1)->second();
                $llamadas = 2;
                $reintento = true;
                $llamo = true;
                $resultado = $cliente->consultar($modo, $enviado, $pregunta, $quedan);
                if ($this->huboLlamada($resultado)) {
                    $paraDisyuntor = $resultado;
                }
            }
        }
        $msTotal = (int) round((hrtime(true) - $inicio) / 1e6);

        // 12. Guardar el resultado en la misma fila, en otra transacción breve.
        $guardado = $this->guardar($fila, $resultado, $llamadas, $msTotal);

        // 13. Log y respuesta.
        $this->registrar($resultado, $reglamento, $esAdministrador, $llamadas, $reintento, $msTotal, $reserva);

        if (! $guardado) {
            $respuesta = RespuestaAsistente::respuestaInvalida($clave);
        } else {
            $restantes = ! $resultado->esRespondida() ? null : $this->restantes($usuarioId, $esAdministrador);
            $respuesta = RespuestaAsistente::desdeFila($fila, (string) $torneo->slug, (int) $reglamento->version, $reglamento->articulos, $restantes, false);
        }
        $respuesta = $this->conRespaldo($respuesta, $request);

        // 14. Resultado para el disyuntor: solo si hubo llamada. Sin llamada (o con causa local) no
        // registra nada y, si era la prueba, crear() la libera. Nunca rompe el pedido.
        if ($llamo) {
            try {
                app(ResultadoParaDisyuntor::class)->registrarResultado($paraDisyuntor);
            } catch (Throwable $e) {
                Registro::excepcion($e);
            }
        }

        return $respuesta;
    }

    /**
     * Misma clave: no se llama ni se cuenta de nuevo (contrato, sección 6).
     */
    private function repeticion(Request $request, ConsultaAsistente $fila, int $usuarioId, bool $esAdministrador, string $pregunta, int $torneoId): JsonResponse
    {
        // Otra pregunta, otro torneo u otra cuenta: no se revela nada de la otra consulta.
        $hmac = Claves::hmacPregunta($pregunta, $torneoId);
        if ($fila->usuario_id === null
            || (int) $fila->usuario_id !== $usuarioId
            || (int) $fila->torneo_id !== $torneoId
            || ! hash_equals((string) $fila->pregunta_hmac, $hmac)) {
            return $this->rechazo('clave_reutilizada', 422, 'clave_reutilizada', RespuestaAsistente::MENSAJE_CLAVE_REUTILIZADA);
        }

        if ($fila->estado === ConsultaAsistente::ESTADO_RESERVADA) {
            $edad = now()->getTimestamp() - $fila->creada_en->getTimestamp();

            if ($edad < ConfigAsistente::SEGUNDOS_EN_CURSO) {
                return $this->rechazo('en_curso', 409, 'en_curso', RespuestaAsistente::MENSAJE_EN_CURSO, [], ['Retry-After' => (string) RespuestaAsistente::REINTENTO_OCUPADO]);
            }

            // Ya contó: la reserva sigue en los contadores.
            return $this->rechazo('interrumpida', 409, 'interrumpida', RespuestaAsistente::MENSAJE_INTERRUMPIDA, [
                'clave_siguiente' => Claves::siguiente((string) $fila->clave_idempotencia),
            ]);
        }

        // Resuelta (estado final, también un error): mismo código y cuerpo, con repetida = true.
        $torneo = Torneo::query()->findOrFail($fila->torneo_id);
        $reglamento = Reglamento::query()->with('articulos')->findOrFail($fila->reglamento_id);
        $respuesta = RespuestaAsistente::desdeFila(
            $fila,
            (string) $torneo->slug,
            (int) $reglamento->version,
            $reglamento->articulos,
            ! in_array($fila->estado, ConsultaAsistente::ESTADOS_RESPONDIDA, true) ? null : $this->restantes($usuarioId, $esAdministrador),
            true,
        );

        Registro::asistenteRechazada('repetida', $respuesta->getStatusCode());

        return $this->conRespaldo($respuesta, $request);
    }

    /**
     * Reserva el reintento con el mismo cerrojo. Si la base falla, no se reintenta: se sigue con
     * el primer resultado.
     */
    private function reservarReintento(ReservadorConsulta $reservador, ConsultaAsistente $fila): bool
    {
        try {
            return $reservador->reservarReintento($fila);
        } catch (Throwable $e) {
            if (! FallaDeBase::es($e)) {
                throw $e;
            }
            Registro::excepcion($e);

            return false;
        }
    }

    /**
     * Guarda el resultado en la fila reservada. Devuelve false si el resultado no se pudo guardar
     * como vino y la fila se cerró como error `respuesta_invalida` (cuenta igual). Si la base no
     * responde, la excepción sube y queda `reservada` (sigue contando: se cuenta de más).
     */
    private function guardar(ConsultaAsistente $fila, ResultadoConsulta $resultado, int $llamadas, int $msTotal): bool
    {
        try {
            $fila->fill($this->columnas($resultado, $msTotal));
            $fila->estado = $resultado->tipo;
            $fila->categoria_error = $resultado->categoriaError;
            // La base solo admite motivo en no_verificada y en error.
            $fila->motivo_validacion = in_array($resultado->tipo, [ConsultaAsistente::ESTADO_NO_VERIFICADA, ConsultaAsistente::ESTADO_ERROR], true)
                ? $resultado->motivoValidacion
                : null;
            $fila->llamadas_enviadas = $llamadas;
            $fila->terminada_en = now();

            DB::transaction(fn () => $fila->save());

            return true;
        } catch (Throwable $e) {
            Registro::excepcion($e);
        }

        // Respaldo: al menos cerrar la fila (estado y hora de fin) sin los datos. Si también falla
        // por la base, la excepción sube y la respuesta es 503 base_no_disponible.
        ConsultaAsistente::query()
            ->whereKey($fila->getKey())
            ->where('estado', ConsultaAsistente::ESTADO_RESERVADA)
            ->update([
                'estado' => ConsultaAsistente::ESTADO_ERROR,
                'categoria_error' => 'respuesta_invalida',
                'llamadas_enviadas' => $llamadas,
                'terminada_en' => Ventanas::sql(now()),
            ]);

        return false;
    }

    /**
     * Columnas de la fila que salen del resultado, ajustadas a lo que la base acepta.
     * El texto del modelo y las citas se guardan solo en respuesta_con_cita. Nunca el razonamiento.
     *
     * @return array<string, mixed>
     */
    private function columnas(ResultadoConsulta $resultado, int $msTotal): array
    {
        $fila = Arr::only($resultado->paraFila(), [
            'articulos_citados', 'respuesta_texto', 'http', 'forma_respuesta', 'finish_reason',
            'tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento', 'neuronas',
        ]);

        // Tiempo total medido por el sitio (con el posible reintento).
        $fila['ms'] = max(0, $msTotal);

        $http = $fila['http'] ?? null;
        $fila['http'] = is_int($http) && $http >= 100 && $http <= 599 ? $http : null;

        $forma = $fila['forma_respuesta'] ?? null;
        $fila['forma_respuesta'] = in_array($forma, ConsultaAsistente::FORMAS_RESPUESTA, true) ? $forma : null;

        $razon = $fila['finish_reason'] ?? null;
        $fila['finish_reason'] = in_array($razon, ConsultaAsistente::FINISH_REASONS, true) ? $razon : null;

        foreach (['tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento'] as $campo) {
            $valor = $fila[$campo] ?? null;
            $fila[$campo] = is_int($valor) && $valor >= 0 ? $valor : null;
        }

        // Neuronas: int o float finito, >= 0 y < 100.000.000. Ya llega redondeado a 4 decimales (no se redondea de nuevo).
        $neuronas = $fila['neuronas'] ?? null;
        $fila['neuronas'] = (is_int($neuronas) || (is_float($neuronas) && is_finite($neuronas)))
            && $neuronas >= 0 && $neuronas < 100000000
            ? $neuronas
            : null;

        if ($resultado->tipo === ConsultaAsistente::ESTADO_RESPUESTA_CON_CITA) {
            $texto = is_string($fila['respuesta_texto'] ?? null) ? $fila['respuesta_texto'] : '';
            $fila['respuesta_texto'] = mb_substr(mb_scrub(str_replace("\0", '', $texto)), 0, 400);
            $fila['articulos_citados'] = array_values(array_map('intval', (array) ($fila['articulos_citados'] ?? [])));
        } else {
            $fila['respuesta_texto'] = null;
            $fila['articulos_citados'] = null;
        }

        return $fila;
    }

    /**
     * Evento asistente.consulta (contrato, 11.3). Sin pregunta, respuesta, citas, razonamiento,
     * usuario, clave de idempotencia, IP ni mensajes de error.
     */
    private function registrar(
        ResultadoConsulta $resultado,
        Reglamento $reglamento,
        bool $esAdministrador,
        int $llamadas,
        bool $reintento,
        int $msTotal,
        Reserva $reserva,
    ): void {
        $campos = $resultado->paraLog();
        $campos['ms'] = $msTotal;
        $campos += [
            'torneo' => (int) $reglamento->torneo_id,
            'reglamento_version' => (int) $reglamento->version,
            'por_admin' => $esAdministrador,
            'llamadas' => $llamadas,
            'reintento' => $reintento,
            // Contadores después de reservar. El sitio cuenta también el reintento.
            // Respondidas del día de la cuenta, con esta consulta si terminó respondida (D-066).
            // Administrador: null, como antes (sin tope por cuenta).
            'usadas_cuenta_dia' => $reserva->usadasCuentaDia === null
                ? null
                : $reserva->usadasCuentaDia + ($resultado->esRespondida() ? 1 : 0),
            'usadas_sitio_dia' => $reserva->usadasSitioDia === null ? null : $reserva->usadasSitioDia + ($llamadas - 1),
            'usadas_sitio_mes' => $reserva->usadasSitioMes === null ? null : $reserva->usadasSitioMes + ($llamadas - 1),
        ];

        Registro::asistenteConsulta($campos, $resultado->esError() ? 'warning' : 'info');
    }

    /** Respondidas que le quedan hoy a la cuenta (tope efectivo menos respondidas; nunca menos de 0). */
    private function restantes(int $usuarioId, bool $esAdministrador): int
    {
        return max(0, ConfigAsistente::topeCuentaDia($esAdministrador) - Contadores::cuentaDia($usuarioId, Ventanas::ahora()));
    }

    /**
     * Rechazo previo a la llamada: no cuenta. Deja el evento asistente.consulta_rechazada.
     *
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $cabeceras
     */
    private function rechazo(string $motivo, int $http, string $codigo, string $mensaje, array $extra = [], array $cabeceras = [], ?string $causa = null): JsonResponse
    {
        Registro::asistenteRechazada($motivo, $http, $causa);

        return RespuestaAsistente::error($http, $codigo, $mensaje, $extra, $cabeceras);
    }
}
