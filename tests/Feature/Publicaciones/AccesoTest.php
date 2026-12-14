<?php

namespace Tests\Feature\Publicaciones;

/**
 * Criterios 1 a 4 de publicaciones.md (sección 14): acceso. Permisos de las secciones 4.1 y 4.2.
 */
class AccesoTest extends CasoDePublicaciones
{
    /**
     * @return list<string>
     */
    private function rutasGetAdmin(int $id): array
    {
        return [self::RUTA, self::RUTA.'/nueva', self::RUTA."/{$id}/editar"];
    }

    /**
     * @return list<string>
     */
    private function rutasPost(int $id): array
    {
        return [self::RUTA, self::RUTA."/{$id}/editar", self::RUTA."/{$id}/ocultar", self::RUTA."/{$id}/mostrar"];
    }

    public function test_criterio_01_sin_sesion_las_paginas_publicas_dan_200_y_cada_get_de_admin_publicaciones_redirige_a_ingreso(): void
    {
        $torneo = $this->torneoPub();
        $id = $this->pub(['titulo' => 'Noticia pública visible']);
        $this->anonimo();

        $this->assertStringContainsString('Noticia pública visible', $this->textoDe('/noticias'));
        $this->assertSame(200, $this->pagina('/calendario')->getStatusCode());
        $this->assertSame(200, $this->pagina("/torneos/{$torneo->slug}")->getStatusCode());
        foreach ($this->rutasGetAdmin($id) as $ruta) {
            $this->assertSinSesion($this->pagina($ruta));
        }

        // Control: el mismo recorrido con la cuenta administradora no redirige (si no, la ausencia de datos no probaría nada).
        $this->entrarAdmin();
        foreach ($this->rutasGetAdmin($id) as $ruta) {
            $this->assertSame(200, $this->pagina($ruta)->getStatusCode(), "El administrador ve {$ruta}");
        }
    }

    public function test_criterio_01_los_parametros_de_noticias_y_calendario_se_ignoran(): void
    {
        $this->pub(['titulo' => 'Noticia sin filtros']);
        $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Evento sin filtros']);
        $this->anonimo();

        $this->assertSame($this->textoDe('/noticias'), $this->textoDe('/noticias?pagina=2&q=otra&tipo=evento&limite=1'));
        $this->assertSame($this->textoDe('/calendario'), $this->textoDe('/calendario?mes=1&tipo=aviso&q=nada'));
        $this->assertStringContainsString('Noticia sin filtros', $this->textoDe('/noticias?pagina=2&q=otra'));
    }

    public function test_criterio_01_el_menu_tiene_noticias_y_calendario_y_solo_el_administrador_ve_publicaciones(): void
    {
        $this->anonimo();
        $html = $this->pagina200('/');
        $this->assertMatchesRegularExpression('#href\s*=\s*["\'][^"\']*/noticias["\']#', $html);
        $this->assertMatchesRegularExpression('#href\s*=\s*["\'][^"\']*/calendario["\']#', $html);
        $this->assertStringNotContainsString('/admin/publicaciones', $html, 'Un visitante no ve el enlace de administración');

        $this->como($this->jugador());
        $this->assertStringNotContainsString('/admin/publicaciones', $this->pagina200('/'), 'Un jugador no ve el enlace de administración');

        $this->como($this->admin());
        $this->assertMatchesRegularExpression('#href\s*=\s*["\'][^"\']*/admin/publicaciones["\']#', $this->pagina200('/'), 'El administrador ve "Publicaciones"');
    }

    public function test_criterio_02_sin_sesion_cada_post_sin_token_da_419_y_con_token_redirige_a_ingreso_sin_cambios(): void
    {
        $id = $this->pub();
        $antes = $this->fotoPub();
        $this->anonimo();

        foreach ($this->rutasPost($id) as $ruta) {
            $this->assertSame(419, $this->sinToken($ruta, $this->datosPub())->getStatusCode(), "Sin token: {$ruta}");
            $this->assertSinSesion($this->accion($ruta, $this->datosPub()));
        }

        $this->assertSame($antes, $this->fotoPub(), 'Nada cambió');
        $this->assertSame(1, $this->pubCantidad());
    }

    public function test_criterio_03_un_jugador_recibe_403_en_cada_get_y_cada_post_con_token_sin_cambios(): void
    {
        $id = $this->pub();
        $antes = $this->fotoPub();
        $this->como($this->jugador());

        foreach ($this->rutasGetAdmin($id) as $ruta) {
            $this->assertSame(403, $this->pagina($ruta)->getStatusCode(), "GET {$ruta}");
        }
        foreach ($this->rutasPost($id) as $ruta) {
            $this->assertSame(403, $this->accion($ruta, $this->datosPub())->getStatusCode(), "POST {$ruta}");
        }

        $this->assertSame($antes, $this->fotoPub(), 'Un 403 no cambia nada');
    }

    public function test_criterio_03_los_403_de_un_jugador_no_suman_al_limite_y_no_miran_si_la_publicacion_existe(): void
    {
        $this->como($this->jugador());

        for ($i = 0; $i < 70; $i++) {
            $this->assertSame(403, $this->accion(self::RUTA.'/999999/ocultar')->getStatusCode(), "Pedido {$i}: siempre 403, nunca 429 ni 404");
        }
        $this->assertSame(403, $this->pagina(self::RUTA.'/999999/editar')->getStatusCode(), 'El rol se mira antes de buscar la fila');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function idsInvalidos(): array
    {
        return ['letras' => ['abc'], 'cero' => ['0'], 'inexistente' => ['999999'], 'negativo' => ['-1'], 'decimal' => ['1.5']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('idsInvalidos')]
    public function test_criterio_04_un_id_invalido_o_inexistente_da_404_en_get_y_en_cada_post(string $id): void
    {
        $this->entrarAdmin();
        $real = $this->pub();
        $antes = $this->fotoPub();

        $this->assertNoExiste($this->pagina(self::RUTA."/{$id}/editar"));
        foreach (['editar', 'ocultar', 'mostrar'] as $accion) {
            $this->assertNoExiste($this->accion(self::RUTA."/{$id}/{$accion}", $this->datosPub() + ['version_base' => '1']));
        }

        $this->assertSame($antes, $this->fotoPub(), 'Un 404 no cambia nada');
        $this->assertSame(200, $this->pagina(self::RUTA."/{$real}/editar")->getStatusCode(), 'Control: el id real sí se edita');
    }
}
