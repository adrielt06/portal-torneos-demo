<?php

namespace Tests\Feature\Amistades;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Textos;

/**
 * Criterios 20 a 26, 30, 63 y 64 de amistades-e-inscripcion.md: objetos ajenos, roles, asignación masiva,
 * límites por cuenta, CSRF, base caída y datos que nunca deben salir. La simultaneidad está en ConcurrenciaAmistadesTest.
 */
class AmistadesSeguridadTest extends CasoDeAmistades
{
    // ---- 20 a 22 ----

    public function test_criterio_20_un_tercero_recibe_404_igual_que_con_un_numero_inexistente_y_la_fila_no_cambia(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $c = $this->persona('Tercera Ficticia');
        $id = $this->amistad($a, $b, 'pendiente');
        $antes = $this->fotoDeLasTablas();

        $this->como($c);
        foreach (['aceptar', 'rechazar', 'cancelar'] as $accion) {
            $ajena = $this->accion("/amigos/solicitudes/{$id}/{$accion}");
            $inexistente = $this->accion("/amigos/solicitudes/999999999/{$accion}");
            $this->assertNoExiste($ajena);
            $this->assertNoExiste($inexistente);
            $this->assertSame($this->textoVisible((string) $inexistente->getContent()), $this->textoVisible((string) $ajena->getContent()), "{$accion}: mismo cuerpo que un número inexistente");
        }
        $ajena = $this->accion("/amigos/{$id}/eliminar");
        $inexistente = $this->accion('/amigos/999999999/eliminar');
        $this->assertNoExiste($ajena);
        $this->assertSame($this->textoVisible((string) $inexistente->getContent()), $this->textoVisible((string) $ajena->getContent()));

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_21_el_solicitante_no_puede_aceptar_ni_rechazar_y_el_destinatario_no_puede_cancelar(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'pendiente');
        $antes = $this->fotoDeLasTablas();

        $this->como($a);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$id}/aceptar"), 'sin_permiso', 403);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$id}/rechazar"), 'sin_permiso', 403);
        $this->como($b);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$id}/cancelar"), 'sin_permiso', 403);

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function numerosInvalidos(): array
    {
        return ['letras' => ['abc'], 'negativo' => ['-1'], 'cero' => ['0'], 'decimal' => ['1.5']];
    }

    #[DataProvider('numerosInvalidos')]
    public function test_criterio_22_un_numero_que_no_es_entero_positivo_da_404_en_todas_las_rutas_con_numero(string $numero): void
    {
        $a = $this->persona('Alfa Ficticia');
        $this->como($a);

        foreach ([
            "/amigos/solicitudes/{$numero}/aceptar", "/amigos/solicitudes/{$numero}/rechazar", "/amigos/solicitudes/{$numero}/cancelar",
            "/amigos/{$numero}/eliminar", "/amigos/solicitudes/{$numero}/bloquear", "/amigos/{$numero}/bloquear",
            "/amigos/bloqueos/{$numero}/desbloquear",
        ] as $ruta) {
            $this->assertNoExiste($this->accion($ruta));
        }
    }

    // ---- 23 ----

    public function test_criterio_23_los_campos_de_asignacion_masiva_se_ignoran(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $c = $this->persona('Tercera Ficticia');

        $respuesta = $this->solicitar($a, [
            'apodo' => $b->apodo,
            'solicitante_id' => $c->id,
            'destinatario_id' => $c->id,
            'estado' => 'aceptada',
            'respondida_en' => '2026-01-01 00:00:00',
            'creada_en' => '2020-01-01 00:00:00',
        ]);

        $this->assertExito($respuesta, '/amigos', 'Solicitud enviada.');
        $this->assertSame(1, $this->cantidadAmistades());
        $fila = DB::table('amistades')->first();
        $this->assertSame([$a->id, $b->id, 'pendiente', null], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado, $fila->respondida_en]);
        $this->assertGreaterThanOrEqual(Carbon::parse('2026-12-07 00:00:00', 'UTC')->timestamp, Carbon::parse($fila->creada_en)->timestamp, 'creada_en lo pone el servidor');
    }

    // ---- 24 a 26 ----

    public function test_criterio_24_el_pedido_11_de_envio_en_la_hora_da_429_cuenta_los_invalidos_y_no_afecta_a_otra_cuenta(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $destinos = $this->usuarios(6);
        $otra = $this->persona('Otra Cuenta Ficticia');

        for ($i = 0; $i < 5; $i++) {
            $this->assertErrorEn($this->solicitar($a, ['apodo' => 'Ab']), '/amigos', 'apodo_invalido');
            $this->assertExito($this->solicitar($a, ['apodo' => $destinos[$i]->apodo]), '/amigos', 'Solicitud enviada.');
        }
        $this->assertSame(5, $this->cantidadAmistades());

        $bloqueado = $this->solicitar($a, ['apodo' => $destinos[5]->apodo]);

        $this->assertLimite($bloqueado);
        $this->assertSame(5, $this->cantidadAmistades(), 'El pedido 11 no crea filas');
        $this->assertNull($this->filaAmistad($a, $destinos[5]));
        $this->assertExito($this->solicitar($otra, ['apodo' => $destinos[5]->apodo]), '/amigos', 'Solicitud enviada.');
    }

    public function test_criterio_24_la_ventana_de_envios_se_reinicia_pasada_la_hora(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $destino = $this->persona('Jugador Ficticio');
        for ($i = 0; $i < 10; $i++) {
            $this->solicitar($a, ['apodo' => 'Ab']);
        }
        $this->assertLimite($this->solicitar($a, ['apodo' => $destino->apodo]));

        $this->travelTo($inicio->copy()->addMinutes(61));

        $this->assertExito($this->solicitar($a, ['apodo' => $destino->apodo]), '/amigos', 'Solicitud enviada.');
    }

    /**
     * @return list<string>
     */
    private function rutasDeAccionInexistentes(): array
    {
        return [
            '/amigos/solicitudes/999999999/aceptar', '/amigos/solicitudes/999999999/rechazar', '/amigos/solicitudes/999999999/cancelar',
            '/amigos/999999999/eliminar', '/amigos/solicitudes/999999999/bloquear', '/amigos/999999999/bloquear',
            '/amigos/bloqueos/999999999/desbloquear',
        ];
    }

    public function test_criterio_25_la_accion_61_de_la_hora_da_429_y_las_anteriores_pasan_el_limite(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $destino = $this->persona('Jugador Ficticio');
        $rutas = $this->rutasDeAccionInexistentes();
        $this->como($a);

        for ($i = 0; $i < 60; $i++) {
            $respuesta = $this->accion($rutas[$i % count($rutas)]);
            $this->assertNoExiste($respuesta);
        }

        $this->assertLimite($this->accion($rutas[0]));
        $this->assertLimite($this->accion('/amigos/bloqueos/999999999/desbloquear'));
        $this->assertExito($this->solicitar($a, ['apodo' => $destino->apodo]), '/amigos', 'Solicitud enviada.');

        $this->travelTo($inicio->copy()->addMinutes(61));
        $this->assertNoExiste($this->accion($rutas[0]));
    }

    public function test_criterio_26_un_pedido_sin_token_da_419_y_no_suma_en_ningun_contador(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $torneo = $this->torneo();
        $rutas = $this->rutasDeAccionInexistentes();
        $this->como($a);
        $this->token();

        for ($i = 0; $i < 70; $i++) {
            $this->assertSame(419, $this->sinToken($rutas[$i % count($rutas)])->getStatusCode());
        }
        for ($i = 0; $i < 25; $i++) {
            $this->assertSame(419, $this->sinToken('/amigos/solicitudes', ['apodo' => 'Ab'])->getStatusCode());
            $this->assertSame(419, $this->sinToken($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo))->getStatusCode());
        }

        for ($i = 0; $i < 60; $i++) {
            $this->assertNoExiste($this->accion($rutas[$i % count($rutas)]));
        }
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(302, $this->accion('/amigos/solicitudes', ['apodo' => 'Ab'])->getStatusCode(), 'Envío '.($i + 1).' pasa el límite');
            $this->assertSame(302, $this->accion($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo, [], ['clave_envio' => null]))->getStatusCode(), 'Inscripción '.($i + 1).' pasa el límite');
        }
    }

    // ---- 30 y 64 ----

    public function test_criterio_30_con_la_base_caida_las_rutas_dan_503_con_el_mensaje_fijo_y_sin_texto_de_excepcion(): void
    {
        config(['app.debug' => false]);
        $a = $this->persona('Alfa Ficticia');
        $torneo = $this->torneo(['titulares' => 2]);
        $this->como($a);
        $token = $this->token();
        $prohibidos = ['SQLSTATE', 'Connection refused', 'could not connect', 'PDOException', 'QueryException', '127.0.0.1', 'Stack trace', 'Illuminate\\'];
        $this->romperBase();

        $respuestas = [
            'GET /amigos' => $this->pedir('GET', '/amigos'),
            'GET /mis-inscripciones' => $this->pedir('GET', '/mis-inscripciones'),
            'GET inscripción' => $this->pedir('GET', $this->rutaInscripcion($torneo)),
            'POST enviar' => $this->pedir('POST', '/amigos/solicitudes', ['apodo' => 'Jugador Ficticio', '_token' => $token]),
            'POST aceptar' => $this->pedir('POST', '/amigos/solicitudes/1/aceptar', ['_token' => $token]),
            'POST eliminar' => $this->pedir('POST', '/amigos/1/eliminar', ['_token' => $token]),
            'POST bloquear' => $this->pedir('POST', '/amigos/1/bloquear', ['_token' => $token]),
            'POST desbloquear' => $this->pedir('POST', '/amigos/bloqueos/1/desbloquear', ['_token' => $token]),
            'POST inscribir' => $this->pedir('POST', $this->rutaInscripcion($torneo), ['reglamento_version' => 1, 'acepta_reglamento' => '1', 'clave_envio' => $this->uuidV4(), '_token' => $token]),
            'POST baja' => $this->pedir('POST', '/inscripciones/1/baja', ['confirmar' => '1', '_token' => $token]),
            'POST salir' => $this->pedir('POST', '/inscripciones/1/salir', ['confirmar' => '1', '_token' => $token]),
        ];

        foreach ($respuestas as $nombre => $respuesta) {
            $this->assertSame(503, $respuesta->getStatusCode(), $nombre);
            $html = (string) $respuesta->getContent();
            $this->assertStringContainsString(Textos::BASE_CAIDA, $this->textoVisible($html), $nombre);
            foreach ($prohibidos as $texto) {
                $this->assertStringNotContainsString($texto, $html, "{$nombre} muestra «{$texto}»");
            }
        }
    }

    // ---- 63 ----

    public function test_criterio_63_ninguna_respuesta_de_estas_rutas_trae_correo_hash_ni_fecha_de_nacimiento(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $c = $this->persona('Tercera Ficticia');
        $hashes = array_map(fn ($u) => (string) DB::table('users')->where('id', $u->id)->value('password'), [$a, $b, $c]);

        $html = [];
        $remitir = function ($respuesta) use (&$html): void {
            $html[] = (string) $respuesta->getContent();
            if ($respuesta->headers->get('Location') !== null) {
                $html[] = (string) $this->seguir($respuesta)->getContent();
            }
        };
        $remitir($this->solicitar($a, ['apodo' => $b->apodo]));
        $id = (int) $this->filaAmistad($a, $b)->id;
        $this->como($b);
        $remitir($this->accion("/amigos/solicitudes/{$id}/aceptar"));
        $remitir($this->inscribir($a, $torneo, [$b]));
        $html[] = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();
        $html[] = (string) $this->pagina('/mis-inscripciones')->getContent();
        $this->como($b);
        $html[] = (string) $this->pagina('/mis-inscripciones')->getContent();
        $html[] = (string) $this->pagina('/amigos')->getContent();
        $this->como($c);
        $html[] = (string) $this->pagina('/amigos')->getContent();
        $this->anonimo();
        $html[] = (string) $this->pagina('/torneos/'.$torneo->slug)->getContent();

        $todo = implode("\n", $html);
        foreach ([$a, $b, $c] as $persona) {
            $this->assertStringNotContainsString($persona->correo, $todo, 'Ninguna respuesta trae un correo');
        }
        foreach ($hashes as $hash) {
            $this->assertNotSame('', $hash);
            $this->assertStringNotContainsString($hash, $todo, 'Ninguna respuesta trae un hash');
        }
        $this->assertStringNotContainsString('fecha_nacimiento', $todo);
    }
}
