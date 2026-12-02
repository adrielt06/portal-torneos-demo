<?php

namespace App\Http\Controllers\Admin;

use App\Asistente\PruebaIa\ClienteCloudflare;
use App\Asistente\PruebaIa\ResultadoPrueba;
use App\Excepciones\ErrorDeSitio;
use App\Http\Controllers\Controller;
use App\Logging\Registro;
use App\Models\PruebaIa;
use App\PruebaIa\Reservador;
use App\PruebaIa\ResultadoReserva;
use App\PruebaIa\Tope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Prueba temporal de la conexión con Cloudflare (contrato docs/contratos/prueba-ia.md).
 * Solo administrador. Orden del POST: configuración, validación, reserva (transacción corta),
 * COMMIT, llamada, guardado (otra transacción corta), log y redirección.
 */
class PruebaIaController extends Controller
{
    private const MENSAJE_OK = 'La prueba terminó correctamente.';

    private const MENSAJES_ESTADO = [
        'timeout' => 'Cloudflare no respondió en 20 segundos.',
        'conexion' => 'No se pudo conectar con Cloudflare.',
        'clave' => 'Cloudflare rechazó la clave. Revisá la configuración.',
        'limite_cloudflare' => 'Cloudflare indica que se alcanzó su límite.',
        'json_mode_no_cumplido' => 'Cloudflare no pudo cumplir el esquema JSON pedido.',
        'http_4xx' => 'Cloudflare devolvió un error.',
        'http_5xx' => 'Cloudflare devolvió un error.',
        'respuesta_invalida' => 'La respuesta no tenía el formato esperado.',
    ];

    private const MENSAJE_EN_CURSO = 'La prueba está en curso o quedó interrumpida. Recargá la página para generar una nueva.';

    private const MENSAJE_SIN_GUARDAR = 'La llamada se hizo, pero no se pudo guardar el resultado.';

    private const MENSAJE_INTERRUMPIDA = 'La prueba se interrumpió antes de terminar. Cuenta en el tope.';

    /**
     * Variables de la vista admin.prueba-ia:
     *  - llamadasUsadas (int): filas existentes en pruebas_ia (todas cuentan para el tope).
     *  - tope (int): tope efectivo (0 a 12).
     *  - pruebas (Collection<int, PruebaIa>): de la más nueva a la más vieja.
     *  - claves (array<string, string>): UUID nuevo por variante, con claves 'A', 'B' y 'C'.
     *  - mensaje (?string): mensaje flash, o null.
     */
    public function mostrar(): View
    {
        $claves = [];
        foreach (PruebaIa::VARIANTES as $variante) {
            $claves[$variante] = Str::uuid()->toString();
        }

        $mensaje = session('mensaje');

        return view('admin.prueba-ia', [
            'llamadasUsadas' => PruebaIa::count(),
            'tope' => Tope::efectivo(),
            'pruebas' => PruebaIa::orderByDesc('id')->get(),
            'claves' => $claves,
            'mensaje' => is_string($mensaje) ? $mensaje : null,
        ]);
    }

