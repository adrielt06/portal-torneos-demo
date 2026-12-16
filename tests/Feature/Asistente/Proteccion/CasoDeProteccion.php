<?php

namespace Tests\Feature\Asistente\Proteccion;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Asistente\CasoDeAsistente;

/**
 * Base de las pruebas de docs/contratos/asistente-proteccion.md (filtro, estado con disyuntor, interruptor,
 * respuestas guardadas y sitio con la IA apagada).
 *
 * - Mismas reglas que CasoDeAsistente: PostgreSQL real, IA simulada con Http::fake, reloj congelado en HORA_BASE.
 * - BaseDePruebas::vaciar() vacía TODAS las tablas antes de cada prueba, también `estado_asistente` y
 *   `respuestas_guardadas`: cada prueba parte sin la fila de estado (el código la crea, criterio 13) y sin
 *   respuestas guardadas, y arma lo que necesita con fijarEstado() y guardada().
 * - Los valores de las variables del contrato (sección 5) se fijan en los del contrato para que un .env local
 *   no cambie los resultados.
 * - Sleep::fake() evita que la pausa del reintento de conexión haga esperar a las pruebas.
 */
abstract class CasoDeProteccion extends CasoDeAsistente
{
    protected const ENTORNO_BASE = parent::ENTORNO_BASE + [
        'ASISTENTE_FILTRO_INYECCION' => 'activo',
        'ASISTENTE_DISYUNTOR_FALLAS' => '3',
        'ASISTENTE_DISYUNTOR_VENTANA_SEGUNDOS' => '600',
        'ASISTENTE_DISYUNTOR_ESPERA_SEGUNDOS' => '300',
    ];

    protected const MSG_NO_DISPONIBLE = 'El asistente no está disponible ahora. Podés leer el reglamento.';

    protected const MSG_SIN_PERMISO = 'No tenés permiso para ver esta página.';

    /** Espera con el disyuntor abierto (3.3). */
    protected const ESPERA = 300;

    /** Reserva de la prueba de reapertura (SEGUNDOS_EN_CURSO, 3.6). */
    protected const RESERVA_PRUEBA = 60;

    /** Estas pruebas usan el disyuntor real. */
    protected bool $neutralizarDisyuntor = false;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    // ---- Horas ----

    /**
     * Hora en el formato que acepta PostgreSQL, siempre en UTC.
     */
    protected function sql(mixed $momento): string
    {
        $carbon = $momento instanceof \DateTimeInterface ? Carbon::instance($momento) : Carbon::parse((string) $momento, 'UTC');

        return $carbon->utc()->format('Y-m-d H:i:sP');
    }

    protected function momento(mixed $valor): ?Carbon
    {
        return $valor === null ? null : Carbon::parse((string) $valor, 'UTC');
    }

    /**
     * Afirma que una hora guardada coincide con la esperada (tolerancia de 1 segundo).
     */
    protected function afirmarHora(mixed $esperada, mixed $real, string $que): void
    {
        $this->assertNotNull($real, "{$que} no puede ser nulo.");
        $this->assertEqualsWithDelta(
            $this->momento($this->sql($esperada))->getTimestamp(),
            $this->momento($real)->getTimestamp(),
            1,
            $que
        );
    }

    // ---- Estado guardado (tabla estado_asistente, contrato 3.1) ----

    /**
     * Deja la fila única de estado como se indica; lo que no se nombra vuelve a su valor inicial.
     *
     * @param  array<string, mixed>  $campos
     */
    protected function fijarEstado(array $campos = []): void
    {
        $datos = $campos + [
            'estado' => 'cerrado',
            'fallas_seguidas' => 0,
            'primera_falla_en' => null,
            'abierto_hasta' => null,
            'prueba_vence_en' => null,
            'apagado_manual' => false,
            'apagado_por_clave' => false,
            'ultima_categoria_error' => null,
            'motivo_cambio' => null,
        ];
        foreach (['primera_falla_en', 'abierto_hasta', 'prueba_vence_en'] as $columna) {
            if ($datos[$columna] !== null) {
                $datos[$columna] = $this->sql($datos[$columna]);
            }
        }
        $datos['cambiado_en'] = $this->sql($datos['cambiado_en'] ?? now());

        DB::table('estado_asistente')->insertOrIgnore([
            'id' => 1, 'estado' => 'cerrado', 'fallas_seguidas' => 0, 'apagado_manual' => false,
            'apagado_por_clave' => false, 'cambiado_en' => $this->sql(now()),
        ]);
        DB::table('estado_asistente')->where('id', 1)->update($datos);
    }

    /**
     * Fila de estado tal como está guardada.
     *
     * @return array<string, mixed>
     */
    protected function estado(): array
    {
        $fila = DB::table('estado_asistente')->where('id', 1)->first();
        $this->assertNotNull($fila, 'Debería existir la fila única de estado_asistente.');

        return (array) $fila;
    }

    protected function filasDeEstado(): int
    {
        return (int) DB::table('estado_asistente')->count();
    }

    /** Disyuntor abierto, con la espera todavía vigente. */
    protected function abrirDisyuntor(int $segundosQueFaltan = 180): void
    {
        $this->fijarEstado([
            'estado' => 'abierto',
            'fallas_seguidas' => 3,
            'primera_falla_en' => now()->subMinutes(5),
            'abierto_hasta' => now()->addSeconds($segundosQueFaltan),
        ]);
    }

    /** Disyuntor abierto, con la espera ya cumplida: la próxima consulta puede ser la prueba. */
    protected function disyuntorVencido(int $haceSegundos = 30): void
    {
        $this->fijarEstado([
            'estado' => 'abierto',
            'fallas_seguidas' => 3,
            'primera_falla_en' => now()->subMinutes(10),
            'abierto_hasta' => now()->subSeconds($haceSegundos),
        ]);
    }

