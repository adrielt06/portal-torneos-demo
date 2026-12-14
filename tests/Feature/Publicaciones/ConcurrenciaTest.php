<?php

namespace Tests\Feature\Publicaciones;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 6, 12 y 34 de publicaciones.md (sección 14) y RN-PU-03: pedidos simultáneos y bloqueos.
 *
 * Igual que ConcurrenciaPanelTest: cada proceso hijo tiene su propia conexión a PostgreSQL, ingresa con la cuenta administradora
 * ficticia y todos disparan a la vez (dos pedidos seguidos no prueban la concurrencia). El reloj es el real.
 * El criterio 34 mantiene la fila bloqueada desde una segunda conexión.
 */
class ConcurrenciaTest extends CasoDePublicaciones
{
    protected bool $relojCongelado = false;

    /**
     * Un proceso por pedido, todos con la misma cuenta administradora.
     *
     * @param  list<array<string, mixed>>  $pedidos
     * @return list<array<string, mixed>>
     */
    private function disparar(User $admin, array $pedidos): array
    {
        $trabajos = [];
        foreach ($pedidos as $pedido) {
            $trabajos[] = ['cuentas' => [$this->cuentaDe($admin)], 'pedidos' => [$pedido]];
        }

        return $this->lanzar($trabajos);
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    private function cuantosDicen(array $resultados, string $texto): int
    {
        return count(array_filter($resultados, fn ($r) => in_array($texto, $r['hallados'], true)));
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function pedidoCrear(array $cambios = [], string $etiqueta = 'crear'): array
    {
        return $this->pedidoPost(self::RUTA, $this->datosPub('noticia', $cambios), $etiqueta, 0, [self::M_CREADA, self::M_REPETIDA]);
    }

    // ---- 6 ----

    public function test_criterio_06_cuatro_creaciones_a_la_vez_con_la_misma_clave_dejan_una_sola_fila_y_las_demas_dicen_que_ya_estaba_creada(): void
    {
        $admin = $this->admin();
        $pedido = $this->pedidoCrear(['titulo' => 'Noticia simultánea única']);

        $resultados = $this->disparar($admin, array_fill(0, 4, $pedido));

        $this->assertSame([302 => 4], $this->contarEstados($resultados), 'Ninguna responde un error ni 500');
        $this->assertSame(1, $this->cuantosDicen($resultados, self::M_CREADA), 'Una sola crea');
        $this->assertSame(3, $this->cuantosDicen($resultados, self::M_REPETIDA));
        $this->assertSame(1, $this->pubCantidad(), 'Una sola fila');
        $this->assertSame('Noticia simultánea única', DB::table('publicaciones')->value('titulo'));
    }

    // ---- 12 ----

    public function test_criterio_12_con_199_publicaciones_dos_creaciones_distintas_a_la_vez_dejan_exactamente_200(): void
    {
        $admin = $this->admin();
        $this->sembrar(199, 20);

        $resultados = $this->disparar($admin, [$this->pedidoCrear(['titulo' => 'Carrera uno']), $this->pedidoCrear(['titulo' => 'Carrera dos'])]);

        $this->assertSame([302 => 1, 409 => 1], $this->contarEstados($resultados), 'Una entra y la otra recibe el tope');
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('tope_publicaciones', $r['errores']);
        }
        $this->assertSame(200, $this->pubCantidad(), 'Nunca pasa de 200');
    }

    public function test_criterio_12_con_198_publicaciones_cuatro_creaciones_distintas_a_la_vez_dejan_exactamente_200(): void
    {
        $admin = $this->admin();
        $this->sembrar(198);
        $pedidos = [];
        foreach (['Alfa', 'Beta', 'Gamma', 'Delta'] as $nombre) {
            $pedidos[] = $this->pedidoCrear(['titulo' => "Carrera {$nombre} simultánea"]);
        }

        $resultados = $this->disparar($admin, $pedidos);

        $this->assertSame([302 => 2, 409 => 2], $this->contarEstados($resultados));
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('tope_publicaciones', $r['errores']);
        }
        $this->assertSame(200, $this->pubCantidad());
    }

    // ---- RN-PU-03: edición simultánea ----

    public function test_dos_ediciones_a_la_vez_con_la_misma_version_base_dejan_una_sola_y_la_otra_recibe_publicacion_desactualizada(): void
    {
        $admin = $this->admin();
        $id = $this->pub(['titulo' => 'Publicación en disputa']);
        $pedidos = [];
        foreach (['Primera versión', 'Segunda versión'] as $titulo) {
            $pedidos[] = $this->pedidoPost(self::RUTA."/{$id}/editar", ['titulo' => $titulo, 'texto' => 'Texto ficticio en disputa.', 'version_base' => '1'], 'editar', 0, [self::M_GUARDADA]);
        }

        $resultados = $this->disparar($admin, $pedidos);

        $this->assertSame([302 => 1, 409 => 1], $this->contarEstados($resultados));
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('publicacion_desactualizada', $r['errores']);
        }
        $this->assertSame(2, (int) $this->pubFila($id)->version, 'Una sola edición se aplicó');
        $this->assertContains($this->pubFila($id)->titulo, ['Primera versión', 'Segunda versión']);
    }

    public function test_cuatro_ocultaciones_a_la_vez_dejan_la_publicacion_oculta_una_sola_vez_y_sin_cambiar_la_version(): void
    {
        $admin = $this->admin();
        $id = $this->pub(['titulo' => 'Publicación a ocultar', 'version' => 3]);
        $pedido = $this->pedidoPost(self::RUTA."/{$id}/ocultar", [], 'ocultar', 0, [self::M_OCULTA, self::M_YA_OCULTA]);

        $resultados = $this->disparar($admin, array_fill(0, 4, $pedido));

        $this->assertSame([302 => 4], $this->contarEstados($resultados));
        $this->assertSame(1, $this->cuantosDicen($resultados, self::M_OCULTA), 'Una sola la oculta');
        $this->assertSame(3, $this->cuantosDicen($resultados, self::M_YA_OCULTA));
        $this->assertNotNull($this->pubFila($id)->oculta_en);
        $this->assertSame(3, (int) $this->pubFila($id)->version);
    }

    // ---- 34 ----

    public function test_criterio_34_con_la_fila_bloqueada_mas_de_3_segundos_editar_y_ocultar_dan_503_ocupado_con_retry_after_5_y_sin_cambios(): void
    {
        $this->entrarAdmin();
        $id = $this->pub(['titulo' => 'Publicación bloqueada']);
        $antes = $this->fotoPub();

        $otra = $this->bloquearFila('publicaciones', $id);
        try {
            $edicion = $this->editarPub($id, ['titulo' => 'Editada mientras está bloqueada']);
            $ocultacion = $this->ocultarPub($id);
        } finally {
            $otra->rollBack();
        }

        foreach ([$edicion, $ocultacion] as $respuesta) {
            $this->assertConflictoCon($respuesta, 'ocupado', self::M_OCUPADO, 503);
            $this->assertSame('5', $respuesta->headers->get('Retry-After'));
        }
        $this->assertSame($antes, $this->fotoPub(), 'Sin cambios');
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Editada ya sin bloqueo']), self::M_GUARDADA); // control: soltado el bloqueo, funciona
    }
}
