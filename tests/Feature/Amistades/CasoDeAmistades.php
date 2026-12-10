<?php

namespace Tests\Feature\Amistades;

use App\Models\Reglamento;
use App\Models\Torneo;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConNavegador;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Base de las pruebas de docs/contratos/amistades-e-inscripcion.md (sección 14).
 *
 * - PostgreSQL real, datos ficticios (@ejemplo.test), la IA no interviene.
 * - Cada persona tiene su propia cookie (sesión guardada en la base): como($usuario) cambia de persona.
 * - Las tablas se leen y se arman con DB::table() y los nombres del contrato (secciones 5.2 a 5.6), sin depender de modelos nuevos.
 * - El reloj queda congelado en HORA_BASE (UTC). Las pruebas con procesos hijos lo descongelan ($relojCongelado = false).
 */
abstract class CasoDeAmistades extends TestCase
{
    use ConNavegador;

    protected const HORA_BASE = '2026-12-07 12:00:00';

    protected bool $relojCongelado = true;

    /** @var array<int, array<string, string>> */
    private array $jarras = [];

    /** @var array<int, string> */
    private array $tokens = [];

    private ?int $actual = null;

    private static int $contador = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // Las horas que insertan las pruebas (sin zona) se leen siempre como UTC, sea cual sea la zona del servidor.
        DB::statement("SET TIME ZONE 'UTC'");
        $this->sesionEnBase();
        if ($this->relojCongelado) {
            $this->congelar(self::HORA_BASE);
        }
    }

    // ---- Personas y pedidos ----

    /**
     * Cambia de persona; si todavía no ingresó, ingresa por el formulario (sin tocar /amigos).
     */
    protected function como(User $usuario): void
    {
        $this->guardarJarra();
        $this->actual = (int) $usuario->id;
        if (isset($this->jarras[$this->actual])) {
            $this->galleta = $this->jarras[$this->actual];

            return;
        }
        $this->galleta = [];
        $respuesta = $this->iniciarSesion($usuario);
        $this->assertSame(302, $respuesta->getStatusCode(), 'La cuenta de prueba no pudo ingresar');
        $this->assertNotSame('/ingreso', $this->rutaDe($respuesta), 'La cuenta de prueba no pudo ingresar');
        $this->jarras[$this->actual] = $this->galleta;
    }

    /**
     * Una persona sin sesión (navegador nuevo).
     */
    protected function anonimo(): void
    {
        $this->guardarJarra();
        $this->actual = null;
        $this->galleta = [];
        unset($this->tokens[0]);
    }

    /**
     * Descarta cookies y tokens de todas las personas. Hace falta después de saltar días con el reloj:
     * la sesión vieja vence y como() tiene que ingresar de nuevo.
     */
    protected function olvidarSesiones(): void
    {
        $this->jarras = [];
        $this->tokens = [];
        $this->actual = null;
        $this->galleta = [];
    }

    private function guardarJarra(): void
    {
        if ($this->actual !== null) {
            $this->jarras[$this->actual] = $this->galleta;
        }
    }

    /**
     * Token CSRF de la persona actual (se pide una vez y se reutiliza).
     */
    protected function token(): string
    {
        $clave = $this->actual ?? 0;
        if (! isset($this->tokens[$clave])) {
            $token = null;
            foreach (['/', '/ingreso', '/mis-inscripciones', '/amigos'] as $pagina) {
                $token = $this->tokenDe((string) $this->pedir('GET', $pagina)->getContent());
                if ($token !== null) {
                    break;
                }
            }
            if ($token === null) {
                $this->fail('Ninguna página trae un formulario con el campo _token para esta persona.');
            }
            $this->tokens[$clave] = $token;
        }

        return $this->tokens[$clave];
    }

    /**
     * POST con el token de la persona actual.
     *
     * @param  array<string, mixed>  $datos
     */
    protected function accion(string $ruta, array $datos = []): TestResponse
    {
        return $this->pedir('POST', $ruta, $datos + ['_token' => $this->token()]);
    }

    /**
     * POST sin _token.
     *
     * @param  array<string, mixed>  $datos
     */
    protected function sinToken(string $ruta, array $datos = []): TestResponse
    {
        return $this->pedir('POST', $ruta, $datos);
    }

    protected function pagina(string $ruta): TestResponse
    {
        return $this->pedir('GET', $ruta);
    }

    /**
     * Sigue la redirección de una respuesta (así se leen los mensajes que dejó el servidor).
     */
    protected function seguir(TestResponse $respuesta): TestResponse
    {
        $ruta = $this->rutaDe($respuesta);
        $this->assertNotNull($ruta, 'La respuesta ('.$respuesta->getStatusCode().') no redirige');

        return $this->pedir('GET', $ruta);
    }

    /**
     * La persona envía una solicitud con los campos dados (apodo o codigo).
     *
     * @param  array<string, mixed>  $campos
     */
    protected function solicitar(User $desde, array $campos): TestResponse
    {
        $this->como($desde);

        return $this->accion('/amigos/solicitudes', $campos);
    }

    protected function amigosDe(User $usuario): string
    {
        $this->como($usuario);

        return (string) $this->pagina('/amigos')->getContent();
    }

    // ---- Comprobaciones de respuesta ----

    /**
     * Éxito: 302 a $ruta y, al seguirla, el aviso (data-aviso) con el texto del contrato. Devuelve la página.
     */
    protected function assertExito(TestResponse $respuesta, string $ruta, string $mensaje): TestResponse
    {
        $this->assertSame(302, $respuesta->getStatusCode(), 'Se esperaba una redirección de éxito: '.$this->resumen($respuesta));
        $this->assertSame($ruta, $this->rutaDe($respuesta));
        $pagina = $this->seguir($respuesta);
        $html = (string) $pagina->getContent();
        $this->assertStringContainsString('data-aviso', $html, 'Falta el aviso (data-aviso)');
        $this->assertStringContainsString($mensaje, $this->textoVisible($html));

        return $pagina;
    }

    /**
     * Error de campo: 302 a $ruta y, al seguirla, el data-error con el código del contrato.
     */
    protected function assertErrorEn(TestResponse $respuesta, string $ruta, string $codigo): TestResponse
    {
        $this->assertSame(302, $respuesta->getStatusCode(), "Se esperaba 302 con {$codigo}: ".$this->resumen($respuesta));
        $this->assertSame($ruta, $this->rutaDe($respuesta));
        $pagina = $this->seguir($respuesta);
        $this->assertTieneError((string) $pagina->getContent(), $codigo);

        return $pagina;
    }

    /**
     * Error de campo cuando el contrato no dice a qué página vuelve: 302 y, al seguirla, el data-error.
     */
    protected function assertErrorRedirigido(TestResponse $respuesta, string $codigo): TestResponse
    {
        $this->assertSame(302, $respuesta->getStatusCode(), "Se esperaba 302 con {$codigo}: ".$this->resumen($respuesta));
        $pagina = $this->seguir($respuesta);
        $this->assertTieneError((string) $pagina->getContent(), $codigo);

        return $pagina;
    }

    /**
     * Error de negocio: la misma página (sin redirigir) con el data-error.
     */
    protected function assertConflicto(TestResponse $respuesta, string $codigo, int $http = 409): void
    {
        $this->assertSame($http, $respuesta->getStatusCode(), "Se esperaba {$http} con {$codigo}: ".$this->resumen($respuesta));
        $this->assertNull($respuesta->headers->get('Location'), 'Un error de negocio no redirige');
        $this->assertTieneError((string) $respuesta->getContent(), $codigo);
    }

    protected function assertTieneError(string $html, string $codigo): void
    {
        $this->assertMatchesRegularExpression('/data-error\s*=\s*["\']'.preg_quote($codigo, '/').'["\']/', $html, "Falta data-error=\"{$codigo}\"");
    }

    protected function assertSinError(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('/data-error\s*=/', $html, 'No debería haber ningún mensaje de error');
    }

    protected function assertNoExiste(TestResponse $respuesta): void
    {
        $this->assertSame(404, $respuesta->getStatusCode(), 'Se esperaba 404: '.$this->resumen($respuesta));
        $this->assertStringContainsString(Textos::ERROR_404, $this->textoVisible((string) $respuesta->getContent()));
    }

    protected function assertLimite(TestResponse $respuesta): void
    {
        $this->assertSame(429, $respuesta->getStatusCode(), 'Se esperaba 429: '.$this->resumen($respuesta));
        $this->assertGreaterThanOrEqual(1, $this->reintentoEn($respuesta), 'El 429 trae Retry-After');
        $this->assertLessThanOrEqual(3600, $this->reintentoEn($respuesta));
        $this->assertTieneError((string) $respuesta->getContent(), 'limite_usuario');
    }

    protected function assertSinSesion(TestResponse $respuesta): void
    {
        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/ingreso', $this->rutaDe($respuesta));
    }

    private function resumen(TestResponse $respuesta): string
    {
        return 'HTTP '.$respuesta->getStatusCode().' '.mb_substr($this->textoVisible((string) $respuesta->getContent()), 0, 160);
    }

    /**
     * Texto del aviso (data-aviso) de una página, o '' si no hay.
     */
    protected function avisoDe(string $html): string
    {
        if (preg_match('/data-aviso\s*=\s*"([^"]+)"/', $html, $m) === 1) {
            return html_entity_decode($m[1]);
        }
        if (preg_match('/<([a-z0-9]+)\b[^>]*\bdata-aviso\b[^>]*>(.*?)<\/\1>/is', $html, $m) === 1) {
            return $this->textoVisible($m[2]);
        }

        return '';
    }

    /**
     * Mensaje de error (texto del elemento con data-error) de una página, o '' si no hay.
     */
    protected function textoDeError(string $html): string
    {
        if (preg_match('/<([a-z0-9]+)\b[^>]*\bdata-error\b[^>]*>(.*?)<\/\1>/is', $html, $m) === 1) {
            return $this->textoVisible($m[2]);
        }

        return '';
    }

    // ---- Base de datos: personas, amistades y bloqueos ----

    /**
     * @return list<User>
     */
    protected function usuarios(int $cantidad): array
    {
        return User::factory()->count($cantidad)->create()->all();
    }

    protected function persona(string $apodo): User
    {
        return $this->usuario(['apodo' => $apodo]);
    }

    protected function amistad(User $solicitante, User $destinatario, string $estado = 'aceptada', ?Carbon $respondida = null): int
    {
        return (int) DB::table('amistades')->insertGetId([
            'solicitante_id' => $solicitante->id,
            'destinatario_id' => $destinatario->id,
            'estado' => $estado,
            'creada_en' => Carbon::now('UTC'),
            'respondida_en' => $estado === 'pendiente' ? null : ($respondida ?? Carbon::now('UTC')),
        ]);
    }

    protected function bloqueo(User $bloqueador, User $bloqueado): int
    {
        return (int) DB::table('bloqueos')->insertGetId([
            'bloqueador_id' => $bloqueador->id,
            'bloqueado_id' => $bloqueado->id,
            'creado_en' => Carbon::now('UTC'),
        ]);
    }

    protected function filaAmistad(User $a, User $b): ?object
    {
        return DB::table('amistades')
            ->whereRaw('LEAST(solicitante_id, destinatario_id) = ? AND GREATEST(solicitante_id, destinatario_id) = ?', [min($a->id, $b->id), max($a->id, $b->id)])
            ->first();
    }

    protected function cantidadAmistades(): int
    {
        return DB::table('amistades')->count();
    }

    protected function cantidadBloqueos(): int
    {
        return DB::table('bloqueos')->count();
    }

    /**
     * Crea $cantidad personas y las hace amigas (amistad aceptada) de $de.
     *
     * @return list<User>
     */
    protected function hacerAmigos(User $de, int $cantidad): array
    {
        $amigos = $this->usuarios($cantidad);
        $filas = [];
        foreach ($amigos as $amigo) {
            $filas[] = ['solicitante_id' => $de->id, 'destinatario_id' => $amigo->id, 'estado' => 'aceptada', 'creada_en' => Carbon::now('UTC'), 'respondida_en' => Carbon::now('UTC')];
        }
        DB::table('amistades')->insert($filas);

        return $amigos;
    }

    protected function ponerCodigo(User $usuario, string $codigo): void
    {
        DB::table('users')->where('id', $usuario->id)->update(['codigo_amigo' => $codigo]);
    }

    protected function codigoDe(User $usuario): ?string
    {
        $codigo = DB::table('users')->where('id', $usuario->id)->value('codigo_amigo');

        return $codigo === null ? null : (string) $codigo;
    }

    // ---- Base de datos: torneos e inscripciones ----

    protected function ahora(): Carbon
    {
        return Carbon::now('UTC');
    }

    /**
     * Torneo ficticio con las columnas de la sección 5.1.
     * Opciones: titulares (1), suplente (false), cupo (16, null = sin cupo), cierre (mañana; null = no habilitada),
     * inicio (fecha_inicio, dentro de 10 días), reglamento (true: crea la versión 1 vigente).
     *
     * @param  array<string, mixed>  $opciones
     */
    protected function torneo(array $opciones = []): Torneo
    {
        $inicio = $opciones['inicio'] ?? $this->ahora()->addDays(10)->toDateString();
        $torneo = Torneo::factory()->create(['fecha_inicio' => $inicio]);
        $cierre = array_key_exists('cierre', $opciones) ? $opciones['cierre'] : $this->ahora()->addDay();
        DB::table('torneos')->where('id', $torneo->id)->update([
            'titulares_por_equipo' => $opciones['titulares'] ?? 1,
            'permite_suplente' => $opciones['suplente'] ?? false,
            'cupo_equipos' => array_key_exists('cupo', $opciones) ? $opciones['cupo'] : 16,
            'cierre_inscripcion' => $cierre,
        ]);
        if ($opciones['reglamento'] ?? true) {
            Reglamento::factory()->create(['torneo_id' => $torneo->id, 'version' => 1, 'vigente' => true]);
        }

        return $torneo->refresh();
    }

    protected function reglamentoVigenteDe(Torneo $torneo): ?int
    {
        $id = DB::table('reglamentos')->where('torneo_id', $torneo->id)->where('vigente', true)->value('id');

        return $id === null ? null : (int) $id;
    }

    protected function rutaInscripcion(Torneo $torneo): string
    {
        return '/torneos/'.$torneo->slug.'/inscripcion';
    }

    protected function titularesDe(Torneo $torneo): int
    {
        return (int) DB::table('torneos')->where('id', $torneo->id)->value('titulares_por_equipo');
    }

    protected function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    protected function nombreNuevo(): string
    {
        return 'Equipo Ficticio '.(++self::$contador);
    }

    /**
     * Campos del formulario de inscripción. Un valor null en $cambios quita el campo.
     *
     * @param  list<User|int>  $integrantes
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosInscripcion(Torneo $torneo, array $integrantes = [], array $cambios = []): array
    {
        $datos = ['reglamento_version' => 1, 'acepta_reglamento' => '1', 'clave_envio' => $this->uuidV4()];
        if ($this->titularesDe($torneo) > 1) {
            $datos['nombre_equipo'] = $this->nombreNuevo();
        }
        if ($integrantes !== []) {
            $datos['integrantes'] = array_map(fn ($u) => $u instanceof User ? $u->id : $u, $integrantes);
        }
        $datos = array_merge($datos, $cambios);

        return array_filter($datos, fn ($valor) => $valor !== null);
    }

    /**
     * El capitán envía el formulario de inscripción.
     *
     * @param  list<User|int>  $integrantes
     * @param  array<string, mixed>  $cambios
     */
    protected function inscribir(User $capitan, Torneo $torneo, array $integrantes = [], array $cambios = []): TestResponse
    {
        $this->como($capitan);

        return $this->accion($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo, $integrantes, $cambios));
    }

    /**
     * Inserta una inscripción (y sus integrantes si está activa) sin pasar por el formulario. Devuelve su número.
     *
     * @param  list<User>  $titulares
     * @param  array<string, mixed>  $extra  Columnas de inscripciones que se pisan.
     */
    protected function equipoDirecto(Torneo $torneo, User $capitan, array $titulares = [], ?User $suplente = null, string|false|null $nombre = false, string $estado = 'activa', array $extra = []): int
    {
        if ($nombre === false) {
            $nombre = $this->titularesDe($torneo) > 1 ? $this->nombreNuevo() : null;
        }
        $ahora = Carbon::now('UTC');
        $id = (int) DB::table('inscripciones')->insertGetId($extra + [
            'torneo_id' => $torneo->id,
            'capitan_id' => $capitan->id,
            'nombre_equipo' => $nombre,
            'nombre_clave' => $nombre === null ? null : mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $nombre))),
            'estado' => $estado,
            'reglamento_id' => $this->reglamentoVigenteDe($torneo),
            'reglamento_aceptado_en' => $ahora,
            'clave_envio' => $this->uuidV4(),
            'creada_en' => $ahora,
            'baja_en' => $estado === 'baja' ? $ahora : null,
        ]);
        if ($estado === 'activa') {
            $filas = [['inscripcion_id' => $id, 'torneo_id' => $torneo->id, 'cuenta_id' => $capitan->id, 'rol' => 'capitan', 'creado_en' => $ahora]];
            foreach ($titulares as $titular) {
                $filas[] = ['inscripcion_id' => $id, 'torneo_id' => $torneo->id, 'cuenta_id' => $titular->id, 'rol' => 'titular', 'creado_en' => $ahora];
            }
            if ($suplente !== null) {
                $filas[] = ['inscripcion_id' => $id, 'torneo_id' => $torneo->id, 'cuenta_id' => $suplente->id, 'rol' => 'suplente', 'creado_en' => $ahora];
            }
            DB::table('integrantes')->insert($filas);
        }

        return $id;
    }

    /**
     * Equipo completo y amistades aceptadas del capitán con cada integrante.
     *
     * @return array{capitan: User, titulares: list<User>, suplente: ?User, inscripcion: int, nombre: string}
     */
    protected function equipoCompleto(Torneo $torneo, bool $conSuplente = true, ?User $capitan = null, ?string $nombre = null): array
    {
        $capitan ??= $this->usuario();
        $titulares = $this->hacerAmigos($capitan, $this->titularesDe($torneo) - 1);
        $suplente = $conSuplente ? $this->hacerAmigos($capitan, 1)[0] : null;
        $nombre ??= $this->nombreNuevo();
        $inscripcion = $this->equipoDirecto($torneo, $capitan, $titulares, $suplente, $nombre);

        return ['capitan' => $capitan, 'titulares' => $titulares, 'suplente' => $suplente, 'inscripcion' => $inscripcion, 'nombre' => $nombre];
    }

    /**
     * Capitán nuevo con $cantidad amigos aceptados, listo para inscribirse.
     *
     * @return array{0: User, 1: list<User>}
     */
    protected function capitanConAmigos(int $cantidad): array
    {
        $capitan = $this->usuario();

        return [$capitan, $this->hacerAmigos($capitan, $cantidad)];
    }

    /**
     * @return list<object>
     */
    protected function integrantesDe(int $inscripcion): array
    {
        return DB::table('integrantes')->where('inscripcion_id', $inscripcion)->orderBy('id')->get()->all();
    }

    /**
     * @return array<int, string> cuenta_id => rol
     */
    protected function rolesDe(int $inscripcion): array
    {
        return DB::table('integrantes')->where('inscripcion_id', $inscripcion)->orderBy('id')->pluck('rol', 'cuenta_id')->map(fn ($r) => (string) $r)->all();
    }

    protected function inscripcion(int $id): ?object
    {
        return DB::table('inscripciones')->where('id', $id)->first();
    }

    protected function activas(?Torneo $torneo = null): int
    {
        $consulta = DB::table('inscripciones')->where('estado', 'activa');
        if ($torneo !== null) {
            $consulta->where('torneo_id', $torneo->id);
        }

        return $consulta->count();
    }

    /**
     * Fotografía de las tablas de este contrato, para comprobar que "no cambió nada".
     */
    protected function fotoDeLasTablas(): string
    {
        $texto = '';
        foreach (['amistades', 'bloqueos', 'inscripciones', 'integrantes'] as $tabla) {
            foreach (DB::table($tabla)->orderBy('id')->get() as $fila) {
                $texto .= $tabla.json_encode($fila, JSON_UNESCAPED_UNICODE)."\n";
            }
        }

        return $texto;
    }

    protected function afirmarQueLaBaseRechaza(callable $insercion, string $que): void
    {
        try {
            $insercion();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail("La base aceptó algo que debía rechazar: {$que}");
    }

    // ---- Procesos separados ----

    /**
     * Cuenta ficticia de la factory, para que un proceso hijo ingrese con ella.
     *
     * @return array{correo: string, contrasena: string}
     */
    protected function cuentaDe(User $usuario): array
    {
        return ['correo' => (string) $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $buscar  Textos que se buscan en la página final.
     * @return array<string, mixed>
     */
    protected function pedidoPost(string $ruta, array $datos = [], string $etiqueta = '', int $cuenta = 0, array $buscar = []): array
    {
        return ['metodo' => 'POST', 'ruta' => $ruta, 'datos' => $datos, 'etiqueta' => $etiqueta, 'cuenta' => $cuenta, 'buscar' => $buscar];
    }

    /**
     * Un proceso por trabajo; todos arrancan a la vez. Devuelve todos los resultados, con el proceso de cada uno.
     *
     * @param  list<array<string, mixed>>  $trabajos
     * @return list<array<string, mixed>>
     */
    protected function lanzar(array $trabajos): array
    {
        $salidas = Lanzador::ejecutar($this->app, $trabajos);

        $resultados = [];
        foreach ($salidas as $indice => $salida) {
            $this->assertNull($salida['error'], "El proceso {$indice} no pudo prepararse: ".var_export($salida['error'], true));
            $this->assertNotEmpty($salida['resultados'], "El proceso {$indice} no devolvió resultados (código ".var_export($salida['codigo'], true).'): '.substr($salida['errores'], 0, 300));
            foreach ($salida['resultados'] as $resultado) {
                $resultados[] = ['proceso' => $indice] + $resultado;
            }
        }
        $this->assertSinError500($resultados);

        return $resultados;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    protected function assertSinError500(array $resultados): void
    {
        foreach ($resultados as $r) {
            $this->assertNotSame(500, $r['estado'], 'Ninguna respuesta puede ser 500 ('.json_encode($r['etiqueta']).')');
            if ($r['estado'] === 503) {
                $this->assertSame('5', (string) $r['reintento'], 'Un 503 ocupado trae Retry-After: 5');
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return array<int, int> estado => cantidad
     */
    protected function contarEstados(array $resultados): array
    {
        $cuenta = [];
        foreach ($resultados as $r) {
            $cuenta[$r['estado']] = ($cuenta[$r['estado']] ?? 0) + 1;
        }
        ksort($cuenta);

        return $cuenta;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return list<array<string, mixed>>
     */
    protected function conEstado(array $resultados, int $estado, ?string $error = null): array
    {
        return array_values(array_filter($resultados, fn ($r) => $r['estado'] === $estado && ($error === null || in_array($error, $r['errores'], true))));
    }
}
