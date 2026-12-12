<?php

namespace Tests\Feature\PanelAdministrador;

use App\Models\Torneo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\Mensajes;

/**
 * Criterios 63 a 74 de panel-administrador.md: descalificar un equipo (R-PA-08, RN-PA-07 y RN-PA-10).
 * El 67 simultáneo y el 83 están en ConcurrenciaPanelTest. Reloj congelado en 2026-12-07 12:00 UTC.
 */
class DescalificarTest extends CasoDePanel
{
    private const LIBRE = 'Equipo descalificado. Su lugar en el cupo quedó libre.';

    private const OCUPADO = 'Equipo descalificado. Como las inscripciones ya cerraron, su lugar en el cupo sigue ocupado.';

    private const MOTIVO = 'Usó una cuenta compartida durante la fase 1.';

    /**
     * @param  array<string, mixed>  $opciones
     * @return array{0: Torneo, 1: array{capitan: User, titulares: list<User>, suplente: ?User, inscripcion: int, nombre: string}}
     */
    private function torneoConEquipo(array $opciones = [], bool $suplente = true): array
    {
        $torneo = $this->torneoPanel($opciones + ['titulares' => 2, 'suplente' => true, 'cupo' => 4]);
        $equipo = $this->equipoCompleto($torneo, $suplente);

        return [$torneo, $equipo];
    }

    private function rutaInscriptos(Torneo $torneo): string
    {
        return "/admin/torneos/{$torneo->slug}/inscriptos";
    }

    // ---- 63 ----

    public function test_criterio_63_sin_confirmar_da_confirmacion_requerida_sin_motivo_o_de_9_o_301_motivo_invalido_y_con_datos_personales_motivo_con_datos_personales(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $id = $equipo['inscripcion'];
        $antes = $this->fotoDelPanel();
        $ruta = "/admin/torneos/{$torneo->slug}/inscripciones/{$id}/descalificar";

        $this->assertErrorRedirigido($this->accion($ruta, ['motivo' => self::MOTIVO]), 'confirmacion_requerida');
        foreach ([null, '', str_repeat('m', 9), str_repeat('m', 301), "abcd\nefg"] as $motivo) {
            $this->assertErrorRedirigido($this->accion($ruta, ['confirmar' => '1'] + ($motivo === null ? [] : ['motivo' => $motivo])), 'motivo_invalido');
        }
        foreach (['Escribime a persona@ejemplo.test', 'Documento 12345678 repetido', 'DNI 12345678 duplicado'] as $motivo) {
            $this->assertErrorRedirigido($this->accion($ruta, ['confirmar' => '1', 'motivo' => $motivo]), 'motivo_con_datos_personales');
        }
        $this->assertErrorRedirigido($this->accion($ruta, ['motivo' => 'corto']), 'motivo_invalido');
        $this->assertSame($antes, $this->fotoDelPanel());
    }

    // ---- 64 ----

    public function test_criterio_64_con_el_cierre_sin_vencer_descalifica_guarda_los_datos_libera_el_cupo_y_conserva_los_integrantes(): void
    {
        $admin = $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $antes = $this->integrantesDe($equipo['inscripcion']);

        $respuesta = $this->descalificar($torneo, $equipo['inscripcion']);

        $this->assertExito($respuesta, $this->rutaInscriptos($torneo), self::LIBRE);
        $f = $this->inscripcion($equipo['inscripcion']);
        $this->assertSame('descalificada', $f->estado);
        $this->assertNotNull($f->descalificada_en);
        $this->assertSame($admin->id, (int) $f->descalificada_por);
        $this->assertSame(self::MOTIVO, $f->descalificada_motivo);
        $this->assertTrue((bool) $f->descalificada_libera_cupo);
        $this->assertEquals($antes, $this->integrantesDe($equipo['inscripcion']), 'Las filas de integrantes siguen');
        $this->assertCount(3, $this->integrantesDe($equipo['inscripcion']), 'Capitán, titular y suplente');
    }

    public function test_criterio_64_los_saltos_de_linea_del_motivo_se_guardan_como_un_espacio(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();

        $this->descalificar($torneo, $equipo['inscripcion'], ['motivo' => "Usó una cuenta\ncompartida   durante\tla fase 1."]);

        $this->assertSame('Usó una cuenta compartida durante la fase 1.', $this->inscripcion($equipo['inscripcion'])->descalificada_motivo);
    }

    // ---- 65 ----

