<?php

namespace Tests\Feature\Amistades;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BaseDePruebas;

/**
 * Criterios 1 a 19 y 67 a 79 de amistades-e-inscripcion.md: enviar por apodo o por código, aceptar, rechazar,
 * cancelar, eliminar, topes y qué ve cada persona. Los de simultaneidad están en ConcurrenciaAmistadesTest.
 */
class AmistadesTest extends CasoDeAmistades
{
    private function alfa(): User
    {
        return $this->persona('Alfa Ficticia');
    }

    private function jugador(): User
    {
        return $this->persona('Jugador Ficticio');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rutasPost(): array
    {
        return [
            'enviar' => ['/amigos/solicitudes'],
            'aceptar' => ['/amigos/solicitudes/1/aceptar'],
            'rechazar' => ['/amigos/solicitudes/1/rechazar'],
            'cancelar' => ['/amigos/solicitudes/1/cancelar'],
            'eliminar' => ['/amigos/1/eliminar'],
            'bloquear una solicitud' => ['/amigos/solicitudes/1/bloquear'],
            'bloquear un amigo' => ['/amigos/1/bloquear'],
            'desbloquear' => ['/amigos/bloqueos/1/desbloquear'],
        ];
    }

    // ---- 1 ----

    public function test_criterio_01_sin_sesion_get_amigos_redirige_a_ingreso(): void
    {
        $this->anonimo();

        $this->assertSinSesion($this->pagina('/amigos'));
    }

    #[DataProvider('rutasPost')]
    public function test_criterio_01_sin_sesion_cada_post_con_token_redirige_a_ingreso_y_sin_token_da_419(string $ruta): void
    {
        $this->anonimo();
        $this->assertSinSesion($this->accion($ruta, ['apodo' => 'Cualquiera']));

        $this->anonimo();
        $this->assertSame(419, $this->sinToken($ruta, ['apodo' => 'Cualquiera'])->getStatusCode());
        $this->assertSame(0, $this->cantidadAmistades());
    }

    // ---- 2 ----

    public function test_criterio_02_amigos_muestra_el_formulario_con_apodo_y_codigo_y_el_codigo_propio(): void
    {
        $a = $this->alfa();
        $this->como($a);

        $respuesta = $this->pagina('/amigos');

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $this->assertMatchesRegularExpression('/name\s*=\s*["\']apodo["\']/', $html, 'Falta el campo apodo');
        $this->assertMatchesRegularExpression('/name\s*=\s*["\']codigo["\']/', $html, 'Falta el campo codigo');
        $codigo = $this->codigoDe($a);
        $this->assertNotNull($codigo, 'El código se genera al primer uso de /amigos');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $codigo);
        $this->assertStringContainsString($codigo, $html, 'La persona ve su propio código');
    }

    // ---- 3 ----