    public function ejecutar(Request $request, ClienteCloudflare $cliente, Reservador $reservador): RedirectResponse
    {
        $variante = $request->post('variante');
        $clave = $request->post('clave_idempotencia');

        // 1. Variables de la IA presentes (la ruta, la sesión y el rol ya se comprobaron antes).
        if (! Tope::iaConfigurada()) {
            Registro::iaPruebaRechazada($variante, 'sin_configuracion');

            throw new ErrorDeSitio(503, 'La conexión con la IA no está configurada.');
        }

        // 2. Validar variante y clave. Los campos extra se ignoran.
        if (! is_string($variante) || ! in_array($variante, PruebaIa::VARIANTES, true)
            || ! is_string($clave) || ! Str::isUuid($clave)) {
            abort(422);
        }
        $clave = strtolower($clave);

        // 3. Reserva en una transacción corta; al volver ya hubo COMMIT.
        $tope = Tope::efectivo();
        $reserva = $reservador->reservar($clave, $variante, Auth::id() === null ? null : (int) Auth::id(), $tope);

        switch ($reserva->tipo) {
            case ResultadoReserva::REPETIDA:
                Registro::iaPruebaRechazada($variante, 'repetida');
                $estado = $reserva->fila?->estado;

                return $this->volver(match (true) {
                    $estado === PruebaIa::ESTADO_OK => self::MENSAJE_OK,
                    is_string($estado) && isset(self::MENSAJES_ESTADO[$estado]) => self::MENSAJES_ESTADO[$estado],
                    default => self::MENSAJE_EN_CURSO,
                });
            case ResultadoReserva::EN_CURSO:
                Registro::iaPruebaRechazada($variante, 'en_curso');

                throw new ErrorDeSitio(409, 'Hay una prueba en curso. Esperá unos segundos.');
            case ResultadoReserva::TOPE:
                Registro::iaPruebaRechazada($variante, 'tope');

                throw new ErrorDeSitio(429, 'No hay llamadas disponibles: se alcanzó el tope de la prueba.');
        }

        $fila = $reserva->fila;

        // 4 y 5. Llamada a Cloudflare, sin transacción ni bloqueos abiertos.
        try {
            $resultado = $cliente->ejecutar($variante);
        } catch (Throwable $e) {
            // El cliente no debería lanzar. La fila queda "reservada" (cuenta en el tope).
            Registro::excepcion($e);

            return $this->volver(self::MENSAJE_INTERRUMPIDA);
        }

        // 6. Guardar el resultado en otra transacción breve.
        $guardado = $this->guardar($fila, $resultado);

        // 7. Log y redirección.
        Registro::iaPrueba([
            'origen' => 'cloudflare',
            'modelo' => ClienteCloudflare::MODELO,
            'variante' => $variante,
            'payload' => ClienteCloudflare::payloadParaLog($variante),
            'estado' => $resultado->estado,
            'http' => $resultado->http,
            'ms' => $resultado->ms,
            'forma_respuesta' => $resultado->formaRespuesta,
            'finish_reason' => $resultado->finishReason,
            'json_valido' => $resultado->jsonValido,
            'esquema_ok' => $resultado->esquemaOk,
            'cita_esperada' => $resultado->citaEsperada,
            'tokens_entrada' => $resultado->tokensEntrada,
            'tokens_salida' => $resultado->tokensSalida,
            'tokens_total' => $resultado->tokensTotal,
            'tokens_razonamiento' => $resultado->tokensRazonamiento,
            'estructura_respuesta' => $resultado->estructuraRespuesta,
            'llamadas_usadas' => $reserva->usadas,
            'tope' => $tope,
        ], $resultado->estado === PruebaIa::ESTADO_OK ? 'info' : 'warning');

        if (! $guardado) {
            return $this->volver(self::MENSAJE_SIN_GUARDAR);
        }

        return $this->volver(
            $resultado->estado === PruebaIa::ESTADO_OK
                ? self::MENSAJE_OK
                : (self::MENSAJES_ESTADO[$resultado->estado] ?? self::MENSAJES_ESTADO['respuesta_invalida'])
        );
    }

    /**
     * Guarda el resultado en la fila reservada. Si falla, intenta al menos cerrarla
     * (estado y hora de fin) sin los datos; la fila cuenta en el tope de todos modos.
     */
    private function guardar(PruebaIa $fila, ResultadoPrueba $resultado): bool
    {
        $estado = in_array($resultado->estado, PruebaIa::ESTADOS, true) && $resultado->estado !== PruebaIa::ESTADO_RESERVADA
            ? $resultado->estado
            : 'respuesta_invalida';

        try {
            DB::transaction(function () use ($fila, $resultado, $estado) {
                $fila->fill($this->columnas($resultado->paraFila()));
                $fila->estado = $estado;

                // UPDATE directo: terminada_en usa el reloj de la base (con microsegundos), como
                // created_at, para que nunca sea anterior a la reserva. getDirty() ya trae
                // estructura_respuesta codificada como JSON por el cast del modelo.
                PruebaIa::whereKey($fila->getKey())
                    ->update($fila->getDirty() + ['terminada_en' => DB::raw('clock_timestamp()')]);
            });

            return true;
        } catch (Throwable $e) {
            Registro::excepcion($e);
        }

        try {
            PruebaIa::whereKey($fila->getKey())
                ->where('estado', PruebaIa::ESTADO_RESERVADA)
                ->update(['estado' => $estado, 'terminada_en' => DB::raw('clock_timestamp()')]);
        } catch (Throwable $e) {
            Registro::excepcion($e);
        }

        return false;
    }

    /**
     * Ajusta lo que la base rechazaría (rango de http, ms negativos, texto largo o con bytes nulos).
     * Solo se asignan las columnas permitidas por el modelo (fillable).
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private function columnas(array $fila): array
    {
        if (isset($fila['http']) && (! is_int($fila['http']) || $fila['http'] < 100 || $fila['http'] > 599)) {
            $fila['http'] = null;
        }

        if (isset($fila['ms'])) {
            $fila['ms'] = is_int($fila['ms']) ? max(0, $fila['ms']) : null;
        }

        if (isset($fila['texto_respuesta'])) {
            $texto = is_string($fila['texto_respuesta']) ? $fila['texto_respuesta'] : '';
            $fila['texto_respuesta'] = mb_substr(mb_scrub(str_replace("\0", '', $texto)), 0, 4000);
        }

        return $fila;
    }

    private function volver(string $mensaje): RedirectResponse
    {
        return redirect()->route('admin.prueba-ia')->with('mensaje', $mensaje);
    }
}
