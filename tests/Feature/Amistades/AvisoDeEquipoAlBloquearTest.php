<?php

namespace Tests\Feature\Amistades;

use App\Models\Torneo;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;

/**
 * Aviso "Sigue en tu equipo de [torneo]" en los paneles de bloqueo de /amigos (decisión del 11/12/2026).
 *
 * Regla: aparece solo si las dos cuentas son integrantes de la misma inscripción activa de un torneo no cancelado
 * que todavía no empezó (empieza a las 00:00 de Argentina de fecha_inicio = 03:00Z). Bloquear no saca a nadie del equipo.
 */
class AvisoDeEquipoAlBloquearTest extends CasoDeAmistades
{
    private const FRASE = 'Sigue en tu';

    private function panelDeBloqueo(string $html, string $apodo): DOMElement
    {
        $documento = new DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        // El nombre accesible del summary está en el span.nombre-abrir (hijo), no en su aria-label.
        $encontrados = [];
        $nombres = (new DOMXPath($documento))->query("//span[contains(concat(' ', normalize-space(@class), ' '), ' nombre-abrir ')]");
        foreach ($nombres ?: [] as $nombre) {
            if ($nombre instanceof DOMElement && $this->normal($nombre->textContent) === "Bloquear a {$apodo}") {
                $nodo = $nombre->parentNode;
                while ($nodo instanceof DOMElement && $nodo->tagName !== 'details') {
                    $nodo = $nodo->parentNode;
                }
                if ($nodo instanceof DOMElement) {
                    $encontrados[] = $nodo;
                }
            }
        }
        $this->assertCount(1, $encontrados, "Debe haber un panel «Bloquear a {$apodo}»");
        $this->assertInstanceOf(DOMElement::class, $encontrados[0]);
        $this->assertSame('details', $encontrados[0]->tagName);

        return $encontrados[0];
    }