    public function test_criterio_65_con_cierre_sin_vencer_el_lugar_se_libera_la_ficha_vuelve_a_abierta_y_entra_una_inscripcion_nueva(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 1]);
        $id = $this->equipoDirecto($torneo, $this->usuario());
        $this->assertStringContainsString('Cupo completo', $this->textoDe('/torneos/'.$torneo->slug));
        $this->assertSame(1, $this->ocupados($torneo));

        $this->assertExito($this->descalificar($torneo, $id), $this->rutaInscriptos($torneo), self::LIBRE);

        $this->assertSame(0, $this->ocupados($torneo), 'Los lugares ocupados bajan en 1');
        $this->assertStringContainsString('Inscripciones abiertas', $this->textoDe('/torneos/'.$torneo->slug));
        $this->assertExito($this->inscribir($this->usuario(), $torneo), "/torneos/{$torneo->slug}/inscripcion", Mensajes::INSCRIPCION_OK);
    }

    public function test_criterio_65_con_el_cierre_vacio_tambien_se_libera_el_lugar(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 1, 'cierre' => null]);
        $id = $this->equipoDirecto($torneo, $this->usuario());

        $this->assertExito($this->descalificar($torneo, $id), $this->rutaInscriptos($torneo), self::LIBRE);

        $this->assertTrue((bool) $this->inscripcion($id)->descalificada_libera_cupo);
        $this->assertSame(0, $this->ocupados($torneo));
    }

    // ---- 66 ----

    public function test_criterio_66_con_el_cierre_vencido_el_lugar_sigue_ocupado_y_si_se_mueve_el_cierre_al_futuro_sigue_contando(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 1, 'cierre' => $this->ahora()->subHour()]);
        $id = $this->equipoDirecto($torneo, $this->usuario());

        $respuesta = $this->descalificar($torneo, $id);

        $this->assertExito($respuesta, $this->rutaInscriptos($torneo), self::OCUPADO);
        $this->assertFalse((bool) $this->inscripcion($id)->descalificada_libera_cupo);
        $this->assertSame(1, $this->ocupados($torneo), 'Los lugares ocupados no bajan');
        $this->assertSame(302, $this->editar($torneo, ['cierre_inscripcion' => '2026-12-20T10:00', 'fecha_inicio' => '2027-01-20'])->getStatusCode());
        $this->assertFalse((bool) $this->inscripcion($id)->descalificada_libera_cupo, 'Mover el cierre no cambia lo decidido');
        $this->assertSame(1, $this->ocupados($torneo), 'Sigue contando');
        $this->assertStringContainsString('Cupo completo', $this->textoDe('/torneos/'.$torneo->slug));
        $this->assertNotNull($admin);
    }

    public function test_criterio_66_se_decide_en_el_momento_un_segundo_antes_del_cierre_libera_y_en_el_cierre_no(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 4, 'cierre' => Carbon::parse('2026-12-07 18:00:00', 'UTC')]);
        $a = $this->equipoDirecto($torneo, $this->usuario());
        $b = $this->equipoDirecto($torneo, $this->usuario());
        $this->travelTo(Carbon::parse('2026-12-07 17:59:59', 'UTC'));
        $this->olvidarSesiones();
        $this->entrarAdmin();

        $this->descalificar($torneo, $a);
        $this->travelTo(Carbon::parse('2026-12-07 18:00:00', 'UTC'));
        $this->descalificar($torneo, $b);

        $this->assertTrue((bool) $this->inscripcion($a)->descalificada_libera_cupo, 'Antes del cierre libera');
        $this->assertFalse((bool) $this->inscripcion($b)->descalificada_libera_cupo, 'Una vez vencido el cierre, no');
    }

    // ---- 67 ----

    public function test_criterio_67_repetir_dice_ya_estaba_descalificado_y_no_cambia_ningun_dato_guardado(): void
    {
        $admin = $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion']);
        $primero = $this->inscripcion($equipo['inscripcion']);
        $this->travelTo($this->ahora()->addHours(2));
        $this->olvidarSesiones();
        $this->como($this->admin());

        $respuesta = $this->descalificar($torneo, $equipo['inscripcion'], ['motivo' => 'Otro motivo distinto y ficticio.']);

        $this->assertExito($respuesta, $this->rutaInscriptos($torneo), 'El equipo ya estaba descalificado.');
        $this->assertEquals($primero, $this->inscripcion($equipo['inscripcion']), 'No se reescribe nada');
        $this->assertSame($admin->id, (int) $this->inscripcion($equipo['inscripcion'])->descalificada_por);
    }

    // ---- 68 ----

    public function test_criterio_68_una_inscripcion_en_baja_da_409_inscripcion_en_baja_y_un_torneo_cancelado_da_409_torneo_cancelado(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 4]);
        $baja = $this->equipoDirecto($torneo, $this->usuario(), [], null, false, 'baja');
        $activa = $this->equipoDirecto($torneo, $this->usuario());
        $antes = $this->fotoDelPanel();

        $this->assertConflicto($this->descalificar($torneo, $baja), 'inscripcion_en_baja');
        $this->assertSame($antes, $this->fotoDelPanel());

        $this->cancelar($torneo);
        $antes = $this->fotoDelPanel();
        $this->assertConflicto($this->descalificar($torneo, $activa), 'torneo_cancelado');
        $this->assertConflicto($this->descalificar($torneo, $baja), 'torneo_cancelado', 409);
        $this->assertSame($antes, $this->fotoDelPanel());
    }

    // ---- 69 ----

    public function test_criterio_69_una_inscripcion_de_otro_torneo_o_un_numero_inexistente_da_404_sin_cambios(): void
    {
        $this->entrarAdmin();
        $uno = $this->torneoPanel(['titulares' => 1]);
        $otro = $this->torneoPanel(['titulares' => 1]);
        $deOtro = $this->equipoDirecto($otro, $this->usuario());
        $antes = $this->fotoDelPanel();

        $this->assertNoExiste($this->descalificar($uno, $deOtro));
        $this->assertNoExiste($this->descalificar($uno, 999999));
        $this->assertNoExiste($this->descalificar($otro, 999999));
        $this->assertSame($antes, $this->fotoDelPanel());
        $this->assertSame('activa', $this->inscripcion($deOtro)->estado);
    }

    // ---- 70 ----

    public function test_criterio_70_el_capitan_descalificado_intenta_la_baja_da_409_inscripcion_descalificada_y_los_integrantes_no_se_borran(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion']);
        $antes = $this->integrantesDe($equipo['inscripcion']);

        $this->como($equipo['capitan']);
        $this->assertConflicto($this->accion("/inscripciones/{$equipo['inscripcion']}/baja", ['confirmar' => '1']), 'inscripcion_descalificada');

        $this->assertEquals($antes, $this->integrantesDe($equipo['inscripcion']));
        $this->assertSame('descalificada', $this->inscripcion($equipo['inscripcion'])->estado);
    }

    public function test_criterio_70_ningun_integrante_del_equipo_descalificado_puede_inscribirse_otra_vez_antes_del_cierre(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion']);
        $filas = DB::table('inscripciones')->count();

        $amigo = $this->hacerAmigos($equipo['capitan'], 1);
        $this->assertConflicto($this->inscribir($equipo['capitan'], $torneo, $amigo), 'capitan_ya_inscripto');
        foreach (array_merge($equipo['titulares'], [$equipo['suplente']]) as $integrante) {
            $nuevoCapitan = $this->usuario();
            $this->amistad($nuevoCapitan, $integrante);
            $this->assertConflicto($this->inscribir($nuevoCapitan, $torneo, [$integrante]), 'integrante_ocupado');
            $this->como($integrante);
            $propio = $this->accion($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo, $this->hacerAmigos($integrante, 1)));
            $this->assertSame(409, $propio->getStatusCode(), 'Ningún integrante puede anotarse como capitán');
            $this->assertMatchesRegularExpression('/data-error\s*=\s*["\'](capitan_ya_inscripto|integrante_ocupado)["\']/', (string) $propio->getContent());
        }
        $this->assertSame($filas, DB::table('inscripciones')->count(), 'No se creó ninguna inscripción');
    }

    public function test_criterio_70_despues_del_cierre_tampoco_se_puede_inscribir_otra_vez_ningun_integrante(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion']);
        DB::table('torneos')->where('id', $torneo->id)->update(['cierre_inscripcion' => $this->ahora()->subHour()]);
        $filas = DB::table('inscripciones')->count();

        $amigo = $this->hacerAmigos($equipo['capitan'], 1);
        $respuesta = $this->inscribir($equipo['capitan'], $torneo, $amigo);

        $this->assertSame(409, $respuesta->getStatusCode());
        $this->assertSame($filas, DB::table('inscripciones')->count());
    }

    // ---- 71 y 72 ----

    public function test_criterio_71_un_integrante_descalificado_intenta_salir_y_recibe_404_sin_cambios(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion']);
        $antes = $this->fotoDeLasTablas();

        foreach ([$equipo['titulares'][0], $equipo['suplente']] as $integrante) {
            $this->como($integrante);
            $this->assertNoExiste($this->accion("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1']));
        }

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_72_el_nombre_del_equipo_descalificado_queda_libre_con_el_cierre_vencido_o_no(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion']);

        [$capitan, $amigos] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($capitan, $torneo, $amigos, ['nombre_equipo' => $equipo['nombre']]), "/torneos/{$torneo->slug}/inscripcion", Mensajes::INSCRIPCION_OK);

        // Con el cierre vencido el formulario ya no recibe inscripciones: se comprueba en la base (índice único parcial de "activa").
        [$torneo2, $equipo2] = $this->torneoConEquipo(['cierre' => $this->ahora()->subHour()]);
        $this->como($this->admin());
        $this->descalificar($torneo2, $equipo2['inscripcion']);
        $this->assertFalse((bool) $this->inscripcion($equipo2['inscripcion'])->descalificada_libera_cupo);
        $nuevo = $this->equipoDirecto($torneo2, $this->usuario(), [], null, $equipo2['nombre']);
        $this->assertSame('activa', $this->inscripcion($nuevo)->estado, 'La base acepta el mismo nombre');
    }

    // ---- 73 ----

    public function test_criterio_73_los_integrantes_ven_descalificada_y_el_motivo_en_sus_pantallas_y_el_equipo_deja_de_figurar_en_la_ficha(): void
    {
        $admin = $this->admin(['apodo' => 'AdminDescalZ7']);
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->como($admin);
        $motivo = 'Motivo marcador de la descalificación Q5.';
        $this->descalificar($torneo, $equipo['inscripcion'], ['motivo' => $motivo]);
        $slug = $torneo->slug;

        foreach ([$equipo['capitan'], $equipo['titulares'][0], $equipo['suplente']] as $integrante) {
            $this->como($integrante);
            $this->assertStringContainsString('Descalificada', $this->textoDe('/mis-inscripciones'));
            foreach (['/mis-inscripciones', '/perfil', "/torneos/{$slug}/inscripcion"] as $ruta) {
                $texto = $this->textoDe($ruta);
                $this->assertStringContainsString($motivo, $texto, "{$ruta} muestra el motivo al equipo");
                $this->assertStringNotContainsString('AdminDescalZ7', $texto, "{$ruta} no muestra la cuenta administradora");
            }
            $this->assertStringContainsString('descalificado', mb_strtolower($this->textoDe("/torneos/{$slug}/inscripcion")), 'La vista de inscripción dice que fue descalificado');
        }
        $this->anonimo();
        $this->assertStringNotContainsString($equipo['nombre'], $this->textoDe("/torneos/{$slug}"), 'La ficha pública lista solo las activas');
    }

    public function test_criterio_73_otro_inscripto_un_jugador_sin_inscripcion_y_un_visitante_no_ven_el_motivo_ni_la_cuenta_ni_la_fecha(): void
    {
        $admin = $this->admin(['apodo' => 'AdminDescalZ8']);
        [$torneo, $equipo] = $this->torneoConEquipo();
        $otroEquipo = $this->equipoCompleto($torneo, false);
        $this->como($admin);
        $motivo = 'Motivo marcador de la descalificación Q6.';
        $this->descalificar($torneo, $equipo['inscripcion'], ['motivo' => $motivo]);
        $slug = $torneo->slug;
        $ajeno = $this->jugador();

        foreach ([$otroEquipo['capitan'], $otroEquipo['titulares'][0], $ajeno, null] as $persona) {
            $persona === null ? $this->anonimo() : $this->como($persona);
            foreach (["/torneos/{$slug}", '/torneos'] + ($persona === null ? [] : [2 => '/mis-inscripciones', 3 => '/perfil']) as $ruta) {
                $html = $this->pagina200($ruta);
                $this->assertStringNotContainsString($motivo, $this->textoVisible($html), "{$ruta}: sin motivo");
                $this->assertStringNotContainsString('AdminDescalZ8', $html, "{$ruta}: sin la cuenta administradora");
            }
            $this->assertStringNotContainsString($equipo['nombre'], $this->textoDe("/torneos/{$slug}"));
        }
    }

    // ---- 74 ----

    public function test_criterio_74_un_motivo_con_html_o_una_direccion_web_se_muestra_escapado_y_sin_enlace_en_la_pantalla_de_inscriptos(): void
    {
        $this->entrarAdmin();
        [$torneo, $equipo] = $this->torneoConEquipo();
        $this->descalificar($torneo, $equipo['inscripcion'], ['motivo' => '<img src=x onerror=alert(1)> y http://ejemplo.test/regla']);

        $html = $this->pagina200($this->rutaInscriptos($torneo));

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertDoesNotMatchRegularExpression('/<a\b[^>]*href\s*=\s*["\']http:\/\/ejemplo\.test\/regla/i', $html);
        $this->como($equipo['capitan']);
        $this->assertStringNotContainsString('<img src=x', $this->pagina200('/mis-inscripciones'));
    }
}
