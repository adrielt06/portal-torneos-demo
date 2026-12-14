<?php

namespace Tests\Feature\Amistades;

use App\Models\Torneo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 119 a 125 de amistades-e-inscripcion.md (estado "Cupo completo", cambio del 8/12; secciones 8.2, 8.3 y Q12).
 */
class CupoCompletoTest extends CasoDeAmistades
{
    private const CIERRE_TEXTO = 'Inscripciones abiertas hasta 08/12/2026 09:00 (hora de Argentina)';

    /**
     * Torneo con cupo 2, plazo abierto (cierra el 08/12/2026 12:00Z = 09:00 de Argentina) y dos inscripciones activas.
     *
     * @return array{0: Torneo, 1: User, 2: User, 3: int, 4: int}
     */
    private function torneoLleno(int $titulares = 1): array
    {
        $torneo = $this->torneo(['titulares' => $titulares, 'cupo' => 2, 'cierre' => Carbon::parse('2026-12-08 12:00:00', 'UTC')]);
        $a = $this->usuario();
        $b = $this->usuario();
        $ia = $this->equipoDirecto($torneo, $a);
        $ib = $this->equipoDirecto($torneo, $b);

        return [$torneo, $a, $b, $ia, $ib];
    }

    private function ficha(Torneo $torneo): string
    {
        $respuesta = $this->pagina('/torneos/'.$torneo->slug);
        $respuesta->assertOk();

        return (string) $respuesta->getContent();
    }

    private function enlacesAIngreso(string $html): int
    {
        return preg_match_all('/href\s*=\s*["\'][^"\']*\/ingreso(?:[?#][^"\']*)?["\']/i', $html);
    }

    private function fichaEnEstado(string $html, string $estado): bool
    {
        return preg_match('/data-inscripcion-estado\s*=\s*["\']'.preg_quote($estado, '/').'["\']/', $html) === 1;
    }

    private function titulos(string $html): string
    {
        $texto = '';
        if (preg_match_all('/<h2\b[^>]*>(.*?)<\/h2>/is', $html, $m) > 0) {
            $texto = $this->textoVisible(implode(' ', $m[1]));
        }

        return $texto;
    }

    private function dataEstado(string $html, string $valor): bool
    {
        return preg_match('/data-estado\s*=\s*["\']'.preg_quote($valor, '/').'["\']/', $html) === 1;
    }

    // ---- 119 ----

    public function test_criterio_119_con_cupo_2_lleno_y_plazo_abierto_la_ficha_sin_sesion_muestra_cupo_completo_sin_fecha_de_cierre_y_2_de_2_equipos(): void
    {
        [$torneo] = $this->torneoLleno(2);
        $this->anonimo();

        $html = $this->ficha($torneo);
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString('Cupo completo', $texto);
        $this->assertTrue($this->fichaEnEstado($html, 'cupo_completo'), 'La ficha marca data-inscripcion-estado="cupo_completo"');
        $this->assertStringNotContainsString('Inscripciones abiertas hasta', $texto);
        $this->assertStringContainsString('2 de 2 equipos inscriptos', $texto);
    }

    public function test_criterio_119_en_un_torneo_individual_lleno_la_linea_de_cupo_dice_participantes(): void
    {
        [$torneo] = $this->torneoLleno(1);
        $this->anonimo();

        $texto = $this->textoVisible($this->ficha($torneo));

        $this->assertStringContainsString('Cupo completo', $texto);
        $this->assertMatchesRegularExpression('/2 de 2 participantes/', $texto);
        $this->assertStringNotContainsString('Inscripciones abiertas hasta', $texto);
    }

    // ---- 120 ----

    public function test_criterio_120_con_sesion_quien_no_esta_inscripto_no_ve_inscribirme_ni_ver_mi_inscripcion_con_cupo_lleno(): void
    {
        [$torneo] = $this->torneoLleno();
        $this->como($this->usuario());

        $texto = $this->textoVisible($this->ficha($torneo));

        $this->assertStringContainsString('Cupo completo', $texto);
        $this->assertStringNotContainsString('Inscribirme', $texto);
        $this->assertStringNotContainsString('Ver mi inscripción', $texto);
    }

    public function test_criterio_120_con_sesion_quien_esta_inscripto_ve_ver_mi_inscripcion_y_no_inscribirme_con_cupo_lleno(): void
    {
        [$torneo, $a, $b] = $this->torneoLleno();

        foreach ([$a, $b] as $inscripto) {
            $this->como($inscripto);
            $html = $this->ficha($torneo);
            $texto = $this->textoVisible($html);

            $this->assertStringContainsString('Ver mi inscripción', $texto);
            $this->assertStringNotContainsString('Inscribirme', $texto);
            $this->assertStringContainsString($this->rutaInscripcion($torneo), $html, 'El botón lleva a la página de inscripción');
        }
    }