    private function normal(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texto)));
    }

    private function textoDelPanel(User $yo, string $apodo): string
    {
        return $this->normal($this->panelDeBloqueo($this->amigosDe($yo), $apodo)->textContent);
    }

    /**
     * Yo y un amigo (amistad aceptada), listos para armar equipos de 2 titulares.
     *
     * @return array{0: User, 1: User}
     */
    private function amigos(): array
    {
        $yo = $this->persona('Alfa Ficticia');
        $amigo = $this->persona('Amigo Ficticio');
        $this->amistad($yo, $amigo);

        return [$yo, $amigo];
    }

    /**
     * Yo y quien me envió una solicitud pendiente.
     *
     * @return array{0: User, 1: User}
     */
    private function conSolicitud(): array
    {
        $yo = $this->persona('Alfa Ficticia');
        $remitente = $this->persona('Remitente Ficticio');
        $this->amistad($remitente, $yo, 'pendiente');

        return [$yo, $remitente];
    }

    private function torneoDeEquipos(string $nombre, array $opciones = []): Torneo
    {
        $torneo = $this->torneo($opciones + ['titulares' => 2]);
        DB::table('torneos')->where('id', $torneo->id)->update(['nombre' => $nombre]);

        return $torneo->refresh();
    }

    // ---- Caso positivo, en los dos paneles ----

    public function test_aviso_en_el_panel_de_bloquear_a_un_amigo_si_comparten_equipo_en_un_torneo_que_no_empezo(): void
    {
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Aviso Ficticia');
        $this->equipoDirecto($torneo, $yo, [$amigo]);

        $this->assertStringContainsString('Sigue en tu equipo de Copa Aviso Ficticia', $this->textoDelPanel($yo, 'Amigo Ficticio'));
    }

    public function test_aviso_en_el_panel_de_bloquear_a_quien_envio_una_solicitud_si_comparten_equipo(): void
    {
        [$yo, $remitente] = $this->conSolicitud();
        $torneo = $this->torneoDeEquipos('Copa Solicitud Ficticia');
        $this->equipoDirecto($torneo, $remitente, [$yo]);

        $this->assertStringContainsString('Sigue en tu equipo de Copa Solicitud Ficticia', $this->textoDelPanel($yo, 'Remitente Ficticio'));
    }

    public function test_el_aviso_aparece_tambien_si_el_otro_es_capitan_y_yo_titular_o_suplente(): void
    {
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Roles Ficticia', ['suplente' => true]);
        $relleno = $this->persona('Relleno Ficticio');
        $this->equipoDirecto($torneo, $amigo, [$relleno], $yo);

        $this->assertStringContainsString('Sigue en tu equipo de Copa Roles Ficticia', $this->textoDelPanel($yo, 'Amigo Ficticio'));
    }

    public function test_con_dos_torneos_en_comun_el_aviso_dice_equipos_y_nombra_los_dos(): void
    {
        [$yo, $amigo] = $this->amigos();
        $this->equipoDirecto($this->torneoDeEquipos('Copa Uno Ficticia'), $yo, [$amigo]);
        $this->equipoDirecto($this->torneoDeEquipos('Copa Dos Ficticia'), $yo, [$amigo]);

        $texto = $this->textoDelPanel($yo, 'Amigo Ficticio');

        $this->assertTrue(
            str_contains($texto, 'Sigue en tus equipos de Copa Uno Ficticia y Copa Dos Ficticia')
            || str_contains($texto, 'Sigue en tus equipos de Copa Dos Ficticia y Copa Uno Ficticia'),
            'Se esperaba "Sigue en tus equipos de A y B": '.$texto,
        );
        $this->assertStringNotContainsString('Sigue en tu equipo de', $texto, 'Con dos torneos no queda la forma singular');
    }

    public function test_el_aviso_es_solo_de_la_pareja_y_no_aparece_en_el_panel_de_otro_amigo(): void
    {
        [$yo, $amigo] = $this->amigos();
        $otro = $this->persona('Otro Ficticio');
        $this->amistad($yo, $otro);
        $this->equipoDirecto($this->torneoDeEquipos('Copa Pareja Ficticia'), $yo, [$amigo]);
        $html = $this->amigosDe($yo);

        $this->assertStringContainsString(self::FRASE, $this->normal($this->panelDeBloqueo($html, 'Amigo Ficticio')->textContent));
        $this->assertStringNotContainsString(self::FRASE, $this->normal($this->panelDeBloqueo($html, 'Otro Ficticio')->textContent));
    }

    public function test_el_nombre_del_torneo_se_escapa_en_el_aviso(): void
    {
        [$yo, $amigo] = $this->amigos();
        $this->equipoDirecto($this->torneoDeEquipos('Copa <u>Marca</u> & "Cita"'), $yo, [$amigo]);

        $html = $this->amigosDe($yo);

        $this->assertStringNotContainsString('<u>Marca</u>', $html, 'El nombre del torneo no entra como HTML');
        $texto = $this->normal($this->panelDeBloqueo($html, 'Amigo Ficticio')->textContent);
        $this->assertStringContainsString('Sigue en tu equipo de Copa <u>Marca</u> & "Cita"', $texto);
    }

    // ---- Casos negativos ----

    public function test_sin_equipo_en_comun_no_hay_aviso_en_ningun_panel(): void
    {
        $yo = $this->persona('Alfa Ficticia');
        $amigo = $this->persona('Amigo Ficticio');
        $remitente = $this->persona('Remitente Ficticio');
        $this->amistad($yo, $amigo);
        $this->amistad($remitente, $yo, 'pendiente');
        $torneo = $this->torneoDeEquipos('Copa Ajena Ficticia');
        $this->equipoDirecto($torneo, $this->persona('Capitan Ajeno'), [$amigo]); // el amigo juega, pero sin mí

        $html = $this->amigosDe($yo);

        $this->assertStringNotContainsString(self::FRASE, $this->normal($this->panelDeBloqueo($html, 'Amigo Ficticio')->textContent));
        $this->assertStringNotContainsString(self::FRASE, $this->normal($this->panelDeBloqueo($html, 'Remitente Ficticio')->textContent));
        $this->assertStringNotContainsString('Copa Ajena Ficticia', $this->textoVisible($html));
    }

    public function test_una_inscripcion_dada_de_baja_no_genera_aviso(): void
    {
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Baja Ficticia');
        $this->equipoDirecto($torneo, $yo, [$amigo], null, false, 'baja');

        $this->assertStringNotContainsString(self::FRASE, $this->textoDelPanel($yo, 'Amigo Ficticio'));
    }

    public function test_equipos_distintos_del_mismo_torneo_no_generan_aviso(): void
    {
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Rivales Ficticia');
        $this->equipoDirecto($torneo, $yo, [$this->persona('Companiero Uno')]);
        $this->equipoDirecto($torneo, $amigo, [$this->persona('Companiero Dos')]);

        $this->assertStringNotContainsString(self::FRASE, $this->textoDelPanel($yo, 'Amigo Ficticio'));
    }

    public function test_un_torneo_cancelado_no_genera_aviso(): void
    {
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Cancelada Ficticia');
        $this->equipoDirecto($torneo, $yo, [$amigo]);
        DB::table('torneos')->where('id', $torneo->id)->update([
            'estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => 'Cancelado en las pruebas (ficticio).',
        ]);

        $html = $this->amigosDe($yo);

        $this->assertStringNotContainsString(self::FRASE, $this->normal($this->panelDeBloqueo($html, 'Amigo Ficticio')->textContent));
        $this->assertStringNotContainsString('Copa Cancelada Ficticia', $this->textoVisible($html));
    }

    public function test_un_torneo_cancelado_no_cuenta_aunque_haya_otro_vigente_solo_se_nombra_el_vigente(): void
    {
        [$yo, $amigo] = $this->amigos();
        $cancelado = $this->torneoDeEquipos('Copa Cancelada Dos');
        $this->equipoDirecto($cancelado, $yo, [$amigo]);
        DB::table('torneos')->where('id', $cancelado->id)->update([
            'estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => 'Cancelado en las pruebas (ficticio).',
        ]);
        $this->equipoDirecto($this->torneoDeEquipos('Copa Vigente Dos'), $yo, [$amigo]);

        $texto = $this->textoDelPanel($yo, 'Amigo Ficticio');

        $this->assertStringContainsString('Sigue en tu equipo de Copa Vigente Dos', $texto);
        $this->assertStringNotContainsString('Copa Cancelada Dos', $texto);
        $this->assertStringNotContainsString('Sigue en tus equipos', $texto);
    }

    // ---- Borde del inicio: 00:00 de Argentina de fecha_inicio = 03:00Z ----

    public function test_un_segundo_antes_de_las_00_de_argentina_del_inicio_el_torneo_no_empezo_y_hay_aviso(): void
    {
        $this->congelar('2026-12-08 02:59:59');
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Borde Ficticia', ['inicio' => '2026-12-08']);
        $this->equipoDirecto($torneo, $yo, [$amigo]);

        $this->assertStringContainsString('Sigue en tu equipo de Copa Borde Ficticia', $this->textoDelPanel($yo, 'Amigo Ficticio'));
    }

    public function test_a_las_00_de_argentina_del_inicio_el_torneo_ya_empezo_y_no_hay_aviso(): void
    {
        $this->congelar('2026-12-08 03:00:00');
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Borde Ficticia', ['inicio' => '2026-12-08']);
        $this->equipoDirecto($torneo, $yo, [$amigo]);

        $this->assertStringNotContainsString(self::FRASE, $this->textoDelPanel($yo, 'Amigo Ficticio'));
    }

    public function test_un_torneo_que_empezo_hace_dias_no_genera_aviso_en_el_panel_de_la_solicitud(): void
    {
        [$yo, $remitente] = $this->conSolicitud();
        $torneo = $this->torneoDeEquipos('Copa Pasada Ficticia');
        $this->equipoDirecto($torneo, $remitente, [$yo]);
        DB::table('torneos')->where('id', $torneo->id)->update(['fecha_inicio' => '2026-12-05']);

        $this->assertStringNotContainsString(self::FRASE, $this->textoDelPanel($yo, 'Remitente Ficticio'));
    }

    // ---- Bloquear sigue funcionando y no toca el equipo ----

    public function test_bloquear_a_un_amigo_con_aviso_crea_el_bloqueo_borra_la_amistad_y_no_saca_a_nadie_del_equipo(): void
    {
        [$yo, $amigo] = $this->amigos();
        $torneo = $this->torneoDeEquipos('Copa Bloqueo Ficticia');
        $inscripcion = $this->equipoDirecto($torneo, $yo, [$amigo]);
        $rolesAntes = $this->rolesDe($inscripcion);
        $panel = $this->panelDeBloqueo($this->amigosDe($yo), 'Amigo Ficticio');
        $this->assertStringContainsString('Sigue en tu equipo de Copa Bloqueo Ficticia', $this->normal($panel->textContent));
        $accion = $panel->getElementsByTagName('form')->item(0);
        $this->assertInstanceOf(DOMElement::class, $accion);

        $respuesta = $this->accion((string) parse_url($accion->getAttribute('action'), PHP_URL_PATH));

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame(1, $this->cantidadBloqueos());
        $this->assertTrue(DB::table('bloqueos')->where('bloqueador_id', $yo->id)->where('bloqueado_id', $amigo->id)->exists());
        $this->assertNull($this->filaAmistad($yo, $amigo));
        $this->assertSame($rolesAntes, $this->rolesDe($inscripcion), 'Nadie sale del equipo');
        $this->assertSame('activa', $this->inscripcion($inscripcion)->estado);
    }

    public function test_bloquear_a_quien_envio_una_solicitud_con_aviso_crea_el_bloqueo_y_no_saca_a_nadie_del_equipo(): void
    {
        [$yo, $remitente] = $this->conSolicitud();
        $torneo = $this->torneoDeEquipos('Copa Bloqueo Dos Ficticia');
        $inscripcion = $this->equipoDirecto($torneo, $remitente, [$yo]);
        $rolesAntes = $this->rolesDe($inscripcion);
        $panel = $this->panelDeBloqueo($this->amigosDe($yo), 'Remitente Ficticio');
        $this->assertStringContainsString('Sigue en tu equipo de Copa Bloqueo Dos Ficticia', $this->normal($panel->textContent));
        $accion = $panel->getElementsByTagName('form')->item(0);
        $this->assertInstanceOf(DOMElement::class, $accion);

        $respuesta = $this->accion((string) parse_url($accion->getAttribute('action'), PHP_URL_PATH));

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertTrue(DB::table('bloqueos')->where('bloqueador_id', $yo->id)->where('bloqueado_id', $remitente->id)->exists());
        $this->assertNull($this->filaAmistad($yo, $remitente));
        $this->assertSame($rolesAntes, $this->rolesDe($inscripcion), 'Nadie sale del equipo');
        $this->assertSame('activa', $this->inscripcion($inscripcion)->estado);
    }
}