    public function test_criterio_03_enviar_por_apodo_deja_una_fila_pendiente_y_cada_uno_ve_al_otro(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();

        $respuesta = $this->solicitar($a, ['apodo' => 'Jugador Ficticio']);

        $this->assertExito($respuesta, '/amigos', 'Solicitud enviada.');
        $fila = $this->filaAmistad($a, $b);
        $this->assertNotNull($fila);
        $this->assertSame([$a->id, $b->id, 'pendiente', null], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado, $fila->respondida_en]);
        $this->assertSame(1, $this->cantidadAmistades());
        $this->assertStringContainsString('Jugador Ficticio', $this->textoVisible($this->amigosDe($a)), 'A ve a B en Enviadas');
        $this->assertStringContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)), 'B ve a A en Recibidas');
    }

    // ---- 4 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function escrituras(): array
    {
        return [
            'otras mayúsculas' => ['JUGADOR FICTICIO'],
            'espacios en los extremos' => ['   Jugador Ficticio   '],
            'espacios internos repetidos' => ['Jugador   Ficticio'],
        ];
    }

    #[DataProvider('escrituras')]
    public function test_criterio_04_el_apodo_se_acepta_con_otras_mayusculas_y_espacios_y_crea_la_misma_solicitud(string $escrito): void
    {
        $remitente = $this->alfa();
        $b = $this->jugador();

        $respuesta = $this->solicitar($remitente, ['apodo' => $escrito]);

        $this->assertExito($respuesta, '/amigos', 'Solicitud enviada.');
        $fila = $this->filaAmistad($remitente, $b);
        $this->assertNotNull($fila, 'La solicitud llega a B');
        $this->assertSame([$remitente->id, $b->id, 'pendiente'], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado]);
        $this->assertSame(1, $this->cantidadAmistades());
    }

    public function test_criterio_04_un_apodo_parcial_no_encuentra_a_nadie(): void
    {
        $a = $this->alfa();
        $this->jugador();

        $respuesta = $this->solicitar($a, ['apodo' => 'Jugador']);

        $this->assertErrorEn($respuesta, '/amigos', 'apodo_inexistente');
        $this->assertSame(0, $this->cantidadAmistades());
    }

    // ---- 5 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function apodosInvalidos(): array
    {
        return [
            '2 caracteres' => ['Ab'],
            '31 caracteres' => [str_repeat('a', 31)],
            'con menor que' => ['Jug<ador'],
            'con barra' => ['Jug/ador'],
        ];
    }

    #[DataProvider('apodosInvalidos')]
    public function test_criterio_05_apodo_con_formato_invalido_da_apodo_invalido_y_no_crea_nada(string $apodo): void
    {
        $a = $this->alfa();

        $respuesta = $this->solicitar($a, ['apodo' => $apodo]);

        $this->assertErrorEn($respuesta, '/amigos', 'apodo_invalido');
        $this->assertSame(0, $this->cantidadAmistades());
    }

    public function test_criterio_05_apodo_bien_formado_que_no_existe_da_apodo_inexistente_en_los_limites_de_largo(): void
    {
        $a = $this->alfa();

        foreach (['Nadie Existe', 'abc', str_repeat('z', 30)] as $apodo) {
            $this->assertErrorEn($this->solicitar($a, ['apodo' => $apodo]), '/amigos', 'apodo_inexistente');
        }
        $this->assertSame(0, $this->cantidadAmistades());
    }

    // ---- 6 ----

    public function test_criterio_06_enviarse_a_uno_mismo_da_apodo_propio_tambien_con_otras_mayusculas(): void
    {
        $a = $this->alfa();

        $this->assertErrorEn($this->solicitar($a, ['apodo' => 'Alfa Ficticia']), '/amigos', 'apodo_propio');
        $this->assertErrorEn($this->solicitar($a, ['apodo' => 'ALFA FICTICIA']), '/amigos', 'apodo_propio');
        $this->assertSame(0, $this->cantidadAmistades());
    }

    // ---- 7 y 8 ----

    public function test_criterio_07_enviar_dos_veces_a_la_misma_persona_deja_una_sola_fila_y_ambas_responden_enviada(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $primera = $this->filaAmistad($a, $b);
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');

        $this->assertSame(1, $this->cantidadAmistades());
        $this->assertEquals($primera, $this->filaAmistad($a, $b), 'El segundo envío no cambia nada');
    }

    public function test_criterio_08_si_la_otra_persona_ya_envio_una_pendiente_no_se_acepta_sola(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($b, $a, 'pendiente');

        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertConflicto($respuesta, 'solicitud_recibida');
        $this->assertSame(1, $this->cantidadAmistades());
        $fila = DB::table('amistades')->first();
        $this->assertSame([$id, $b->id, $a->id, 'pendiente', null], [$fila->id, $fila->solicitante_id, $fila->destinatario_id, $fila->estado, $fila->respondida_en]);
    }

    // ---- 9 y 10 ----

    public function test_criterio_09_el_destinatario_acepta_y_la_fila_queda_aceptada_con_fecha(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b, 'pendiente');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/aceptar"), '/amigos', 'Solicitud aceptada.');

        $fila = DB::table('amistades')->where('id', $id)->first();
        $this->assertSame('aceptada', $fila->estado);
        $this->assertNotNull($fila->respondida_en);
        $this->assertStringContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)));
        $this->assertStringContainsString('Jugador Ficticio', $this->textoVisible($this->amigosDe($a)));
    }

    public function test_criterio_10_aceptar_dos_veces_seguidas_responde_aceptada_sin_cambios(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b, 'pendiente');
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/aceptar"), '/amigos', 'Solicitud aceptada.');
        $antes = DB::table('amistades')->where('id', $id)->first();

        $this->travelTo(Carbon::now('UTC')->addMinutes(5));
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/aceptar"), '/amigos', 'Solicitud aceptada.');

        $this->assertEquals($antes, DB::table('amistades')->where('id', $id)->first(), 'La segunda vez no cambia la fila');
        $this->assertSame(1, $this->cantidadAmistades());
    }

    // ---- 11 a 13 ----

    public function test_criterio_11_rechazar_conserva_la_fila_y_el_solicitante_no_ve_ninguna_marca(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b, 'pendiente');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/rechazar"), '/amigos', 'Solicitud rechazada.');

        $fila = DB::table('amistades')->where('id', $id)->first();
        $this->assertSame('rechazada', $fila->estado);
        $this->assertNotNull($fila->respondida_en);
        $paginaDeA = $this->textoVisible($this->amigosDe($a));
        $this->assertDoesNotMatchRegularExpression('/rechaz/iu', $paginaDeA, 'A no ve ninguna marca de rechazo');
        $this->assertStringNotContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)), 'B ya no la ve en Recibidas');
    }

    public function test_criterio_12_reintentar_antes_de_una_hora_responde_enviada_y_la_fila_sigue_rechazada(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b, 'rechazada', $inicio->copy());
        $antes = DB::table('amistades')->where('id', $id)->first();

        $this->travelTo($inicio->copy()->addMinutes(30));
        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertExito($respuesta, '/amigos', 'Solicitud enviada.');
        $this->assertEquals($antes, DB::table('amistades')->where('id', $id)->first(), 'Sigue rechazada, sin cambios');
        $this->assertStringNotContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)), 'B no recibe nada');
    }

    public function test_criterio_13_despues_de_rechazar_quien_rechazo_puede_enviar_y_la_fila_invierte_los_roles(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b, 'rechazada');

        $this->assertExito($this->solicitar($b, ['apodo' => $a->apodo]), '/amigos', 'Solicitud enviada.');

        $this->assertSame(1, $this->cantidadAmistades());
        $fila = DB::table('amistades')->first();
        $this->assertSame([$id, $b->id, $a->id, 'pendiente', null], [$fila->id, $fila->solicitante_id, $fila->destinatario_id, $fila->estado, $fila->respondida_en]);
        $this->assertStringContainsString('Jugador Ficticio', $this->textoVisible($this->amigosDe($a)), 'A la ve en Recibidas');
    }

    // ---- 14 y 15 ----

    public function test_criterio_14_el_solicitante_cancela_la_pendiente_y_puede_volver_a_enviar(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b, 'pendiente');

        $this->como($a);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/cancelar"), '/amigos', 'Solicitud cancelada.');

        $this->assertSame(0, $this->cantidadAmistades(), 'La fila se borra');
        $this->assertStringNotContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)));
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertSame(1, $this->cantidadAmistades());
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function quienElimina(): array
    {
        return ['elimina quien envió' => [true], 'elimina quien recibió' => [false]];
    }

    #[DataProvider('quienElimina')]
    public function test_criterio_15_cualquiera_de_los_dos_elimina_la_amistad_y_la_fila_se_borra(bool $eliminaElSolicitante): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $id = $this->amistad($a, $b);

        $this->como($eliminaElSolicitante ? $a : $b);
        $this->assertExito($this->accion("/amigos/{$id}/eliminar"), '/amigos', 'Amistad eliminada.');

        $this->assertSame(0, $this->cantidadAmistades());
        $this->assertStringNotContainsString('Jugador Ficticio', $this->textoVisible($this->amigosDe($a)));
        $this->assertStringNotContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)));
    }

    // ---- 16 ----

    public function test_criterio_16_aceptar_lo_rechazado_rechazar_lo_aceptado_o_eliminar_una_pendiente_da_409_sin_cambios(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        [$c, $d, $e] = $this->usuarios(3);
        $rechazada = $this->amistad($a, $b, 'rechazada');
        $aceptada = $this->amistad($a, $c, 'aceptada');
        $pendiente = $this->amistad($a, $d, 'pendiente');
        $antes = $this->fotoDeLasTablas();

        $this->como($b);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$rechazada}/aceptar"), 'solicitud_no_pendiente');
        $this->como($c);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$aceptada}/rechazar"), 'solicitud_no_pendiente');
        $this->como($a);
        $this->assertConflicto($this->accion("/amigos/{$pendiente}/eliminar"), 'solicitud_no_pendiente');

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    // ---- 17 ----

    public function test_criterio_17_con_20_pendientes_enviadas_la_21_da_tope_solicitudes(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        foreach ($this->usuarios(19) as $destino) {
            $this->amistad($a, $destino, 'pendiente');
        }

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertSame(20, DB::table('amistades')->where('solicitante_id', $a->id)->where('estado', 'pendiente')->count(), 'La número 20 entra');

        $otra = $this->persona('Otra Ficticia');
        $this->assertConflicto($this->solicitar($a, ['apodo' => $otra->apodo]), 'tope_solicitudes');
        $this->assertSame(20, DB::table('amistades')->where('solicitante_id', $a->id)->count(), 'La 21 no se crea');
    }

    public function test_criterio_17_con_50_amigos_enviar_da_tope_amigos(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->hacerAmigos($a, 50);

        $this->assertConflicto($this->solicitar($a, ['apodo' => $b->apodo]), 'tope_amigos');
        $this->assertNull($this->filaAmistad($a, $b));
    }

    public function test_criterio_17_aceptar_con_50_amigos_propios_da_tope_amigos_y_con_49_llega_a_50(): void
    {
        $b = $this->jugador();
        $amigos = $this->hacerAmigos($b, 49);
        $c = $this->persona('Cuarenta Y Nueve');
        $d = $this->persona('Cincuenta Exacto');
        $primera = $this->amistad($c, $b, 'pendiente');
        $segunda = $this->amistad($d, $b, 'pendiente');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$primera}/aceptar"), '/amigos', 'Solicitud aceptada.');
        $this->assertSame(50, DB::table('amistades')->where('estado', 'aceptada')->where(fn ($q) => $q->where('solicitante_id', $b->id)->orWhere('destinatario_id', $b->id))->count());

        $this->assertConflicto($this->accion("/amigos/solicitudes/{$segunda}/aceptar"), 'tope_amigos');
        $this->assertSame('pendiente', DB::table('amistades')->where('id', $segunda)->value('estado'));
        $this->assertCount(49, $amigos);
    }

    public function test_criterio_17_aceptar_cuando_quien_envio_ya_tiene_50_da_tope_amigos_otra_persona(): void
    {
        $c = $this->persona('Cincuenta Amigos');
        $b = $this->jugador();
        $this->hacerAmigos($c, 50);
        $id = $this->amistad($c, $b, 'pendiente');

        $this->como($b);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$id}/aceptar"), 'tope_amigos_otra_persona');
        $this->assertSame('pendiente', DB::table('amistades')->where('id', $id)->value('estado'));
    }

    // ---- 19 ----

    public function test_criterio_19_un_tercero_no_ve_codigo_correo_de_a_ni_de_b_y_cada_pagina_no_trae_lo_ajeno(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $c = $this->persona('Tercera Ficticia');
        $this->amistad($a, $b);
        $this->amigosDe($a);
        $codigoA = $this->codigoDe($a);
        $htmlB = $this->amigosDe($b);
        $codigoB = $this->codigoDe($b);
        $this->assertNotNull($codigoA);
        $this->assertNotNull($codigoB);

        $htmlC = $this->amigosDe($c);
        foreach ([$a, $b] as $otro) {
            $this->assertStringNotContainsString($otro->correo, $htmlC);
        }
        foreach ([$codigoA, $codigoB] as $codigo) {
            $this->assertStringNotContainsString($codigo, $htmlC, 'Un tercero no ve ningún código ajeno');
        }
        $htmlA = $this->amigosDe($a);
        $this->assertStringNotContainsString($b->correo, $htmlA);
        $this->assertStringNotContainsString($codigoB, $htmlA, 'La página de A no trae el código de B');
        $this->assertStringNotContainsString($a->correo, $htmlB);
        $this->assertStringNotContainsString($codigoA, $htmlB, 'La página de B no trae el código de A');
    }

    // ---- 67 a 69 ----

    public function test_criterio_67_el_apodo_exacto_sin_mayusculas_va_a_la_cuenta_correcta_y_no_a_la_parecida(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $c = $this->persona('Jugadora Ficticia');
        $otro = $this->persona('Otro Remitente');

        $this->assertExito($this->solicitar($a, ['apodo' => 'jugador ficticio']), '/amigos', 'Solicitud enviada.');
        $this->assertExito($this->solicitar($otro, ['apodo' => 'JUGADOR FICTICIO']), '/amigos', 'Solicitud enviada.');

        $this->assertNotNull($this->filaAmistad($a, $b));
        $this->assertNotNull($this->filaAmistad($otro, $b));
        $this->assertNull($this->filaAmistad($a, $c), 'No va a la cuenta parecida');
        $this->assertNull($this->filaAmistad($otro, $c));
        $this->assertSame(2, $this->cantidadAmistades());
    }

    public function test_criterio_68_una_tilde_distinta_no_encuentra_a_nadie(): void
    {
        $a = $this->alfa();
        $this->jugador();

        $this->assertErrorEn($this->solicitar($a, ['apodo' => 'Jugador Ficticío']), '/amigos', 'apodo_inexistente');
        $this->assertSame(0, $this->cantidadAmistades());
    }

    public function test_criterio_69_el_apodo_escrito_no_se_guarda_y_inexistente_es_igual_para_nunca_existio_y_borrada(): void
    {
        $logs = $this->capturarLogs();
        $a = $this->alfa();
        $this->jugador();
        $borrada = $this->persona('Cuenta Borrada Ficticia');
        DB::table('users')->where('id', $borrada->id)->delete();

        $this->assertExito($this->solicitar($a, ['apodo' => 'JUGADOR   FICTICIO']), '/amigos', 'Solicitud enviada.');
        $nunca = $this->solicitar($a, ['apodo' => 'Nunca Existio Rarisimo']);
        $paginaNunca = $this->assertErrorEn($nunca, '/amigos', 'apodo_inexistente');
        $antes = $this->cantidadAmistades();
        $esBorrada = $this->solicitar($a, ['apodo' => 'Cuenta Borrada Ficticia']);
        $paginaBorrada = $this->assertErrorEn($esBorrada, '/amigos', 'apodo_inexistente');

        $this->assertSame($nunca->getStatusCode(), $esBorrada->getStatusCode());
        $this->assertSame($this->textoDeError((string) $paginaNunca->getContent()), $this->textoDeError((string) $paginaBorrada->getContent()), 'Mismo mensaje');
        $this->assertSame(1, $antes);
        $this->assertSame(1, $this->cantidadAmistades(), 'inexistente no crea filas');
        $tablas = array_values(array_diff(BaseDePruebas::tablas($this->app), ['sessions']));
        $volcado = BaseDePruebas::volcar($this->app, $tablas);
        $registro = (string) file_get_contents($logs);
        foreach (['JUGADOR   FICTICIO', 'JUGADOR FICTICIO', 'Nunca Existio Rarisimo', 'Cuenta Borrada Ficticia'] as $escrito) {
            $this->assertStringNotContainsString($escrito, $volcado, "El apodo escrito «{$escrito}» no se guarda");
            $this->assertStringNotContainsString($escrito, $registro, "El apodo escrito «{$escrito}» no va a los logs");
        }
        $this->assertStringNotContainsString('Alfa Ficticia', $registro, 'Los logs no traen apodos');
        $this->assertStringNotContainsString('Jugador Ficticio', $registro);
    }

    // ---- 70 a 79 ----

    public function test_criterio_70_el_codigo_se_genera_al_primer_uso_es_estable_y_distinto_entre_cuentas(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->como($a);
        $this->como($b);
        $this->assertNull($this->codigoDe($a), 'Recién ingresada: todavía sin código');
        $this->assertNull($this->codigoDe($b));

        $primera = (string) $this->amigosDe($a);
        $codigoA = $this->codigoDe($a);
        $this->assertNotNull($codigoA, 'Se genera al primer uso de /amigos');
        $this->assertStringContainsString($codigoA, $primera);
        $this->amigosDe($a);
        $this->assertSame($codigoA, $this->codigoDe($a), 'Una segunda carga muestra el mismo código');

        $this->amigosDe($b);
        $codigoB = $this->codigoDe($b);
        $this->assertNotNull($codigoB);
        $this->assertNotSame($codigoA, $codigoB);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $codigoB);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function escriturasDeCodigo(): array
    {
        return [
            'tal cual' => ['K7M2XQ9R'],
            'minúsculas' => ['k7m2xq9r'],
            'espacios en los extremos' => ['  K7M2XQ9R  '],
            'con guion en el medio' => ['k7m2-xq9r'],
        ];
    }

    #[DataProvider('escriturasDeCodigo')]
    public function test_criterio_71_el_codigo_ajeno_se_acepta_en_minusculas_con_espacios_o_guion_y_crea_la_solicitud(string $escrito): void
    {
        $remitente = $this->alfa();
        $b = $this->jugador();
        $this->ponerCodigo($b, 'K7M2XQ9R');

        $this->assertExito($this->solicitar($remitente, ['codigo' => $escrito]), '/amigos', 'Solicitud enviada.');

        $fila = $this->filaAmistad($remitente, $b);
        $this->assertNotNull($fila);
        $this->assertSame([$remitente->id, $b->id, 'pendiente'], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado]);
        $this->assertSame(1, $this->cantidadAmistades());
    }

    public function test_criterio_72_sin_destino_o_con_los_dos_da_destino_invalido_y_con_uno_solo_y_el_otro_vacio_funciona(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->ponerCodigo($b, 'K7M2XQ9R');

        $this->assertErrorEn($this->solicitar($a, ['apodo' => '', 'codigo' => '']), '/amigos', 'destino_invalido');
        $this->assertErrorEn($this->solicitar($a, []), '/amigos', 'destino_invalido');
        $this->assertErrorEn($this->solicitar($a, ['apodo' => $b->apodo, 'codigo' => 'K7M2XQ9R']), '/amigos', 'destino_invalido');
        $this->assertSame(0, $this->cantidadAmistades());

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo, 'codigo' => '']), '/amigos', 'Solicitud enviada.');
        $this->assertSame(1, $this->cantidadAmistades());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function codigosMalFormados(): array
    {
        return [
            '7 caracteres' => ['ABCDEFG'],
            '9 caracteres' => ['ABCDEFGHJ'],
            'con cero' => ['0BCDEFGH'],
            'con letra O' => ['OBCDEFGH'],
            'con uno' => ['1BCDEFGH'],
            'con letra I' => ['IBCDEFGH'],
        ];
    }

    #[DataProvider('codigosMalFormados')]
    public function test_criterio_73_codigo_con_formato_invalido_da_codigo_invalido(string $codigo): void
    {
        $a = $this->alfa();

        $this->assertErrorEn($this->solicitar($a, ['codigo' => $codigo]), '/amigos', 'codigo_invalido');
        $this->assertSame(0, $this->cantidadAmistades());
    }

    public function test_criterio_73_codigo_inexistente_y_codigo_propio_no_crean_ninguna_fila(): void
    {
        $a = $this->alfa();
        $this->jugador();
        $this->ponerCodigo($a, 'AAAA2222');

        $this->assertErrorEn($this->solicitar($a, ['codigo' => 'ZZZZ9999']), '/amigos', 'codigo_inexistente');
        $this->assertErrorEn($this->solicitar($a, ['codigo' => 'AAAA2222']), '/amigos', 'codigo_propio');
        $this->assertSame(0, $this->cantidadAmistades());
    }

    public function test_criterio_74_por_apodo_y_por_codigo_dejan_una_sola_fila(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->ponerCodigo($b, 'K7M2XQ9R');

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertExito($this->solicitar($a, ['codigo' => 'K7M2XQ9R']), '/amigos', 'Solicitud enviada.');

        $this->assertSame(1, $this->cantidadAmistades());
    }

    public function test_criterio_74_las_reglas_responden_igual_por_codigo_ya_amigos_solicitud_recibida_y_rechazo_oculto(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $c = $this->persona('Tercera Ficticia');
        $d = $this->persona('Cuarta Ficticia');
        $this->ponerCodigo($b, 'K7M2XQ9R');
        $this->ponerCodigo($c, 'C3C3C3C3');
        $this->ponerCodigo($d, 'D4D4D4D4');
        $this->amistad($a, $b);
        $this->amistad($c, $a, 'pendiente');
        $rechazada = $this->amistad($a, $d, 'rechazada', Carbon::now('UTC'));
        $antesDeRechazada = DB::table('amistades')->where('id', $rechazada)->first();

        $this->assertConflicto($this->solicitar($a, ['codigo' => 'K7M2XQ9R']), 'ya_son_amigos');
        $this->assertConflicto($this->solicitar($a, ['codigo' => 'C3C3C3C3']), 'solicitud_recibida');
        $this->assertExito($this->solicitar($a, ['codigo' => 'D4D4D4D4']), '/amigos', 'Solicitud enviada.');
        $this->assertEquals($antesDeRechazada, DB::table('amistades')->where('id', $rechazada)->first(), 'El rechazo reciente no se revela ni cambia');
    }

    public function test_criterio_74_los_topes_responden_igual_por_codigo(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->ponerCodigo($b, 'K7M2XQ9R');
        foreach ($this->usuarios(20) as $destino) {
            $this->amistad($a, $destino, 'pendiente');
        }

        $this->assertConflicto($this->solicitar($a, ['codigo' => 'K7M2XQ9R']), 'tope_solicitudes');
        $this->assertNull($this->filaAmistad($a, $b));
    }

    public function test_criterio_75_el_envio_por_codigo_no_muestra_codigo_ni_correo_de_b_y_a_solo_ve_su_propio_codigo(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->ponerCodigo($b, 'K7M2XQ9R');

        $respuesta = $this->solicitar($a, ['codigo' => 'K7M2XQ9R']);
        $pagina = $this->assertExito($respuesta, '/amigos', 'Solicitud enviada.');

        foreach ([(string) $respuesta->getContent(), (string) $pagina->getContent()] as $html) {
            $this->assertStringNotContainsString('K7M2XQ9R', $html);
            $this->assertStringNotContainsString($b->correo, $html);
        }
        $codigoA = $this->codigoDe($a);
        $this->assertNotNull($codigoA);
        $this->assertStringContainsString($codigoA, (string) $pagina->getContent(), 'La persona sí ve el propio');
    }

    public function test_criterio_77_los_pedidos_por_codigo_y_por_apodo_suman_en_el_mismo_tope_de_10_por_hora(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->ponerCodigo($b, 'K7M2XQ9R');

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(302, $this->solicitar($a, ['apodo' => 'Ab'])->getStatusCode());
            $this->assertSame(302, $this->solicitar($a, ['codigo' => 'ZZZZ9999'])->getStatusCode());
        }

        $bloqueado = $this->solicitar($a, ['apodo' => $b->apodo]);
        $this->assertLimite($bloqueado);
        $this->assertNull($this->filaAmistad($a, $b), 'El pedido 11 no crea nada');
    }

    public function test_criterio_78_ningun_log_ni_tabla_ni_tercero_ve_el_codigo_y_el_codigo_escrito_no_se_guarda(): void
    {
        $logs = $this->capturarLogs();
        $a = $this->alfa();
        $b = $this->jugador();
        $c = $this->persona('Tercera Ficticia');
        $this->ponerCodigo($b, 'K7M2XQ9R');

        $this->assertExito($this->solicitar($a, ['codigo' => 'k7m2-xq9r']), '/amigos', 'Solicitud enviada.');
        $this->assertErrorEn($this->solicitar($a, ['codigo' => 'ZZZZ9999']), '/amigos', 'codigo_inexistente');
        $codigoA = $this->codigoDe($a);
        $this->assertNotNull($codigoA);

        $registro = (string) file_get_contents($logs);
        foreach (['K7M2XQ9R', 'k7m2-xq9r', 'ZZZZ9999', $codigoA] as $codigo) {
            $this->assertStringNotContainsString($codigo, $registro, 'Ningún log trae códigos');
        }
        $tablasSinUsuarios = array_values(array_diff(BaseDePruebas::tablas($this->app), ['users', 'sessions']));
        $volcado = BaseDePruebas::volcar($this->app, $tablasSinUsuarios);
        foreach (['K7M2XQ9R', 'k7m2-xq9r', 'ZZZZ9999', $codigoA] as $codigo) {
            $this->assertStringNotContainsString($codigo, $volcado, 'Solo la cuenta dueña guarda su código');
        }
        $htmlC = $this->amigosDe($c);
        $this->assertStringNotContainsString('K7M2XQ9R', $htmlC);
        $this->assertStringNotContainsString($codigoA, $htmlC);
    }

    public function test_criterio_79_una_cuenta_sin_codigo_se_encuentra_por_apodo_y_su_codigo_sigue_nulo(): void
    {
        $a = $this->alfa();
        $b = $this->jugador();
        $this->assertNull($this->codigoDe($b));

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');

        $this->assertNotNull($this->filaAmistad($a, $b), 'Se la encuentra por apodo');
        $this->assertNull($this->codigoDe($b), 'Su código solo se genera cuando ella abre /amigos');
        $this->assertNotNull($this->codigoDe($a), 'El código de quien envía se genera al enviar');
    }

    // ---- 18 / 37 ----

    public function test_criterio_18_eliminar_a_un_amigo_no_lo_saca_del_equipo_ya_inscripto(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(1);
        $amigo = $amigos[0];

        $this->assertExito($this->inscribir($capitan, $torneo, [$amigo]), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $inscripcion = (int) DB::table('inscripciones')->value('id');
        $amistad = (int) $this->filaAmistad($capitan, $amigo)->id;

        $this->como($capitan);
        $this->assertExito($this->accion("/amigos/{$amistad}/eliminar"), '/amigos', 'Amistad eliminada.');

        $this->assertSame(0, $this->cantidadAmistades());
        $this->assertSame([$capitan->id => 'capitan', $amigo->id => 'titular'], $this->rolesDe($inscripcion), 'El amigo sigue en su equipo');
        $this->assertSame('activa', $this->inscripcion($inscripcion)->estado);
    }

    // ---- 29 ----

    public function test_criterio_29_un_apodo_con_html_aparece_escapado_en_amigos(): void
    {
        $a = $this->alfa();
        $malo = $this->persona('<script>alert(1)</script>');
        $this->amistad($malo, $a, 'pendiente');

        $html = $this->amigosDe($a);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

}