    // ---- Consultas con un resultado dado ----

    /**
     * Simulación por nombre: las de CasoDeAsistente más 'esquema' y 'http4xx' (por ejemplo 'http401').
     */
    protected function simulacion(string $tipo): \Closure
    {
        if ($tipo === 'esquema') {
            return fn () => Http::response(['success' => false, 'errors' => [['message' => "JSON Mode couldn't be met"]]], 400);
        }
        if (preg_match('/^http(4\d\d)$/', $tipo, $m) === 1) {
            $codigo = (int) $m[1];

            return fn () => Http::response(['success' => false, 'errors' => [['message' => 'error ficticio']]], $codigo);
        }

        return $this->simulacionDe($tipo);
    }

    /**
     * Una consulta correcta (cuenta nueva con consentimiento si no se indica) con el resultado simulado $tipo.
     *
     * @param  array<string, mixed>  $cambios
     */
    protected function consulta(?User $usuario = null, string $tipo = 'cita', array $cambios = []): TestResponse
    {
        return $this->preguntar($usuario ?? $this->jugadorConsentido(), $this->simulacion($tipo), $cambios);
    }

    // ---- Afirmaciones ----

    /**
     * 503 asistente_no_disponible con el motivo público indicado (3.7). Sin clave_siguiente.
     *
     * @return array<string, mixed>
     */
    protected function afirmarNoDisponible(TestResponse $respuesta, string $motivo, ?int $retryAfter = null): array
    {
        $json = $this->afirmarError($respuesta, 503, 'asistente_no_disponible', self::MSG_NO_DISPONIBLE);
        $this->assertSame($motivo, $json['motivo'] ?? null, 'motivo público del 503');
        $this->assertNotSame('apagado_por_clave', $json['motivo'] ?? null, 'El apagado por clave nunca se muestra como tal.');
        $this->afirmarSinClaveSiguiente($json);
        if ($retryAfter === null) {
            $this->assertFalse($respuesta->headers->has('Retry-After'), 'Sin Retry-After con '.$motivo);
        } else {
            $this->assertSame($retryAfter, (int) $respuesta->headers->get('Retry-After'), 'Retry-After');
        }

        return $json;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function eventosDeEstado(string $logs): array
    {
        return $this->eventos($logs, 'asistente.estado');
    }

    // ---- Migraciones de datos (la base de pruebas se vacía antes de cada prueba) ----

    /** @var array<string, object> migraciones ya cargadas por archivo (un archivo con clase anónima no se puede incluir dos veces) */
    private static array $migracionesCargadas = [];

    /**
     * Devuelve la migración de datos que coincide con el patrón (una sola vez por archivo en todo el proceso).
     */
    protected function migracionDeDatos(string $patron): object
    {
        $archivos = glob(base_path('database/migrations/'.$patron)) ?: [];
        $this->assertNotEmpty($archivos, "No existe la migración {$patron}.");

        return self::$migracionesCargadas[$archivos[0]] ??= require $archivos[0];
    }

    /**
     * Carga los reglamentos como los dejó el sitio migrado: torneo dúo y versiones nuevas (copa v2, liga v3,
     * cartas v2, dúo v2), encima de los ejemplos que ya siembra la prueba. Ambas migraciones son idempotentes.
     */
    protected function cargarReglamentosComoEnElSitio(): void
    {
        $this->migracionDeDatos('*_cargar_torneo_duelo_dupla_2v2.php')->up();
        $this->migracionDeDatos('*_ampliar_reglamentos_ficticios.php')->up();
    }

    // ---- Respuestas guardadas (tabla respuestas_guardadas, contrato 4.2) ----

    /**
     * Inserta una respuesta guardada para el reglamento vigente de un torneo (o para $version).
     * Supuesto: `articulos` es una columna JSON; si fuera una lista de PostgreSQL se reintenta con ese formato.
     *
     * @param  array<string, mixed>  $campos  orden, pregunta, respuesta, articulos (lista de enteros), modelo, generada_en
     */
    protected function guardada(string $slug, array $campos = [], ?int $version = null): int
    {
        $consulta = DB::table('reglamentos')->where('torneo_id', $this->torneoId($slug));
        $reglamento = $version === null ? $consulta->where('vigente', true)->first() : $consulta->where('version', $version)->first();
        $this->assertNotNull($reglamento, "No existe el reglamento de {$slug}.");

        $fila = $campos + [
            'orden' => 1,
            'pregunta' => '¿Cuántas personas puede anotar cada equipo en su lista?',
            'respuesta' => 'Respuesta guardada de prueba: cada equipo anota hasta 8 personas.',
            'articulos' => [2],
            'modelo' => self::MODELO,
            'generada_en' => '2026-12-01 12:00:00+00',
        ];
        $articulos = $fila['articulos'];
        unset($fila['articulos']);
        $fila += ['reglamento_id' => $reglamento->id, 'creada_en' => $this->sql(now())];

        try {
            return (int) DB::table('respuestas_guardadas')->insertGetId($fila + ['articulos' => json_encode($articulos)]);
        } catch (QueryException) {
            return (int) DB::table('respuestas_guardadas')->insertGetId($fila + ['articulos' => '{'.implode(',', $articulos).'}']);
        }
    }

    /**
     * Los bloques <details> de la página que son respuestas guardadas.
     *
     * @return list<string>
     */
    protected function bloquesGuardados(string $html): array
    {
        preg_match_all('#<details\b.*?</details>#is', $html, $bloques);

        return array_values(array_filter($bloques[0], fn (string $b) => stripos($b, 'Respuesta guardada') !== false));
    }
}
