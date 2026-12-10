<?php

namespace Tests\Feature\Perfil;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 12 y 47 de perfil-e-historial.md, con procesos separados (cada uno con su conexión a PostgreSQL).
 * Reloj real: los procesos hijos no comparten el reloj congelado.
 */
class SimultaneidadTest extends CasoDePerfil
{
    protected bool $relojCongelado = false;

    public function test_criterio_12_dos_cuentas_que_piden_a_la_vez_el_mismo_apodo_libre_una_lo_obtiene_y_la_otra_recibe_apodo_tomado(): void
    {
        $trabajos = [];
        foreach ([1, 2, 3] as $par) {
            foreach ([1, 2] as $lado) {
                $persona = $this->persona("Carrera {$par} {$lado}");
                $trabajos[] = [
                    'cuentas' => [$this->cuentaDe($persona)],
                    'pedidos' => [$this->pedidoPost(self::RUTA_APODO, ['apodo' => "Disputado {$par}"], "par{$par}")],
                ];
            }
        }

        $resultados = $this->lanzar($trabajos);

        foreach ([1, 2, 3] as $par) {
            $delPar = array_values(array_filter($resultados, fn ($r) => $r['etiqueta'] === "par{$par}"));
            $this->assertCount(2, $delPar);
            $this->assertSame([302, 302], array_column($delPar, 'estado'));
            $this->assertCount(1, $this->conEstado($delPar, 302, 'apodo_tomado'), "Par {$par}: una sola recibe apodo_tomado");
            $this->assertSame(1, DB::table('users')->whereRaw('lower(apodo) = ?', ["disputado {$par}"])->count());
        }
        $this->assertSame(3, DB::table('users')->whereNotNull('apodo_cambiado_en')->count(), 'Quien perdió no inicia la espera');
    }

    public function test_criterio_47_dos_cambios_simultaneos_de_la_misma_cuenta_guardan_uno_y_el_otro_recibe_apodo_espera(): void
    {
        $personas = [];
        $trabajos = [];
        foreach ([1, 2, 3] as $n) {
            $personas[$n] = $this->persona("Doble {$n}");
            foreach (['Alfa', 'Beta'] as $destino) {
                $trabajos[] = [
                    'cuentas' => [$this->cuentaDe($personas[$n])],
                    'pedidos' => [$this->pedidoPost(self::RUTA_APODO, ['apodo' => "{$destino} {$n}"], "cuenta{$n}")],
                ];
            }
        }

        $resultados = $this->lanzar($trabajos);

        foreach ($personas as $n => $persona) {
            $suyos = array_values(array_filter($resultados, fn ($r) => $r['etiqueta'] === "cuenta{$n}"));
            $this->assertCount(2, $suyos);
            $this->assertCount(1, $this->conEstado($suyos, 302), "Cuenta {$n}: un cambio se guarda");
            $this->assertCount(1, $this->conEstado($suyos, 409, 'apodo_espera'), "Cuenta {$n}: el otro da apodo_espera");
            $this->assertContains($this->apodoDe($persona), ["Alfa {$n}", "Beta {$n}"]);
            $this->assertNotNull($this->cambiadoEn($persona));
        }
    }
}