    public function test_criterio_120_sin_sesion_y_cupo_lleno_no_hay_boton_inscribirme_ni_enlace_a_ingreso_en_la_ficha(): void
    {
        [$torneo] = $this->torneoLleno();
        $libre = $this->torneo(['titulares' => 1, 'cupo' => 2, 'cierre' => Carbon::parse('2026-12-08 12:00:00', 'UTC')]);
        $this->anonimo();

        $htmlLleno = $this->ficha($torneo);
        $htmlLibre = $this->ficha($libre);
        $textoLleno = $this->textoVisible($htmlLleno);

        $this->assertStringNotContainsString('Inscribirme', $textoLleno);
        $this->assertStringNotContainsString('Ver mi inscripción', $textoLleno);
        $this->assertStringNotContainsString($this->rutaInscripcion($torneo), $htmlLleno);
        // El resto de la página (por ejemplo el menú) puede tener su propio enlace: el bloque de inscripción no debe sumar ninguno.
        $this->assertLessThan(
            $this->enlacesAIngreso($htmlLibre),
            $this->enlacesAIngreso($htmlLleno),
            'Con cupo completo se oculta el enlace a /ingreso del bloque de inscripción'
        );
    }

    public function test_criterio_120_sin_sesion_y_cupo_libre_la_ficha_si_ofrece_el_enlace_a_ingreso(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 2, 'cierre' => Carbon::parse('2026-12-08 12:00:00', 'UTC')]);
        $this->equipoDirecto($torneo, $this->usuario());
        $this->anonimo();

        $html = $this->ficha($torneo);
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString(self::CIERRE_TEXTO, $texto);
        $this->assertStringNotContainsString('Cupo completo', $texto);
        $this->assertGreaterThanOrEqual(1, $this->enlacesAIngreso($html), 'Con cupo libre hay un enlace a /ingreso');
    }

    public function test_criterio_120_con_cupo_libre_quien_no_esta_inscripto_ve_inscribirme(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 2, 'cierre' => Carbon::parse('2026-12-08 12:00:00', 'UTC')]);
        $this->equipoDirecto($torneo, $this->usuario());
        $this->como($this->usuario());

        $this->assertStringContainsString('Inscribirme', $this->textoVisible($this->ficha($torneo)));
    }

    // ---- 121 ----

    public function test_criterio_121_tras_una_baja_que_libera_lugar_vuelve_inscripciones_abiertas_hasta_y_inscribirme(): void
    {
        [$torneo, $a, , $ia] = $this->torneoLleno();
        $nueva = $this->usuario();

        $this->como($nueva);
        $this->assertStringContainsString('Cupo completo', $this->textoVisible($this->ficha($torneo)));

        $this->como($a);
        $this->assertExito($this->accion("/inscripciones/{$ia}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);
        $this->assertSame(1, $this->activas($torneo));

        $this->como($nueva);
        $html = $this->ficha($torneo);
        $texto = $this->textoVisible($html);
        $this->assertStringContainsString(self::CIERRE_TEXTO, $texto);
        $this->assertStringNotContainsString('Cupo completo', $texto);
        $this->assertFalse($this->fichaEnEstado($html, 'cupo_completo'));
        $this->assertStringContainsString('Inscribirme', $texto);
        $this->assertMatchesRegularExpression('/1 de 2 (equipos|participantes)/', $texto);
    }

    // ---- 122 ----

    public function test_criterio_122_la_pagina_de_inscripcion_con_cupo_lleno_titula_cupo_completo_sin_formulario(): void
    {
        [$torneo] = $this->torneoLleno();
        $this->como($this->usuario());

        $respuesta = $this->pagina($this->rutaInscripcion($torneo));
        $html = (string) $respuesta->getContent();

        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertStringContainsString('Cupo completo', $this->titulos($html), 'El título de la página es "Cupo completo"');
        $this->assertTrue($this->dataEstado($html, 'cupo_completo'));
        $this->assertStringContainsString(Mensajes::CUPO_COMPLETO, $this->textoVisible($html));
        $this->assertDoesNotMatchRegularExpression('/name\s*=\s*["\']clave_envio["\']/', $html, 'Sin formulario');
        $this->assertDoesNotMatchRegularExpression('/<form\b[^>]*inscripcion/i', $html, 'Sin formulario de inscripción');
    }

    public function test_criterio_122_con_un_lugar_libre_la_pagina_titula_inscripciones_abiertas_y_muestra_el_formulario(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 2]);
        $this->equipoDirecto($torneo, $this->usuario());
        $this->como($this->usuario());

        $html = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();

        $this->assertStringContainsString('Inscripciones abiertas', $this->titulos($html));
        $this->assertStringNotContainsString('Cupo completo', $this->titulos($html));
        $this->assertTrue($this->dataEstado($html, 'abierta'));
        $this->assertMatchesRegularExpression('/name\s*=\s*["\']clave_envio["\']/', $html);
    }

    // ---- 123 ----

    public function test_criterio_123_una_cuenta_inscripta_ve_inscripto_y_no_el_titulo_cupo_completo_aunque_el_cupo_este_lleno(): void
    {
        [$torneo, $a] = $this->torneoLleno();
        $this->como($a);

        $html = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();

        $this->assertTrue($this->dataEstado($html, 'inscripto'));
        $this->assertFalse($this->dataEstado($html, 'cupo_completo'));
        $this->assertStringNotContainsString('Cupo completo', $this->titulos($html));
    }

    // ---- 124 ----

    public function test_criterio_124_con_cupo_lleno_un_post_valido_de_una_cuenta_no_inscripta_da_409_cupo_completo_y_no_cambia_nada(): void
    {
        [$torneo] = $this->torneoLleno();
        $nueva = $this->usuario();
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->inscribir($nueva, $torneo);

        $this->assertConflicto($respuesta, 'cupo_completo');
        $this->assertStringContainsString(Mensajes::CUPO_COMPLETO, $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'No cambia ninguna fila');
        $this->assertSame(2, $this->activas($torneo));
    }

    // ---- 125 ----

    public function test_criterio_125_con_plazo_cerrado_y_cupo_lleno_la_ficha_muestra_inscripciones_cerradas_y_no_cupo_completo(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 2, 'cierre' => Carbon::now('UTC')->subMinute()]);
        $this->equipoDirecto($torneo, $this->usuario());
        $this->equipoDirecto($torneo, $this->usuario());
        $this->anonimo();

        $html = $this->ficha($torneo);
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString('Inscripciones cerradas', $texto);
        $this->assertStringNotContainsString('Cupo completo', $texto);
        $this->assertFalse($this->fichaEnEstado($html, 'cupo_completo'));
    }

    public function test_criterio_125_con_plazo_cerrado_y_cupo_lleno_la_pagina_de_inscripcion_dice_cerrada_y_no_cupo_completo(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 1, 'cierre' => Carbon::now('UTC')->subMinute()]);
        $this->equipoDirecto($torneo, $this->usuario());
        $this->como($this->usuario());

        $html = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();

        $this->assertTrue($this->dataEstado($html, 'cerrada'));
        $this->assertFalse($this->dataEstado($html, 'cupo_completo'));
    }

    public function test_criterio_125_un_torneo_sin_cupo_con_mas_de_256_inscripciones_nunca_muestra_cupo_completo(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => null]);
        $ahora = Carbon::now('UTC');
        $reglamento = $this->reglamentoVigenteDe($torneo);
        $filas = [];
        foreach ($this->usuarios(257) as $capitan) {
            $filas[] = [
                'torneo_id' => $torneo->id, 'capitan_id' => $capitan->id, 'nombre_equipo' => null, 'nombre_clave' => null, 'estado' => 'activa',
                'reglamento_id' => $reglamento, 'reglamento_aceptado_en' => $ahora, 'clave_envio' => $this->uuidV4(), 'creada_en' => $ahora, 'baja_en' => null,
            ];
        }
        DB::table('inscripciones')->insert($filas);
        $integrantes = [];
        foreach (DB::table('inscripciones')->where('torneo_id', $torneo->id)->get(['id', 'capitan_id']) as $fila) {
            $integrantes[] = ['inscripcion_id' => $fila->id, 'torneo_id' => $torneo->id, 'cuenta_id' => $fila->capitan_id, 'rol' => 'capitan', 'creado_en' => $ahora];
        }
        DB::table('integrantes')->insert($integrantes);
        $this->assertSame(257, $this->activas($torneo));

        $this->anonimo();
        $html = $this->ficha($torneo);
        $texto = $this->textoVisible($html);
        $this->assertStringNotContainsString('Cupo completo', $texto);
        $this->assertFalse($this->fichaEnEstado($html, 'cupo_completo'));
        $this->assertStringContainsString('Inscripciones abiertas hasta', $texto);

        $this->como($this->usuario());
        $pagina = (string) $this->pagina($this->rutaInscripcion($torneo))->getContent();
        $this->assertTrue($this->dataEstado($pagina, 'abierta'));
        $this->assertFalse($this->dataEstado($pagina, 'cupo_completo'));
    }
}
