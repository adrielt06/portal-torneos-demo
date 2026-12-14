<?php

namespace Tests\Feature\Amistades;

use App\Models\Articulo;
use App\Models\Reglamento;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 31 a 47 de amistades-e-inscripcion.md (inscripción de equipos con cupo) y la parte secuencial del 48.
 * La simultaneidad (48 a 52) está en ConcurrenciaAmistadesTest.
 */
class InscripcionTest extends CasoDeAmistades
{
    // ---- 31 ----

    public function test_criterio_31_sin_sesion_los_get_redirigen_el_post_sin_token_da_419_y_con_token_redirige_a_ingreso(): void
    {
        $torneo = $this->torneo(['titulares' => 2]);
        $this->anonimo();

        $this->assertSinSesion($this->pagina($this->rutaInscripcion($torneo)));
        $this->assertSinSesion($this->pagina('/mis-inscripciones'));
        $this->assertSame(419, $this->sinToken($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo))->getStatusCode());
        $this->assertSinSesion($this->accion($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo)));
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_31_un_slug_inexistente_con_sesion_da_404_en_get_y_en_post(): void
    {
        $this->como($this->usuario());

        $this->assertNoExiste($this->pagina('/torneos/no-existe-ficticio/inscripcion'));
        $this->assertNoExiste($this->accion('/torneos/no-existe-ficticio/inscripcion', ['reglamento_version' => 1, 'acepta_reglamento' => '1', 'clave_envio' => $this->uuidV4()]));
    }

    // ---- 32 ----

    public function test_criterio_32_torneo_individual_abierto_muestra_formulario_sin_nombre_ni_integrantes_y_la_inscripcion_se_crea(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 16]);
        $capitan = $this->usuario();
        $this->como($capitan);

        $formulario = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();

        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']abierta["\']/', $formulario);
        $this->assertDoesNotMatchRegularExpression('/name\s*=\s*["\']nombre_equipo["\']/', $formulario, 'En un individual no se pide nombre');
        $this->assertDoesNotMatchRegularExpression('/name\s*=\s*["\']integrantes/', $formulario, 'En un individual no se piden amigos');
        $this->assertMatchesRegularExpression('/name\s*=\s*["\']clave_envio["\']/', $formulario);

        $respuesta = $this->accion($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo));

        $this->assertExito($respuesta, $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, DB::table('inscripciones')->count());
        $fila = DB::table('inscripciones')->first();
        $this->assertSame([$torneo->id, $capitan->id, 'activa', null, null], [$fila->torneo_id, $fila->capitan_id, $fila->estado, $fila->nombre_equipo, $fila->nombre_clave]);
        $this->assertSame([$capitan->id => 'capitan'], $this->rolesDe((int) $fila->id));
        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']inscripto["\']/', (string) $this->pagina($this->rutaInscripcion($torneo))->getContent());
    }

    public function test_criterio_32_cada_carga_del_formulario_trae_una_clave_envio_uuid_v4_distinta(): void
    {
        $torneo = $this->torneo();
        $this->como($this->usuario());
        $claves = [];

        for ($i = 0; $i < 2; $i++) {
            $html = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();
            $encontrada = preg_match('/<input[^>]*name\s*=\s*["\']clave_envio["\'][^>]*value\s*=\s*["\']([^"\']+)["\']/i', $html, $m) === 1
                || preg_match('/<input[^>]*value\s*=\s*["\']([^"\']+)["\'][^>]*name\s*=\s*["\']clave_envio["\']/i', $html, $m) === 1;
            $this->assertTrue($encontrada, 'El formulario trae clave_envio con valor');
            $claves[] = $m[1];
        }

        foreach ($claves as $clave) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $clave);
        }
        $this->assertNotSame($claves[0], $claves[1]);
    }

    // ---- 33 ----

    public function test_criterio_33_equipo_3_contra_3_con_suplente_crea_cuatro_integrantes_con_sus_roles_y_el_publico_los_ve(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(3);
        [$t1, $t2, $suplente] = $amigos;

        $respuesta = $this->inscribir($capitan, $torneo, [$t1, $t2], ['nombre_equipo' => 'Los Ficticios', 'suplente' => $suplente->id]);

        $this->assertExito($respuesta, $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $fila = DB::table('inscripciones')->first();
        $this->assertSame('Los Ficticios', $fila->nombre_equipo);
        $this->assertSame(
            [$capitan->id => 'capitan', $t1->id => 'titular', $t2->id => 'titular', $suplente->id => 'suplente'],
            $this->rolesDe((int) $fila->id)
        );
        $this->anonimo();
        $publico = $this->textoVisible((string) $this->pagina('/torneos/'.$torneo->slug)->getContent());
        $this->assertStringContainsString('Los Ficticios', $publico);
        foreach ([$capitan, $t1, $t2, $suplente] as $persona) {
            $this->assertStringContainsString($persona->apodo, $publico, 'La ficha pública muestra los apodos');
        }
    }

    // ---- 34 a 36 ----

    public function test_criterio_34_cantidad_de_integrantes_distinta_de_la_pedida_da_integrantes_cantidad_con_el_numero_correcto(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(3);

        foreach ([[$amigos[0]], $amigos, []] as $elegidos) {
            $pagina = $this->assertErrorEn($this->inscribir($capitan, $torneo, $elegidos), $this->rutaInscripcion($torneo), 'integrantes_cantidad');
            $this->assertStringContainsString('Elegí exactamente 2 amigos para completar el equipo.', $this->textoVisible((string) $pagina->getContent()));
        }
        $this->assertSame(0, DB::table('inscripciones')->count());
        $this->assertSame(0, DB::table('integrantes')->count());
    }

    public function test_criterio_34_con_mas_de_10_integrantes_se_rechaza_sin_consultar_inscripciones_ni_bloquear(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(11);
        $this->como($capitan);
        $this->token();
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = strtolower($consulta->sql);
        });

        $respuesta = $this->accion($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo, $amigos));

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertNotEmpty($consultas, 'El oyente de consultas funciona');
        foreach ($consultas as $sql) {
            $this->assertStringNotContainsString('inscripciones', $sql, 'No consulta inscripciones');
            $this->assertStringNotContainsString('integrantes', $sql, 'No consulta integrantes');
            $this->assertStringNotContainsString('amistades', $sql, 'No consulta amistades');
            $this->assertStringNotContainsString('for update', $sql, 'No bloquea nada');
        }
        $this->assertTieneError((string) $this->seguir($respuesta)->getContent(), 'integrantes_cantidad');
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_35_en_un_individual_integrantes_y_nombre_se_ignoran(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 16]);
        [$capitan, $amigos] = $this->capitanConAmigos(2);

        $respuesta = $this->inscribir($capitan, $torneo, $amigos, ['nombre_equipo' => 'Nombre Ignorado']);

        $this->assertExito($respuesta, $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $fila = DB::table('inscripciones')->first();
        $this->assertNull($fila->nombre_equipo);
        $this->assertSame([$capitan->id => 'capitan'], $this->rolesDe((int) $fila->id));
    }

    public function test_criterio_36_suplente_en_torneo_sin_suplente_da_suplente_no_permitido(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => false, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(3);

        $respuesta = $this->inscribir($capitan, $torneo, [$amigos[0], $amigos[1]], ['suplente' => $amigos[2]->id]);

        $this->assertErrorEn($respuesta, $this->rutaInscripcion($torneo), 'suplente_no_permitido');
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_36_suplente_repetido_entre_los_titulares_y_titular_repetido_dan_integrante_repetido(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(2);

        $this->assertErrorEn($this->inscribir($capitan, $torneo, [$amigos[0], $amigos[1]], ['suplente' => $amigos[0]->id]), $this->rutaInscripcion($torneo), 'integrante_repetido');
        $this->assertErrorEn($this->inscribir($capitan, $torneo, [$amigos[0], $amigos[0]]), $this->rutaInscripcion($torneo), 'integrante_repetido');
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_36_el_capitan_entre_los_elegidos_da_integrante_propio(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(1);

        $respuesta = $this->inscribir($capitan, $torneo, [$capitan, $amigos[0]]);

        $this->assertErrorEn($respuesta, $this->rutaInscripcion($torneo), 'integrante_propio');
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    // ---- 37 ----

    public function test_criterio_37_quien_no_es_amigo_pendiente_rechazado_o_inexistente_da_el_mismo_no_es_amigo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $capitan = $this->usuario();
        [$sinFila, $pendiente, $rechazado] = $this->usuarios(3);
        $this->amistad($capitan, $pendiente, 'pendiente');
        $this->amistad($rechazado, $capitan, 'rechazada');

        $textos = [];
        foreach ([$sinFila->id, $pendiente->id, $rechazado->id, 999999999] as $elegido) {
            $respuesta = $this->inscribir($capitan, $torneo, [$elegido]);
            $this->assertConflicto($respuesta, 'no_es_amigo');
            $textos[] = $this->textoDeError((string) $respuesta->getContent());
        }

        $this->assertCount(1, array_unique($textos), 'El mismo texto en los cuatro casos');
        $this->assertStringContainsString(Mensajes::NO_ES_AMIGO, $textos[0]);
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    // ---- 38 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function nombresInvalidos(): array
    {
        return [
            '2 caracteres' => ['ab'],
            '41 caracteres' => [str_repeat('a', 41)],
            'con etiqueta' => ['Rayo <b>x</b>'],
            'vacío' => [''],
        ];
    }

    #[DataProvider('nombresInvalidos')]
    public function test_criterio_38_un_nombre_de_equipo_invalido_da_nombre_invalido(string $nombre): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(1);

        $respuesta = $this->inscribir($capitan, $torneo, $amigos, ['nombre_equipo' => $nombre]);

        $this->assertErrorEn($respuesta, $this->rutaInscripcion($torneo), 'nombre_invalido');
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_38_los_nombres_de_3_y_de_40_caracteres_se_aceptan_y_los_espacios_se_normalizan(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);

        foreach (['Abc', str_repeat('b', 40), '  Rayo   Veloz '] as $nombre) {
            [$capitan, $amigos] = $this->capitanConAmigos(1);
            $this->assertExito($this->inscribir($capitan, $torneo, $amigos, ['nombre_equipo' => $nombre]), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        }

        $nombres = DB::table('inscripciones')->orderBy('id')->pluck('nombre_equipo')->all();
        $this->assertSame(['Abc', str_repeat('b', 40), 'Rayo Veloz'], $nombres);
        $this->assertSame('rayo veloz', DB::table('inscripciones')->orderByDesc('id')->value('nombre_clave'));
    }

    // ---- 39 ----

    public function test_criterio_39_el_nombre_repetido_en_el_mismo_torneo_da_nombre_repetido_aunque_cambien_mayusculas_o_espacios(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        [$primero, $amigos] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($primero, $torneo, $amigos, ['nombre_equipo' => 'Rayo Veloz']), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        foreach (['RAYO veloz', 'rayo    veloz', ' Rayo Veloz '] as $repetido) {
            [$otro, $amigosDeOtro] = $this->capitanConAmigos(1);
            $this->assertConflicto($this->inscribir($otro, $torneo, $amigosDeOtro, ['nombre_equipo' => $repetido]), 'nombre_repetido');
        }
        $this->assertSame(1, DB::table('inscripciones')->count());
    }

    public function test_criterio_39_el_mismo_nombre_en_otro_torneo_se_acepta_y_tras_la_baja_se_puede_reutilizar(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $otroTorneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        [$primero, $amigos] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($primero, $torneo, $amigos, ['nombre_equipo' => 'Rayo Veloz']), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        [$enOtro, $amigosEnOtro] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($enOtro, $otroTorneo, $amigosEnOtro, ['nombre_equipo' => 'Rayo Veloz']), $this->rutaInscripcion($otroTorneo), Mensajes::INSCRIPCION_OK);

        $id = (int) DB::table('inscripciones')->where('torneo_id', $torneo->id)->value('id');
        $this->como($primero);
        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        [$despues, $amigosDespues] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($despues, $torneo, $amigosDespues, ['nombre_equipo' => 'rayo veloz']), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, $this->activas($torneo));
    }

    // ---- 40 ----

    public function test_criterio_40_un_integrante_ya_inscripto_da_integrante_ocupado_con_su_apodo_y_no_deja_filas_parciales(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $primero = $this->usuario();
        $compartido = $this->persona('Amigo Compartido');
        $this->equipoDirecto($torneo, $primero, [$compartido]);
        $segundo = $this->usuario();
        $this->amistad($segundo, $compartido);
        $inscripcionesAntes = DB::table('inscripciones')->count();
        $integrantesAntes = DB::table('integrantes')->count();

        $respuesta = $this->inscribir($segundo, $torneo, [$compartido]);

        $this->assertConflicto($respuesta, 'integrante_ocupado');
        $this->assertStringContainsString('Amigo Compartido', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame($inscripcionesAntes, DB::table('inscripciones')->count());
        $this->assertSame($integrantesAntes, DB::table('integrantes')->count());
    }

    public function test_criterio_40_el_capitan_ya_inscripto_con_otra_clave_o_ya_integrante_de_otro_equipo_da_capitan_ya_inscripto(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(2);
        $this->assertExito($this->inscribir($capitan, $torneo, [$amigos[0]]), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertConflicto($this->inscribir($capitan, $torneo, [$amigos[1]]), 'capitan_ya_inscripto');

        $otroCapitan = $this->usuario();
        $integrante = $this->usuario();
        $this->equipoDirecto($torneo, $otroCapitan, [$integrante]);
        $amigo = $this->hacerAmigos($integrante, 1)[0];
        $this->assertConflicto($this->inscribir($integrante, $torneo, [$amigo]), 'capitan_ya_inscripto');
        $this->assertSame(2, DB::table('inscripciones')->count());
    }

    // ---- 41 ----

    public function test_criterio_41_el_cierre_es_exacto_antes_se_acepta_en_el_instante_del_cierre_ya_no(): void
    {
        $cierre = Carbon::now('UTC')->addSeconds(2);
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 8, 'cierre' => $cierre->copy()]);
        $primera = $this->usuario();
        $segunda = $this->usuario();

        $this->assertExito($this->inscribir($primera, $torneo), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        $this->travelTo($cierre->copy());
        $respuesta = $this->inscribir($segunda, $torneo);
        $this->assertConflicto($respuesta, 'inscripciones_cerradas');
        $this->assertStringContainsString(Mensajes::CERRADAS, $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame(1, $this->activas($torneo));
    }

    public function test_criterio_41_sin_cierre_la_inscripcion_no_esta_habilitada_y_el_get_no_muestra_formulario(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cierre' => null]);
        $capitan = $this->usuario();

        $respuesta = $this->inscribir($capitan, $torneo);

        $this->assertConflicto($respuesta, 'inscripcion_no_habilitada');
        $pagina = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();
        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']no_habilitada["\']/', $pagina);
        $this->assertStringContainsString(Mensajes::NO_HABILITADA, $this->textoVisible($pagina));
        $this->assertDoesNotMatchRegularExpression('/name\s*=\s*["\']clave_envio["\']/', $pagina, 'Sin formulario');
    }

    public function test_criterio_41_con_el_cierre_pasado_el_get_dice_cerrada_y_no_muestra_formulario(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cierre' => Carbon::now('UTC')->subMinute()]);
        $this->como($this->usuario());

        $pagina = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();

        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']cerrada["\']/', $pagina);
        $this->assertStringContainsString(Mensajes::CERRADAS, $this->textoVisible($pagina));
        $this->assertDoesNotMatchRegularExpression('/name\s*=\s*["\']clave_envio["\']/', $pagina);
    }

    // ---- 42 ----

    public function test_criterio_42_con_cupo_2_lleno_la_tercera_da_cupo_completo_y_con_una_baja_se_acepta(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 2]);
        $primera = $this->equipoDirecto($torneo, $this->usuario());
        $this->equipoDirecto($torneo, $this->usuario());
        $tercera = $this->usuario();

        $this->como($tercera);
        $pagina = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();
        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']cupo_completo["\']/', $pagina);
        $this->assertStringContainsString(Mensajes::CUPO_COMPLETO, $this->textoVisible($pagina));
        $this->assertDoesNotMatchRegularExpression('/name\s*=\s*["\']clave_envio["\']/', $pagina);
        $respuesta = $this->inscribir($tercera, $torneo);
        $this->assertConflicto($respuesta, 'cupo_completo');
        $this->assertStringContainsString(Mensajes::CUPO_COMPLETO, $this->textoVisible((string) $respuesta->getContent()));

        DB::table('integrantes')->where('inscripcion_id', $primera)->delete();
        DB::table('inscripciones')->where('id', $primera)->update(['estado' => 'baja', 'baja_en' => Carbon::now('UTC')]);

        $this->assertExito($this->inscribir($tercera, $torneo), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(2, $this->activas($torneo));
    }

    public function test_criterio_42_un_torneo_sin_cupo_acepta_mas_de_256_inscripciones_sin_error_por_cupo(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => null]);
        $filas = [];
        $integrantes = [];
        $ahora = Carbon::now('UTC');
        $reglamento = $this->reglamentoVigenteDe($torneo);
        $capitanes = $this->usuarios(257);
        foreach ($capitanes as $i => $capitan) {
            $filas[] = [
                'torneo_id' => $torneo->id, 'capitan_id' => $capitan->id, 'nombre_equipo' => null, 'nombre_clave' => null, 'estado' => 'activa',
                'reglamento_id' => $reglamento, 'reglamento_aceptado_en' => $ahora, 'clave_envio' => $this->uuidV4(), 'creada_en' => $ahora, 'baja_en' => null,
            ];
        }
        DB::table('inscripciones')->insert($filas);
        foreach (DB::table('inscripciones')->get(['id', 'capitan_id']) as $fila) {
            $integrantes[] = ['inscripcion_id' => $fila->id, 'torneo_id' => $torneo->id, 'cuenta_id' => $fila->capitan_id, 'rol' => 'capitan', 'creado_en' => $ahora];
        }
        DB::table('integrantes')->insert($integrantes);
        $this->assertSame(257, $this->activas($torneo));

        $this->assertExito($this->inscribir($this->usuario(), $torneo), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        $this->assertSame(258, $this->activas($torneo));
    }

    // ---- 43 ----

    public function test_criterio_43_version_no_vigente_da_reglamento_cambiado_y_sin_aceptar_da_reglamento_sin_aceptar(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'reglamento' => false]);
        Reglamento::factory()->create(['torneo_id' => $torneo->id, 'version' => 1, 'vigente' => false]);
        $vigente = Reglamento::factory()->create(['torneo_id' => $torneo->id, 'version' => 2, 'vigente' => true]);
        $capitan = $this->usuario();

        $this->assertConflicto($this->inscribir($capitan, $torneo, [], ['reglamento_version' => 1]), 'reglamento_cambiado');
        $this->assertErrorEn($this->inscribir($capitan, $torneo, [], ['reglamento_version' => 2, 'acepta_reglamento' => null]), $this->rutaInscripcion($torneo), 'reglamento_sin_aceptar');
        $this->assertSame(0, DB::table('inscripciones')->count());

        $this->assertExito($this->inscribir($capitan, $torneo, [], ['reglamento_version' => 2]), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $fila = DB::table('inscripciones')->first();
        $this->assertSame((int) $vigente->id, (int) $fila->reglamento_id, 'Guarda el reglamento vigente aceptado');
        $this->assertEquals(Carbon::now('UTC')->timestamp, Carbon::parse($fila->reglamento_aceptado_en)->timestamp, 'Guarda el momento de la aceptación');
    }

    public function test_criterio_43_un_torneo_sin_reglamento_vigente_da_sin_reglamento_en_post_y_en_get(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'reglamento' => false]);
        $capitan = $this->usuario();

        $this->assertConflicto($this->inscribir($capitan, $torneo), 'sin_reglamento');
        $pagina = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();
        $this->assertMatchesRegularExpression('/data-estado\s*=\s*["\']sin_reglamento["\']/', $pagina);
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    // ---- 44 ----

    public function test_criterio_44_cerrado_y_lleno_responde_inscripciones_cerradas(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 1, 'cierre' => Carbon::now('UTC')->subMinute()]);
        $this->equipoDirecto($torneo, $this->usuario());

        $this->assertConflicto($this->inscribir($this->usuario(), $torneo), 'inscripciones_cerradas');
    }

    public function test_criterio_44_lleno_con_nombre_repetido_o_reglamento_cambiado_responde_cupo_completo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 1]);
        $this->equipoDirecto($torneo, $this->usuario(), [], null, 'Rayo');
        [$capitan, $amigos] = $this->capitanConAmigos(1);

        $this->assertConflicto($this->inscribir($capitan, $torneo, $amigos, ['nombre_equipo' => 'Rayo']), 'cupo_completo');
        $this->assertConflicto($this->inscribir($capitan, $torneo, $amigos, ['reglamento_version' => 99]), 'cupo_completo');
    }

    public function test_criterio_44_no_amigo_con_nombre_repetido_responde_no_es_amigo_y_capitan_ya_inscripto_gana_a_no_es_amigo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $this->equipoDirecto($torneo, $this->usuario(), [], null, 'Rayo');
        $capitan = $this->usuario();
        $extrano = $this->usuario();

        $this->assertConflicto($this->inscribir($capitan, $torneo, [$extrano], ['nombre_equipo' => 'rayo']), 'no_es_amigo');

        $this->equipoDirecto($torneo, $capitan, [], null, 'Otro Equipo');
        $this->assertConflicto($this->inscribir($capitan, $torneo, [$extrano]), 'capitan_ya_inscripto');
    }

    // ---- 45 ----

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function clavesInvalidas(): array
    {
        return [
            'ausente' => [['clave_envio' => null]],
            'vacía' => [['clave_envio' => '']],
            'no es uuid' => [['clave_envio' => 'esto-no-es-un-uuid']],
            'uuid de otra versión' => [['clave_envio' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8']],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('clavesInvalidas')]
    public function test_criterio_45_una_clave_envio_ausente_vacia_o_que_no_es_uuid_v4_da_clave_invalida(array $cambios): void
    {
        $torneo = $this->torneo(['titulares' => 1]);

        $respuesta = $this->inscribir($this->usuario(), $torneo, [], $cambios);

        $this->assertErrorEn($respuesta, $this->rutaInscripcion($torneo), 'clave_invalida');
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_45_los_campos_extra_no_cambian_el_resultado_capitan_torneo_estado_y_rol_salen_del_servidor(): void
    {
        $torneo = $this->torneo(['titulares' => 1]);
        $otroTorneo = $this->torneo(['titulares' => 1]);
        $capitan = $this->usuario();
        $ajeno = $this->usuario();

        $respuesta = $this->inscribir($capitan, $torneo, [], [
            'capitan_id' => $ajeno->id, 'estado' => 'baja', 'rol' => 'suplente', 'torneo_id' => $otroTorneo->id, 'reglamento_id' => 999999, 'baja_en' => '2026-01-01 00:00:00',
        ]);

        $this->assertExito($respuesta, $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, DB::table('inscripciones')->count());
        $fila = DB::table('inscripciones')->first();
        $this->assertSame([$torneo->id, $capitan->id, 'activa', null], [$fila->torneo_id, $fila->capitan_id, $fila->estado, $fila->baja_en]);
        $this->assertSame($this->reglamentoVigenteDe($torneo), (int) $fila->reglamento_id);
        $this->assertSame([$capitan->id => 'capitan'], $this->rolesDe((int) $fila->id));
    }

    // ---- 46 ----

    public function test_criterio_46_el_pedido_11_de_inscripcion_en_la_hora_da_429_cuenta_los_invalidos_y_no_crea_nada(): void
    {
        $torneo = $this->torneo(['titulares' => 1]);
        $capitan = $this->usuario();
        $otra = $this->usuario();
        for ($i = 0; $i < 10; $i++) {
            $this->assertErrorEn($this->inscribir($capitan, $torneo, [], ['clave_envio' => null]), $this->rutaInscripcion($torneo), 'clave_invalida');
        }

        $respuesta = $this->inscribir($capitan, $torneo);

        $this->assertLimite($respuesta);
        $this->assertSame(0, DB::table('inscripciones')->count());
        $this->assertExito($this->inscribir($otra, $torneo), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
    }

    // ---- 47 ----

    public function test_criterio_47_un_administrador_se_inscribe_como_jugador_y_no_puede_actuar_sobre_lo_ajeno(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 8]);
        $admin = User::factory()->administrador()->create();
        $jugador = $this->usuario();
        $ajena = $this->equipoDirecto($torneo, $jugador);
        $a = $this->usuario();
        $b = $this->usuario();
        $solicitud = $this->amistad($a, $b, 'pendiente');

        $this->assertExito($this->inscribir($admin, $torneo), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(2, $this->activas($torneo));
        $antes = $this->fotoDeLasTablas();

        $this->assertNoExiste($this->accion("/inscripciones/{$ajena}/baja", ['confirmar' => '1']));
        $this->assertNoExiste($this->accion("/amigos/solicitudes/{$solicitud}/aceptar"));
        $this->assertNoExiste($this->accion("/amigos/solicitudes/{$solicitud}/cancelar"));
        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    // ---- 48 (secuencial) ----

    public function test_criterio_48_repetir_el_envio_con_la_misma_clave_no_duplica_ni_responde_cupo_completo_con_cupo_1(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 1]);
        [$capitan, $amigos] = $this->capitanConAmigos(1);
        $datos = $this->datosInscripcion($torneo, $amigos);
        $this->como($capitan);

        $this->assertExito($this->accion($this->rutaInscripcion($torneo), $datos), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertExito($this->accion($this->rutaInscripcion($torneo), $datos), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_REPETIDA);

        $this->assertSame(1, DB::table('inscripciones')->count());
        $this->assertSame(2, DB::table('integrantes')->count(), 'Un solo juego de integrantes');
    }

    public function test_criterio_48_la_idempotencia_se_evalua_antes_del_cierre_y_vale_aunque_la_inscripcion_este_dada_de_baja(): void
    {
        $cierre = Carbon::now('UTC')->addMinutes(10);
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 1, 'cierre' => $cierre]);
        $capitan = $this->usuario();
        $datos = $this->datosInscripcion($torneo);
        $this->como($capitan);
        $this->assertExito($this->accion($this->rutaInscripcion($torneo), $datos), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        $this->travelTo($cierre->copy()->addMinute());

        $this->assertExito($this->accion($this->rutaInscripcion($torneo), $datos), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_REPETIDA);
        $this->assertSame(1, DB::table('inscripciones')->count());
    }

    // ---- 59 (la ficha pública) ----

    public function test_criterio_59_la_ficha_publica_muestra_estado_cupo_y_equipos_sin_datos_privados_y_escapa_el_html(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8, 'cierre' => Carbon::parse('2026-12-08 12:00:00', 'UTC')]);
        $reglamento = (int) $this->reglamentoVigenteDe($torneo);
        Articulo::factory()->create(['reglamento_id' => $reglamento, 'numero' => 1, 'titulo' => 'Reglas ficticias', 'texto' => 'Texto ficticio del reglamento que sigue visible.']);
        $capitan = $this->persona('Capitana Publica');
        $amigo = $this->persona('Amigo Publico');
        $this->equipoDirecto($torneo, $capitan, [$amigo], null, 'Los <b>x</b>');
        $deBaja = $this->usuario();
        $this->equipoDirecto($torneo, $deBaja, [], null, 'Equipo Dado De Baja', 'baja');
        $this->amigosDe($capitan);

        $this->anonimo();
        $respuesta = $this->pagina('/torneos/'.$torneo->slug);

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('Inscripciones abiertas hasta 08/12/2026 09:00 (hora de Argentina)', $texto); // cierra a las 12:00Z
        $this->assertStringContainsString('1 de 8 equipos inscriptos', $texto, 'Las dadas de baja no cuentan');
        $this->assertStringContainsString('Capitana Publica', $texto);
        $this->assertStringContainsString('Amigo Publico', $texto);
        $this->assertStringNotContainsString('Equipo Dado De Baja', $texto, 'Las dadas de baja no aparecen');
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringContainsString('Texto ficticio del reglamento que sigue visible.', $texto, 'Sigue mostrando el reglamento');
        foreach ([$capitan, $amigo] as $persona) {
            $this->assertStringNotContainsString($persona->correo, $html);
        }
        $codigo = $this->codigoDe($capitan);
        $this->assertNotNull($codigo);
        $this->assertStringNotContainsString($codigo, $html, 'Nunca el código de amigo');
    }

    public function test_criterio_59_sin_cupo_individual_y_cerrada_la_ficha_usa_las_formas_del_contrato(): void
    {
        $sinCupo = $this->torneo(['titulares' => 2, 'cupo' => null]);
        $individual = $this->torneo(['titulares' => 1, 'cupo' => 16]);
        $cerrada = $this->torneo(['titulares' => 1, 'cupo' => 4, 'cierre' => Carbon::now('UTC')->subDay()]);
        $noHabilitada = $this->torneo(['titulares' => 1, 'cupo' => 4, 'cierre' => null]);
        $this->equipoDirecto($sinCupo, $this->usuario());
        $this->equipoDirecto($individual, $this->usuario());
        $this->anonimo();

        $this->assertStringContainsString('1 equipos inscriptos (sin cupo máximo)', $this->textoVisible((string) $this->pagina('/torneos/'.$sinCupo->slug)->getContent()), 'Con 1 de 1: la forma sin cupo');
        $this->assertMatchesRegularExpression('/1 de 16 participantes/', $this->textoVisible((string) $this->pagina('/torneos/'.$individual->slug)->getContent()));
        $this->assertStringContainsString('Inscripciones cerradas', $this->textoVisible((string) $this->pagina('/torneos/'.$cerrada->slug)->getContent()));
        $this->assertStringContainsString('Inscripciones no habilitadas', $this->textoVisible((string) $this->pagina('/torneos/'.$noHabilitada->slug)->getContent()));
    }
}
