<?php

namespace Tests\Feature\Perfil;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\Mensajes;
use Tests\Support\BaseDePruebas;

/**
 * Criterios 17 a 25 de perfil-e-historial.md: historial de torneos propios, de solo lectura.
 */
class HistorialTest extends CasoDePerfil
{
    public function test_criterio_17_sin_inscripciones_muestra_el_mensaje_con_enlace_a_torneos(): void
    {
        $persona = $this->persona('Lucia Prueba');

        $html = $this->perfilDe($persona);

        $this->assertStringContainsString(self::VACIO, $this->textoPrincipal($html));
        $main = $this->dom($html)->getElementsByTagName('main')->item(0);
        $rutas = [];
        foreach ($main->getElementsByTagName('a') as $a) {
            $rutas[] = (string) parse_url($a->getAttribute('href'), PHP_URL_PATH);
        }
        $this->assertContains('/torneos', $rutas);
    }

    public function test_criterio_18_cada_fila_trae_torneo_disciplina_fecha_equipo_rol_y_situacion_con_la_fecha_mas_nueva_primero(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $companero = $this->persona('Mateo Prueba');
        $cercano = $this->torneo(['inicio' => '2027-05-10']);
        $lejano = $this->torneo(['inicio' => '2027-06-06', 'titulares' => 2]);
        // La más vieja por fecha de inicio se crea última: el orden no puede salir del número de inscripción.
        $this->equipoDirecto($lejano, $persona, [$companero], null, 'Los Cometas');
        $this->equipoDirecto($cercano, $persona);

        $html = $this->perfilDe($persona);

        $this->assertSame([$lejano->slug, $cercano->slug], array_column($this->filasDelHistorial($html), 'slug'));
        $equipo = $this->filaDe($html, $lejano);
        foreach ([$lejano->nombre, $lejano->disciplina, '06/06/2027', 'Los Cometas', 'Mateo Prueba', 'Por jugarse'] as $dato) {
            $this->assertStringContainsString($dato, $equipo);
        }
        $this->assertMatchesRegularExpression('/capit[aá]n/iu', $equipo);
        $this->assertMatchesRegularExpression('/titular/iu', $equipo, 'Rol del compañero');
        $this->assertStringNotContainsString('Lucia Prueba', $equipo, 'Compañeros no incluye a la propia persona');
        $individual = $this->filaDe($html, $cercano);
        foreach ([$cercano->nombre, $cercano->disciplina, '10/05/2027', 'Individual', 'Por jugarse'] as $dato) {
            $this->assertStringContainsString($dato, $individual);
        }
        $this->assertMatchesRegularExpression('/capit[aá]n/iu', $individual);
        $this->assertStringNotContainsString('Mateo Prueba', $individual);
    }

    public function test_seccion_05_a_igual_fecha_de_inicio_va_primero_la_inscripcion_creada_mas_recientemente(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $reciente = $this->torneo(['inicio' => '2027-05-10']);
        $antigua = $this->torneo(['inicio' => '2027-05-10']);
        $this->equipoDirecto($reciente, $persona, extra: ['creada_en' => Carbon::parse('2026-12-06 10:00:00', 'UTC')]);
        $this->equipoDirecto($antigua, $persona, extra: ['creada_en' => Carbon::parse('2026-12-01 10:00:00', 'UTC')]);

        $this->assertSame([$reciente->slug, $antigua->slug], array_column($this->filasDelHistorial($this->perfilDe($persona)), 'slug'));
    }

    public function test_criterio_19_titular_y_suplente_ven_la_inscripcion_con_su_rol_y_sus_companeros(): void
    {
        // Titular: su único compañero es el capitán, así que "titular" en la fila es su propio rol.
        $duo = $this->torneo(['titulares' => 2]);
        $capitanDuo = $this->persona('Capitana Duo');
        $titular = $this->persona('Titular Duo');
        $this->equipoDirecto($duo, $capitanDuo, [$titular], null, 'Los Cometas');

        $fila = $this->filaDe($this->perfilDe($titular), $duo);
        $this->assertStringContainsString('Los Cometas', $fila);
        $this->assertStringContainsString('Capitana Duo', $fila);
        $this->assertMatchesRegularExpression('/titular/iu', $fila);

        // Suplente: sus compañeros son capitán y titular, así que "suplente" es su propio rol.
        // La base solo admite suplente con 2 o más titulares por equipo.
        $conSuplente = $this->torneo(['titulares' => 2, 'suplente' => true]);
        $capitan = $this->persona('Capitana Sola');
        $companero = $this->persona('Companero Fijo');
        $suplente = $this->persona('Banco Ficticio');
        $this->equipoDirecto($conSuplente, $capitan, [$companero], $suplente, 'Los Planetas');

        $fila = $this->filaDe($this->perfilDe($suplente), $conSuplente);
        $this->assertStringContainsString('Capitana Sola', $fila);
        $this->assertStringContainsString('Companero Fijo', $fila);
        $this->assertMatchesRegularExpression('/suplente/iu', $fila);
    }

    public function test_criterio_20_un_segundo_antes_del_inicio_00_00_de_argentina_dice_por_jugarse_y_en_ese_instante_ya_comenzo(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $torneo = $this->torneo(['inicio' => '2027-04-12']);
        $this->equipoDirecto($torneo, $persona);

        // El inicio es 2027-04-12 00:00 de Argentina = 03:00Z.
        $this->irA('2027-04-12 02:59:59');
        $fila = $this->filaDe($this->perfilDe($persona), $torneo);
        $this->assertStringContainsString('Por jugarse', $fila);
        $this->assertStringNotContainsString('Ya comenzó', $fila);

        $this->irA('2027-04-12 03:00:00');
        $fila = $this->filaDe($this->perfilDe($persona), $torneo);
        $this->assertStringContainsString('Ya comenzó', $fila);
        $this->assertStringNotContainsString('Por jugarse', $fila);
    }

    public function test_criterio_21_tras_la_baja_solo_el_capitan_ve_la_fila_dada_de_baja_y_sin_companeros(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true]);
        $capitan = $this->persona('Capitana Prueba');
        $equipo = $this->equipoCompleto($torneo, true, $capitan, 'Los Cometas');
        $this->como($capitan);
        $this->assertExito($this->accion("/inscripciones/{$equipo['inscripcion']}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        $html = $this->perfilDe($capitan);

        $fila = $this->filaDe($html, $torneo);
        $this->assertStringContainsString('Dada de baja', $fila);
        $this->assertStringNotContainsString('Por jugarse', $fila);
        foreach ([$equipo['titulares'][0], $equipo['suplente']] as $integrante) {
            $this->assertStringNotContainsString($integrante->apodo, $html);
        }
        foreach ([$equipo['titulares'][0], $equipo['suplente']] as $integrante) {
            $suya = $this->perfilDe($integrante);
            $this->assertSame([], $this->filasDelHistorial($suya));
            $this->assertStringContainsString(self::VACIO, $this->textoPrincipal($suya));
        }
    }

    public function test_seccion_05_una_inscripcion_dada_de_baja_sigue_diciendo_dada_de_baja_aunque_el_torneo_haya_comenzado(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $torneo = $this->torneo(['inicio' => '2026-12-01']);
        $this->equipoDirecto($torneo, $persona, estado: 'baja');

        $fila = $this->filaDe($this->perfilDe($persona), $torneo);

        $this->assertStringContainsString('Dada de baja', $fila);
        $this->assertStringNotContainsString('Ya comenzó', $fila);
    }

    public function test_criterio_22_quien_salio_de_un_equipo_ya_no_lo_ve(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true]);
        $equipo = $this->equipoCompleto($torneo, true, null, 'Los Cometas');
        $suplente = $equipo['suplente'];
        $this->assertSame([$torneo->slug], array_column($this->filasDelHistorial($this->perfilDe($suplente)), 'slug'));
        $this->assertExito($this->accion("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::SALIO);

        $html = $this->perfilDe($suplente);

        $this->assertSame([], $this->filasDelHistorial($html));
        $this->assertStringNotContainsString('Los Cometas', $html);
    }

    public function test_criterio_23_con_51_inscripciones_muestra_las_50_de_fecha_mas_nueva(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $slugs = [];
        for ($i = 0; $i < 51; $i++) {
            $torneo = $this->torneo(['inicio' => Carbon::parse('2027-01-01')->addDays($i)->toDateString()]);
            $this->equipoDirecto($torneo, $persona);
            $slugs[] = $torneo->slug;
        }

        $mostrados = array_column($this->filasDelHistorial($this->perfilDe($persona)), 'slug');

        $this->assertCount(50, $mostrados);
        $this->assertSame(array_slice(array_reverse($slugs), 0, 50), $mostrados);
    }

    public function test_criterio_24_la_pagina_no_tiene_formularios_de_baja_ni_salida_no_muestra_resultados_y_abrirla_no_cambia_nada(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $propio = $this->torneo(['titulares' => 2]);
        $ajeno = $this->torneo(['titulares' => 2]);
        $pasado = $this->torneo(['inicio' => '2026-11-01']);
        $this->equipoDirecto($propio, $persona);
        $this->equipoDirecto($ajeno, $this->usuario(), [$persona]);
        $this->equipoDirecto($pasado, $persona);
        $this->como($persona);
        $tablas = ['users', 'torneos', 'inscripciones', 'integrantes'];
        $antes = BaseDePruebas::volcar($this->app, $tablas);

        $html = $this->perfilDe($persona);

        $this->assertCount(3, $this->filasDelHistorial($html));
        $this->assertSame([], $this->formularios($html, '#^/inscripciones/#'));
        $this->assertDoesNotMatchRegularExpression('/resultado|puntaje|\bpuntos\b|\bpuesto\b|\bjugado\b/iu', $this->textoPrincipal($html));
        $this->assertSame($antes, BaseDePruebas::volcar($this->app, $tablas));
    }

    public function test_criterio_25_nombres_de_equipo_y_apodos_con_caracteres_especiales_se_muestran_como_texto(): void
    {
        $persona = $this->persona('<i>Yo</i> & Cia');
        $companero = $this->persona('<img src=x onerror=a>');
        $torneo = $this->torneo(['titulares' => 2]);
        $this->equipoDirecto($torneo, $persona, [$companero], null, '<script>alert("x")</script>');
        $this->assertSame(1, DB::table('inscripciones')->count());

        $html = $this->perfilDe($persona);

        foreach (['<i>Yo</i>', '<img src=x', '<script>alert'] as $crudo) {
            $this->assertStringNotContainsString($crudo, $html);
        }
        $fila = $this->filaDe($html, $torneo);
        $this->assertStringContainsString('<img src=x onerror=a>', $fila);
        $this->assertStringContainsString('<script>alert("x")</script>', $fila);
    }
}
